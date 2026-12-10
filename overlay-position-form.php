<?php
if (empty($loggedIn) || ($view ?? '') !== 'speech') { http_response_code(403); exit; }
$layout = overlay_layout_options($settings);
?>
<section class="workspace-card" aria-labelledby="overlayPositionTitle">
  <header class="card-section-head">
    <div class="head-with-reset">
      <h3 id="overlayPositionTitle">Vị trí &amp; kích thước thông điệp OBS</h3>
      <button type="button" class="link-reset-btn" id="overlayPositionReset">(Đặt lại mặc định)</button>
    </div>
    <p class="muted">Khung ngang 1920 × 1080. Kéo trực tiếp hộp thông báo ở khung Xem trước bên phải hoặc nhập thông số.</p>
  </header>
  <form method="post" action="admin.php?view=speech" id="overlayPositionForm">
    <?php csrf_field() ?><input type="hidden" name="action" value="save_overlay">
    <div class="speech-grid">
      <label>Tâm ngang X (px)<input type="number" name="overlay_x" min="0" max="1920" step="1" required value="<?=h($layout['x'])?>"></label>
      <label>Cách mép trên Y (px)<input type="number" name="overlay_y" min="0" max="1000" step="1" required value="<?=h($layout['y'])?>"></label>
      <div class="field-block range-control">
        <label class="range-label"><span>Chiều rộng khung</span><strong data-range-value><?=h($layout['width'])?>px</strong></label>
        <input type="range" min="360" max="1400" step="10" value="<?=h($layout['width'])?>" data-range-for="overlay_width" data-unit="px" aria-label="Thanh trượt chiều rộng khung">
        <input type="number" name="overlay_width" min="360" max="1400" step="1" required value="<?=h($layout['width'])?>" aria-label="Chiều rộng (px)">
      </div>
      <div class="field-block range-control">
        <label class="range-label"><span>Kích cỡ lời nhắn</span><strong data-range-value><?=h($layout['font_size'])?>px</strong></label>
        <input type="range" min="16" max="48" step="1" value="<?=h($layout['font_size'])?>" data-range-for="overlay_font_size" data-unit="px" aria-label="Thanh trượt cỡ chữ lời nhắn">
        <input type="number" name="overlay_font_size" min="16" max="48" step="1" required value="<?=h($layout['font_size'])?>" aria-label="Cỡ chữ lời nhắn (px)">
      </div>
    </div>
    <p id="overlayPositionStatus" class="muted" role="status" aria-live="polite">Preview hiển thị thay đổi ngay; bấm lưu để áp dụng cho OBS.</p>
    <footer class="card-footer">
      <span class="muted">Mặc định: X 960 · Y 64 · Rộng 760px · Chữ 22px</span>
      <button type="submit">Lưu vị trí thông điệp</button>
    </footer>
  </form>
</section>
