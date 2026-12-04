'use strict';
const form=document.getElementById('speechForm'),button=document.getElementById('testVoice'),feedback=document.getElementById('voiceFeedback');
let previewController=null;
async function voiceAction(body,signal){
  const controller=new AbortController(),cancel=()=>controller.abort(),timer=setTimeout(cancel,25000);
  signal?.addEventListener('abort',cancel,{once:true});
  try{
    if(signal?.aborted)cancel();
    const response=await fetch('admin.php',{method:'POST',body,signal:controller.signal});
    if(!response.headers.get('Content-Type')?.includes('application/json'))throw new Error('Phiên quản trị đã hết hạn hoặc máy chủ lỗi. Tải lại trang và đăng nhập để thử lại.');
    const result=await response.json();
    if(!response.ok)throw new Error(result.error||'Chưa kết nối được dịch vụ giọng.');return result;
  }finally{clearTimeout(timer);signal?.removeEventListener('abort',cancel)}
}
if(form&&button){
  const platform=form.elements.namedItem('speech_provider');
  const panels=form.querySelectorAll('[data-provider-panel]');
  const engine=form.elements.namedItem('custom_api_engine'),model=form.elements.namedItem('custom_api_model');
  const preset=form.elements.namedItem('custom_model_preset'),other=form.elements.namedItem('custom_model_other');
  const otherLabel=document.getElementById('customModelOtherLabel');
  const speechTemplate=form.elements.namedItem('speech_template'),speechFullPreview=document.getElementById('speechFullPreview');
  const defaultModels={elevenlabs:'eleven_flash_v2_5',minimax:'speech-2.8-turbo',capcut:'capcut'};
  const modelsByEngine=new Map([[engine.value,model.value]]);
  let previousEngine=engine.value;
  function syncSpeechPreview(){
    if(!speechTemplate||!speechFullPreview)return;
    const sample={
      name:'Nguyễn Văn An',
      user:'Nguyễn Văn An',
      offering:'thắp hương',
      amount:'10.000 đồng',
      so_tien:'10.000 đồng',
      amount_num:'10.000',
      amount_words:'mười nghìn đồng',
      message:'Chúc kênh livestream phát triển thuận lợi!',
      noi_dung:'Chúc kênh livestream phát triển thuận lợi!',
      content:'Chúc kênh livestream phát triển thuận lợi!',
      message_clause:'Với lời nhắn: Chúc kênh livestream phát triển thuận lợi!'
    };
    speechFullPreview.textContent=speechTemplate.value.replace(/\{(name|user|offering|amount|so_tien|amount_num|amount_words|message|noi_dung|content|message_clause)\}/g,(_,key)=>sample[key]).replace(/\s+/g,' ').trim()||'Chưa có nội dung để đọc.';
  }
  function syncModel(){
    if(!preset)return;
    const free=preset.value==='__custom__';
    otherLabel.hidden=!free;other.disabled=!free||platform.value!=='custom_api';other.required=free;
    model.value=free?other.value.trim():preset.value;
    modelsByEngine.set(engine.value,model.value);
  }
  function selectModel(value){
    if(!preset){model.value=value;return}
    const known=Array.from(preset.options).some(option=>option.value===value&&option.dataset.engine===engine.value);
    for(const option of preset.options){
      const wrong=Boolean(option.dataset.engine&&option.dataset.engine!==engine.value);
      option.hidden=wrong;option.disabled=wrong;
    }
    preset.value=known?value:'__custom__';
    if(!known)other.value=value;
    syncModel();
  }
  function syncPlatform(){
    for(const panel of panels){const active=panel.dataset.providerPanel===platform.value;panel.hidden=!active;panel.disabled=!active}
    syncModel();
    const hint=document.getElementById('speechRateHint');
    if(hint)hint.textContent=platform.value==='elevenlabs'||(platform.value==='custom_api'&&engine.value==='elevenlabs')?'1 = bình thường. ElevenLabs hỗ trợ tối đa 1.20.':'1 = bình thường.';
    document.querySelectorAll('.voice-picker').forEach(picker=>{
      const kind=picker.querySelector('.catalog-kind');
      if(kind){kind.hidden=engine.value!=='elevenlabs';kind.disabled=engine.value!=='elevenlabs'}
    });
  }
  selectModel(model.value);syncPlatform();syncSpeechPreview();
  speechTemplate?.addEventListener('input',syncSpeechPreview);

  document.querySelectorAll('.btn-var-insert').forEach(btn=>{
    if(typeof btn?.addEventListener!=='function'||!btn.dataset?.var)return;
    btn.addEventListener('click',()=>{
      if(!speechTemplate)return;
      const v=btn.dataset.var;
      const start=typeof speechTemplate.selectionStart==='number'?speechTemplate.selectionStart:speechTemplate.value.length;
      const end=typeof speechTemplate.selectionEnd==='number'?speechTemplate.selectionEnd:speechTemplate.value.length;
      const before=speechTemplate.value.substring(0,start);
      const after=speechTemplate.value.substring(end);
      const spaceBefore=before.length>0&&!/\s$/.test(before)?' ':'';
      const spaceAfter=after.length>0&&!/^\s/.test(after)?' ':'';
      speechTemplate.value=before+spaceBefore+v+spaceAfter+after;
      const nextPos=start+spaceBefore.length+v.length+spaceAfter.length;
      speechTemplate.setSelectionRange?.(nextPos,nextPos);
      speechTemplate.focus?.();
      syncSpeechPreview();
    });
  });

  document.querySelectorAll('.btn-sample-apply').forEach(btn=>{
    if(typeof btn?.addEventListener!=='function'||!btn.dataset?.template)return;
    btn.addEventListener('click',()=>{
      if(!speechTemplate)return;
      speechTemplate.value=btn.dataset.template;
      speechTemplate.focus?.();
      syncSpeechPreview();
    });
  });
  platform.addEventListener('change',()=>{
    previewController?.abort();CungSpeech.stop();syncPlatform();feedback.textContent='';
  });
  engine.addEventListener('change',()=>{
    modelsByEngine.set(previousEngine,model.value);previousEngine=engine.value;
    selectModel(modelsByEngine.get(engine.value)||defaultModels[engine.value]);syncPlatform();
  });
  preset?.addEventListener('change',syncModel);other?.addEventListener('input',syncModel);
  button.addEventListener('click',async()=>{
    button.disabled=true;feedback.textContent='Đang chuẩn bị giọng đọc…';
    previewController=new AbortController();const controller=previewController;
    try{
      const body=new FormData(form);body.set('action','preview_voice');
      const deadline=Date.now()+180000;
      let result;
      for(;;){
        result=await voiceAction(body,controller.signal);
        if(!result.demo.speech.enabled||result.demo.speech.volume===0||result.demo.speech.provider==='browser'||result.demo.audio_url)break;
        if(Date.now()>deadline)throw new Error('Giọng vẫn đang được tạo. Kiểm tra lịch sử trên dịch vụ; bấm nghe thử lại sẽ tiếp tục theo dõi tác vụ cũ.');
        feedback.textContent='Dịch vụ đang tạo giọng… Đang kiểm tra tác vụ đã có, không gửi yêu cầu tạo lại.';
        await new Promise((resolve,reject)=>{
          const done=()=>{controller.signal.removeEventListener('abort',cancel);resolve()};
          const timer=setTimeout(done,3000),cancel=()=>{clearTimeout(timer);reject(new DOMException('Stopped','AbortError'))};
          controller.signal.addEventListener('abort',cancel,{once:true});
        });
      }
      feedback.textContent=result.demo.speech_text;
      await CungSpeech.read(result.demo,{signal:controller.signal});
      feedback.textContent=(result.demo.speech.enabled&&result.demo.speech.volume>0?'Đã đọc thử: ':'Giọng đọc đang tắt hoặc âm lượng bằng 0. Mẫu câu: ')+result.demo.speech_text;
    }catch(error){feedback.textContent=error.name==='AbortError'?'Yêu cầu quá lâu. Kiểm tra kết nối và thử lại.':error.message}
    finally{previewController=null;button.disabled=false}
  });
  window.addEventListener('pagehide',()=>{previewController?.abort();CungSpeech.stop()});
  document.querySelectorAll('.voice-picker').forEach(picker=>{
    const provider=picker.dataset.provider,search=picker.querySelector('.voice-search'),load=picker.querySelector('.load-voices'),more=picker.querySelector('.more-voices'),results=picker.querySelector('.voice-results'),note=picker.querySelector('.voice-feedback');
    let page=0,cursor='',generation=0;
    const reset=()=>{page=0;cursor='';generation++;results.hidden=true;more.hidden=true;note.textContent=''};
    const watched=provider==='custom_api'?['custom_api_url','custom_api_key','custom_api_engine']:['eleven_api_key'];
    watched.forEach(name=>form.elements.namedItem(name)?.addEventListener('input',reset));
    platform.addEventListener('change',reset);
    search.addEventListener('input',reset);picker.querySelector('.catalog-kind')?.addEventListener('change',reset);
    async function fetchVoices(next){
      if(!next){page=0;cursor=''}
      const current=++generation;load.disabled=more.disabled=true;note.textContent='Đang tải Voice ID…';
      try{
        const body=new FormData(form);body.set('action','list_voices');body.set('catalog_provider',provider);
        body.set('voice_search',search.value);body.set('voice_page',String(page));body.set('voice_cursor',cursor);
        body.set('catalog_kind',picker.querySelector('.catalog-kind')?.value||'shared');
        const data=await voiceAction(body);
        if(current!==generation)return;
        results.replaceChildren(new Option('Chọn giọng để điền Voice ID…',''));
        for(const voice of data.voices){const option=new Option(voice.name+(voice.language?' · '+voice.language:'')+' · '+voice.voice_id,voice.voice_id);results.append(option)}
        results.hidden=data.voices.length===0;more.hidden=!data.has_more;page++;cursor=data.next_cursor||'';
        note.textContent=data.voices.length?'Đã tải '+data.voices.length+' giọng. Chọn một giọng hoặc tiếp tục nhập ID thủ công.':'Không có giọng phù hợp. Thử từ khóa khác hoặc nhập ID thủ công.';
      }catch(error){if(current===generation)note.textContent=error.message}
      finally{load.disabled=more.disabled=false}
    }
    load.addEventListener('click',()=>fetchVoices(false));more.addEventListener('click',()=>fetchVoices(true));
    search.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();load.click()}});
    results.addEventListener('change',()=>{
      if(!results.value)return;
      form.elements.namedItem(provider==='custom_api'?'custom_voice_id':'eleven_voice_id').value=results.value;
      note.textContent='Đã chọn Voice ID: '+results.value+'. Bấm Lưu cấu hình để sử dụng.';
    });
  });
}

