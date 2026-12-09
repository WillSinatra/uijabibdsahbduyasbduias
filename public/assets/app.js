// Acciones declarativas (reemplazan los onclick/onsubmit en línea, que la política de seguridad CSP bloquea).
// Se escuchan en fase de captura: una confirmación cancelada frena el envío antes que cualquier otro manejador.
document.addEventListener('submit', (e) => {
  const f = e.target;
  if (f instanceof HTMLFormElement && f.dataset.confirm !== undefined && !confirm(f.dataset.confirm)) { e.preventDefault(); e.stopImmediatePropagation(); }
}, true);
document.addEventListener('click', (e) => {
  const t = e.target instanceof Element ? e.target : null; if (!t) return;
  const c = t.closest('[data-confirm]');
  if (c && c.tagName !== 'FORM' && !confirm(c.dataset.confirm)) { e.preventDefault(); e.stopImmediatePropagation(); return; }
  if (t.closest('[data-cerrar-dialog]')) t.closest('dialog')?.close();
  if (t.closest('[data-imprimir]')) print();
  if (t.closest('[data-volver]')) { e.preventDefault(); history.back(); }
  if (t.closest('[data-enviar-form-sec]')) { e.preventDefault(); t.closest('.form-wrap')?.querySelector('form.form-sec')?.requestSubmit(); }
  if (t.closest('[data-marcar-presentes]')) document.querySelectorAll('input[value=presente]').forEach((r) => { r.checked = true; });
}, true);
document.addEventListener('change', (e) => { if (e.target instanceof Element && e.target.matches('[data-envio-auto]')) e.target.form?.submit(); });
document.querySelectorAll('[data-stop-prop]').forEach((a) => a.addEventListener('click', (e) => e.stopPropagation()));
// Impresión automática de listados (?imprimir)
if (document.querySelector('[data-auto-imprimir]')) addEventListener('load', () => setTimeout(() => print(), 300));

// Botón del menú: en escritorio colapsa la barra lateral (se recuerda); en móvil la abre.
document.querySelector('.sb-toggle')?.addEventListener('click', () => {
  if (innerWidth <= 980) { document.body.classList.toggle('nav-open'); return; }
  const c = document.body.classList.toggle('sb-collapsed');
  localStorage.setItem('sb-collapsed', c ? '1' : '0');
});
// Cierra el menú móvil al tocar fuera y oculta avisos después de unos segundos.
document.addEventListener('click', (e) => {
  if (document.body.classList.contains('nav-open') && !e.target.closest('.sidebar') && !e.target.closest('.sb-toggle')) {
    document.body.classList.remove('nav-open');
  }
});
setTimeout(() => document.querySelectorAll('.flash.ok').forEach((f) => { f.style.transition = 'opacity .5s'; f.style.opacity = 0; setTimeout(() => f.remove(), 600); }), 4000);

// Diálogos: <button data-open="id">
document.addEventListener('click', (e) => {
  const o = e.target.closest('[data-open]');
  if (o) { document.querySelectorAll('details.dd[open]').forEach((d) => d.removeAttribute('open')); document.getElementById(o.dataset.open)?.showModal(); }
  const c = e.target.closest('[data-copy]');
  if (c) {
    const t = document.getElementById(c.dataset.copy);
    navigator.clipboard?.writeText(t.value).then(() => { const old = c.innerHTML; c.textContent = 'Copiado!'; setTimeout(() => (c.innerHTML = old), 1500); });
  }
  // Cierra el diálogo al tocar el fondo
  if (e.target.tagName === 'DIALOG') {
    const r = e.target.getBoundingClientRect();
    if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) e.target.close();
  }
  // Cierra menús desplegables abiertos al tocar fuera
  document.querySelectorAll('details.dd[open]').forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
});
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') document.querySelectorAll('details.dd[open]').forEach((d) => d.removeAttribute('open')); });
// Un solo menú de fila abierto a la vez
document.addEventListener('toggle', (e) => {
  if (e.target.matches?.('details.dd') && e.target.open) document.querySelectorAll('details.dd[open]').forEach((d) => { if (d !== e.target && !d.contains(e.target)) d.removeAttribute('open'); });
}, true);

// Tablas ordenables: <table class="sortable"> con <th data-sort> y <td data-v>
document.querySelectorAll('table.sortable').forEach((table) => {
  const ths = [...table.tHead.rows[0].cells];
  ths.forEach((th, i) => {
    if (!th.hasAttribute('data-sort')) return;
    th.addEventListener('click', () => {
      const dir = th.classList.contains('asc') ? 'desc' : 'asc';
      ths.forEach((t) => t.classList.remove('asc', 'desc'));
      th.classList.add(dir);
      const body = table.tBodies[0];
      const val = (r) => { const c = r.cells[i]; return c ? (c.dataset.v ?? c.textContent.trim()) : ''; };
      const rows = [...body.rows].filter((r) => r.cells.length > 1);
      rows.sort((a, b) => val(a).localeCompare(val(b), 'pt-BR', { numeric: true }) * (dir === 'asc' ? 1 : -1));
      rows.forEach((r) => body.appendChild(r));
    });
  });
});

// Búsqueda en el Cuadro lógico
const clq = document.getElementById('cl-q');
if (clq) {
  const norm = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  clq.addEventListener('input', () => {
    const q = norm(clq.value.trim()); let n = 0;
    document.querySelectorAll('.cl-table tbody tr[data-q]').forEach((r) => { const ok = !q || norm(r.dataset.q).includes(q); r.classList.toggle('hidden', !ok); if (ok) n++; });
    document.getElementById('cl-n').textContent = n;
  });
}

// Contador de caracteres en textarea con maxlength
document.querySelectorAll('textarea[data-count]').forEach((t) => {
  const c = t.parentElement.querySelector('.counter b');
  const upd = () => { c.textContent = t.value.length; c.parentElement.classList.toggle('lim', t.value.length >= t.maxLength); };
  t.addEventListener('input', upd);
});
// Selector de archivo: muestra el nombre elegido y, si el campo lo permite (data-tmp), lo sube ya como adjunto temporal
// (POST /ui/adjuntos-temporales): si el formulario vuelve con errores, el archivo no se pierde. Si la subida falla, va con el formulario.
document.querySelectorAll('.file-pick input[type=file]').forEach((inp) => {
  inp.addEventListener('change', () => {
    const pick = inp.closest('.file-pick'); const name = pick.querySelector('.file-name');
    const tmp = pick.querySelector('input[type=hidden][name^="_tmp_"]');
    if (!inp.files.length) { name.textContent = ''; return; }
    const f = inp.files[0];
    name.textContent = f.name + ' (' + (f.size / 1048576).toFixed(1) + ' MB)';
    const csrf = inp.form?.querySelector('input[name="_csrf"]')?.value;
    if (!inp.dataset.tmp || !tmp || !csrf) return;
    const fd = new FormData(); fd.append('archivo', f); fd.append('_csrf', csrf);
    name.textContent = 'Enviando ' + f.name + '…'; pick.classList.add('subiendo');
    fetch(inp.dataset.tmp, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((r) => r.json().then((d) => ({ ok: r.ok, d })))
      .then(({ ok, d }) => {
        if (!ok || !d.token) throw new Error(d.error || 'Não foi possível enviar.');
        tmp.value = d.token; inp.value = ''; inp.required = false;
        name.textContent = 'Pronto para salvar: ' + d.nombre + ' (' + d.tamano + ')';
      })
      .catch((e) => { tmp.value = ''; name.textContent = f.name + ' — ' + (e.message || 'não foi possível enviar agora: será enviado ao salvar.'); })
      .finally(() => pick.classList.remove('subiendo'));
  });
});
// Búsqueda de listados: se envía sola al dejar de escribir
document.querySelectorAll('form[data-autosubmit]').forEach((f) => {
  const inp = f.querySelector('input[type=search]'); let t;
  inp.addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => f.submit(), 450); });
  if (inp.autofocus) { const v = inp.value; inp.value = ''; inp.value = v; inp.focus(); }
});

// Calendario: fuentes visibles (se recuerdan en este navegador)
(() => {
  const checks = [...document.querySelectorAll('[data-src-check]')];
  if (!checks.length) return;
  const all = checks.map((c) => c.dataset.srcCheck);
  let off = new Set(JSON.parse(localStorage.getItem('cal-off') || '[]').filter((k) => all.includes(k)));
  const apply = () => {
    localStorage.setItem('cal-off', JSON.stringify([...off]));
    checks.forEach((c) => (c.checked = !off.has(c.dataset.srcCheck)));
    document.querySelectorAll('[data-toggle-src]').forEach((b) => b.classList.toggle('off', off.has(b.dataset.toggleSrc)));
    document.querySelectorAll('.mev[data-src], .ag-row[data-src]').forEach((el) => el.classList.toggle('src-hidden', off.has(el.dataset.src)));
    document.querySelectorAll('.ag-day').forEach((d) => d.classList.toggle('all-hidden', !d.querySelector('.ag-row:not(.src-hidden)')));
    const empty = document.querySelector('[data-src-empty]');
    if (empty) empty.hidden = !!document.querySelector('.ag-row:not(.src-hidden)') || !document.querySelector('.ag-row');
    const on = all.length - off.size;
    document.querySelector('[data-src-count]').textContent = on + ' de ' + all.length;
    const names = checks.filter((c) => !off.has(c.dataset.srcCheck)).map((c) => c.parentElement.textContent.trim());
    document.querySelector('[data-src-label]').textContent = on === all.length ? 'Todas as fontes' : on === 0 ? 'Nenhuma fonte selecionada' : 'Mostrando: ' + names.join(', ');
  };
  checks.forEach((c) => c.addEventListener('change', () => { c.checked ? off.delete(c.dataset.srcCheck) : off.add(c.dataset.srcCheck); apply(); }));
  document.querySelectorAll('[data-toggle-src]').forEach((b) => b.addEventListener('click', () => { const k = b.dataset.toggleSrc; off.has(k) ? off.delete(k) : off.add(k); apply(); }));
  document.querySelector('[data-src-all]').addEventListener('click', () => { off.clear(); apply(); });
  document.querySelector('[data-src-none]').addEventListener('click', () => { off = new Set(all); apply(); });
  apply();
})();
// ===== v1.4 =====
// Mostrar u ocultar contraseña
(() => {
  const OFF = '<path d="M9.9 4.2A10 10 0 0 1 12 4c6.5 0 10 8 10 8a17 17 0 0 1-2.2 3.2M6.6 6.6A17 17 0 0 0 2 12s3.5 8 10 8a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2M2 2l20 20"/>';
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-eye]'); if (!b) return;
    const inp = b.parentElement.querySelector('input'); const svg = b.querySelector('svg');
    if (!b.dataset.on) b.dataset.on = svg.innerHTML;
    const show = inp.type === 'password'; inp.type = show ? 'text' : 'password';
    svg.innerHTML = show ? OFF : b.dataset.on; b.setAttribute('aria-pressed', show);
  });
})();

