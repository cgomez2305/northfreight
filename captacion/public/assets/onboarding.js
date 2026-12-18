/* NorthStar Captación · recorrido de bienvenida (/bienvenida, fase BF). Un paso a la vez: Siguiente, Atrás, puntos y flechas del teclado.
   El paso va en el hash (#ob-3) para que Atrás del navegador y recargar funcionen. Sin JS: todos los pasos seguidos, con el botón «Empezar a trabajar» al final. */
(function () {
  'use strict';
  var root = document.querySelector('[data-ob]');
  if (!root) return;
  var steps = Array.prototype.slice.call(root.querySelectorAll('[data-ob-step]'));
  var dots = Array.prototype.slice.call(root.querySelectorAll('[data-ob-go]'));
  var nav = root.querySelector('[data-ob-nav]'), prev = root.querySelector('[data-ob-prev]'), next = root.querySelector('[data-ob-next]');
  var count = root.querySelector('[data-ob-count]'), dotsBox = root.querySelector('[data-ob-dots]');
  var n = steps.length, cur = 0;
  if (!n || !nav) return;
  root.classList.add('js-ob');
  nav.hidden = false;
  if (dotsBox) dotsBox.hidden = false;
  var reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

  function show(i, focus) {
    cur = Math.max(0, Math.min(n - 1, i));
    steps.forEach(function (s, k) { s.classList.toggle('is-on', k === cur); });
    dots.forEach(function (d, k) {
      d.classList.toggle('is-past', k < cur);
      if (k === cur) d.setAttribute('aria-current', 'step'); else d.removeAttribute('aria-current');
    });
    if (count) count.textContent = 'Paso ' + (cur + 1) + ' de ' + n;
    prev.hidden = cur === 0;
    next.hidden = cur === n - 1;   // el último paso tiene su propio botón «Empezar a trabajar»
    nav.classList.toggle('is-end', cur === n - 1);
    try { history.replaceState(null, '', '#ob-' + (cur + 1)); } catch (e) {}
    if (focus) {
      var t = steps[cur].querySelector('.ob-t');
      if (t) t.focus({ preventScroll: true });
      root.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' });
    }
  }

  prev.addEventListener('click', function () { show(cur - 1, true); });
  next.addEventListener('click', function () { show(cur + 1, true); });
  dots.forEach(function (d, k) { d.addEventListener('click', function () { show(k, true); }); });
  document.addEventListener('keydown', function (e) {
    var tag = (e.target && e.target.tagName) || '';
    if (e.altKey || e.ctrlKey || e.metaKey || /INPUT|TEXTAREA|SELECT/.test(tag)) return;
    if (e.key === 'ArrowRight') { e.preventDefault(); show(cur + 1, true); }
    if (e.key === 'ArrowLeft') { e.preventDefault(); show(cur - 1, true); }
  });
  var m = /^#ob-(\d+)$/.exec(location.hash || '');
  show(m ? parseInt(m[1], 10) - 1 : 0, false);
})();
