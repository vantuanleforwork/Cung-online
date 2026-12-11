'use strict';
const params=new URLSearchParams(location.search),K=params.get('k')||'',preview=params.get('preview')==='1';
const controls=params.get('controls')==='1',previewEffect=(params.get('effect')||'').trim();
const $=id=>document.getElementById(id);
const overlayClientId=(()=>{
  const bytes=new Uint8Array(16);
  if(globalThis.crypto?.getRandomValues)globalThis.crypto.getRandomValues(bytes);
  else for(let i=0;i<16;i++)bytes[i]=Math.floor(Math.random()*256);
  return Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('');
})();
let busy=false,demo=null,selectedPreviewTier=[1,2,3].includes(Number(params.get('tier')))?Number(params.get('tier')):1;
let pkLastDonation=0,pkPulseUntil=0,pkLoading=false;
function formatPkClock(sec){sec=Math.max(0,Math.floor(Number(sec)||0));const h=Math.floor(sec/3600),m=Math.floor((sec%3600)/60),s=sec%60,pad=n=>String(n).padStart(2,'0');return h>0?`${pad(h)}:${pad(m)}:${pad(s)}`:`${pad(m)}:${pad(s)}`}
async function refreshPk(){if(!K||preview||pkLoading)return;pkLoading=true;try{const r=await fetch('pk-status.php?k='+encodeURIComponent(K),{cache:'no-store'});if(!r.ok)return;const data=await r.json(),battle=data.battle,box=$('pkOverlay');if(data.layout||battle?.layout)window.CungPkLayout?.update(data.layout||battle.layout);if(!battle){box.hidden=true;return}box.hidden=false;$('pkClock').textContent='CÒN '+formatPkClock(battle.remaining_seconds);const total=Number(battle.total)||0;const fresh=Number(battle.last_donation?.id)||0;if(fresh&&fresh!==pkLastDonation){pkLastDonation=fresh;pkPulseUntil=Date.now()+5000}box.classList.toggle('pk-compact',Date.now()>=pkPulseUntil);const rows=(battle.options||[]).map(option=>{const row=document.createElement('div');row.className='pk-side';row.dataset.option=option.id;const img=document.createElement('img');img.src=option.image_path||'assets/van-tuan-le-logo.png';img.alt='';const name=document.createElement('strong');name.textContent=option.name;const amount=document.createElement('small');amount.textContent=Number(option.total).toLocaleString('vi-VN')+'đ';const bar=document.createElement('div');bar.className='pk-bar';const fill=document.createElement('i');fill.style.width=(total?option.total/total*100:0)+'%';bar.append(fill);row.append(img,name,amount,bar);return row});$('pkSides').replaceChildren(...rows);window.CungPkLayout?.apply();if(fresh===pkLastDonation&&Date.now()<pkPulseUntil){const pulse=$('pkSides').querySelector('[data-option="'+battle.last_donation.pk_option_id+'"]');if(pulse)pulse.classList.add('pk-pulse')}}catch(error){}finally{pkLoading=false}}
if(K&&!preview){refreshPk();setInterval(refreshPk,2000)}
function previewPk(){const box=$('pkOverlay');if(!box)return;box.hidden=false;box.classList.remove('pk-compact');$('pkClock').textContent='CÒN 04:12';const demo=[{id:1,name:'Đội Rồng',image_path:'assets/van-tuan-le-logo.png',total:180000},{id:2,name:'Đội Hổ',image_path:'assets/van-tuan-le-logo.png',total:95000}],total=275000;$('pkSides').replaceChildren(...demo.map(option=>{const row=document.createElement('div');row.className='pk-side pk-pulse';row.dataset.option=option.id;const img=document.createElement('img');img.src=option.image_path;const name=document.createElement('strong');name.textContent=option.name;const amount=document.createElement('small');amount.textContent=option.total.toLocaleString('vi-VN')+'đ';const bar=document.createElement('div');bar.className='pk-bar';const fill=document.createElement('i');fill.style.width=option.total/total*100+'%';bar.append(fill);row.append(img,name,amount,bar);return row}));window.CungPkLayout?.apply();setTimeout(()=>{box.classList.add('pk-compact');window.CungPkLayout?.apply()},5000)}
if(preview&&params.get('pk')==='1')previewPk();
function sleep(ms,signal){
  return new Promise((resolve,reject)=>{
    if(signal?.aborted)return reject(new DOMException('Lease lost','AbortError'));
    const finish=()=>{signal?.removeEventListener('abort',cancel);resolve()};
    const timer=setTimeout(finish,ms),cancel=()=>{clearTimeout(timer);reject(new DOMException('Lease lost','AbortError'))};
    signal?.addEventListener('abort',cancel,{once:true});
  });
}
let noticeKind='';
function notice(text,kind='general'){
  if(!preview&&!controls){console.warn('Donate overlay:',text);return}
  noticeKind=kind;$('audioTools').hidden=false;$('notice').textContent=text;
}
function clearNotice(kind){
  if(noticeKind!==kind)return;
  noticeKind='';$('notice').textContent='';$('audioTools').hidden=!controls;
}
function noticeError(error,fallback,kind='general'){
  const message=String(error?.message||'');
  const text=error?.name==='AbortError'||/signal is aborted|aborted without reason/i.test(message)?fallback:(message||fallback);
  notice(text,kind);
}
async function request(url,body={},signal,timeoutMs=25000){
  const started=Date.now();
  const controller=new AbortController(),cancel=()=>controller.abort(),timer=setTimeout(cancel,timeoutMs);
  signal?.addEventListener('abort',cancel,{once:true});
  try{
    if(signal?.aborted)cancel();
    const response=await fetch(url+'?k='+encodeURIComponent(K),{method:'POST',cache:'no-store',headers:{'Content-Type':'application/json'},body:JSON.stringify(body),signal:controller.signal});
    if(!response.headers.get('Content-Type')?.includes('application/json')){
      throw Object.assign(new Error(`Máy chủ trả trang HTML cho ${url} (HTTP ${response.status}). Kiểm tra cPanel/Cloudflare và đường dẫn overlay.`),{status:response.status});
    }
    let data;
    try{data=await response.json()}catch(error){
      throw new Error(`JSON từ ${url} không hợp lệ (HTTP ${response.status}). Kiểm tra lỗi PHP trên hosting.`);
    }
    return {response,data,elapsed:Date.now()-started};
  }finally{clearTimeout(timer);signal?.removeEventListener('abort',cancel)}
}
function startLease(d){
  const controller=new AbortController(),ttl=Math.max(30,Number(d.lease_seconds)||60)*1000;
  let timer,expiry,closed=false;
  const expire=()=>{if(!closed)controller.abort()};
  const resetExpiry=(remaining=ttl)=>{clearTimeout(expiry);if(remaining<=3000)expire();else expiry=setTimeout(expire,remaining-3000)};
  async function renew(){
    if(closed||controller.signal.aborted)return;
    let delay=Math.min(15000,ttl/3);
    try{
      const {response,data,elapsed}=await request('renew.php',{id:d.id,claim_token:d.claim_token,client_id:overlayClientId},controller.signal);
      if(response.status===409||response.status===403){expire();return}
      if(response.ok&&data.success)resetExpiry(ttl-elapsed);else delay=2000;
    }catch(error){delay=2000}
    if(!closed&&!controller.signal.aborted)timer=setTimeout(renew,delay);
  }
  resetExpiry(d.lease_remaining_ms??ttl);timer=setTimeout(renew,Math.min(15000,ttl/3));
  return {signal:controller.signal,close(){closed=true;clearTimeout(timer);clearTimeout(expiry);controller.abort()}};
}
function donationTier(d){return Math.max(1,Math.min(3,Number(d.tier)||1))}
async function playTierIntro(d,signal){
  const tier=donationTier(d),intro=$('tierIntro');
  intro.hidden=true;intro.className='tier-intro';
  if(d?.effect?.disabled||d?.effect?.key==='none'||tier<2)return;
  const fxTitle=typeof d?.effect?.name==='string'&&d.effect.name.trim()?d.effect.name.trim().toLocaleUpperCase('vi-VN'):(tier===2?'HIỆU ỨNG MỐC 1':'HIỆU ỨNG MỐC 2');
  $('introKicker').textContent=tier===2?'MỐC 1':'MỐC 2';
  $('introTitle').textContent=fxTitle;
  void intro.offsetWidth;intro.hidden=false;intro.className='tier-intro tier-'+tier;
  const reduced=!document.body.classList.contains('force-motion')&&typeof matchMedia==='function'&&matchMedia('(prefers-reduced-motion: reduce)').matches;
  try{await sleep(reduced?120:(tier===2?2800:3800),signal)}
  finally{intro.hidden=true;intro.className='tier-intro'}
}
globalThis.playTierIntro=playTierIntro;
function render(d){
  const tier=donationTier(d);
  $('donorName').textContent=d.name||'Giấu tên';
  const avatar=$('avatar'),initial=Array.from((d.name||'Giấu tên').trim())[0]?.toLocaleUpperCase('vi-VN')||'A';
  avatar.replaceChildren();
  let avatarUrl='';
  if(typeof d.donor_avatar==='string'&&d.donor_avatar.trim())try{
    const url=new URL(d.donor_avatar,location.href);
    const local=url.origin===location.origin&&/\/uploads\/avatars\/[a-f0-9]{40}\.(jpg|png|webp)$/.test(url.pathname);
    const google=url.protocol==='https:'&&/(^|\.)googleusercontent\.com$/i.test(url.hostname);
    if(local||google)avatarUrl=url.href;
  }catch(error){}
  if(avatarUrl){
    const img=document.createElement('img');img.src=avatarUrl;img.alt='';img.referrerPolicy='no-referrer';img.decoding='async';
    img.addEventListener('error',()=>{avatar.replaceChildren();avatar.textContent=initial},{once:true});avatar.append(img);
  }else avatar.textContent=initial;
  $('donorLevel').textContent='VIP'+Math.max(0,Number(d.donor_level)||0);
  $('donationAmount').textContent=Number(d.paid_amount).toLocaleString('vi-VN');
  $('donationAmount').style.fontSize=String(d.paid_amount).length>10?'32px':'';
  if(d.roulette){
    const winner=d.roulette.options[d.roulette.winner];
    $('donorMessage').textContent='Đã mua vòng quay '+d.roulette.name+
      (winner?' và nhận được '+winner:'')+(d.message?'\n'+d.message:'');
  }else if(d.voice_note_url){
    $('donorMessage').textContent='🎙 Tin nhắn ghi âm'+(d.voice_note_seconds?' ('+d.voice_note_seconds+' giây)':'');
  }else if(d.donation_kind==='music'){
    renderMusicMessage(d);
  }else $('donorMessage').textContent=d.message||'Cảm ơn bạn đã ủng hộ kênh!';
  $('stage').dataset.tier=String(tier);$('stage').style.setProperty('--duration',displaySeconds(d)+'s');
  globalThis.CungLayout?.apply(d.speech?.overlay);
}
function renderMusicMessage(d){
  const order=d.music_title?'Đã order bài '+d.music_title:'Đã order nhạc YouTube';
  $('donorMessage').textContent=order+(d.message?'\n'+d.message:'');
}
function displaySeconds(d){return Math.max(8,Math.min(30,Number(d.speech?.display_seconds)||8))}
function showDonorSkin(skin){
  const image=$('donorSkin');
  if(!image)return;
  image.hidden=true;image.removeAttribute('src');
  if(typeof skin?.url!=='string'||!/^(?:assets\/skins\/[a-z0-9-]+|uploads\/skins\/gif-[0-9]+)\.gif$/.test(skin.url))return;
  image.alt=skin.name||'';
  image.onerror=()=>{image.hidden=true};
  image.src=skin.url;
  image.hidden=false;
}
const apiSpeech=d=>['fpt','elevenlabs','custom_api'].includes(d.speech?.provider);
async function prepareSpeech(d,signal){
  const enabled=d.speech?.enabled&&d.speech.volume!==0;
  const needsAudio=enabled&&apiSpeech(d);
  const needsTitle=!preview&&d.donation_kind==='music'&&d.music_request_id&&!d.music_title;
  if(enabled&&d.roulette&&!needsAudio){
    if(preview)return false;
    throw new Error('Chọn giọng đọc qua API trong quản trị để đọc lượt quay trên OBS.');
  }
  if((!needsAudio&&!needsTitle)||d.audio_url)return enabled;
  const deadline=Date.now()+(needsAudio?180000:6000);
  const ttsPayload=preview?{preview:true,tier:d.tier,amount:d.paid_amount,voice_id:d.selected_voice_id||d.speech?.custom_voice_id||d.speech?.eleven_voice_id||'',message:d.message||'',name:d.name||''}:{id:d.id,claim_token:d.claim_token};
  if(preview&&d.roulette)ttsPayload.roulette_preview=true;
  let lastError;
  while(Date.now()<deadline){
    try{
      const {response,data}=await request('tts.php',ttsPayload,signal,Math.min(33000,deadline-Date.now()));
      if(signal?.aborted)throw new DOMException('Lease lost','AbortError');
      if(d.donation_kind==='music'&&typeof data.speech_text==='string'){
        d.speech_text=data.speech_text;
        d.music_title=data.music_title;
        renderMusicMessage(d);
      }
      if(data.disabled)return false;
      if(!response.ok)throw Object.assign(new Error(data.error||'Không tạo được giọng đọc.'),{status:response.status});
      if(!needsAudio&&response.status!==202)return enabled;
      if(data.audio_url){d.audio_url=data.audio_url;return true}
      lastError=null;
    }catch(error){
      const transient=['AbortError','TypeError'].includes(error.name)||[408,429,502,504].includes(error.status);
      if(signal?.aborted||!transient)throw error;
      lastError=error;
    }
    const remaining=deadline-Date.now();
    if(remaining>0)await sleep(Math.min(lastError?2000:1000,remaining),signal);
  }
  throw lastError||new Error('Giọng đọc chưa sẵn sàng. Kiểm tra kết nối hoặc bộ nhớ giọng trong admin.');
}
async function speak(d,signal,ready){
  const hasVoiceNote=!!d.voice_note_url;
  const speechActive=!!(d.speech?.enabled&&d.speech.volume!==0);
  if(!speechActive&&!hasVoiceNote)return;
  let speechReady=false;
  if(speechActive)speechReady=await (ready ?? prepareSpeech(d,signal));
  if(!speechReady&&!hasVoiceNote)return;
  $('speechState').classList.add('is-speaking');
  try{
    if(speechReady){
      $('speechLabel').textContent='ĐANG ĐỌC LỜI NHẮN';
      await CungSpeech.read(d,{signal,loadTimeoutMs:30000,refreshAudio:async remaining=>{
        const payload=preview?{preview:true,tier:d.tier,amount:d.paid_amount,voice_id:d.selected_voice_id||d.speech?.custom_voice_id||d.speech?.eleven_voice_id||'',message:d.message||'',name:d.name||'',refresh_audio:true}:{id:d.id,claim_token:d.claim_token,refresh_audio:true};
        if(preview&&d.roulette)payload.roulette_preview=true;
        const {response,data}=await request('tts.php',payload,signal,Math.min(25000,remaining));
        if(response.ok&&data.audio_url)d.audio_url=data.audio_url;
      }});
      clearNotice('speech');
    }
    if(hasVoiceNote&&!signal?.aborted){
      $('speechLabel').textContent='ĐANG PHÁT GHI ÂM';
      const vol=d.speech&&Number.isFinite(Number(d.speech.volume))&&Number(d.speech.volume)>0?Number(d.speech.volume):1;
      await CungSpeech.playUrl(d.voice_note_url,{signal,volume:vol,loadTimeoutMs:15000});
    }
  }finally{$('speechState').classList.remove('is-speaking');$('speechLabel').textContent='LỜI NHẮN'}
}
async function play(d){
  const lease=preview?{signal:new AbortController().signal,close(){}}:startLease(d);
  $('stage').classList.remove('is-visible');
  if(!d.roulette)render(d);

  try{
    // One preparation task per donation, shared by preload and playback.
    const ready=prepareSpeech(d,lease.signal).catch(error=>{
      if(!lease.signal.aborted)noticeError(error,'Không chuẩn bị được giọng đọc donate. Bỏ qua giọng để tiếp tục hàng đợi.','speech');
      return !lease.signal.aborted&&d.donation_kind==='music'&&!apiSpeech(d)&&d.speech?.enabled&&d.speech.volume!==0;
    });
    await globalThis.CungSFX?.donateAlert?.(d.donate_sound_url,lease.signal,{
      useTing:!!d.roulette||donationTier(d)===1,
      bellAllowed:Number(d.paid_amount)>=50000,
      level:Number(d.donate_sound_volume??100)/100
    });
    if(d.roulette){
      await globalThis.CungRoulette.play(d.roulette,lease.signal);
    }else{
      await (globalThis.playTierIntro||playTierIntro)(d,lease.signal);
    }
    if(lease.signal.aborted)return false;
    if(d.roulette)render(d);
    showDonorSkin(d.donor_skin);
    globalThis.CungLayout?.apply(d.speech?.overlay);
    void $('stage').offsetWidth;$('stage').classList.add('is-visible');
    await sleep(700,lease.signal);
    const reading=speak(d,lease.signal,ready).catch(error=>{
      if(lease.signal.aborted)throw error;
      noticeError(error,'Không phát được giọng đọc.','speech');
    });
    await Promise.all([sleep(displaySeconds(d)*1000,lease.signal),reading]);
    if(lease.signal.aborted)return false;
    if(!preview){$('stage').classList.remove('is-visible');await sleep(700,lease.signal)}
    // Keep renewing the claim during acknowledgement retries, otherwise an
    // expired lease can let another OBS source replay an already completed alert.
    if(!preview){rememberCompletion(d);await acknowledge(d,lease.signal)}
    return true;
  }catch(error){
    $('stage').classList.remove('is-visible');
    noticeError(error,'Kết nối giữ lượt bị gián đoạn. Đang kết nối lại hàng đợi.','queue');
    return false;
  }finally{if(!preview)showDonorSkin(null);lease.close();CungSpeech.stop();$('speechState').classList.remove('is-speaking')}
}
globalThis.play=play;
const completionKey='cung-overlay-completed:'+K;
let completedDonation=null;
function rememberCompletion(d){
  completedDonation={id:d.id,claim_token:d.claim_token};
  try{sessionStorage.setItem(completionKey,JSON.stringify(completedDonation))}catch(error){}
}
function pendingCompletion(){
  try{return completedDonation||JSON.parse(sessionStorage.getItem(completionKey)||'null')}catch(error){return completedDonation}
}
async function acknowledge(d,signal){
  for(;;){
    let result;
    try{
      result=await request('ack.php',{id:d.id,claim_token:d.claim_token,client_id:overlayClientId},signal);
    }catch(error){if(signal?.aborted)throw error}
    if(result){
      const {response,data}=result;
      if((response.ok&&data.success)||response.status===409){
        completedDonation=null;
        try{sessionStorage.removeItem(completionKey)}catch(error){}
        return;
      }
      if(response.status===403)throw new Error('Khóa overlay không đúng. Kiểm tra lại đường dẫn trong OBS.');
    }
    await sleep(2000,signal);
  }
}
async function getDemo(){
  let value;
  const customVoice=params.get('voice_id')||params.get('voice')||'';
  if(!K)value={name:'Nguyễn Văn An',paid_amount:10000,tier:1,message:'Chúc kênh livestream phát triển thuận lợi, vạn sự như ý!',speech_text:'Nguyễn Văn An đã donate mười nghìn đồng. Với lời nhắn: Chúc kênh livestream phát triển thuận lợi, vạn sự như ý!',speech:{enabled:true,provider:'browser',rate:1,volume:1,display_seconds:8}};
  else{
    const reqBody={tier:selectedPreviewTier,amount:{1:10000,2:50000,3:200000}[selectedPreviewTier]||10000,voice_id:customVoice,effect:previewEffect};
    const {response,data}=await request('overlay-settings.php',reqBody);
    if(!response.ok)throw new Error(data.error||'Không đọc được cấu hình.');
    value=data.demo;
  }
  if(preview){
    value.tier=previewEffect&&selectedPreviewTier<2?2:selectedPreviewTier;
    if(!K){
      value.paid_amount={1:10000,2:50000,3:200000}[value.tier];
      if(previewEffect&&globalThis.CungCinemaCatalog?.[previewEffect]){
        value.effect={key:previewEffect,...globalThis.CungCinemaCatalog[previewEffect]};
      }
    }
    if(customVoice)value.selected_voice_id=customVoice;
    if(params.get('roulette')==='1'){
      value.roulette={name:'Thử thách mẫu',options:['Chọn bài nhạc','Lời chúc trên live','Thêm một thử thách','Gửi lời nhắn'],winner:2};
      const amount=Number(value.paid_amount).toLocaleString('vi-VN');
      value.speech_text=value.name+' đã donate '+amount+' đồng mua vòng quay '+value.roulette.name+
        ' và nhận được '+value.roulette.options[value.roulette.winner]+'.'+(value.message?' Với lời nhắn: '+value.message:'');
    }
  }
  return value;
}
async function test(){
  if(busy){notice('Hãy chờ lượt hiện tại phát xong để nghe thử.');return}
  busy=true;$('previewPlay').disabled=$('enableAudio').disabled=true;
  try{
    demo=await getDemo();
    if(preview)await (globalThis.play||play)(demo);
    else {
      // Preview requests never claim or acknowledge real queue entries.
      if(['fpt','elevenlabs','custom_api'].includes(demo.speech?.provider)){
        const deadline=Date.now()+180000;
        while(!demo.audio_url){
          const {response,data}=await request('tts.php',{
            preview:true,
            tier:demo.tier,
            amount:demo.paid_amount,
            voice_id:demo.selected_voice_id||demo.speech?.custom_voice_id||demo.speech?.eleven_voice_id||'',
            message:demo.message||'',
            name:demo.name||''
          });
          if(!response.ok)throw new Error(data.error||'Chưa tạo được giọng.');
          demo.audio_url=data.audio_url;
          if(!demo.audio_url){if(Date.now()>deadline)throw new Error('Giọng vẫn đang tạo. Kiểm tra lịch sử dịch vụ rồi bấm thử lại.');await sleep(3000)}
        }
      }
      await CungSpeech.read(demo);
      $('notice').textContent='Đã nghe thử. Có thể ẩn bảng này bằng cách bỏ controls=1 khỏi URL và tải lại overlay.';
    }
  }catch(error){noticeError(error,'Không nghe thử được giọng đọc.')}
  finally{busy=false;$('previewPlay').disabled=$('enableAudio').disabled=false}
}
async function loop(){
  for(;;){
    if(busy){await sleep(250);continue}
    busy=true;
    try{
      // Recover a completed alert after an OBS reload before claiming any item.
      const completed=pendingCompletion();
      if(completed)await acknowledge(completed);
      const {response,data,elapsed}=await request('poll.php',{client_id:overlayClientId});
      if(response.status===403){notice('Khóa overlay không đúng. Kiểm tra OVERLAY_KEY trong đường dẫn.');return}
      if(!response.ok)throw new Error('Chưa kết nối được hàng đợi. Kiểm tra cấu hình và migration 003.');
      clearNotice('queue');
      for(const d of data){d.lease_remaining_ms=Math.max(0,(Number(d.lease_seconds)||60)*1000-elapsed);await (globalThis.play||play)(d)}
    }catch(error){noticeError(error,'Mất kết nối hàng đợi, đang thử lại…','queue')}
    finally{busy=false}
    await sleep(2000);
  }
}
$('previewPlay').addEventListener('click',test);$('enableAudio').addEventListener('click',test);
document.querySelectorAll('[data-preview-tier]').forEach(button=>{
  const sync=()=>button.setAttribute('aria-pressed',String(Number(button.dataset.previewTier)===selectedPreviewTier));sync();
  button.addEventListener('click',()=>{selectedPreviewTier=Number(button.dataset.previewTier);document.querySelectorAll('[data-preview-tier]').forEach(item=>item.setAttribute('aria-pressed',String(Number(item.dataset.previewTier)===selectedPreviewTier)));test()});
});
window.addEventListener('pagehide',()=>CungSpeech.stop());
if(preview){
  document.body.classList.add('preview');if(params.get('motion')==='1')document.body.classList.add('force-motion');$('previewTools').hidden=false;
  if(params.get('autoplay')==='1'){$('previewTools').hidden=true;test()}
  else getDemo().then(d=>{demo=d;render(d);$('stage').classList.add('is-visible')}).catch(error=>noticeError(error,'Không đọc được cấu hình overlay.'));
}else if(!K)notice('Thiếu khóa overlay. Thêm ?k=OVERLAY_KEY vào đường dẫn.');
else{document.body.classList.add('force-motion');if(controls)notice('Bấm nghe thử trước khi phát live.');loop()}