// Requisitos de clave en vivo: <ul data-pw-rules="id-input"> y <ul data-pw-match="id1 id2">; habilita [data-pw-submit]
(() => {
  const rules = document.querySelector('[data-pw-rules]'); if (!rules) return;
  const nueva = document.getElementById(rules.dataset.pwRules);
  const matchUl = document.querySelector('[data-pw-match]');
  const [a, b] = matchUl ? matchUl.dataset.pwMatch.split(' ').map((id) => document.getElementById(id)) : [null, null];
  const bytes = (v) => new TextEncoder().encode(v).length; // bcrypt usa sólo los primeros 72 bytes
  const tests = { len: (v) => [...v].length >= 12, max: (v) => v !== '' && bytes(v) <= 72, up: (v) => /\p{Lu}/u.test(v), low: (v) => /\p{Ll}/u.test(v), num: (v) => /\d/.test(v), sym: (v) => /[^\p{L}\d\s]/u.test(v) };
  const upd = () => {
    const v = nueva.value; let ok = true;
    rules.querySelectorAll('li[data-r]').forEach((li) => { const r = tests[li.dataset.r](v); li.classList.toggle('ok', r); ok = ok && r; });
    if (matchUl) { const m = b.value !== '' && a.value === b.value; const li = matchUl.querySelector('li'); li.classList.toggle('ok', m); li.classList.toggle('bad', b.value !== '' && !m); ok = ok && m; }
    document.querySelectorAll('[data-pw-submit]').forEach((s) => { s.disabled = !ok; });
  };
  [nueva, a, b].forEach((i) => i?.addEventListener('input', upd)); upd();
})();

// Selector de color: sincroniza <input type=color data-color-for="campo"> con el texto
document.querySelectorAll('[data-color-for]').forEach((c) => {
  const t = c.parentElement.querySelector('input[name="' + c.dataset.colorFor + '"]'); if (!t) return;
  c.addEventListener('input', () => { t.value = c.value; });
  t.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(t.value)) c.value = t.value; });
});

// Subir archivo apenas se elige (foto de perfil)
document.querySelectorAll('input[data-autosubmit-file]').forEach((i) => i.addEventListener('change', () => { if (i.files.length) i.form.submit(); }));

// Diálogos que se abren solos (clave temporal recién generada)
document.querySelectorAll('dialog[data-autoopen]').forEach((d) => d.showModal());

// Permisos: activar Editar activa Ver; desactivar Ver desactiva Editar
document.addEventListener('change', (e) => {
  const t = e.target, tr = t.closest?.('tr'); if (!tr) return;
  if (t.matches('[data-editar]') && t.checked) { const v = tr.querySelector('[data-ver]'); if (v) v.checked = true; }
  if (t.matches('[data-ver]') && !t.checked) { const ed = tr.querySelector('[data-editar]'); if (ed) ed.checked = false; }
});

// Índice lateral: resalta la sección visible
(() => {
  const toc = document.querySelector('.toc'); if (!toc || !('IntersectionObserver' in window)) return;
  const links = [...toc.querySelectorAll('a[href^="#"]')];
  const secs = links.map((a) => document.getElementById(decodeURIComponent(a.hash.slice(1)))).filter(Boolean);
  const vis = new Set();
  const mark = () => {
    const cur = secs.find((s) => vis.has(s)) || null;
    links.forEach((a) => a.classList.toggle('on', !!cur && a.hash === '#' + cur.id));
  };
  const io = new IntersectionObserver((ents) => { ents.forEach((en) => en.isIntersecting ? vis.add(en.target) : vis.delete(en.target)); mark(); }, { rootMargin: '-80px 0px -55% 0px' });
  secs.forEach((s) => io.observe(s));
})();

// Buscador de la guía de uso
(() => {
  const q = document.getElementById('guia-q'), box = document.getElementById('guia-res'), src = document.getElementById('guia-idx');
  if (!q || !box || !src) return;
  const idx = JSON.parse(src.textContent);
  const norm = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const hl = (s, w) => { let out = esc(s); w.forEach((x) => { if (!x) return; const n = norm(out); let i = n.indexOf(x); if (i >= 0) out = out.slice(0, i) + '<mark>' + out.slice(i, i + x.length) + '</mark>' + out.slice(i + x.length); }); return out; };
  const snip = (txt, w) => { const n = norm(txt); const i = Math.max(0, n.indexOf(w[0]) - 50); return (i > 0 ? '…' : '') + txt.slice(i, i + 150) + (txt.length > i + 150 ? '…' : ''); };
  q.addEventListener('input', () => {
    const v = norm(q.value.trim());
    if (v.length < 3) { box.hidden = true; box.innerHTML = ''; return; }
    const w = v.split(/\s+/);
    const res = idx.map((it) => {
      const hay = norm(it.t + ' ' + it.h + ' ' + it.x);
      if (!w.every((x) => hay.includes(x))) return null;
      const score = w.reduce((s, x) => s + (norm(it.t).includes(x) ? 3 : 0) + (norm(it.h).includes(x) ? 2 : 0), 0);
      return [score, it];
    }).filter(Boolean).sort((a, b) => b[0] - a[0]).slice(0, 12);
    box.hidden = false;
    box.innerHTML = res.length ? res.map(([, it]) => '<a href="' + esc(it.u) + '"><b>' + hl(it.h || it.t, w) + '</b><small>' + esc(it.s + ' › ' + it.t) + '</small><small>' + hl(snip(it.x, w), w) + '</small></a>').join('')
      : '<div class="none">Não encontramos temas para «' + esc(q.value.trim()) + '».</div>';
  });
})();

// ===== v1.6 =====
const msNorm = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
// Navegación con teclado en una lista desplegable: devuelve la opción activa nueva.
const popMove = (opts, cur, d) => {
  const vis = opts.filter((o) => !o.hidden);
  if (!vis.length) return null;
  let i = vis.indexOf(cur) + d;
  if (i < 0) i = vis.length - 1; if (i >= vis.length) i = 0;
  opts.forEach((o) => o.classList.remove('act'));
  vis[i].classList.add('act'); vis[i].scrollIntoView({ block: 'nearest' });
  return vis[i];
};

// Selector de un Hermano con buscador: <select data-combo data-ph="…">
const initCombo = (sel) => {
  const wrap = document.createElement('div'); wrap.className = 'combo';
  const inp = document.createElement('input');
  inp.type = 'text'; inp.className = 'combo-q'; inp.placeholder = sel.dataset.ph || 'Buscar…'; inp.autocomplete = 'off';
  inp.setAttribute('role', 'combobox'); inp.setAttribute('aria-expanded', 'false');
  if (sel.id) { inp.id = sel.id; sel.removeAttribute('id'); }
  const pop = document.createElement('div'); pop.className = 'ms-pop'; pop.hidden = true;
  const mkOpt = (o) => { const d = document.createElement('div'); d.className = 'combo-opt'; d.textContent = o.text; d.dataset.v = o.value; d.dataset.q = msNorm(o.text); return d; };
  const opts = [...sel.options].filter((o) => o.value !== '').map(mkOpt);
  const none = document.createElement('div'); none.className = 'ms-none muted small'; none.textContent = sel.dataset.none || 'Nenhuma correspondência.'; none.hidden = true;
  pop.append(...opts, none);
  // Selector histórico: suma a la lista los Hermanos dados de baja o en Oriente Eterno (para registros históricos).
  let hist = null; let showHist = false;
  if (sel.dataset.historico) {
    hist = document.createElement('label'); hist.className = 'combo-hist small';
    hist.innerHTML = '<input type="checkbox"> Incluir baixas e O∴E∴';
    pop.append(hist);
    const cb = hist.querySelector('input');
    hist.addEventListener('mousedown', (e) => { e.preventDefault(); cb.checked = !cb.checked; cb.dispatchEvent(new Event('change')); });
    cb.addEventListener('click', (e) => e.preventDefault());
    cb.addEventListener('change', async () => {
      showHist = cb.checked;
      if (showHist && !hist.dataset.loaded) {
        hist.dataset.loaded = '1'; hist.classList.add('loading');
        try {
          const r = await fetch(sel.dataset.historico + '?solo=historicos', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
          const j = await r.json();
          (j.items || []).forEach((it) => {
            if ([...sel.options].some((o) => o.value === String(it.id))) return;
            const o = new Option(it.texto, it.id); sel.add(o);
            const d = mkOpt(o); d.dataset.h = '1'; d.classList.add('hist'); opts.push(d); pop.insertBefore(d, none);
          });
        } catch (e) { hist.dataset.loaded = ''; cb.checked = false; showHist = false; }
        hist.classList.remove('loading');
      }
      filter(); inp.focus();
    });
  }
  sel.parentNode.insertBefore(wrap, sel);
  wrap.append(inp, sel, pop);
  wrap.insertAdjacentHTML('beforeend', '<svg class="ico ms-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m7 15 5 5 5-5M7 9l5-5 5 5"/></svg>');
  sel.classList.add('vh'); sel.tabIndex = -1;
  const label = () => (sel.selectedIndex > 0 || sel.value ? sel.options[sel.selectedIndex].text : '');
  inp.value = sel.value ? label() : '';
  let act = null;
  const filter = () => {
    const q = msNorm(inp.value.trim()); const all = q === '' || inp.value === label();
    let n = 0; opts.forEach((o) => { o.hidden = (o.dataset.h && !showHist && o.dataset.v !== sel.value) || !(all || o.dataset.q.includes(q)); if (!o.hidden) n++; o.classList.toggle('on', o.dataset.v === sel.value); });
    none.hidden = n > 0;
  };
  const open = () => { filter(); pop.hidden = false; inp.setAttribute('aria-expanded', 'true'); };
  const close = () => { pop.hidden = true; inp.setAttribute('aria-expanded', 'false'); opts.forEach((o) => o.classList.remove('act')); act = null; };
  const pick = (o) => {
    sel.value = o ? o.dataset.v : ''; inp.value = o ? o.textContent : '';
    sel.dispatchEvent(new Event('change', { bubbles: true })); close();
  };
  inp.addEventListener('focus', open);
  inp.addEventListener('click', open);
  inp.addEventListener('input', () => { open(); act = null; if (inp.value.trim() === '' && sel.value) pick(null); });
  inp.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (pop.hidden) open(); act = popMove(opts, act, e.key === 'ArrowDown' ? 1 : -1); }
    else if (e.key === 'Enter' && !pop.hidden) { e.preventDefault(); const vis = opts.filter((o) => !o.hidden); if (act || vis.length === 1) pick(act || vis[0]); }
    else if (e.key === 'Escape') close();
  });
  inp.addEventListener('blur', () => setTimeout(() => { if (!wrap.contains(document.activeElement)) { close(); inp.value = label(); } }, 120));
  pop.addEventListener('mousedown', (e) => { const o = e.target.closest('.combo-opt'); if (o) { e.preventDefault(); pick(o); } });
  wrap.querySelector('.ms-chev').addEventListener('mousedown', (e) => { e.preventDefault(); if (pop.hidden) inp.focus(); else close(); });
  sel.addEventListener('change', () => { if (document.activeElement !== inp) inp.value = label(); });
};
document.querySelectorAll('select[data-combo]').forEach(initCombo);

