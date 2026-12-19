// BacklinkAZ: cửa sổ của extension. Lưu khóa, nhập tên miền, điều khiển tab Transparency Center, hiện tiến độ và kết quả gửi.
const TOOL = '__TOOL_ORIGIN__';
const ATC = '__ATC_ORIGIN__';
const $ = id => document.getElementById(id);
const RUNNING = ['list', 'detail'];

$('key-link').href = TOOL + '/ads/extension';
$('tool-link').href = TOOL + '/ads';

function msg(el, text, kind) { el.textContent = text || ''; el.className = 'msg' + (kind ? ' ' + kind : ''); }

async function atcTab() {
  const tabs = await chrome.tabs.query({ url: ATC + '/*' });
  return tabs[0] || null;
}

const WIN = { width: 1200, height: 860 };
/** Đưa tab Transparency Center ra cửa sổ riêng và hiện lên: tab bị ẩn thì Chrome gần như dừng nó. */
async function showAtc(tab) {
  const same = await chrome.tabs.query({ windowId: tab.windowId });
  if (same.length > 1) { await chrome.windows.create(Object.assign({ tabId: tab.id, focused: true }, WIN)); return; }
  await chrome.windows.update(tab.windowId, { focused: true, state: 'normal' });
  await chrome.tabs.update(tab.id, { active: true });
}

/** Gửi lệnh cho tab Transparency Center; chưa có tab thì mở cửa sổ riêng và để lệnh chờ sẵn. */
async function command(m) {
  const tab = await atcTab();
  if (tab && (m.cmd === 'start' || m.cmd === 'resume')) await showAtc(tab).catch(() => {});
  if (tab) {
    try { await chrome.tabs.sendMessage(tab.id, m); return true; } catch (e) {
      // tab mở từ trước khi cài extension: tải lại để extension vào được trang, lệnh chờ sẵn
      await chrome.storage.local.set({ pending: { msg: m, at: Date.now() } });
      await chrome.tabs.reload(tab.id);
      return true;
    }
  }
  await chrome.storage.local.set({ pending: { msg: m, at: Date.now() } });
  await chrome.windows.create(Object.assign({ url: ATC + '/?region=anywhere', focused: true }, WIN));
  return true;
}

// ---- khóa ----
async function showKey() {
  const { key, keyEmail } = await chrome.storage.local.get(['key', 'keyEmail']);
  $('key-none').hidden = !!key;
  $('key-have').hidden = !key;
  if (key) $('key-who').textContent = 'Đã lưu khóa ' + key.slice(0, 10) + '…' + (keyEmail ? ' (' + keyEmail + ')' : '');
}
$('key-save').addEventListener('click', async () => {
  const k = $('key-in').value.trim();
  if (!/^bzk_[a-f0-9]{40}$/.test(k)) { msg($('key-msg'), 'Khóa không đúng dạng. Khóa bắt đầu bằng bzk_ và dài 44 ký tự.', 'err'); return; }
  await chrome.storage.local.set({ key: k, keyEmail: '' });
  $('key-in').value = '';
  msg($('key-msg'), 'Đang kiểm tra khóa…');
  const r = await chrome.runtime.sendMessage({ type: 'ping' });
  if (r && r.ok) { await chrome.storage.local.set({ keyEmail: r.email }); msg($('key-msg'), 'Khóa đúng. Kết quả sẽ gửi về tài khoản ' + r.email + '.', 'ok'); }
  else msg($('key-msg'), (r && r.error) || 'Không kiểm tra được khóa.', 'err');
  showKey();
});
$('key-check').addEventListener('click', async () => {
  msg($('key-msg'), 'Đang kiểm tra khóa…');
  const r = await chrome.runtime.sendMessage({ type: 'ping' });
  if (r && r.ok) { await chrome.storage.local.set({ keyEmail: r.email }); msg($('key-msg'), 'Khóa đúng (' + r.email + ').', 'ok'); }
  else msg($('key-msg'), (r && r.error) || 'Không kiểm tra được khóa.', 'err');
  showKey();
});
$('key-del').addEventListener('click', async () => {
  await chrome.storage.local.remove(['key', 'keyEmail']);
  msg($('key-msg'), 'Đã xóa khóa khỏi extension.');
  showKey();
});

// ---- quét ----
$('go').addEventListener('click', async () => {
  const domains = $('doms').value.split(/[\s,;]+/).map(s => s.trim()).filter(Boolean);
  if (!domains.length) { msg($('prog-msg'), 'Gõ ít nhất một tên miền.', 'err'); $('prog-box').hidden = false; $('doms').focus(); return; }
  if (domains.length > 30) { msg($('prog-msg'), 'Mỗi lần quét tối đa 30 tên miền.', 'err'); $('prog-box').hidden = false; return; }
  const perAdv = Math.max(1, Math.min(10, parseInt($('per').value, 10) || 3));
  await chrome.storage.local.set({ lastDomains: $('doms').value, lastPer: perAdv, upload: null, status: { runId: 'new', phase: 'idle', req: domains, done: [], msg: 'Đang mở tab Transparency Center…' }, statusAt: Date.now() });
  await command({ cmd: 'start', domains, perAdv });
});
$('stop').addEventListener('click', () => command({ cmd: 'stop' }));
$('resume').addEventListener('click', () => command({ cmd: 'resume' }));
$('partial').addEventListener('click', () => command({ cmd: 'partial' }));
$('focus').addEventListener('click', async () => { const tab = await atcTab(); if (tab) showAtc(tab); });
$('up-retry').addEventListener('click', async () => { $('up-retry').disabled = true; await chrome.runtime.sendMessage({ type: 'retry' }); $('up-retry').disabled = false; });

