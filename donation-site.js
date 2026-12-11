/* Shared donation modes and read-only music queue on the public page. */
(function () {
  'use strict';
  const state = window.CungDonate = {ready:false,kind:'message',messageMode:'text',testAccount:false,settings:{message_min:10000,tier2_min:50000,tier3_min:200000,music_min:50000,music_enabled:true,music_seconds:180,voice_enabled:true,voice_min:50000,voice_max_seconds:15}};
  const wheelSelect = document.getElementById('rouletteWheel');
  const pkSelect = document.getElementById('pkOption');
  const odds = document.getElementById('rouletteOdds');
  const oddsList = document.getElementById('rouletteOddsList');
  const percent = new Intl.NumberFormat('vi-VN', {style:'percent',maximumFractionDigits:2});
  const selectedWheel = () => (state.settings.wheels || []).find(wheel => String(wheel.id) === wheelSelect?.value);
  state.minimum = () => Number(state.kind === 'roulette' ? selectedWheel()?.minimum ?? 50000001 : state.kind === 'pk' ? state.settings.pk_min : state.kind === 'music' ? state.settings.music_min : (state.messageMode === 'voice' ? (state.settings.voice_min ?? 50000) : state.settings.message_min));
  state.videoID = link => {
    let url;
    try { url = new URL(link.trim()); } catch { throw new Error('Chỉ nhận link YouTube.'); }
    if (url.protocol !== 'https:' || !['www.youtube.com','youtu.be'].includes(url.hostname) || url.username || url.password || url.port) throw new Error('Chỉ nhận link YouTube bắt đầu bằng https://www.youtube.com/ hoặc https://youtu.be/.');
    let id = '';
    if (url.hostname === 'youtu.be') id = url.pathname.slice(1);
    else if (url.pathname === '/watch') id = url.searchParams.get('v') || '';
    else id = url.pathname.match(/^\/(?:shorts|live|embed)\/([A-Za-z0-9_-]{11})\/?$/)?.[1] || '';
    if (!/^[A-Za-z0-9_-]{11}$/.test(id)) throw new Error('Link YouTube phải trỏ đến một video cụ thể.');
    return id;
  };
  state.musicLink = (id, title) => {
    if (!/^[A-Za-z0-9_-]{11}$/.test(id || '')) return document.createTextNode(title);
    const link = document.createElement('a');
    link.className = 'music-title-link';
    link.href = 'https://www.youtube.com/watch?v='+id;
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    link.textContent = title;
    return link;
  };
  const buttons = [...document.querySelectorAll('[data-donation-kind]')];
  const modeButtons = [...document.querySelectorAll('[data-message-mode]')];
  const modeTabs = document.getElementById('messageModeTabs');
  const textPanel = document.getElementById('textMessagePanel');
  const voicePanel = document.getElementById('voiceMessagePanel');
  const field = document.getElementById('musicLinkField');
  let loading = false;
  let queueItems = '';
  function refreshForm(resetToMinimum = false) {
    buttons.forEach(button => {
      const active = button.dataset.donationKind === state.kind;
      button.setAttribute('aria-selected',String(active));
      button.tabIndex = active ? 0 : -1;
    });
    document.getElementById('donationFields').setAttribute('aria-labelledby','donation-tab-'+state.kind);
    const music = state.kind === 'music';
    const roulette = state.kind === 'roulette';
    const pk = state.kind === 'pk';
    const messageKind = state.kind === 'message';
    const voiceAllowed = state.settings.voice_enabled !== false || state.testAccount;
    const voiceTabBtn = document.getElementById('message-mode-voice');
    if (voiceTabBtn) voiceTabBtn.hidden = !voiceAllowed;
    if (!messageKind || !voiceAllowed) state.messageMode = 'text';
    const voiceMode = messageKind && state.messageMode === 'voice';
    if (modeTabs) modeTabs.hidden = !messageKind;
    modeButtons.forEach(btn => {
      const active = btn.dataset.messageMode === state.messageMode;
      btn.setAttribute('aria-selected', String(active));
      btn.tabIndex = active ? 0 : -1;
    });
    if (textPanel) textPanel.hidden = voiceMode;
    if (voicePanel) voicePanel.hidden = !voiceMode;
    const voiceRule = document.getElementById('voiceNoteRule');
    if (voiceRule) {
      const vMin = Number(state.settings.voice_min || 50000).toLocaleString('vi-VN');
      const vMax = Number(state.settings.voice_max_seconds || 15);
      voiceRule.textContent = 'Tối thiểu ' + vMin + 'đ · Ghi âm tối đa ' + vMax + ' giây.' + (!state.settings.voice_enabled && state.testAccount ? ' (Chế độ test)' : '');
    }
    window.CungVoiceRecorder?.syncLimit?.();
    const options = roulette ? selectedWheel()?.options || [] : [];
    odds.hidden = !options.length;
    oddsList.replaceChildren(...options.map(option => {
      const row = document.createElement('div');
      const label = document.createElement('dt');
      const chance = document.createElement('dd');
      label.textContent = option.label;
      chance.textContent = option.chance > 0 && option.chance < .00005 ? '<0,01%' : percent.format(option.chance);
      row.append(label,chance);
      return row;
    }));
    field.hidden = !music;
    const effectBox = document.querySelector('.voice-select-box');
    if (effectBox) effectBox.hidden = !messageKind;
    const rouletteField = document.getElementById('rouletteField');
    if (rouletteField) rouletteField.hidden = !roulette;
    const pkField = document.getElementById('pkField');
    if (pkField) pkField.hidden = !pk;
    const cryptoMode = document.querySelector('input[name="payment_method"]:checked')?.value === 'nowpayments';
    const currentAmt = Number(String(document.getElementById('amt').value || '').replace(/\./g, ''));
    const fmtAmt = n => String(Math.max(0, Math.floor(Number(n) || 0))).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const amount = document.getElementById('amt');
    if (roulette) {
      document.getElementById('rouletteRule').textContent = 'Tối thiểu '+state.minimum().toLocaleString('vi-VN')+'đ mỗi lượt';
    }
    if (!cryptoMode) {
      if (resetToMinimum || !Number.isFinite(currentAmt) || currentAmt < state.minimum()) {
        amount.value = fmtAmt(state.minimum());
      }
    } else if (resetToMinimum) {
      const rate = Number(state.settings?.usdt_vnd_rate) > 0 ? Number(state.settings.usdt_vnd_rate) : 26000;
      const baseMin = Number(state.settings?.usdt_min) > 0 ? Number(state.settings.usdt_min) : 7.5;
      amount.value = String(Math.max(baseMin, Math.ceil((state.minimum() / rate) * 10) / 10));
    }
    if (pk) document.getElementById('pkRule').textContent = 'Tối thiểu '+state.minimum().toLocaleString('vi-VN')+'đ · PK diễn ra '+Math.round(Number(state.settings.pk_duration)/60)+' phút';
    document.getElementById('musicRule').textContent = 'Tối thiểu '+state.minimum().toLocaleString('vi-VN')+'đ · Tối đa '+state.settings.music_seconds+' giây/bài · Chỉ phát sau khi quản trị viên kiểm tra quyền sử dụng.'+(!state.settings.music_enabled&&!state.testAccount?' · Hiện tạm dừng nhận nhạc.':'');
    if (window.upd) window.upd();
  }
  buttons.forEach(button => button.addEventListener('click', () => {
    state.kind = button.dataset.donationKind;
    refreshForm(true);
  }));
  modeButtons.forEach(button => button.addEventListener('click', () => {
    state.messageMode = button.dataset.messageMode === 'voice' ? 'voice' : 'text';
    refreshForm(true);
  }));
  buttons.forEach(button => button.addEventListener('keydown', event => {
    let target;
    const visible = buttons.filter(item => !item.hidden);
    const current = visible.indexOf(button);
    if (event.key === 'ArrowRight') target = visible[(current+1)%visible.length];
    if (event.key === 'ArrowLeft') target = visible[(current+visible.length-1)%visible.length];
    if (event.key === 'Home') target = visible[0];
    if (event.key === 'End') target = visible[visible.length-1];
    if (!target) return;
    event.preventDefault(); target.click(); target.focus();
  }));
  wheelSelect?.addEventListener('change', () => refreshForm(true));
  async function loadQueue() {
    if (loading || document.hidden) return;
    loading = true;
    const status = document.getElementById('musicQueueStatus');
    try {
      const response = await fetch('music-queue.php',{cache:'no-store'});
      if (!response.ok) throw new Error('Chưa tải được hàng đợi nhạc.');
      const data = await response.json();
      const items = JSON.stringify([data.items,data.approval_required]);
      if (items !== queueItems) {
        const list = document.getElementById('musicQueueList');
        const rows = data.items.map(song => {
          const row = document.createElement('li'); row.className = 'music-queue-row';
          const text = document.createElement('div');
          const link = state.musicLink(song.video_id, song.title || 'Đang lấy tên bài…');
          const person = document.createElement('small'); person.textContent = song.donation_id === null ? 'Thêm bởi quản trị viên' : song.name+' · '+Number(song.paid_amount).toLocaleString('vi-VN')+'đ';
          text.append(link,person);
          const badge = document.createElement('span'); badge.textContent = song.state === 'playing' ? 'Đang phát' : (data.approval_required!==false&&!Number(song.approved) ? 'Chờ duyệt' : 'Chờ phát');
          row.append(text,badge);
          return row;
        });
        list.replaceChildren(...rows);
        queueItems = items;
      }
      const message = !data.items.length ? 'Hiện không có bài nhạc nào được order.' :
        data.paused ? 'Hàng đợi đang tạm dừng.' :
          'Thứ tự '+(data.order === 'amount' ? 'ưu tiên số tiền donate' : 'thanh toán trước phát trước');
      if (status.textContent !== message) status.textContent = message;
    } catch (error) { status.textContent = error.message; }
    finally { loading = false; }
  }
  state.loadQueue = loadQueue;
  fetch('donation-settings.php',{cache:'no-store'}).then(async response => {
    if (!response.ok) throw new Error('Chưa tải được mức donate. Vui lòng tải lại trang hoặc liên hệ quản trị.');
    state.settings = await response.json(); state.ready = true;
    const wheels = state.settings.wheels || [];
    if (wheelSelect) wheelSelect.replaceChildren(...wheels.map(wheel => new Option(wheel.name, wheel.id)));
    const wheelTab = document.getElementById('donation-tab-roulette');
    if (wheelTab) wheelTab.hidden = wheels.length === 0;
    const pkTab = document.getElementById('donation-tab-pk');
    const pkOptions = state.settings.pk_options || [];
    if (pkSelect) pkSelect.replaceChildren(...pkOptions.map(option => new Option(option.name, option.id)));
    if (pkTab) pkTab.hidden = (!state.settings.pk_enabled && !state.testAccount) || pkOptions.length < 2;
    const cryptoSelected = document.querySelector?.('input[name="payment_method"]:checked')?.value === 'nowpayments';
    if (!cryptoSelected) {
      const quick = document.querySelectorAll('.q button');
      const amounts = [Number(state.settings.message_min || 8000), Number(state.settings.tier2_min || 50000), Number(state.settings.tier3_min || 200000)];
      const fmtAmt = n => String(Math.max(0, Math.floor(Number(n) || 0))).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
      quick.forEach((btn, index) => {
        const value = amounts[index];
        btn.hidden = value === undefined;
        if (value === undefined) return;
        btn.dataset.v = String(value);
        btn.textContent = fmtAmt(value);
      });
      document.getElementById('amt').value = fmtAmt(state.minimum());
    }
    refreshForm(true);
  }).catch(error => { document.getElementById('err').textContent = error.message; });
  loadQueue();
  setInterval(loadQueue,10000);
  document.addEventListener('visibilitychange',loadQueue);
  window.addEventListener('donation:paid',loadQueue);
  let pkLoading = false;
  function formatPkClock(sec){sec=Math.max(0,Math.floor(Number(sec)||0));const h=Math.floor(sec/3600),m=Math.floor((sec%3600)/60),s=sec%60,pad=n=>String(n).padStart(2,'0');return h>0?`${pad(h)}:${pad(m)}:${pad(s)}`:`${pad(m)}:${pad(s)}`}
  async function loadPkProgress(){if(pkLoading||document.hidden)return;pkLoading=true;try{const response=await fetch('pk-progress.php',{cache:'no-store'});if(!response.ok)return;const battle=(await response.json()).battle,section=document.getElementById('pkProgressSection');if(!battle){section.hidden=true;return}section.hidden=false;const total=Number(battle.total)||0;document.getElementById('pkProgressStatus').textContent='Còn '+formatPkClock(battle.remaining_seconds);document.getElementById('pkProgressSides').replaceChildren(...(battle.options||[]).map(option=>{const row=document.createElement('div');row.className='pk-public-row';const label=document.createElement('strong');label.textContent=option.name+' · '+Number(option.total).toLocaleString('vi-VN')+'đ';const bar=document.createElement('div');bar.className='pk-public-bar';const fill=document.createElement('i');fill.style.width=(total?option.total/total*100:0)+'%';bar.append(label,fill);row.append(bar);return row}))}catch(error){}finally{pkLoading=false}}
  loadPkProgress();setInterval(loadPkProgress,5000);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)loadPkProgress()});
  window.addEventListener('donation:paid',loadPkProgress);
})();
