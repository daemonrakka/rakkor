/**
 * Rakkor Carousel Effect Module: Classic (classic-left, classic-right, classic-up, classic-down)
 */
(function () {
  'use strict';
  if (!window.RakkorCarousel) return;

  const CLASSES = [
    'rk-fx-classic-from-right',
    'rk-fx-classic-from-left',
    'rk-fx-classic-from-bottom',
    'rk-fx-classic-from-top',
    'rk-fx-classic-to-left',
    'rk-fx-classic-to-right',
    'rk-fx-classic-to-top',
    'rk-fx-classic-to-bottom',
    'rk-fx-classic-center',
  ];

  function resolvePair(effectKey, direction) {
    const rev = direction < 0;
    switch (effectKey) {
      case 'classic-right':
        return rev
          ? { enterFrom: 'rk-fx-classic-from-right', leaveTo: 'rk-fx-classic-to-left' }
          : { enterFrom: 'rk-fx-classic-from-left', leaveTo: 'rk-fx-classic-to-right' };
      case 'classic-up':
        return rev
          ? { enterFrom: 'rk-fx-classic-from-top', leaveTo: 'rk-fx-classic-to-bottom' }
          : { enterFrom: 'rk-fx-classic-from-bottom', leaveTo: 'rk-fx-classic-to-top' };
      case 'classic-down':
        return rev
          ? { enterFrom: 'rk-fx-classic-from-bottom', leaveTo: 'rk-fx-classic-to-top' }
          : { enterFrom: 'rk-fx-classic-from-top', leaveTo: 'rk-fx-classic-to-bottom' };
      case 'classic-left':
      default:
        return rev
          ? { enterFrom: 'rk-fx-classic-from-left', leaveTo: 'rk-fx-classic-to-right' }
          : { enterFrom: 'rk-fx-classic-from-right', leaveTo: 'rk-fx-classic-to-left' };
    }
  }

  window.RakkorCarousel.registerEffect('classic', {
    prepare(fromSlide, toSlide, ctx) {
      const pair = resolvePair(ctx.effectKey, ctx.direction);
      fromSlide.classList.add('rk-fx-classic-center');
      toSlide.classList.add(pair.enterFrom);
    },
    run(fromSlide, toSlide, ctx) {
      const pair = resolvePair(ctx.effectKey, ctx.direction);
      fromSlide.classList.remove('rk-fx-classic-center');
      fromSlide.classList.add(pair.leaveTo);
      toSlide.classList.remove(pair.enterFrom);
      toSlide.classList.add('rk-fx-classic-center');
    },
    cleanup(fromSlide, toSlide) {
      fromSlide.classList.remove(...CLASSES);
      toSlide.classList.remove(...CLASSES);
    },
  });
})();
