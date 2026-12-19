// BacklinkAZ: Quét quảng cáo đối thủ. Bộ thu thập chạy trong trang Google Ads Transparency Center (ATC), nạp bằng Chrome không giao diện
// trên máy chủ (bin/ads-worker.php, xem ads_page_script trong app/AdsScan.php). Mỗi bước tải một trang ATC trong khung (iframe) cùng
// tên miền, vá XMLHttpRequest của khung trước khi tải, rồi chỉ đọc phản hồi mà chính trang tự tải về (SearchCreatives, GetAdvertiserById).
// Không tự gửi yêu cầu tới Google, không đọc token. Báo trạng thái và kết quả qua window.postMessage.
//
// v0.38.0: không mở mẫu nữa. Với mỗi tên miền:
//   1. liệt kê hết mẫu ở vùng "Anywhere": cuộn lên một đoạn rồi cuộn xuống đáy (trang chỉ tải thêm khi có sự kiện cuộn chạm đáy),
//      dừng khi phản hồi cuối không còn mã trang sau (trường "2") → biết chắc đã đủ;
//   2. mở trang từng tài khoản: tên pháp nhân, nước đăng ký, tổng số quảng cáo;
//   3. liệt kê lại theo từng nước (bộ lọc vùng của ATC, khoảng 250 nước): số mẫu thật ở mỗi nước, của tên miền và của từng tài khoản.
// v0.38.1: ATC là ứng dụng một trang. Sau lần tải đầu, bộ thu thập đổi trang (nước, tài khoản) ngay trong khung bằng history.pushState
// và sự kiện popstate, như khi bấm chọn nước: mỗi lần đổi chỉ một yêu cầu SearchCreatives (khoảng 0,5 giây) thay vì tải lại cả trang.
// Đổi không được (trang không phản hồi) thì tải lại cả trang như trước.
// v0.43.0: chia nước (start với isos: chỉ xét các nước này), phần nước cho máy kia (start với geoOnly: chỉ xét nước),
// kết quả tạm (sự kiện "interim") sau khi liệt kê xong mỗi tên miền, và thông tin tài khoản đã biết (known: không mở lại trang tài khoản).
// v0.40.0: chế độ theo dõi một tài khoản (lệnh start với advs: ["AR…"]): liệt kê hết mẫu trên trang tài khoản và số mẫu ở từng nước.
(() => {
  if (window.__bzAtc) return;
  const VERSION = '__COLLECTOR_VERSION__';
  const SPEED = Math.max(1, Number('__SPEED__') || 1); // luôn 1 với Transparency Center thật; chỉ trang giả lập để thử mới nhanh hơn
  const GEO = __GEO_LIST__;                            // [[mã nước ISO, mã vùng Google], ...]: các nước xét lần lượt
  const G2I = __GEO_MAP__;                             // mọi mã vùng Google → mã nước (một nước có thể có hai mã, như Sudan)
  const KEY = 'bzAtcScanV2';
  const COOL = 30000 / SPEED;      // nghỉ 30 giây khi Google báo 429
  const MAX_COOL = 5;              // 5 lần nghỉ liên tiếp mà chưa có phản hồi tốt: dừng, quét lại sau
  const GAP = 2000;                // tối thiểu 2 giây giữa hai lần tải lại cả trang
  const SOFT_GAP = 500;            // tối thiểu 0,5 giây giữa hai lần đổi trang trong khung
  const STALE = 6;                 // 6 lần cuộn liền không có trang mẫu mới (khoảng 40 giây): coi như trang không tải thêm
  const w = ms => new Promise(r => setTimeout(r, ms / SPEED));
  const fresh = () => ({ runId: '', mode: 'dom', req: [], queue: [], done: [], phase: 'idle', cur: null, C: {}, Cb: {}, A: {}, R: {}, Rb: {}, gi: {}, ai: {},
    W: {}, Wb: {}, Wc: {}, gl: null, iseq: 0,
    log: [], err429: 0, coolStreak: 0, started: null, auto: false, stopReq: false, sent: '', prog: null, msg: '' });
  let S; try { S = JSON.parse(localStorage.getItem(KEY)) || fresh(); } catch (e) { S = fresh(); }
  let running = false, last429 = 0, lastOpen = 0, lastSoft = 0;
  const RC = {};                   // phản hồi SearchCreatives theo "tên miền|nước": số trang đã nhận, mã trang sau của trang cuối
  let lastSave = 0, saveT = null;
  const saveNow = () => { lastSave = Date.now(); clearTimeout(saveT); saveT = null; try { localStorage.setItem(KEY, JSON.stringify(S)); } catch (e) { S.msg = 'Bộ nhớ trình duyệt đầy'; } };
  // tài khoản lớn có hàng chục nghìn mẫu: ghi bộ nhớ tối đa 3 giây một lần
  const GL = () => S.gl || GEO.map(g => g[0]); // các nước bộ thu thập này phải xét
  const save = () => { if (Date.now() - lastSave > 3000) saveNow(); else if (!saveT) saveT = setTimeout(saveNow, 3000); };
  const log = m => { S.log.push(new Date().toLocaleTimeString('vi-VN', { hour12: false }) + ' ' + m); if (S.log.length > 60) S.log.shift(); save(); post(); };
  const clean = s => String(s == null ? '' : s).replace(/[|\n\r]/g, ' ').trim();
  class Stop extends Error {}
  class Blocked extends Error {}
  const check = () => { if (S.stopReq) throw new Stop('dừng'); };

  // ---- báo trạng thái, kết quả cho tiến trình nền ----
  function status() {
    return { version: VERSION, runId: S.runId, phase: S.phase, cur: S.cur, req: S.req, queue: S.queue, done: S.done,
      mau: Object.fromEntries(Object.entries(S.mode === 'adv' ? S.W : S.C).map(([k, v]) => [k, Object.keys(v).length])), bound: S.mode === 'adv' ? S.Wb : S.Cb, tk: Object.keys(S.A).length, mode: S.mode,
      loi429: S.err429, chay: running, prog: S.prog, msg: S.msg, log: S.log.slice(-6), started: S.started, sent: S.sent };
  }
  const post = () => window.postMessage({ __bz: 'evt', kind: 'status', status: status() }, location.origin);
  function sendResult(mode) {
    const doms = mode === 'partial' ? S.done.slice() : S.done.concat(S.queue);
    window.postMessage({ __bz: 'evt', kind: 'result', payload: { runId: S.runId + (mode === 'partial' ? ':p' + S.done.length : ''), status: mode, domains: mode === 'partial' ? doms : S.req,
      err429: S.err429, ext_version: VERSION, lines: lines(doms) } }, location.origin);
  }
  window.addEventListener('message', ev => {
    if (ev.source !== window || !ev.data || ev.data.__bz !== 'cmd') return;
    const m = ev.data;
    if (m.cmd === 'start') start(m.domains || [], m.advs || [], m);
    else if (m.cmd === 'stop') { if (running) { S.stopReq = true; S.msg = 'Đang dừng…'; save(); } post(); }
    else if (m.cmd === 'partial') { if (S.done.length) sendResult('partial'); }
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
        const geo = f['8'] && f['8'].length ? String(f['8'][0]) : '';
        const iso = geo ? G2I[geo] : '*';
        if (!iso) return; // vùng lạ: không thuộc danh sách nước đang quét
        const items = j['1'] || [];
        if (iso === '*') {
          const C = S.C[dom] = S.C[dom] || {};
          for (const it of items) C[it['2']] = [it['1'], it['4'] || 0, +(it['6'] || {})['1'] || 0, +(it['7'] || {})['1'] || 0, it['13'] || 0, clean(it['12'])];
          S.Cb[dom] = [j['4'] || '', j['5'] || ''];
        } else {
          const R = (S.R[dom] = S.R[dom] || {})[iso] = S.R[dom][iso] || {};
          for (const it of items) R[it['2']] = it['1'];
          if (items.length) (S.Rb[dom] = S.Rb[dom] || {})[iso] = [j['4'] || '', j['5'] || '', 0];
        }
        const k = dom + '|' + iso, o = RC[k] || { n: 0 };
        RC[k] = { n: o.n + 1, tok: String(j['2'] || ''), t: Date.now(), keys: Object.keys(f).join(',') };
        S.coolStreak = 0;
      } else if (adv) {
        const geo = f['8'] && f['8'].length ? String(f['8'][0]) : '';
        const iso = geo ? G2I[geo] : '*';
        if (!iso) return;
        if (iso === '*') S.A[adv] = Object.assign(S.A[adv] || {}, { lo: j['4'] || '', hi: j['5'] || '' });
        if (S.mode === 'adv' && S.W[adv]) { // theo dõi tài khoản: giữ mẫu (Anywhere) hoặc số mẫu ở nước đang xét
          const items = j['1'] || [];
          if (iso === '*') for (const it of items) S.W[adv][it['2']] = [it['4'] || 0, +(it['6'] || {})['1'] || 0, +(it['7'] || {})['1'] || 0, it['13'] || 0];
          else { const c = (S.Wc[adv] = S.Wc[adv] || {})[iso] = S.Wc[adv][iso] || [0, '', '', 0]; c[0] += items.length; c[1] = c[1] || j['4'] || ''; c[2] = c[2] || j['5'] || ''; }
          if (iso === '*') S.Wb[adv] = [j['4'] || '', j['5'] || '', 0];
          const k = 'adv:' + adv + '|' + iso, o = RC[k] || { n: 0 };
          RC[k] = { n: o.n + 1, tok: String(j['2'] || ''), t: Date.now(), keys: Object.keys(f).join(',') };
          S.coolStreak = 0;
        }
      }
    } else if (name === 'GetAdvertiserById') {
      const a = j['1'] || {}; const v = a['9'] || null;
      if (a['1']) { S.A[a['1']] = Object.assign(S.A[a['1']] || {}, { name: clean(a['2']), legal: clean(v && v['1']), verified: v ? 1 : 0, country: a['3'] || a['11'] || '', got: 1 }); S.coolStreak = 0; }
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

  // tải một trang ATC trong khung mới; giữ khoảng cách tối thiểu giữa hai lần mở trang
  async function openFrame(path) {
    const gap = lastOpen + GAP / SPEED - Date.now(); if (gap > 0) await new Promise(r => setTimeout(r, gap));
    lastOpen = Date.now();
    const old = document.getElementById('bz-atc-frame'); if (old) old.remove();
    const f = document.createElement('iframe'); f.id = 'bz-atc-frame';
    f.style.cssText = 'position:fixed;left:0;top:0;width:1200px;height:900px;opacity:0.02;pointer-events:none;z-index:-1;border:0';
    document.body.appendChild(f);
    patch(f.contentWindow);           // cửa sổ about:blank được giữ lại khi khung tải trang cùng tên miền
    const iv = setInterval(() => { try { patch(f.contentWindow); } catch (e) {} }, 20);
    setTimeout(() => clearInterval(iv), 8000 / SPEED);
    f.src = path;
    return f;
  }
  // đổi trang ngay trong khung đang mở (ứng dụng một trang); không có khung thì tải cả trang
  async function go(path, hard) {
    const f = document.getElementById('bz-atc-frame');
    let win = null; try { win = f && f.contentWindow; if (win && !win.location.href.startsWith(location.origin)) win = null; } catch (e) { win = null; }
    if (hard || !win) return openFrame(path);
    const gap = lastSoft + SOFT_GAP / SPEED - Date.now(); if (gap > 0) await new Promise(r => setTimeout(r, gap));
    lastSoft = Date.now();
    try {
      try { win.scrollTo(0, 0); } catch (e) {}
      win.history.pushState({}, '', path);
      win.dispatchEvent(new win.PopStateEvent('popstate', { state: {} }));
    } catch (e) { return openFrame(path); }
    return f;
  }
  // chờ tới khi cond() đúng, Google báo 429, hoặc hết giờ; trả về 'ok' | '429' | 'timeout'
  async function until(cond, ms) {
    const t0 = Date.now(), end = t0 + ms / SPEED;
    while (Date.now() < end) {
      if (cond()) return 'ok';
      if (last429 >= t0) return '429';
      check();
      await new Promise(r => setTimeout(r, 100));
    }
    return cond() ? 'ok' : (last429 >= t0 ? '429' : 'timeout');
  }

  async function cool() {
    if (Date.now() - last429 >= COOL) return;
    S.coolStreak = (S.coolStreak || 0) + 1; save();
    if (S.coolStreak >= MAX_COOL) throw new Blocked('429');
    log('Google báo quá nhiều yêu cầu (429), nghỉ 30 giây');
    while (Date.now() - last429 < COOL) { check(); await new Promise(r => setTimeout(r, Math.min(2000, COOL))); }
  }

  /** Liệt kê hết mẫu của tên miền ở một vùng (iso '*' = Anywhere). Trả về true nếu chắc chắn đã đủ (trang cuối không còn mã trang sau). */
  async function listAll(dom, iso, tag) {
    const k = dom + '|' + iso;
    const adv = dom.startsWith('adv:') ? dom.slice(4) : '';
    const path = adv ? '/advertiser/' + adv + '?region=' + (iso === '*' ? 'anywhere' : iso) : '/?region=' + (iso === '*' ? 'anywhere' : iso) + '&domain=' + encodeURIComponent(dom);
    // thử lại khi trang không phản hồi hoặc không tải hết (tối đa 3 lần); lần gặp 429 không tính, cool() tự dừng khi Google giới hạn liên tục
    let hard = false, empties = 0;
    for (let fails = 0; fails < 3;) {
      check();
      await cool();
      if (adv) { if (iso === '*') S.W[adv] = {}; else (S.Wc[adv] = S.Wc[adv] || {})[iso] = [0, '', '', 0]; }
      else if (iso === '*') S.C[dom] = {}; else { (S.R[dom] = S.R[dom] || {})[iso] = {}; }
      delete RC[k];
      const f = await go(path, hard);
      const r = await until(() => RC[k], hard ? 25000 : 10000);
      if (r !== 'ok') {
        if (r === '429') { log(tag + ': Google báo 429, thử lại'); continue; }
        if (!hard) { hard = true; continue; } // đổi trong khung không được: tải lại cả trang
        if (++fails < 3) log(tag + ': trang không phản hồi, thử lại');
        continue;
      }
      if (!RC[k].tok) {
        // v0.47.2: Google đôi khi trả danh sách rỗng ({}) ở lần tải đầu dù tài khoản / tên miền có quảng cáo. Danh sách "Anywhere" rỗng
        // thì nghỉ 5 giây, tải lại cả trang rồi xét lại (tên miền: 1 lần; tài khoản theo dõi: 2 lần) trước khi tin là không có mẫu.
        const got = iso === '*' ? Object.keys((adv ? S.W[adv] : S.C[dom]) || {}).length : 1;
        if (!got && empties < (adv ? 2 : 1)) {
          empties++;
          log(tag + ': Google trả danh sách rỗng (bộ lọc ' + (RC[k].keys || '') + '), tải lại trang để chắc chắn');
          await w(5000); hard = true; continue;
        }
        if (!got && adv) throw new Blocked('empty');
        return true; // một trang là hết
      }
      let win, doc;
      try { win = f.contentWindow; doc = f.contentDocument; } catch (e) { fails++; continue; }
      const btn = [...doc.querySelectorAll('material-button,button,[role=button]')].find(b => /See all ads|Xem tất cả quảng cáo/i.test(b.innerText || ''));
      if (btn) { btn.click(); await w(1500); }
      let stale = 0, seen = RC[k].n, hit = false;
      while (RC[k].tok && stale < STALE) {
        check();
        // kéo lên một đoạn rồi cuộn tới đáy: trang chỉ tải trang mẫu tiếp theo khi có sự kiện cuộn chạm đáy
        try { win.scrollBy(0, -1200); } catch (e) {}
        await w(300);
        try { win.scrollTo(0, win.document.scrollingElement.scrollHeight); } catch (e) {}
        const r2 = await until(() => RC[k].n > seen, 6000);
        if (r2 === '429') { hit = true; await cool(); stale = 0; continue; }
        if (RC[k].n > seen) { seen = RC[k].n; stale = 0; } else stale++;
        if (iso === '*') { S.prog = { phase: 'list', n: Object.keys((adv ? S.W[adv] : S.C[dom]) || {}).length }; post(); }
      }
      if (!RC[k].tok) return true;
      fails++; hard = true;
      log(tag + ': trang không tải thêm mẫu' + (hit ? ' sau khi Google báo 429' : '') + (fails < 3 ? ', liệt kê lại' : ''));
    }
    return false;
  }

  async function listDomain(dom) {
    S.cur = dom; S.phase = 'list'; S.prog = { phase: 'list', n: 0 }; save(); post();
    const ok = await listAll(dom, '*', dom);
    S.Cb[dom] = (S.Cb[dom] || ['', '']).slice(0, 2).concat(ok ? 1 : 0);
    const n = Object.keys(S.C[dom] || {}).length;
    if (!ok && !n) throw new Blocked('list');
    log(dom + ': ' + n + ' mẫu' + (ok ? ' (đủ)' : ' (chưa chắc đủ: trang không tải hết)'));
  }

  async function advDomain(dom) {
    S.phase = 'adv'; save();
    const cnt = {};
    for (const r of Object.values(S.C[dom] || {})) cnt[r[0]] = (cnt[r[0]] || 0) + 1;
    const advs = Object.keys(cnt).sort((a, b) => cnt[b] - cnt[a]);
    for (let i = S.ai[dom] || 0; i < advs.length; i++) {
      const adv = advs[i];
      S.prog = { phase: 'adv', i: i + 1, n: advs.length }; post();
      for (let t = 0; t < 3 && !(S.A[adv] && S.A[adv].got); t++) {
        await cool();
        await go('/advertiser/' + adv + '?region=anywhere', t > 0);
        const r = await until(() => S.A[adv] && S.A[adv].got, t > 0 ? 15000 : 8000);
        if (r === 'ok') await until(() => S.A[adv].lo !== undefined, 3000);
      }
      S.ai[dom] = i + 1; save();
    }
  }

  async function geoDomain(dom) {
    S.phase = 'geo'; save();
    const list = GL();
    if (S.mode !== 'geo' && !Object.keys(S.C[dom] || {}).length) { S.gi[dom] = list.length; return; } // không có quảng cáo nào: không cần xét từng nước
    let found = 0;
    for (let i = S.gi[dom] || 0; i < list.length; i++) {
      const iso = list[i];
      S.prog = { phase: 'geo', i: i + 1, n: list.length, iso, found: Object.keys(S.Rb[dom] || {}).length }; post();
      const ok = await listAll(dom, iso, dom + ' ' + iso);
      const R = (S.R[dom] || {})[iso] || {};
      if (Object.keys(R).length || !ok) {
        const b = (S.Rb[dom] = S.Rb[dom] || {})[iso] || ['', '', 0];
        S.Rb[dom][iso] = [b[0], b[1], ok ? 1 : 0];
        found++;
      } else { if (S.R[dom]) delete S.R[dom][iso]; if (S.Rb[dom]) delete S.Rb[dom][iso]; }
      S.gi[dom] = i + 1; save();
    }
  }

  // theo dõi một tài khoản: liệt kê hết mẫu, rồi số mẫu ở từng nước
  async function advRun(adv) {
    S.cur = adv;
    if (S.phase !== 'geo') {
      S.phase = 'list'; S.prog = { phase: 'list', n: 0 }; saveNow(); post();
      const ok = await listAll('adv:' + adv, '*', adv);
      S.Wb[adv] = (S.Wb[adv] || ['', '']).slice(0, 2).concat(ok ? 1 : 0);
      const n = Object.keys(S.W[adv] || {}).length;
      if (!ok && !n) throw new Blocked('list');
      log(adv + ': ' + n + ' mẫu' + (ok ? ' (đủ)' : ' (chưa chắc đủ)'));
      S.phase = 'geo'; saveNow();
    }
    if (!Object.keys(S.W[adv] || {}).length) { S.gi[adv] = GEO.length; return; }
    for (let i = S.gi[adv] || 0; i < GEO.length; i++) {
      const iso = GEO[i][0];
      S.prog = { phase: 'geo', i: i + 1, n: GEO.length, iso, found: Object.values(S.Wc[adv] || {}).filter(c => c[0] > 0).length }; post();
      const ok = await listAll('adv:' + adv, iso, adv + ' ' + iso);
      const c = (S.Wc[adv] || {})[iso];
      if (c && (c[0] > 0 || !ok)) c[3] = ok ? 1 : 0; else if (S.Wc[adv]) delete S.Wc[adv][iso];
      S.gi[adv] = i + 1; save();
    }
  }

  async function run() {
    if (running) return;
    running = true; S.stopReq = false; S.msg = ''; save(); post();
    const beat = setInterval(post, 3000);
    try {
      while (S.queue.length) {
        const dom = S.queue[0];
        if (S.mode === 'adv') { await advRun(dom); S.done.push(dom); S.queue.shift(); S.phase = 'idle'; S.cur = null; S.prog = null; saveNow(); log('xong ' + dom); continue; }
        if (S.mode === 'geo') { S.cur = dom; if (S.phase !== 'geo') S.phase = 'geo'; }
        if (S.cur !== dom || S.phase === 'list' || S.phase === 'idle') { await listDomain(dom); interim(dom); }
        if (S.phase === 'list') S.phase = 'adv';
        if (S.phase === 'adv') { await advDomain(dom); S.phase = 'geo'; interim(dom); }
        if (S.phase === 'geo') await geoDomain(dom);
        S.done.push(dom); S.queue.shift(); S.phase = 'idle'; S.cur = null; S.prog = null; save();
        log('xong ' + dom);
      }
      S.phase = 'finished'; S.auto = false;
    } catch (e) {
      if (e instanceof Stop) { S.phase = 'stopped'; S.auto = false; S.msg = 'Đã dừng.'; log('đã dừng theo yêu cầu'); }
      else if (e instanceof Blocked) { S.phase = 'blocked'; S.auto = false; S.msg = e.message === 'empty' ? 'Google trả danh sách mẫu rỗng cho tài khoản này dù đã tải lại 3 lần, trong khi trang Transparency Center có thể vẫn hiện quảng cáo. Thường là Google chặn ngầm máy quét; quét lại sau hoặc để máy kia quét.' : 'Google đang giới hạn (báo 429 nhiều lần liên tiếp). Hãy quét tiếp sau vài giờ hoặc ngày mai.'; log(e.message === 'empty' ? 'dừng: danh sách mẫu rỗng 3 lần' : 'dừng vì Google giới hạn'); }
      else { S.phase = 'error'; S.auto = false; S.msg = 'Lỗi: ' + e.message; log('lỗi: ' + e.message); }
    }
    clearInterval(beat);
    const f = document.getElementById('bz-atc-frame'); if (f) f.remove();
    running = false; S.stopReq = false; save();
    post();
  }

  // kết quả tạm: các tên miền đã xong + tên miền đang quét (đã liệt kê xong, chưa có quốc gia)
  function interim(dom) {
    if (S.mode !== 'dom') return;
    S.iseq = (S.iseq || 0) + 1; saveNow();
    window.postMessage({ __bz: 'evt', kind: 'interim', payload: { seq: S.iseq, runId: S.runId, status: 'interim', domains: S.done.concat([dom]), err429: S.err429,
      ext_version: VERSION, lines: lines(S.done.concat([dom]), [dom]) } }, location.origin);
  }

  function start(domains, advs, opt) {
    opt = opt || {};
    if (running) { S.msg = 'Đang quét.'; post(); return; }
    S = fresh();
    S.runId = Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    S.started = new Date().toISOString();
    if (Array.isArray(opt.isos) && opt.isos.length) S.gl = opt.isos.filter(x => /^[A-Z]{2}$/.test(x));
    if (opt.geoOnly) S.mode = 'geo';
    // tài khoản đã biết (tool gửi kèm): không mở lại trang tài khoản
    if (opt.known && typeof opt.known === 'object') for (const [id, a] of Object.entries(opt.known)) S.A[id] = Object.assign({}, a, { got: 1 });
    if (advs.length) { // theo dõi tài khoản: mỗi lần một tài khoản
      S.mode = 'adv';
      for (const a of advs) if (/^AR\d{10,30}$/.test(a) && !S.queue.includes(a) && S.queue.length < 1) S.queue.push(a);
      domains = [];
    }
    for (const d of domains.map(x => String(x).trim().toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/[\/?#].*$/, ''))) {
      if (/^[a-z0-9]([a-z0-9-]{0,62}\.)+[a-z0-9-]{2,63}$/.test(d) && !S.queue.includes(d) && S.queue.length < 30) S.queue.push(d);
    }
    S.req = S.queue.slice(); S.auto = true;
    save();
    if (!S.queue.length) { S.phase = 'idle'; S.msg = S.mode === 'adv' ? 'Mã tài khoản không hợp lệ.' : 'Không có tên miền hợp lệ.'; post(); return; }
    log('bắt đầu: ' + S.queue.join(', '));
    run();
  }

  // Dòng dữ liệu gửi về tool:
  //   T|thời điểm   G|tên miền|mã TK|tên TK|số mẫu|văn bản|hình ảnh|video|còn chạy 7 ngày|bắt đầu|gần nhất|số ngày hiển thị lớn nhất
  //   B|tên miền|Google báo từ|đến|đã liệt kê đủ (1/0)   A|mã TK|tên|pháp nhân|đã xác minh|nước|tổng QC từ|đến
  //   Q|tên miền|nước|Google báo từ|đến|đã liệt kê đủ (1/0)   R|tên miền|nước|mã TK|số mẫu ở nước đó
  //   (Q|tên miền|*|||1 = đã xét xong mọi nước)
  //   Chế độ theo dõi tài khoản: V|mã TK|tên|pháp nhân|đã xác minh|nước|Google báo từ|đến|đã liệt kê đủ
  //   W|mã mẫu|định dạng|bắt đầu|gần nhất|số ngày hiển thị   X|nước|số mẫu|Google báo từ|đến|đã liệt kê đủ (X|*|||| 1 = đã xét xong mọi nước)
  function advLines(advs) {
    const out = ['T|' + Math.floor(Date.now() / 1000)];
    for (const adv of advs) {
      const a = S.A[adv] || {}, b = S.Wb[adv] || ['', '', 0];
      out.push(['V', adv, a.name || '', a.legal || '', a.verified || 0, a.country || '', b[0], b[1], b[2] ? 1 : 0].join('|'));
      for (const [cr, r] of Object.entries(S.W[adv] || {})) out.push(['W', cr, ...r].join('|'));
      for (const [iso, c] of Object.entries(S.Wc[adv] || {})) out.push(['X', iso, c[0], c[1], c[2], c[3] ? 1 : 0].join('|'));
      if ((S.gi[adv] || 0) >= GEO.length) out.push('X|*||||1');
    }
    return out;
  }
  function lines(doms, noGeo) {
    if (S.mode === 'adv') return advLines(doms);
    const now = Math.floor(Date.now() / 1000), out = ['T|' + now];
    const advs = new Set();
    for (const dom of doms) {
      const g = {};
      for (const r of Object.values(S.C[dom] || {})) {
        const [adv, fmt, first, last, days, name] = r; advs.add(adv);
        const x = g[adv] = g[adv] || { name, n: 0, f: [0, 0, 0], act: 0, first: Infinity, last: 0, days: 0 };
        x.n++; if (fmt >= 1 && fmt <= 3) x.f[fmt - 1]++; if (now - last < 7 * 86400) x.act++;
        x.first = Math.min(x.first, first || Infinity); x.last = Math.max(x.last, last); x.days = Math.max(x.days, days);
      }
      for (const [adv, x] of Object.entries(g)) out.push(['G', dom, adv, x.name, x.n, ...x.f, x.act, x.first === Infinity ? 0 : x.first, x.last, x.days].join('|'));
      const b = S.Cb[dom]; if (b) out.push(['B', dom, b[0], b[1], b[2] ? 1 : 0].join('|'));
      for (const [iso, rb] of Object.entries(noGeo && noGeo.includes(dom) ? {} : S.Rb[dom] || {})) {
        out.push(['Q', dom, iso, rb[0], rb[1], rb[2] ? 1 : 0].join('|'));
        const per = {};
        for (const adv of Object.values((S.R[dom] || {})[iso] || {})) per[adv] = (per[adv] || 0) + 1;
        for (const [adv, n] of Object.entries(per)) out.push(['R', dom, iso, adv, n].join('|'));
      }
      if (!(noGeo && noGeo.includes(dom)) && (S.gi[dom] || 0) >= GL().length) out.push(['Q', dom, '*', '', '', 1].join('|'));
    }
    for (const [id, a] of Object.entries(S.A)) if (advs.has(id)) out.push(['A', id, a.name || '', a.legal || '', a.verified || 0, a.country || '', a.lo || '', a.hi || ''].join('|'));
    return out;
  }

  window.__bzAtc = { version: VERSION };
  // tab tải lại giữa chừng: quét tiếp
  window.addEventListener('load', () => {
    post();
    if (S.auto && S.queue.length && !['finished', 'stopped', 'blocked', 'error'].includes(S.phase)) setTimeout(run, 1500);
  });
  // quét xong thì giao kết quả (tiến trình nền đọc rồi đóng trang)
  setInterval(() => { if (!running && S.phase === 'finished' && S.runId && S.sent !== S.runId) { S.sent = S.runId; saveNow(); sendResult('finished'); } }, 2000);
})();
