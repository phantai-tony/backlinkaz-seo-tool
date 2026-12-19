// BacklinkAZ: gửi kết quả quét về tool bằng khóa của người dùng. Khóa chỉ lưu trong chrome.storage của extension.
const TOOL = '__TOOL_ORIGIN__';

async function setUpload(u) { await chrome.storage.local.set({ upload: Object.assign({ at: Date.now() }, u) }); }

async function upload(payload) {
  const { upload: prev, key } = await chrome.storage.local.get(['upload', 'key']);
  if (prev && prev.state === 'ok' && prev.runId === payload.runId) return { ok: true, dup: true }; // đã gửi lần này rồi
  if (prev && prev.state === 'sending' && prev.runId === payload.runId && Date.now() - prev.at < 60000) return { ok: true, busy: true };
  await chrome.storage.local.set({ unsent: payload });
  if (!key) { await setUpload({ state: 'error', runId: payload.runId, msg: 'Chưa có khóa. Dán khóa ở phần Khóa rồi bấm Gửi lại.' }); return { ok: false }; }
  await setUpload({ state: 'sending', runId: payload.runId });
  try {
    const r = await fetch(TOOL + '/api/ads/scans', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + key }, body: JSON.stringify(payload) });
    const j = await r.json().catch(() => ({}));
    if (r.ok && j.ok) {
      await chrome.storage.local.remove('unsent');
      await setUpload({ state: 'ok', runId: payload.runId, url: j.url, accounts: j.accounts, creatives: j.creatives, opened: j.opened, partial: payload.status === 'partial', latest: j.extension || '' });
      return { ok: true };
    }
    await setUpload({ state: 'error', runId: payload.runId, msg: j.error || ('Tool trả lỗi ' + r.status) });
  } catch (e) {
    await setUpload({ state: 'error', runId: payload.runId, msg: 'Không kết nối được tới ' + TOOL + '. Kiểm tra mạng rồi bấm Gửi lại.' });
  }
  return { ok: false };
}

async function ping() {
  const { key } = await chrome.storage.local.get('key');
  if (!key) return { ok: false, error: 'Chưa có khóa.' };
  try {
    const r = await fetch(TOOL + '/api/ads/ping', { headers: { 'Authorization': 'Bearer ' + key } });
    const j = await r.json().catch(() => ({}));
    return r.ok && j.ok ? { ok: true, email: j.email } : { ok: false, error: j.error || ('Tool trả lỗi ' + r.status) };
  } catch (e) {
    return { ok: false, error: 'Không kết nối được tới ' + TOOL + '.' };
  }
}

chrome.runtime.onMessage.addListener((m, sender, reply) => {
  if (!m) return;
  if (m.type === 'upload') { upload(m.payload).then(reply); return true; }
  if (m.type === 'retry') { chrome.storage.local.get('unsent').then(({ unsent }) => (unsent ? upload(unsent) : { ok: false })).then(reply); return true; }
  if (m.type === 'ping') { ping().then(reply); return true; }
});
