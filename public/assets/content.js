// Tối ưu content (v0.22.0): gọi từng bước phân tích cho tới khi xong rồi tải lại trang.
(function () {
  'use strict';
  var box = document.getElementById('co-run');
  if (!box || !window.fetch) { return; }
  var text = document.getElementById('co-text');
  var bar = document.getElementById('co-bar');
  var fails = 0;
  var tick = function () {
    var body = new URLSearchParams();
    body.set('_csrf', box.getAttribute('data-csrf'));
    fetch(box.getAttribute('data-step'), { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) { throw new Error('http'); } return r.json(); })
      .then(function (d) {
        fails = 0;
        if (d.done) { window.location.reload(); return; }
        if (text) { text.textContent = d.all ? 'Đã đọc ' + d.n + '/' + d.all + ' trang' : 'Đang hỏi Google…'; }
        if (bar && d.all) { bar.style.width = Math.max(3, Math.round(100 * d.n / d.all)) + '%'; }
        setTimeout(tick, 200);
      })
      .catch(function () {
        fails += 1;
        if (fails < 4) { setTimeout(tick, 3000); } else if (text) { text.textContent = 'Mất kết nối. Tải lại trang để chạy tiếp.'; }
      });
  };
  setTimeout(tick, 300);
})();
