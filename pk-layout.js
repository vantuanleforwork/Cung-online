(function () {
  'use strict';
  const params = new URLSearchParams(location.search);
  const box = document.getElementById('pkOverlay');
  if (!box) return;
  const isPreview = params.get('preview') === '1';
  const key = params.get('k') || '';
  let currentLayout = { x: 510, y: 70, width: 900, height: 340, compact_x: 700, compact_y: 28, compact_width: 520 };

  function apply() {
    if (!currentLayout) return;
    if (box.classList.contains('pk-compact')) {
      box.style.left = (currentLayout.compact_x ?? 700) + 'px';
      box.style.top = (currentLayout.compact_y ?? 28) + 'px';
      box.style.width = (currentLayout.compact_width ?? 520) + 'px';
      box.style.height = 'auto';
    } else {
      box.style.left = (currentLayout.x ?? 510) + 'px';
      box.style.top = (currentLayout.y ?? 70) + 'px';
      box.style.width = (currentLayout.width ?? 900) + 'px';
      box.style.height = (currentLayout.height ?? 340) + 'px';
    }
    box.style.transform = 'none';
  }

  function update(next) {
    if (!next) return;
    currentLayout = { ...currentLayout, ...next };
    apply();
  }

  async function sync() {
    try {
      const url = isPreview ? 'pk-progress.php' : 'pk-status.php?k=' + encodeURIComponent(key);
      const response = await fetch(url, { cache: 'no-store' });
      if (!response.ok) return;
      const data = await response.json();
      update(data.layout || data.battle?.layout);
    } catch (error) {}
  }

  window.CungPkLayout = { apply: apply, update: update };
  sync();
  if (!isPreview) setInterval(sync, 2000);
})();