// Selector de varios Hermanos: [data-ms] con atajos por grupo, buscador y casillas.
document.querySelectorAll('[data-ms]').forEach((ms) => {
  const q = ms.querySelector('.ms-q'), pop = ms.querySelector('.ms-pop'), none = ms.querySelector('.ms-none');
  const opts = [...ms.querySelectorAll('.ms-opt')], chips = ms.querySelector('.ms-chips'), req = ms.querySelector('.ms-req');
  const box = ms.querySelector('.ms-box'), clear = ms.querySelector('[data-ms-clear]');
  const gBtns = [...ms.querySelectorAll('[data-ms-g]')];
  const cb = (o) => o.querySelector('input');
  const inG = (o, g) => o.dataset.g.split(' ').includes(g);
  const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  let act = null;
  const sync = () => {
    const on = opts.filter((o) => cb(o).checked); const n = on.length;
    gBtns.forEach((b) => {
      const g = opts.filter((o) => inG(o, b.dataset.msG)); const k = g.filter((o) => cb(o).checked).length;
      b.querySelector('b').textContent = k; b.classList.toggle('on', g.length > 0 && k === g.length);
    });
    clear.disabled = n === 0;
    ms.querySelector('.ms-count').textContent = n ? n + (n === 1 ? ' Irmão selecionado.' : ' Irmãos selecionados.') : (ms.dataset.empty || 'Nenhum Irmão selecionado.');
    chips.innerHTML = on.map((o) => '<span class="ms-chip">' + esc(o.querySelector('span').textContent) + '<button type="button" data-ms-rm="' + cb(o).value + '" aria-label="Remover">×</button></span>').join('');
    const min = +(ms.dataset.min || 1);
    req.value = n >= min ? String(n) : '';
    ms.dispatchEvent(new Event('change', { bubbles: true }));
  };
  const filter = () => {
    const t = msNorm(q.value.trim()); let n = 0;
    opts.forEach((o) => { o.hidden = t !== '' && !msNorm(o.dataset.q).includes(t); if (!o.hidden) n++; });
    none.hidden = n > 0;
  };
  const open = () => { filter(); pop.hidden = false; q.setAttribute('aria-expanded', 'true'); };
  const close = () => { pop.hidden = true; q.setAttribute('aria-expanded', 'false'); opts.forEach((o) => o.classList.remove('act')); act = null; };
  gBtns.forEach((b) => b.addEventListener('click', () => {
    const g = opts.filter((o) => inG(o, b.dataset.msG)); const all = g.every((o) => cb(o).checked);
    g.forEach((o) => { cb(o).checked = !all; }); sync();
  }));
  clear.addEventListener('click', () => { opts.forEach((o) => { cb(o).checked = false; }); sync(); });
  opts.forEach((o) => cb(o).addEventListener('change', (e) => { e.stopPropagation(); sync(); q.focus(); }));
  chips.addEventListener('click', (e) => {
    const b = e.target.closest('[data-ms-rm]'); if (!b) return;
    const o = opts.find((x) => cb(x).value === b.dataset.msRm); if (o) { cb(o).checked = false; sync(); }
  });
  q.addEventListener('focus', open);
  q.addEventListener('click', open);
  q.addEventListener('input', () => { open(); act = null; });
  q.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (pop.hidden) open(); act = popMove(opts, act, e.key === 'ArrowDown' ? 1 : -1); }
    else if (e.key === 'Enter') { e.preventDefault(); const vis = opts.filter((o) => !o.hidden); const o = act || (vis.length === 1 ? vis[0] : null); if (o) { cb(o).checked = !cb(o).checked; sync(); } }
    else if (e.key === 'Escape') close();
  });
  box.querySelector('.ms-chev').addEventListener('mousedown', (e) => { e.preventDefault(); if (pop.hidden) q.focus(); else close(); });
  pop.addEventListener('mousedown', (e) => e.preventDefault()); // el foco queda en el buscador
  ms.addEventListener('ms-sync', sync);
  box.addEventListener('focusout', (e) => { if (!box.contains(e.relatedTarget)) close(); });
  sync();
});

// Filas de resultados de una elección: agregar y quitar cargos.
document.querySelectorAll('[data-res]').forEach((box) => {
  const rowsEl = box.querySelector('.res-rows'), tpl = box.querySelector('template');
  const changed = () => box.dispatchEvent(new Event('change', { bubbles: true }));
  box.querySelector('[data-res-add]').addEventListener('click', () => {
    const frag = tpl.content.cloneNode(true); const row = frag.querySelector('.res-row');
    const used = [...rowsEl.querySelectorAll('select[name="res_cargo[]"]')].map((s) => s.value);
    const cs = row.querySelector('select[name="res_cargo[]"]'); const free = [...cs.options].find((o) => !used.includes(o.value));
    if (free) cs.value = free.value;
    rowsEl.appendChild(frag);
    row.querySelectorAll('select[data-combo]').forEach(initCombo);
    changed();
  });
  box.addEventListener('click', (e) => { const b = e.target.closest('[data-res-rm]'); if (b) { b.closest('.res-row').remove(); changed(); } });
});

// Formularios con data-lock: los botones de guardar se habilitan cuando los obligatorios están completos.
document.querySelectorAll('form[data-lock]').forEach((f) => {
  const btns = [...f.querySelectorAll('.form-actions button:not([type=button])')];
  const upd = () => { const ok = f.checkValidity(); btns.forEach((b) => { b.disabled = !ok; }); };
  f.addEventListener('input', upd); f.addEventListener('change', upd); upd();
});

