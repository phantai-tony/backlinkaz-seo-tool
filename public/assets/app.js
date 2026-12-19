/* Small helpers: copy buttons, confirmations, and live progress while a site is being scanned. */
(function () {
  'use strict';
  document.documentElement.classList.add('js');

  // v0.30.0: ô chọn tự gửi form khi đổi (nút Lưu / Lọc chỉ hiện khi không có JavaScript)
  document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
    sel.addEventListener('change', function () { if (sel.form) { sel.form.submit(); } });
  });
  // Nút cần hỏi lại trước khi gửi (xóa, bỏ theo dõi)
  document.querySelectorAll('[data-pj-confirm]').forEach(function (btn) {
    btn.addEventListener('click', function (ev) {
      if (!window.confirm(btn.getAttribute('data-pj-confirm'))) { ev.preventDefault(); }
    });
  });
  // Nút Sửa mở / đóng dòng sửa ngay dưới (không có JavaScript thì tải lại trang với dòng đó mở sẵn)
  document.querySelectorAll('[data-pj-toggle]').forEach(function (a) {
    a.addEventListener('click', function (ev) {
      var row = document.getElementById(a.getAttribute('data-pj-toggle'));
      if (!row) { return; }
      ev.preventDefault();
      row.hidden = !row.hidden;
      a.textContent = row.hidden ? 'Sửa' : 'Đóng';
      if (!row.hidden) { var f = row.querySelector('input:not([type=hidden])'); if (f) { f.focus(); } }
    });
  });
  // v0.30.1: kết nối Google cho từng website trong cửa sổ nhỏ; xong thì trang này tải lại để hiện kết quả.
  // Trình duyệt chặn cửa sổ nhỏ thì đi theo link như bình thường (chuyển cả trang sang Google rồi quay về).
  var gReload = function () { window.location.reload(); };
  try { new BroadcastChannel('bazseo-google').onmessage = gReload; } catch (e) { /* trình duyệt cũ: dùng sự kiện storage */ }
  window.addEventListener('storage', function (ev) { if (ev.key === 'bazseo-google') { gReload(); } });
  document.querySelectorAll('a[data-gpopup]').forEach(function (a) {
    a.addEventListener('click', function (ev) {
      var w = 520, h = 680;
      var left = Math.max(0, (window.screenX || 0) + (window.outerWidth - w) / 2);
      var top = Math.max(0, (window.screenY || 0) + (window.outerHeight - h) / 2);
      var pop = window.open(a.href + (a.href.indexOf('?') < 0 ? '?' : '&') + 'popup=1', 'bazseo-google', 'width=' + w + ',height=' + h + ',left=' + left + ',top=' + top);
      if (pop) { ev.preventDefault(); pop.focus(); }
    });
  });
  // Tới một khung gập (#new): mở khung đó
  var openHash = function () {
    if (!/^#[a-z0-9_-]+$/i.test(window.location.hash)) { return; }
    var el = document.querySelector(window.location.hash);
    if (el && el.tagName === 'DETAILS') { el.open = true; }
  };
  openHash();
  window.addEventListener('hashchange', openHash);

  // Menu bên trái trên điện thoại: nút ở thanh trên mở / đóng; bấm ra ngoài hoặc Esc thì đóng.
  var menuBtn = document.querySelector('.menubtn');
  var setNav = function (open) {
    document.body.classList.toggle('navopen', open);
    if (menuBtn) { menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
  };
  if (menuBtn) {
    menuBtn.addEventListener('click', function (ev) { ev.stopPropagation(); setNav(!document.body.classList.contains('navopen')); });
  }
  // Thu gọn / mở rộng menu bên trái (máy tính); nhớ bằng cookie để trang sau không nhấp nháy
  var fold = document.querySelector('.sidetoggle');
  if (fold) {
    fold.addEventListener('click', function () {
      var mini = !document.body.classList.contains('sidemini');
      document.body.classList.toggle('sidemini', mini);
      document.cookie = 'side=' + (mini ? 'mini; max-age=31536000' : '; max-age=0') + '; path=/; SameSite=Lax';
      var say = mini ? 'Mở rộng menu' : 'Thu gọn menu';
      fold.setAttribute('aria-expanded', mini ? 'false' : 'true');
      fold.setAttribute('title', say);
      var lab = fold.querySelector('span'); if (lab) { lab.textContent = say; }
    });
  }
  // Menu thả xuống (Tạo mới, tài khoản): bấm ra ngoài thì đóng; mở cái này thì đóng cái kia.
  var drops = Array.prototype.slice.call(document.querySelectorAll('details.dropdown'));
  drops.forEach(function (d) {
    d.addEventListener('toggle', function () { if (d.open) { drops.forEach(function (o) { if (o !== d) { o.open = false; } }); } });
  });
  document.addEventListener('click', function (ev) {
    drops.forEach(function (d) { if (d.open && !d.contains(ev.target)) { d.open = false; } });
    var side = document.getElementById('side');
    if (document.body.classList.contains('navopen') && side && !side.contains(ev.target)) { setNav(false); }
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { setNav(false); drops.forEach(function (d) { d.open = false; }); }
    // Ctrl K / Cmd K: tới ô tìm kiếm ở thanh trên
    if ((ev.ctrlKey || ev.metaKey) && (ev.key === 'k' || ev.key === 'K')) {
      var q = document.getElementById('topq');
      if (q) { ev.preventDefault(); q.focus(); q.select(); }
    }
  });

  // Tới từ nút "Tạo mới" (#add, #new): đặt con trỏ vào ô nhập đầu tiên của khung đó.
  if (/^#(add|new)$/.test(window.location.hash)) {
    window.addEventListener('load', function () {
      var first = document.querySelector(window.location.hash + ' textarea, ' + window.location.hash + ' input:not([type=hidden])');
      if (first) { first.focus({ preventScroll: true }); }
    });
  }

  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var field = document.getElementById(btn.getAttribute('data-copy'));
      if (!field) { return; }
      var done = function () {
        var old = btn.textContent;
        btn.textContent = 'Đã chép';
        setTimeout(function () { btn.textContent = old; }, 1600);
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(field.value).then(done, function () { field.select(); });
      } else {
        field.select();
        try { document.execCommand('copy'); done(); } catch (e) { /* the field stays selected for a manual copy */ }
      }
    });
  });

  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.confirm(form.getAttribute('data-confirm'))) { ev.preventDefault(); }
    });
  });

  // v0.37.0: trang có việc đang chạy trên máy chủ tự tải lại sau N giây, trừ khi người dùng đang gõ hoặc đang chọn chữ.
  var auto = document.querySelector('[data-autoreload]');
  if (auto) {
    var secs = Math.max(5, parseInt(auto.getAttribute('data-autoreload'), 10) || 15);
    setInterval(function () {
      var a = document.activeElement;
      var busy = a && (a.tagName === 'TEXTAREA' || a.tagName === 'INPUT' || a.tagName === 'SELECT') && a.value !== '' && a.type !== 'hidden';
      if (busy || String(window.getSelection ? window.getSelection() : '') !== '' || document.hidden) { return; }
      window.location.reload();
    }, secs * 1000);
  }

  // Tick or untick every row of the table a "select all" box sits in.
  document.querySelectorAll('[data-checkall]').forEach(function (box) {
    box.addEventListener('change', function () {
      var table = box.closest('table');
      if (!table) { return; }
      table.querySelectorAll('tbody input[type=checkbox]').forEach(function (c) { c.checked = box.checked; });
    });
  });

  // Folded lists are opened for printing, so a printed report shows every URL.
  var folded = [];
  window.addEventListener('beforeprint', function () {
    folded = Array.prototype.slice.call(document.querySelectorAll('details.difflist:not([open])'));
    folded.forEach(function (d) { d.open = true; });
  });
  window.addEventListener('afterprint', function () { folded.forEach(function (d) { d.open = false; }); });

  // Each call lets the server work on this site for a few seconds, then reports how far it got.
  // First the crawl ("crawl"), then Google's answers about each page ("gsc").
  var scan = document.getElementById('scan');
  if (scan && window.fetch) {
    var text = document.getElementById('scan-text');
    var bar = document.getElementById('scan-bar');
    var mode = scan.getAttribute('data-mode') || 'crawl';
    var fails = 0;
    var show = function (done, all, note) {
      if (text) { text.textContent = done + '/' + all + ' URL' + (note ? ', ' + note : ''); }
      if (bar && all) { bar.style.width = Math.min(100, Math.round(100 * done / all)) + '%'; }
    };
    var tick = function () {
      var body = new URLSearchParams();
      body.set('_csrf', scan.getAttribute('data-csrf'));
      body.set('ajax', '1');
      fetch(scan.getAttribute('data-run'), { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) { throw new Error('http'); } return r.json(); })
        .then(function (d) {
          fails = 0;
          if (mode === 'crawl' && d.busy) { show(d.crawled, d.total, d.note); return setTimeout(tick, 1200); }
          if (mode === 'gsc' && !d.busy && d.gsc_busy) { show(Math.min(d.gsc_checked, d.gsc_total), d.gsc_total, ''); return setTimeout(tick, 2500); }
          window.location.reload();
        })
        .catch(function () {
          fails += 1;
          if (fails < 4) { setTimeout(tick, 5000); } else if (text) { text.textContent = 'Mất kết nối. Tải lại trang để xem tiến độ.'; }
        });
    };
    setTimeout(tick, 800);
  }
})();
// v0.22.1: trên điện thoại, cuộn thanh tab để tab đang mở luôn nằm trong tầm nhìn
(function () {
  var on = document.querySelector('.site-tabs a.on');
  if (on && on.parentNode.scrollWidth > on.parentNode.clientWidth) {
    on.parentNode.scrollLeft = on.offsetLeft - 16;
  }
})();

