// Đồ thị link nội bộ (v0.20.0): bố cục lực đơn giản trên canvas, không cần thư viện ngoài.
(function () {
  'use strict';
  var cv = document.getElementById('gx-graph');
  if (!cv || !window.fetch) { return; }
  var tip = document.getElementById('gx-graph-tip');
  var ctx = cv.getContext('2d');
  var colors = ['#1d4ed8', '#0891b2', '#16a34a', '#ca8a04', '#ea580c'];
  var nodes = [], edges = [], byId = {}, scale = 1, ox = 0, oy = 0, hover = null, drag = null, last = null, moved = false;

  function size() {
    var r = cv.getBoundingClientRect();
    var dpr = window.devicePixelRatio || 1;
    cv.width = Math.round(r.width * dpr);
    cv.height = Math.round(560 * dpr);
    cv.style.height = '560px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }
  function color(d) { return d < 0 ? '#94a3b8' : colors[Math.min(d, 4)]; }
  function radius(n) { return 3 + n.s / 100 * 11; }

  function layout() {
    var w = cv.clientWidth, h = 560, n = nodes.length;
    nodes.forEach(function (p, i) {
      var a = i / n * Math.PI * 2, r = 40 + (p.d < 0 ? 6 : p.d) * 45;
      p.x = w / 2 + Math.cos(a) * r; p.y = h / 2 + Math.sin(a) * r; p.vx = 0; p.vy = 0;
    });
    var k = Math.sqrt(w * h / Math.max(n, 1)) * 0.55;
    for (var it = 0; it < 220; it++) {
      var t = 1 - it / 220;
      for (var i = 0; i < n; i++) {
        var a2 = nodes[i];
        for (var j = i + 1; j < n; j++) {
          var b = nodes[j], dx = a2.x - b.x, dy = a2.y - b.y, d2 = dx * dx + dy * dy + 0.01, f = k * k / d2;
          if (d2 > 90000) { continue; }
          a2.vx += dx * f * 0.02; a2.vy += dy * f * 0.02; b.vx -= dx * f * 0.02; b.vy -= dy * f * 0.02;
        }
      }
      edges.forEach(function (e) {
        var s = e[0], q = e[1], dx = q.x - s.x, dy = q.y - s.y, d = Math.sqrt(dx * dx + dy * dy) + 0.01, f = (d - k) / d * 0.02;
        s.vx += dx * f; s.vy += dy * f; q.vx -= dx * f; q.vy -= dy * f;
      });
      nodes.forEach(function (p) {
        p.vx += (w / 2 - p.x) * 0.002; p.vy += (h / 2 - p.y) * 0.002;
        var v = Math.sqrt(p.vx * p.vx + p.vy * p.vy), m = 12 * t + 0.5;
        if (v > m) { p.vx = p.vx / v * m; p.vy = p.vy / v * m; }
        p.x += p.vx; p.y += p.vy; p.vx *= 0.6; p.vy *= 0.6;
      });
    }
  }

  // Thu phóng để cả đồ thị nằm trong khung
  function fit() {
    if (!nodes.length) { return; }
    var x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9, w = cv.clientWidth, h = 560;
    nodes.forEach(function (p) { x0 = Math.min(x0, p.x); y0 = Math.min(y0, p.y); x1 = Math.max(x1, p.x); y1 = Math.max(y1, p.y); });
    scale = Math.min((w - 60) / Math.max(x1 - x0, 1), (h - 60) / Math.max(y1 - y0, 1), 2.5);
    ox = (w - (x1 - x0) * scale) / 2 - x0 * scale;
    oy = (h - (y1 - y0) * scale) / 2 - y0 * scale;
  }

  function draw() {
    var w = cv.clientWidth, h = 560;
    ctx.clearRect(0, 0, w, h);
    ctx.save();
    ctx.translate(ox, oy); ctx.scale(scale, scale);
    ctx.lineWidth = 0.6 / scale;
    edges.forEach(function (e) {
      var on = hover && (e[0] === hover || e[1] === hover);
      ctx.strokeStyle = on ? 'rgba(29,78,216,.75)' : 'rgba(100,116,139,.13)';
      ctx.beginPath(); ctx.moveTo(e[0].x, e[0].y); ctx.lineTo(e[1].x, e[1].y); ctx.stroke();
    });
    nodes.forEach(function (p) {
      ctx.fillStyle = color(p.d);
      ctx.globalAlpha = hover && hover !== p ? 0.55 : 1;
      ctx.beginPath(); ctx.arc(p.x, p.y, radius(p), 0, Math.PI * 2); ctx.fill();
    });
    ctx.globalAlpha = 1;
    if (hover) { ctx.strokeStyle = '#0f172a'; ctx.lineWidth = 2 / scale; ctx.beginPath(); ctx.arc(hover.x, hover.y, radius(hover) + 2, 0, Math.PI * 2); ctx.stroke(); }
    ctx.restore();
  }

  function at(ev) {
    var r = cv.getBoundingClientRect(), x = (ev.clientX - r.left - ox) / scale, y = (ev.clientY - r.top - oy) / scale, best = null, bd = 1e9;
    nodes.forEach(function (p) { var d = (p.x - x) * (p.x - x) + (p.y - y) * (p.y - y), rr = radius(p) + 3; if (d < rr * rr && d < bd) { bd = d; best = p; } });
    return best;
  }

  cv.addEventListener('mousemove', function (ev) {
    if (drag) { ox += ev.clientX - last[0]; oy += ev.clientY - last[1]; last = [ev.clientX, ev.clientY]; moved = true; draw(); return; }
    var p = at(ev);
    if (p !== hover) {
      hover = p; draw();
      cv.style.cursor = p ? 'pointer' : 'grab';
      if (tip) { tip.textContent = p ? p.p + ' · sức mạnh link ' + p.s + '/100 · ' + (p.d < 0 ? 'không tới được từ trang chủ' : p.d + ' lần bấm') + ' · ' + p.c + ' nhấp 28 ngày · ' + p.inn + ' link tới (trong đồ thị)' : ' '; }
    }
  });
  cv.addEventListener('mousedown', function (ev) { drag = true; moved = false; last = [ev.clientX, ev.clientY]; });
  window.addEventListener('mouseup', function () { drag = false; });
  cv.addEventListener('click', function (ev) { if (moved) { return; } var p = at(ev); if (p) { window.location.href = cv.getAttribute('data-url') + p.id; } });
  cv.addEventListener('wheel', function (ev) {
    ev.preventDefault();
    var r = cv.getBoundingClientRect(), mx = ev.clientX - r.left, my = ev.clientY - r.top, f = ev.deltaY < 0 ? 1.15 : 1 / 1.15;
    ox = mx - (mx - ox) * f; oy = my - (my - oy) * f; scale *= f; draw();
  }, { passive: false });
  window.addEventListener('resize', function () { size(); draw(); });

  fetch(cv.getAttribute('data-src'), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
    nodes = d.nodes; nodes.forEach(function (p) { byId[p.id] = p; p.inn = 0; });
    d.edges.forEach(function (e) { var a = byId[e[0]], b = byId[e[1]]; if (a && b) { edges.push([a, b]); b.inn++; } });
    size(); layout(); fit(); draw();
  }).catch(function () { if (tip) { tip.textContent = 'Không tải được dữ liệu đồ thị.'; } });
})();
