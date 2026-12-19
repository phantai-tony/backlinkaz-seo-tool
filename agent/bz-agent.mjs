// BacklinkAZ: máy quét ở nhà cho Google ADS → Quét nhiều đối thủ (tool.backlinkaz.com, v0.39.0).
// Khi máy chủ bị Google giới hạn (429), tool xếp các tên miền còn lại cho máy này. Chương trình hỏi tool mỗi 30 giây; có việc thì mở
// Chrome chạy ngầm (hồ sơ riêng, không đụng Chrome và tài khoản Google của bạn), nạp bộ thu thập tool gửi xuống vào trang
// Google Ads Transparency Center, rồi gửi trạng thái và kết quả lên tool. Không đọc hay gửi gì khác trên máy.
// Cần Node.js 22 trở lên, không cần cài thêm gói nào.
//   node bz-agent.mjs --setup   nhập khóa máy (tạo ở Google ADS → Máy ở nhà) và thử kết nối
//   node bz-agent.mjs           chạy mãi (cai-dat.cmd đặt lệnh này tự chạy ngầm khi đăng nhập Windows)
//   node bz-agent.mjs --once    nhận và chạy một việc rồi thoát (để thử)
import { spawn } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync, appendFileSync, rmSync, statSync, renameSync } from 'node:fs';
import { homedir, hostname, platform, tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createInterface } from 'node:readline/promises';

const VERSION = '1.0.2';
const TOOL = process.env.BZ_TOOL || '__TOOL_ORIGIN__';
const HERE = dirname(fileURLToPath(import.meta.url));
const DATA = process.env.BZ_AGENT_DIR || (platform() === 'win32' ? join(process.env.LOCALAPPDATA || homedir(), 'BacklinkAZ-Agent') : join(homedir(), '.backlinkaz-agent'));
const CONF = join(DATA, 'config.json');
const LOG = join(DATA, 'agent.log');
mkdirSync(DATA, { recursive: true });

const sleep = ms => new Promise(r => setTimeout(r, ms));
function log(...a) {
  const line = new Date().toISOString().replace('T', ' ').slice(0, 19) + ' ' + a.join(' ');
  console.log(line);
  try {
    if (existsSync(LOG) && statSync(LOG).size > 5 * 1024 * 1024) renameSync(LOG, LOG + '.1');
    appendFileSync(LOG, line + '\n');
  } catch (e) {}
}
const conf = () => { try { return JSON.parse(readFileSync(CONF, 'utf8')); } catch (e) { return {}; } };

async function api(path, body) {
  const key = conf().key;
  if (!key) throw new Error('Chưa có khóa máy. Chạy: node bz-agent.mjs --setup');
  const r = await fetch(TOOL + path, {
    method: 'POST', headers: { 'Authorization': 'Bearer ' + key, 'Content-Type': 'application/json', 'User-Agent': 'BacklinkAZ-Agent/' + VERSION + ' (Node.js)' },
    body: JSON.stringify(Object.assign({ version: VERSION, host: hostname() }, body || {})), signal: AbortSignal.timeout(60000),
  });
  let j = null; try { j = await r.json(); } catch (e) {}
  if (!r.ok || !j || !j.ok) throw new Error((j && j.error) || ('Tool trả mã ' + r.status));
  return j;
}

// ---- Chrome chạy ngầm, điều khiển qua DevTools Protocol (WebSocket có sẵn trong Node 22) ----
function chromePath() {
  if (process.env.BZ_CHROME) return process.env.BZ_CHROME;
  const c = platform() === 'win32' ? [
    join(process.env.PROGRAMFILES || 'C:\\Program Files', 'Google\\Chrome\\Application\\chrome.exe'),
    join(process.env['PROGRAMFILES(X86)'] || 'C:\\Program Files (x86)', 'Google\\Chrome\\Application\\chrome.exe'),
    join(process.env.LOCALAPPDATA || '', 'Google\\Chrome\\Application\\chrome.exe'),
    join(process.env['PROGRAMFILES(X86)'] || 'C:\\Program Files (x86)', 'Microsoft\\Edge\\Application\\msedge.exe'),
    join(process.env.PROGRAMFILES || 'C:\\Program Files', 'Microsoft\\Edge\\Application\\msedge.exe'),
  ] : platform() === 'darwin' ? ['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge']
    : ['/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser'];
  return c.find(p => p && existsSync(p)) || null;
}

