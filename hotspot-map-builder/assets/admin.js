(function () {
  'use strict';
  var box = document.getElementById('hmb-box');
  if (!box) return;

  var D = window.HMB_ED || { cats: [] };
  var input = document.getElementById('hmb-data');
  var imgInput = document.getElementById('hmb-image');
  var canvas = document.getElementById('hmb-canvas');
  var layer = document.getElementById('hmb-layer');
  var imgEl = document.getElementById('hmb-img');
  var noimg = document.getElementById('hmb-noimg');
  var listEl = document.getElementById('hmb-list');
  var formEl = document.getElementById('hmb-form');
  var addBtn = document.getElementById('hmb-add');
  var NS = 'http://www.w3.org/2000/svg';

  var state = [];
  try { state = JSON.parse(input.value) || []; } catch (e) { state = []; }
  if (!Array.isArray(state)) state = [];
  var sel = state.length ? 0 : -1;
  var addMode = false;
  var drag = null;
  var catQuery = '';

  /* دسته‌ها: slug -> {name, depth} و datalist برای آیتم‌های اضافه */
  var catInfo = {};
  var dl = document.getElementById('hmb-cats');
  D.cats.forEach(function (c) {
    catInfo[c[0]] = { name: c[1], depth: c[2] || 0 };
    var o = document.createElement('option');
    o.value = c[0];
    o.label = c[1];
    dl.appendChild(o);
  });

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function clamp(v) { return Math.max(0, Math.min(100, v)); }
  function r2(v) { return Math.round(v * 100) / 100; }
  function persist() { input.value = JSON.stringify(state); }

  function pos(e) {
    var b = canvas.getBoundingClientRect();
    return { x: clamp(((e.clientX - b.left) / b.width) * 100), y: clamp(((e.clientY - b.top) / b.height) * 100) };
  }

  function normalize(h) {
    h.x = +h.x || 0; h.y = +h.y || 0; h.lx = +h.lx || 0; h.ly = +h.ly || 0;
    h.label = h.label || ''; h.sub = h.sub || ''; h.title = h.title || ''; h.desc = h.desc || '';
    h.line = h.line ? 1 : 0;
    if (!Array.isArray(h.cats)) h.cats = h.cat ? [h.cat] : [];
    delete h.cat;
    h.show_sub = (h.show_sub === undefined) ? 1 : (h.show_sub ? 1 : 0);
    h.show_products = h.show_products ? 1 : 0;
    h.max = (h.max === undefined || h.max === '') ? 8 : (+h.max || 0);
    h.area = h.area || {};
    h.area.on = h.area.on ? 1 : 0;
    h.area.x = +h.area.x || 0; h.area.y = +h.area.y || 0;
    h.area.w = +h.area.w || 12; h.area.h = +h.area.h || 12;
    h.items = Array.isArray(h.items) ? h.items : [];
    return h;
  }
  state.forEach(normalize);

  /* ------------------------------------------------------------ canvas */
  function mk(cls, css) {
    var d = document.createElement('div');
    d.className = cls;
    if (css) { for (var k in css) d.style[k] = css[k]; }
    return d;
  }

  function renderCanvas() {
    layer.innerHTML = '';
    var svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('viewBox', '0 0 100 100');
    svg.setAttribute('preserveAspectRatio', 'none');
    svg.setAttribute('class', 'hmb-ed-lines');
    layer.appendChild(svg);

    state.forEach(function (h, i) {
      var on = i === sel;
      if (h.area.on) {
        var a = mk('hmb-ed-area' + (on ? ' sel' : ''), { left: h.area.x + '%', top: h.area.y + '%', width: h.area.w + '%', height: h.area.h + '%' });
        a.setAttribute('data-drag', 'area'); a.setAttribute('data-i', i);
        var rs = mk('hmb-ed-rs');
        rs.setAttribute('data-drag', 'resize'); rs.setAttribute('data-i', i);
        a.appendChild(rs);
        layer.appendChild(a);
      }
      if (h.line && h.label) {
        var ln = document.createElementNS(NS, 'line');
        ln.setAttribute('x1', h.x); ln.setAttribute('y1', h.y);
        ln.setAttribute('x2', h.lx); ln.setAttribute('y2', h.ly);
        ln.setAttribute('vector-effect', 'non-scaling-stroke');
        if (on) ln.setAttribute('class', 'sel');
        svg.appendChild(ln);
      }
    });
    state.forEach(function (h, i) {
      var on = i === sel;
      if (h.label) {
        var l = mk('hmb-ed-label' + (on ? ' sel' : ''), { left: h.lx + '%', top: h.ly + '%' });
        l.textContent = h.label;
        l.setAttribute('data-drag', 'label'); l.setAttribute('data-i', i);
        layer.appendChild(l);
      }
      var d = mk('hmb-ed-dot' + (on ? ' sel' : ''), { left: h.x + '%', top: h.y + '%' });
      d.textContent = i + 1;
      d.setAttribute('data-drag', 'dot'); d.setAttribute('data-i', i);
      layer.appendChild(d);
    });
  }

  /* -------------------------------------------------------------- list */
  function renderList() {
    if (!state.length) { listEl.innerHTML = '<span class="hmb-muted">هنوز نقطه‌ای ندارید.</span>'; return; }
    listEl.innerHTML = state.map(function (h, i) {
      var t = h.label || h.title || 'بدون عنوان';
      return '<button type="button" class="button' + (i === sel ? ' button-primary' : '') + '" data-sel="' + i + '">' + (i + 1) + '. ' + esc(t) + '</button>';
    }).join('');
  }

  /* ------------------------------------------------- category picker */
  function renderPicker() {
    var h = state[sel];
    var selBox = document.getElementById('hmb-sel');
    var listBox = document.getElementById('hmb-catlist');
    if (!h || !selBox || !listBox) return;

    selBox.innerHTML = h.cats.length ? h.cats.map(function (slug, k) {
      var n = catInfo[slug] ? catInfo[slug].name : slug;
      return '<div class="hmb-chip"><span class="n">' + (k + 1) + '. ' + esc(n) + '</span>' +
        '<button type="button" title="بالا" data-act="cat-up" data-s="' + esc(slug) + '">▲</button>' +
        '<button type="button" title="پایین" data-act="cat-down" data-s="' + esc(slug) + '">▼</button>' +
        '<button type="button" title="حذف" data-act="cat-rm" data-s="' + esc(slug) + '">×</button></div>';
    }).join('') : '<span class="hmb-muted">هنوز دسته‌ای انتخاب نشده. از لیست زیر تیک بزنید.</span>';

    var q = catQuery.trim().toLowerCase();
    var out = '';
    D.cats.forEach(function (c) {
      if (q && c[1].toLowerCase().indexOf(q) === -1 && c[0].toLowerCase().indexOf(q) === -1) return;
      out += '<label style="padding-inline-start:' + ((c[2] || 0) * 16) + 'px"><input type="checkbox" data-cat="' + esc(c[0]) + '"' +
        (h.cats.indexOf(c[0]) > -1 ? ' checked' : '') + '> ' + (c[2] ? '— ' : '') + esc(c[1]) + '</label>';
    });
    listBox.innerHTML = out || '<span class="hmb-muted">دسته‌ای پیدا نشد (آیا ووکامرس فعال است؟).</span>';
  }

  /* -------------------------------------------------------------- form */
  function renderForm() {
    var h = state[sel];
    if (!h) {
      formEl.innerHTML = '<p class="hmb-muted">یک نقطه را انتخاب کنید یا «افزودن نقطه» را بزنید و روی تصویر کلیک کنید.</p>';
      return;
    }
    function help(t) { return '<p class="hmb-help">' + t + '</p>'; }
    var html = '<h4>نقطه ' + (sel + 1) + '</h4>';

    html += '<label class="f">متن برچسب روی تصویر <input type="text" data-k="label" value="' + esc(h.label) + '"></label>';
    html += help('نوشته‌ای که کنار نقطه، داخل یک کادر کرم‌رنگ روی عکس دیده می‌شود (مثلاً «یونیت زیر سینک»). اگر خالی بگذارید، برچسب و خط اتصال نمایش داده نمی‌شود و فقط خود نقطه می‌ماند.');

    html += '<label class="f">زیرعنوان برچسب (اختیاری) <input type="text" data-k="sub" value="' + esc(h.sub) + '"></label>';
    html += help('یک خط کوچک‌تر زیر نوشته برچسب (مثلاً «جای یخچال / انباری»). لازم نیست.');

    html += '<label class="chk"><input type="checkbox" data-k="line"' + (h.line ? ' checked' : '') + '> خط اتصال بین نقطه و برچسب</label>';
    html += help('<strong>اگر تیک بخورد:</strong> یک خط باریک نقطه را به برچسبش وصل می‌کند. وقتی برچسب را دورتر از نقطه گذاشته‌اید (تا روی بخش‌های مهم عکس نیفتد) این خط معلوم می‌کند برچسب مال کدام نقطه است.<br><strong>اگر نه:</strong> برچسب بدون خط و تنها نمایش داده می‌شود.');

    html += '<label class="chk"><input type="checkbox" data-ak="on"' + (h.area.on ? ' checked' : '') + '> کادر قابل‌کلیک دور این بخش از عکس</label>';
    html += help('<strong>اگر تیک بخورد:</strong> یک مستطیل نامرئی روی تصویر می‌افتد (آن را روی عکس بکشید و از دایره آبی گوشه پایین‌راستش اندازه‌اش را تنظیم کنید؛ مثلاً دور یک کابینت). کاربر می‌تواند به‌جای نقطه، روی کل آن بخش کلیک کند، و بعد از انتخاب، دور همان بخش یک کادر رنگی می‌افتد.<br><strong>اگر نه:</strong> فقط نقطه و برچسب قابل‌کلیک‌اند.');

    html += '<hr>';
    html += '<div class="hmb-catpick"><strong>دسته‌بندی‌های نمایشی این نقطه</strong>';
    html += help('اینجا مشخص می‌کنید وقتی کاربر روی این نقطه کلیک می‌کند، اطلاعات کدام دسته‌های فروشگاه در پنل نشان داده شود. هر تعداد دسته می‌توانید تیک بزنید (یکی، پنج، ده…) و با ▲ و ▼ ترتیب نمایششان را عوض کنید. همه‌چیز (تعداد، زیردسته‌ها، محصولات) خودکار از ووکامرس خوانده می‌شود و با تغییر فروشگاه شما خودش به‌روز می‌شود. اگر هیچ دسته‌ای انتخاب نکنید، فقط عنوان، توضیح و آیتم‌های اضافه نشان داده می‌شود.');
    html += '<div class="hmb-sel" id="hmb-sel"></div>' +
      '<input type="search" id="hmb-catq" placeholder="جستجوی دسته‌بندی…" value="' + esc(catQuery) + '">' +
      '<div class="hmb-catlist" id="hmb-catlist"></div></div>';
    html += help('هر دسته‌ای که تیک بزنید یک «بلوک» در پنل می‌گیرد. این بلوک همیشه یک دکمه بزرگ «مشاهده همه [نام دسته]» با تعداد کل محصولات دارد که کاربر را به صفحه آن دسته در فروشگاه می‌برد. دو گزینه زیر مشخص می‌کنند چه چیزهای دیگری زیر آن دکمه بیاید:');

    html += '<label class="chk"><input type="checkbox" data-k="show_sub"' + (h.show_sub ? ' checked' : '') + '> نمایش زیردسته‌ها (با تعداد محصول هر کدام)</label>';
    html += help('<strong>اگر تیک بخورد:</strong> زیر دکمه، زیردسته‌های آن دسته به‌صورت ردیف نمایش داده می‌شود؛ مثلاً «سبد سیب و پیاز — ۳ محصول». کاربر با کلیک روی هر ردیف به صفحه همان زیردسته در فروشگاه می‌رود. این بخش <strong>محصول</strong> نشان نمی‌دهد، فقط فهرست دسته‌هاست.<br><strong>اگر نه:</strong> زیردسته‌ها نمایش داده نمی‌شوند.');

    html += '<label class="chk"><input type="checkbox" data-k="show_products"' + (h.show_products ? ' checked' : '') + '> نمایش خود محصولات (تصویر، نام و قیمت)</label>';
    html += help('<strong>اگر تیک بخورد:</strong> خودِ محصولات داخل آن دسته و همه زیردسته‌هایش فهرست می‌شوند؛ هر ردیف یک محصول با تصویر کوچک، نام و قیمت. کاربر با کلیک روی هر ردیف به صفحه همان محصول می‌رود.<br><strong>اگر نه:</strong> هیچ محصولی نمایش داده نمی‌شود.');

    html += '<label class="f">حداکثر تعداد محصول برای هر دسته <input type="number" min="0" max="100" data-k="max" value="' + esc(h.max) + '"></label>';
    html += help('فقط وقتی «نمایش خود محصولات» روشن است اثر دارد. مثلاً ۸ یعنی از هر دسته حداکثر ۸ محصول نشان داده شود. ۰ = همه محصولات (حداکثر ۱۰۰). عدد بزرگ پنل را بلند و صفحه را کمی سنگین‌تر می‌کند.');

    html += '<hr>';
    html += '<label class="f">عنوان پنل <input type="text" data-k="title" value="' + esc(h.title) + '"></label>';
    html += help('عنوان بزرگ بالای پنل. اگر خالی بگذارید: وقتی فقط یک دسته انتخاب کرده‌اید، نام همان دسته نوشته می‌شود؛ و وقتی چند دسته انتخاب کرده‌اید، متن برچسب این نقطه.');

    html += '<label class="f">توضیح پنل (اختیاری) <textarea rows="3" data-k="desc">' + esc(h.desc) + '</textarea></label>';
    html += help('یک پاراگراف کوتاه زیر عنوان پنل. مثلاً «جاشوینده، سطل زباله و سبد برای فضای زیر سینک». لازم نیست.');

    html += '<hr><strong>آیتم‌های اضافه (اختیاری)</strong>';
    html += help('ردیف‌های ساده‌ای که بعد از بلوک دسته‌ها، پایین پنل می‌آیند. <strong>فرقش با بالا:</strong> دسته‌های انتخاب‌شده در بالا هر کدام یک بلوک کامل (دکمه، زیردسته‌ها، محصولات) می‌سازند، ولی یک آیتم اضافه فقط <strong>یک ردیف</strong> است. دو نوع دارد: «دسته ووکامرس» (یک ردیف با نام و تعداد محصول یک دسته و لینکش، که می‌توانید عنوان و لینکش را دستی عوض کنید) یا «دستی» (هر عنوان، لینک و متنی که خودتان بنویسید، مثل «مشاوره تلفنی»). اگر لازم ندارید، خالی بگذارید.');

    h.items.forEach(function (it, j) {
      html += '<div class="hmb-item" data-j="' + j + '">';
      html += '<div class="hmb-item-top"><select data-ik="mode">' +
        '<option value="cat"' + (it.mode !== 'manual' ? ' selected' : '') + '>دسته ووکامرس (تعداد خودکار)</option>' +
        '<option value="manual"' + (it.mode === 'manual' ? ' selected' : '') + '>دستی</option></select>' +
        '<button type="button" class="button-link button-link-delete" data-act="del-item" data-j="' + j + '">حذف</button></div>';
      if (it.mode === 'manual') {
        html += '<input type="text" data-ik="title" placeholder="عنوان" value="' + esc(it.title) + '">';
        html += '<input type="text" data-ik="url" placeholder="لینک" value="' + esc(it.url) + '">';
        html += '<input type="text" data-ik="text" placeholder="متن کنار آیتم (اختیاری)" value="' + esc(it.text) + '">';
      } else {
        html += '<input type="text" list="hmb-cats" data-ik="slug" placeholder="اسلاگ دسته (از لیست انتخاب کنید)" value="' + esc(it.slug) + '">';
        html += '<input type="text" data-ik="title" placeholder="عنوان (خالی = نام دسته)" value="' + esc(it.title) + '">';
        html += '<input type="text" data-ik="url" placeholder="لینک (خالی = لینک دسته)" value="' + esc(it.url) + '">';
      }
      html += '</div>';
    });

    html += help('«+ آیتم» یک ردیف اضافه می‌کند. «کپی نقطه» یک نسخه از همین نقطه با همه تنظیماتش می‌سازد (کنار آن)، که برای نقطه‌های مشابه سریع‌تر است. «حذف نقطه» این نقطه را کامل پاک می‌کند.');
    html += '<div class="acts">' +
      '<button type="button" class="button" data-act="add-item">+ آیتم</button>' +
      '<button type="button" class="button" data-act="dup">کپی نقطه</button>' +
      '<button type="button" class="button button-link-delete" data-act="del">حذف نقطه</button></div>';
    formEl.innerHTML = html;
    renderPicker();
  }

  function renderAll() { renderCanvas(); renderList(); renderForm(); persist(); }

  function select(i) {
    if (i === sel) return;
    sel = i;
    renderAll();
  }

  /* --------------------------------------------------------- add point */
  function setAddMode(on) {
    addMode = on;
    canvas.classList.toggle('add-mode', on);
    addBtn.textContent = on ? 'روی تصویر کلیک کنید… (لغو)' : '+ افزودن نقطه';
  }

  function addPoint(p) {
    var ly = p.y > 15 ? p.y - 9 : p.y + 9;
    var h = normalize({
      x: r2(p.x), y: r2(p.y), label: 'نقطه ' + (state.length + 1), lx: r2(p.x), ly: r2(ly), line: 1,
      area: { on: 0, x: r2(clamp(p.x - 6)), y: r2(clamp(p.y - 6)), w: 12, h: 12 },
      cats: [], title: '', desc: '', items: []
    });
    state.push(h);
    sel = state.length - 1;
    setAddMode(false);
    renderAll();
  }

  addBtn.addEventListener('click', function () { setAddMode(!addMode); });

  /* -------------------------------------------------------------- drag */
  canvas.addEventListener('pointerdown', function (e) {
    if (e.button !== 0) return;
    var t = e.target.closest('[data-drag]');
    if (addMode && !t) { addPoint(pos(e)); e.preventDefault(); return; }
    if (!t) return;
    var i = parseInt(t.getAttribute('data-i'), 10);
    var h = state[i];
    if (!h) return;
    e.preventDefault();
    drag = { type: t.getAttribute('data-drag'), i: i, p0: pos(e), o: JSON.parse(JSON.stringify(h)) };
    if (i !== sel) { sel = i; renderAll(); }
  });

  document.addEventListener('pointermove', function (e) {
    if (!drag) return;
    var h = state[drag.i];
    var p = pos(e);
    var dx = p.x - drag.p0.x, dy = p.y - drag.p0.y;
    if (drag.type === 'dot') {
      h.x = r2(clamp(drag.o.x + dx)); h.y = r2(clamp(drag.o.y + dy));
    } else if (drag.type === 'label') {
      h.lx = r2(clamp(drag.o.lx + dx)); h.ly = r2(clamp(drag.o.ly + dy));
    } else if (drag.type === 'area') {
      h.area.x = r2(Math.max(0, Math.min(100 - h.area.w, drag.o.area.x + dx)));
      h.area.y = r2(Math.max(0, Math.min(100 - h.area.h, drag.o.area.y + dy)));
    } else if (drag.type === 'resize') {
      h.area.w = r2(Math.max(2, Math.min(100 - h.area.x, drag.o.area.w + dx)));
      h.area.h = r2(Math.max(2, Math.min(100 - h.area.y, drag.o.area.h + dy)));
    }
    renderCanvas();
    persist();
  });

  function endDrag() { if (drag) { drag = null; persist(); } }
  document.addEventListener('pointerup', endDrag);
  document.addEventListener('pointercancel', endDrag);

  /* ------------------------------------------------------------- list */
  listEl.addEventListener('click', function (e) {
    var b = e.target.closest('[data-sel]');
    if (b) select(parseInt(b.getAttribute('data-sel'), 10));
  });

  /* ------------------------------------------------------------- form */
  function onEdit(e) {
    var t = e.target, h = state[sel];
    if (!h) return;

    if (t.id === 'hmb-catq') { catQuery = t.value; renderPicker(); return; }
    if (t.hasAttribute('data-cat')) {
      var sl = t.getAttribute('data-cat'), at = h.cats.indexOf(sl);
      if (t.checked && at === -1) h.cats.push(sl);
      if (!t.checked && at > -1) h.cats.splice(at, 1);
      renderPicker(); persist();
      return;
    }

    var val = t.type === 'checkbox' ? (t.checked ? 1 : 0) : t.value;
    if (t.hasAttribute('data-k')) {
      h[t.getAttribute('data-k')] = val;
      renderCanvas(); renderList(); persist();
    } else if (t.hasAttribute('data-ak')) {
      h.area[t.getAttribute('data-ak')] = val;
      renderCanvas(); persist();
    } else if (t.hasAttribute('data-ik')) {
      var item = t.closest('.hmb-item');
      var j = item ? parseInt(item.getAttribute('data-j'), 10) : -1;
      if (j < 0 || !h.items[j]) return;
      h.items[j][t.getAttribute('data-ik')] = val;
      persist();
      if (t.getAttribute('data-ik') === 'mode' && e.type === 'change') renderForm();
    }
  }
  formEl.addEventListener('input', onEdit);
  formEl.addEventListener('change', onEdit);

  formEl.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b) return;
    var h = state[sel];
    if (!h) return;
    var act = b.getAttribute('data-act');

    if (act === 'cat-up' || act === 'cat-down' || act === 'cat-rm') {
      var s2 = b.getAttribute('data-s'), k = h.cats.indexOf(s2);
      if (k < 0) return;
      if (act === 'cat-rm') h.cats.splice(k, 1);
      if (act === 'cat-up' && k > 0) h.cats.splice(k - 1, 0, h.cats.splice(k, 1)[0]);
      if (act === 'cat-down' && k < h.cats.length - 1) h.cats.splice(k + 1, 0, h.cats.splice(k, 1)[0]);
      renderPicker(); persist();
      return;
    }
    if (act === 'add-item') {
      h.items.push({ mode: 'cat', slug: '', title: '', url: '', text: '' });
      renderForm(); persist();
    } else if (act === 'del-item') {
      h.items.splice(parseInt(b.getAttribute('data-j'), 10), 1);
      renderForm(); persist();
    } else if (act === 'dup') {
      var c = JSON.parse(JSON.stringify(h));
      c.x = r2(clamp(c.x + 3)); c.y = r2(clamp(c.y + 3));
      c.lx = r2(clamp(c.lx + 3)); c.ly = r2(clamp(c.ly + 3));
      state.push(c); sel = state.length - 1; renderAll();
    } else if (act === 'del') {
      if (!window.confirm('این نقطه حذف شود؟')) return;
      state.splice(sel, 1);
      sel = state.length ? Math.min(sel, state.length - 1) : -1;
      renderAll();
    }
  });

  /* جلوگیری از ذخیره شدن پست با زدن Enter داخل فیلدها */
  box.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'submit') e.preventDefault();
  });

  /* --------------------------------------------------------- media */
  var frame;
  document.getElementById('hmb-pick').addEventListener('click', function () {
    if (!window.wp || !wp.media) return;
    if (!frame) {
      frame = wp.media({ title: 'انتخاب تصویر', button: { text: 'استفاده از این تصویر' }, multiple: false, library: { type: 'image' } });
      frame.on('select', function () {
        var a = frame.state().get('selection').first().toJSON();
        var url = (a.sizes && a.sizes.large) ? a.sizes.large.url : a.url;
        imgInput.value = a.id;
        imgEl.src = url;
        showEditor(true);
      });
    }
    frame.open();
  });

  function showEditor(has) {
    canvas.style.display = has ? '' : 'none';
    noimg.style.display = has ? 'none' : '';
    addBtn.disabled = !has;
  }

  showEditor(!!imgEl.getAttribute('src'));
  renderAll();
})();
