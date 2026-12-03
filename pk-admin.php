<?php
if (empty($loggedIn)) { http_response_code(403); exit; }
$donate = donation_settings($db);
$options = pk_options($db, false);
?>
<section class="speech-panel" aria-labelledby="pkAdminTitle">
  <h2 id="pkAdminTitle">Cấu hình option PK</h2>
  <p class="muted">Mỗi option là một bên thi đấu. Tải ảnh đại diện, đặt thứ tự hiển thị và bật những option đang nhận donate.</p>
  <p><a href="overlay.html?preview=1&amp;pk=1&amp;autoplay=1" target="_blank" rel="noopener">Xem thử khung PK lớn và khung PK nhỏ ↗</a></p>
  <h3>Vị trí và kích thước trong OBS</h3>
  <p class="muted">Khung ngang 1920 × 1080. Kéo khung PK để đổi vị trí hoặc kéo chấm xanh ở góc dưới phải để đổi kích thước.</p>
  <form method="post" id="pkPositionForm"><input type="hidden" name="action" value="save_pk_layout"><?php csrf_field(); ?><div class="speech-grid">
    <?php foreach (['pk_x'=>['Cách trái X',0,1680],'pk_y'=>['Cách trên Y',0,740],'pk_width'=>['Chiều rộng',320,1400],'pk_height'=>['Chiều cao',180,800]] as $key=>[$label,$min,$max]): ?><label><?=h($label)?> (px)<input type="number" name="<?=h($key)?>" min="<?=$min?>" max="<?=$max?>" step="1" required value="<?=h($donate[$key] ?? 0)?>"></label><?php endforeach; ?>
  </div>
  <div class="preview-iframe-wrapper" style="touch-action:none"><iframe id="pkPositionPreview" src="pk-preview.html?v=3&amp;x=<?= (int)($donate['pk_x'] ?? 510) ?>&amp;y=<?= (int)($donate['pk_y'] ?? 70) ?>&amp;w=<?= (int)($donate['pk_width'] ?? 900) ?>&amp;h=<?= (int)($donate['pk_height'] ?? 340) ?>" title="Kéo và đổi kích thước khung PK OBS"></iframe></div>
  <p id="pkPositionStatus" class="muted" role="status" aria-live="polite">Preview hiển thị thay đổi ngay; bấm lưu để áp dụng cho OBS.</p>
  <div class="bar"><button type="submit">Lưu vị trí PK</button><button type="button" id="pkPositionReset">Đặt lại mặc định</button></div>
  </form>
  <script>
  (function(){
    const form=document.getElementById('pkPositionForm'),frame=document.getElementById('pkPositionPreview'),status=document.getElementById('pkPositionStatus');
    if(!form||!frame)return;
    const keys=['pk_x','pk_y','pk_width','pk_height'],fields=Object.fromEntries(keys.map(k=>[k,form.elements.namedItem(k)]));
    let dirty=false;
    const describe=()=>{if(status)status.textContent=dirty?'Thay đổi chưa lưu. Bấm “Lưu vị trí PK” để áp dụng cho OBS.':'Vị trí đã lưu trên khung OBS 1920 × 1080. Kéo khung PK để chỉnh.'};
    const send=(markDirty=false)=>{
      if(markDirty)dirty=true;
      if(!keys.every(k=>fields[k]?.validity.valid))return;
      frame.contentWindow?.postMessage({type:'pk:layout',layout:Object.fromEntries(keys.map(k=>[k,Number(fields[k].value)]))},location.origin);
      describe();
    };
    keys.forEach(k=>fields[k]?.addEventListener('input',()=>send(true)));
    frame.addEventListener('load',()=>send(false));
    if(frame.contentDocument?.readyState==='complete')send(false);
    window.addEventListener('message',e=>{
      if(e.origin!==location.origin||e.source!==frame.contentWindow)return;
      if(e.data?.type==='pk:ready'){send(false);return}
      if(e.data?.type!=='pk:changed'||!e.data.layout)return;
      if(keys.some(k=>Number(fields[k].value)!==Math.round(e.data.layout[k])))dirty=true;
      keys.forEach(k=>{if(fields[k]&&Number.isFinite(Number(e.data.layout[k])))fields[k].value=String(Math.round(e.data.layout[k]))});
      describe();
    });
    document.getElementById('pkPositionReset')?.addEventListener('click',()=>{
      fields.pk_x.value='510';fields.pk_y.value='70';fields.pk_width.value='900';fields.pk_height.value='340';send(true);
    });
  })();
  </script>
  <?php foreach (array_merge($options, [['id'=>0,'name'=>'','image_path'=>'','active'=>1,'sort_order'=>count($options)]]) as $option): ?>
  <form method="post" enctype="multipart/form-data" class="pk-option-editor">
    <?php csrf_field(); ?><input type="hidden" name="action" value="save_pk_option"><input type="hidden" name="id" value="<?=h($option['id'])?>">
    <div class="speech-grid">
      <label>Tên option<input name="name" maxlength="80" required value="<?=h($option['name'])?>" placeholder="Ví dụ: Đội Rồng"></label>
      <label>Thứ tự<input name="sort_order" type="number" min="0" max="999" value="<?=h($option['sort_order'])?>"></label>
    </div>
    <label>Ảnh option (JPG, PNG, GIF, WebP · tối đa 2 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp"></label>
    <?php if ($option['image_path']): ?><img src="<?=h($option['image_path'])?>" alt="<?=h($option['name'])?>" width="120" height="90" style="object-fit:cover;border-radius:12px" loading="lazy"><?php endif ?>
    <label><input type="checkbox" name="active" <?=$option['active']?'checked':''?>> Đang mở cho người xem</label>
    <button type="submit"><?=$option['id'] ? 'Lưu option' : '＋ Thêm option'?></button>
    <?php if ($option['id']): ?><button type="submit" name="delete" value="1" formnovalidate>Xóa option</button><?php endif ?>
  </form>
  <?php endforeach ?>
</section>