// --- Overlay Live Preview & OBS Test Webhook ---
const previewIframe=document.getElementById('overlayPreviewIframe');
const previewContainer=document.getElementById('overlayPreviewContainer');
const previewOpenTab=document.getElementById('previewOpenTab');
const overlayKey=previewContainer?.dataset?.overlayKey||'';

if(previewIframe&&overlayKey){
  const previewButtons=document.querySelectorAll('[data-preview-tier-btn]');
  const reloadBtn=document.getElementById('previewReloadBtn');
  let currentTier='1';

  function getActiveTestVoiceId(){
    const selectVal=customWebhookForm?.elements?.namedItem('custom_voice_id')?.value||'';
    const manualVal=customWebhookForm?.elements?.namedItem('custom_voice_id_text')?.value||'';
    return (selectVal==='__custom__'||manualVal.trim())?(manualVal.trim()):selectVal;
  }

  function setPreview(tier,autoplay=1){
    currentTier=String(tier);
    const vId=getActiveTestVoiceId();
    const voiceParam=vId?`&voice_id=${encodeURIComponent(vId)}`:'';
    previewButtons.forEach(btn=>{
      btn.classList.toggle('active',btn.dataset.previewTierBtn===currentTier);
    });
    if(previewOpenTab){
      previewOpenTab.href=`overlay.html?preview=1&k=${overlayKey}&tier=${currentTier}&autoplay=1&motion=1${voiceParam}`;
    }
    previewIframe.src=`overlay.html?preview=1&k=${overlayKey}&tier=${currentTier}&autoplay=${autoplay}&motion=1${voiceParam}&_t=${Date.now()}`;
  }

  previewButtons.forEach(btn=>{
    if(typeof btn?.addEventListener!=='function')return;
    btn.addEventListener('click',()=>{
      setPreview(btn.dataset.previewTierBtn||'1',1);
    });
  });

  reloadBtn?.addEventListener?.('click',()=>{
    setPreview(currentTier,1);
  });
}

