<?php
if (empty($loggedIn)) { http_response_code(403); exit; }
$donate = donation_settings($db);
$donateSound = donate_sound_url();
$donateSoundVolume = donate_sound_volume($db);
$kpi = kpi_progress($db);
$bankReady = bank_accounts_table_ready($db);
$activeBank = active_bank_account($db);
$bankAccounts = $bankReady ? bank_accounts_list($db) : [];
?>
<section class="speech-panel" aria-labelledby="bankSwitcherTitle">
  <h2 id="bankSwitcherTitle">Ngân hàng nhận donate</h2>
  <p>Đang hoạt động: <strong><?=h($activeBank['bank_id'] ?: 'Chưa đặt')?></strong> · <code><?=h($activeBank['account_no'] ?: 'Chưa đặt')?></code> · <?=h($activeBank['account_name'] ?: 'Chưa đặt tên')?></p>
  <p class="muted">Chuyển ngân hàng nhận QR ngay lập tức khi một ngân hàng bảo trì. Mật khẩu webhook (<code>PAY2S_SECRET</code>) được lưu kín trên server, không hiển thị lại trên giao diện.</p>
  <?php if (!$bankReady): ?>
    <p class="notice error">Chưa có bảng <code>bank_accounts</code> trong database. Hãy chạy <code>tools/migrate.php</code> để bật chuyển đổi nhiều ngân hàng.</p>
  <?php else: ?>
    <datalist id="vietqrBankCodes">
      <option value="ACB">ACB - Á Châu</option>
      <option value="VCB">VCB - Vietcombank</option>
      <option value="MB">MB - MBBank</option>
      <option value="TCB">TCB - Techcombank</option>
      <option value="BIDV">BIDV</option>
      <option value="VPB">VPB - VPBank</option>
      <option value="CTG">CTG - VietinBank</option>
      <option value="TPB">TPB - TPBank</option>
      <option value="STB">STB - Sacombank</option>
      <option value="SHB">SHB</option>
    </datalist>
    <?php foreach ($bankAccounts as $bank): ?>
    <div style="padding:14px 16px;margin:12px 0;border:1px solid <?=$bank['is_active'] ? 'var(--accent)' : 'var(--border)'?>;border-radius:12px;background:var(--field)">
      <div class="bar" style="justify-content:space-between;align-items:center;gap:12px;margin:0">
        <div>
          <strong><?=h($bank['label'])?></strong>
          <?php if ($bank['is_active']): ?><span style="margin-left:8px;padding:2px 8px;border-radius:999px;background:var(--accent);color:var(--bg);font-size:12px;font-weight:750">ĐANG DÙNG</span><?php endif ?>
          <div class="muted"><?=h($bank['bank_id'])?> · <code><?=h($bank['account_no'])?></code> · <?=h($bank['account_name'])?> · <?=$bank['has_secret'] ? 'PAY2S_SECRET riêng đã lưu' : 'Dùng PAY2S_SECRET mặc định (config.php)'?></div>
        </div>
        <div class="bar" style="margin:0;gap:8px">
          <?php if (!$bank['is_active']): ?>
            <?php action_form('switch_bank_account', ['bank_account_id' => $bank['id']], 'Chọn dùng ngay'); ?>
            <?php action_form('delete_bank_account', ['bank_account_id' => $bank['id']], 'Xóa'); ?>
          <?php endif ?>
        </div>
      </div>
      <details style="margin-top:10px">
        <summary>Sửa thông tin ngân hàng</summary>
        <form method="post" style="margin-top:10px">
          <?php csrf_field() ?><input type="hidden" name="action" value="save_bank_account"><input type="hidden" name="id" value="<?=h($bank['id'])?>">
          <div class="speech-grid">
            <label>Tên gợi nhớ <input name="label" maxlength="80" value="<?=h($bank['label'])?>" placeholder="VD: ACB chính"></label>
            <label>Mã ngân hàng (VietQR) <input name="bank_id" list="vietqrBankCodes" maxlength="20" required value="<?=h($bank['bank_id'])?>"></label>
            <label>Số tài khoản <input name="account_no" maxlength="32" required value="<?=h($bank['account_no'])?>"></label>
            <label>Tên chủ tài khoản <input name="account_name" maxlength="120" required value="<?=h($bank['account_name'])?>"></label>
          </div>
          <label>PAY2S_SECRET mới (để trống để giữ nguyên) <input type="password" name="pay2s_secret" maxlength="255" autocomplete="new-password" placeholder="<?=$bank['has_secret'] ? 'Đã lưu — nhập mới nếu muốn đổi' : 'Đang dùng PAY2S_SECRET từ config.php'?>"></label>
          <button type="submit">Lưu thay đổi</button>
        </form>
      </details>
    </div>
    <?php endforeach ?>
    <details style="margin-top:14px">
      <summary>＋ Thêm ngân hàng dự phòng</summary>
      <form method="post" style="margin-top:12px">
        <?php csrf_field() ?><input type="hidden" name="action" value="save_bank_account"><input type="hidden" name="id" value="0">
        <div class="speech-grid">
          <label>Tên gợi nhớ <input name="label" maxlength="80" placeholder="VD: VCB dự phòng"></label>
          <label>Mã ngân hàng (VietQR) <input name="bank_id" list="vietqrBankCodes" maxlength="20" required placeholder="ACB, VCB, MB..."></label>
          <label>Số tài khoản <input name="account_no" maxlength="32" required placeholder="18810931"></label>
          <label>Tên chủ tài khoản <input name="account_name" maxlength="120" required placeholder="LE VAN TUAN"></label>
        </div>
        <label>PAY2S_SECRET (để trống nếu dùng chung PAY2S_SECRET trong config.php) <input type="password" name="pay2s_secret" maxlength="255" autocomplete="new-password"></label>
        <label><input type="checkbox" name="activate" value="1"> Kích hoạt nhận donate ngay sau khi thêm</label>
        <button type="submit">Thêm ngân hàng</button>
      </form>
    </details>
  <?php endif ?>