const PHASE = { idle: 'Chờ', list: 'Đang liệt kê mẫu quảng cáo', detail: 'Đang mở mẫu để lấy quốc gia', finished: 'Đã quét xong', stopped: 'Đã dừng', blocked: 'Google đang giới hạn', error: 'Có lỗi' };

function render(st, at, up) {
  const live = st && RUNNING.includes(st.phase) && st.chay;
  const stale = st && RUNNING.includes(st.phase) && Date.now() - (at || 0) > 45000;
  $('go').disabled = !!live && !stale;
  $('stop').hidden = !live || stale;
  $('resume').hidden = !st || !(['stopped', 'blocked', 'error'].includes(st.phase) || stale) || !(st.queue || []).length;
  $('partial').hidden = !st || !['stopped', 'blocked', 'error'].includes(st.phase) || !(st.done || []).length;
  if (st && st.runId) {
    $('prog-box').hidden = false;
    const total = (st.req || []).length || 1, done = (st.done || []).length;
    let line = PHASE[st.phase] || st.phase;
    if (st.cur && RUNNING.includes(st.phase)) {
      const n = (st.mau || {})[st.cur] || 0, b = (st.bound || {})[st.cur] || [];
      line += ': ' + st.cur + ' (' + n + ' mẫu' + (b[0] ? ', Google báo ' + (b[0] === b[1] || !b[1] ? b[0] : b[0] + '–' + b[1]) : '') + ')';
      if (st.phase === 'detail' && st.prog && st.prog.plan) {
        const left = Math.max(0, st.prog.plan - st.prog.did), min = Math.ceil(left * 9 / 60);
        line += ', tài khoản ' + st.prog.i + '/' + st.prog.n + ', mẫu ' + st.prog.did + '/' + st.prog.plan + (left ? ', còn khoảng ' + min + ' phút cho sàn này' : '');
      }
    }
    if (st.paused || (live && st.hidden)) line = 'Tạm dừng: cửa sổ Transparency Center đang bị ẩn hoặc thu nhỏ. ' + line;
    if (stale) line = 'Tab Transparency Center không phản hồi (đã đóng?). Bấm Tiếp tục để mở lại và quét tiếp.';
    $('prog-line').textContent = line;
    let frac = done / total;
    if (st.phase === 'detail' && st.prog && st.prog.plan) frac += (st.prog.did / st.prog.plan) * 0.7 / total + 0.3 / total;
    else if (st.phase === 'list') frac += 0.1 / total;
    if (st.phase === 'finished') frac = 1;
    $('prog-bar').style.width = Math.round(Math.min(1, frac) * 100) + '%';
    $('prog-doms').replaceChildren(...(st.req || []).map(d => {
      const li = document.createElement('li');
      const n = (st.mau || {})[d];
      li.textContent = d + ': ' + ((st.done || []).includes(d) ? 'xong, ' + (n || 0) + ' mẫu' : d === st.cur ? 'đang quét' : 'chờ');
      return li;
    }));
    msg($('prog-msg'), (st.msg || '') + (st.loi429 ? (st.msg ? ' ' : '') + 'Google đã báo 429: ' + st.loi429 + ' lần.' : ''), st.phase === 'blocked' || st.phase === 'error' || st.paused ? 'err' : '');
    $('focus').hidden = !(live && !stale);
    $('prog-log').textContent = (st.log || []).join('\n');
  }
  $('up-box').hidden = !up;
  if (up) {
    const t = { sending: 'Đang gửi kết quả về tool…', ok: 'Đã gửi về tool' + (up.partial ? ' (phần đã quét)' : '') + ': ' + (up.accounts || 0) + ' tài khoản, ' + (up.creatives || 0) + ' mẫu quảng cáo, ' + (up.opened || 0) + ' mẫu đã mở.', error: up.msg || 'Gửi không được.' }[up.state] || '';
    msg($('up-line'), t, up.state === 'ok' ? 'ok' : up.state === 'error' ? 'err' : '');
    $('up-open').hidden = up.state !== 'ok' || !up.url;
    if (up.url && up.url.startsWith(TOOL + '/')) $('up-open').href = up.url;
    $('up-retry').hidden = up.state !== 'error';
    $('up-new').hidden = !(up.latest && up.latest !== chrome.runtime.getManifest().version);
    if (up.latest) $('up-new').textContent = 'Tool đã có extension bản ' + up.latest + ' (bạn đang dùng ' + chrome.runtime.getManifest().version + '). Tải lại ở trang Cài extension, giải nén đè thư mục cũ rồi bấm tải lại ở chrome://extensions.';
  }
}

async function refresh() {
  const { status, statusAt, upload } = await chrome.storage.local.get(['status', 'statusAt', 'upload']);
  render(status, statusAt, upload);
}

(async () => {
  const { lastDomains, lastPer } = await chrome.storage.local.get(['lastDomains', 'lastPer']);
  if (lastDomains) $('doms').value = lastDomains;
  if (lastPer) $('per').value = lastPer;
  await showKey();
  await refresh();
  const tab = await atcTab();
  if (tab) chrome.tabs.sendMessage(tab.id, { cmd: 'status' }).catch(() => {});
})();
chrome.storage.onChanged.addListener(refresh);
setInterval(refresh, 5000);
