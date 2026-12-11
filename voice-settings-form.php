<?php
if (empty($loggedIn) || ($view ?? '') !== 'speech') { http_response_code(403); exit; }
$platform = $settings['speech_provider'];
$donatePrices = donation_settings($db);
$previewAmounts = [1=>(int)$donatePrices['message_min'],2=>(int)$donatePrices['tier2_min'],3=>(int)$donatePrices['tier3_min']];
$modelGroups = [
    'elevenlabs' => ['eleven_flash_v2_5'=>'Eleven Flash v2.5', 'eleven_v3'=>'Eleven v3'],
    'minimax' => ['speech-2.8-turbo'=>'MiniMax Speech 2.8 Turbo', 'speech-2.8-hd'=>'MiniMax Speech 2.8 HD'],
    'capcut' => ['capcut'=>'CapCut'],
];
$customModel = $settings['custom_api_model'];
$preset = isset($modelGroups[$settings['custom_api_engine']][$customModel]) ? $customModel : '__custom__';
function voice_platform_attrs(string $name, string $selected) {
    echo 'data-provider-panel="' . h($name) . '"' . ($name === $selected ? '' : ' hidden disabled');
}
function voice_picker_fields(string $provider, string $label) { ?>
<details class="voice-picker" data-provider="<?=h($provider)?>"><summary>Tìm và chọn Voice ID · <?=h($label)?></summary>
<p class="muted">Dùng API key đã lưu hoặc vừa nhập để tìm giọng. Chọn giọng sẽ điền Voice ID phía trên.</p>
<div class="bar"><input class="voice-search" placeholder="Tìm tên giọng" maxlength="80" aria-label="Tìm giọng <?=h($label)?>">
<?php if ($provider==='custom_api'): ?><select class="catalog-kind" aria-label="Thư viện giọng"><option value="shared">Thư viện giọng Việt</option><option value="default">Giọng mặc định ElevenLabs</option></select><?php endif ?>
<button type="button" class="load-voices">Tải / tìm giọng</button><button type="button" class="more-voices" hidden>Trang tiếp</button></div>
<select class="voice-results" aria-label="Danh sách Voice ID <?=h($label)?>" hidden></select><p class="voice-feedback muted" role="status"></p></details>
<?php } ?>
<div class="workspace-tabs is-pills" role="tablist" aria-label="Giọng đọc và hiển thị">
<?php foreach (['platform'=>'Nền tảng AI','template'=>'Mẫu câu đọc','voices'=>'Giọng theo mốc','display'=>'Vị trí OBS','test'=>'Phát thử OBS'] as $tab=>$label): ?><button type="button" role="tab" data-tab="<?=h($tab)?>"><?=h($label)?></button><?php endforeach ?>
</div>