// ===== v1.9: cambios sin guardar =====
// form[data-guard]: si hay cambios y se intenta salir, pide confirmar («Descartar cambios»).
// El borrador se guarda en el servidor (POST /borrador) mientras se escribe y se ofrece restaurarlo al volver.
(() => {
  const f = document.querySelector('form[data-guard]'); if (!f) return;
  const csrf = f.querySelector('[name=_csrf]')?.value || '';
  const key = f.dataset.draftKey;
  const back = f.querySelector('[data-guard-back]');
  const backTxt = back ? back.textContent : '';
  const skip = (el) => !el.name || el.name === '_csrf' || el.type === 'file' || el.type === 'submit' || el.type === 'button' || el.classList.contains('vh') && el.classList.contains('ms-req');
  const snap = () => {
    const d = {};
    [...f.elements].forEach((el) => {
      if (skip(el)) return;
      const multi = el.name.endsWith('[]');
      let v;
      if (el.type === 'checkbox' || el.type === 'radio') { if (!el.checked) { if (multi) d[el.name] = d[el.name] || []; return; } v = el.value; }
      else v = el.value;
      if (multi) (d[el.name] = d[el.name] || []).push(v); else d[el.name] = v;
    });
    return d;
  };
  const initial = JSON.stringify(snap());
  let dirty = false, leaving = false, timer = null;
  const post = (body) => fetch(f.dataset.draftUrl, {
    method: 'POST', credentials: 'same-origin', keepalive: true, body: new URLSearchParams({ _csrf: csrf, clave: key, ...body }),
  }).catch(() => {});
  const save = () => { if (dirty && key && f.dataset.draftUrl) post({ accion: 'guardar', datos: JSON.stringify(snap()) }); };
  const discard = () => key && f.dataset.draftUrl ? post({ accion: 'descartar' }) : Promise.resolve();
  const check = () => {
    dirty = JSON.stringify(snap()) !== initial;
    if (back) back.textContent = dirty ? 'Cancelar alterações e voltar' : backTxt;
    clearTimeout(timer); timer = setTimeout(() => (dirty ? save() : discard()), 1200);
  };
  f.addEventListener('input', check); f.addEventListener('change', check);
  f.addEventListener('submit', () => { leaving = true; clearTimeout(timer); });

  // Diálogo de confirmación
  const dlg = document.createElement('dialog'); dlg.className = 'dlg dlg-sm';
  dlg.innerHTML = '<h3>Descartar alterações</h3><p class="muted">Você tem alterações não salvas. Se sair, elas serão descartadas.</p>'
    + '<div class="dlg-actions"><button type="button" class="btn ghost" data-g-stay>Continuar editando</button><button type="button" class="btn danger" data-g-go>Descartar alterações</button></div>';
  document.body.appendChild(dlg);
  let target = null;
  dlg.querySelector('[data-g-stay]').addEventListener('click', () => dlg.close());
  dlg.querySelector('[data-g-go]').addEventListener('click', async () => {
    leaving = true; clearTimeout(timer); await discard(); dlg.close();
    if (typeof target === 'function') target(); else if (target) location.href = target;
  });
  const ask = (t) => { target = t; dlg.showModal(); };
  document.addEventListener('click', (e) => {
    if (!dirty || leaving) return;
    const a = e.target.closest('a[href]');
    if (!a || a.target === '_blank' || a.hasAttribute('download') || e.ctrlKey || e.metaKey || e.shiftKey) return;
    const h = a.getAttribute('href'); if (!h || h.startsWith('#') || h.startsWith('javascript:')) return;
    e.preventDefault(); ask(a.href);
  }, true);
  // Otros formularios de la página (ej. cerrar sesión) también avisan.
  document.addEventListener('submit', (e) => {
    if (!dirty || leaving || e.target === f || e.target.method === 'dialog') return;
    e.preventDefault(); const other = e.target; ask(() => other.submit());
  }, true);
  window.addEventListener('beforeunload', (e) => { if (dirty && !leaving) { save(); e.preventDefault(); e.returnValue = ''; } });

  // Borrador guardado en el servidor: ofrecer restaurarlo.
  if (f.dataset.draft) {
    let d = null; try { d = JSON.parse(f.dataset.draft); } catch (_) {}
    if (d) {
      const bar = document.createElement('div'); bar.className = 'flash info draft-bar';
      bar.innerHTML = '<span>Você tem um rascunho não salvo deste formulário (' + (f.dataset.draftFecha || '') + ').</span>'
        + '<span class="draft-acts"><button type="button" class="btn sm ghost" data-d-no>Descartar</button><button type="button" class="btn sm" data-d-yes>Restaurar</button></span>';
      f.parentNode.insertBefore(bar, f);
      bar.querySelector('[data-d-no]').addEventListener('click', () => { discard(); bar.remove(); });
      bar.querySelector('[data-d-yes]').addEventListener('click', () => {
        const idx = {};
        [...f.elements].forEach((el) => {
          if (skip(el) || !(el.name in d)) return;
          const v = d[el.name];
          if (el.type === 'checkbox' || el.type === 'radio') el.checked = Array.isArray(v) ? v.includes(el.value) : v === el.value;
          else if (Array.isArray(v)) { const i = idx[el.name] = (idx[el.name] ?? -1) + 1; if (i < v.length) el.value = v[i]; }
          else el.value = v;
          if (el.tagName === 'SELECT') el.dispatchEvent(new Event('change', { bubbles: true }));
        });
        f.querySelectorAll('[data-ms]').forEach((ms) => ms.dispatchEvent(new Event('ms-sync')));
        f.querySelectorAll('textarea[maxlength]').forEach((t) => t.dispatchEvent(new Event('input', { bubbles: true })));
        bar.remove(); check();
      });
    }
  }
})();

// ===== v2.0: paneles de la barra superior =====
document.querySelectorAll('.tpop-x').forEach((b) => b.addEventListener('click', () => b.closest('details').removeAttribute('open')));
// ===== v2.5: campana por AJAX =====
// Al abrirla se marcan como vistas (se apaga el número; las no leídas siguen resaltadas). «Quitar» la descarta.
// El contador se refresca al volver a la pestaña y cada 30 segundos mientras la pestaña está visible (v2.7).
(() => {
  const pop = document.querySelector('#pop-notif[data-contador]'); if (!pop) return;
  const post = (u) => fetch(u, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new URLSearchParams({ _csrf: pop.dataset.csrf }) })
    .then((r) => (r.ok ? r.json() : null)).catch(() => null);
  const pinta = (d) => {
    if (!d) return;
    const sum = pop.querySelector('summary'); sum.querySelector('.pill')?.remove();
    if (d.no_vistas) sum.insertAdjacentHTML('beforeend', '<b class="pill">' + d.no_vistas + '</b>');
  };
  let ultima = null;
  const contar = () => fetch(pop.dataset.contador, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : null)).then((d) => {
    if (!d) return;
    // Si llegó algo nuevo mientras la página estaba abierta, el número lo muestra; la lista se ve al recargar o en «Ver notificaciones».
    if (ultima !== null && d.ultima > ultima) pop.querySelector('.tpop-foot a')?.classList.add('nuevo');
    ultima = d.ultima; pinta(d);
  }).catch(() => {});
  pop.addEventListener('toggle', () => { if (pop.open && pop.querySelector('summary .pill')) post(pop.dataset.visto).then(pinta); });
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') contar(); });
  window.addEventListener('focus', contar);
  acaciaCada30(contar);
  document.addEventListener('click', (e) => {
    const x = e.target.closest('[data-notif-x]'); if (!x || !pop.contains(x)) return;
    e.preventDefault(); e.stopPropagation();
    const it = x.closest('.tpop-item'), body = it.parentElement;
    post(pop.dataset.descartar + x.dataset.notifX).then(pinta);
    it.remove();
    if (!body.querySelector('.tpop-item')) body.innerHTML = '<p class="tpop-empty">Não há notificações.</p>';
  });
})();
// ===== v2.5: panel de la Mesa de ayuda (GET /mesa-de-ayuda/actividad/navbar) =====
(() => {
  const pop = document.querySelector('#pop-ayuda[data-actividad]'); if (!pop) return;
  const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  pop.addEventListener('toggle', () => {
    if (!pop.open) return;
    fetch(pop.dataset.actividad, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : null)).then((d) => {
      if (!d) return;
      pop.querySelector('.tpop-body').innerHTML = d.items.length ? d.items.map((t) => '<a class="tpop-item' + (t.sin_leer ? ' unread' : '') + '" href="' + esc(t.url) + '"><strong>' + esc(t.asunto)
        + '</strong><span>' + esc(t.referencia) + ' · ' + esc(t.evento) + '</span><small>' + esc(t.hace) + '</small></a>').join('') : '<p class="tpop-empty">Não há novidades.</p>';
      const sum = pop.querySelector('summary'); sum.querySelector('.pill')?.remove();
      if (d.sin_leer) sum.insertAdjacentHTML('beforeend', '<b class="pill">' + d.sin_leer + '</b>');
    }).catch(() => {});
  });
})();
// Tema: claro, oscuro o según el sistema
(() => {
  const btns = document.querySelectorAll('[data-theme-set]');
  const mq = matchMedia('(prefers-color-scheme: light)');
  const apply = () => {
    const t = localStorage.getItem('theme') || 'system';
    document.documentElement.dataset.theme = t === 'light' || (t === 'system' && mq.matches) ? 'light' : 'dark';
    btns.forEach((b) => { b.classList.toggle('on', b.dataset.themeSet === t); b.setAttribute('aria-pressed', b.dataset.themeSet === t); });
  };
  btns.forEach((b) => b.addEventListener('click', () => { localStorage.setItem('theme', b.dataset.themeSet); apply(); }));
  // Botón de la barra superior: alterna claro/oscuro y recuerda la elección.
  document.querySelectorAll('[data-theme-toggle]').forEach((b) => b.addEventListener('click', () => {
    localStorage.setItem('theme', document.documentElement.dataset.theme === 'light' ? 'dark' : 'light'); apply();
  }));
  mq.addEventListener?.('change', apply);
  apply();
})();

// Pestañas: indicador que se desliza hasta la pestaña activa (y hacia la que se toca).
(() => {
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  document.querySelectorAll('.tabs, .ptabs, .seg-tabs').forEach((bar) => {
    const links = [...bar.querySelectorAll(':scope > a')];
    const cur = links.find((a) => a.classList.contains('active') || a.classList.contains('on'));
    if (!cur || links.length < 2) return;
    const ind = document.createElement('span'); ind.className = 'tab-ind'; ind.setAttribute('aria-hidden', 'true');
    bar.prepend(ind); bar.classList.add('has-ind');
    const place = (a, anim) => {
      ind.style.transition = anim && !reduce ? '' : 'none';
      ind.style.width = a.offsetWidth + 'px';
      ind.style.transform = 'translateX(' + a.offsetLeft + 'px)';
    };
    const key = 'tab-ind:' + links.map((a) => a.getAttribute('href')).join('|');
    const prev = links[+sessionStorage.getItem(key)];
    sessionStorage.removeItem(key);
    if (prev && prev !== cur) { place(prev, false); requestAnimationFrame(() => requestAnimationFrame(() => place(cur, true))); }
    else place(cur, false);
    links.forEach((a) => a.addEventListener('click', (e) => {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      sessionStorage.setItem(key, links.indexOf(cur));
      place(a, true);
    }));
    addEventListener('resize', () => place(cur, false));
  });
})();

