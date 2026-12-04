/* Browser audio recorder with live microphone waveform visualizer. */
(function () {
  'use strict';
  const recordBtn = document.getElementById('voiceRecordBtn');
  const clearBtn = document.getElementById('voiceClearBtn');
  const timerEl = document.getElementById('voiceTimer');
  const waveCanvas = document.getElementById('voiceWaveform');
  const previewBox = document.getElementById('voicePreviewBox');
  const previewAudio = document.getElementById('voicePreviewAudio');
  const statusEl = document.getElementById('voiceRecordStatus');
  if (!recordBtn || !timerEl || !waveCanvas || !previewBox || !previewAudio || !statusEl) return;

  const BAR_COUNT = 44;
  let waveHistory = new Array(BAR_COUNT).fill(0);
  let recorder = null;
  let stream = null;
  let audioCtx = null;
  let analyser = null;
  let timeDomainData = null;
  let rafId = 0;
  let lastSampleAt = 0;
  let rollingPeak = 0;
  let chunks = [];
  let blob = null;
  let durationSec = 0;
  let objectUrl = '';
  let startedAt = 0;
  let tickTimer = null;
  let recording = false;

  const maxSeconds = () => {
    const val = Number(window.CungDonate?.settings?.voice_max_seconds);
    return Number.isFinite(val) && val >= 3 && val <= 60 ? Math.floor(val) : 15;
  };
  const fmtClock = sec => {
    const s = Math.max(0, Math.floor(sec));
    const m = Math.floor(s / 60);
    return String(m).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
  };
  function updateClock(elapsed) {
    const limit = maxSeconds();
    const clamped = Math.min(limit, Math.max(0, elapsed));
    timerEl.textContent = fmtClock(clamped) + ' / ' + fmtClock(limit);
  }

  function drawWaveform(liveLevel = 0) {
    const ctx = waveCanvas.getContext('2d');
    if (!ctx) return;
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const cssW = waveCanvas.clientWidth || 480;
    const cssH = waveCanvas.clientHeight || 56;
    const targetW = Math.max(120, Math.round(cssW * dpr));
    const targetH = Math.max(36, Math.round(cssH * dpr));
    if (waveCanvas.width !== targetW || waveCanvas.height !== targetH) {
      waveCanvas.width = targetW;
      waveCanvas.height = targetH;
    }
    ctx.clearRect(0, 0, targetW, targetH);

    const padX = 12 * dpr;
    const usableW = Math.max(40, targetW - padX * 2);
    const step = usableW / BAR_COUNT;
    const barW = Math.max(2 * dpr, Math.min(6 * dpr, step * 0.56));
    const cy = targetH / 2;
    const maxBarH = targetH - 12 * dpr;
    const minBarH = 3 * dpr;

    // Subtle center baseline
    ctx.fillStyle = 'rgba(166, 181, 198, 0.14)';
    ctx.fillRect(padX, cy - 0.5 * dpr, usableW, 1 * dpr);

    for (let i = 0; i < BAR_COUNT; i++) {
      const value = (recording && i === BAR_COUNT - 1) ? Math.max(waveHistory[i], liveLevel) : waveHistory[i];
      const h = Math.max(minBarH, Math.min(maxBarH, minBarH + value * (maxBarH - minBarH)));
      const x = padX + i * step + (step - barW) / 2;
      const y = cy - h / 2;

      if (recording) {
        ctx.fillStyle = value > 0.06 ? '#c5f467' : '#3a5268';
      } else if (blob) {
        ctx.fillStyle = value > 0.06 ? '#9bc34e' : '#3a5268';
      } else {
        ctx.fillStyle = '#3a5268';
      }

      const r = Math.min(barW / 2, h / 2);
      ctx.beginPath();
      if (typeof ctx.roundRect === 'function') {
        ctx.roundRect(x, y, barW, h, r);
      } else {
        ctx.rect(x, y, barW, h);
      }
      ctx.fill();
    }
  }

  function readMicLevel() {
    if (!analyser || !timeDomainData) return 0;
    analyser.getByteTimeDomainData(timeDomainData);
    let sumSq = 0;
    let peak = 0;
    for (let i = 0; i < timeDomainData.length; i++) {
      const norm = (timeDomainData[i] - 128) / 128;
      const abs = Math.abs(norm);
      if (abs > peak) peak = abs;
      sumSq += norm * norm;
    }
    const rms = Math.sqrt(sumSq / timeDomainData.length);
    // Boost human speech sensitivity smoothly into 0..1
    const level = Math.min(1, Math.pow(Math.max(rms * 3.4, peak * 1.45), 0.75));
    return level < 0.025 ? 0 : level;
  }

  function startWaveformLoop(mediaStream) {
    stopWaveformLoop();
    waveHistory = new Array(BAR_COUNT).fill(0);
    rollingPeak = 0;
    lastSampleAt = performance.now();
    const AudioContextCtor = window.AudioContext || window.webkitAudioContext;
    if (!AudioContextCtor) {
      drawWaveform(0);
      return;
    }
    try {
      audioCtx = new AudioContextCtor();
      if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
      const source = audioCtx.createMediaStreamSource(mediaStream);
      analyser = audioCtx.createAnalyser();
      analyser.fftSize = 256;
      analyser.smoothingTimeConstant = 0.5;
      source.connect(analyser);
      timeDomainData = new Uint8Array(analyser.fftSize);
    } catch {
      drawWaveform(0);
      return;
    }

    const reducedMotion = typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const sampleIntervalMs = reducedMotion ? 120 : 55;

    const frame = now => {
      if (!recording) return;
      const level = readMicLevel();
      if (level > rollingPeak) rollingPeak = level;
      if (now - lastSampleAt >= sampleIntervalMs) {
        waveHistory.shift();
        waveHistory.push(rollingPeak);
        rollingPeak = 0;
        lastSampleAt = now;
      }
      drawWaveform(level);
      rafId = requestAnimationFrame(frame);
    };
    rafId = requestAnimationFrame(frame);
  }

  function stopWaveformLoop() {
    if (rafId) {
      cancelAnimationFrame(rafId);
      rafId = 0;
    }
    analyser = null;
    timeDomainData = null;
    if (audioCtx) {
      const ctxToClose = audioCtx;
      audioCtx = null;
      try { ctxToClose.close().catch(() => {}); } catch {}
    }
  }

  function stopStream() {
    stopWaveformLoop();
    if (stream) {
      stream.getTracks().forEach(track => { try { track.stop(); } catch {} });
      stream = null;
    }
  }
  function pickMimeType() {
    if (typeof MediaRecorder === 'undefined' || typeof MediaRecorder.isTypeSupported !== 'function') return '';
    const candidates = [
      'audio/webm;codecs=opus',
      'audio/webm',
      'audio/ogg;codecs=opus',
      'audio/mp4',
    ];
    return candidates.find(type => MediaRecorder.isTypeSupported(type)) || '';
  }
  function clearRecording(silent = false) {
    if (recording) stopRecording();
    blob = null;
    durationSec = 0;
    waveHistory = new Array(BAR_COUNT).fill(0);
    if (objectUrl) {
      try { URL.revokeObjectURL(objectUrl); } catch {}
      objectUrl = '';
    }
    previewAudio.pause();
    previewAudio.removeAttribute('src');
    previewAudio.load();
    previewBox.hidden = true;
    recordBtn.textContent = '🎙 Bắt đầu ghi âm';
    updateClock(0);
    drawWaveform(0);
    if (!silent) statusEl.textContent = 'Bấm nút bên trên để bắt đầu ghi âm lời nhắn của bạn.';
    window.upd?.();
  }
  function stopRecording() {
    clearInterval(tickTimer);
    tickTimer = null;
    if (recorder && recorder.state !== 'inactive') {
      try { recorder.stop(); } catch {}
    } else {
      recording = false;
      stopStream();
      recordBtn.classList.remove('is-recording');
      recordBtn.textContent = '🎙 Bắt đầu ghi âm';
      drawWaveform(0);
      window.upd?.();
    }
  }
  async function startRecording() {
    if (recording) return;
    if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === 'undefined') {
      statusEl.textContent = 'Trình duyệt của bạn không hỗ trợ ghi âm trực tiếp. Hãy dùng Chrome, Edge, Safari hoặc Firefox mới nhất.';
      return;
    }
    clearRecording(true);
    statusEl.textContent = 'Đang xin quyền truy cập micro…';
    try {
      stream = await navigator.mediaDevices.getUserMedia({
        audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true }
      });
    } catch {
      statusEl.textContent = 'Chưa được cấp quyền micro. Hãy cho phép trang web sử dụng micro rồi thử lại.';
      return;
    }
    chunks = [];
    const mimeType = pickMimeType();
    try {
      recorder = mimeType ? new MediaRecorder(stream, { mimeType, audioBitsPerSecond: 64000 }) : new MediaRecorder(stream);
    } catch {
      recorder = new MediaRecorder(stream);
    }
    recording = true;
    startedAt = Date.now();
    recordBtn.classList.add('is-recording');
    recordBtn.textContent = '⏹ Dừng ghi âm';
    statusEl.textContent = 'Đang ghi âm… Hãy nói vào micro và quan sát sóng âm bên dưới.';
    updateClock(0);
    startWaveformLoop(stream);
    window.upd?.();

    recorder.ondataavailable = event => {
      if (event.data && event.data.size > 0) chunks.push(event.data);
    };
    recorder.onstop = () => {
      clearInterval(tickTimer);
      tickTimer = null;
      recording = false;
      stopStream();
      recordBtn.classList.remove('is-recording');
      recordBtn.textContent = '🎙 Ghi âm mới';
      const elapsed = Math.min(maxSeconds(), Math.max(0, (Date.now() - startedAt) / 1000));
      const finalBlob = new Blob(chunks, { type: recorder?.mimeType || mimeType || 'audio/webm' });
      recorder = null;
      chunks = [];
      if (finalBlob.size < 100 || elapsed < 0.5) {
        waveHistory = new Array(BAR_COUNT).fill(0);
        drawWaveform(0);
        statusEl.textContent = 'Đoạn ghi âm quá ngắn. Hãy nói ít nhất 1 giây.';
        updateClock(0);
        window.upd?.();
        return;
      }
      blob = finalBlob;
      durationSec = Math.max(1, Math.min(maxSeconds(), Math.round(elapsed)));
      if (objectUrl) { try { URL.revokeObjectURL(objectUrl); } catch {} }
      objectUrl = URL.createObjectURL(blob);
      previewAudio.src = objectUrl;
      previewBox.hidden = false;
      updateClock(durationSec);
      drawWaveform(0);
      statusEl.textContent = 'Đã ghi xong ' + durationSec + ' giây. Bạn có thể nghe lại trước khi tạo lượt donate.';
      window.upd?.();
    };
    recorder.onerror = () => {
      statusEl.textContent = 'Ghi âm bị gián đoạn. Vui lòng thử lại.';
      stopRecording();
    };

    recorder.start(250);
    tickTimer = setInterval(() => {
      const elapsed = (Date.now() - startedAt) / 1000;
      updateClock(elapsed);
      if (elapsed >= maxSeconds()) stopRecording();
    }, 100);
  }

  recordBtn.addEventListener('click', () => {
    if (recording) stopRecording();
    else startRecording();
  });
  clearBtn?.addEventListener('click', () => clearRecording(false));
  window.addEventListener('resize', () => { if (!recording) drawWaveform(0); });
  window.addEventListener('pagehide', stopStream);

  async function upload(csrfToken) {
    if (!blob) throw new Error('Hãy ghi âm lời nhắn trước khi tạo lượt donate.');
    const ext = blob.type.includes('ogg') ? 'ogg' : (blob.type.includes('mp4') || blob.type.includes('aac') ? 'm4a' : 'webm');
    const fd = new FormData();
    fd.append('audio', blob, 'voice-note.' + ext);
    fd.append('seconds', String(durationSec || 1));
    const response = await fetch('voice-note.php', {
      method: 'POST',
      headers: { 'X-CSRF-Token': csrfToken || '' },
      body: fd,
    });
    const text = await response.text();
    let data;
    try { data = JSON.parse(text); } catch { throw new Error('Không thể tải bản ghi âm lên máy chủ.'); }
    if (!response.ok) throw new Error(data.error || 'Không tải được bản ghi âm.');
    return data;
  }

  updateClock(0);
  drawWaveform(0);
  window.CungVoiceRecorder = {
    hasRecording: () => !!blob && !recording,
    isRecording: () => recording,
    syncLimit: () => {
      if (!recording && !blob) updateClock(0);
      requestAnimationFrame(() => { if (!recording) drawWaveform(0); });
    },
    reset: () => clearRecording(false),
    upload,
  };
})();
