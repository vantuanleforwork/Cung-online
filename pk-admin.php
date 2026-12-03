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
<section class="speech-panel" aria-labelledby="pkAdminTitle">
  <h2 id="pkAdminTitle">Cấu hình option PK</h2>
  <p class="muted">Mỗi option là một bên thi đấu. Tải ảnh đại diện, đặt thứ tự hiển thị và bật những option đang nhận donate.</p>
  <p><a href="overlay.html?preview=1&amp;pk=1&amp;autoplay=1" target="_blank" rel="noopener">Xem thử chuyển cảnh khung PK lớn → khung thu gọn ↗</a></p>
  <h3>Vị trí và kích thước trong OBS</h3>
  <p class="muted">Khung ngang 1920 × 1080. Chọn chế độ bên dưới để xem trước và kéo chỉnh riêng cho <strong>Khung lớn</strong> (hiện 5 giây khi vừa có donate) và <strong>Khung thu gọn</strong> (chỉ hiện tên &amp; số tiền xuyên suốt trận).</p>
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
    <div class="preview-iframe-wrapper" style="touch-action:none">
      <iframe id="pkPositionPreview" src="pk-preview.html?<?=h($previewQuery)?>" title="Kéo và đổi kích thước khung PK OBS"></iframe>
    </div>
    <p id="pkPositionStatus" class="muted" role="status" aria-live="polite">Vị trí đã lưu trên khung OBS 1920 × 1080. Kéo khung PK để chỉnh.</p>
    <div class="bar">
      <button type="submit">Lưu vị trí PK</button>
      <button type="button" id="pkPositionReset">Đặt lại mặc định</button>
    </div>
  </form>
  <?php foreach (array_merge($options, [['id'=>0,'name'=>'','image_path'=>'','active'=>1,'sort_order'=>count($options)]]) as $option): ?>
  <form method="post" enctype="multipart/form-data" class="pk-option-editor">
    <?php csrf_field(); ?><input type="hidden" name="action" value="save_pk_option"><input type="hidden" name="id" value="<?=h($option['id'])?>">
    <div class="speech-grid">
      <label>Tên option<input name="name" maxlength="80" required value="<?=h($option['name'])?>" placeholder="Ví dụ: Đội Rồng"></label>
      <label>Thứ tự<input name="sort_order" type="number" min="0" max="999" value="<?=h($option['sort_order'])?>"></label>
    </div>
    <label>Ảnh option (JPG, PNG, GIF, WebP · tối đa 2 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp"></label>
    <?php if ($option['image_path']): ?><img src="<?=h($option['image_path'])?>" alt="<?=h($option['name'])?>" width="96" height="96" style="width:96px;height:96px;aspect-ratio:1/1;object-fit:cover;object-position:center;border-radius:12px" loading="lazy"><?php endif ?>
    <label><input type="checkbox" name="active" <?=$option['active']?'checked':''?>> Đang mở cho người xem</label>
    <button type="submit"><?=$option['id'] ? 'Lưu option' : '＋ Thêm option'?></button>
    <?php if ($option['id']): ?><button type="submit" name="delete" value="1" formnovalidate>Xóa option</button><?php endif ?>
  </form>
  <?php endforeach ?>
</section>
