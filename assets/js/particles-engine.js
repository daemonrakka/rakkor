/**
 * Shared Christmas & Snow Particles Engine (<canvas>)
 * Autonomous, lightweight, zero-dependency engine shared between Lynxhub Theme and Rakkor.
 *
 * WordPress handle: "shared-particles-engine"
 * Client-side deduplication guard: if (window.ParticlesEngine) return;
 */
(function () {
  'use strict';

  if (window.ParticlesEngine) {
    return;
  }

  const DEFAULT_CONFIG = {
    enabled: true,
    mode: 'fixed', // 'fixed' (fullscreen) | 'container' (absolute inside target element)
    type: 'snowflake', // 'snowflake' | 'santa_hat' | 'gift' | 'emoji'
    emojis: '❄️, 🎄, ⭐, ⛄, 🔔, 🍬',
    density: 50, // 10..150
    speed: 1.5, // 0.3..5.0
    sizeMin: 12, // px
    sizeMax: 26, // px
    wind: 0.8, // 0..3.0 horizontal drift/sway
    opacity: 0.85, // 0.1..1.0
    zIndex: 9999,
  };

  const activeControllers = new WeakMap();

  function parseEmojis(raw) {
    if (Array.isArray(raw)) {
      const clean = raw.map((e) => String(e).trim()).filter(Boolean);
      return clean.length ? clean : ['❄️'];
    }
    const list = String(raw || '')
      .split(',')
      .map((s) => s.trim())
      .filter(Boolean);
    return list.length ? list : ['❄️', '🎄', '⭐'];
  }

  function clamp(val, min, max, fallback) {
    const n = Number(val);
    if (Number.isNaN(n)) return fallback;
    return Math.max(min, Math.min(max, n));
  }

  function normalizeConfig(raw) {
    const c = Object.assign({}, DEFAULT_CONFIG, raw || {});
    const sizeMin = clamp(c.sizeMin, 6, 64, 12);
    const sizeMax = Math.max(sizeMin, clamp(c.sizeMax, 8, 80, 26));
    return {
      enabled: Boolean(c.enabled),
      mode: c.mode === 'container' ? 'container' : 'fixed',
      type: ['snowflake', 'santa_hat', 'gift', 'emoji'].includes(c.type) ? c.type : 'snowflake',
      emojiList: parseEmojis(c.emojis),
      density: Math.round(clamp(c.density, 10, 150, 50)),
      speed: clamp(c.speed, 0.2, 6, 1.5),
      sizeMin,
      sizeMax,
      wind: clamp(c.wind, 0, 4, 0.8),
      opacity: clamp(c.opacity, 0.1, 1.0, 0.85),
      zIndex: parseInt(c.zIndex, 10) || 9999,
    };
  }

  /**
   * Draw a crisp 6-branch vector snowflake centered at (0, 0).
   */
  function drawSnowflake(ctx, radius) {
    const branches = 6;
    ctx.lineCap = 'round';
    ctx.lineWidth = Math.max(1.1, radius * 0.11);
    ctx.strokeStyle = '#E0F2FE';
    ctx.fillStyle = '#FFFFFF';

    for (let i = 0; i < branches; i++) {
      ctx.save();
      ctx.rotate((i * Math.PI) / 3);
      ctx.beginPath();
      ctx.moveTo(0, 0);
      ctx.lineTo(0, -radius);
      // Small side chevrons
      const branchPos = -radius * 0.58;
      const arm = radius * 0.28;
      ctx.moveTo(0, branchPos);
      ctx.lineTo(-arm, branchPos - arm * 0.85);
      ctx.moveTo(0, branchPos);
      ctx.lineTo(arm, branchPos - arm * 0.85);
      ctx.stroke();
      ctx.restore();
    }

    ctx.beginPath();
    ctx.arc(0, 0, Math.max(1.2, radius * 0.14), 0, Math.PI * 2);
    ctx.fill();
  }

  class ParticleSystem {
    constructor(target, rawConfig) {
      this.target = target || document.body;
      this.cfg = normalizeConfig(rawConfig);
      this.canvas = null;
      this.ctx = null;
      this.particles = [];
      this.rafId = null;
      this.lastTs = 0;
      this.width = 0;
      this.height = 0;
      this.destroyed = false;
      this.resizeObserver = null;

      this.reducedMotionQuery = window.matchMedia
        ? window.matchMedia('(prefers-reduced-motion: reduce)')
        : null;
      this.prefersReducedMotion = this.reducedMotionQuery ? this.reducedMotionQuery.matches : false;

      this._onResize = () => this.resize();
      this._onMotionChange = (e) => {
        this.prefersReducedMotion = e.matches;
        this.rebuildParticles();
      };

      if (this.cfg.enabled) {
        this.mountCanvas();
        this.start();
      }
    }

    mountCanvas() {
      const canvas = document.createElement('canvas');
      canvas.className = 'rakkor-particles-canvas';
      canvas.setAttribute('aria-hidden', 'true');
      canvas.style.pointerEvents = 'none';
      canvas.style.display = 'block';

      if (this.cfg.mode === 'fixed') {
        canvas.style.position = 'fixed';
        canvas.style.inset = '0';
        canvas.style.width = '100vw';
        canvas.style.height = '100vh';
        canvas.style.zIndex = String(this.cfg.zIndex);
        document.body.appendChild(canvas);
      } else {
        const computed = window.getComputedStyle(this.target);
        if (computed.position === 'static') {
          this.target.style.position = 'relative';
        }
        canvas.style.position = 'absolute';
        canvas.style.inset = '0';
        canvas.style.width = '100%';
        canvas.style.height = '100%';
        canvas.style.zIndex = '5';
        canvas.style.borderRadius = 'inherit';
        this.target.appendChild(canvas);
      }

      this.canvas = canvas;
      this.ctx = canvas.getContext('2d');
      this.resize();
      this.rebuildParticles();

      window.addEventListener('resize', this._onResize, { passive: true });
      if (this.cfg.mode === 'container' && typeof ResizeObserver !== 'undefined') {
        this.resizeObserver = new ResizeObserver(() => this.resize());
        this.resizeObserver.observe(this.target);
      }
      if (this.reducedMotionQuery && this.reducedMotionQuery.addEventListener) {
        this.reducedMotionQuery.addEventListener('change', this._onMotionChange);
      }
    }

    resize() {
      if (!this.canvas || !this.ctx) return;
      const dpr = Math.min(window.devicePixelRatio || 1, 2);
      if (this.cfg.mode === 'fixed') {
        this.width = window.innerWidth;
        this.height = window.innerHeight;
      } else {
        const rect = this.target.getBoundingClientRect();
        this.width = Math.max(1, Math.round(rect.width));
        this.height = Math.max(1, Math.round(rect.height));
      }

      this.canvas.width = Math.round(this.width * dpr);
      this.canvas.height = Math.round(this.height * dpr);
      this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    effectiveCount() {
      let count = this.cfg.density;
      // Gently reduce density on mobile viewports for smooth 60fps.
      if (window.innerWidth <= 768) {
        count = Math.max(8, Math.round(count * 0.6));
      }
      // Respect prefers-reduced-motion with gentle, minimal drift.
      if (this.prefersReducedMotion) {
        count = Math.max(6, Math.round(count * 0.35));
      }
      return count;
    }

    pickGlyph() {
      if (this.cfg.type === 'santa_hat') return '🎅';
      if (this.cfg.type === 'gift') return '🎁';
      if (this.cfg.type === 'emoji') {
        const list = this.cfg.emojiList;
        return list[Math.floor(Math.random() * list.length)];
      }
      return null;
    }

    spawnParticle(randomY) {
      const size = this.cfg.sizeMin + Math.random() * (this.cfg.sizeMax - this.cfg.sizeMin);
      return {
        x: Math.random() * (this.width || 800),
        y: randomY ? Math.random() * (this.height || 600) : -size - Math.random() * 40,
        size,
        vy: (28 + Math.random() * 42) * this.cfg.speed,
        swayAmp: (12 + Math.random() * 26) * this.cfg.wind,
        swayFreq: 0.6 + Math.random() * 1.2,
        phase: Math.random() * Math.PI * 2,
        driftX: (Math.random() - 0.35) * 18 * this.cfg.wind,
        angle: Math.random() * Math.PI * 2,
        spin: (Math.random() - 0.5) * 1.1,
        alpha: this.cfg.opacity * (0.65 + Math.random() * 0.35),
        glyph: this.pickGlyph(),
      };
    }

    rebuildParticles() {
      const targetCount = this.effectiveCount();
      this.particles = [];
      for (let i = 0; i < targetCount; i++) {
        this.particles.push(this.spawnParticle(true));
      }
    }

    start() {
      if (this.rafId !== null || this.destroyed) return;
      this.lastTs = performance.now();
      const tick = (now) => {
        if (this.destroyed) return;
        const dt = Math.min(0.05, (now - this.lastTs) / 1000);
        this.lastTs = now;
        this.step(dt, now / 1000);
        this.rafId = window.requestAnimationFrame(tick);
      };
      this.rafId = window.requestAnimationFrame(tick);
    }

    step(dt, elapsedSec) {
      if (!this.ctx || !this.canvas) return;
      const ctx = this.ctx;
      const motionFactor = this.prefersReducedMotion ? 0.22 : 1;

      ctx.clearRect(0, 0, this.width, this.height);

      for (let i = 0; i < this.particles.length; i++) {
        const p = this.particles[i];
        p.y += p.vy * dt * motionFactor;
        p.x += (p.driftX + Math.sin(elapsedSec * p.swayFreq + p.phase) * p.swayAmp) * dt * motionFactor;
        p.angle += p.spin * dt * motionFactor;

        if (p.y > this.height + p.size * 1.5) {
          this.particles[i] = this.spawnParticle(false);
          continue;
        }
        if (p.x > this.width + p.size * 1.5) p.x = -p.size;
        if (p.x < -p.size * 1.5) p.x = this.width + p.size;

        ctx.save();
        ctx.globalAlpha = p.alpha;
        ctx.translate(p.x, p.y);
        ctx.rotate(p.angle);

        if (this.cfg.type === 'snowflake') {
          drawSnowflake(ctx, p.size * 0.5);
        } else {
          ctx.font = `${Math.round(p.size)}px "Apple Color Emoji", "Segoe UI Emoji", "Noto Color Emoji", sans-serif`;
          ctx.textAlign = 'center';
          ctx.textBaseline = 'middle';
          ctx.fillText(p.glyph || '❄️', 0, 0);
        }

        ctx.restore();
      }
    }

    destroy() {
      this.destroyed = true;
      if (this.rafId !== null) {
        window.cancelAnimationFrame(this.rafId);
        this.rafId = null;
      }
      window.removeEventListener('resize', this._onResize);
      if (this.resizeObserver) {
        this.resizeObserver.disconnect();
        this.resizeObserver = null;
      }
      if (this.reducedMotionQuery && this.reducedMotionQuery.removeEventListener) {
        this.reducedMotionQuery.removeEventListener('change', this._onMotionChange);
      }
      if (this.canvas && this.canvas.parentNode) {
        this.canvas.parentNode.removeChild(this.canvas);
      }
      this.canvas = null;
      this.ctx = null;
    }
  }

  window.ParticlesEngine = {
    version: '1.0.0',

    mount(target, config) {
      const el = target || document.body;
      const existing = activeControllers.get(el);
      if (existing) {
        existing.destroy();
      }
      const instance = new ParticleSystem(el, config);
      activeControllers.set(el, instance);
      return instance;
    },

    unmount(target) {
      const el = target || document.body;
      const existing = activeControllers.get(el);
      if (existing) {
        existing.destroy();
        activeControllers.delete(el);
      }
    },

    initAll(root = document) {
      root.querySelectorAll('[data-rakkor-particles]').forEach((host) => {
        try {
          const cfg = JSON.parse(host.getAttribute('data-rakkor-particles') || '{}');
          if (!cfg.enabled) return;
          const target = cfg.mode === 'fixed' ? document.body : host.closest('.rk-section') || host.parentElement || host;
          window.ParticlesEngine.mount(target, cfg);
        } catch (e) {}
      });
    },
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => window.ParticlesEngine.initAll());
  } else {
    window.ParticlesEngine.initAll();
  }
})();
