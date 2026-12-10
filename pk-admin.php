<?php
if (empty($loggedIn)) { http_response_code(403); exit; }
$donate = donation_settings($db);
$options = pk_options($db, false);
$initialMode = (($_GET['mode'] ?? '') === 'compact') ? 'compact' : 'full';
$previewQuery = http_build_query([
    'v' => 5,
    'mode' => $initialMode,
    'x' => (int)($donate['pk_x'] ?? 510),
    'y' => (int)($donate['pk_y'] ?? 70),
    'w' => (int)($donate['pk_width'] ?? 900),
    'h' => (int)($donate['pk_height'] ?? 340),
    'cx' => (int)($donate['pk_compact_x'] ?? 700),
    'cy' => (int)($donate['pk_compact_y'] ?? 28),
    'cw' => (int)($donate['pk_compact_width'] ?? 520),
]);
?>
<section class="settings-workspace" data-tabs="pk" aria-labelledby="pkAdminTitle">
  <div class="workspace-tabs is-pills" role="tablist" aria-label="Cấu hình PK">
    <button type="button" role="tab" data-tab="layout">Vị trí &amp; Khung OBS</button>
    <button type="button" role="tab" data-tab="options">Đội thi đấu PK (<?=count($options)?>)</button>
  </div>

  <div class="workspace-split">
    <div class="workspace-col-main">
      <section class="workspace-card" data-panel="layout" role="tabpanel">
        <header class="card-section-head">
          <div class="head-with-reset">
            <h2 id="pkAdminTitle" style="font-size:18px;margin:0">Vị trí và kích thước PK trên OBS</h2>
            <button type="button" class="link-reset-btn" id="pkPositionReset">(Đặt lại mặc định)</button>
          </div>
          <p class="muted">Chọn chế độ để kéo chỉnh riêng <strong>Khung lớn</strong> (hiện 5s khi có donate) và <strong>Khung thu gọn</strong> (hiện xuyên suốt trận).</p>
        </header>
        <form method="post" id="pkPositionForm">
          <input type="hidden" name="action" value="save_pk_layout">
          <?php csrf_field(); ?>
          <label>Chế độ xem trước &amp; chỉnh khung
            <select name="pk_preview_mode" id="pkPreviewMode">
              <option value="full" <?=$initialMode === 'full' ? 'selected' : ''?>>Khung lớn (khi vừa có donate · 5 giây)</option>
              <option value="compact" <?=$initialMode === 'compact' ? 'selected' : ''?>>Khung thu gọn (chỉ hiển thị tên &amp; số tiền)</option>
            </select>
          </label>
          <div id="pkFullFields" class="speech-grid" <?=$initialMode === 'compact' ? 'hidden' : ''?>>
            <?php foreach (['pk_x'=>['Cách trái X',0,1680],'pk_y'=>['Cách trên Y',0,740],'pk_width'=>['Chiều rộng',320,1400],'pk_height'=>['Chiều cao',180,800]] as $key=>[$label,$min,$max]): ?>
              <label><?=h($label)?> (px)<input type="number" name="<?=h($key)?>" min="<?=$min?>" max="<?=$max?>" step="1" required value="<?=h($donate[$key] ?? 0)?>"></label>
            <?php endforeach; ?>
          </div>
          <div id="pkCompactFields" class="speech-grid" <?=$initialMode === 'full' ? 'hidden' : ''?>>
            <?php foreach (['pk_compact_x'=>['Cách trái X (thu gọn)',0,1660],'pk_compact_y'=>['Cách trên Y (thu gọn)',0,1000],'pk_compact_width'=>['Chiều rộng (thu gọn)',260,1200]] as $key=>[$label,$min,$max]): ?>
              <label><?=h($label)?> (px)<input type="number" name="<?=h($key)?>" min="<?=$min?>" max="<?=$max?>" step="1" required value="<?=h($donate[$key] ?? 0)?>"></label>
            <?php endforeach; ?>
          </div>
          <p id="pkPositionStatus" class="muted" role="status" aria-live="polite">Vị trí đã lưu trên khung OBS 1920 × 1080. Kéo khung PK bên phải để chỉnh.</p>
          <footer class="card-footer">
            <a class="btn-ghost-link" href="admin.php?view=donate&amp;tab=pk">Mức tiền &amp; thời lượng PK →</a>
            <button type="submit">Lưu vị trí PK</button>
          </footer>
        </form>
      </section>

      <section class="workspace-card" data-panel="options" role="tabpanel">
        <header class="card-section-head">
          <h3>Danh sách bên thi đấu PK</h3>
          <p class="muted">Mỗi option là một phe nhận donate. Tải ảnh đại diện vuông, sắp xếp thứ tự và bật các phe tham gia trận.</p>
        </header>
        <?php foreach (array_merge($options, [['id'=>0,'name'=>'','image_path'=>'','active'=>1,'sort_order'=>count($options)]]) as $option): ?>
        <form method="post" enctype="multipart/form-data" class="pk-option-editor subcard-form">
          <?php csrf_field(); ?><input type="hidden" name="action" value="save_pk_option"><input type="hidden" name="id" value="<?=h($option['id'])?>">
          <div class="pk-option-row">
            <?php if ($option['image_path']): ?>
              <img src="<?=h($option['image_path'])?>" alt="<?=h($option['name'])?>" width="72" height="72" class="pk-option-thumb" loading="lazy">
            <?php endif ?>
            <div class="pk-option-fields">
              <div class="speech-grid">
                <label>Tên đội / option<input name="name" maxlength="80" required value="<?=h($option['name'])?>" placeholder="Ví dụ: Đội Rồng"></label>
                <label>Thứ tự hiển thị<input name="sort_order" type="number" min="0" max="999" value="<?=h($option['sort_order'])?>"></label>
              </div>
              <label>Ảnh đại diện (JPG, PNG, GIF, WebP · tối đa 2 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp"></label>
            </div>
          </div>
          <div class="card-footer is-compact">
            <label class="toggle-row" style="margin:0"><input type="checkbox" name="active" <?=$option['active']?'checked':''?>> Đang mở cho người xem</label>
            <div class="bar" style="margin:0;gap:8px">
              <?php if ($option['id']): ?><button type="submit" name="delete" value="1" class="btn-mini is-danger" formnovalidate>Xóa</button><?php endif ?>
              <button type="submit"><?=$option['id'] ? 'Lưu option' : '＋ Thêm option mới'?></button>
            </div>
          </div>
        </form>
        <?php endforeach ?>
      </section>
    </div>

    <aside class="workspace-col-preview" aria-label="Khung xem trước PK OBS">
      <div class="preview-card">
        <header class="preview-card-head">
          <span class="preview-title"><span class="preview-dot" aria-hidden="true"></span>Xem trước PK · 1920 × 1080</span>
          <span class="preview-status-badge"><?=$donate['pk_enabled'] ? 'Đang bật' : 'Đang tắt'?></span>
        </header>
        <div class="preview-iframe-wrapper" style="touch-action:none">
          <iframe id="pkPositionPreview" src="pk-preview.html?<?=h($previewQuery)?>" title="Kéo và đổi kích thước khung PK OBS"></iframe>
        </div>
        <footer class="preview-card-foot">
          <span class="muted">Kéo hoặc kéo góc khung PK để căn chỉnh</span>
          <a class="btn-preview-action is-accent" href="overlay.html?preview=1&amp;pk=1&amp;autoplay=1" target="_blank" rel="noopener">▶ Xem chuyển cảnh ↗</a>
        </footer>
      </div>
    </aside>
  </div>
</section>
