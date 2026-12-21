/**
 * Rakkor Carousel — Core Engine (DOM, Loop, Timer Reset, Nav, Dots, Touch Swipe, Effect Registry)
 *
 * =============================================================================
 * COMMENT ENREGISTRER UN NOUVEL EFFET MODULAIRE :
 * 1. Créez assets/css/effects/<nom>.css avec vos classes de transition utilisant
 *    var(--rakkor-speed) et/ou var(--rakkor-fade-duration).
 * 2. Créez assets/js/effects/<nom>.js et appelez :
 *      window.RakkorCarousel.registerEffect('<nom>', {
 *        prepare(fromSlide, toSlide, ctx) { // Position initiale sans transition },
 *        run(fromSlide, toSlide, ctx)     { // État final déclenchant la transition },
 *        cleanup(fromSlide, toSlide, ctx) { // Nettoyage des classes temporaires }
 *      });
 * 3. Déclarez la clé dans Rakkor_Carousel_Widget::EFFECTS_MAP (PHP) et dans
 *    le sélecteur d'effets de assets/js/editor.js.
 * =============================================================================
 */
(function () {
  'use strict';

  const effectsRegistry = {};
  const instances = new WeakMap();

  /**
   * Public API exposed to modular effect files.
   */
  window.RakkorCarousel = {
    registerEffect(name, handler) {
      if (typeof name === 'string' && handler && typeof handler.prepare === 'function') {
        effectsRegistry[name] = handler;
      }
    },

    getEffect(effectKey) {
      if (!effectKey) return null;
      if (effectsRegistry[effectKey]) return effectsRegistry[effectKey];
      const family = String(effectKey).split('-')[0];
      return effectsRegistry[family] || null;
    },

    initAll(root = document) {
      root.querySelectorAll('[data-rakkor-carousel="1"]').forEach((el) => {
        if (!instances.has(el)) {
          instances.set(el, new CarouselInstance(el));
        }
      });
    },
  };

  class CarouselInstance {
    constructor(el) {
      this.el = el;
      this.slides = Array.from(el.querySelectorAll('.rk-carousel__slide'));
      this.dots = Array.from(el.querySelectorAll('[data-rk-dot]'));
      this.prevBtn = el.querySelector('[data-rk-prev]');
      this.nextBtn = el.querySelector('[data-rk-next]');

      this.effectKey = el.dataset.effect || 'classic-left';
      this.delayMs = Math.max(1, parseInt(el.dataset.delay, 10) || 5) * 1000;
      this.speedMs = Math.max(150, parseInt(el.dataset.speed, 10) || 650);
      this.fadeEnabled = el.dataset.fade === '1';
      this.fadeDurationMs = Math.max(100, parseInt(el.dataset.fadeDuration, 10) || 500);

      this.current = 0;
      this.isAnimating = false;
      this.timer = null;
      this.touchStartX = 0;
      this.touchStartY = 0;
      this.swipeThreshold = 40;

      if (this.slides.length < 2) return;

      this.bindEvents();
      this.startTimer();
    }

    bindEvents() {
      if (this.prevBtn) {
        this.prevBtn.addEventListener('click', () => {
          this.goTo(this.current - 1, -1);
          this.resetTimer();
        });
      }

      if (this.nextBtn) {
        this.nextBtn.addEventListener('click', () => {
          this.goTo(this.current + 1, 1);
          this.resetTimer();
        });
      }

      this.dots.forEach((dot) => {
        dot.addEventListener('click', () => {
          const targetIdx = parseInt(dot.dataset.rkDot, 10);
          if (!Number.isNaN(targetIdx) && targetIdx !== this.current) {
            const dir = targetIdx > this.current ? 1 : -1;
            this.goTo(targetIdx, dir);
            this.resetTimer();
          }
        });
      });

      // Touch swipe (horizontal >= 40px, never blocks vertical page scroll).
      this.el.addEventListener(
        'touchstart',
        (e) => {
          if (!e.changedTouches || !e.changedTouches.length) return;
          this.touchStartX = e.changedTouches[0].clientX;
          this.touchStartY = e.changedTouches[0].clientY;
        },
        { passive: true }
      );

      this.el.addEventListener(
        'touchend',
        (e) => {
          if (!e.changedTouches || !e.changedTouches.length) return;
          const dx = e.changedTouches[0].clientX - this.touchStartX;
          const dy = e.changedTouches[0].clientY - this.touchStartY;

          if (Math.abs(dx) >= this.swipeThreshold && Math.abs(dx) > Math.abs(dy)) {
            if (dx < 0) {
              this.goTo(this.current + 1, 1);
            } else {
              this.goTo(this.current - 1, -1);
            }
            this.resetTimer();
          }
        },
        { passive: true }
      );
    }

    startTimer() {
      this.timer = window.setInterval(() => {
        this.goTo(this.current + 1, 1);
      }, this.delayMs);
    }

    resetTimer() {
      if (this.timer !== null) {
        window.clearInterval(this.timer);
        this.timer = null;
      }
      this.startTimer();
    }

    updateDots(activeIdx) {
      this.dots.forEach((dot, idx) => {
        const active = idx === activeIdx;
        dot.classList.toggle('is-active', active);
        dot.setAttribute('aria-selected', active ? 'true' : 'false');
      });
    }

    goTo(rawIndex, direction = 1) {
      if (this.isAnimating) return;

      const total = this.slides.length;
      const nextIdx = ((rawIndex % total) + total) % total;
      if (nextIdx === this.current) return;

      const fromSlide = this.slides[this.current];
      const toSlide = this.slides[nextIdx];
      const effect = window.RakkorCarousel.getEffect(this.effectKey);
      const fadeEffect = this.fadeEnabled ? window.RakkorCarousel.getEffect('fade') : null;
      const ctx = { effectKey: this.effectKey, direction, speedMs: this.speedMs, fadeDurationMs: this.fadeDurationMs };

      this.isAnimating = true;
      this.updateDots(nextIdx);

      // Instant fallback if no effect module is registered.
      if (!effect && !fadeEffect) {
        fromSlide.classList.remove('is-active');
        fromSlide.setAttribute('aria-hidden', 'true');
        toSlide.classList.add('is-active');
        toSlide.setAttribute('aria-hidden', 'false');
        this.current = nextIdx;
        this.isAnimating = false;
        return;
      }

      fromSlide.classList.add('is-leaving');
      toSlide.classList.add('is-entering');

      // 1. Prepare starting positions without transition.
      if (effect && effect.prepare) effect.prepare(fromSlide, toSlide, ctx);
      if (fadeEffect && fadeEffect.prepare) fadeEffect.prepare(fromSlide, toSlide, ctx);

      // Force synchronous reflow so CSS transitions start from prepared state.
      void toSlide.offsetWidth;

      // 2. Enable CSS transition and apply target states.
      fromSlide.classList.add('rk-anim-ready');
      toSlide.classList.add('rk-anim-ready');

      if (effect && effect.run) effect.run(fromSlide, toSlide, ctx);
      if (fadeEffect && fadeEffect.run) fadeEffect.run(fromSlide, toSlide, ctx);

      // 3. Cleanup after the longest active transition finishes.
      const totalDuration = Math.max(this.speedMs, this.fadeEnabled ? this.fadeDurationMs : 0) + 40;
      window.setTimeout(() => {
        if (effect && effect.cleanup) effect.cleanup(fromSlide, toSlide, ctx);
        if (fadeEffect && fadeEffect.cleanup) fadeEffect.cleanup(fromSlide, toSlide, ctx);

        fromSlide.classList.remove('is-active', 'is-leaving', 'rk-anim-ready');
        fromSlide.setAttribute('aria-hidden', 'true');

        toSlide.classList.remove('is-entering', 'rk-anim-ready');
        toSlide.classList.add('is-active');
        toSlide.setAttribute('aria-hidden', 'false');

        this.current = nextIdx;
        this.isAnimating = false;
      }, totalDuration);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => window.RakkorCarousel.initAll());
  } else {
    window.RakkorCarousel.initAll();
  }
})();