<div class="workspace-split">
  <div class="workspace-col-main">
    <form method="post" id="speechForm" action="admin.php?view=speech">
      <?php csrf_field() ?>
      <input type="hidden" name="action" value="save_speech">
      <input type="hidden" name="active_tab" value="platform">

      <section class="workspace-card" data-panel="platform" role="tabpanel">
        <header class="card-section-head">
          <h3>Nguồn tạo giọng đọc (TTS)</h3>
          <p class="muted">Chỉ kích hoạt nền tảng đang chọn; khóa và cấu hình các nền tảng khác vẫn được bảo toàn.</p>
        </header>
        <label class="toggle-row"><input type="checkbox" name="speech_enabled" value="1" <?=$settings['speech_enabled']?'checked':''?>> Bật đọc thông báo và lời nhắn donate</label>
        <label class="platform-select">Nền tảng giọng đọc
          <select name="speech_provider" id="speechProvider">
            <?php foreach(['browser'=>'Giọng trên máy / trình duyệt','elevenlabs'=>'ElevenLabs trực tiếp','fpt'=>'FPT.AI','custom_api'=>'Custom API Voice · vibi.pro'] as $key=>$label): ?>
            <option value="<?=h($key)?>" <?=$platform===$key?'selected':''?>><?=h($label)?></option><?php endforeach ?>
          </select>
        </label>

        <fieldset class="api-panel" <?php voice_platform_attrs('browser',$platform) ?>><legend>Giọng trên máy</legend>
        <p class="muted">Dùng giọng tiếng Việt có sẵn trên máy/trình duyệt đang mở overlay, không cần API key. Nếu OBS không có giọng Việt, hãy chọn một nền tảng API.</p></fieldset>

        <fieldset class="api-panel" <?php voice_platform_attrs('fpt',$platform) ?>><legend>FPT.AI</legend>
        <label>Giọng đọc FPT.AI<select name="speech_voice"><?php foreach(fpt_voices() as $key=>$label): ?>
        <option value="<?=h($key)?>" <?=$settings['speech_voice']===$key?'selected':''?>><?=h($label)?></option><?php endforeach ?></select>
        <small>API key FPT.AI dùng giá trị FPT_TTS_API_KEY đã cấu hình trên máy chủ.</small></label></fieldset>

        <fieldset class="api-panel" <?php voice_platform_attrs('elevenlabs',$platform) ?>><legend>ElevenLabs trực tiếp</legend><div class="speech-grid">
        <label>API key ElevenLabs<input type="password" name="eleven_api_key" autocomplete="new-password" maxlength="512" placeholder="<?=$elevenConfigured?'Đã lưu khóa · để trống để giữ nguyên':'Dán API key ElevenLabs'?>"><small>Khóa chỉ lưu khi bấm Cập nhật cấu hình.</small></label>
        <label>Voice ID ElevenLabs<input name="eleven_voice_id" value="<?=h($settings['eleven_voice_id'])?>" maxlength="80" placeholder="Dán Voice ID hoặc chọn bên dưới"><small>Dùng giọng tài khoản của bạn được quyền truy cập.</small></label>
        <label>Model ElevenLabs<select name="eleven_model"><?php foreach(eleven_models() as $key=>$label): ?>
        <option value="<?=h($key)?>" <?=$settings['eleven_model']===$key?'selected':''?>><?=h($label)?></option><?php endforeach ?></select></label></div>
        <?php voice_picker_fields('elevenlabs','ElevenLabs') ?></fieldset>

        <fieldset class="api-panel" <?php voice_platform_attrs('custom_api',$platform) ?>><legend>Custom API Voice · vibi.pro</legend><div class="speech-grid">
        <label>API URL<input type="url" name="custom_api_url" value="<?=h($settings['custom_api_url'])?>" maxlength="255" required><small>Mặc định https://api.vibi.pro/v1. Đổi URL cần nhập lại key.</small></label>
        <label>API key Custom Voice<input type="password" name="custom_api_key" autocomplete="new-password" maxlength="512" placeholder="<?=$customConfigured?'Đã lưu khóa · để trống để giữ nguyên':'Dán API key vibi.pro'?>"><small>Dùng khóa riêng của dịch vụ Custom API.</small></label>
        <label>Engine giọng<select name="custom_api_engine"><?php foreach(['elevenlabs'=>'ElevenLabs qua vibi.pro','minimax'=>'MiniMax','capcut'=>'CapCut'] as $key=>$label): ?>
        <option value="<?=h($key)?>" <?=$settings['custom_api_engine']===$key?'selected':''?>><?=h($label)?></option><?php endforeach ?></select></label>
        <label>Model<select name="custom_model_preset" id="customModelPreset">
        <?php foreach($modelGroups as $engine=>$models): foreach($models as $key=>$label): ?>
        <option value="<?=h($key)?>" data-engine="<?=h($engine)?>" <?=$preset===$key?'selected':''?> <?=$engine!==$settings['custom_api_engine']?'hidden disabled':''?>><?=h($label)?></option>
        <?php endforeach; endforeach ?><option value="__custom__" <?=$preset==='__custom__'?'selected':''?>>Nhập Model ID khác…</option></select></label>
        <input type="hidden" name="custom_api_model" value="<?=h($customModel)?>">
        <label id="customModelOtherLabel" <?=$preset==='__custom__'?'':'hidden'?>>Model ID khác<input name="custom_model_other" value="<?=h($preset==='__custom__'?$customModel:'')?>" maxlength="100" <?=$preset==='__custom__'?'required':'disabled'?>></label>
        <label>Voice ID mặc định<input name="custom_voice_id" value="<?=h($settings['custom_voice_id'])?>" maxlength="160" placeholder="Dán Voice ID hoặc chọn trong thư viện"><small>Voice ID theo engine đang chọn.</small></label></div>
        <?php voice_picker_fields('custom_api','Custom API Voice') ?></fieldset>
      </section>

      <section class="workspace-card" data-panel="template" role="tabpanel">
        <header class="card-section-head">
          <h3>Nội dung đọc thông báo</h3>
          <p class="muted">Cá nhân hóa lời dẫn khi có lượt ủng hộ mới. Xem câu đọc hoàn chỉnh trực tiếp bên dưới.</p>
        </header>
        <label>Mẫu câu đọc thông báo donate
          <textarea id="speechTemplate" name="speech_template" required maxlength="600" rows="3" aria-describedby="speechTemplateHelp speechFullPreview"><?=h($settings['speech_template'])?></textarea>
        </label>
        <div class="variable-buttons">
          <span class="muted" style="font-weight:600;font-size:13px">Chèn biến:</span>
          <button type="button" class="btn-var-insert" data-var="{user}">+ {user}</button>
          <button type="button" class="btn-var-insert" data-var="{amount_words}">+ {amount_words}</button>
          <button type="button" class="btn-var-insert" data-var="{amount}">+ {amount}</button>
          <button type="button" class="btn-var-insert" data-var="{message_clause}">+ {message_clause}</button>
          <button type="button" class="btn-var-insert" data-var="{noi_dung}">+ {noi_dung}</button>
        </div>
        <div class="sample"><strong>Câu sẽ đọc (ví dụ):</strong><output id="speechFullPreview" aria-live="polite"></output></div>
        <details id="speechTemplateHelp" class="template-help">
          <summary>Danh sách biến &amp; mẫu câu gợi ý nhanh</summary>
          <div class="template-help-body">
            <table>
              <tr><th>Biến</th><th>Ý nghĩa</th><th>Ví dụ đọc</th></tr>
              <tr><td><code>{user}</code> / <code>{name}</code></td><td>Tên người gửi</td><td><em>Nguyễn Văn An</em></td></tr>
              <tr><td><code>{amount_words}</code></td><td>Tiền bằng chữ (khuyên dùng)</td><td><em>năm mươi nghìn đồng</em></td></tr>
              <tr><td><code>{amount}</code></td><td>Tiền dạng số</td><td><em>50.000 đồng</em></td></tr>
              <tr><td><code>{message_clause}</code></td><td>Tự thêm “Với lời nhắn…” nếu có</td><td><em>Với lời nhắn: Chúc live vui!</em></td></tr>
              <tr><td><code>{noi_dung}</code></td><td>Lời nhắn thuần</td><td><em>Chúc live vui!</em></td></tr>
            </table>
            <div class="sample-presets">
              <button type="button" class="btn-sample-apply" data-template="{user} đã donate {amount_words}. {message_clause}">Mẫu 1: {user} đã donate {amount_words}…</button>
              <button type="button" class="btn-sample-apply" data-template="{user} đã ủng hộ {amount_words}! {message_clause}">Mẫu 2: {user} đã ủng hộ {amount_words}!</button>
              <button type="button" class="btn-sample-apply" data-template="Cảm ơn {user} đã donate {amount}. {noi_dung}">Mẫu 3: Cảm ơn {user} đã donate…</button>
            </div>
          </div>
        </details>
      </section>

      <section class="workspace-card" data-panel="voices" role="tabpanel">
        <header class="card-section-head">
          <h3>Giọng mặc định theo mức tiền</h3>
          <p class="muted">Áp dụng khi người ủng hộ ở mức cơ bản hoặc để lựa chọn giọng ở trạng thái "Mặc định".</p>
        </header>
        <div class="speech-grid">
          <label>Mức cơ bản (dưới Mốc 1)
            <input name="tier1_voice_id" value="<?=h($settings['tier1_voice_id'] ?? '')?>" placeholder="Để trống dùng Voice ID chung" maxlength="160">
            <small>Luôn dùng cho đơn dưới Mốc 1.</small>
          </label>
          <label>Mốc 1 (<?=number_format($previewAmounts[2],0,',','.')?>đ+)
            <input name="tier2_voice_id" value="<?=h($settings['tier2_voice_id'] ?? '')?>" placeholder="Để trống dùng giọng cơ bản" maxlength="160">
            <small>Dùng khi khách đạt Mốc 1 chọn Mặc định.</small>
          </label>
        </div>
        <label>Mốc 2 / VIP (<?=number_format($previewAmounts[3],0,',','.')?>đ+)
          <input name="tier3_voice_id" value="<?=h($settings['tier3_voice_id'] ?? '')?>" placeholder="Để trống dùng giọng Mốc 1" maxlength="160">
          <small>Dùng khi khách đạt Mốc 2 chọn Mặc định.</small>
        </label>
      </section>

      <div class="workspace-card common-voice-card" data-panel="platform template voices">
        <div class="speech-grid common-voice-settings">
          <label>Tốc độ đọc
            <input type="number" name="speech_rate" min="0.75" max="1.25" step="0.05" value="<?=h($settings['speech_rate'])?>">
            <small id="speechRateHint"><?=($platform==='elevenlabs'||($platform==='custom_api'&&$settings['custom_api_engine']==='elevenlabs'))?'1 = bình thường (tối đa 1.20 với ElevenLabs).':'1 = bình thường.'?></small>
          </label>
          <label>Âm lượng giọng đọc (0 – 1)
            <input type="number" name="speech_volume" min="0" max="1" step="0.05" value="<?=h($settings['speech_volume'])?>">
            <small>0 = tắt tiếng đọc, 1 = tối đa.</small>
          </label>
          <label>Thời gian hiển thị tối thiểu (giây)
            <input type="number" name="display_seconds" min="8" max="30" value="<?=h(max(8, (int)$settings['display_seconds']))?>">
            <small>Chờ đọc hết câu rồi mới đóng thẻ (tối thiểu 8s).</small>
          </label>
        </div>
        <footer class="card-footer">
          <button type="button" class="btn-secondary-action" id="testVoice">▶ Nghe thử giọng đọc</button>
          <button type="submit">Cập nhật cấu hình</button>
        </footer>
        <p id="voiceFeedback" class="muted" role="status" aria-live="polite"></p>
      </div>
    </form>

    <section class="workspace-card" data-panel="voices" role="tabpanel">
      <header class="card-section-head">
        <h3>Danh sách giọng cho người donate tự chọn</h3>
        <p class="muted">Hiển thị ngoài trang chủ để khách từ Mốc 1 hoặc Mốc 2 tự chọn giọng yêu thích.</p>
      </header>
      <form method="post" class="voice-option-form">
        <?php csrf_field() ?>
        <input type="hidden" name="action" value="add_voice_option">
        <label style="margin:0">Tên hiển thị<input name="name" required maxlength="80" placeholder="VD: Chị Google, Nam MC..."></label>
        <label style="margin:0">Voice ID<input name="voice_id" required maxlength="160" placeholder="Dán Voice ID"></label>
        <label style="margin:0">Mở khóa từ
          <select name="tier_min">
            <option value="2">Mốc 1 · <?=number_format($previewAmounts[2],0,',','.')?>đ</option>
            <option value="3">Mốc 2 VIP · <?=number_format($previewAmounts[3],0,',','.')?>đ</option>
          </select>
        </label>
        <button type="submit">＋ Thêm giọng</button>
      </form>
      <div class="scroll" style="margin-top:14px">
        <table>
          <tr><th>Tên giọng</th><th>Voice ID</th><th>Mốc mở khóa</th><th>Thao tác</th></tr>
          <?php if (empty($customVoiceOptions)): ?>
            <tr><td colspan="4" class="muted" style="text-align:center;padding:16px">Chưa có giọng tùy chọn nào.</td></tr>
          <?php else: foreach ($customVoiceOptions as $opt): ?>
            <tr>
              <td><strong><?=h($opt['name'])?></strong></td>
              <td><code><?=h($opt['voice_id'])?></code></td>
              <td><?=((int)$opt['tier_min'] === 3) ? '<span style="color:var(--accent);font-weight:700">⭐ Mốc 2 VIP</span>' : '<span style="color:var(--warning);font-weight:600">✦ Mốc 1+</span>'?></td>
              <td>
                <form method="post" class="inline" data-confirm-delete="Bạn có chắc muốn xóa giọng <?=h($opt['name'])?> khỏi danh sách chọn?">
                  <?php csrf_field() ?>
                  <input type="hidden" name="action" value="delete_voice_option">
                  <input type="hidden" name="id" value="<?=h($opt['id'])?>">
                  <button type="submit" class="btn-mini is-danger">Xóa</button>
                </form>
              </td>
            </tr>
          <?php endforeach; endif ?>
        </table>
      </div>
    </section>

    <div data-panel="display" role="tabpanel"><?php require __DIR__ . '/overlay-position-form.php'; ?></div>

    <section class="workspace-card" data-panel="test" role="tabpanel">
      <header class="card-section-head">
        <h3>Phát thử tín hiệu thật vào OBS</h3>
        <p class="muted">Đẩy hiệu ứng và giọng đọc trực tiếp lên OBS Browser Source. Không cộng vào lịch sử, BXH hay doanh thu.</p>
      </header>
      <div class="bar">
        <button type="button" class="btn-push-obs" data-test-webhook-amount="<?=$previewAmounts[1]?>">📡 Phát thử cơ bản (<?=number_format($previewAmounts[1],0,',','.')?>đ)</button>
        <button type="button" class="btn-push-obs" data-test-webhook-amount="<?=$previewAmounts[2]?>">✦ Phát thử Mốc 1 (<?=number_format($previewAmounts[2],0,',','.')?>đ)</button>
        <button type="button" class="btn-push-obs" data-test-webhook-amount="<?=$previewAmounts[3]?>">★ Phát thử Mốc 2 (<?=number_format($previewAmounts[3],0,',','.')?>đ)</button>
      </div>
      <div class="card-divider"></div>
      <form id="customWebhookForm" method="post">
        <h4>Tùy chỉnh nội dung &amp; giọng đọc test</h4>
        <div class="speech-grid">
          <label>Số tiền (đ)<input type="number" name="custom_amount" min="1000" step="1" value="<?=$previewAmounts[2]?>" required></label>
          <label>Tên người gửi<input type="text" name="custom_name" value="Khách thử nghiệm" maxlength="40"></label>
        </div>
        <label>Lời nhắn thử nghiệm<input type="text" name="custom_message" value="Chúc kênh livestream ngày càng phát triển thuận lợi!" maxlength="255"></label>
        <label>Giọng đọc test
          <select name="custom_voice_id" id="customTestVoiceSelect">
            <option value="">Giọng mặc định theo mốc</option>
            <?php if (!empty($settings['tier1_voice_id'])): ?>
              <option value="<?=h($settings['tier1_voice_id'])?>">Mặc định Cơ bản (<?=h(substr($settings['tier1_voice_id'],0,12))?>…)</option>
            <?php endif ?>
            <?php if (!empty($settings['tier2_voice_id'])): ?>
              <option value="<?=h($settings['tier2_voice_id'])?>">Mặc định Mốc 1 (<?=h(substr($settings['tier2_voice_id'],0,12))?>…)</option>
            <?php endif ?>
            <?php if (!empty($settings['tier3_voice_id'])): ?>
              <option value="<?=h($settings['tier3_voice_id'])?>">Mặc định Mốc 2 (<?=h(substr($settings['tier3_voice_id'],0,12))?>…)</option>
            <?php endif ?>
            <?php foreach ($customVoiceOptions ?? [] as $opt): ?>
              <option value="<?=h($opt['voice_id'])?>"><?=h($opt['name'])?> (<?=((int)$opt['tier_min']===3)?'Mốc 2 VIP':'Mốc 1+'?>)</option>
            <?php endforeach ?>
            <option value="__custom__">✏️ Dán Voice ID khác…</option>
          </select>
          <input type="text" name="custom_voice_id_text" id="customTestVoiceManual" placeholder="Dán Voice ID vibi (UUID) hoặc ElevenLabs..." style="display:none;margin-top:8px;width:100%" maxlength="160">
        </label>
        <footer class="card-footer">
          <span class="muted">OBS sẽ hiển thị sau khoảng 1–3 giây.</span>
          <button type="submit" class="btn-push-obs">▶ Phát thử vào OBS</button>
        </footer>
      </form>
      <div id="obsWebhookFeedback" class="test-feedback" role="status" aria-live="polite"></div>
      <details style="margin-top:16px">
        <summary>Xử lý khi dịch vụ chưa tạo được giọng</summary>
        <p class="muted">Kiểm tra cấu hình và hạn mức của nền tảng đang chọn trước khi xóa bộ nhớ đệm để tránh tốn lại hạn mức.</p>
        <?php action_form('clear_speech_cache', [], 'Xóa bộ nhớ đệm giọng đọc'); ?>
      </details>
    </section>
  </div>

  <aside class="workspace-col-preview" aria-label="Khung xem trước OBS">
    <div class="preview-card" id="overlayPreviewContainer" data-overlay-key="<?=h(rawurlencode(OVERLAY_KEY))?>" data-panel="platform template voices test">
      <header class="preview-card-head">
        <span class="preview-title"><span class="preview-dot" aria-hidden="true"></span>Xem trước OBS · 1920 × 1080</span>
        <span class="preview-status-badge"><?=$settings['speech_enabled'] ? 'Giọng đọc bật' : 'Giọng đọc tắt'?></span>
      </header>
      <div class="preview-iframe-wrapper">
        <iframe id="overlayPreviewIframe" src="overlay.html?preview=1&amp;k=<?=h(rawurlencode(OVERLAY_KEY))?>&amp;tier=1&amp;autoplay=0&amp;motion=1" allow="autoplay" title="Khung xem thử hiệu ứng OBS"></iframe>
      </div>
      <div class="preview-tier-strip">
        <button type="button" class="preview-tier-btn active" data-preview-tier-btn="1">Cơ bản · <?=number_format($previewAmounts[1],0,',','.')?>đ</button>
        <button type="button" class="preview-tier-btn" data-preview-tier-btn="2">✦ Mốc 1 · <?=number_format($previewAmounts[2],0,',','.')?>đ</button>
        <button type="button" class="preview-tier-btn" data-preview-tier-btn="3">★ Mốc 2 · <?=number_format($previewAmounts[3],0,',','.')?>đ</button>
      </div>
      <footer class="preview-card-foot">
        <a id="previewOpenTab" href="overlay.html?preview=1&amp;k=<?=h(rawurlencode(OVERLAY_KEY))?>&amp;tier=1&amp;autoplay=1&amp;motion=1" target="_blank" rel="noopener noreferrer" class="btn-ghost-link">Mở tab riêng ↗</a>
        <button type="button" class="btn-preview-action is-accent" id="previewReloadBtn" title="Phát lại hoạt cảnh đang chọn">▶ Xem trước</button>
      </footer>
    </div>

    <div class="preview-card" data-panel="display" hidden>
      <header class="preview-card-head">
        <span class="preview-title"><span class="preview-dot" aria-hidden="true"></span>Căn chỉnh vị trí · 1920 × 1080</span>
        <span class="preview-status-badge">Kéo thả trực tiếp</span>
      </header>
      <div class="preview-iframe-wrapper" style="touch-action:none">
        <iframe id="overlayPositionPreview" src="overlay.html?preview=1&amp;editor=1&amp;k=<?=h(rawurlencode(OVERLAY_KEY))?>" title="Kéo để chỉnh vị trí thông điệp trên khung OBS 1920 × 1080"></iframe>
      </div>
      <footer class="preview-card-foot">
        <span class="muted">Kéo hộp thông báo trên khung hình để đổi X / Y</span>
        <a href="overlay.html?preview=1&amp;k=<?=h(rawurlencode(OVERLAY_KEY))?>&amp;tier=2&amp;autoplay=1&amp;motion=1" target="_blank" rel="noopener noreferrer" class="btn-preview-action">Xem toàn màn hình ↗</a>
      </footer>
    </div>
  </aside>
</div>
