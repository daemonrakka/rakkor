/**
 * Rakkor Carousel Effect Module: Crossfade (cumulative fade layer)
 * Automatically stacks with Classic, Diagonal, or CrashZoom when data-fade="1".
 */
(function () {
  'use strict';
  if (!window.RakkorCarousel) return;

  const CLASSES = ['rk-fx-fade-start', 'rk-fx-fade-in', 'rk-fx-fade-out'];

  window.RakkorCarousel.registerEffect('fade', {
    prepare(fromSlide, toSlide) {
      fromSlide.classList.add('rk-fx-fade-in');
      toSlide.classList.add('rk-fx-fade-start');
    },
    run(fromSlide, toSlide) {
      fromSlide.classList.remove('rk-fx-fade-in');
      fromSlide.classList.add('rk-fx-fade-out');
      toSlide.classList.remove('rk-fx-fade-start');
      toSlide.classList.add('rk-fx-fade-in');
    },
    cleanup(fromSlide, toSlide) {
      fromSlide.classList.remove(...CLASSES);
      toSlide.classList.remove(...CLASSES);
    },
  });
})();
