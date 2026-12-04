/* Browser audio recorder for voice message donations. */
(function () {
  'use strict';
  const recordBtn = document.getElementById('voiceRecordBtn');
  const clearBtn = document.getElementById('voiceClearBtn');
  const timerEl = document.getElementById('voiceTimer');
  const barEl = document.getElementById('voiceProgressBar');
  const previewBox = document.getElementById('voicePreviewBox');
  const previewAudio = document.getElementById('voicePreviewAudio');
  const statusEl = document.getElementById('voiceRecordStatus');
  if (!recordBtn || !timerEl || !barEl || !previewBox || !previewAudio || !statusEl) return;

  let recorder = null;
  let stream = null;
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
    barEl.style.width = (limit > 0 ? Math.min(100, (clamped / limit) * 100) : 0) + '%';
  }
  function stopStream() {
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
    if (objectUrl) {
      try { URL.revokeObjectURL(objectUrl); } catch {}
      objectUrl = '';
    }
    previewAudio.pause();
    previewAudio.removeAttribute('src');
    previewAudio.load();
    previewBox.hidden = true;
    updateClock(0);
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
    statusEl.textContent = 'Đang ghi âm… Bấm Dừng khi bạn nói xong.';
    updateClock(0);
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
  window.CungVoiceRecorder = {
    hasRecording: () => !!blob && !recording,
    isRecording: () => recording,
    syncLimit: () => { if (!recording && !blob) updateClock(0); },
    reset: () => clearRecording(false),
    upload,
  };
})();
