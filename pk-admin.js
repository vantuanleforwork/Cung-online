(function () {
  'use strict';

  const DEFAULTS = {
    pk_x: 510,
    pk_y: 70,
    pk_width: 900,
    pk_height: 340,
    pk_compact_x: 700,
    pk_compact_y: 28,
    pk_compact_width: 520,
  };
  const KEYS = Object.keys(DEFAULTS);

  function clampLayout(raw) {
    const width = Math.max(320, Math.min(1400, Math.round(Number(raw.pk_width) || DEFAULTS.pk_width)));
    const height = Math.max(180, Math.min(800, Math.round(Number(raw.pk_height) || DEFAULTS.pk_height)));
    const maxX = Math.min(1680, 1920 - width);
    const maxY = Math.min(740, 1080 - height);
    const x = Math.max(0, Math.min(maxX, Math.round(Number.isFinite(Number(raw.pk_x)) ? Number(raw.pk_x) : DEFAULTS.pk_x)));
    const y = Math.max(0, Math.min(maxY, Math.round(Number.isFinite(Number(raw.pk_y)) ? Number(raw.pk_y) : DEFAULTS.pk_y)));

    const compactWidth = Math.max(260, Math.min(1200, Math.round(Number(raw.pk_compact_width) || DEFAULTS.pk_compact_width)));
    const maxCompactX = Math.min(1660, 1920 - compactWidth);
    const compactX = Math.max(0, Math.min(maxCompactX, Math.round(Number.isFinite(Number(raw.pk_compact_x)) ? Number(raw.pk_compact_x) : DEFAULTS.pk_compact_x)));
    const compactY = Math.max(0, Math.min(1000, Math.round(Number.isFinite(Number(raw.pk_compact_y)) ? Number(raw.pk_compact_y) : DEFAULTS.pk_compact_y)));

    return {
      pk_x: x,
      pk_y: y,
      pk_width: width,
      pk_height: height,
      pk_compact_x: compactX,
      pk_compact_y: compactY,
      pk_compact_width: compactWidth,
    };
  }

  const form = document.getElementById('pkPositionForm');
  if (form) {
    const frame = document.getElementById('pkPositionPreview');
    const status = document.getElementById('pkPositionStatus');
    const modeSelect = document.getElementById('pkPreviewMode');
    const fullGroup = document.getElementById('pkFullFields');
    const compactGroup = document.getElementById('pkCompactFields');
    if (!frame) return;

    const fields = Object.fromEntries(KEYS.map(function (k) { return [k, form.elements.namedItem(k)]; }));
    let dirty = false;

    function currentMode() {
      return modeSelect && modeSelect.value === 'compact' ? 'compact' : 'full';
    }

    function syncFieldVisibility() {
      const compact = currentMode() === 'compact';
      if (fullGroup) fullGroup.hidden = compact;
      if (compactGroup) compactGroup.hidden = !compact;
    }

    function describe() {
      if (!status) return;
      status.textContent = dirty
        ? 'Thay đổi chưa lưu. Bấm “Lưu vị trí PK” để áp dụng cho OBS.'
        : 'Vị trí đã lưu trên khung OBS 1920 × 1080. Kéo khung PK để chỉnh.';
    }

    function readValues() {
      return clampLayout(Object.fromEntries(KEYS.map(function (k) { return [k, Number(fields[k]?.value)]; })));
    }

    function send(markDirty) {
      if (markDirty) dirty = true;
      if (!KEYS.every(function (k) { return fields[k] && fields[k].validity.valid; })) return;
      frame.contentWindow?.postMessage({
        type: 'pk:layout',
        mode: currentMode(),
        layout: readValues(),
      }, location.origin);
      describe();
    }

    KEYS.forEach(function (k) {
      fields[k]?.addEventListener('input', function () { send(true); });
    });

    modeSelect?.addEventListener('change', function () {
      syncFieldVisibility();
      send(false);
    });

    frame.addEventListener('load', function () { send(false); });
    if (frame.contentDocument?.readyState === 'complete') send(false);

    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || e.source !== frame.contentWindow) return;
      if (e.data?.type === 'pk:ready') {
        send(false);
        return;
      }
      if (e.data?.type !== 'pk:changed' || !e.data.layout) return;
      const next = clampLayout(e.data.layout);
      if (KEYS.some(function (k) { return Number(fields[k]?.value) !== next[k]; })) dirty = true;
      KEYS.forEach(function (k) {
        if (fields[k]) fields[k].value = String(next[k]);
      });
      describe();
    });

    document.getElementById('pkPositionReset')?.addEventListener('click', function () {
      if (currentMode() === 'compact') {
        fields.pk_compact_x.value = String(DEFAULTS.pk_compact_x);
        fields.pk_compact_y.value = String(DEFAULTS.pk_compact_y);
        fields.pk_compact_width.value = String(DEFAULTS.pk_compact_width);
      } else {
        fields.pk_x.value = String(DEFAULTS.pk_x);
        fields.pk_y.value = String(DEFAULTS.pk_y);
        fields.pk_width.value = String(DEFAULTS.pk_width);
        fields.pk_height.value = String(DEFAULTS.pk_height);
      }
      send(true);
    });

    syncFieldVisibility();
    return;
  }

  const obsFrame = document.getElementById('obsFrame');
  const stage = document.getElementById('stage');
  if (!obsFrame || !stage) return;

  const handle = stage.querySelector('.handle');
  const qs = new URLSearchParams(location.search);
  let mode = qs.get('mode') === 'compact' ? 'compact' : 'full';
  let layout = clampLayout({
    pk_x: qs.has('x') ? qs.get('x') : DEFAULTS.pk_x,
    pk_y: qs.has('y') ? qs.get('y') : DEFAULTS.pk_y,
    pk_width: qs.has('w') ? qs.get('w') : DEFAULTS.pk_width,
    pk_height: qs.has('h') ? qs.get('h') : DEFAULTS.pk_height,
    pk_compact_x: qs.has('cx') ? qs.get('cx') : DEFAULTS.pk_compact_x,
    pk_compact_y: qs.has('cy') ? qs.get('cy') : DEFAULTS.pk_compact_y,
    pk_compact_width: qs.has('cw') ? qs.get('cw') : DEFAULTS.pk_compact_width,
  });
  let scale = 1;
  let rafId = 0;
  let drag = null;

  function render() {
    rafId = 0;
    const compact = mode === 'compact';
    stage.classList.toggle('is-compact', compact);
    if (compact) {
      stage.style.left = layout.pk_compact_x + 'px';
      stage.style.top = layout.pk_compact_y + 'px';
      stage.style.width = layout.pk_compact_width + 'px';
      stage.style.height = 'auto';
    } else {
      const count = Math.max(2, stage.querySelectorAll('.side').length || 2);
      const availW = (layout.pk_width - 48 - (count - 1) * 18) / count;
      const availH = layout.pk_height - 140;
      const avatarSize = Math.max(40, Math.floor(Math.min(availW, availH)));
      stage.style.left = layout.pk_x + 'px';
      stage.style.top = layout.pk_y + 'px';
      stage.style.width = layout.pk_width + 'px';
      stage.style.height = layout.pk_height + 'px';
      stage.style.setProperty('--pk-avatar-size', avatarSize + 'px');
    }
  }

  function apply(nextLayout, nextMode, notify) {
    if (nextMode === 'compact' || nextMode === 'full') mode = nextMode;
    layout = clampLayout({ ...layout, ...nextLayout });
    if (!rafId) rafId = requestAnimationFrame(render);
    if (notify) parent.postMessage({ type: 'pk:changed', layout: layout }, location.origin);
  }

  function fit() {
    scale = Math.max(0.1, Math.min(innerWidth / 1920, innerHeight / 1080));
    obsFrame.style.transform = 'translate(-50%, -50%) scale(' + scale + ')';
  }

  fit();
  render();
  window.addEventListener('resize', fit);

  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || e.source !== parent || e.data?.type !== 'pk:layout') return;
    apply(e.data.layout || {}, e.data.mode, false);
  });

  stage.addEventListener('pointerdown', function (e) {
    if (e.button !== 0 || e.target === handle) return;
    e.preventDefault();
    stage.setPointerCapture(e.pointerId);
    stage.classList.add('is-dragging');
    drag = {
      mode: 'move',
      id: e.pointerId,
      x: e.clientX,
      y: e.clientY,
      l: mode === 'compact' ? layout.pk_compact_x : layout.pk_x,
      t: mode === 'compact' ? layout.pk_compact_y : layout.pk_y,
    };
  });

  handle?.addEventListener('pointerdown', function (e) {
    if (e.button !== 0) return;
    e.preventDefault();
    e.stopPropagation();
    handle.setPointerCapture(e.pointerId);
    stage.classList.add('is-dragging');
    drag = {
      mode: 'resize',
      id: e.pointerId,
      x: e.clientX,
      y: e.clientY,
      w: mode === 'compact' ? layout.pk_compact_width : layout.pk_width,
      h: layout.pk_height,
    };
  });

  function onMove(e) {
    if (!drag || e.pointerId !== drag.id) return;
    const dx = (e.clientX - drag.x) / scale;
    const dy = (e.clientY - drag.y) / scale;
    if (drag.mode === 'move') {
      if (mode === 'compact') apply({ pk_compact_x: drag.l + dx, pk_compact_y: drag.t + dy }, mode, true);
      else apply({ pk_x: drag.l + dx, pk_y: drag.t + dy }, mode, true);
    } else {
      if (mode === 'compact') apply({ pk_compact_width: drag.w + dx }, mode, true);
      else apply({ pk_width: drag.w + dx, pk_height: drag.h + dy }, mode, true);
    }
  }

  function onEnd(e) {
    if (!drag || e.pointerId !== drag.id) return;
    drag = null;
    stage.classList.remove('is-dragging');
  }

  stage.addEventListener('pointermove', onMove);
  handle?.addEventListener('pointermove', onMove);
  stage.addEventListener('pointerup', onEnd);
  stage.addEventListener('pointercancel', onEnd);
  handle?.addEventListener('pointerup', onEnd);
  handle?.addEventListener('pointercancel', onEnd);

  window.addEventListener('load', function () {
    parent.postMessage({ type: 'pk:ready' }, location.origin);
  });
})();
