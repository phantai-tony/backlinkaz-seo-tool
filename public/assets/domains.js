/* Check tên miền: chạy hàng đợi của lô đang mở, tick tên miền, đếm tên trong ô nhập. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var fmt = function (n) { return Number(n).toLocaleString('vi-VN'); };
  var sleep = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };

  // Hộp xác nhận theo nút bấm (data-lc-confirm)
  document.addEventListener('submit', function (ev) {
    var msg = (ev.submitter && ev.submitter.getAttribute('data-lc-confirm')) || ev.target.getAttribute('data-lc-confirm');
    if (msg && !window.confirm(msg)) { ev.preventDefault(); }
  });

  // Trang lô: gọi /domains/{id}/tick liên tục, mỗi lần check vài tên miền
  var box = $('[data-dc-run]');
  if (box && window.fetch) {
    var text = $('[data-dc-text]', box), fill = $('[data-dc-fill]', box), err = $('[data-dc-error]', box);
    var stop = function (msg) { if (err) { err.textContent = msg; err.hidden = false; } if (text) { text.textContent = 'Đã tạm dừng'; } };
    (async function () {
      var fails = 0, idle = 0;
      for (;;) {
        var j;
        try {
          var body = { _csrf: box.getAttribute('data-csrf') }, tb = $('tbody[data-dc-append]');
          if (tb) { body.after = Array.prototype.reduce.call(tb.querySelectorAll('tr[data-dc-row]'), function (m, tr) { return Math.max(m, +tr.getAttribute('data-dc-row')); }, 0); }
          var r = await fetch(box.getAttribute('data-dc-run'), { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new URLSearchParams(body) });
          if ((r.headers.get('content-type') || '').indexOf('application/json') < 0) { stop('Phiên làm việc đã hết hạn. Tải lại trang để chạy tiếp.'); return; }
          j = await r.json();
        } catch (e) {
          if (++fails >= 4) { stop('Không gọi được máy chủ. Tải lại trang để chạy tiếp; công cụ vẫn tự check nền mỗi phút.'); return; }
          await sleep(4000);
          continue;
        }
        fails = 0;
        if (text && j.label) { text.textContent = j.label; }
        if (fill) { fill.style.width = (j.pct || 0) + '%'; }
        // Tên miền mới tìm thấy trong lúc quét: thêm vào cuối bảng
        var tb2 = $('tbody[data-dc-append]');
        if (tb2 && j.newrows && j.newrows.length) {
          var empty = tb2.querySelector('tr:not([data-dc-row])'); if (empty) { empty.remove(); }
          j.newrows.forEach(function (nr) {
            if (tb2.querySelectorAll('tr[data-dc-row]').length >= 200) { return; }
            var tr = document.createElement('tr'), no = tb2.querySelectorAll('tr[data-dc-row]').length + 1;
            tr.setAttribute('data-dc-row', nr.id); tr.setAttribute('data-no', no); tr.innerHTML = nr.html;
            var c = tr.querySelector('.dc-no'); if (c) { c.textContent = no; }
            tr.classList.add('lc-fresh'); tb2.appendChild(tr);
          });
        }
        var kp = $('[data-dc-kpis]'); if (kp && j.kpis) { kp.innerHTML = j.kpis; }
        Object.keys(j.rows || {}).forEach(function (id) {
          var tr = $('tr[data-dc-row="' + id + '"]');
          if (!tr) { return; }
          var old = tr.querySelector('input[name="ids[]"]'), picked = !!(old && old.checked);
          tr.innerHTML = j.rows[id];
          var c = tr.querySelector('input[name="ids[]"]'), no = tr.querySelector('.dc-no');
          if (c) { c.checked = picked; }
          if (no) { no.textContent = tr.getAttribute('data-no') || ''; }
          tr.classList.remove('lc-fresh'); void tr.offsetWidth; tr.classList.add('lc-fresh');
        });
        if (!j.pending) { window.location.reload(); return; }
        if (j.processed) { idle = 0; continue; }
        // Không nhận được tên nào: lượt chạy nền đang giữ, hoặc các tên còn lại hẹn thử lại sau
        if (++idle > 40) { stop('Các tên miền còn lại đang được check nền hoặc hẹn thử lại sau. Tải lại trang sau ít phút để xem kết quả.'); return; }
        await sleep(3000);
      }
    })();
  }

  // Chọn cách xếp
  Array.prototype.forEach.call(document.querySelectorAll('select[data-dc-go]'), function (go) {
    go.addEventListener('change', function () { window.location.href = go.value; });
  });

  // Tick ô đầu dòng
  var bulk = $('form[data-dc-bulk]');
  if (bulk) {
    var bar = $('.lc-bulkbar', bulk), cnt = $('[data-dc-picked]', bulk), all = $('[data-checkall]', bulk);
    var sync = function () {
      var boxes = Array.prototype.slice.call(bulk.querySelectorAll('input[name="ids[]"]'));
      var n = boxes.filter(function (c) { return c.checked; }).length;
      if (cnt) { cnt.textContent = fmt(n); }
      bulk.querySelectorAll('[data-dc-need]').forEach(function (b) { b.disabled = !n; });
      if (bar) { bar.classList.toggle('active', n > 0); }
      if (all) { all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; }
    };
    bulk.addEventListener('change', sync);
    bulk.addEventListener('click', function (ev) {
      var tr = ev.target.closest('tbody tr[data-dc-row]');
      if (!tr || ev.target.closest('a, input, button, select, label')) { return; }
      var c = tr.querySelector('input[name="ids[]"]');
      if (c) { c.checked = !c.checked; sync(); }
    });
    sync();
  }

  // Ô dán tên miền: đếm số dòng
  var ta = $('textarea[data-dc-count]');
  if (ta) {
    var out = document.getElementById(ta.getAttribute('data-dc-count')), base = out ? out.textContent : '';
    ta.addEventListener('input', function () {
      var n = ta.value.split(/[\s,;]+/).filter(Boolean).length;
      var rate = +ta.getAttribute('data-dc-rate') || 1.3;
      if (out) { out.textContent = n ? fmt(n) + ' dòng · khoảng ' + fmt(Math.max(1, Math.ceil(n * rate / 60))) + ' phút để chạy hết · miễn phí. Dòng trùng tự bỏ.' : base; }
    });
  }
})();
