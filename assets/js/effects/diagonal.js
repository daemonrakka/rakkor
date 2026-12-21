/**
 * Rakkor Carousel Effect Module: Diagonal (diagonal-tl-br, diagonal-br-tl)
 */
(function () {
  'use strict';
  if (!window.RakkorCarousel) return;

  const CLASSES = [
    'rk-fx-diag-from-tl',
    'rk-fx-diag-from-br',
    'rk-fx-diag-to-br',
    'rk-fx-diag-to-tl',
    'rk-fx-diag-center',
  ];

  function resolvePair(effectKey, direction) {
    const rev = direction < 0;
    const isTlBr = effectKey === 'diagonal-tl-br';
    if ((isTlBr && !rev) || (!isTlBr && rev)) {
      return { enterFrom: 'rk-fx-diag-from-tl', leaveTo: 'rk-fx-diag-to-br' };
    }
    return { enterFrom: 'rk-fx-diag-from-br', leaveTo: 'rk-fx-diag-to-tl' };
  }

  window.RakkorCarousel.registerEffect('diagonal', {
    prepare(fromSlide, toSlide, ctx) {
      const pair = resolvePair(ctx.effectKey, ctx.direction);
      fromSlide.classList.add('rk-fx-diag-center');
      toSlide.classList.add(pair.enterFrom);
    },
    run(fromSlide, toSlide, ctx) {
      const pair = resolvePair(ctx.effectKey, ctx.direction);
      fromSlide.classList.remove('rk-fx-diag-center');
      fromSlide.classList.add(pair.leaveTo);
      toSlide.classList.remove(pair.enterFrom);
      toSlide.classList.add('rk-fx-diag-center');
    },
    cleanup(fromSlide, toSlide) {
      fromSlide.classList.remove(...CLASSES);
      toSlide.classList.remove(...CLASSES);
    },
  });
})();
