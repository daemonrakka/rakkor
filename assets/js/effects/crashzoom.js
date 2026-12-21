/**
 * Rakkor Carousel Effect Module: CrashZoom (crashzoom-in, crashzoom-out)
 */
(function () {
  'use strict';
  if (!window.RakkorCarousel) return;

  const CLASSES = [
    'rk-fx-cz-in-start',
    'rk-fx-cz-in-leave',
    'rk-fx-cz-out-start',
    'rk-fx-cz-out-leave',
    'rk-fx-cz-center',
  ];

  function resolvePair(effectKey, direction) {
    const rev = direction < 0;
    const isZoomIn = effectKey === 'crashzoom-in';
    if ((isZoomIn && !rev) || (!isZoomIn && rev)) {
      return { enterFrom: 'rk-fx-cz-in-start', leaveTo: 'rk-fx-cz-in-leave' };
    }
    return { enterFrom: 'rk-fx-cz-out-start', leaveTo: 'rk-fx-cz-out-leave' };
  }

  window.RakkorCarousel.registerEffect('crashzoom', {
    prepare(fromSlide, toSlide, ctx) {
      const pair = resolvePair(ctx.effectKey, ctx.direction);
      fromSlide.classList.add('rk-fx-cz-center');
      toSlide.classList.add(pair.enterFrom);
    },
    run(fromSlide, toSlide, ctx) {
      const pair = resolvePair(ctx.effectKey, ctx.direction);
      fromSlide.classList.remove('rk-fx-cz-center');
      fromSlide.classList.add(pair.leaveTo);
      toSlide.classList.remove(pair.enterFrom);
      toSlide.classList.add('rk-fx-cz-center');
    },
    cleanup(fromSlide, toSlide) {
      fromSlide.classList.remove(...CLASSES);
      toSlide.classList.remove(...CLASSES);
    },
  });
})();
