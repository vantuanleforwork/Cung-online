/* Built-in effect library clips with synchronized embedded soundtracks. */
(function (global) {
  'use strict';
  const catalog = {
    rong: { src: 'assets/cinematic-v026/rong.mp4?v=26', seconds: 4.757, audio: 'embedded', blueScreen: true },
    tien_nu: { src: 'assets/cinematic-v026/gai.mp4?v=26', seconds: 9.963, audio: 'embedded', blueScreen: true },
    rasengan: { src: 'assets/cinematic-v026/rasengan.mp4?v=27', seconds: 7.175, audio: 'embedded', blueScreen: 'slate' },
  };
  global.CungCinemaCatalog = catalog;
  global.CungCinema.configure({
    ...catalog,
    2: catalog.rong,
    3: catalog.tien_nu,
  });
  const params = new URLSearchParams(global.location.search);
  if (params.get('editor') === '1') return;
  const previewEffect = (params.get('effect') || '').trim();
  const targets = params.get('preview') === '1'
    ? [previewEffect || Number(params.get('tier'))]
    : ['rong', 'tien_nu', 'rasengan'];
  for (const target of targets) {
    if (target && target !== 'none' && global.CungCinema.has(target)) {
      global.CungCinema.prepare(target).catch(error => console.warn('Video preload:', error.message));
    }
  }
})(globalThis);