// Botones con estado de carga al enviar formularios POST.
(() => {
  document.addEventListener('submit', (e) => {
    const f = e.target;
    if ((f.method || '').toLowerCase() !== 'post' || f.target === '_blank') return;
    setTimeout(() => {
      if (e.defaultPrevented) return;
      const b = e.submitter?.classList.contains('btn') ? e.submitter : f.querySelector('button.btn:not([type=button]):not([disabled])');
      if (!b) return;
      b.classList.add('is-loading'); b.setAttribute('aria-busy', 'true');
      setTimeout(() => { b.classList.remove('is-loading'); b.removeAttribute('aria-busy'); }, 10000);
    }, 0);
  });
  addEventListener('pageshow', () => document.querySelectorAll('.btn.is-loading').forEach((b) => { b.classList.remove('is-loading'); b.removeAttribute('aria-busy'); }));
})();
// Nueva conversación: habilita el botón al elegir un Hermano
(() => {
  const sel = document.querySelector('#dlg-conv select'); const go = document.querySelector('[data-conv-go]');
  if (!sel || !go) return;
  const upd = () => { go.disabled = !sel.value; }; sel.addEventListener('change', upd); upd();
})();
// Chat: abre al final y Enter envía (Shift+Enter, salto de línea)
document.querySelectorAll('[data-scroll-end]').forEach((l) => { l.scrollTop = l.scrollHeight; });
document.querySelectorAll('textarea[data-enter-send]').forEach((t) => t.addEventListener('keydown', (e) => {
  if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); if (t.value.trim()) t.form.requestSubmit(); }
}));
// Formularios que habilitan su botón recién al cambiar algo (Mis Logias)
document.querySelectorAll('form[data-dirty-enable]').forEach((f) => {
  const b = f.querySelector('button'), snap = () => new URLSearchParams(new FormData(f)).toString(), ini = snap();
  f.addEventListener('change', () => { b.disabled = snap() === ini; });
});

