// BacklinkAZ: cầu nối giữa trang Transparency Center (collector.js) và extension (popup, sw.js).
// Chạy ở vùng riêng của extension; chỉ chuyển lệnh và kết quả, không đọc gì khác của trang.
(() => {
  const toPage = msg => window.postMessage(Object.assign({ __bz: 'cmd' }, msg), location.origin);

  window.addEventListener('message', ev => {
    if (ev.source !== window || ev.origin !== location.origin || !ev.data || ev.data.__bz !== 'evt') return;
    const d = ev.data;
    if (d.kind === 'status') {
      chrome.storage.local.set({ status: d.status, statusAt: Date.now() });
    } else if (d.kind === 'result' && d.payload) {
      chrome.runtime.sendMessage({ type: 'upload', payload: d.payload }).then(() => toPage({ cmd: 'sent', runId: d.payload.runId })).catch(() => {});
    }
  });

  // lệnh chờ sẵn từ popup (khi popup vừa mở tab này)
  async function kick() {
    const { pending } = await chrome.storage.local.get('pending');
    if (pending && Date.now() - pending.at < 120000) {
      await chrome.storage.local.remove('pending');
      toPage(pending.msg);
    }
  }

  chrome.runtime.onMessage.addListener((m, sender, reply) => {
    if (!m || !m.cmd) return;
    if (m.cmd === 'kick') kick(); else toPage(m);
    reply({ ok: true });
  });

  kick();
  toPage({ cmd: 'status' });
})();
