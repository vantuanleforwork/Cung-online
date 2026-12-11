<?php
if (empty($loggedIn)) { http_response_code(403); exit; }
$donate = donation_settings($db);
$donateSound = donate_sound_url();
$donateSoundVolume = donate_sound_volume($db);
$kpi = kpi_progress($db);
$bankReady = bank_accounts_table_ready($db);
$activeBank = active_bank_account($db);
$bankAccounts = $bankReady ? bank_accounts_list($db) : [];
$skinCatalog = donor_skin_catalog($db);
$firstSkin = $skinCatalog ? reset($skinCatalog) : null;
$kpiCurrentImage = !empty($kpi['image']) ? $kpi['image'] : $kpi['base_image'];
$effectState = active_tier_effects($db, $donate);
$effectCatalog = $effectState['catalog'];
$tier1Fx = $effectState['tier2_effect'];
$tier2Fx = $effectState['tier3_effect'];
?>
<section data-tabs="donate" class="settings-workspace">
  <div class="workspace-tabs is-pills" role="tablist" aria-label="Cài đặt donate">
    <button type="button" role="tab" data-tab="message">Nội dung &amp; Mức tiền</button>
    <button type="button" role="tab" data-tab="effects">Kho hiệu ứng</button>
    <button type="button" role="tab" data-tab="skins">Hình ảnh / Skin</button>
    <button type="button" role="tab" data-tab="sound">Âm thanh</button>
    <button type="button" role="tab" data-tab="music">Phát nhạc</button>
    <button type="button" role="tab" data-tab="kpi">Mục tiêu KPI</button>
    <button type="button" role="tab" data-tab="pk">Mức tiền PK</button>
    <button type="button" role="tab" data-tab="bank">Ngân hàng nhận</button>
  </div>

  <div class="workspace-split">
    <div class="workspace-col-main">
      <form method="post" id="donationSettingsForm">
        <?php csrf_field() ?>
        <input type="hidden" name="action" value="save_donation_settings">
        <input type="hidden" name="active_tab" value="message">

        <section class="workspace-card" data-panel="message" role="tabpanel">
          <header class="card-section-head">
            <h3>Mức tiền &amp; hiệu ứng lời nhắn</h3>
            <p class="muted">Cá nhân hóa các ngưỡng kích hoạt hiệu ứng, giọng chọn và tin nhắn ghi âm trên buổi live.</p>
          </header>
          <div class="speech-grid">
            <?php foreach (['message_min'=>'Donate tối thiểu (đ)','tier2_min'=>'Mốc 1 · Hiệu ứng & chọn giọng (đ)','tier3_min'=>'Mốc 2 · Hiệu ứng & giọng VIP (đ)'] as $key=>$label): ?>
              <label><?=h($label)?><input type="number" name="<?=h($key)?>" min="1000" max="50000000" step="1" required value="<?=h($donate[$key])?>"></label>
            <?php endforeach ?>
          </div>
          <div class="speech-grid" style="margin-top:12px">
            <label>Video hiệu ứng Mốc 1
              <select name="tier2_effect">
                <?php foreach ($effectCatalog as $fxKey => $fxItem): ?>
                  <option value="<?=h($fxKey)?>" <?=$tier1Fx===$fxKey?'selected':''?>><?=h($fxItem['name'])?> (<?=number_format((float)$fxItem['seconds'], 1)?>s)</option>
                <?php endforeach ?>
                <option value="none" <?=$tier1Fx==='none'?'selected':''?>>Không phát video hiệu ứng</option>
              </select>
            </label>
            <label>Video hiệu ứng Mốc 2
              <select name="tier3_effect">
                <?php foreach ($effectCatalog as $fxKey => $fxItem): ?>
                  <option value="<?=h($fxKey)?>" <?=$tier2Fx===$fxKey?'selected':''?>><?=h($fxItem['name'])?> (<?=number_format((float)$fxItem['seconds'], 1)?>s)</option>
                <?php endforeach ?>
                <option value="none" <?=$tier2Fx==='none'?'selected':''?>>Không phát video hiệu ứng</option>
              </select>
            </label>
          </div>
          <p class="muted">Ba mức tăng dần (Tối thiểu &lt; Mốc 1 &lt; Mốc 2). Quản lý thêm video trong tab <strong>Kho hiệu ứng</strong>.</p>

          <div class="card-divider"></div>
          <header class="card-section-head">
            <h3>Donate ghi âm (Voice Note)</h3>
            <p class="muted">Người ủng hộ ghi âm trực tiếp trên trình duyệt; OBS đọc câu mở đầu rồi phát đoạn ghi âm.</p>
          </header>
          <label class="toggle-row"><input type="checkbox" name="voice_enabled" <?=!empty($donate['voice_enabled'])?'checked':''?>> Bật tab ghi âm trong phần Lời nhắn</label>
          <div class="speech-grid">
            <label>Số tiền tối thiểu ghi âm (đ)<input type="number" name="voice_min" min="1000" max="50000000" step="1" required value="<?=h($donate['voice_min'] ?? 50000)?>"></label>
            <label>Thời lượng ghi âm tối đa (giây)<input type="number" name="voice_max_seconds" min="3" max="60" step="1" required value="<?=h($donate['voice_max_seconds'] ?? 15)?>"></label>
          </div>
          <footer class="card-footer">
            <a class="btn-ghost-link" href="admin.php?view=speech">Chỉnh mẫu câu &amp; giọng đọc AI →</a>
            <button type="submit">Cập nhật cài đặt</button>
          </footer>
        </section>

        <section class="workspace-card" data-panel="music" role="tabpanel">
          <header class="card-section-head">
            <h3>Donate phát nhạc YouTube</h3>
            <p class="muted">Nhạc tự động vào hàng đợi khi thanh toán đủ mức tối thiểu.</p>
          </header>
          <label class="toggle-row"><input type="checkbox" name="music_enabled" <?=$donate['music_enabled']?'checked':''?>> Bật nhận donate phát nhạc</label>
          <div class="speech-grid">
            <label>Số tiền tối thiểu (đ)<input type="number" name="music_min" min="1000" max="50000000" required value="<?=h($donate['music_min'])?>"></label>
            <label>Thời lượng tối đa mỗi bài (giây)<input type="number" name="music_seconds" min="10" max="3600" required value="<?=h($donate['music_seconds'])?>"></label>
            <div class="field-block range-control">
              <label class="range-label"><span>Âm lượng trình phát</span><strong data-range-value><?=h($donate['music_volume'])?>%</strong></label>
              <input type="range" min="0" max="100" value="<?=h($donate['music_volume'])?>" data-range-for="music_volume" data-unit="%" aria-label="Thanh trượt âm lượng nhạc">
              <input type="number" name="music_volume" min="0" max="100" required value="<?=h($donate['music_volume'])?>" aria-label="Âm lượng (%)">
            </div>
            <div class="field-block range-control">
              <label class="range-label"><span>Độ đậm nền trình phát</span><strong data-range-value><?=h($donate['music_opacity'])?>%</strong></label>
              <input type="range" min="0" max="100" value="<?=h($donate['music_opacity'])?>" data-range-for="music_opacity" data-unit="%" aria-label="Thanh trượt độ đậm nền trình phát">
              <input type="number" name="music_opacity" min="0" max="100" required value="<?=h($donate['music_opacity'])?>" aria-label="Độ đậm nền trình phát (%)">
            </div>
          </div>
          <label>Thứ tự ưu tiên phát
            <select name="music_order">
              <option value="time" <?=$donate['music_order']==='time'?'selected':''?>>Thanh toán trước phát trước</option>
              <option value="amount" <?=$donate['music_order']==='amount'?'selected':''?>>Số tiền cao trước, bằng tiền theo thời gian</option>
            </select>
          </label>

          <div class="card-divider"></div>
          <header class="card-section-head">
            <h3>Khung nhạc chờ &amp; Tọa độ OBS</h3>
            <p class="muted">Khung 1920 × 1080. Kéo trực tiếp thẻ nhạc ở cột Xem trước bên phải hoặc nhập thông số pixel.</p>
          </header>
          <label class="toggle-row"><input type="checkbox" name="music_idle_enabled" <?=$donate['music_idle_enabled']?'checked':''?>> Luôn hiển thị khung nhạc chờ khi chưa có bài</label>
          <label>Nội dung mời order nhạc<textarea name="music_idle_message" maxlength="300" rows="2"><?=h($donate['music_idle_message'])?></textarea></label>
          <div class="speech-grid">
            <?php foreach (['music_x'=>['Cách trái X',0,1680], 'music_y'=>['Cách trên Y',0,940], 'music_width'=>['Chiều rộng',240,960], 'music_height'=>['Chiều cao',140,700]] as $key=>[$label,$min,$max]): ?>
              <label><?=h($label)?> (px)<input type="number" name="<?=h($key)?>" min="<?=$min?>" max="<?=$max?>" required value="<?=h($donate[$key])?>"></label>
            <?php endforeach ?>
          </div>
          <footer class="card-footer">
            <a class="btn-ghost-link" href="admin.php?view=music">Quản lý Hàng đợi nhạc ↗</a>
            <button type="submit">Cập nhật cài đặt</button>
          </footer>
        </section>

        <section class="workspace-card" data-panel="pk" role="tabpanel">
          <header class="card-section-head">
            <h3>Mức tiền &amp; thời lượng trận PK</h3>
            <p class="muted">Mỗi trận bắt đầu khi lượt donate PK đầu tiên được xác nhận và tự kết thúc khi hết thời gian.</p>
          </header>
          <label class="toggle-row"><input type="checkbox" name="pk_enabled" <?=$donate['pk_enabled']?'checked':''?>> Bật nhận donate PK đối đầu</label>
          <div class="speech-grid">
            <label>Số tiền tối thiểu (đ)<input type="number" name="pk_min" min="1000" max="50000000" step="1" required value="<?=h($donate['pk_min'])?>"></label>
            <label>Thời gian mỗi trận (giây)<input type="number" name="pk_duration" min="30" max="86400" step="1" required value="<?=h($donate['pk_duration'])?>"></label>
          </div>
          <footer class="card-footer">
            <a class="btn-ghost-link" href="admin.php?view=pk">Quản lý đội thi đấu &amp; khung PK OBS →</a>
            <button type="submit">Cập nhật cài đặt</button>
          </footer>
        </section>
      </form>

      <section class="workspace-card" data-panel="effects" role="tabpanel" aria-labelledby="effectLibraryTitle">
        <header class="card-section-head">
          <h3 id="effectLibraryTitle">Kho hiệu ứng video OBS</h3>
          <p class="muted">Chọn hiệu ứng từ kho để phát toàn màn hình 1920 × 1080 khi người xem donate đạt Mốc 1 hoặc Mốc 2.</p>
        </header>
        <form method="post" class="subcard-form" id="tierEffectsForm">
          <?php csrf_field() ?>
          <input type="hidden" name="action" value="save_tier_effects">
          <div class="speech-grid">
            <label>Hiệu ứng Mốc 1 (<?=number_format((int)$donate['tier2_min'], 0, ',', '.')?>đ+)
              <select name="tier2_effect" id="effectSelectTier1">
                <?php foreach ($effectCatalog as $fxKey => $fxItem): ?>
                  <option value="<?=h($fxKey)?>" <?=$tier1Fx===$fxKey?'selected':''?>><?=h($fxItem['name'])?> · <?=number_format((float)$fxItem['seconds'], 1)?>s</option>
                <?php endforeach ?>
                <option value="none" <?=$tier1Fx==='none'?'selected':''?>>Không phát video hiệu ứng</option>
              </select>
            </label>
            <label>Hiệu ứng Mốc 2 (<?=number_format((int)$donate['tier3_min'], 0, ',', '.')?>đ+)
              <select name="tier3_effect" id="effectSelectTier2">
                <?php foreach ($effectCatalog as $fxKey => $fxItem): ?>
                  <option value="<?=h($fxKey)?>" <?=$tier2Fx===$fxKey?'selected':''?>><?=h($fxItem['name'])?> · <?=number_format((float)$fxItem['seconds'], 1)?>s</option>
                <?php endforeach ?>
                <option value="none" <?=$tier2Fx==='none'?'selected':''?>>Không phát video hiệu ứng</option>
              </select>
            </label>
          </div>
          <div class="card-footer is-compact">
            <span class="muted">OBS tự cập nhật hiệu ứng mới cho lượt donate kế tiếp mà không cần tải lại nguồn.</span>
            <button type="submit">Lưu hiệu ứng 2 mốc</button>
          </div>
        </form>

        <div class="card-divider"></div>
        <h4>Danh sách video trong kho (<?=count($effectCatalog)?>)</h4>
        <ul class="effect-library-list">
          <?php foreach ($effectCatalog as $fxKey => $fxItem): ?>
            <li class="effect-library-item <?=($tier1Fx===$fxKey || $tier2Fx===$fxKey) ? 'is-assigned' : ''?>">
              <video class="effect-thumb-video" src="<?=h($fxItem['preview_src'])?>" muted playsinline preload="metadata" width="96" height="54"></video>
              <div class="effect-item-copy">
                <div class="effect-item-head">
                  <strong><?=h($fxItem['name'])?></strong>
                  <?php if ($tier1Fx === $fxKey): ?><span class="active-pill">MỐC 1</span><?php endif ?>
                  <?php if ($tier2Fx === $fxKey): ?><span class="active-pill">MỐC 2</span><?php endif ?>
                </div>
                <span class="muted"><?=number_format((float)$fxItem['seconds'], 1)?> giây · <?=h($fxItem['desc'])?></span>
              </div>
              <div class="effect-item-actions">
                <button type="button" class="btn-mini" data-preview-effect="<?=h($fxKey)?>" data-preview-effect-name="<?=h($fxItem['name'])?>">▶ Xem thử</button>
                <?php if (empty($fxItem['builtin'])): ?>
                  <form method="post" class="inline" data-confirm-delete="Bạn có chắc muốn xóa hiệu ứng <?=h($fxItem['name'])?> khỏi kho?">
                    <?php csrf_field() ?>
                    <input type="hidden" name="action" value="remove_effect_video">
                    <input type="hidden" name="effect_key" value="<?=h($fxKey)?>">
                    <button type="submit" class="btn-mini is-danger">Xóa</button>
                  </form>
                <?php endif ?>
              </div>
            </li>
          <?php endforeach ?>
        </ul>

        <div class="card-divider"></div>
        <details class="bank-add-box">
          <summary>＋ Tải thêm video MP4 vào kho hiệu ứng</summary>
          <form method="post" enctype="multipart/form-data" style="margin-top:12px">
            <?php csrf_field() ?>
            <input type="hidden" name="action" value="upload_effect_video">
            <div class="speech-grid">
              <label>Tên hiệu ứng <input name="effect_name" maxlength="80" required placeholder="VD: Chidori, Pháo hoa..."></label>
              <label>Chế độ tách nền OBS
                <select name="chroma_mode">
                  <option value="classic">Tách nền xanh dương chuẩn</option>
                  <option value="slate">Tách nền xanh studio (bảo vệ tia sáng cyan)</option>
                  <option value="none">Không tách nền (giữ nguyên video)</option>
                </select>
              </label>
            </div>
            <label>Tệp video MP4 (H.264/AAC · 0.5–30 giây · tối đa 25 MB)
              <input type="file" name="effect_mp4" accept=".mp4,video/mp4" required>
            </label>
            <div class="card-footer is-compact">
              <span class="muted">Khuyên dùng khung ngang 1920 × 1080 để khớp khung OBS.</span>
              <button type="submit">＋ Thêm vào kho</button>
            </div>
          </form>
        </details>
      </section>

      <section class="workspace-card" data-panel="skins" role="tabpanel" aria-labelledby="donorSkinTitle">
        <header class="card-section-head">
          <h3 id="donorSkinTitle">Hình ảnh / Skin người ủng hộ</h3>
          <p class="muted">Người ủng hộ mở khóa skin theo cấp VIP và chọn hiển thị kèm tên khi thông báo lên OBS.</p>
        </header>
        <form method="post" enctype="multipart/form-data" class="subcard-form">
          <?php csrf_field() ?>
          <input type="hidden" name="action" value="upload_donor_skin">
          <div class="speech-grid">
            <label>Tên skin <input name="skin_name" maxlength="60" required placeholder="VD: Rồng Lửa, Itachi..."></label>
            <label>Tệp ảnh động GIF <input type="file" name="skin_gif" accept=".gif,image/gif" required></label>
          </div>
          <div class="card-footer is-compact">
            <span class="muted">GIF tối đa 2 MB · 1024 × 1024 px.</span>
            <button type="submit">＋ Thêm skin</button>
          </div>
        </form>

        <div class="card-divider"></div>
        <h4>Danh sách Skin hiện có (<?=count($skinCatalog)?>)</h4>
        <?php if (!$skinCatalog): ?><p class="muted">Chưa có skin nào được tải lên.</p><?php endif ?>
        <ul class="admin-skin-list" id="adminSkinList">
          <?php foreach ($skinCatalog as $key=>$skin): ?>
            <li data-skin-key="<?=h($key)?>">
              <img src="<?=h($skin['url'])?>" alt="" width="48" height="48" loading="lazy">
              <span class="skin-item-name"><?=h($skin['name'])?></span>
              <button type="button" class="btn-mini" data-preview-skin-url="<?=h($skin['url'])?>" title="Xem trên khung mẫu">Thử</button>
              <?php if (count($skinCatalog)>1): ?>
                <span draggable="true" data-skin-handle title="Kéo để đổi thứ tự" aria-hidden="true">⠿</span>
                <button type="button" class="btn-mini" data-skin-move="-1" aria-label="<?=h('Đưa '.$skin['name'].' lên trước')?>">↑</button>
                <button type="button" class="btn-mini" data-skin-move="1" aria-label="<?=h('Đưa '.$skin['name'].' xuống sau')?>">↓</button>
              <?php endif ?>
              <form method="post" data-remove-skin>
                <?php csrf_field() ?>
                <input type="hidden" name="action" value="remove_donor_skin">
                <input type="hidden" name="skin_key" value="<?=h($key)?>">
                <button type="submit" class="btn-mini is-danger" aria-label="<?=h('Xóa skin '.$skin['name'])?>">Xóa</button>
              </form>
            </li>
          <?php endforeach ?>
        </ul>
        <?php if (count($skinCatalog)>1): ?>
          <p class="muted">Kéo tay nắm ⠿ hoặc dùng mũi tên để sắp xếp. Ba skin đầu tiên hiển thị nổi bật trong hồ sơ.</p>
          <form method="post" id="adminSkinOrder" class="card-footer is-compact">
            <?php csrf_field() ?>
            <input type="hidden" name="action" value="save_donor_skin_order">
            <input type="hidden" name="skin_order">
            <button type="submit" disabled>Lưu thứ tự skin</button>
          </form>
        <?php endif ?>
      </section>

      <section class="workspace-card" data-panel="sound" role="tabpanel" aria-labelledby="donateSoundTitle">
        <header class="card-section-head">
          <h3 id="donateSoundTitle">Âm thanh chuông báo donate</h3>
          <p class="muted">Phát trước khi giọng đọc AI cất tiếng. Hỗ trợ tệp MP3 tối đa 2 MB (phát tối đa 10 giây đầu).</p>
        </header>
        <form method="post" class="subcard-form">
          <?php csrf_field() ?>
          <input type="hidden" name="action" value="save_donate_sound_volume">
          <div class="range-control">
            <label class="range-label" for="donateSoundVolume">
              <span>Âm lượng tiếng báo</span>
              <output id="donateSoundVolumeValue" for="donateSoundVolume"><?=h($donateSoundVolume)?>%</output>
            </label>
            <input id="donateSoundVolume" type="range" name="donate_sound_volume" min="0" max="100" step="1" value="<?=h($donateSoundVolume)?>">
          </div>
          <div class="card-footer is-compact">
            <span class="muted">0% để tắt chuông. Chuông mặc định chỉ reo từ mốc 50.000đ.</span>
            <button type="submit">Lưu âm lượng</button>
          </div>
        </form>

        <div class="card-divider"></div>
        <form method="post" enctype="multipart/form-data" class="subcard-form">
          <?php csrf_field() ?>
          <input type="hidden" name="action" value="upload_donate_sound">
          <label>Tải lên tệp chuông báo MP3 mới <input type="file" name="donate_sound" accept=".mp3,audio/mpeg" required></label>
          <div class="card-footer is-compact">
            <span class="muted"><?=$donateSound ? 'Đang dùng âm thanh tùy chỉnh.' : 'Đang dùng âm thanh mặc định.'?></span>
            <button type="submit">Tải lên &amp; Lưu âm thanh</button>
          </div>
        </form>
        <?php if ($donateSound): ?>
          <div class="card-footer is-compact">
            <span class="muted">Muốn quay về tiếng chuông gốc của hệ thống?</span>
            <?php action_form('reset_donate_sound', [], 'Đặt lại âm thanh mặc định'); ?>
          </div>
        <?php endif ?>
      </section>

      <section class="workspace-card" data-panel="kpi" role="tabpanel" aria-labelledby="kpiTitle">
        <header class="card-section-head">
          <h3 id="kpiTitle">Mục tiêu KPI Donate</h3>
          <p class="muted">KPI cộng dồn qua các buổi live cho tới khi bạn bấm Reset. Các mốc ảnh tự chia đều theo %.</p>
        </header>
        <form method="post" enctype="multipart/form-data" id="kpiSettings">
          <?php csrf_field() ?>
          <input type="hidden" name="action" value="save_kpi_settings">
          <div class="speech-grid">
            <label>Mục tiêu cần đạt (đ) <input type="number" name="target_amount" min="0" max="1000000000" step="1" required value="<?=h($kpi['target'])?>"></label>
            <label>Số mốc biến hình <select name="stage_count">
              <option value="4" <?=$kpi['stage_count']===4?'selected':''?>>4 mốc (25% · 50% · 75% · 100%)</option>
              <option value="5" <?=$kpi['stage_count']===5?'selected':''?>>5 mốc (20% · 40% · 60% · 80% · 100%)</option>
            </select></label>
          </div>
          <p class="muted">Định dạng GIF, PNG, JPG hoặc WebP (tối đa 2 MB/tệp). Kéo ⠿ để sắp xếp lại mốc.</p>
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
                <button type="button" class="btn-mini" data-kpi-move="-1" aria-label="Đưa mốc lên trước">↑</button>
                <button type="button" class="btn-mini" data-kpi-move="1" aria-label="Đưa mốc xuống sau">↓</button>
              </div>
            </li>
          <?php endforeach ?>
          </ol>
          <div class="card-footer">
            <a class="btn-ghost-link" href="kpi-overlay.html" target="_blank" rel="noopener">Mở Browser Source KPI ↗</a>
            <button type="submit">Lưu cấu hình KPI</button>
          </div>
        </form>
        <div class="card-divider"></div>
        <form method="post" id="resetKpiForm" class="card-footer is-compact">
          <?php csrf_field() ?>
          <input type="hidden" name="action" value="reset_kpi">
          <span class="muted">Đặt lại tổng tiền tích lũy về 0đ (giữ nguyên mục tiêu &amp; ảnh).</span>
          <button type="submit" class="btn-secondary-action">Reset KPI về 0đ</button>
        </form>
      </section>

      <section class="workspace-card" data-panel="bank" role="tabpanel" aria-labelledby="bankSwitcherTitle">
        <header class="card-section-head">
          <h3 id="bankSwitcherTitle">Tài khoản ngân hàng nhận QR</h3>
          <p class="muted">Đổi nhanh tài khoản VietQR khi ngân hàng bảo trì. Khóa <code>PAY2S_SECRET</code> được bảo mật trên máy chủ.</p>
        </header>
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
          <div class="bank-account-item <?=$bank['is_active'] ? 'is-active' : ''?>">
            <div class="bar" style="justify-content:space-between;align-items:center;gap:12px;margin:0">
              <div>
                <strong><?=h($bank['label'])?></strong>
                <?php if ($bank['is_active']): ?><span class="active-pill">ĐANG NHẬN</span><?php endif ?>
                <div class="muted"><?=h($bank['bank_id'])?> · <code><?=h($bank['account_no'])?></code> · <?=h($bank['account_name'])?> · <?=$bank['has_secret'] ? 'PAY2S_SECRET riêng' : 'PAY2S_SECRET mặc định'?></div>
              </div>
              <div class="bar" style="margin:0;gap:8px">
                <?php if (!$bank['is_active']): ?>
                  <?php action_form('switch_bank_account', ['bank_account_id' => $bank['id']], 'Chọn dùng ngay'); ?>
                  <?php action_form('delete_bank_account', ['bank_account_id' => $bank['id']], 'Xóa'); ?>
                <?php endif ?>
              </div>
            </div>
            <details style="margin-top:10px">
              <summary>Sửa thông tin tài khoản</summary>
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
          <details class="bank-add-box">
            <summary>＋ Thêm ngân hàng dự phòng</summary>
            <form method="post" style="margin-top:12px">
              <?php csrf_field() ?><input type="hidden" name="action" value="save_bank_account"><input type="hidden" name="id" value="0">
              <div class="speech-grid">
                <label>Tên gợi nhớ <input name="label" maxlength="80" placeholder="VD: VCB dự phòng"></label>
                <label>Mã ngân hàng (VietQR) <input name="bank_id" list="vietqrBankCodes" maxlength="20" required placeholder="ACB, VCB, MB..."></label>
                <label>Số tài khoản <input name="account_no" maxlength="32" required placeholder="18810931"></label>
                <label>Tên chủ tài khoản <input name="account_name" maxlength="120" required placeholder="LE VAN TUAN"></label>
              </div>
              <label>PAY2S_SECRET (để trống nếu dùng chung trong config.php) <input type="password" name="pay2s_secret" maxlength="255" autocomplete="new-password"></label>
              <label class="toggle-row"><input type="checkbox" name="activate" value="1"> Kích hoạt nhận donate ngay sau khi thêm</label>
              <button type="submit">Thêm ngân hàng</button>
            </form>
          </details>
        <?php endif ?>
      </section>
    </div>

    <aside class="workspace-col-preview" aria-label="Khung xem trước trực tiếp">
      <div class="preview-card" data-panel="message skins sound pk bank">
        <header class="preview-card-head">
          <span class="preview-title"><span class="preview-dot" aria-hidden="true"></span>Xem trước</span>
          <span class="preview-status-badge" id="donateMockTierBadge">Đang bật</span>
        </header>
        <div class="donate-mock-stage" id="donateMockPreview">
          <div class="donate-mock-visual">
            <?php if ($firstSkin): ?>
              <img id="donateMockSkin" src="<?=h($firstSkin['url'])?>" alt="<?=h($firstSkin['name'])?>" width="112" height="112">
            <?php else: ?>
              <img id="donateMockSkin" src="assets/van-tuan-le-logo.png" alt="Logo kênh" width="96" height="96">
            <?php endif ?>
          </div>
          <p class="donate-mock-donor">Khách ủng hộ</p>
          <p class="donate-mock-amount-line">đã donate <strong id="donateMockAmount"><?=number_format((int)$donate['tier2_min'], 0, ',', '.')?></strong> đồng</p>
          <p class="donate-mock-msg">Chúc buổi livestream bùng nổ!</p>
        </div>
        <div class="preview-tier-strip" aria-label="Chọn mốc xem trước">
          <button type="button" class="preview-tier-btn" data-mock-tier="1" data-mock-field="message_min" data-mock-label="Mức tối thiểu · Cơ bản">Cơ bản</button>
          <button type="button" class="preview-tier-btn active" data-mock-tier="2" data-mock-field="tier2_min" data-mock-label="Hiệu ứng Mốc 1">✦ Mốc 1</button>
          <button type="button" class="preview-tier-btn" data-mock-tier="3" data-mock-field="tier3_min" data-mock-label="Hiệu ứng Mốc 2 · VIP">★ Mốc 2</button>
        </div>
        <?php if ($donateSound): ?>
          <div class="preview-audio-bar">
            <audio id="donateSoundPreview" controls preload="none" src="<?=h($donateSound)?>" aria-label="Nghe thử âm thanh donate đã lưu"></audio>
          </div>
        <?php endif ?>
        <footer class="preview-card-foot">
          <span class="muted">QR: <strong><?=h($activeBank['bank_id'] ?: 'Chưa đặt')?></strong> · <code><?=h($activeBank['account_no'] ?: '---')?></code></span>
          <div class="bar" style="margin:0;gap:8px">
            <?php if ($donateSound): ?><button type="button" class="btn-preview-action" id="playDonateSoundBtn">🔊 Chuông</button><?php endif ?>
            <button type="button" class="btn-preview-action is-accent" data-test-webhook-amount="<?=(int)$donate['tier2_min']?>">▶ Phát thử OBS</button>
          </div>
        </footer>
        <div id="obsWebhookFeedback" class="test-feedback" role="status" aria-live="polite"></div>
      </div>

      <div class="preview-card" id="effectPreviewContainer" data-overlay-key="<?=h(rawurlencode(OVERLAY_KEY))?>" data-panel="effects" hidden>
        <header class="preview-card-head">
          <span class="preview-title"><span class="preview-dot" aria-hidden="true"></span>Xem trước hiệu ứng · 1920 × 1080</span>
          <span class="preview-status-badge" id="effectPreviewBadge">Sẵn sàng</span>
        </header>
        <div class="preview-iframe-wrapper">
          <iframe id="effectPreviewIframe" src="overlay.html?preview=1&amp;k=<?=h(rawurlencode(OVERLAY_KEY))?>&amp;tier=2&amp;autoplay=0&amp;motion=1" allow="autoplay" title="Xem trước kho hiệu ứng trên khung OBS"></iframe>
        </div>
        <div class="preview-tier-strip" aria-label="Xem thử hiệu ứng theo mốc">
          <button type="button" class="preview-tier-btn active" data-preview-effect-slot="1">✦ Thử Mốc 1</button>
          <button type="button" class="preview-tier-btn" data-preview-effect-slot="2">★ Thử Mốc 2</button>
        </div>
        <footer class="preview-card-foot">
          <span class="muted">Bấm <strong>▶ Xem thử</strong> ở từng video trong kho để xem tách nền trực tiếp</span>
          <a id="effectPreviewOpenTab" href="overlay.html?preview=1&amp;k=<?=h(rawurlencode(OVERLAY_KEY))?>&amp;tier=2&amp;autoplay=1&amp;motion=1" target="_blank" rel="noopener noreferrer" class="btn-ghost-link">Mở tab riêng ↗</a>
        </footer>
      </div>

      <div class="preview-card" data-panel="music" hidden>
        <header class="preview-card-head">
          <span class="preview-title"><span class="preview-dot" aria-hidden="true"></span>Xem trước trình phát nhạc</span>
          <span class="preview-status-badge"><?=$donate['music_enabled'] ? 'Đang bật' : 'Đang tắt'?></span>
        </header>
        <div class="preview-toolbar">
          <label class="inline-select-label">Chế độ mẫu
            <select name="music_preview_state" form="donationSettingsForm">
              <option value="playing">Đang phát nhạc</option>
              <option value="idle">Chờ order nhạc</option>
            </select>
          </label>
        </div>
        <div class="preview-iframe-wrapper">
          <iframe id="musicPositionPreview" src="music-preview.html?v=36" title="Preview vị trí và kích thước trình phát nhạc"></iframe>
        </div>
        <footer class="preview-card-foot">
          <span class="muted">Khung OBS 1920 × 1080 · Kéo thẻ nhạc để đặt vị trí</span>
          <a class="btn-preview-action" href="admin.php?view=music">Hàng đợi nhạc ↗</a>
        </footer>
      </div>

      <div class="preview-card" data-panel="kpi" hidden>
        <header class="preview-card-head">
          <span class="preview-title"><span class="preview-dot" aria-hidden="true"></span>Xem trước KPI</span>
          <span class="preview-status-badge"><?=h($kpi['percent'])?>%</span>
        </header>
        <div class="donate-mock-stage is-kpi">
          <?php if ($kpiCurrentImage): ?>
            <img src="<?=h($kpiCurrentImage)?>" alt="Ảnh mốc KPI hiện tại" width="110" height="140" style="object-fit:contain;border-radius:10px">
          <?php endif ?>
          <p class="donate-mock-amount-line"><strong><?=h(number_format($kpi['total'], 0, ',', '.'))?>đ</strong> / <?=h(number_format($kpi['target'], 0, ',', '.'))?>đ</p>
          <div class="kpi-progress-track" aria-hidden="true"><span style="width:<?=min(100, max(0, (int)$kpi['percent']))?>%"></span></div>
          <p class="muted" style="margin:4px 0 0">Browser Source 360 × 640 px · Tự bật 60s khi lên mốc</p>
        </div>
        <footer class="preview-card-foot">
          <span class="muted"><?=h($kpi['stage_count'])?> mốc biến hình</span>
          <a class="btn-preview-action is-accent" href="kpi-overlay.html" target="_blank" rel="noopener">▶ Mở KPI OBS ↗</a>
        </footer>
      </div>
    </aside>
  </div>
</section>