// ===== v2.2: panel de Mensajería con las últimas conversaciones (GET /mensajeria/recientes) =====
(() => {
  const pop = document.querySelector('#pop-msg[data-recientes]'); if (!pop) return;
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const pill = (n) => (n ? ' <b class="pill">' + n + '</b>' : '');
  const load = () => fetch(pop.dataset.recientes, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then((r) => (r.ok ? r.json() : null)).then((d) => {
      if (!d) return;
      const body = pop.querySelector('.tpop-body');
      body.innerHTML = d.items.length ? d.items.map((c) => '<a class="tpop-item' + (c.no_leidos ? ' unread' : '') + '" href="' + esc(c.url) + '"><strong>' + esc(c.nombre) + pill(c.no_leidos)
        + '</strong><span>' + esc(c.texto) + '</span><small>' + esc(c.hace) + '</small></a>').join('') : '<p class="tpop-empty">Não há conversas.</p>';
      const sum = pop.querySelector('summary'); sum.querySelector('.pill')?.remove();
      if (d.no_leidos) sum.insertAdjacentHTML('beforeend', '<b class="pill">' + d.no_leidos + '</b>');
    }).catch(() => {});
  pop.addEventListener('toggle', () => { if (pop.open) load(); });
  // v2.7: también cada 30 segundos con la pestaña visible (si el panel está abierto, no se toca lo que se está leyendo).
  acaciaCada30(() => { if (!pop.open) return load(); });
})();


/* v2.3 (Fase 2): firma dibujada y visor de fotos de los álbumes */
document.querySelectorAll('form[data-firma]').forEach((form) => {
  const cv = form.querySelector('canvas.firma-pad'); const ctx = cv.getContext('2d'); let drawing = false; let dirty = false; let last = null;
  const pos = (e) => { const r = cv.getBoundingClientRect(); return [(e.clientX - r.left) * cv.width / r.width, (e.clientY - r.top) * cv.height / r.height]; };
  ctx.lineWidth = 2.6; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111827';
  cv.addEventListener('pointerdown', (e) => { drawing = true; last = pos(e); cv.setPointerCapture(e.pointerId); e.preventDefault(); });
  cv.addEventListener('pointermove', (e) => { if (!drawing) return; const p = pos(e); ctx.beginPath(); ctx.moveTo(...last); ctx.lineTo(...p); ctx.stroke(); last = p; dirty = true; });
  ['pointerup', 'pointercancel', 'pointerleave'].forEach((t) => cv.addEventListener(t, () => { drawing = false; }));
  form.querySelector('[data-firma-limpiar]').addEventListener('click', () => { ctx.clearRect(0, 0, cv.width, cv.height); dirty = false; });
  form.addEventListener('submit', (e) => {
    if (!dirty) { e.preventDefault(); alert('Desenhe a assinatura antes de salvar.'); return; }
    form.querySelector('input[name="dibujo"]').value = cv.toDataURL('image/png');
  });
});
(() => {
  const lb = document.getElementById('lightbox'); if (!lb) return;
  const items = [...document.querySelectorAll('a[data-lightbox]')]; let i = 0;
  const img = lb.querySelector('img'); const cap = lb.querySelector('figcaption');
  const show = (n) => { i = (n + items.length) % items.length; img.src = items[i].href; img.alt = items[i].dataset.cap || ''; cap.textContent = items[i].dataset.cap || ''; };
  items.forEach((a, n) => a.addEventListener('click', (e) => { e.preventDefault(); show(n); lb.showModal(); }));
  lb.querySelector('.lb-close').addEventListener('click', () => lb.close());
  lb.querySelector('.lb-prev').addEventListener('click', () => show(i - 1));
  lb.querySelector('.lb-next').addEventListener('click', () => show(i + 1));
  lb.addEventListener('click', (e) => { if (e.target === lb) lb.close(); });
  lb.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') show(i - 1); if (e.key === 'ArrowRight') show(i + 1); });
})();

/* v2.5 (Fase 3): plantillas de correo (insertar variables y vista previa) y combos de provincia → partido → localidad */
(() => {
  const f = document.getElementById('f-plant'); if (!f) return;
  const ej = JSON.parse(document.getElementById('plant-ej')?.textContent || '{}');
  const as = f.querySelector('[name=asunto]'), cu = f.querySelector('[name=cuerpo]');
  const pa = document.querySelector('[data-prev-asunto]'), pc = document.querySelector('[data-prev-cuerpo]');
  const ren = (t) => t.replace(/\{([a-z_]+)\}/g, (m, k) => (k in ej ? ej[k] : m));
  const upd = () => { if (pa) pa.textContent = ren(as.value); if (pc) pc.textContent = ren(cu.value); };
  [as, cu].forEach((el) => el?.addEventListener('input', upd));
  let last = cu; [as, cu].forEach((el) => el?.addEventListener('focus', () => { last = el; }));
  document.querySelectorAll('[data-insertar]').forEach((b) => b.addEventListener('click', () => {
    if (!last || last.disabled) return;
    const s = last.selectionStart ?? last.value.length, e = last.selectionEnd ?? s;
    last.value = last.value.slice(0, s) + b.dataset.insertar + last.value.slice(e);
    last.focus(); last.selectionStart = last.selectionEnd = s + b.dataset.insertar.length; upd();
  }));
})();
(() => {
  const mapa = JSON.parse(document.getElementById('geo-prov')?.textContent || 'null'); if (!mapa) return;
  const base = document.getElementById('geo-prov').dataset.base;
  document.querySelectorAll('select[name=provincia]').forEach((prov) => {
    const form = prov.form; if (!form) return;
    const pais = form.querySelector('[name=pais]'), part = form.querySelector('input[name=partido]'), loc = form.querySelector('input[name=localidad]');
    if (!part || !loc) return;
    // Sugerencias con <datalist>: el valor sigue siendo texto libre, así se conservan los domicilios ya cargados.
    const dl = (inp, id) => { let d = document.getElementById(id); if (!d) { d = document.createElement('datalist'); d.id = id; form.appendChild(d); } inp.setAttribute('list', id); inp.setAttribute('autocomplete', 'off'); return d; };
    const dPart = dl(part, 'dl-partido-' + prov.id), dLoc = dl(loc, 'dl-localidad-' + prov.id);
    let deps = [];
    const llenar = (d, items) => { d.innerHTML = items.map((i) => '<option value="' + i.nombre.replace(/"/g, '&quot;') + '">').join(''); };
    const get = (u) => fetch(u, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : { items: [] })).catch(() => ({ items: [] }));
    const cargarLoc = () => {
      const id = mapa[prov.value]; if (!id) { llenar(dLoc, []); return; }
      const dep = deps.find((x) => x.nombre.toLowerCase() === part.value.trim().toLowerCase());
      get(base + id + '/localidades' + (dep ? '?departamento=' + dep.id : '')).then((d) => llenar(dLoc, d.items));
    };
    const cargar = () => {
      const id = mapa[prov.value];
      if (!id || (pais && pais.value && pais.value !== 'Argentina')) { deps = []; llenar(dPart, []); llenar(dLoc, []); return; }
      get(base + id + '/departamentos').then((d) => { deps = d.items; llenar(dPart, deps); cargarLoc(); });
    };
    prov.addEventListener('change', () => { part.value = ''; loc.value = ''; cargar(); });
    part.addEventListener('change', cargarLoc);
    pais?.addEventListener('change', cargar);
    cargar();
  });
})();
/* ===== v2.7 (Fase 4) ===== */
// Consulta periódica: cada 30 segundos, sólo con la pestaña visible (sin websockets ni servicios externos).
// Si falla tres veces seguidas (por ejemplo, venció la sesión), deja de consultar hasta recargar.
function acaciaCada30(fn) {
  let fallas = 0;
  const id = setInterval(() => {
    if (document.visibilityState !== 'visible') return;
    Promise.resolve(fn()).then(() => { fallas = 0; }).catch(() => { if (++fallas >= 3) clearInterval(id); });
  }, 30000);
}
// Selector de Logia de la barra superior: cambia al elegir.
document.querySelectorAll('form[data-logia-sel] select').forEach((s) => s.addEventListener('change', () => s.form.submit()));
// Permisos del Tesoro: «Ver propio» incluye «Detalle propio» (y quitar «Detalle propio» quita «Ver propio»).
document.querySelectorAll('form[data-tes-perm] tr').forEach((tr) => {
  const ver = tr.querySelector('input[data-tes="ver_propio"]'), det = tr.querySelector('input[data-tes="detalle_propio"]');
  if (!ver || !det) return;
  ver.addEventListener('change', () => { if (ver.checked) det.checked = true; });
  det.addEventListener('change', () => { if (!det.checked) ver.checked = false; });
});
// Reserva de edición: el formulario la renueva cada 60 s y la libera al salir. Si otra persona tiene el registro abierto,
// se avisa «X está editando esto» y los botones de guardar quedan en pausa hasta elegir «Editar igual».
(() => {
  const form = document.querySelector('form[data-reserva]'); if (!form) return;
  const url = form.dataset.reserva, cada = (parseInt(form.dataset.reservaCada, 10) || 60) * 1000;
  const csrf = form.querySelector('input[name="_csrf"]')?.value || '';
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const botones = () => form.querySelectorAll('button:not([type=button]), input[type=submit]');
  let forzado = false, aviso = null;
  const nombres = (o) => o.map((x) => x.nombre).join(', ');
  const pintar = (otros) => {
    if (!otros.length) { aviso?.remove(); aviso = null; botones().forEach((b) => { b.disabled = false; }); return; }
    if (!aviso) { aviso = document.createElement('div'); aviso.className = 'flash err reserva-aviso'; aviso.setAttribute('role', 'alert'); form.prepend(aviso); }
    const uno = otros.length === 1;
    aviso.innerHTML = '<div><b>' + esc(nombres(otros)) + (uno ? ' está' : ' estão') + ' editando isto</b> (' + esc(otros.map((x) => x.desde).join(', ')) + '). '
      + (forzado ? 'Você continua editando: ao salvar, grava-se o que você tem na tela, o que pode sobrescrever o que ' + (uno ? 'essa pessoa salvar' : 'elas salvarem') + '.'
        : 'Se os dois salvarem, o último sobrescreve as alterações do outro. Convém esperar ou combinar.') + '</div>'
      + (forzado ? '' : '<div class="reserva-acc"><button type="button" class="btn sm" data-forzar>Editar mesmo assim</button> <a class="btn ghost sm" href="#" data-volver>Voltar</a></div>');
    if (!forzado) botones().forEach((b) => { b.disabled = true; });
  };
  const enviar = (accion) => fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new URLSearchParams({ _csrf: csrf, accion }) })
    .then((r) => (r.ok ? r.json() : null)).then((d) => { if (d && d.otros) pintar(d.otros); return d; });
  form.addEventListener('click', (e) => {
    if (!e.target.closest('[data-forzar]')) return;
    forzado = true; botones().forEach((b) => { b.disabled = false; }); enviar('forzar');
  });
  try { pintar(JSON.parse(form.dataset.reservaOtros || '[]')); } catch (e) { /* sin datos */ }
  setInterval(() => enviar('renovar').catch(() => {}), cada);
  let enviando = false; form.addEventListener('submit', () => { enviando = true; });
  window.addEventListener('pagehide', () => {
    if (enviando || !navigator.sendBeacon) return; // al guardar, el servidor la libera
    const fd = new FormData(); fd.append('_csrf', csrf); fd.append('accion', 'liberar'); navigator.sendBeacon(url, fd);
  });
})();
// Listados: marca las filas que otra persona está editando ahora (GET …/reservas, cada 30 s con la pestaña visible).
(() => {
  const t = document.querySelector('table[data-reservas]'); if (!t) return;
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const cargar = () => fetch(t.dataset.reservas, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then((r) => { if (!r.ok) throw new Error(); return r.json(); }).then((d) => {
      t.querySelectorAll('.reserva-badge').forEach((b) => b.remove());
      Object.entries(d.reservas || {}).forEach(([id, ns]) => {
        const tr = t.querySelector('tr[data-id="' + id + '"]'); const td = tr?.querySelector('td:not(.c-menu)'); if (!td) return;
        td.insertAdjacentHTML('beforeend', ' <span class="reserva-badge" title="' + esc(ns.join(', ')) + ' está editando este registro">✎ ' + esc(ns.join(', ')) + '</span>');
      });
    });
  cargar().catch(() => {});
  acaciaCada30(cargar);
})();
// Águila Bicéfala: panel del asistente (src/aguila.php). La conversación se guarda en el servidor; la pestaña recuerda cuál es
// y si el panel está abierto o minimizado (sessionStorage), así sobrevive a cambiar de pantalla.
(() => {
  const P = document.getElementById('agb'), B = document.getElementById('agb-btn'), F = document.getElementById('agb-fab');
  if (!P || !B) return;
  const U = JSON.parse(P.dataset.urls), csrf = P.dataset.csrf, uid = P.dataset.uid;
  const body = P.querySelector('[data-agb-body]'), hist = P.querySelector('[data-agb-hist]'), form = P.querySelector('[data-agb-form]'), ta = form.querySelector('textarea');
  const KEY = 'agb:' + uid;
  let st = {}; try { st = JSON.parse(sessionStorage.getItem(KEY) || '{}'); } catch (e) { st = {}; }
  const guardar = () => { try { sessionStorage.setItem(KEY, JSON.stringify(st)); } catch (e) { /* sin almacenamiento */ } };
  const reduce = matchMedia('(prefers-reduced-motion: reduce)');
  const ruta = () => { const p = location.pathname, b = U.base.replace(/\/$/, ''); return (b && p.startsWith(b) ? p.slice(b.length) : p).replace(/^\/+/, '') + location.search; };
  const pantalla = () => (document.title.split(' · ')[0] || 'Início');
  P.querySelector('[data-agb-pantalla]').textContent = pantalla();

  // Elementos con texto (nunca HTML de los datos)
  const el = (tag, cls, txt) => { const n = document.createElement(tag); if (cls) n.className = cls; if (txt != null) n.textContent = txt; return n; };
  const enlace = (url, txt) => { const a = el('a', 'ul', txt); if (/^\/(?!\/)/.test(url)) a.href = url; return a; };
  const post = (url, datos) => fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new URLSearchParams({ _csrf: csrf, ...datos }) })
    .then((r) => r.json().catch(() => ({})).then((d) => { if (!r.ok) throw new Error(d.error || 'Não foi possível concluir a solicitação. Tente de novo.'); return d; }));
  const get = (url) => fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then((r) => r.json().catch(() => ({})).then((d) => { if (!r.ok) throw new Error(d.error || 'Não foi possível carregar.'); return d; }));
  const abajo = () => { body.scrollTop = body.scrollHeight; };

  // ---- Mensajes ----
  const bloques = (cont, bs) => (bs || []).forEach((b) => {
    if (b.tipo === 'kv') { const dl = el('dl', 'agb-kv'); b.filas.forEach(([k, v]) => { dl.append(el('dt', '', k), el('dd', '', v)); }); cont.append(dl); }
    else if (b.tipo === 'tabla') {
      const w = el('div', 'agb-tabla'), t = el('table'), tr = el('tr');
      b.cols.forEach((c) => tr.append(el('th', '', c))); t.append(el('thead')).append(tr);
      const tb = el('tbody'); b.filas.forEach((f) => { const r = el('tr'); f.forEach((c) => r.append(el('td', '', c))); tb.append(r); }); t.append(tb); w.append(t); cont.append(w);
    } else if (b.tipo === 'enlaces') { const d = el('div', 'agb-links'); b.items.forEach((i) => d.append(enlace(i.url, i.texto))); cont.append(d); }
    else if (b.tipo === 'guia') {
      // Texto de la Guía de uso: viene del propio código del sistema (no de datos cargados por usuarios).
      const g = el('div', 'agb-guia'); g.append(el('strong', '', b.titulo));
      b.secciones.forEach((s, i) => { const d = el('details'); if (i === 0) d.open = true; d.append(el('summary', '', s.titulo)); const c = el('div', 'prose-lite'); c.innerHTML = s.html; d.append(c); g.append(d); });
      g.append(enlace(b.url, 'Abrir no Guia de uso')); cont.append(g);
    } else if (b.tipo === 'resultados_guia') {
      const l = el('div', 'agb-res'); b.items.forEach((i) => { const x = el('button', 'agb-resi'); x.type = 'button'; x.append(el('strong', '', i.titulo), el('span', '', i.fragmento)); x.addEventListener('click', () => ayuda({ tema: i.tema })); l.append(x); }); cont.append(l);
    } else if (b.tipo === 'sugerencias') {
      const l = el('div', 'agb-chips'); l.append(el('small', 'muted', 'Consultas que podem servir:'));
      b.items.forEach((i) => { const x = el('button', 'agb-chip', i.titulo); x.type = 'button'; x.addEventListener('click', () => abrirConsulta(i.clave)); l.append(x); }); cont.append(l);
    }
  });
  const pintar = (m) => {
    const w = el('div', 'agb-msg ' + (m.rol === 'usuario' ? 'yo' : 'ag')); w.dataset.id = m.id;
    if (m.rol !== 'usuario') w.append(el('div', 'agb-quien', 'Águia Bicéfala'));
    if (m.texto) w.append(el('p', 'agb-txt', m.texto));
    bloques(w, m.bloques);
    if (m.rol !== 'usuario' && m.id) {
      const f = el('div', 'agb-acc');
      const voto = (v, s, t) => { const b = el('button', 'agb-voto' + (m.valoracion === v ? ' on' : ''), s); b.type = 'button'; b.title = t; b.setAttribute('aria-label', t); b.setAttribute('aria-pressed', m.valoracion === v ? 'true' : 'false');
        b.addEventListener('click', () => { const nv = m.valoracion === v ? 0 : v; post(U.valorar, { id: m.id, valor: nv }).then((d) => { m.valoracion = d.valoracion; f.querySelectorAll('.agb-voto').forEach((x) => { x.classList.remove('on'); x.setAttribute('aria-pressed', 'false'); }); if (d.valoracion === v) { b.classList.add('on'); b.setAttribute('aria-pressed', 'true'); } }).catch(error); }); return b; };
      f.append(voto(1, '👍', 'Foi útil'), voto(-1, '👎', 'Não foi útil'));
      const rep = el('button', 'agb-rep', m.reportado ? 'Reportada' : 'Reportar resposta'); rep.type = 'button'; rep.disabled = !!m.reportado;
      rep.addEventListener('click', () => {
        if (w.querySelector('.agb-repf')) return;
        const fr = el('form', 'agb-repf'), t = el('textarea'); t.maxLength = 500; t.rows = 2; t.placeholder = 'O que estava errado? (dado incorreto, não respondeu o que perguntei…)'; t.required = true;
        const ok = el('button', 'btn sm', 'Enviar reporte'), no = el('button', 'btn ghost sm', 'Cancelar'); no.type = 'button';
        no.addEventListener('click', () => fr.remove()); fr.append(t, el('div', 'agb-repb')); fr.lastChild.append(no, ok);
        fr.addEventListener('submit', (e) => { e.preventDefault(); post(U.reportar, { id: m.id, motivo: t.value }).then(() => { fr.replaceWith(el('small', 'muted', 'Obrigado: um administrador vai revisar esta resposta.')); rep.textContent = 'Reportada'; rep.disabled = true; }).catch(error); });
        w.append(fr); t.focus();
      });
      f.append(rep); w.append(f);
    }
    body.append(w); return w;
  };
  const error = (e) => { const w = el('div', 'agb-msg ag err'); w.append(el('p', 'agb-txt', e.message || String(e))); body.append(w); abajo(); };
  const esperando = () => { const w = el('div', 'agb-msg ag espera'); w.append(el('span', 'agb-dots')); w.lastChild.append(el('i'), el('i'), el('i')); body.append(w); abajo(); return w; };
  const respuesta = (p) => { const w = esperando(); return p.then((d) => { w.remove(); st.conv = d.conv; guardar(); if (d.pregunta) pintar(d.pregunta); pintar(d.mensaje); abajo(); }).catch((e) => { w.remove(); error(e); }); };
  const comun = () => ({ conv: st.conv || '', ruta: ruta(), titulo: pantalla(), pantalla: pantalla() });

  // ---- Acciones sin IA ----
  let catalogo = null;
  const consultas = () => (catalogo ? Promise.resolve(catalogo) : get(U.consultas).then((d) => { catalogo = d.consultas || []; return catalogo; }));
  const ayuda = (extra = {}) => respuesta(post(U.ayuda, { ...comun(), ...extra }));
  const ejecutar = (clave, param = {}) => respuesta(post(U.consulta, { ...comun(), clave, ...param }));
  const abrirConsulta = (clave) => consultas().then((cs) => {
    const c = cs.find((x) => x.clave === clave); if (!c) return error(new Error('Essa consulta não está disponível para você.'));
    if (!c.param) return ejecutar(clave);
    body.querySelectorAll('.agb-msg.pide-param').forEach((x) => x.remove()); // un solo formulario de consulta pendiente
    const w = el('div', 'agb-msg ag pide-param'), fr = el('form', 'agb-param'), lab = el('label', '', c.param.etiqueta), s = el('select');
    c.param.opciones.forEach(([v, t]) => { const o = el('option', '', t); o.value = v; if (String(v) === String(c.param.defecto)) o.selected = true; s.append(o); });
    lab.append(s); const ok = el('button', 'btn sm', 'Consultar'); fr.append(el('strong', '', c.titulo), lab, ok);
    fr.addEventListener('submit', (e) => { e.preventDefault(); w.remove(); ejecutar(clave, { [c.param.nombre]: s.value }); });
    w.append(fr); body.append(w); abajo(); s.focus();
  }).catch(error);
  const listaConsultas = (cont, btn) => consultas().then((cs) => {
    if (btn) btn.querySelector('b').textContent = cs.length;
    const grupos = {}; cs.forEach((c) => { (grupos[c.grupo] = grupos[c.grupo] || []).push(c); });
    const l = el('div', 'agb-cons');
    Object.entries(grupos).forEach(([g, items]) => { l.append(el('small', 'agb-grupo', g)); items.forEach((c) => { const b = el('button', 'agb-consi'); b.type = 'button'; b.append(el('strong', '', c.titulo + (c.propia ? ' (sua conta)' : '')), el('span', '', c.desc)); b.addEventListener('click', () => abrirConsulta(c.clave)); l.append(b); }); });
    if (!cs.length) l.append(el('small', 'muted', 'Você não tem consultas disponíveis.'));
    cont.append(l); abajo();
  }).catch(error);
  const buscar = () => {
    // Un solo buscador a la vez: si ya hay uno abierto, se lleva el foco ahí en lugar de agregar otro
    const ya = body.querySelector('.agb-msg.buscador'); if (ya) { ya.scrollIntoView({ block: 'nearest' }); ya.querySelector('input').focus(); return; }
    const w = el('div', 'agb-msg ag buscador'), fr = el('form', 'agb-param'), i = el('input'); i.type = 'search'; i.maxLength = 200; i.placeholder = 'Por exemplo: como registro um pagamento'; i.required = true;
    fr.append(el('strong', '', 'Buscar no guia'), i, el('button', 'btn sm', 'Buscar'));
    fr.addEventListener('submit', (e) => { e.preventDefault(); w.remove(); respuesta(post(U.buscar, { ...comun(), q: i.value })); });
    w.append(fr); body.append(w); abajo(); i.focus();
  };
  // Íconos para los enlaces del saludo (vienen del servidor en una <template>, igual que los demás íconos del sistema)
  const ico = (n) => { const t = P.querySelector('template[data-agb-iconos]'); const i = t && t.content.querySelector(`[data-i="${n}"]`); return i ? i.firstElementChild.cloneNode(true) : el('span'); };
  const saludo = () => {
    const w = el('div', 'agb-msg ag hola'); w.append(el('div', 'agb-quien', 'Águia Bicéfala'), el('p', 'agb-txt', P.dataset.hola));
    // Consultas disponibles: desplegable con el total; la lista se carga al abrirlo
    const d = el('details', 'agb-desp'), s = el('summary'), n = el('b', 'agb-n', '…');
    s.append(el('span', '', 'Consultas disponíveis'), n, ico('chevron')); d.append(s);
    d.addEventListener('toggle', () => { if (d.open && !d.querySelector('.agb-cons')) listaConsultas(d); });
    const ir = (txt, fn, i) => { const b = el('button', 'agb-ir'); b.type = 'button'; b.append(ico(i), el('span', '', txt), ico('chevron')); b.addEventListener('click', fn); return b; };
    w.append(d, ir('Ajuda de ' + pantalla(), () => ayuda(), 'guia'), ir('Buscar no guia', buscar, 'buscar'));
    body.append(w);
    consultas().then((cs) => { n.textContent = cs.length; }).catch(() => { n.textContent = '—'; });
    if (P.dataset.ia !== 'activa') w.append(el('small', 'agb-nota', P.dataset.ia === 'sin_proveedor' ? 'A conversa com IA ainda não tem um serviço escolhido: por enquanto respondo com o guia e as consultas.' : 'Você pode me escrever: busco no guia e nas consultas.'));
  };
  const nueva = () => { st.conv = null; guardar(); body.replaceChildren(); hist.hidden = true; body.hidden = false; saludo(); };
  const cargar = (id) => get(U.conversacion + '?id=' + encodeURIComponent(id)).then((d) => {
    body.replaceChildren(); st.conv = d.conv; guardar(); hist.hidden = true; body.hidden = false; saludo(); d.mensajes.forEach(pintar); abajo();
  }).catch(() => nueva());

  // ---- Historial ----
  const verHistorial = () => {
    if (!hist.hidden) { hist.hidden = true; body.hidden = false; return; }
    hist.replaceChildren(el('p', 'muted', 'Carregando…')); hist.hidden = false; body.hidden = true;
    get(U.conversaciones).then((d) => {
      hist.replaceChildren(el('strong', 'agb-htit', 'Suas conversas'));
      if (!d.conversaciones.length) hist.append(el('p', 'muted', 'Você ainda não tem conversas salvas.'));
      d.conversaciones.forEach((c) => {
        const r = el('div', 'agb-hrow'), b = el('button', 'agb-hopen'); b.type = 'button'; b.append(el('strong', '', c.titulo || 'Conversa'), el('small', '', c.hace + ' · ' + c.n + ' mensagens'));
        b.addEventListener('click', () => cargar(c.id));
        const x = el('button', 'icon-btn sm agb-hdel'); x.type = 'button'; x.title = 'Apagar do histórico'; x.setAttribute('aria-label', 'Apagar do histórico'); x.textContent = '×';
        x.addEventListener('click', () => { if (!confirm('Apagar esta conversa do histórico?')) return; post(U.borrar, { id: c.id }).then(() => { r.remove(); if (String(st.conv) === String(c.id)) { st.conv = null; guardar(); body.replaceChildren(); saludo(); } }).catch(error); });
        r.append(b, x); hist.append(r);
      });
      const v = el('button', 'btn ghost sm', 'Voltar'); v.type = 'button'; v.addEventListener('click', verHistorial); hist.append(v);
    }).catch((e) => { hist.replaceChildren(el('p', 'muted', e.message)); });
  };

  // ---- Animaciones ----
  // 1) la corona aparece sobre las dos cabezas del ícono (rebote, brillo que la cruza, chispas); 2) el águila vuela en curva hasta
  // la cabecera del panel; 3) aterriza, pliega las alas y el panel se despliega desde ella. Minimizar: vuela al acceso flotante, que
  // sigue al puntero con las cabezas. Cerrar: vuelve a la barra y la corona se apaga. Con «menos movimiento», nada de esto.
  const V = document.getElementById('agb-vuelo'), vAg = V.querySelector('.agbpng'), sello = P.querySelector('.agb-sello'), selloAg = sello.querySelector('.agbpng');
  const fAg = F.querySelector('.agbpng'), bSvg = B.querySelector('svg'), coronaIco = B.querySelector('.agb-corona');
  const esperar = (ms) => new Promise((r) => setTimeout(r, ms));
  const caja = (n) => n.getBoundingClientRect();
  const centro = (r) => [r.left + r.width / 2, r.top + r.height / 2];
  const S = 150, R = 360 / 463; // alto del águila que vuela (el ancho sale de la proporción de la imagen); se escala con transform
  const pos = (x, y, s) => `translate(${x - (S * R * s) / 2}px,${y - (S * s) / 2}px) scale(${s})`;
  const tam = () => { V.style.width = S * R + 'px'; V.style.height = S + 'px'; };
  const movimiento = () => !reduce.matches && typeof P.animate === 'function';
  let animando = false;
  const animar = (fn) => { if (animando) return; animando = true; Promise.resolve().then(fn).catch((e) => console.error('agb', e)).finally(() => { animando = false; }); };

  const coronaFija = () => { B.classList.add('on'); B.setAttribute('aria-expanded', 'true'); };
  const descoronar = () => { B.classList.remove('on'); B.setAttribute('aria-expanded', 'false'); };
  const coronarIcono = () => {
    coronaFija();
    if (!movimiento()) return Promise.resolve();
    coronaIco.animate([{ transform: 'scale(0)', opacity: 0 }, { transform: 'scale(1.2)', opacity: 1, offset: .55 }, { transform: 'scale(.94)', offset: .8 }, { transform: 'scale(1)', opacity: 1 }],
      { duration: 600, easing: 'ease-out' });
    const brillo = el('span', 'agb-brillo'), luz = el('i'); brillo.append(luz); B.append(brillo);
    luz.animate([{ transform: 'translateX(-130%) skewX(-18deg)' }, { transform: 'translateX(330%) skewX(-18deg)' }], { duration: 560, delay: 80, easing: 'ease-in-out' })
      .finished.finally(() => brillo.remove());
    const rb = caja(B), rc = caja(coronaIco), cx = rc.left + rc.width / 2 - rb.left, cy = rc.top + rc.height / 2 - rb.top;
    for (let i = 0; i < 7; i++) {
      const ch = el('span', 'agb-chispa'); ch.style.left = cx + 'px'; ch.style.top = cy + 'px'; B.append(ch);
      const a = -Math.PI * (.08 + .84 * i / 6), d = 11 + Math.random() * 8;
      ch.animate([{ transform: 'translate(0,0) scale(1)', opacity: 1 }, { transform: `translate(${Math.cos(a) * d}px,${Math.sin(a) * d}px) scale(.2)`, opacity: 0 }],
        { duration: 420 + Math.random() * 160, delay: 140, easing: 'cubic-bezier(.2,.7,.4,1)', fill: 'backwards' }).finished.finally(() => ch.remove());
    }
    return esperar(600);
  };
  // Vuelo en curva de r0 a r1 (sube un poco y después baja), con las alas abiertas; crece a mitad de camino.
  const volar = (r0, r1, { aparece = false, desaparece = false } = {}) => {
    tam(); vAg.classList.remove('plegada'); V.hidden = false;
    const [x0, y0] = centro(r0), [x1, y1] = centro(r1), s0 = r0.height / S, s1 = r1.height / S;
    const cx = (x0 + x1) / 2, cy = Math.min(y0, y1) - 36, k = [];
    for (let i = 0; i <= 20; i++) {
      const t = i / 20, u = 1 - t, s = s0 + (s1 - s0) * t + .55 * Math.sin(Math.PI * t);
      const x = u * u * x0 + 2 * u * t * cx + t * t * x1, y = Math.max(u * u * y0 + 2 * u * t * cy + t * t * y1, (S * s) / 2 + 4);
      k.push({ transform: pos(x, y, s), opacity: aparece && t < .15 ? t / .15 : desaparece && t > .8 ? (1 - t) / .2 : 1 });
    }
    return V.animate(k, { duration: 900, easing: 'cubic-bezier(.3,.08,.22,1)', fill: 'forwards' }).finished;
  };
  const posar = (r) => { const [x, y] = centro(r); tam(); V.style.transform = pos(x, y, r.height / S); vAg.classList.add('plegada'); V.hidden = false; };
  const soltar = () => { V.hidden = true; V.getAnimations().forEach((a) => a.cancel()); };
  const aterrizar = () => { vAg.classList.add('plegada'); return esperar(320); };
  // El panel se despliega desde (o se recoge en) el águila de la cabecera: escala y opacidad desde ese punto.
  const desplegar = (r, entrar) => {
    const p = caja(P), o = `${r.left + r.width / 2 - p.left}px ${r.top + r.height / 2 - p.top}px`;
    const k = [{ transform: 'scale(.06)', opacity: 0, transformOrigin: o }, { transform: 'scale(1)', opacity: 1, transformOrigin: o }];
    return P.animate(entrar ? k : k.reverse(), { duration: entrar ? 440 : 300, easing: entrar ? 'cubic-bezier(.2,.8,.2,1)' : 'cubic-bezier(.6,0,.8,.3)' }).finished;
  };
  const alPanel = async (desde) => {
    P.style.visibility = 'hidden'; P.hidden = false; const rs = caja(selloAg);
    await volar(desde, rs, { aparece: true }); await aterrizar();
    sello.style.visibility = 'hidden'; P.style.visibility = '';
    await desplegar(rs, true); sello.style.visibility = ''; soltar();
  };
  const delPanel = async (hasta, op) => {
    const rs = caja(selloAg); posar(rs); sello.style.visibility = 'hidden';
    await desplegar(rs, false); P.hidden = true; sello.style.visibility = '';
    vAg.classList.remove('plegada'); await esperar(140);
    await volar(rs, hasta(), op);
  };
  // En el acceso flotante, las cabezas miran hacia el puntero (±20°).
  let giro = 0;
  document.addEventListener('pointermove', (e) => {
    if (F.hidden || giro || !movimiento()) return;
    giro = requestAnimationFrame(() => {
      giro = 0; const [x, y] = centro(caja(F));
      const g = Math.max(-20, Math.min(20, -Math.atan2(e.clientY - y, Math.abs(e.clientX - x)) * 180 / Math.PI));
      fAg.style.setProperty('--giro', g.toFixed(1) + 'deg');
    });
  }, { passive: true });

  // ---- Abrir, minimizar, cerrar ----
  // modo: 'icono' (desde la barra), 'fab' (desde el acceso flotante) o 'quieto' (al cambiar de pantalla, sin animación)
  const abrir = (modo = 'icono') => animar(async () => {
    st.abierto = true; st.min = false; guardar(); document.body.classList.add('agb-abierto');
    if (!body.childElementCount) { if (st.conv) cargar(st.conv); else saludo(); }
    if (modo === 'quieto' || !movimiento()) { coronaFija(); F.hidden = true; P.hidden = false; }
    else if (modo === 'fab') { const r = caja(fAg); F.hidden = true; coronaFija(); await alPanel(r); }
    else { await coronarIcono(); await alPanel(caja(bSvg)); }
    // En el celular no se abre el teclado solo: taparía el saludo y las opciones. Se escribe al tocar el cuadro.
    if (!matchMedia('(pointer: coarse)').matches) setTimeout(() => ta.focus(), 30);
  });
  const minimizar = () => animar(async () => {
    if (movimiento()) {
      F.style.visibility = 'hidden'; F.hidden = false; const rf = caja(fAg); F.hidden = true; F.style.visibility = '';
      await delPanel(() => rf); await aterrizar(); F.hidden = false; soltar();
    }
    P.hidden = true; F.hidden = false; st.min = true; guardar(); document.body.classList.remove('agb-abierto'); F.focus();
  });
  const cerrar = () => animar(async () => {
    if (movimiento()) { await delPanel(() => caja(bSvg), { desaparece: true }); soltar(); }
    P.hidden = true; F.hidden = true; st.abierto = false; st.min = false; guardar(); descoronar(); document.body.classList.remove('agb-abierto'); B.focus();
  });
  B.addEventListener('click', () => (P.hidden ? abrir(F.hidden ? 'icono' : 'fab') : cerrar()));
  F.addEventListener('click', () => abrir('fab'));
  P.addEventListener('click', (e) => { const a = e.target.closest('[data-agb]'); if (!a) return; ({ cerrar, minimizar, nueva, historial: verHistorial })[a.dataset.agb]?.(); });
  P.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); minimizar(); } });

  // ---- Escribir ----
  const ajustar = () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 140) + 'px'; };
  ta.addEventListener('input', ajustar);
  ta.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && !matchMedia('(pointer: coarse)').matches) { e.preventDefault(); form.requestSubmit(); } });
  form.addEventListener('submit', (e) => {
    e.preventDefault(); const t = ta.value.trim(); if (!t) return;
    ta.value = ''; ajustar(); if (!hist.hidden) verHistorial();
    respuesta(post(U.mensaje, { ...comun(), texto: t }));
  });

  // Celular: el panel ocupa la pantalla y se acomoda al teclado (alto visible real).
  if (window.visualViewport) {
    const vv = window.visualViewport;
    const fit = () => {
      P.style.setProperty('--agb-vh', vv.height + 'px'); P.style.setProperty('--agb-top', vv.offsetTop + 'px');
      // Al aparecer el teclado mientras se escribe, lo último de la conversación queda a la vista.
      if (document.activeElement === ta && !P.hidden) requestAnimationFrame(abajo);
    };
    vv.addEventListener('resize', fit); vv.addEventListener('scroll', fit); fit();
  }

  // Al cambiar de pantalla, el panel vuelve como estaba (abierto o minimizado, con la misma conversación).
  if (st.abierto) { if (st.min) { F.hidden = false; coronaFija(); } else abrir('quieto'); }
})();
