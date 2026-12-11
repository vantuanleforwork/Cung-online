/* Shared keyboard-accessible tabs, slider value sync, and workspace helpers. */
(function () {
  'use strict';
  const params = new URLSearchParams(location.search);
  const urlTab = params.get('tab') || '';

  document.querySelectorAll('[data-tabs]').forEach(root => {
    const buttons = [...root.querySelectorAll('[data-tab]')].filter(button => button.closest('[data-tabs]') === root);
    const panels = [...root.querySelectorAll('[data-panel]')].filter(panel => panel.closest('[data-tabs]') === root);
    const activeInputs = [...root.querySelectorAll('input[name="active_tab"]')];
    buttons.forEach(button => {
      button.id ||= root.dataset.tabs+'-tab-'+button.dataset.tab;
      const matching = panels.filter(panel => (panel.dataset.panel || '').split(/\s+/).includes(button.dataset.tab));
      matching.forEach((panel,index) => {
        panel.id ||= root.dataset.tabs+'-panel-'+button.dataset.tab+'-'+index;
        panel.setAttribute('aria-labelledby',button.id);
      });
      button.setAttribute('aria-controls',matching.map(panel => panel.id).join(' '));
    });
    function select(key, focus = false) {
      if (!key) return;
      buttons.forEach(button => {
        const active = button.dataset.tab === key;
        button.setAttribute('aria-selected', String(active));
        button.tabIndex = active ? 0 : -1;
        if (active && focus) button.focus();
      });
      panels.forEach(panel => {
        const keys = (panel.dataset.panel || '').split(/\s+/);
        panel.hidden = !keys.includes(key);
      });
      activeInputs.forEach(inp => { inp.value = key; });
      document.querySelectorAll('.live-tool-tab[data-jump-tab]').forEach(link => {
        if (!link.dataset.jumpTab) return;
        link.classList.toggle('is-active', link.dataset.jumpTab === key);
      });
      const donateRootTab = document.querySelector('.live-tool-tabs a[href="admin.php?view=donate"]');
      if (donateRootTab && root.dataset.tabs === 'donate') {
        donateRootTab.classList.toggle('is-active', key !== 'music' && key !== 'kpi');
      }
      root.dispatchEvent(new CustomEvent('tabchange', {detail: key}));
    }
    buttons.forEach((button, index) => {
      button.addEventListener('click', () => select(button.dataset.tab));
      button.addEventListener('keydown', event => {
        let target;
        if (event.key === 'ArrowRight') target = buttons[(index + 1) % buttons.length];
        if (event.key === 'ArrowLeft') target = buttons[(index + buttons.length - 1) % buttons.length];
        if (event.key === 'Home') target = buttons[0];
        if (event.key === 'End') target = buttons[buttons.length - 1];
        if (!target) return;
        event.preventDefault(); select(target.dataset.tab, true);
      });
    });
    document.querySelectorAll('.live-tool-tab[data-jump-tab]').forEach(link => {
      const targetKey = link.dataset.jumpTab;
      if (targetKey && buttons.some(b => b.dataset.tab === targetKey)) {
        link.addEventListener('click', event => {
          event.preventDefault();
          select(targetKey, true);
          const nextUrl = new URL(location.href);
          nextUrl.searchParams.set('tab', targetKey);
          history.replaceState(null, '', nextUrl);
        });
      }
    });
    root.addEventListener('invalid', event => {
      const panel = event.target.closest('[data-panel]');
      if (panel) select((panel.dataset.panel || '').split(/\s+/)[0]);
    }, true);
    const initialKey = buttons.some(b => b.dataset.tab === urlTab) ? urlTab : buttons[0]?.dataset.tab;
    select(initialKey);
  });

  // Sync paired range sliders & number inputs + live value badges (e.g. "22px", "100%")
  document.querySelectorAll('[data-range-for]').forEach(range => {
    const targetName = range.dataset.rangeFor;
    const scope = range.closest('form') || document;
    const numberInput = scope.querySelector(`[name="${CSS.escape(targetName)}"]`);
    const badge = range.closest('.range-control, label, .field-block')?.querySelector('[data-range-value]');
    const unit = range.dataset.unit || '';
    if (!numberInput) return;
    const updateBadge = val => { if (badge) badge.textContent = val + unit; };
    updateBadge(numberInput.value);
    range.value = numberInput.value;
    range.addEventListener('input', () => {
      numberInput.value = range.value;
      updateBadge(range.value);
      numberInput.dispatchEvent(new Event('input', {bubbles: true}));
    });
    numberInput.addEventListener('input', () => {
      if (numberInput.value !== '') {
        range.value = numberInput.value;
        updateBadge(numberInput.value);
      }
    });
  });

  // Live Donate Card mock preview on Cài đặt Donate workspace
  const mockCard = document.getElementById('donateMockPreview');
  if (mockCard) {
    const amountEl = document.getElementById('donateMockAmount');
    const skinImg = document.getElementById('donateMockSkin');
    const tierBadge = document.getElementById('donateMockTierBadge');
    const form = document.getElementById('donationSettingsForm');
    const updateMockAmount = (fieldName, badgeLabel) => {
      const inp = form?.elements?.namedItem(fieldName);
      if (!inp || !amountEl) return;
      const num = Number(inp.value) || 10000;
      amountEl.textContent = num.toLocaleString('vi-VN');
      if (tierBadge && badgeLabel) tierBadge.textContent = badgeLabel;
    };
    if (form) {
      ['message_min', 'tier2_min', 'tier3_min'].forEach((name, idx) => {
        const inp = form.elements.namedItem(name);
        inp?.addEventListener('input', () => {
          const labels = ['Mức tối thiểu · Cơ bản', 'Hiệu ứng Mốc 1', 'Hiệu ứng Mốc 2 · VIP'];
          updateMockAmount(name, labels[idx]);
        });
      });
    }
    document.querySelectorAll('[data-mock-tier]').forEach(btn => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('[data-mock-tier]').forEach(b => b.classList.toggle('active', b === btn));
        updateMockAmount(btn.dataset.mockField, btn.dataset.mockLabel);
      });
    });
    document.querySelectorAll('[data-preview-skin-url]').forEach(btn => {
      btn.addEventListener('click', () => {
        if (skinImg && btn.dataset.previewSkinUrl) {
          skinImg.src = btn.dataset.previewSkinUrl;
          skinImg.hidden = false;
        }
      });
    });
  }

  // Play audio preview button on Sound tab
  const playSoundBtn = document.getElementById('playDonateSoundBtn');
  const soundAudio = document.getElementById('donateSoundPreview');
  if (playSoundBtn && soundAudio) {
    playSoundBtn.addEventListener('click', () => {
      soundAudio.currentTime = 0;
      soundAudio.play().catch(() => {});
    });
  }

  // Confirm delete voice option without inline onsubmit (CSP-safe)
  document.querySelectorAll('[data-confirm-delete]').forEach(formEl => {
    formEl.addEventListener('submit', event => {
      const msg = formEl.dataset.confirmDelete || 'Bạn có chắc muốn xóa mục này?';
      if (!confirm(msg)) event.preventDefault();
    });
  });

  // Effect library live preview & synced effect selects on Cài đặt Donate workspace
  const fxContainer = document.getElementById('effectPreviewContainer');
  const fxIframe = document.getElementById('effectPreviewIframe');
  const fxBadge = document.getElementById('effectPreviewBadge');
  const fxOpenTab = document.getElementById('effectPreviewOpenTab');
  ['tier2_effect', 'tier3_effect'].forEach(fieldName => {
    const selects = [...document.querySelectorAll(`select[name="${fieldName}"]`)];
    selects.forEach(sel => {
      sel.addEventListener('change', () => {
        selects.forEach(other => { if (other !== sel) other.value = sel.value; });
      });
    });
  });
  if (fxContainer && fxIframe) {
    const fxKey = fxContainer.dataset.overlayKey || '';
    const slotBtns = [...fxContainer.querySelectorAll('[data-preview-effect-slot]')];
    const playFxPreview = (tierNum, effectCode, label) => {
      const effectParam = effectCode ? `&effect=${encodeURIComponent(effectCode)}` : '';
      const url = `overlay.html?preview=1&k=${fxKey}&tier=${tierNum}${effectParam}&autoplay=1&motion=1`;
      fxIframe.src = `${url}&_t=${Date.now()}`;
      if (fxOpenTab) fxOpenTab.href = url;
      if (fxBadge && label) fxBadge.textContent = label;
    };
    slotBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        slotBtns.forEach(b => b.classList.toggle('active', b === btn));
        const slot = btn.dataset.previewEffectSlot === '2' ? 2 : 1;
        const sel = document.getElementById(slot === 2 ? 'effectSelectTier2' : 'effectSelectTier1');
        const chosen = sel?.value || '';
        playFxPreview(slot === 2 ? 3 : 2, chosen, `Đang thử Mốc ${slot}`);
      });
    });
    document.querySelectorAll('[data-preview-effect]').forEach(btn => {
      btn.addEventListener('click', () => {
        const code = btn.dataset.previewEffect || '';
        const name = btn.dataset.previewEffectName || code;
        slotBtns.forEach(b => b.classList.remove('active'));
        playFxPreview(2, code, `Đang thử: ${name}`);
      });
    });
  }
})();