class Browser {
  async start() {
    const bin = chromePath();
    if (!bin) throw new Error('Không tìm thấy Chrome hoặc Edge trên máy');
    this.profile = join(DATA, 'chrome-profile');
    mkdirSync(this.profile, { recursive: true });
    const port = join(this.profile, 'DevToolsActivePort');
    try { rmSync(port); } catch (e) {}
    this.proc = spawn(bin, ['--headless=new', '--remote-debugging-port=0', '--user-data-dir=' + this.profile, '--no-first-run', '--no-default-browser-check',
      '--disable-extensions', '--disable-background-networking', '--disable-sync', '--mute-audio', '--window-size=1280,1000',
      ...(platform() === 'linux' && process.getuid && process.getuid() === 0 ? ['--no-sandbox'] : []), 'about:blank'], { stdio: 'ignore', windowsHide: true });
    for (let i = 0; i < 100 && !existsSync(port); i++) await sleep(200);
    if (!existsSync(port)) throw new Error('Chrome không mở được cổng điều khiển');
    const [p, path] = readFileSync(port, 'utf8').split('\n');
    this.ws = new WebSocket('ws://127.0.0.1:' + p.trim() + path.trim());
    await new Promise((ok, bad) => { this.ws.onopen = ok; this.ws.onerror = () => bad(new Error('Không kết nối được Chrome')); });
    this.n = 0; this.wait = new Map();
    this.ws.onmessage = ev => { const m = JSON.parse(ev.data); if (m.id && this.wait.has(m.id)) { this.wait.get(m.id)(m); this.wait.delete(m.id); } };
    const { targetId } = await this.call('Target.createTarget', { url: 'about:blank' });
    this.sid = (await this.call('Target.attachToTarget', { targetId, flatten: true })).sessionId;
    await this.call('Page.enable', {}, this.sid);
  }
  call(method, params, sessionId, ms = 30000) {
    const id = ++this.n;
    return new Promise((ok, bad) => {
      const t = setTimeout(() => { this.wait.delete(id); bad(new Error(method + ': Chrome không trả lời')); }, ms);
      this.wait.set(id, m => { clearTimeout(t); m.error ? bad(new Error(method + ': ' + m.error.message)) : ok(m.result || {}); });
      this.ws.send(JSON.stringify(Object.assign({ id, method, params }, sessionId ? { sessionId } : {})));
    });
  }
  async eval(expr) {
    const r = await this.call('Runtime.evaluate', { expression: expr, returnByValue: true }, this.sid, 20000);
    return r.result ? r.result.value : undefined;
  }
  async close() {
    try { await this.call('Browser.close', {}, null, 5000); } catch (e) {}
    try { this.ws.close(); } catch (e) {}
    await sleep(500);
    try { this.proc.kill(); } catch (e) {}
  }
}

const cmdJs = c => 'window.postMessage({__bz: "cmd", cmd: ' + JSON.stringify(c) + '}, location.origin), true';

