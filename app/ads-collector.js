// BacklinkAZ: Quét quảng cáo đối thủ. Bộ thu thập chạy trong trang Google Ads Transparency Center (ATC).
// Dựa trên atc-collector.js phiên bản 5: mỗi bước tải một trang ATC trong khung (iframe) cùng tên miền, vá XMLHttpRequest
// của khung trước khi tải, rồi chỉ đọc phản hồi mà chính trang tự tải về (SearchCreatives, GetAdvertiserById, GetCreativeById).
// Không tự gửi yêu cầu tới Google, không đọc token. Chạy ở "MAIN world" để nhìn thấy XMLHttpRequest của trang;
// báo trạng thái và kết quả qua window.postMessage; tiến trình nền bin/ads-worker.php nghe các tin này (xem ads_page_script trong
// app/AdsScan.php). Từ v0.37.1 chỉ chạy trên máy chủ (extension Chrome đã gỡ). Trạng thái giữ trong localStorage nên tab tải lại vẫn quét tiếp.
(() => {
  if (window.__bzAtc) return;
  const VERSION = '__COLLECTOR_VERSION__';
  const SPEED = Math.max(1, Number('__SPEED__') || 1); // luôn 1 với Transparency Center thật; chỉ trang giả lập để thử mới nhanh hơn
  const KEY = 'bzAtcScanV1', LOCK = 'bzAtcLock';
  const COOL = 30000 / SPEED;      // nghỉ 30 giây khi Google báo 429
  const MAX_COOL = 5;              // 5 lần nghỉ liên tiếp mà chưa có phản hồi tốt: dừng, quét lại sau
  // mã của tab này; giữ trong sessionStorage nên tab tải lại vẫn là "tab này" (khóa chống chạy hai tab cùng lúc)
  let TAB = sessionStorage.getItem('bzAtcTab');
  if (!TAB) { TAB = Math.random().toString(36).slice(2); sessionStorage.setItem('bzAtcTab', TAB); }
  const w = ms => new Promise(r => setTimeout(r, ms / SPEED));
  const fresh = () => ({ runId: '', req: [], queue: [], perAdv: 3, done: [], phase: 'idle', cur: null, C: {}, Cbound: {}, A: {}, D: {}, tries: {},
    log: [], err429: 0, coolStreak: 0, started: null, auto: false, stopReq: false, sent: '', prog: null, msg: '', paused: false });
  let S; try { S = JSON.parse(localStorage.getItem(KEY)) || fresh(); } catch (e) { S = fresh(); }
  let running = false, last429 = 0, hides = 0, wake = null;
  const LOCK_STALE = 150000; // tab đang quét bị ẩn thì nhịp giữ chỗ chậm (Chrome hãm hẹn giờ), nên chờ lâu trước khi coi là đã đóng
  document.addEventListener('visibilitychange', () => { if (document.hidden) hides++; post(); });
  const save = () => {
    try { localStorage.setItem(KEY, JSON.stringify(S)); } catch (e) { S.msg = 'Bộ nhớ trình duyệt đầy'; }
    if (running) localStorage.setItem(LOCK, JSON.stringify({ id: TAB, t: Date.now() }));
  };
  const log = m => { S.log.push(new Date().toLocaleTimeString('vi-VN', { hour12: false }) + ' ' + m); if (S.log.length > 60) S.log.shift(); save(); post(); };
  const clean = s => String(s == null ? '' : s).replace(/[|\n\r]/g, ' ').trim();
  class Stop extends Error {}
  class Blocked extends Error {}
  const check = () => { if (S.stopReq) throw new Stop('dừng'); };

  // ---- báo trạng thái, kết quả cho tiến trình nền ----
  function status() {
    return { version: VERSION, runId: S.runId, phase: S.phase, cur: S.cur, req: S.req, queue: S.queue, done: S.done, perAdv: S.perAdv,
      mau: Object.fromEntries(Object.entries(S.C).map(([k, v]) => [k, Object.keys(v).length])), bound: S.Cbound, tk: Object.keys(S.A).length,
      daMo: Object.keys(S.D).length, loi429: S.err429, chay: running, prog: S.prog, msg: S.msg, log: S.log.slice(-6), started: S.started, sent: S.sent,
      hidden: document.hidden, paused: !!S.paused };
  }
  const post = () => window.postMessage({ __bz: 'evt', kind: 'status', status: status() }, location.origin);
  function sendResult(mode) {
    const doms = mode === 'partial' ? S.done.slice() : S.done.concat(S.queue);
    window.postMessage({ __bz: 'evt', kind: 'result', payload: { runId: S.runId + (mode === 'partial' ? ':p' + S.done.length : ''), status: mode, domains: mode === 'partial' ? doms : S.req,
      per_adv: S.perAdv, err429: S.err429, ext_version: VERSION, lines: lines(doms) } }, location.origin);
  }
  window.addEventListener('message', ev => {
    if (ev.source !== window || !ev.data || ev.data.__bz !== 'cmd') return;
    const m = ev.data;
    if (m.cmd === 'start') start(m.domains || [], m.perAdv);
    else if (m.cmd === 'resume') { S.stopReq = false; S.auto = true; S.msg = ''; save(); run(); }
    else if (m.cmd === 'stop') { if (running) { S.stopReq = true; S.msg = 'Đang dừng…'; save(); if (wake) wake(); } else { S.auto = false; save(); } post(); }
    else if (m.cmd === 'partial') { if (S.done.length) sendResult('partial'); else { S.msg = 'Chưa quét xong tên miền nào để gửi.'; save(); post(); } }
    else if (m.cmd === 'sent') { if (m.runId === S.runId) { S.sent = S.runId; save(); } post(); }
    else if (m.cmd === 'status') post();
  });

  // ---- đọc phản hồi của trang ATC ----
  function onRpc(name, body, text) {
    let j; try { j = JSON.parse(text); } catch (e) { return; }
    if (j && j['5'] === 429) { last429 = Date.now(); S.err429++; save(); return; }
    let req = {}; try { req = JSON.parse(decodeURIComponent(String(body).replace(/^f\.req=/, '').replace(/\+/g, ' '))); } catch (e) {}
    if (name === 'SearchCreatives') {
      const f = req['3'] || {};
      const dom = f['12'] && f['12']['1'];
      const adv = f['13'] && f['13']['1'] && f['13']['1'][0];
      if (dom) {
        S.C[dom] = S.C[dom] || {};
        for (const it of (j['1'] || [])) S.C[dom][it['2']] = [it['1'], it['4'] || 0, +(it['6'] || {})['1'] || 0, +(it['7'] || {})['1'] || 0, it['13'] || 0, clean(it['12'])];
        S.Cbound[dom] = [j['4'] || '', j['5'] || ''];
        S.coolStreak = 0; // liệt kê mẫu có phản hồi tốt
      } else if (adv) {
        S.A[adv] = Object.assign(S.A[adv] || {}, { lo: j['4'] || '', hi: j['5'] || '' });
      }
    } else if (name === 'GetAdvertiserById') {
      const a = j['1'] || {}; const v = a['9'] || null;
      if (a['1']) S.A[a['1']] = Object.assign(S.A[a['1']] || {}, { name: clean(a['2']), legal: clean(v && v['1']), verified: v ? 1 : 0, country: a['3'] || a['11'] || '' });
    } else if (name === 'GetCreativeById') {
      const c = j['1'] || {};
      if (c['2']) { S.D[c['2']] = { adv: c['1'], geo: (c['17'] || []).map(g => g['1']).join(','), funded: clean((c['22'] || {})['1']) }; S.coolStreak = 0; } // mở mẫu có phản hồi tốt
    } else return;
    save();
  }

  function patch(win) {
    const P = win.XMLHttpRequest && win.XMLHttpRequest.prototype;
    if (!P || P.__bz) return; P.__bz = 1;
    const o = P.open, s = P.send;
    P.open = function (m, u) { this.__u = String(u); return o.apply(this, arguments); };
    P.send = function (b) {
      const x = this;
      x.addEventListener('load', () => { if (/\/rpc\//.test(x.__u)) onRpc(x.__u.replace(/\?.*/, '').split('/').pop(), b, x.responseText); });
      return s.apply(this, arguments);
    };
  }

  // tải một trang ATC trong khung mới
  async function openFrame(path, waitMs) {
    const old = document.getElementById('bz-atc-frame'); if (old) old.remove();
    const f = document.createElement('iframe'); f.id = 'bz-atc-frame';
    f.style.cssText = 'position:fixed;left:0;top:0;width:1200px;height:900px;opacity:0.02;pointer-events:none;z-index:-1;border:0';
    document.body.appendChild(f);
    patch(f.contentWindow);           // cửa sổ about:blank được giữ lại khi khung tải trang cùng tên miền
    const iv = setInterval(() => { try { patch(f.contentWindow); } catch (e) {} }, 20);
    f.src = path;
    await w(waitMs);
    clearInterval(iv);
    return f;
  }
  // Tab bị ẩn: Chrome gần như dừng trang (hẹn giờ 1 lần mỗi phút, không vẽ, không tải thêm khi cuộn), dữ liệu sẽ thiếu.
  // Nên tạm dừng cho tới khi tab hiện lại. Trả về true nếu đã phải chờ.
  async function awake() {
    if (!document.hidden) return false;
    S.paused = true; S.msg = 'Tạm dừng vì tab Transparency Center đang bị ẩn. Mở lại tab (hoặc cửa sổ) đó để quét tiếp.'; save(); post();
    log('tạm dừng: tab bị ẩn');
    while (document.hidden) {
      await new Promise(r => { const f = () => { document.removeEventListener('visibilitychange', f); wake = null; r(); }; wake = f; document.addEventListener('visibilitychange', f); setTimeout(f, 60000); });
      if (S.stopReq) break;
      save(); // giữ chỗ để tab khác không chạy chồng
    }
    S.paused = false; S.msg = ''; save();
    log('tiếp tục: tab đã hiện lại');
    check();
    return true;
  }

  async function cool() {
    if (Date.now() - last429 >= COOL) return;
    S.coolStreak = (S.coolStreak || 0) + 1; save();
    if (S.coolStreak >= MAX_COOL) throw new Blocked('429');
    log('Google báo quá nhiều yêu cầu (429), nghỉ 30 giây');
    while (Date.now() - last429 < COOL) { check(); await new Promise(r => setTimeout(r, Math.min(5000, COOL))); }
  }

  async function listDomain(dom) {
    S.cur = dom; S.phase = 'list'; S.prog = null; save(); post();
    // Google báo 429 lúc đang liệt kê: nghỉ rồi liệt kê lại (tối đa 3 lần), để không nhầm thành "không có quảng cáo"
    for (let attempt = 1; attempt <= 3; attempt++) {
      let hit = false;
      const f = await openFrame('/?region=anywhere&domain=' + encodeURIComponent(dom), 6000);
      const doc = f.contentDocument, win = f.contentWindow;
      let stable = 0, prev = -1, tick = 0;
      const STABLE = 10; // 10 lần cuộn liền (khoảng 25 giây) không thêm mẫu nào thì coi là hết
      if (Date.now() - last429 < COOL) { hit = true; await cool(); stable = STABLE; } // trang báo 429 ngay khi mở: bỏ qua cuộn, xét lại bên dưới
      const btn = stable < STABLE && [...doc.querySelectorAll('material-button,button,[role=button]')].find(b => /See all ads|Xem tất cả quảng cáo/i.test(b.innerText));
      if (btn) { btn.click(); await w(3000); }
      while (stable < STABLE) {
        check();
        if (await awake()) { stable = 0; continue; }
        // cuộn tới cuối danh sách: trang tự tải thêm một trang mẫu (khoảng 40 mẫu) mỗi lần chạm cuối
        try { win.scrollTo(0, win.document.scrollingElement.scrollHeight); } catch (e) { win.scrollBy(0, 1500); }
        await w(2500);
        if (document.hidden) continue; // bị ẩn giữa chừng: không tính lần này
        if (Date.now() - last429 < COOL) { hit = true; await cool(); stable = 0; continue; }
        const n = Object.keys(S.C[dom] || {}).length;
        if (n === prev) stable++; else { stable = 0; prev = n; }
        const b = S.Cbound[dom];
        if (b && b[0] && b[0] === b[1] && n >= +b[0]) break;
        S.prog = { list: n }; if (++tick % 2 === 0) post();
      }
      const n = Object.keys(S.C[dom] || {}).length, b = S.Cbound[dom];
      if (!hit || (b && b[0] && n >= +b[0])) break;
      if (attempt === 3) {
        if (!n) throw new Blocked('429');
        log(dom + ': Google giới hạn khi liệt kê, chỉ lấy được ' + n + ' mẫu');
      } else log(dom + ': gặp 429 khi liệt kê, liệt kê lại (lần ' + (attempt + 1) + ')');
    }
    const got = Object.keys(S.C[dom] || {}).length, bnd = S.Cbound[dom] || [];
    log(dom + ': ' + got + ' mẫu (Google báo ' + bnd.filter(Boolean).join('–') + ')' + (bnd[0] && got < +bnd[0] ? '. Thiếu so với số Google báo' : ''));
  }

  async function detailDomain(dom) {
    S.phase = 'detail'; save();
    const now = Date.now() / 1000, recent = r => now - r[3] < 7 * 86400;
    const byAdv = {};
    for (const [cr, r] of Object.entries(S.C[dom] || {})) (byAdv[r[0]] = byAdv[r[0]] || []).push([cr, r]);
    const advs = Object.entries(byAdv).sort((a, b) => b[1].length - a[1].length);
    const plan = advs.reduce((t, [, l]) => t + Math.min(S.perAdv, l.length), 0);
    let i = 0, did = 0;
    for (const [adv, list] of advs) {
      i++; S.prog = { i, n: advs.length, plan, did }; post();
      // mẫu mới nhất, rồi mẫu còn chạy, rồi mẫu chạy lâu nhất
      const newest = list.slice().sort((a, b) => b[1][2] - a[1][2])[0];
      const rest = list.slice().sort((a, b) => (recent(b[1]) - recent(a[1])) || (b[1][4] - a[1][4]) || (b[1][3] - a[1][3]));
      const chosen = [];
      for (const x of [newest, ...rest]) { if (!chosen.includes(x[0])) chosen.push(x[0]); if (chosen.length >= S.perAdv) break; }
      for (const cr of chosen) {
        // mỗi mẫu tối đa 3 lần; mở lại chỉ khi lần trước gặp 429 (sau khi đã nghỉ 30 giây)
        while (!S.D[cr] && (S.tries[cr] || 0) < 3) {
          check();
          await awake();
          S.tries[cr] = (S.tries[cr] || 0) + 1; save();
          await cool();
          const t = Date.now(), h0 = hides;
          await openFrame('/advertiser/' + adv + '/creative/' + cr + '?region=anywhere', 7000);
          if (!S.D[cr]) await w(3000);
          if (hides !== h0 && !S.D[cr]) { S.tries[cr]--; continue; } // bị ẩn giữa chừng: mở lại, không tính lần thử
          if (S.D[cr] || last429 < t) break;
        }
        did++; S.prog = { i, n: advs.length, plan, did }; post();
      }
      log(dom + ' [' + i + '/' + advs.length + '] ' + ((S.A[adv] || {}).name || adv) + ': đã mở ' + chosen.filter(c => S.D[c]).length + '/' + chosen.length);
    }
  }

  function lockedElsewhere() {
    try { const l = JSON.parse(localStorage.getItem(LOCK) || 'null'); return l && l.id !== TAB && Date.now() - l.t < LOCK_STALE; } catch (e) { return false; }
  }

  async function run() {
    if (running) return;
    if (lockedElsewhere()) { S.msg = 'Đang quét ở một tab Transparency Center khác.'; post(); return; }
    running = true; S.stopReq = false; S.msg = ''; save(); post();
    const beat = setInterval(() => { save(); post(); }, 3000);
    try {
      while (S.queue.length) {
        const dom = S.queue[0];
        if (S.phase !== 'detail' || S.cur !== dom) await listDomain(dom);
        await detailDomain(dom);
        S.done.push(dom); S.queue.shift(); S.phase = 'idle'; S.prog = null; save();
        log('xong ' + dom);
      }
      S.phase = 'finished'; S.auto = false; S.cur = null;
    } catch (e) {
      if (e instanceof Stop) { S.phase = 'stopped'; S.auto = false; S.msg = 'Đã dừng.'; log('đã dừng theo yêu cầu'); }
      else if (e instanceof Blocked) { S.phase = 'blocked'; S.auto = false; S.msg = 'Google đang giới hạn (báo 429 nhiều lần liên tiếp). Hãy quét tiếp sau vài giờ hoặc ngày mai.'; log('dừng vì Google giới hạn'); }
      else { S.phase = 'error'; S.auto = false; S.msg = 'Lỗi: ' + e.message; log('lỗi: ' + e.message); }
    }
    clearInterval(beat);
    const f = document.getElementById('bz-atc-frame'); if (f) f.remove();
    running = false; S.stopReq = false; save();
    localStorage.removeItem(LOCK);
    post();
  }

  function start(domains, perAdv) {
    if (running) { S.msg = 'Đang quét, hãy dừng trước khi quét lần mới.'; post(); return; }
    S = fresh();
    S.runId = Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    S.started = new Date().toISOString();
    S.perAdv = Math.max(1, Math.min(10, parseInt(perAdv, 10) || 3));
    for (const d of domains.map(x => String(x).trim().toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/[\/?#].*$/, ''))) {
      if (/^[a-z0-9]([a-z0-9-]{0,62}\.)+[a-z0-9-]{2,63}$/.test(d) && !S.queue.includes(d) && S.queue.length < 30) S.queue.push(d);
    }
    S.req = S.queue.slice(); S.auto = true;
    save();
    if (!S.queue.length) { S.phase = 'idle'; S.msg = 'Không có tên miền hợp lệ.'; post(); return; }
    log('bắt đầu: ' + S.queue.join(', '));
    run();
  }

  // Dòng dữ liệu gửi về tool (như ATC.dump của atc-collector.js), thêm dòng B: số mẫu Google báo.
  //   T|thời điểm   G|tên miền|mã TK|tên TK|số mẫu|văn bản|hình ảnh|video|còn chạy 7 ngày|bắt đầu|gần nhất|số ngày hiển thị lớn nhất
  //   O|tên miền|mã mẫu|mã TK|định dạng|bắt đầu|gần nhất|số ngày hiển thị   A|mã TK|tên|pháp nhân|đã xác minh|nước|tổng QC từ|đến
  //   D|mã mẫu|mã TK|mã vùng|bên trả tiền   B|tên miền|Google báo từ|đến
  function lines(doms) {
    const now = Math.floor(Date.now() / 1000), out = ['T|' + now];
    const advs = new Set();
    for (const dom of doms) {
      const g = {};
      for (const [cr, r] of Object.entries(S.C[dom] || {})) {
        const [adv, fmt, first, last, days, name] = r; advs.add(adv);
        const x = g[adv] = g[adv] || { name, n: 0, f: [0, 0, 0], act: 0, first: Infinity, last: 0, days: 0 };
        x.n++; if (fmt >= 1 && fmt <= 3) x.f[fmt - 1]++; if (now - last < 7 * 86400) x.act++;
        x.first = Math.min(x.first, first || Infinity); x.last = Math.max(x.last, last); x.days = Math.max(x.days, days);
        if (S.D[cr]) out.push(['O', dom, cr, adv, fmt, first, last, days].join('|'));
      }
      for (const [adv, x] of Object.entries(g)) out.push(['G', dom, adv, x.name, x.n, ...x.f, x.act, x.first === Infinity ? 0 : x.first, x.last, x.days].join('|'));
      const b = S.Cbound[dom]; if (b) out.push(['B', dom, b[0], b[1]].join('|'));
    }
    for (const [id, a] of Object.entries(S.A)) if (advs.has(id)) out.push(['A', id, a.name || '', a.legal || '', a.verified || 0, a.country || '', a.lo || '', a.hi || ''].join('|'));
    for (const [cr, d] of Object.entries(S.D)) if (advs.has(d.adv)) out.push(['D', cr, d.adv, d.geo, d.funded].join('|'));
    return out;
  }

  window.__bzAtc = { version: VERSION };
  // tab tải lại giữa chừng: quét tiếp; quét xong mà chưa chuyển kết quả thì chuyển lại
  setInterval(() => { if (!running && S.phase === 'finished' && S.runId && S.sent !== S.runId) sendResult('finished'); }, 5000);
  window.addEventListener('load', () => {
    post();
    if (S.auto && (S.phase === 'list' || S.phase === 'detail' || S.phase === 'idle') && S.queue.length) setTimeout(run, 1500);
  });
})();
