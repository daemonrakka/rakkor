/**
 * Rakkor Visual Page Builder — Core Editor Engine (v2.0.0)
 * Exposes window.RakkorEditor so add-on plugins (e.g. Rakkor - Carrousel,
 * Rakkor - SnowMore Particules) can register custom widgets cleanly.
 */
(function () {
  'use strict';

  const cfg = window.rakkorEditorData || {};
  const uid = (prefix) => prefix + '_' + Math.random().toString(36).slice(2, 8);
  const headingSizes = { h1: '42px', h2: '32px', h3: '24px', h4: '20px', h5: '18px', h6: '16px' };

  const addonWidgets = {};
  const beforeRenderHooks = [];

  function esc(str) {
    return String(str ?? '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
  }

  function createWidget(type) {
    const baseStyle = { padding: '0px', margin: '0px', backgroundColor: 'transparent', borderRadius: '0px', gradientBorder: false };
    const baseAdv = { cssId: '', cssClass: '' };

    if (addonWidgets[type] && typeof addonWidgets[type].create === 'function') {
      return addonWidgets[type].create({ uid, baseStyle: { ...baseStyle }, baseAdv: { ...baseAdv } });
    }

    switch (type) {
      case 'heading':
        return { id: uid('w'), type, content: { text: 'Nouveau titre', tag: 'h2', align: 'left' }, style: { ...baseStyle, color: '#FFFFFF', fontSize: '32px' }, advanced: baseAdv };
      case 'text':
        return { id: uid('w'), type, content: { html: '<p>Saisissez votre texte ici. Vous pouvez utiliser du <strong>gras</strong> ou de l’<em>italique</em>.</p>', align: 'left' }, style: { ...baseStyle, color: '#E2E8F0', fontSize: '16px' }, advanced: baseAdv };
      case 'image':
        return { id: uid('w'), type, content: { url: '', attachmentId: 0, alt: 'Image Rakkor', width: '100%' }, style: { ...baseStyle, borderRadius: '14px' }, advanced: baseAdv };
      case 'button':
        return { id: uid('w'), type, content: { text: 'Appel à l’action', url: '#', target: '_self', align: 'left' }, style: { ...baseStyle, color: '#FFFFFF', backgroundColor: '#F97316', borderRadius: '9999px', gradientBorder: true, padding: '12px 24px' }, advanced: baseAdv };
      case 'posts_grid':
        return { id: uid('w'), type, content: { count: 3, category: '', columns: 3 }, style: baseStyle, advanced: baseAdv };
      case 'spacer':
      default:
        return { id: uid('w'), type: 'spacer', content: { height: '24px', showDivider: true, dividerColor: '#F97316' }, style: baseStyle, advanced: baseAdv };
    }
  }

  function createSection(colsCount) {
    const columns = [];
    for (let i = 0; i < colsCount; i++) {
      columns.push({ id: uid('col'), widgets: [] });
    }
    return {
      id: uid('sec'),
      columnsCount: colsCount,
      style: {
        padding: '28px',
        margin: '0px 0px 24px 0px',
        backgroundColor: 'rgba(16, 11, 34, 0.58)',
        borderRadius: '22px',
        gradientBorder: true,
      },
      advanced: { cssId: '', cssClass: '', hideOnMobile: false },
      columns,
    };
  }

  let layout = cfg.layout && Array.isArray(cfg.layout.sections)
    ? JSON.parse(JSON.stringify(cfg.layout))
    : { version: '2.0.0', sections: [] };

  let selection = null;
  let activeTab = 'content';
  let history = [JSON.stringify(layout)];
  let historyIdx = 0;
  let dragPayload = null;

  function pushHistory() {
    const snap = JSON.stringify(layout);
    if (snap === history[historyIdx]) return;
    history = history.slice(0, historyIdx + 1);
    history.push(snap);
    if (history.length > 40) history.shift();
    historyIdx = history.length - 1;
    updateUndoButtons();
  }

  function updateUndoButtons() {
    const u = document.getElementById('btnUndo');
    const r = document.getElementById('btnRedo');
    if (u) u.disabled = historyIdx <= 0;
    if (r) r.disabled = historyIdx >= history.length - 1;
  }

  function showToast(msg, isError) {
    const t = document.getElementById('rkToast');
    if (!t) return;
    t.textContent = msg;
    t.classList.toggle('is-error', !!isError);
    t.classList.add('is-visible');
    setTimeout(() => t.classList.remove('is-visible'), 2500);
  }

  function findSelectedObj() {
    if (!selection) return null;
    const sec = layout.sections.find((s) => s.id === selection.sectionId);
    if (!sec) return null;
    if (selection.kind === 'section') return { kind: 'section', obj: sec };
    const col = sec.columns.find((c) => c.id === selection.columnId);
    if (!col) return null;
    const wid = col.widgets.find((w) => w.id === selection.widgetId);
    if (!wid) return null;
    return { kind: 'widget', obj: wid, sec, col };
  }

  function moveWidget(fromSecId, fromColId, widgetId, toSecId, toColId) {
    const fs = layout.sections.find((s) => s.id === fromSecId);
    const ts = layout.sections.find((s) => s.id === toSecId);
    if (!fs || !ts) return;
    const fc = fs.columns.find((c) => c.id === fromColId);
    const tc = ts.columns.find((c) => c.id === toColId);
    if (!fc || !tc) return;
    const idx = fc.widgets.findIndex((w) => w.id === widgetId);
    if (idx === -1) return;
    const [moved] = fc.widgets.splice(idx, 1);
    tc.widgets.push(moved);
    selection = { kind: 'widget', sectionId: toSecId, columnId: toColId, widgetId: moved.id };
    pushHistory();
    renderAll();
  }

  // Reusable Inspector Field Builders (shared with add-ons)
  function buildHelpers(body) {
    const addField = (label, inputEl) => {
      const wrap = document.createElement('div');
      wrap.className = 'rk-field';
      const lbl = document.createElement('label');
      lbl.textContent = label;
      wrap.append(lbl, inputEl);
      body.appendChild(wrap);
    };

    const mkText = (val, onChange, type = 'text') => {
      const inp = document.createElement('input');
      inp.type = type;
      inp.value = val ?? '';
      inp.oninput = () => { onChange(inp.value); renderCanvas(); };
      inp.onchange = () => pushHistory();
      return inp;
    };

    const mkTextarea = (val, onChange) => {
      const ta = document.createElement('textarea');
      ta.value = val ?? '';
      ta.oninput = () => { onChange(ta.value); renderCanvas(); };
      ta.onchange = () => pushHistory();
      return ta;
    };

    const mkColor = (val, onChange) => {
      const wrap = document.createElement('div');
      wrap.className = 'rk-color-wrap';
      const picker = document.createElement('input');
      picker.type = 'color';
      picker.value = /^#[0-9a-fA-F]{6}$/.test(String(val || '').trim()) ? val.trim() : '#ffffff';
      const txt = document.createElement('input');
      txt.type = 'text';
      txt.value = val ?? '';
      picker.oninput = () => { txt.value = picker.value; onChange(picker.value); renderCanvas(); };
      picker.onchange = () => pushHistory();
      txt.oninput = () => {
        if (/^#[0-9a-fA-F]{6}$/.test(txt.value.trim())) picker.value = txt.value.trim();
        onChange(txt.value);
        renderCanvas();
      };
      txt.onchange = () => pushHistory();
      wrap.append(picker, txt);
      return wrap;
    };

    const mkSelect = (val, opts, onChange) => {
      const s = document.createElement('select');
      opts.forEach(([v, l]) => {
        const o = document.createElement('option');
        o.value = v; o.textContent = l;
        if (String(v) === String(val)) o.selected = true;
        s.appendChild(o);
      });
      s.onchange = () => { onChange(s.value); pushHistory(); renderAll(); };
      return s;
    };

    const mkCheckbox = (label, checked, onChange) => {
      const lbl = document.createElement('label');
      lbl.className = 'rk-checkbox';
      const c = document.createElement('input');
      c.type = 'checkbox';
      c.checked = !!checked;
      c.onchange = () => { onChange(c.checked); pushHistory(); renderAll(); };
      lbl.append(c, document.createTextNode(label));
      body.appendChild(lbl);
    };

    const mkRange = (val, min, max, step, onChange, suffix = '') => {
      const wrap = document.createElement('div');
      wrap.style.cssText = 'display:flex;align-items:center;gap:8px;';
      const rng = document.createElement('input');
      rng.type = 'range';
      rng.min = String(min);
      rng.max = String(max);
      rng.step = String(step);
      rng.value = String(val);
      rng.style.flex = '1';
      const out = document.createElement('span');
      out.style.cssText = 'font-size:0.8rem;font-weight:700;min-width:42px;text-align:right;color:var(--rk-accent-light);';
      out.textContent = String(val) + suffix;
      rng.oninput = () => {
        out.textContent = rng.value + suffix;
        onChange(parseFloat(rng.value));
        renderCanvas();
      };
      rng.onchange = () => pushHistory();
      wrap.append(rng, out);
      return wrap;
    };

    return { addField, mkText, mkTextarea, mkColor, mkSelect, mkCheckbox, mkRange };
  }

  // =========================================================================
  // RENDER CANVAS
  // =========================================================================
  function renderCanvas() {
    const frame = document.getElementById('canvasFrame');
    if (!frame) return;

    beforeRenderHooks.forEach((fn) => {
      try { fn(); } catch (e) {}
    });

    frame.innerHTML = '';

    layout.sections.forEach((sec, sIdx) => {
      const secEl = document.createElement('section');
      secEl.className = 'rk-section' + (sec.style.gradientBorder ? ' has-gradient-border' : '') + (selection && selection.kind === 'section' && selection.sectionId === sec.id ? ' is-selected' : '');
      Object.assign(secEl.style, {
        padding: sec.style.padding,
        margin: sec.style.margin,
        backgroundColor: sec.style.backgroundColor,
        borderRadius: sec.style.borderRadius,
      });

      secEl.addEventListener('click', (e) => {
        if (e.target === secEl || e.target.classList.contains('rk-columns') || e.target.classList.contains('rk-column')) {
          selection = { kind: 'section', sectionId: sec.id };
          renderAll();
        }
      });

      const mkBtn = (txt, title, fn) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'rk-mini-btn';
        b.textContent = txt;
        b.title = title;
        b.onclick = (e) => { e.stopPropagation(); fn(); };
        return b;
      };

      secEl.draggable = true;
      secEl.addEventListener('dragstart', (e) => {
        if (e.target !== secEl) return;
        dragPayload = { source: 'section', fromIdx: sIdx };
      });
      secEl.addEventListener('dragover', (e) => {
        if (dragPayload && dragPayload.source === 'section') {
          e.preventDefault();
          secEl.style.outline = '2px solid #F97316';
        }
      });
      secEl.addEventListener('dragleave', () => {
        if (dragPayload && dragPayload.source === 'section') secEl.style.outline = '';
      });
      secEl.addEventListener('drop', (e) => {
        if (dragPayload && dragPayload.source === 'section') {
          e.preventDefault();
          secEl.style.outline = '';
          const from = dragPayload.fromIdx;
          if (from !== sIdx && from >= 0 && from < layout.sections.length) {
            const [moved] = layout.sections.splice(from, 1);
            layout.sections.splice(sIdx, 0, moved);
            pushHistory();
            renderAll();
          }
          dragPayload = null;
        }
      });

      const tb = document.createElement('div');
      tb.className = 'rk-section__toolbar';
      tb.innerHTML = `<span style="color:#FBBF24;margin-right:4px;cursor:grab;" title="Glisser pour réordonner">⋮⋮ Section (${sec.columnsCount} col)</span>`;
      tb.append(
        mkBtn('⚙', 'Configurer la section', () => { selection = { kind: 'section', sectionId: sec.id }; renderAll(); }),
        mkBtn('↑', 'Monter', () => { if (sIdx > 0) { [layout.sections[sIdx - 1], layout.sections[sIdx]] = [layout.sections[sIdx], layout.sections[sIdx - 1]]; pushHistory(); renderAll(); } }),
        mkBtn('↓', 'Descendre', () => { if (sIdx < layout.sections.length - 1) { [layout.sections[sIdx + 1], layout.sections[sIdx]] = [layout.sections[sIdx], layout.sections[sIdx + 1]]; pushHistory(); renderAll(); } }),
        mkBtn('✕', 'Supprimer la section', () => { layout.sections.splice(sIdx, 1); selection = null; pushHistory(); renderAll(); })
      );
      secEl.appendChild(tb);

      const colsWrap = document.createElement('div');
      colsWrap.className = `rk-columns rk-columns--${sec.columnsCount}`;

      sec.columns.forEach((col) => {
        const colEl = document.createElement('div');
        colEl.className = 'rk-column';
        colEl.addEventListener('dragover', (e) => { e.preventDefault(); colEl.classList.add('is-drag-over'); });
        colEl.addEventListener('dragleave', () => colEl.classList.remove('is-drag-over'));
        colEl.addEventListener('drop', (e) => {
          e.preventDefault();
          colEl.classList.remove('is-drag-over');
          if (!dragPayload) return;
          if (dragPayload.source === 'library') {
            const w = createWidget(dragPayload.widgetType);
            col.widgets.push(w);
            selection = { kind: 'widget', sectionId: sec.id, columnId: col.id, widgetId: w.id };
            pushHistory();
            renderAll();
          } else if (dragPayload.source === 'canvas') {
            moveWidget(dragPayload.fromSec, dragPayload.fromCol, dragPayload.widgetId, sec.id, col.id);
          }
          dragPayload = null;
        });

        if (col.widgets.length === 0) {
          const empty = document.createElement('div');
          empty.className = 'rk-column__empty';
          empty.textContent = 'Glissez un widget ici';
          colEl.appendChild(empty);
        }

        col.widgets.forEach((w, wIdx) => {
          const wEl = document.createElement('div');
          wEl.className = 'rk-widget' + (w.style.gradientBorder && w.type !== 'button' ? ' has-gradient-border' : '') + (selection && selection.widgetId === w.id ? ' is-selected' : '');
          wEl.draggable = true;
          Object.assign(wEl.style, {
            padding: w.type === 'button' ? '0px' : w.style.padding,
            margin: w.style.margin,
            backgroundColor: w.type === 'button' ? 'transparent' : w.style.backgroundColor,
            borderRadius: w.type === 'button' ? '0px' : w.style.borderRadius,
          });

          wEl.addEventListener('dragstart', (e) => {
            e.stopPropagation();
            dragPayload = { source: 'canvas', fromSec: sec.id, fromCol: col.id, widgetId: w.id };
          });

          wEl.addEventListener('click', (e) => {
            e.stopPropagation();
            selection = { kind: 'widget', sectionId: sec.id, columnId: col.id, widgetId: w.id };
            renderAll();
          });

          const wt = document.createElement('div');
          wt.className = 'rk-widget__tools';
          wt.append(
            mkBtn('↑', 'Monter', () => { if (wIdx > 0) { [col.widgets[wIdx - 1], col.widgets[wIdx]] = [col.widgets[wIdx], col.widgets[wIdx - 1]]; pushHistory(); renderAll(); } }),
            mkBtn('↓', 'Descendre', () => { if (wIdx < col.widgets.length - 1) { [col.widgets[wIdx + 1], col.widgets[wIdx]] = [col.widgets[wIdx], col.widgets[wIdx + 1]]; pushHistory(); renderAll(); } }),
            mkBtn('⧉', 'Dupliquer', () => { const copy = JSON.parse(JSON.stringify(w)); copy.id = uid('w'); col.widgets.splice(wIdx + 1, 0, copy); pushHistory(); renderAll(); }),
            mkBtn('✕', 'Supprimer', () => { col.widgets.splice(wIdx, 1); selection = null; pushHistory(); renderAll(); })
          );
          wEl.appendChild(wt);

          const inner = document.createElement('div');
          if (addonWidgets[w.type] && typeof addonWidgets[w.type].renderCanvas === 'function') {
            addonWidgets[w.type].renderCanvas(inner, w, { frame, secEl, esc });
          } else if (w.type === 'heading') {
            const tag = ['h1','h2','h3','h4','h5','h6'].includes(w.content.tag) ? w.content.tag : 'h2';
            inner.innerHTML = `<${tag} style="margin:0; text-align:${esc(w.content.align)}; color:${esc(w.style.color)}; font-size:${esc(w.style.fontSize)}; line-height:1.2;">${esc(w.content.text)}</${tag}>`;
          } else if (w.type === 'text') {
            inner.innerHTML = `<div class="rk-richtext" style="text-align:${esc(w.content.align)}; color:${esc(w.style.color)}; font-size:${esc(w.style.fontSize)}; line-height:1.65;">${w.content.html}</div>`;
          } else if (w.type === 'image') {
            if (w.content.url) {
              inner.innerHTML = `<img src="${esc(w.content.url)}" alt="${esc(w.content.alt)}" style="width:${esc(w.content.width)}; max-width:100%; border-radius:${esc(w.style.borderRadius)}; display:block; margin:0 auto;" />`;
            } else {
              inner.innerHTML = `<div style="padding:32px;text-align:center;border-radius:14px;background:rgba(255,255,255,0.08);border:1px dashed rgba(255,255,255,0.3);color:#E2E8F0;font-size:0.86rem;">Cliquez pour choisir une image via la Médiathèque WordPress</div>`;
            }
          } else if (w.type === 'button') {
            inner.style.textAlign = w.content.align || 'left';
            inner.innerHTML = `<a href="${esc(w.content.url)}" onclick="return false;" class="rk-btn-widget ${w.style.gradientBorder ? 'has-gradient-border' : ''}" style="color:${esc(w.style.color)}; background:${esc(w.style.backgroundColor)}; border-radius:${esc(w.style.borderRadius)}; padding:${esc(w.style.padding)};">${esc(w.content.text)}</a>`;
          } else if (w.type === 'spacer') {
            inner.innerHTML = `<div style="height:${esc(w.content.height)}; display:flex; align-items:center;">${w.content.showDivider ? `<hr style="width:100%; border:none; border-top:2px solid ${esc(w.content.dividerColor)}; margin:0;" />` : ''}</div>`;
          } else if (w.type === 'posts_grid') {
            const cols = Math.max(1, Math.min(3, parseInt(w.content.columns, 10) || 3));
            const catLabel = w.content.category ? `Catégorie : ${esc(w.content.category)}` : 'Toutes les catégories';
            let previewCards = '';
            for (let k = 0; k < cols; k++) {
              previewCards += `<div style="padding:14px;border-radius:14px;background:rgba(16,11,34,0.55);border:1px solid rgba(249,115,22,0.55);"><div style="height:56px;border-radius:8px;background:linear-gradient(135deg,#4C1D95,#F97316);margin-bottom:8px;opacity:0.7;"></div><div style="font-weight:700;font-size:0.85rem;color:#fff;">Article #${k + 1}</div><div style="font-size:0.74rem;color:#CBD5E1;">Rendu dynamique WordPress</div></div>`;
            }
            inner.innerHTML = `<div style="font-size:0.76rem;color:#FBBF24;font-weight:700;margin-bottom:8px;">Grille d'articles (${esc(w.content.count)} max • ${catLabel})</div><div class="rk-columns rk-columns--${cols}">${previewCards}</div>`;
          }

          wEl.appendChild(inner);
          colEl.appendChild(wEl);
        });

        colsWrap.appendChild(colEl);
      });

      secEl.appendChild(colsWrap);
      frame.appendChild(secEl);
    });

    const addBar = document.createElement('div');
    addBar.className = 'rk-add-section-bar';
    addBar.innerHTML = '<span style="font-size:0.84rem;font-weight:700;color:#fff;">+ Ajouter une section :</span>';
    [1, 2, 3].forEach((n) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'rk-btn';
      b.textContent = `${n} colonne${n > 1 ? 's' : ''}`;
      b.onclick = () => {
        const s = createSection(n);
        layout.sections.push(s);
        selection = { kind: 'section', sectionId: s.id };
        pushHistory();
        renderAll();
      };
      addBar.appendChild(b);
    });
    frame.appendChild(addBar);
  }

  // =========================================================================
  // RENDER SIDEBAR (LIBRARY OR 3-TAB INSPECTOR)
  // =========================================================================
  function renderSidebar() {
    const titleEl = document.getElementById('sidebarTitle');
    const backBtn = document.getElementById('btnBackToWidgets');
    const tabsEl = document.getElementById('inspectorTabs');
    const body = document.getElementById('sidebarBody');
    const sel = findSelectedObj();

    if (!sel) {
      titleEl.textContent = 'Widgets Rakkor';
      backBtn.style.display = 'none';
      tabsEl.style.display = 'none';
      body.innerHTML = `
        <p style="font-size:0.8rem;color:var(--rk-muted);margin:0 0 12px;">Glissez un widget dans une colonne du canvas (ou cliquez pour l'ajouter) :</p>
        <div class="rk-widget-grid" id="widgetGrid"></div>
        <h3 style="font-size:0.78rem;text-transform:uppercase;letter-spacing:0.05em;color:var(--rk-muted);margin:18px 0 10px;">Ajouter une section</h3>
        <div class="rk-section-presets" id="sectionPresets"></div>
      `;

      const widgets = [
        { type: 'heading', icon: 'H', label: 'Titre' },
        { type: 'text', icon: '¶', label: 'Texte riche' },
        { type: 'image', icon: '🖼', label: 'Image' },
        { type: 'button', icon: '⬭', label: 'Bouton' },
        { type: 'spacer', icon: '↕', label: 'Espaceur' },
        { type: 'posts_grid', icon: '▦', label: 'Articles' },
      ];

      Object.keys(addonWidgets).forEach((key) => {
        const aw = addonWidgets[key];
        widgets.push({ type: key, icon: aw.icon || '✦', label: aw.label || key });
      });

      const grid = document.getElementById('widgetGrid');
      widgets.forEach((item) => {
        const tile = document.createElement('div');
        tile.className = 'rk-widget-tile';
        tile.draggable = true;
        tile.innerHTML = `<span class="rk-widget-tile__icon">${item.icon}</span><span class="rk-widget-tile__label">${esc(item.label)}</span>`;
        tile.addEventListener('dragstart', () => { dragPayload = { source: 'library', widgetType: item.type }; });
        tile.addEventListener('click', () => {
          if (layout.sections.length === 0) layout.sections.push(createSection(1));
          const targetSec = layout.sections[layout.sections.length - 1];
          const targetCol = targetSec.columns[0];
          const w = createWidget(item.type);
          targetCol.widgets.push(w);
          selection = { kind: 'widget', sectionId: targetSec.id, columnId: targetCol.id, widgetId: w.id };
          pushHistory();
          renderAll();
        });
        grid.appendChild(tile);
      });

      const presets = document.getElementById('sectionPresets');
      [1, 2, 3].forEach((n) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'rk-preset-btn';
        btn.innerHTML = `<div class="rk-preset-bars">${'<span></span>'.repeat(n)}</div><span>${n} col.</span>`;
        btn.onclick = () => {
          const s = createSection(n);
          layout.sections.push(s);
          selection = { kind: 'section', sectionId: s.id };
          pushHistory();
          renderAll();
        };
        presets.appendChild(btn);
      });
      return;
    }

    backBtn.style.display = 'inline-flex';
    tabsEl.style.display = 'grid';
    tabsEl.querySelectorAll('.rk-tab').forEach((t) => t.classList.toggle('is-active', t.dataset.tab === activeTab));
    const addonMeta = sel.kind === 'widget' ? addonWidgets[sel.obj.type] : null;
    titleEl.textContent = sel.kind === 'section' ? 'Réglages Section' : `Widget : ${(addonMeta && addonMeta.label) || sel.obj.type}`;
    body.innerHTML = '';

    const obj = sel.obj;
    const helpers = buildHelpers(body);
    const { addField, mkText, mkTextarea, mkColor, mkSelect, mkCheckbox } = helpers;

    if (activeTab === 'content') {
      if (sel.kind === 'section') {
        addField('Nombre de colonnes', mkSelect(obj.columnsCount, [[1,'1 colonne'],[2,'2 colonnes'],[3,'3 colonnes']], (v) => {
          const n = parseInt(v, 10);
          obj.columnsCount = n;
          while (obj.columns.length < n) obj.columns.push({ id: uid('col'), widgets: [] });
          if (obj.columns.length > n) {
            const extra = obj.columns.splice(n);
            extra.forEach((ec) => obj.columns[n - 1].widgets.push(...ec.widgets));
          }
        }));
      } else if (addonMeta && typeof addonMeta.renderInspector === 'function') {
        addonMeta.renderInspector(body, obj, helpers, { pushHistory, renderAll, renderCanvas, showToast, cfg });
      } else if (obj.type === 'heading') {
        addField('Texte du titre', mkText(obj.content.text, (v) => obj.content.text = v));
        addField('Balise HTML (adapte la taille)', mkSelect(obj.content.tag, ['h1','h2','h3','h4','h5','h6'].map((h) => [h, `${h.toUpperCase()} (${headingSizes[h]})`]), (v) => {
          obj.content.tag = v;
          obj.style.fontSize = headingSizes[v] || '28px';
        }));
        addField('Alignement', mkSelect(obj.content.align, [['left','Gauche'],['center','Centré'],['right','Droite']], (v) => obj.content.align = v));
      } else if (obj.type === 'text') {
        addField('Contenu HTML / Texte riche', mkTextarea(obj.content.html, (v) => obj.content.html = v));
        addField('Alignement', mkSelect(obj.content.align, [['left','Gauche'],['center','Centré'],['right','Droite']], (v) => obj.content.align = v));
      } else if (obj.type === 'image') {
        const mediaBtn = document.createElement('button');
        mediaBtn.type = 'button';
        mediaBtn.className = 'rk-btn rk-btn--primary';
        mediaBtn.style.cssText = 'width:100%;justify-content:center;margin-bottom:10px;';
        mediaBtn.textContent = 'Choisir depuis la Médiathèque WP';
        mediaBtn.onclick = () => {
          if (!window.wp || !window.wp.media) {
            showToast('Médiathèque WP indisponible', true);
            return;
          }
          const frame = window.wp.media({ title: 'Sélectionner une image', button: { text: 'Utiliser cette image' }, multiple: false, library: { type: 'image' } });
          frame.on('select', () => {
            const att = frame.state().get('selection').first().toJSON();
            obj.content.url = att.url || '';
            obj.content.attachmentId = att.id || 0;
            if (att.alt) obj.content.alt = att.alt;
            pushHistory();
            renderAll();
          });
          frame.open();
        };
        body.appendChild(mediaBtn);
        addField('URL de l’image', mkText(obj.content.url, (v) => obj.content.url = v, 'url'));
        addField('Texte alternatif (alt)', mkText(obj.content.alt, (v) => obj.content.alt = v));
        addField('Largeur (ex. 100%, 320px)', mkText(obj.content.width, (v) => obj.content.width = v));
      } else if (obj.type === 'button') {
        addField('Texte du bouton', mkText(obj.content.text, (v) => obj.content.text = v));
        addField('Lien URL', mkText(obj.content.url, (v) => obj.content.url = v, 'url'));
        addField('Ouverture', mkSelect(obj.content.target, [['_self','Même onglet'],['_blank','Nouvel onglet']], (v) => obj.content.target = v));
        addField('Alignement', mkSelect(obj.content.align, [['left','Gauche'],['center','Centré'],['right','Droite']], (v) => obj.content.align = v));
      } else if (obj.type === 'spacer') {
        addField('Hauteur (ex. 24px)', mkText(obj.content.height, (v) => obj.content.height = v));
        mkCheckbox('Afficher une ligne séparatrice', obj.content.showDivider, (v) => obj.content.showDivider = v);
        addField('Couleur du séparateur', mkColor(obj.content.dividerColor, (v) => obj.content.dividerColor = v));
      } else if (obj.type === 'posts_grid') {
        const catOpts = [['', 'Toutes les catégories']].concat(
          (Array.isArray(cfg.categories) ? cfg.categories : []).map((c) => [c.slug, c.name])
        );
        addField('Catégorie à afficher', mkSelect(obj.content.category || '', catOpts, (v) => obj.content.category = v));
        addField('Nombre d’articles (1 à 12)', mkText(obj.content.count || 3, (v) => obj.content.count = Math.max(1, Math.min(12, parseInt(v, 10) || 3)), 'number'));
        addField('Colonnes', mkSelect(obj.content.columns || 3, [[1, '1 colonne'], [2, '2 colonnes'], [3, '3 colonnes']], (v) => obj.content.columns = parseInt(v, 10)));
      }
    } else if (activeTab === 'style') {
      if (obj.style.color !== undefined) addField('Couleur du texte', mkColor(obj.style.color, (v) => obj.style.color = v));
      if (obj.style.fontSize !== undefined) addField('Taille de police', mkText(obj.style.fontSize, (v) => obj.style.fontSize = v));
      addField('Couleur de fond (hex ou rgba)', mkColor(obj.style.backgroundColor, (v) => obj.style.backgroundColor = v));
      addField('Padding (ex. 24px)', mkText(obj.style.padding, (v) => obj.style.padding = v));
      addField('Margin (ex. 0px 0px 24px 0px)', mkText(obj.style.margin, (v) => obj.style.margin = v));
      addField('Border Radius (ex. 22px)', mkText(obj.style.borderRadius, (v) => obj.style.borderRadius = v));
      mkCheckbox('Bordure dégradée orange (Lynxhub)', obj.style.gradientBorder, (v) => obj.style.gradientBorder = v);
    } else if (activeTab === 'advanced') {
      addField('ID CSS', mkText(obj.advanced.cssId, (v) => obj.advanced.cssId = v));
      addField('Classes CSS personnalisées', mkText(obj.advanced.cssClass, (v) => obj.advanced.cssClass = v));
      if (sel.kind === 'section') {
        mkCheckbox('Masquer sur mobile', obj.advanced.hideOnMobile, (v) => obj.advanced.hideOnMobile = v);
      }
    }
  }

  function renderAll() {
    renderCanvas();
    renderSidebar();
    updateUndoButtons();
  }

  // =========================================================================
  // SAVE TO WORDPRESS REST API
  // =========================================================================
  async function saveToWordPress(targetStatus) {
    const btnPublish = document.getElementById('btnSave');
    const btnDraft = document.getElementById('btnSaveDraft');
    const titleInput = document.getElementById('rkPostTitle');
    const enabledToggle = document.getElementById('rkEnabledToggle');
    const viewLink = document.getElementById('btnViewPage');

    const enabled = enabledToggle ? enabledToggle.checked : true;
    const title = titleInput ? titleInput.value.trim() : (cfg.postTitle || '');

    if (!cfg.restUrl) {
      showToast('Endpoint REST introuvable', true);
      return;
    }

    if (btnPublish) btnPublish.disabled = true;
    if (btnDraft) btnDraft.disabled = true;

    try {
      const resp = await fetch(cfg.restUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': cfg.nonce || '',
        },
        body: JSON.stringify({ layout, enabled, title, status: targetStatus }),
      });
      const data = await resp.json();
      if (!resp.ok) throw new Error(data.message || 'Erreur HTTP ' + resp.status);
      if (data.layout) {
        layout = data.layout;
        renderAll();
      }
      if (data.viewUrl && viewLink) viewLink.href = data.viewUrl;
      if (data.postStatus === 'publish' && btnPublish) btnPublish.textContent = 'Mettre à jour';
      showToast(targetStatus === 'publish' ? 'Publié / Mis à jour ✓' : 'Brouillon enregistré ✓');
    } catch (err) {
      showToast('Erreur : ' + err.message, true);
    } finally {
      if (btnPublish) btnPublish.disabled = false;
      if (btnDraft) btnDraft.disabled = false;
    }
  }

  // Public Extension API for Rakkor Add-on Plugins
  window.RakkorEditor = {
    registerWidget(type, definition) {
      if (typeof type === 'string' && definition) {
        addonWidgets[type] = definition;
        renderAll();
      }
    },
    onBeforeRenderCanvas(fn) {
      if (typeof fn === 'function') beforeRenderHooks.push(fn);
    },
    renderAll,
    renderCanvas,
    pushHistory,
    showToast,
    esc,
    uid,
  };

  // Wire toolbar controls
  document.getElementById('btnBackToWidgets').onclick = () => { selection = null; renderAll(); };
  document.getElementById('inspectorTabs').addEventListener('click', (e) => {
    const btn = e.target.closest('.rk-tab');
    if (!btn) return;
    activeTab = btn.dataset.tab;
    renderSidebar();
  });

  document.querySelectorAll('[data-vp]').forEach((btn) => {
    btn.onclick = () => {
      document.querySelectorAll('[data-vp]').forEach((b) => b.classList.remove('is-active'));
      btn.classList.add('is-active');
      const frame = document.getElementById('canvasFrame');
      frame.classList.remove('vp-desktop', 'vp-tablet', 'vp-mobile');
      frame.classList.add('vp-' + btn.dataset.vp);
      renderCanvas();
    };
  });

  document.getElementById('btnPreview').onclick = (e) => {
    const app = document.getElementById('rkApp');
    const on = app.classList.toggle('is-preview');
    e.target.textContent = on ? 'Éditer' : 'Aperçu';
  };

  document.getElementById('btnSave').onclick = () => saveToWordPress('publish');
  const btnDraftEl = document.getElementById('btnSaveDraft');
  if (btnDraftEl) btnDraftEl.onclick = () => saveToWordPress('draft');

  document.getElementById('btnUndo').onclick = () => {
    if (historyIdx > 0) { historyIdx--; layout = JSON.parse(history[historyIdx]); selection = null; renderAll(); }
  };
  document.getElementById('btnRedo').onclick = () => {
    if (historyIdx < history.length - 1) { historyIdx++; layout = JSON.parse(history[historyIdx]); selection = null; renderAll(); }
  };

  const jsonModal = document.getElementById('jsonModal');
  const jsonTa = document.getElementById('jsonTextarea');
  document.getElementById('btnJson').onclick = () => {
    jsonTa.value = JSON.stringify(layout, null, 2);
    jsonModal.classList.add('is-open');
  };
  document.getElementById('btnCloseJson').onclick = () => jsonModal.classList.remove('is-open');
  document.getElementById('btnApplyJson').onclick = () => {
    try {
      const parsed = JSON.parse(jsonTa.value);
      if (!parsed.sections || !Array.isArray(parsed.sections)) throw new Error('Clé "sections" manquante');
      layout = parsed;
      selection = null;
      pushHistory();
      renderAll();
      jsonModal.classList.remove('is-open');
      showToast('JSON appliqué ✓');
    } catch (err) {
      showToast('JSON invalide : ' + err.message, true);
    }
  };

  if (layout.sections.length === 0) {
    const toggle = document.getElementById('rkEnabledToggle');
    if (toggle) toggle.checked = true;
  }

  renderAll();
})();