const webhookFeedback=document.getElementById('obsWebhookFeedback');
const testWebhookButtons=document.querySelectorAll('[data-test-webhook-amount]');
const customWebhookForm=document.getElementById('customWebhookForm');

async function sendTestWebhook(amount,name,message,triggerBtn,voiceId=''){
  if(!webhookFeedback)return;
  if(triggerBtn)triggerBtn.disabled=true;
  webhookFeedback.className='test-feedback loading';
  webhookFeedback.textContent=`Đang đẩy lượt test ${Number(amount).toLocaleString('vi-VN')}đ vào OBS…`;

  try{
    const csrf=form?.elements?.namedItem('csrf')?.value||document.querySelector?.('input[name="csrf"]')?.value||'';
    const body=new FormData();
    body.set('action','test_webhook_obs');
    body.set('csrf',csrf);
    body.set('amount',String(amount));
    if(name)body.set('name',name);
    if(message)body.set('message',message);
    if(voiceId)body.set('voice_id',voiceId);

    const res=await voiceAction(body);
    webhookFeedback.className='test-feedback success';
    const strong=document.createElement('strong');
    strong.textContent='✅ '+(res.text||'Đã đẩy thành công vào OBS!');
    const link=document.createElement('a');
    link.href='admin.php?view=queue';
    link.style.cssText='margin-left:8px;text-decoration:underline;color:inherit;font-weight:600';
    link.textContent='Xem hàng đợi lượt lễ ↗';
    webhookFeedback.replaceChildren(strong,document.createTextNode(' OBS Browser Source sẽ hiển thị trong 1-3 giây. '),link);
  }catch(err){
    webhookFeedback.className='test-feedback error';
    webhookFeedback.textContent='❌ Lỗi: '+(err.message||'Không thể đẩy test vào OBS.');
  }finally{
    if(triggerBtn)triggerBtn.disabled=false;
  }
}

