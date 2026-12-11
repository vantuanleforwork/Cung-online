/* Video intros for the full 1920 x 1080 OBS frame. */
(function (global) {
'use strict';

function shortIntro(ms, signal, canvas) {
  canvas.style.opacity = '0';
  canvas.getContext('2d')?.clearRect(0, 0, canvas.width, canvas.height);
  return new Promise((resolve, reject) => {
    if (signal?.aborted) {
      reject(new DOMException('Lease lost', 'AbortError'));
      return;
    }
    function finish() {
      signal?.removeEventListener('abort', cancel);
      resolve();
    }
    function cancel() {
      clearTimeout(timer);
      reject(new DOMException('Lease lost', 'AbortError'));
    }
    const timer = setTimeout(finish, ms);
    signal?.addEventListener('abort', cancel, { once: true });
  });
}

async function run(target, ms, signal, canvas) {
  if (ms < 600) return shortIntro(ms, signal, canvas);
  return global.CungCinema.run(target, canvas, signal);
}

global.CungFX = { run };
if (typeof module !== 'undefined') module.exports = global.CungFX;

if (global.document && typeof global.playTierIntro === 'function') {
  global.playTierIntro = async function (donation, signal) {
    const tier = Math.max(1, Math.min(3, Number(donation.tier) || 1));
    const effect = donation && typeof donation.effect === 'object' ? donation.effect : null;
    const intro = document.getElementById('tierIntro');
    const canvas = document.getElementById('fxCanvas');
    intro.hidden = true;
    intro.className = 'tier-intro';
    if (!canvas) return;
    if (effect && (effect.disabled || effect.key === 'none')) return;

    let target = tier;
    if (effect && typeof effect.key === 'string' && typeof effect.src === 'string' && effect.src !== '') {
      global.CungCinema.configure({ [effect.key]: effect });
      target = effect.key;
    } else if (tier < 2) {
      return;
    }

    const reduced = !document.body.classList.contains('force-motion') &&
      typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced) return shortIntro(120, signal, canvas);

    const visualTier = tier >= 2 ? tier : 2;
    intro.hidden = false;
    intro.className = 'tier-intro tier-' + visualTier + ' cinematic-intro';
    try {
      await run(target, 8000, signal, canvas);
    } catch (error) {
      if (error.name === 'AbortError') throw error;
      console.error('Cinematic intro unavailable:', error);
      if (document.body.classList.contains('preview') && typeof global.notice === 'function') {
        global.notice('Không tải được video hiệu ứng. Kiểm tra đã upload đầy đủ thư mục assets/cinematic-v026.');
      }
    } finally {
      intro.hidden = true;
      intro.className = 'tier-intro';
    }
  };
}
})(globalThis);
