/* Check link & index: chạy hàng đợi của lô đang mở, tick link / nhóm cần check lại, sửa tay kết quả, đếm link trong ô nhập. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var sleep = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };
  var fmt = function (n) { return Number(n).toLocaleString('vi-VN'); };

  // Hộp xác nhận: nút có data-lc-confirm thì hỏi theo nút, không thì theo form có data-lc-confirm.
  // (Form có data-confirm do app.js lo.)
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var btn = ev.submitter;
    var msg = (btn && btn.getAttribute('data-lc-confirm')) || form.getAttribute('data-lc-confirm');
    if (msg && !window.confirm(msg)) { ev.preventDefault(); }
  });

  // Thay nội dung một dòng bằng HTML máy chủ trả về, giữ dấu tick và số thứ tự.
  var swapRow = function (tr, html) {
    var old = tr.querySelector('input[name="ids[]"]'), picked = !!(old && old.checked);
    tr.innerHTML = html;
    var box = tr.querySelector('input[name="ids[]"]'), no = tr.querySelector('.lc-no');
    if (box) { box.checked = picked; }
    if (no) { no.textContent = tr.getAttribute('data-no') || ''; }
    tr.classList.remove('lc-fresh'); void tr.offsetWidth; tr.classList.add('lc-fresh');
  };
  var refresh = function (j) {
    var kp = $('[data-lc-kpis]'); if (kp && j.kpis) { kp.innerHTML = j.kpis; }
    var tabs = $('[data-lc-tabs]'); if (tabs && j.tabs) { tabs.innerHTML = j.tabs; }
  };
  var post = function (url, data) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new URLSearchParams(data) });
  };

  // Trang lô: gọi /batches/{id}/tick liên tục, mỗi lần check một nhóm nhỏ link và nhận lại các dòng vừa có kết quả.
  var box = $('[data-lc-run]');
  if (box && window.fetch) {
    var text = $('[data-lc-text]', box), fill = $('[data-lc-fill]', box), errBox = $('[data-lc-error]', box), track = $('.bar', box);
    var stop = function (msg) {
      if (errBox) { errBox.textContent = msg; errBox.hidden = false; }
      if (text) { text.textContent = 'Đã tạm dừng'; }
    };
    var run = async function () {
      var idle = 0, fails = 0;
      for (;;) {
        var j = null;
        try {
          var r = await post(box.getAttribute('data-lc-run'), { _csrf: box.getAttribute('data-csrf'), v: box.getAttribute('data-v') || '', sc: box.getAttribute('data-sc') || '', sort: box.getAttribute('data-sort') || '', dir: box.getAttribute('data-dir') || '' });
          if (r.status >= 500) { throw new Error('HTTP ' + r.status); }
          // Hết phiên đăng nhập (chuyển về trang đăng nhập) hoặc mã CSRF cũ: máy chủ không trả JSON
          if ((r.headers.get('content-type') || '').indexOf('application/json') < 0) { stop('Phiên làm việc đã hết hạn. Tải lại trang để chạy tiếp.'); return; }
          j = await r.json();
        } catch (e) {
          // Mất mạng hoặc máy chủ trả lỗi: thử lại vài lần rồi dừng (cron vẫn chạy nền)
          if (++fails >= 4) { stop('Không gọi được máy chủ. Tải lại trang để chạy tiếp; công cụ vẫn tự check nền mỗi phút.'); return; }
          await sleep(4000);
          continue;
        }
        fails = 0;
        var total = j.total || +box.getAttribute('data-total') || 0, done = Math.max(0, total - (j.pending || 0));
        if (text) { text.textContent = 'Đang check ' + fmt(done) + '/' + fmt(total) + ' link…'; }
        if (fill) { fill.style.width = (total ? (100 * done / total) : 0).toFixed(1) + '%'; }
        if (track) { track.setAttribute('aria-valuenow', String(done)); }
        refresh(j);
        Object.keys(j.rows || {}).forEach(function (id) {
          var tr = $('tr[data-lc-row="' + id + '"]');
          if (tr) { swapRow(tr, j.rows[id]); }
        });
        if (j.notice && errBox) { errBox.textContent = j.notice; errBox.hidden = false; } // vd. đã tự chuyển sang tài khoản Serper khác
        if (j.error) { stop(j.error); return; }
        if (!j.pending) { window.location.reload(); return; }
        if (j.processed) { idle = 0; continue; }
        // Không nhận được link nào: lượt chạy nền đang giữ các link còn lại
        if (++idle > 40) { stop('Các link còn lại đang được check nền. Tải lại trang sau ít phút để xem kết quả.'); return; }
        await sleep(3000);
      }
    };
    run();
  }

  // Trang danh sách lô: tick nhiều lô rồi xóa một lần
  var batches = $('form[data-lc-batches]');
  if (batches) {
    var bbar = $('.lc-bulkbar', batches), bcnt = $('[data-lc-picked]', batches), bdel = $('[data-lc-batches-del]', batches), ball = $('[data-checkall]', batches);
    var bsync = function () {
      var boxes = Array.prototype.slice.call(batches.querySelectorAll('input[name="ids[]"]'));
      var on = boxes.filter(function (c) { return c.checked; });
      var n = on.length, links = on.reduce(function (t, c) { return t + (parseInt(c.getAttribute('data-links'), 10) || 0); }, 0);
      if (bcnt) { bcnt.textContent = fmt(n); }
      if (bdel) {
        bdel.disabled = !n;
        bdel.textContent = n ? 'Xóa ' + fmt(n) + ' lô đã chọn' : 'Xóa lô đã chọn';
        bdel.setAttribute('data-lc-confirm', 'Xóa ' + fmt(n) + ' lô đã chọn (' + fmt(links) + ' link) cùng toàn bộ kết quả và lịch sử check? Link báo cáo đã gửi khách của các lô này sẽ không mở được nữa. Không hoàn tác được.');
      }
      if (bbar) { bbar.classList.toggle('active', n > 0); }
      if (ball) { ball.checked = n > 0 && n === boxes.length; ball.indeterminate = n > 0 && n < boxes.length; }
      boxes.forEach(function (c) { var tr = c.closest('tr'); if (tr) { tr.classList.toggle('picked', c.checked); } });
    };
    batches.addEventListener('change', bsync);
    bsync();
  }

  // Tick ô đầu dòng để chọn link: check lại, đánh dấu kết quả, xóa.
  var bulk = $('form[data-lc-bulk]');
  if (bulk) {
    var bar = $('.lc-bulkbar', bulk), cnt = $('[data-lc-picked]', bulk), apply = $('[data-lc-bulk-apply]', bulk), del = $('[data-lc-bulk-del]', bulk);
    var all = $('[data-checkall]', bulk), bv = $('[data-lc-bulk-verdict]', bulk), bs = $('[data-lc-bulk-set]', bulk);
    var sync = function () {
      var boxes = Array.prototype.slice.call(bulk.querySelectorAll('input[name="ids[]"]'));
      var n = boxes.filter(function (c) { return c.checked; }).length;
      if (cnt) { cnt.textContent = fmt(n); }
      if (apply) { apply.disabled = !n; apply.setAttribute('data-lc-confirm', 'Check lại ' + fmt(n) + ' link đã chọn? Tốn khoảng ' + fmt(n) + '–' + fmt(n * 2) + ' truy vấn Serper.'); }
      if (del) { del.disabled = !n; del.setAttribute('data-lc-confirm', 'Xóa ' + fmt(n) + ' link đã chọn khỏi lô? Kết quả và lịch sử check của các link này cũng bị xóa, không hoàn tác được.'); }
      if (bs && bv) {
        bs.disabled = !n || !bv.value;
        bs.setAttribute('data-lc-confirm', 'Đánh dấu ' + fmt(n) + ' link đã chọn là "' + (bv.value ? bv.options[bv.selectedIndex].text : '') + '"? Không tốn truy vấn Serper.');
      }
      if (bar) { bar.classList.toggle('active', n > 0); }
      if (all) { all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; }
    };
    bulk.addEventListener('change', sync);
    // Bấm vào dòng (ngoài link, ô tick, nút) cũng chọn / bỏ chọn
    bulk.addEventListener('click', function (ev) {
      var tr = ev.target.closest('tbody tr[data-lc-row]');
      if (!tr || ev.target.closest('a, input, button, select, label')) { return; }
      var c = tr.querySelector('input[name="ids[]"]');
      if (c) { c.checked = !c.checked; sync(); }
    });
    sync();

    // Sửa tay kết quả của một link: chọn ở nhãn cột Kết quả
    var csrf = (bulk.querySelector('input[name="_csrf"]') || {}).value || '';
    var hid = function (n) { return (bulk.querySelector('input[type="hidden"][name="' + n + '"]') || {}).value || ''; };
    var view = hid('v');
    bulk.addEventListener('change', async function (ev) {
      var sel = ev.target.closest('select[data-lc-set]');
      if (!sel) { return; }
      var tr = sel.closest('tr[data-lc-row]');
      sel.disabled = true;
      try {
        var r = await post(bulk.getAttribute('data-verdict-url'), { _csrf: csrf, link: sel.getAttribute('data-lc-set'), verdict: sel.value, ajax: '1', v: view, sc: hid('sc'), sort: hid('sort'), dir: hid('dir') });
        if ((r.headers.get('content-type') || '').indexOf('application/json') < 0) { throw new Error('session'); }
        var j = await r.json();
        if (tr && j.row) { swapRow(tr, j.row); }
        refresh(j);
      } catch (e) {
        window.alert('Không lưu được kết quả. Tải lại trang rồi thử lại.');
        sel.disabled = false;
      }
    });
  }

  // Ước lượng số truy vấn Serper theo kiểu check (Check link: ok = chỉ link 2xx, none = không hỏi Google)
  var cost = function (n, mode) {
    return mode === 'none' ? 'Chỉ check tình trạng link, không tốn truy vấn Serper.'
      : mode === 'ok' ? 'Link chết và link chuyển hướng không hỏi Google: tốn tối đa ' + fmt(n * 2) + ' truy vấn Serper.'
      : 'Tốn khoảng ' + fmt(n) + '–' + fmt(n * 2) + ' truy vấn Serper.';
  };

  // Tick nhóm kết quả (đã index, chưa index, link chết…) cần check lại hoặc xóa
  var groups = $('form[data-lc-groups]');
  if (groups) {
    var gapply = $('[data-lc-groups-apply]', groups), gdel = $('[data-lc-groups-del]', groups);
    var gsync = function () {
      var picked = Array.prototype.slice.call(groups.querySelectorAll('input[name="verdicts[]"]')).filter(function (c) { return c.checked; });
      var n = picked.reduce(function (t, c) { return t + (+c.getAttribute('data-n') || 0); }, 0);
      var names = picked.map(function (c) { return c.parentElement.textContent.replace(/\s+[\d.]+\s*$/, '').trim(); }).join(', ');
      if (gdel) {
        gdel.disabled = !picked.length;
        gdel.textContent = picked.length ? 'Xóa ' + fmt(n) + ' link' : 'Xóa nhóm đã tick';
        gdel.setAttribute('data-lc-confirm', 'Xóa ' + fmt(n) + ' link thuộc các nhóm đã tick (' + names + ') khỏi lô? Không hoàn tác được.');
      }
      if (gapply) {
        gapply.disabled = !picked.length;
        gapply.textContent = picked.length ? 'Check lại ' + fmt(n) + ' link' : 'Check lại nhóm đã tick';
        gapply.setAttribute('data-lc-confirm', 'Check lại ' + fmt(n) + ' link thuộc các nhóm đã tick? ' + cost(n, ($('[data-lc-mode]', groups) || {}).value));
      }
    };
    groups.addEventListener('change', gsync);
    gsync();
  }

  // Ô dán link: đếm số link và ước lượng số truy vấn
  var ta = $('textarea[data-lc-count]');
  if (ta) {
    var out = document.getElementById(ta.getAttribute('data-lc-count')), base = out ? out.textContent : '';
    var csync = function () {
      if (!out) { return; }
      var n = ta.value.split(/[\s,;]+/).filter(Boolean).length;
      var m = ta.form && ta.form.querySelector('input[name="index_mode"]:checked');
      out.textContent = n ? fmt(n) + ' dòng · ' + cost(n, m ? m.value : '') + ' Link trùng tự bỏ.' : base;
    };
    ta.addEventListener('input', csync);
    if (ta.form) { ta.form.addEventListener('change', function (ev) { if (ev.target.name === 'index_mode') { csync(); } }); }
    csync();
  }
})();
