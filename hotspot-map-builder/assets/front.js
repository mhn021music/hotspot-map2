(function () {
  'use strict';
  var groups = {};
  var ro = null;
  var io = null;

  function qa(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }

  function setOn(list, on) {
    if (!list) return;
    for (var i = 0; i < list.length; i++) {
      var el = list[i];
      el.classList.toggle('is-active', on);
      if (el.tagName === 'BUTTON') el.setAttribute('aria-pressed', on ? 'true' : 'false');
    }
  }

  function cardMap(info) {
    var m = {};
    qa(info, '.hmb-card').forEach(function (c) { m[c.getAttribute('data-i')] = c; });
    return m;
  }

  /* فقط عناصری که واقعاً تغییر می‌کنند به‌روز می‌شوند (نه همه) */
  function activate(id, idx, user) {
    var g = groups[id];
    if (!g) return;
    var prev = g.active;
    g.active = idx;

    if (prev !== idx) {
      setOn(g.map[prev], false);
      setOn(g.map[idx], true);
    }

    g.infos.forEach(function (info) {
      var cm = info._hmbCards || (info._hmbCards = cardMap(info));
      if (cm[prev]) cm[prev].hidden = true;
      if (cm[idx]) cm[idx].hidden = false;
      var empty = info.querySelector('.hmb-empty');
      if (empty) empty.hidden = idx > -1;
      // وقتی چیزی انتخاب نشده، کل پنل نامرئی است (مگر «نمایش پنل خالی» روشن باشد)
      info.hidden = idx < 0 && info.getAttribute('data-empty') !== '1';
    });

    // موبایل: بعد از کلیک روی نقطه، صفحه به پنل اطلاعات (هر جای صفحه که باشد) اسکرول شود
    if (user && idx > -1 && window.innerWidth < 768) {
      var info = g.infos.filter(function (n) { return n.getAttribute('data-scroll') === '1'; })[0];
      if (info) {
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.requestAnimationFrame(function () {
          info.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
        });
      }
    }
  }

  function setUnit(el, w) { el.style.setProperty('--hmb-u', (w / 100) + 'px'); }

  /* اندازه‌گیری بدون «layout اجباری»: ResizeObserver خودش بعد از چیدمان صدا زده می‌شود */
  function watchSizes() {
    var imgs = qa(document, '.hmb-img');
    if ('ResizeObserver' in window) {
      if (!ro) ro = new ResizeObserver(function (en) { en.forEach(function (x) { setUnit(x.target, x.contentRect.width); }); });
      imgs.forEach(function (el) { ro.observe(el); });
    } else {
      var run = function () { imgs.forEach(function (el) { setUnit(el, el.getBoundingClientRect().width || 800); }); };
      run();
      window.addEventListener('resize', run, { passive: true });
    }
  }

  /* انیمیشن چشمک‌زن وقتی تصویر در دید نیست متوقف می‌شود (مصرف CPU/باتری کمتر، ظاهر بدون تغییر) */
  function watchVisibility() {
    if (!('IntersectionObserver' in window)) return;
    if (!io) io = new IntersectionObserver(function (en) {
      en.forEach(function (x) { x.target.classList.toggle('hmb-off', !x.isIntersecting); });
    }, { rootMargin: '120px' });
    qa(document, '.hmb-wrap').forEach(function (el) { io.observe(el); });
  }

  function init() {
    var old = groups;
    groups = {};
    qa(document, '.hmb-wrap[data-hmb]').forEach(function (el) {
      var id = el.getAttribute('data-hmb');
      var g = groups[id] || (groups[id] = { stages: [], infos: [], map: {}, active: -1 });
      g.stages.push(el);
      qa(el, '[data-i]').forEach(function (n) {
        var k = n.getAttribute('data-i');
        (g.map[k] = g.map[k] || []).push(n);
      });
    });
    qa(document, '.hmb-info[data-hmb-for]').forEach(function (el) {
      var id = el.getAttribute('data-hmb-for');
      (groups[id] = groups[id] || { stages: [], infos: [], map: {}, active: -1 }).infos.push(el);
    });

    var inEditor = document.body && document.body.classList.contains('elementor-editor-active');
    Object.keys(groups).forEach(function (id) {
      var g = groups[id];
      var keep = old[id] && old[id].active > -1 ? old[id].active : -1;
      var auto = g.stages.some(function (s) { return s.getAttribute('data-auto') === '1'; });
      if (keep > -1) activate(id, keep, false);
      else if (auto || (inEditor && g.infos.length)) activate(id, 0, false);
    });

    watchSizes();
    watchVisibility();
  }

  document.addEventListener('click', function (e) {
    var cl = e.target.closest ? e.target.closest('.hmb-info .hmb-close') : null;
    if (cl) {
      var box = cl.closest('.hmb-info');
      var gid = box && box.getAttribute('data-hmb-for');
      if (gid && groups[gid]) activate(gid, -1, false);
      return;
    }
    var el = e.target.closest ? e.target.closest('.hmb-wrap [data-i]') : null;
    if (!el) return;
    var wrap = el.closest('.hmb-wrap');
    var id = wrap && wrap.getAttribute('data-hmb');
    if (!id || !groups[id]) return;
    var idx = parseInt(el.getAttribute('data-i'), 10);
    if (isNaN(idx)) return;
    activate(id, idx, true);
  });

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
  window.addEventListener('elementor/frontend/init', function () { setTimeout(init, 300); });
})();