testWebhookButtons.forEach(btn=>{
  if(typeof btn?.addEventListener!=='function'||!btn.dataset?.testWebhookAmount)return;
  btn.addEventListener('click',()=>{
    const amount=Number(btn.dataset.testWebhookAmount)||10000;
    const selectVal=customWebhookForm?.elements?.namedItem('custom_voice_id')?.value||'';
    const manualVal=customWebhookForm?.elements?.namedItem('custom_voice_id_text')?.value||'';
    const voiceId=(selectVal==='__custom__'||manualVal.trim())?(manualVal.trim()):selectVal;
    sendTestWebhook(amount,'','',btn,voiceId);
  });
});

const testVoiceSelect = document.getElementById('customTestVoiceSelect');
const testVoiceManual = document.getElementById('customTestVoiceManual');
if (testVoiceSelect && testVoiceManual) {
  testVoiceSelect.addEventListener('change', () => {
    const isManual = testVoiceSelect.value === '__custom__';
    testVoiceManual.style.display = isManual ? 'block' : 'none';
    if (isManual) testVoiceManual.focus();
    if (previewIframe && overlayKey) {
      const activeBtn = document.querySelector('[data-preview-tier-btn].active');
      const tier = activeBtn?.dataset?.previewTierBtn || '1';
      const vId = (isManual ? testVoiceManual.value.trim() : testVoiceSelect.value);
      const voiceParam = vId ? `&voice_id=${encodeURIComponent(vId)}` : '';
      if (previewOpenTab) previewOpenTab.href = `overlay.html?preview=1&k=${overlayKey}&tier=${tier}&autoplay=1&motion=1${voiceParam}`;
      previewIframe.src = `overlay.html?preview=1&k=${overlayKey}&tier=${tier}&autoplay=1&motion=1${voiceParam}&_t=${Date.now()}`;
    }
  });
  testVoiceManual.addEventListener('blur', () => {
    if (previewIframe && overlayKey && testVoiceManual.value.trim()) {
      const activeBtn = document.querySelector('[data-preview-tier-btn].active');
      const tier = activeBtn?.dataset?.previewTierBtn || '1';
      const voiceParam = `&voice_id=${encodeURIComponent(testVoiceManual.value.trim())}`;
      if (previewOpenTab) previewOpenTab.href = `overlay.html?preview=1&k=${overlayKey}&tier=${tier}&autoplay=1&motion=1${voiceParam}`;
      previewIframe.src = `overlay.html?preview=1&k=${overlayKey}&tier=${tier}&autoplay=1&motion=1${voiceParam}&_t=${Date.now()}`;
    }
  });
}

if(customWebhookForm&&typeof customWebhookForm.addEventListener==='function'){
  customWebhookForm.addEventListener('submit',e=>{
    e.preventDefault();
    const submitBtn=customWebhookForm.querySelector?.('button[type="submit"]');
    const amount=Number(customWebhookForm.elements?.namedItem('custom_amount')?.value)||10000;
    const name=customWebhookForm.elements?.namedItem('custom_name')?.value||'';
    const message=customWebhookForm.elements?.namedItem('custom_message')?.value||'';
    const selectVal=customWebhookForm.elements?.namedItem('custom_voice_id')?.value||'';
    const manualVal=customWebhookForm.elements?.namedItem('custom_voice_id_text')?.value||'';
    const voiceId=(selectVal==='__custom__'||manualVal.trim())?(manualVal.trim()):selectVal;
    sendTestWebhook(amount,name,message,submitBtn,voiceId);
  });
}
