/* NorthStar Captación · panel. JS mínimo, sin dependencias (CSP: script externo con nonce; los estilos se ponen por CSSOM, no por atributo style). */
(function () {
 'use strict';
 var D = document, $ = function (s, r) { return (r || D).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || D).querySelectorAll(s)); };
 var CSRF = (D.currentScript && D.currentScript.getAttribute('data-csrf')) || '';
 var mac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
 $$('[data-mod]').forEach(function (k) { if (mac) k.textContent = '⌘'; });
 /* barra lateral (fase AT): sin barra de desplazamiento a la vista; un filete arriba o abajo avisa de que hay más (sin degradados). «Vistas» se pliega y se recuerda. */
 $$('.side__nav').forEach(function (nav) {
 var views = $('[data-side-views]', nav);
 if (views) {
  var vb = $('.side__vh', views), vk = 'ns-side-views';
  var setV = function (open, save) { views.classList.toggle('is-closed', !open); vb.setAttribute('aria-expanded', open ? 'true' : 'false'); if (save) { try { localStorage.setItem(vk, open ? '1' : '0'); } catch (e) {} } more(); };
  var keep = '1'; try { keep = localStorage.getItem(vk) || '1'; } catch (e) {}
  if (keep === '0' && !$('[aria-current="page"]', views)) setV(false, false);
  vb.addEventListener('click', function () { setV(views.classList.contains('is-closed'), true); });
 }
 var on = $('[aria-current="page"]', nav);
 if (on && on.scrollIntoView) on.scrollIntoView({ block: 'nearest' });
 function more() { nav.classList.toggle('has-more', nav.scrollHeight - nav.clientHeight - nav.scrollTop > 4); nav.classList.toggle('has-less', nav.scrollTop > 4); }
 more(); nav.addEventListener('scroll', more, { passive: true }); window.addEventListener('resize', more);
 });
 /* fase AX: tablas con desplazamiento horizontal: una sombra suave en el borde donde quedan columnas ocultas (clase en el contenedor padre) */
 function edges(sc) {
  var host = sc.parentElement; if (!host) return;
  var f = function () { var m = sc.scrollWidth - sc.clientWidth; host.classList.toggle('x-r', m > 2 && sc.scrollLeft < m - 2); host.classList.toggle('x-l', m > 2 && sc.scrollLeft > 2);
   if (m > 2 && !sc.hasAttribute('tabindex')) { sc.tabIndex = 0; if (!sc.hasAttribute('aria-label')) { var cap = sc.querySelector('caption'); sc.setAttribute('aria-label', (cap ? cap.textContent.trim() + ' · ' : '') + 'desplázate para ver más columnas'); } } };
  f(); sc.addEventListener('scroll', f, { passive: true }); window.addEventListener('resize', f);
 }
 $$('.tw,.pm-tw').forEach(edges);
 var openDd = null;
 function closeDd(focus) { if (!openDd) return; var b = $('button[aria-expanded]', openDd); b.setAttribute('aria-expanded', 'false'); $('.dd__panel', openDd).hidden = true; if (focus) b.focus(); openDd = null; }
 $$('[data-dd]').forEach(function (dd) {
 var b = $('button[aria-expanded]', dd), p = $('.dd__panel', dd);
 b.addEventListener('click', function () { var was = openDd === dd; closeDd(); if (!was) { p.hidden = false; b.setAttribute('aria-expanded', 'true'); openDd = dd; var f = $('a,button.dd__item', p); if (f && b.getAttribute('aria-haspopup') === 'menu') f.focus(); } });
 p.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('button[type=submit]')) setTimeout(function () { if (openDd === dd) closeDd(); }, 0); });   // fase BB: una descarga no navega; el menú se cierra al elegir
 dd.addEventListener('keydown', function (e) { if (e.key === 'Escape' && openDd === dd) { e.stopPropagation(); closeDd(true); } });
 dd.addEventListener('focusout', function (e) { if (openDd === dd && e.relatedTarget && !dd.contains(e.relatedTarget)) closeDd(); });
 });
 D.addEventListener('click', function (e) { if (openDd && !openDd.contains(e.target)) closeDd(); });

 function post(url, body) {
 return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(body || {}) }).then(function (r) { return r.json().catch(function () { return { ok: false }; }); });
 }
 var H = D.documentElement;
 function applyTheme(p) {
 H.setAttribute('data-theme-pref', p);
 var dark = p === 'dark' || (p === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
 H.setAttribute('data-theme', dark ? 'dark' : 'light');
 try { localStorage.setItem('ns-theme', p); } catch (e) {}
 $$('[data-theme-set]').forEach(function (b) { var on = b.getAttribute('data-theme-set') === p; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
 var c = $('[data-theme-cycle]'); if (c) c.setAttribute('aria-label', 'Tema de color: ' + { light: 'claro', dark: 'oscuro', auto: 'automático' }[p] + '. Cambiar');
 }
 function setTheme(p) { applyTheme(p); if (CSRF) post('/ajax/prefs', { key: 'theme', value: p }); }
 window.NS = window.NS || {}; window.NS.post = post; window.NS.setTheme = setTheme; window.NS.csrf = CSRF; window.NS.$ = $; window.NS.$$ = $$;
 $$('[data-theme-set]').forEach(function (b) { b.addEventListener('click', function () { setTheme(b.getAttribute('data-theme-set')); }); });
 $$('[data-theme-cycle]').forEach(function (b) { b.addEventListener('click', function () { var cur = H.getAttribute('data-theme-pref') || 'auto'; setTheme({ auto: 'light', light: 'dark', dark: 'auto' }[cur]); }); });
 applyTheme(H.getAttribute('data-theme-pref') || 'auto');
 /* Fase AM: mientras un panel modal no nativo (cajón móvil, vistazo en hoja) está abierto, el resto de la página queda inerte (sin foco ni lectura). Devuelve la función que lo revierte. */
 window.NS.inertOthers = function (keep) {
 var done = [], skip = 'dialog,#toasts,script,link,style,[data-no-inert]', path = [];
 keep = keep.filter(Boolean);
 keep.forEach(function (k) { for (var n = k; n && n !== D.documentElement; n = n.parentNode) path.push(n); });
 var seen = [];
 keep.forEach(function (k) { for (var a = k.parentNode; a && a !== D.documentElement; a = a.parentNode) { if (seen.indexOf(a) >= 0) continue; seen.push(a); Array.prototype.slice.call(a.children).forEach(function (c) { if (path.indexOf(c) >= 0 || (c.matches && c.matches(skip)) || c.inert) return; c.inert = true; done.push(c); }); } });
 return function () { done.forEach(function (c) { c.inert = false; }); done = []; };
 };
 var side = $('#side'), lastOpener = null, releaseNav = null;
 function navOpen(btn) { lastOpener = btn; D.body.classList.add('nav-open'); if (releaseNav) releaseNav(); releaseNav = window.NS.inertOthers([side, $('.scrim')]); $$('[data-nav-open]').forEach(function (b) { b.setAttribute('aria-expanded', 'true'); }); var f = $('a', side); if (f) f.focus(); }
 function navClose(back) { if (!D.body.classList.contains('nav-open')) return; D.body.classList.remove('nav-open'); if (releaseNav) { releaseNav(); releaseNav = null; } $$('[data-nav-open]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); }); if (back && lastOpener) lastOpener.focus(); }
 $$('[data-nav-open]').forEach(function (b) { b.addEventListener('click', function () { navOpen(b); }); });
 $$('[data-nav-close]').forEach(function (b) { b.addEventListener('click', function () { navClose(true); }); });
 D.addEventListener('keydown', function (e) { if (e.key === 'Escape') navClose(true); });
 if (side) side.addEventListener('keydown', function (e) {
 if (e.key !== 'Tab' || !D.body.classList.contains('nav-open')) return;
 var f = $$('a,button', side).filter(function (x) { return x.offsetParent !== null; }), a = f[0], z = f[f.length - 1];
 if (e.shiftKey && D.activeElement === a) { e.preventDefault(); z.focus(); } else if (!e.shiftKey && D.activeElement === z) { e.preventDefault(); a.focus(); }
 });
 $$('[data-open]').forEach(function (b) { b.addEventListener('click', function () { var d = $(b.getAttribute('data-open')); if (d && d.showModal) { d.showModal(); var f = $('select,input:not([type=hidden]),textarea', d); if (f) f.focus(); } }); });
 $$('dialog').forEach(function (d) {
 $$('[data-close]', d).forEach(function (b) { b.addEventListener('click', function () { d.close(); }); });
 var down = false; d.addEventListener('mousedown', function (e) { down = e.target === d; }); d.addEventListener('click', function (e) { if (e.target === d && down) d.close(); down = false; });
 });
 var cd = $('#confirm'), pending = null, cTitle = $('#confirm-t'), cYes = $('#confirm-y');
 D.addEventListener('click', function (e) { var b = e.target.closest ? e.target.closest('[data-confirm]') : null; if (!b || !cd || !cd.showModal || b.disabled) return; e.preventDefault(); pending = b; $('#confirm-m').textContent = b.getAttribute('data-confirm'); var dng = b.hasAttribute('data-confirm-danger'); cTitle.textContent = b.getAttribute('data-confirm-title') || '¿Seguro?'; cYes.textContent = b.getAttribute('data-confirm-label') || 'Confirmar'; cYes.className = 'btn ' + (dng ? 'btn--danger' : 'btn--primary'); cd.showModal(); (dng ? $('button[value=no]', cd) : cYes).focus(); });
 if (cd) cd.addEventListener('close', function () { if (cd.returnValue === 'yes' && pending) { var f = pending.form; pending.removeAttribute('data-confirm'); if (f.requestSubmit) f.requestSubmit(pending); else f.submit(); } cd.returnValue = ''; pending = null; });
 $$('[data-toggle]').forEach(function (b) { b.addEventListener('click', function () { var t = $(b.getAttribute('data-toggle')); if (!t) return; var show = t.hidden || (t.classList.contains('filters') && !t.classList.contains('is-open')); if (t.classList.contains('filters')) t.classList.toggle('is-open', show); else t.hidden = !show; b.setAttribute('aria-expanded', show ? 'true' : 'false'); if (show) { var f = $('textarea,input:not([type=hidden])', t); if (f) f.focus(); } }); });
 $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
 $$('[data-tabs]').forEach(function (root) {
 var tabs = $$('[role=tab]', root);
 tabs.forEach(function (t) {
 t.addEventListener('click', function () {
 tabs.forEach(function (x) { var on = x === t; x.classList.toggle('is-on', on); x.setAttribute('aria-selected', on ? 'true' : 'false'); var p = D.getElementById(x.getAttribute('aria-controls')); if (p) p.hidden = !on; });
 var tt = $('[data-chart-total]', root), dl = $('[data-chart-delta]', root), sub = $('.chart__top .muted', root);
 if (tt) tt.textContent = t.getAttribute('data-total'); if (sub) sub.textContent = 'Total ' + t.getAttribute('data-sub'); if (dl) dl.hidden = t.getAttribute('data-delta') !== '1';
 });
 t.addEventListener('keydown', function (e) { var i = tabs.indexOf(t), n = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : -1; if (n >= 0 && tabs[n]) { e.preventDefault(); tabs[n].focus(); tabs[n].click(); } });
 });
 });
 $$('.lc:not([data-lc2])').forEach(function (lc) {
 var cfg; try { cfg = JSON.parse(lc.getAttribute('data-chart')); } catch (e) { return; }
 var plot = $('.lc__plot', lc), band = $('.lc__band', lc), tip = $('.lc__tip', lc), dots = $$('.lc__dot', lc), n = cfg.labels.length, cur = -1;
 function show(i) {
 i = Math.max(0, Math.min(n - 1, i)); cur = i; var w = plot.clientWidth, h = plot.clientHeight, x = (i + 0.5) / n * w;
 band.hidden = tip.hidden = false; band.style.width = (w / n) + 'px'; band.style.left = (i / n * w) + 'px';
 cfg.series.forEach(function (s, k) { var y = h - (h - 6) * (s.v[i] / cfg.max) - 1; dots[k].hidden = false; dots[k].style.left = x + 'px'; dots[k].style.top = y + 'px'; });
 tip.textContent = ''; var b = D.createElement('b'); b.textContent = cfg.labels[i]; tip.appendChild(b);
 cfg.series.forEach(function (s) { var r = D.createElement('span'), sw = D.createElement('i'); sw.className = 'sw sw--' + s.c; r.appendChild(sw); r.appendChild(D.createTextNode(s.n)); var v = D.createElement('strong'); v.textContent = s.v[i]; r.appendChild(v); tip.appendChild(r); });
 var tw = tip.offsetWidth; var left = x + 14; if (left + tw > w) left = x - tw - 14; tip.style.left = Math.max(0, left) + 'px'; tip.style.top = '8px';
 }
 function hide() { cur = -1; band.hidden = tip.hidden = true; dots.forEach(function (d) { d.hidden = true; }); }
 plot.addEventListener('pointermove', function (e) { var r = plot.getBoundingClientRect(); show(Math.floor((e.clientX - r.left) / r.width * n)); });
 plot.addEventListener('pointerleave', function () { if (D.activeElement !== plot) hide(); });
 plot.addEventListener('pointerdown', function (e) { var r = plot.getBoundingClientRect(); show(Math.floor((e.clientX - r.left) / r.width * n)); });
 plot.addEventListener('focus', function () { show(n - 1); });
 plot.addEventListener('blur', hide);
 plot.addEventListener('keydown', function (e) { if (e.key === 'ArrowRight') { e.preventDefault(); show(cur + 1); } else if (e.key === 'ArrowLeft') { e.preventDefault(); show(cur - 1); } else if (e.key === 'Home') { e.preventDefault(); show(0); } else if (e.key === 'End') { e.preventDefault(); show(n - 1); } });
 });
 $$('[data-heat]').forEach(function (h) {
 var cap = $('[data-heat-cap]', h), def = cap.textContent;
 $$('rect,circle', h).forEach(function (r) {
 var set = function () { var n = r.getAttribute('data-n'); cap.textContent = r.getAttribute('data-d') + ' · ' + n + (n === '1' ? ' lead' : ' leads'); };
 r.addEventListener('pointerenter', set); r.addEventListener('pointerdown', set); r.addEventListener('pointerleave', function () { cap.textContent = def; });
 });
 });
 var bulk = $('[data-bulk]');
 if (bulk && $('[data-bulkbar]', bulk)) {
 var boxes = $$('input[name="ids[]"]', bulk), all = $('[data-all]', bulk), bar = $('[data-bulkbar]', bulk), cnt = $('[data-count]', bulk), bs = $('[data-bulk-stage]', bulk), br = $('[data-bulk-reason]', bulk);
 var upd = function () { var n = boxes.filter(function (b) { return b.checked; }).length; bar.hidden = n === 0; cnt.textContent = n; if (all) { all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; } };
 boxes.forEach(function (b) { b.addEventListener('change', upd); });
 if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); upd(); });
 $('[data-clear]', bulk).addEventListener('click', function () { boxes.forEach(function (b) { b.checked = false; }); upd(); });
 bs.addEventListener('change', function () { br.hidden = bs.value !== 'lost'; br.required = bs.value === 'lost'; });
 var per = $('[data-per]');
 if (per) per.addEventListener('change', function () { var u = new URL(location.href); u.searchParams.set('per', per.value); u.searchParams.delete('page'); location.href = u.toString(); });
 }
 var sf = $('[data-stage-form]');
 if (sf) {
 var ov = {}; try { ov = JSON.parse(sf.getAttribute('data-override')); } catch (e) {}
 var st = $('[data-stage]', sf), rs = $('[data-reason]', sf), ob = $('[data-override-box]', sf);
 var sync = function () { var lost = st.value === 'lost'; rs.hidden = !lost; $('select', rs).required = lost; ob.hidden = !ov[st.value]; $('input', ob).required = !!ov[st.value]; };
 st.addEventListener('change', sync); sync();
 }
 $$('[data-tl]').forEach(function (tl) {
 var bs = $$('[data-g]', $('.seg', tl)), items = $$('.tl__i', tl);
 bs.forEach(function (b) { b.addEventListener('click', function () { var g = b.getAttribute('data-g'); bs.forEach(function (x) { var on = x === b; x.classList.toggle('is-on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); }); items.forEach(function (i) { i.hidden = g !== 'all' && i.getAttribute('data-g') !== g; }); }); });
 });
 var ck = $('[data-clock]');
 if (ck && window.Intl) { var f = new Intl.DateTimeFormat('en-GB', { timeZone: ck.getAttribute('data-tz') || 'America/New_York', hour: '2-digit', minute: '2-digit', hour12: false }); var tick = function () { ck.textContent = f.format(new Date()); }; tick(); setInterval(tick, 20000); }
 /* Panel «Filtros» (fase AR, compartido por Leads, Tabla, Calendario, Cronología, Prospectos, Actividad y Reportes): botón que abre un panel con los controles; elegir un valor lo aplica; Esc o clic fuera lo cierra */
 $$('[data-fpop]').forEach(function (pop) {
  var btn = $('.fpop__b', pop), form = pop.closest('form') || $('form', pop);
  if (!btn) return;
  var dirty = false;   // fase BB: casillas de varias opciones marcadas sin aplicar todavía
  var set = function (open, focusBtn) {
   if (open) $$('[data-fpop].is-open').forEach(function (o) { if (o !== pop) { o.classList.remove('is-open'); $('.fpop__b', o).setAttribute('aria-expanded', 'false'); } });
   pop.classList.toggle('is-open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false');
   if (!open && dirty && form) { dirty = false; if (form.requestSubmit) form.requestSubmit(); else form.submit(); return; }
   if (open) { var first = $('select,input:not([type=hidden]),button.dp', $('.fpop__p', pop)); if (first) first.focus(); } else if (focusBtn) btn.focus();
  };
  btn.addEventListener('click', function () { set(!pop.classList.contains('is-open')); });
  pop.addEventListener('keydown', function (e) { if (e.key === 'Escape' && pop.classList.contains('is-open') && !e.defaultPrevented) { e.stopPropagation(); set(false, true); } });
  D.addEventListener('click', function (e) { if (pop.classList.contains('is-open') && !pop.contains(e.target) && !(e.target.closest && e.target.closest('.dpk'))) set(false); });
  if (!form || pop.hasAttribute('data-manual')) return;
  var go = function () { if (form.requestSubmit) form.requestSubmit(); else form.submit(); };
  $$('select,input[type=checkbox],input[type=date]', $('.fpop__p', pop)).forEach(function (c) { if (!c.closest('[data-ms]')) c.addEventListener('change', go); });
  /* fase BB: en los filtros de varias opciones se marcan varias casillas seguidas; se aplican al cerrar el panel (clic fuera o Esc) o con «Aplicar» */
  var ms = $$('[data-ms]', pop);
  ms.forEach(function (d) { d.addEventListener('ms:change', function () { dirty = true; }); });
  $$('[data-apply]', pop).forEach(function (b) { b.hidden = !ms.length; });
 });
 /* Selector de varias opciones (fase BB, Ui::multi): <details> con casillas. Resume lo elegido en el botón, se cierra con Esc o clic fuera
    y avisa con «ms:change» (el panel Filtros aplica al cerrarse); con data-recount, al cerrarse tras un cambio pulsa «Contar destinatarios». */
 var msAll = $$('[data-ms]');
 msAll.forEach(function (d) {
  var out = $('[data-ms-v]', d), all = d.getAttribute('data-all') || 'Todas', changed = false;
  $$('input[type=checkbox]', d).forEach(function (c) { c.addEventListener('change', function () {
   var on = $$('input:checked', d).map(function (x) { return x.parentNode.querySelector('span').textContent; });
   out.textContent = !on.length ? all : (on.length <= 2 ? on.join(', ') : on[0] + ' y ' + (on.length - 1) + ' más');
   d.classList.toggle('is-on', on.length > 0); changed = true;
   d.dispatchEvent(new CustomEvent('ms:change', { bubbles: true }));
  }); });
  d.addEventListener('keydown', function (e) { if (e.key === 'Escape' && d.open) { e.preventDefault(); d.open = false; $('summary', d).focus(); } });
  d.addEventListener('toggle', function () {
   if (d.open) { msAll.forEach(function (o) { if (o !== d && o.open) o.open = false; }); return; }
   if (changed && d.hasAttribute('data-recount')) { changed = false; var cb = $('[data-count-btn]'); if (cb) cb.click(); }
  });
 });
 if (msAll.length) D.addEventListener('click', function (e) { msAll.forEach(function (d) { if (d.open && !d.contains(e.target)) d.open = false; }); });
 /* formularios de un solo control (p. ej. Responsable de la ficha): elegir ya guarda; el botón queda para quien no tiene JS */
 $$('form[data-autosubmit]').forEach(function (form) {
  $$('[data-apply]', form).forEach(function (b) { b.hidden = true; });
  $$('select', form).forEach(function (c) { c.addEventListener('change', function () { if (form.requestSubmit) form.requestSubmit(); else form.submit(); }); });
 });
 /* sin parámetros vacíos en la URL (?q=&us=…) en los formularios de filtros GET */
 $$('form[data-fclean]').forEach(function (form) { form.addEventListener('submit', function () {
  /* fase BB: cada filtro de varias opciones viaja como UN parámetro con las opciones separadas por comas (t=hot,warm), no como t[]=…&t[]=… */
  $$('[data-ms]', form).forEach(function (d) {
   var boxes = $$('input[type=checkbox]', d), on = boxes.filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
   if (!boxes.length) return;
   boxes.forEach(function (c) { c.disabled = true; });
   if (on.length) { var h = D.createElement('input'); h.type = 'hidden'; h.setAttribute('data-ms-h', ''); h.name = boxes[0].name.replace(/\[\]$/, ''); h.value = on.join(','); d.appendChild(h); }
  });
  $$('input[name],select[name]', form).forEach(function (el) { if (el.value === '' || (el.type === 'checkbox' && !el.checked)) el.disabled = true; });
 }); });
 /* al volver con «Atrás» (bfcache) el formulario conserva los campos desactivados al enviar: se reactivan */
 window.addEventListener('pageshow', function (e) { if (!e.persisted) return; $$('form[data-fclean]').forEach(function (form) { $$('[data-ms-h]', form).forEach(function (h) { h.remove(); }); $$('input[name],select[name]', form).forEach(function (el) { el.disabled = false; }); }); });
})();