/* v0.44.0: lọc bảng ngay trên trang (form[data-tf] trỏ tới id bảng; dòng có data-dom, data-n, data-q) */
(function () {
  'use strict';
  var fold = function (s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').trim(); };
  Array.prototype.forEach.call(document.querySelectorAll('form[data-tf]'), function (f) {
    var t = document.getElementById(f.getAttribute('data-tf'));
    if (!t || !t.tBodies[0]) { return; }
    var out = f.querySelector('[data-tf-shown]');
    var run = function () {
      var dom = f.elements.dom ? f.elements.dom.value : '';
      var q = f.elements.q ? fold(f.elements.q.value) : '';
      var min = f.elements.min && f.elements.min.checked;
      var n = 0;
      Array.prototype.forEach.call(t.tBodies[0].rows, function (r) {
        var ok = (!dom || r.getAttribute('data-dom') === dom)
          && (!q || fold(r.getAttribute('data-q') || r.textContent).indexOf(q) > -1)
          && (!min || +(r.getAttribute('data-n') || 0) > 0);
        r.hidden = !ok;
        if (ok) { n++; }
      });
      if (out) { out.textContent = n.toLocaleString('vi-VN'); }
    };
    f.addEventListener('input', run);
    f.addEventListener('change', run);
    f.addEventListener('submit', function (e) { e.preventDefault(); run(); });
    run();
  });
})();

/* v0.45.0: biểu đồ so sánh các sàn, đổi chỉ số bằng nút (data-mchart; mỗi cột có data-v-<chỉ số>) */
(function () {
  'use strict';
  Array.prototype.forEach.call(document.querySelectorAll('[data-mchart]'), function (box) {
    var list = box.querySelector('.ads-bars');
    if (!list) { return; }
    var show = function (m) {
      var bars = Array.prototype.slice.call(list.children);
      var max = 1;
      bars.forEach(function (b) { max = Math.max(max, +(b.getAttribute('data-v-' + m) || 0)); });
      bars.sort(function (a, b) { return (+(b.getAttribute('data-v-' + m) || 0)) - (+(a.getAttribute('data-v-' + m) || 0)); });
      bars.forEach(function (b) {
        var v = +(b.getAttribute('data-v-' + m) || 0);
        var i = b.querySelector('.track i'), val = b.querySelector('.val');
        if (i) { i.style.width = (v / max * 100).toFixed(2) + '%'; }
        if (val) { val.textContent = v.toLocaleString('vi-VN'); }
        list.appendChild(b);
      });
      Array.prototype.forEach.call(box.querySelectorAll('[data-m]'), function (x) {
        var on = x.getAttribute('data-m') === m;
        x.classList.toggle('on', on);
        x.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    };
    Array.prototype.forEach.call(box.querySelectorAll('[data-m]'), function (btn) {
      btn.addEventListener('click', function () { show(btn.getAttribute('data-m')); });
    });
  });
})();