</section>
<section data-tabs="donate" class="settings-workspace">
  <h2>Cài đặt donate</h2>
  <div class="workspace-tabs" role="tablist" aria-label="Cài đặt donate">
    <button type="button" role="tab" data-tab="message">Lời nhắn</button>
    <button type="button" role="tab" data-tab="music">Phát nhạc</button>
    <button type="button" role="tab" data-tab="pk">PK</button>
  </div>
  <form method="post" id="donationSettingsForm">
    <?php csrf_field() ?><input type="hidden" name="action" value="save_donation_settings">
    <section data-panel="message" role="tabpanel">
      <h3>Mức tiền và hiệu ứng lời nhắn</h3>
      <div class="speech-grid">
      <?php foreach (['message_min'=>'Số tiền donate tối thiểu (đ)','tier2_min'=>'Mốc rồng / mở chọn giọng (đ)','tier3_min'=>'Mốc tiên nữ / giọng VIP (đ)'] as $key=>$label): ?>
        <label><?=h($label)?><input type="number" name="<?=h($key)?>" min="1000" max="50000000" step="1" required value="<?=h($donate[$key])?>"></label>
      <?php endforeach ?>
      </div><p class="muted">Ba mức tăng dần. Thay đổi áp dụng cho đơn mới; mốc hiệu ứng được tính theo số tiền thực nhận.</p>
      <h3>Donate ghi âm (Voice)</h3>
      <label><input type="checkbox" name="voice_enabled" <?=!empty($donate['voice_enabled'])?'checked':''?>> Bật tab ghi âm trong phần Lời nhắn</label>
      <div class="speech-grid">
        <label>Số tiền tối thiểu ghi âm (đ)<input type="number" name="voice_min" min="1000" max="50000000" step="1" required value="<?=h($donate['voice_min'] ?? 50000)?>"></label>
        <label>Thời gian ghi âm tối đa (giây)<input type="number" name="voice_max_seconds" min="3" max="60" step="1" required value="<?=h($donate['voice_max_seconds'] ?? 15)?>"></label>
      </div>
      <p class="muted">Người dùng có thể ghi âm trực tiếp trên trình duyệt. Khi lên OBS, giọng AI đọc thông báo mở đầu rồi phát đoạn ghi âm của người dùng.</p>
    </section>
    <section data-panel="pk" role="tabpanel">
      <h3>Donate PK đối đầu</h3>
      <label><input type="checkbox" name="pk_enabled" <?=$donate['pk_enabled']?'checked':''?>> Bật nhận donate PK</label>
      <div class="speech-grid">
        <label>Số tiền tối thiểu (đ)<input type="number" name="pk_min" min="1000" max="50000000" step="1" required value="<?=h($donate['pk_min'])?>"></label>
        <label>Thời gian mỗi trận (giây)<input type="number" name="pk_duration" min="30" max="86400" step="1" required value="<?=h($donate['pk_duration'])?>"></label>
      </div>
      <p class="muted">Mỗi trận bắt đầu khi lượt donate PK đầu tiên được xác nhận và tự kết thúc khi hết thời gian. Quản lý tên, ảnh và trạng thái option tại <a href="admin.php?view=pk">Cấu hình option PK</a>.</p>
    </section>
    <section data-panel="music" role="tabpanel">
      <h3>Donate phát nhạc YouTube</h3>
      <label><input type="checkbox" name="music_enabled" <?=$donate['music_enabled']?'checked':''?>> Bật donate phát nhạc</label>
      <div class="speech-grid">
      <?php foreach (['music_min'=>['Số tiền tối thiểu (đ)',1000,50000000], 'music_seconds'=>['Thời lượng tối đa mỗi bài (giây)',10,3600], 'music_volume'=>['Âm lượng (%)',0,100], 'music_opacity'=>['Độ đậm nền trình phát (%)',0,100]] as $key=>[$label,$min,$max]): ?>
        <label><?=h($label)?><input type="number" name="<?=h($key)?>" min="<?=$min?>" max="<?=$max?>" required value="<?=h($donate[$key])?>"></label>
      <?php endforeach ?>
        <label>Thứ tự phát<select name="music_order"><option value="time" <?=$donate['music_order']==='time'?'selected':''?>>Thanh toán trước phát trước</option><option value="amount" <?=$donate['music_order']==='amount'?'selected':''?>>Số tiền cao trước, bằng tiền theo thời gian</option></select></label>
      </div>
      <h3>Khung nhạc chờ</h3>
      <label><input type="checkbox" name="music_idle_enabled" <?=$donate['music_idle_enabled']?'checked':''?>> Luôn hiển thị khung nhạc chờ khi chưa có bài</label>
      <label>Nội dung mời order nhạc<textarea name="music_idle_message" maxlength="300" rows="3"><?=h($donate['music_idle_message'])?></textarea></label>
      <p class="muted">Khung chờ xuất hiện khi bật donate phát nhạc và hàng đợi trống. Khi có bài, khung tự chuyển sang trình phát.</p>
      <h3>Vị trí và kích thước trong OBS</h3>
      <p class="muted">Khung 1920 × 1080. Kéo trình phát trong preview hoặc nhập thông số. Widget hiển thị tên bài, tiến độ và bài sắp phát. Vùng video được đặt trong suốt hoàn toàn.</p>
      <div class="speech-grid">
      <?php foreach (['music_x'=>['Cách trái X',0,1680], 'music_y'=>['Cách trên Y',0,940], 'music_width'=>['Chiều rộng',240,960], 'music_height'=>['Chiều cao',140,700]] as $key=>[$label,$min,$max]): ?>
        <label><?=h($label)?> (px)<input type="number" name="<?=h($key)?>" min="<?=$min?>" max="<?=$max?>" required value="<?=h($donate[$key])?>"></label>
      <?php endforeach ?>
      </div>
      <label>Xem trước<select name="music_preview_state"><option value="playing">Đang phát nhạc</option><option value="idle">Chờ order nhạc</option></select></label>
      <div class="preview-iframe-wrapper"><iframe id="musicPositionPreview" src="music-preview.html?v=36" title="Preview vị trí và kích thước trình phát nhạc"></iframe></div>
      <p class="muted">Nhạc chỉ xếp hàng khi thanh toán đủ mức tối thiểu. Chọn tự động phát hoặc phê duyệt từng bài tại <a href="admin.php?view=music">Hàng đợi nhạc</a>. Video bị chặn nhúng hoặc lỗi sẽ được bỏ qua. Bài đang phát hoàn tất trước khi áp dụng thứ tự mới.</p>
    </section>
    <button type="submit">Lưu cài đặt donate</button>
  </form>
  <section class="speech-panel" aria-labelledby="kpiTitle">
    <h3 id="kpiTitle">KPI donate</h3>
    <p>Đã nhận <strong><?=h(number_format($kpi['total'], 0, ',', '.'))?>đ</strong> · <?=h($kpi['percent'])?>%</p>
    <p class="muted">KPI tiếp tục cộng qua các ngày cho đến khi bạn reset. Các mốc chia đều theo thứ tự.</p>
    <form method="post" enctype="multipart/form-data" id="kpiSettings">
      <?php csrf_field() ?>
      <input type="hidden" name="action" value="save_kpi_settings">
      <div class="speech-grid">
        <label>Mục tiêu (đ) <input type="number" name="target_amount" min="0" max="1000000000" step="1" required value="<?=h($kpi['target'])?>"></label>
        <label>Số mốc <select name="stage_count">
          <option value="4" <?=$kpi['stage_count']===4?'selected':''?>>4 mốc</option>
          <option value="5" <?=$kpi['stage_count']===5?'selected':''?>>5 mốc</option>
        </select></label>
      </div>
      <p class="muted">Kéo tay nắm hoặc dùng mũi tên để đổi thứ tự. GIF, PNG, JPG hoặc WebP, tối đa 2 MB mỗi tệp.</p>
      <div class="kpi-admin-stage">
        <img src="<?=h($kpi['base_image'])?>" alt="" width="56" height="72" loading="lazy">
        <label>Ảnh ban đầu (0%) <input type="file" name="kpi_base" accept="image/gif,image/png,image/jpeg,image/webp"></label>
      </div>
      <ol id="kpiStageList" class="kpi-admin-stages">
      <?php $position = 0; foreach ($kpi['stage_images'] as $key=>$path): $position++; ?>
        <li class="kpi-admin-stage">
          <input type="hidden" name="stage_order[]" value="<?=h($key)?>">
          <?php if ($path): ?><img src="<?=h($path)?>" alt="" width="56" height="72" loading="lazy"><?php endif ?>
          <label><span data-kpi-stage-label><?=$position <= $kpi['stage_count'] ? 'Mốc '.($position * 100 / $kpi['stage_count']).'%' : 'Dự phòng'?></span>
            <input type="file" name="<?=h('kpi_'.$key)?>" accept="image/gif,image/png,image/jpeg,image/webp">
          </label>
          <div class="kpi-stage-controls">
            <span draggable="true" data-kpi-drag aria-hidden="true" title="Kéo để đổi thứ tự">⠿</span>
            <button type="button" data-kpi-move="-1" aria-label="Đưa mốc lên trước">↑</button>
            <button type="button" data-kpi-move="1" aria-label="Đưa mốc xuống sau">↓</button>
          </div>
        </li>
      <?php endforeach ?>
      </ol>
      <button type="submit">Lưu KPI</button>
    </form>
    <form method="post" id="resetKpiForm">
      <?php csrf_field() ?>
      <input type="hidden" name="action" value="reset_kpi">
      <button type="submit">Reset KPI về 0đ</button>
    </form>
    <p class="muted">Browser Source 360 × 640 px. OBS hiện trong 1 phút và phát tiếng báo khi đạt mốc mới.</p>
    <a href="kpi-overlay.html" target="_blank" rel="noopener">Mở trang Browser Source KPI ↗</a>
  </section>
  <section class="speech-panel" aria-labelledby="donateSoundTitle">
    <h3 id="donateSoundTitle">Âm thanh donate</h3>
    <p class="muted">Tệp MP3 tối đa 2 MB. OBS phát tối đa 10 giây đầu làm tiếng báo donate.</p>
    <?php if ($donateSound): ?>
      <audio id="donateSoundPreview" controls preload="none" src="<?=h($donateSound)?>" aria-label="Nghe thử âm thanh donate đã lưu"></audio>
    <?php else: ?>
      <p class="muted">Đang dùng âm thanh mặc định.</p>
    <?php endif ?>
    <form method="post">
      <?php csrf_field() ?>
      <input type="hidden" name="action" value="save_donate_sound_volume">
      <label for="donateSoundVolume">Âm lượng tiếng báo · <output id="donateSoundVolumeValue" for="donateSoundVolume"><?=h($donateSoundVolume)?>%</output></label>
      <input id="donateSoundVolume" type="range" name="donate_sound_volume" min="0" max="100" step="1" value="<?=h($donateSoundVolume)?>">
      <p class="muted">0% tắt tiếng báo. Chuông mặc định không phát cho lượt dưới 50.000đ.</p>
      <button type="submit">Lưu âm lượng</button>
    </form>
    <form method="post" enctype="multipart/form-data">
      <?php csrf_field() ?>
      <input type="hidden" name="action" value="upload_donate_sound">
      <label>Chọn tệp MP3 <input type="file" name="donate_sound" accept=".mp3,audio/mpeg" required></label>
      <button type="submit">Lưu âm thanh</button>
    </form>
    <?php if ($donateSound) action_form('reset_donate_sound', [], 'Dùng lại âm thanh mặc định'); ?>
  </section>
  <section class="speech-panel" aria-labelledby="donorSkinTitle">
    <h3 id="donorSkinTitle">Skin</h3>
    <p class="muted">Skin mới xuất hiện trong hồ sơ donate. Người dùng mở khóa theo cấp và chọn một skin để hiển thị trên OBS.</p>
    <form method="post" enctype="multipart/form-data">
      <?php csrf_field() ?>
      <input type="hidden" name="action" value="upload_donor_skin">
      <div class="speech-grid">
        <label>Tên skin <input name="skin_name" maxlength="60" required></label>
        <label>Tệp GIF <input type="file" name="skin_gif" accept=".gif,image/gif" required></label>
      </div>
      <p class="muted">Tối đa 2 MB và 1024 × 1024 px.</p>
      <button type="submit">Thêm skin</button>
    </form>
    <h4>Skin hiện có</h4>
    <?php $skinCatalog = donor_skin_catalog($db); ?>
    <?php if (!$skinCatalog): ?><p class="muted">Chưa có skin nào.</p><?php endif ?>
    <ul class="admin-skin-list" id="adminSkinList">
      <?php foreach ($skinCatalog as $key=>$skin): ?>
        <li data-skin-key="<?=h($key)?>">
          <img src="<?=h($skin['url'])?>" alt="" width="48" height="48" loading="lazy"><span><?=h($skin['name'])?></span>
          <?php if (count($skinCatalog)>1): ?>
            <span draggable="true" data-skin-handle title="Kéo để đổi thứ tự" aria-hidden="true">⠿</span>
            <button type="button" data-skin-move="-1" aria-label="<?=h('Đưa '.$skin['name'].' lên trước')?>">↑</button>
            <button type="button" data-skin-move="1" aria-label="<?=h('Đưa '.$skin['name'].' xuống sau')?>">↓</button>
          <?php endif ?>
          <form method="post" data-remove-skin>
            <?php csrf_field() ?>
            <input type="hidden" name="action" value="remove_donor_skin">
            <input type="hidden" name="skin_key" value="<?=h($key)?>">
            <button type="submit" aria-label="<?=h('Xóa skin '.$skin['name'])?>">Xóa</button>
          </form>
        </li>
      <?php endforeach ?>
    </ul>
    <?php if (count($skinCatalog)>1): ?>
      <p class="muted">Kéo tay nắm ⠿ vào skin muốn đổi vị trí, hoặc dùng các nút mũi tên. Ba skin đầu sẽ xuất hiện trước trong hồ sơ.</p>
      <form method="post" id="adminSkinOrder">
        <?php csrf_field() ?>
        <input type="hidden" name="action" value="save_donor_skin_order">
        <input type="hidden" name="skin_order">
        <button type="submit" disabled>Lưu thứ tự skin</button>
      </form>
    <?php endif ?>
  </section>
</section>