async function runJob(job) {
  log('nhận lần quét #' + job.id + ': ' + job.domains.join(', '));
  const b = new Browser();
  try {
    await b.start();
    await b.call('Page.addScriptToEvaluateOnNewDocument', { source: job.script }, b.sid);
    await b.call('Page.navigate', { url: job.atc + '/?region=anywhere' }, b.sid);
    for (let i = 0; i < 40 && (await b.eval('document.readyState').catch(() => '')) !== 'complete'; i++) await sleep(500);
    await sleep(2000);
    const ok = await b.eval(job.start || ('window.postMessage({__bz: "cmd", cmd: "start", domains: ' + JSON.stringify(job.domains) + '}, location.origin), !!window.__bzAtc'));
    if (ok !== true) throw new Error('Trang Transparency Center không tải được trên máy ở nhà');
    let fails = 0;
    while (true) {
      await sleep(5000);
      let srv = null;
      try { srv = JSON.parse(await b.eval('JSON.stringify(window.__bzSrv || null)') || 'null'); } catch (e) { srv = null; }
      let r;
      try { r = await api('/api/agent/jobs/' + job.id + '/tick', { srv }); fails = 0; } catch (e) {
        if (++fails >= 60) throw new Error('mất kết nối tới tool 5 phút: ' + e.message); // giữ Chrome, thử lại nhịp sau
        log('không gửi được tiến độ: ' + e.message);
        continue;
      }
      if (r.cmd) await b.eval(cmdJs(r.cmd)).catch(() => {});
      if (r.end) { log('xong lần quét #' + job.id); return; }
      if (srv && srv.status && srv.status.prog && Math.random() < 0.1) log('#' + job.id + ' ' + (srv.status.cur || '') + ' ' + JSON.stringify(srv.status.prog));
    }
  } catch (e) {
    log('lỗi lần quét #' + job.id + ': ' + e.message);
    await api('/api/agent/jobs/' + job.id + '/tick', { error: e.message }).catch(() => {});
  } finally {
    await b.close();
  }
}

async function setup() {
  const rl = createInterface({ input: process.stdin, output: process.stdout });
  console.log('Máy quét ở nhà cho ' + TOOL);
  console.log('Dán khóa máy (bắt đầu bằng bza_, tạo ở Google ADS → Máy ở nhà), rồi Enter:');
  const key = (await rl.question('> ')).trim();
  rl.close();
  // xóa dòng vừa dán khỏi màn hình, chỉ để lại vài ký tự đầu (tránh lộ khóa khi chụp màn hình)
  if (process.stdout.isTTY) process.stdout.write('\x1b[1A\x1b[2K\r> ' + key.slice(0, 8) + '… (đã ẩn)\n');
  if (!/^bza_[0-9a-f]{40}$/.test(key)) { console.log('Khóa không đúng dạng.'); process.exit(1); }
  writeFileSync(CONF, JSON.stringify({ key }, null, 2), { mode: 0o600 });
  try {
    const j = await api('/api/agent/ping');
    console.log('Kết nối được tool. Tên máy trên tool: ' + j.name);
  } catch (e) { console.log('Chưa kết nối được: ' + e.message); process.exit(1); }
  console.log(chromePath() ? 'Chrome: ' + chromePath() : 'CHÚ Ý: không tìm thấy Chrome hoặc Edge, hãy cài Chrome.');
}

async function main() {
  const major = +process.versions.node.split('.')[0];
  if (major < 22) { console.log('Cần Node.js 22 trở lên (đang có ' + process.versions.node + ').'); process.exit(1); }
  if (process.argv.includes('--setup')) return setup();
  const once = process.argv.includes('--once');
  // một bản chạy mỗi lúc
  const lock = join(DATA, 'agent.pid');
  try { const old = +readFileSync(lock, 'utf8'); if (old && old !== process.pid) { process.kill(old, 0); log('đã có một bản đang chạy (pid ' + old + ')'); return; } } catch (e) {}
  writeFileSync(lock, String(process.pid));
  log('bắt đầu, phiên bản ' + VERSION + ', tool ' + TOOL);
  let wait = 30000;
  while (true) {
    try {
      const j = await api('/api/agent/next');
      wait = (j.poll || 30) * 1000;
      if (j.job) { await runJob(j.job); if (once) break; continue; }
      if (once) { log('không có việc'); break; }
    } catch (e) {
      log('không hỏi được tool: ' + e.message);
      wait = Math.min(300000, wait * 2);
    }
    await sleep(wait);
  }
}
main();
