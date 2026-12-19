<?php
/**
 * v0.26.0: dựng trang bằng Chrome không giao diện, rồi so HTML máy chủ trả về với trang sau khi JavaScript chạy
 * (nội dung, link, title, canonical, noindex do JavaScript tạo hoặc đổi; lỗi JavaScript; chuyển hướng bằng JavaScript).
 *
 * Nguyên tắc để nhẹ cho VPS:
 *  - Mặc định tắt. Bật cho từng website (số trang dựng mỗi lần quét), chỉ chạy từ cron (dòng lệnh), không chạy trong yêu cầu web.
 *  - Mỗi lúc một trình duyệt, một tab; không tải ảnh, video, font, khung nhúng; mỗi trang chờ tối đa RENDER_WAIT_MS.
 *  - Trước khi mở Chrome: kiểm tra RAM trống và tải CPU; thiếu thì chờ, quá 10 phút thì bỏ phần dựng trang của lần quét đó.
 *  - Khi cron chạy bằng root, Chrome chạy dưới tài khoản không có quyền (mặc định nobody) qua setpriv.
 * PHP điều khiển Chrome bằng DevTools Protocol trên đường ống (--remote-debugging-pipe): không cần Node, không mở cổng mạng.
 */
declare(strict_types=1);

const RENDER_WAIT_MS   = 12000; // chờ tối đa cho một trang
const RENDER_SETTLE_MS = 4000;  // sau sự kiện load, chờ mạng lặng tối đa chừng này (trang liên tục gọi máy chủ không bao giờ lặng)
const RENDER_MAX_PAGES = 300;   // trần số trang dựng mỗi lần quét của một website
const RENDER_MIN_FREE  = 500;   // MB RAM trống tối thiểu để mở Chrome
const RENDER_CODES     = ['js_content', 'js_links', 'js_noindex', 'js_canonical', 'js_meta', 'js_redirect', 'js_error'];

/** Một tiến trình Chrome không giao diện, điều khiển qua đường ống. */
final class Chrome
{
    public static string $lastError = '';
    public string $version = '';
    public string $ua      = '';
    /** @var resource */
    private $proc;
    /** @var resource */
    private $in;
    /** @var resource */
    private $out;
    private string $dir;
    private int $seq      = 0;
    private string $buf   = '';
    /** @var callable|null nhận mọi sự kiện đọc được trong lúc chờ */
    private $handler      = null;
    private array $hostOk = [];

    /** Đường dẫn Chrome / Chromium trên máy chủ, hoặc '' khi chưa cài. */
    public static function binary(): string
    {
        foreach (array_filter([(string) cfg('chrome_bin', ''), '/usr/bin/google-chrome-stable', '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/chrome-headless-shell', '/snap/bin/chromium']) as $b) {
            if (@is_file($b) && @is_executable($b)) {
                return $b;
            }
        }
        return '';
    }

    /** Chỉ dòng lệnh mới được mở Chrome, và PHP phải cho dùng proc_open. */
    public static function canSpawn(): bool
    {
        return PHP_SAPI === 'cli' && function_exists('proc_open');
    }

    private static function tool(string $name): string
    {
        foreach (['/usr/bin/', '/bin/', '/usr/sbin/', '/sbin/'] as $d) {
            if (@is_executable($d . $name)) {
                return $d . $name;
            }
        }
        return '';
    }

    /** Tài khoản không có quyền để chạy Chrome khi PHP đang là root: [uid, gid, tên], hoặc null khi không cần / không có. */
    public static function dropUser(): ?array
    {
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            return null;
        }
        $pw = posix_getpwnam((string) cfg('render_user', 'nobody'));
        return $pw && (int) $pw['uid'] !== 0 ? [(int) $pw['uid'], (int) $pw['gid'], (string) $pw['name']] : null;
    }

    /** Mở Chrome. Tiến trình tự bị kết thúc sau $life giây (lệnh timeout), phòng khi PHP dừng giữa chừng. */
    public static function launch(int $life = 90): ?self
    {
        self::$lastError = '';
        $bin             = self::binary();
        if ($bin === '') {
            self::$lastError = 'Chưa cài Chrome trên máy chủ';
            return null;
        }
        if (!self::canSpawn()) {
            self::$lastError = 'PHP dòng lệnh không được dùng proc_open (disable_functions)';
            return null;
        }
        $dir = rtrim(sys_get_temp_dir(), '/') . '/seotool-chrome-' . bin2hex(random_bytes(6));
        if (!@mkdir($dir, 0700, true)) {
            self::$lastError = 'Không tạo được thư mục tạm ' . $dir;
            return null;
        }
        $cmd = [];
        if (($t = self::tool('timeout')) !== '') {
            array_push($cmd, $t, '-k', '3', (string) $life);
        }
        if (($n = self::tool('nice')) !== '') {
            array_push($cmd, $n, '-n', '10');
        }
        $root = function_exists('posix_geteuid') && posix_geteuid() === 0;
        if ($root) {
            $user = self::dropUser();
            $sp   = self::tool('setpriv');
            if ($user && $sp !== '') {
                @chown($dir, $user[0]);
                @chgrp($dir, $user[1]);
                array_push($cmd, $sp, '--reuid=' . $user[0], '--regid=' . $user[1], '--clear-groups');
            } elseif (!cfg('render_allow_root', false)) {
                self::rm($dir);
                self::$lastError = 'Cron chạy bằng root nhưng thiếu lệnh setpriv hoặc tài khoản ' . cfg('render_user', 'nobody') . ' để hạ quyền Chrome';
                return null;
            }
        }
        array_push(
            $cmd,
            $bin,
            '--headless=new',
            '--remote-debugging-pipe',
            '--no-sandbox',
            '--disable-gpu',
            '--disable-dev-shm-usage',
            '--no-first-run',
            '--no-default-browser-check',
            '--disable-extensions',
            '--disable-background-networking',
            '--disable-sync',
            '--disable-default-apps',
            '--disable-component-update',
            '--disable-breakpad',
            '--disable-crash-reporter',
            '--disable-site-isolation-trials',
            '--disable-features=IsolateOrigins,site-per-process,Translate,MediaRouter,OptimizationHints,AutofillServerCommunication,CalculateNativeWinOcclusion',
            '--mute-audio',
            '--hide-scrollbars',
            '--blink-settings=imagesEnabled=false',
            '--js-flags=--max-old-space-size=384',
            '--renderer-process-limit=2',
            '--window-size=412,915',
            '--user-data-dir=' . $dir . '/profile',
            'about:blank'
        );
        $spec = [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', $dir . '/stderr.log', 'w'], 3 => ['pipe', 'r'], 4 => ['pipe', 'w']];
        $env  = ['HOME' => $dir, 'XDG_CONFIG_HOME' => $dir . '/.config', 'XDG_CACHE_HOME' => $dir . '/.cache', 'PATH' => '/usr/local/bin:/usr/bin:/bin', 'LANG' => 'C.UTF-8', 'TZ' => 'UTC'];
        $proc = @proc_open($cmd, $spec, $pipes, $dir, $env);
        if (!is_resource($proc)) {
            self::rm($dir);
            self::$lastError = 'Không chạy được lệnh mở Chrome';
            return null;
        }
        $c       = new self();
        $c->proc = $proc;
        $c->in   = $pipes[3];
        $c->out  = $pipes[4];
        $c->dir  = $dir;
        stream_set_blocking($c->out, false);
        $v = $c->call('Browser.getVersion', [], '', 20);
        if ($v === null) {
            $err = trim((string) @file_get_contents($dir . '/stderr.log', false, null, 0, 600));
            $c->close();
            self::$lastError = 'Chrome không trả lời' . ($err !== '' ? ': ' . short((string) preg_replace('/\s+/', ' ', $err), 220) : '');
            return null;
        }
        $c->version = (string) preg_replace('#^[A-Za-z]+/#', '', (string) ($v['product'] ?? ''));
        // Trang nhận được trình duyệt điện thoại thật (Google dựng trang bằng Googlebot điện thoại), kèm tên công cụ
        $major = (int) $c->version ?: 120;
        $c->ua = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/' . $major . '.0.0.0 Mobile Safari/537.36 BacklinkAZ-SEO-Tool/' . APP_VERSION . ' (+https://tool.backlinkaz.com/bot)';
        $c->call('Browser.setDownloadBehavior', ['behavior' => 'deny'], '', 5);
        return $c;
    }

    public function send(string $method, array $params = [], string $session = ''): int
    {
        $id  = ++$this->seq;
        $msg = ['id' => $id, 'method' => $method, 'params' => (object) $params];
        if ($session !== '') {
            $msg['sessionId'] = $session;
        }
        $data = json_encode($msg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\0";
        $len  = strlen($data);
        for ($off = 0; $off < $len;) {
            $w = @fwrite($this->in, substr($data, $off));
            if ($w === false || $w === 0) {
                break;
            }
            $off += $w;
        }
        return $id;
    }

    /** Đọc một thông điệp; null khi hết giờ hoặc Chrome đã đóng. */
    public function read(float $timeout): ?array
    {
        $end = microtime(true) + $timeout;
        while (true) {
            if (($pos = strpos($this->buf, "\0")) !== false) {
                $raw       = substr($this->buf, 0, $pos);
                $this->buf = substr($this->buf, $pos + 1);
                $m         = json_decode($raw, true);
                if (is_array($m)) {
                    return $m;
                }
                continue;
            }
            $left = $end - microtime(true);
            if ($left <= 0 || !is_resource($this->out) || feof($this->out)) {
                return null;
            }
            $r = [$this->out];
            $w = $e = null;
            if (@stream_select($r, $w, $e, (int) $left, (int) (($left - (int) $left) * 1e6)) > 0) {
                $chunk = fread($this->out, 262144);
                if ($chunk !== false && $chunk !== '') {
                    $this->buf .= $chunk;
                }
            }
        }
    }

    /** Gửi lệnh và chờ kết quả; sự kiện đến trong lúc chờ được chuyển cho $this->handler. Trả null khi lỗi / hết giờ. */
    public function call(string $method, array $params = [], string $session = '', float $timeout = 10): ?array
    {
        $id  = $this->send($method, $params, $session);
        $end = microtime(true) + $timeout;
        while (($left = $end - microtime(true)) > 0) {
            $m = $this->read($left);
            if ($m === null) {
                return null;
            }
            if (($m['id'] ?? null) === $id) {
                return isset($m['error']) ? null : (array) ($m['result'] ?? []);
            }
            if (isset($m['method']) && $this->handler) {
                ($this->handler)($m);
            }
        }
        return null;
    }

    /** Địa chỉ có được phép tải không (cùng quy tắc với Http::allowed: không vào mạng nội bộ của máy chủ). */
    private function allowed(string $url): bool
    {
        $p = parse_url($url);
        $k = strtolower(($p['scheme'] ?? '') . '://' . ($p['host'] ?? '') . ':' . ($p['port'] ?? ''));
        return $this->hostOk[$k] ??= Http::allowed($url);
    }

    /**
     * Dựng một trang. Trả ['ok', 'error', 'status' (mã HTTP của tài liệu), 'final' (địa chỉ sau khi dựng), 'raw' (HTML Chrome nhận được),
     * 'html' (trang sau khi JavaScript chạy), 'errors' (lỗi JavaScript), 'requests', 'blocked', 'timeout', 'ms'].
     */
    public function page(string $url, int $waitMs = RENDER_WAIT_MS): array
    {
        $t0  = microtime(true);
        $out = ['ok' => false, 'error' => '', 'status' => 0, 'final' => '', 'raw' => null, 'html' => '', 'errors' => [], 'requests' => 0, 'blocked' => 0, 'timeout' => false, 'ms' => 0];
        if (!Http::allowed($url)) {
            $out['error'] = 'Địa chỉ không được phép tải';
            return $out;
        }
        $ctx = (string) (($this->call('Target.createBrowserContext', ['disposeOnDetach' => true]) ?? [])['browserContextId'] ?? '');
        $tid = (string) (($this->call('Target.createTarget', ['url' => 'about:blank'] + ($ctx !== '' ? ['browserContextId' => $ctx] : [])) ?? [])['targetId'] ?? '');
        $sid = $tid !== '' ? (string) (($this->call('Target.attachToTarget', ['targetId' => $tid, 'flatten' => true]) ?? [])['sessionId'] ?? '') : '';
        if ($sid === '') {
            $out['error'] = 'Không mở được tab mới';
            return $out;
        }
        $st = ['pending' => [], 'net' => microtime(true), 'loaded' => false, 'loadAt' => 0.0, 'doc' => '', 'docs' => 0, 'navErr' => '', 'crashed' => false, 'navId' => 0, 'kids' => []];
        $this->handler = function (array $m) use (&$st, &$out, $sid, $tid): void {
            $sess = (string) ($m['sessionId'] ?? '');
            $p    = (array) ($m['params'] ?? []);
            // Web worker của trang là một phiên con: cũng phải qua bộ lọc yêu cầu mạng trước khi được chạy
            if ($sess === $sid && $m['method'] === 'Target.attachedToTarget') {
                $kid               = (string) ($p['sessionId'] ?? '');
                $st['kids'][$kid] = true;
                $this->send('Fetch.enable', ['patterns' => [['urlPattern' => '*']]], $kid);
                $this->send('Runtime.runIfWaitingForDebugger', [], $kid);
                return;
            }
            if ($sess !== $sid && !isset($st['kids'][$sess])) {
                return;
            }
            switch ($m['method']) {
                case 'Fetch.requestPaused':
                    $u    = (string) ($p['request']['url'] ?? '');
                    $type = (string) ($p['resourceType'] ?? '');
                    $out['requests']++;
                    $http = (bool) preg_match('#^https?://#i', $u);
                    // Không tải ảnh, video, font, khung nhúng; không vào mạng nội bộ; chặn trang gọi máy chủ không dứt
                    $deny = $http && (in_array($type, ['Image', 'Media', 'Font'], true) || ($type === 'Document' && $sess === $sid && ($p['frameId'] ?? '') !== $tid) || $out['requests'] > 400 || !$this->allowed($u));
                    if ($deny) {
                        $out['blocked']++;
                        $this->send('Fetch.failRequest', ['requestId' => $p['requestId'], 'errorReason' => 'BlockedByClient'], $sess);
                    } else {
                        $this->send('Fetch.continueRequest', ['requestId' => $p['requestId']], $sess);
                    }
                    break;
                case 'Network.requestWillBeSent':
                    $st['pending'][(string) $p['requestId']] = true;
                    $st['net']                               = microtime(true);
                    if (($p['type'] ?? '') === 'Document' && ($p['frameId'] ?? '') === $tid) {
                        if ($st['doc'] !== (string) $p['requestId']) {
                            $st['docs']++;
                        }
                        $st['doc'] = (string) $p['requestId'];
                    }
                    break;
                case 'Network.responseReceived':
                    if ((string) $p['requestId'] === $st['doc'] && $st['docs'] === 1) {
                        $out['status'] = (int) ($p['response']['status'] ?? 0);
                    }
                    break;
                case 'Network.loadingFinished':
                case 'Network.loadingFailed':
                    unset($st['pending'][(string) $p['requestId']]);
                    $st['net'] = microtime(true);
                    break;
                case 'Page.frameStartedLoading':
                    if (($p['frameId'] ?? '') === $tid) {
                        $st['loaded'] = false;
                    }
                    break;
                case 'Page.loadEventFired':
                    $st['loaded'] = true;
                    $st['loadAt'] = microtime(true);
                    break;
                case 'Page.javascriptDialogOpening':
                    $this->send('Page.handleJavaScriptDialog', ['accept' => true], $sid);
                    break;
                case 'Runtime.exceptionThrown':
                    $d    = (array) ($p['exceptionDetails'] ?? []);
                    $text = trim((string) (preg_split('/\R/', (string) ($d['exception']['description'] ?? ''))[0] ?? ''));
                    $text = $text !== '' ? $text : trim((string) ($d['text'] ?? 'Lỗi JavaScript'));
                    $file = basename((string) parse_url((string) ($d['url'] ?? ''), PHP_URL_PATH));
                    $out['errors'][short($text, 140) . ($file !== '' ? ' (' . $file . ':' . ((int) ($d['lineNumber'] ?? 0) + 1) . ')' : '')] = true;
                    break;
                case 'Inspector.targetCrashed':
                    $st['crashed'] = true;
                    break;
            }
        };
        foreach ([['Page.enable', []], ['Runtime.enable', []], ['Network.enable', []], ['Network.setBypassServiceWorker', ['bypass' => true]],
            ['Target.setAutoAttach', ['autoAttach' => true, 'waitForDebuggerOnStart' => true, 'flatten' => true]],
            // Service worker chạy ngoài tab nên không qua được bộ lọc yêu cầu: tắt hẳn (trang thấy như trình duyệt không hỗ trợ)
            ['Page.addScriptToEvaluateOnNewDocument', ['source' => 'try{delete Navigator.prototype.serviceWorker}catch(e){}']],
            ['Fetch.enable', ['patterns' => [['urlPattern' => '*']]]],
            ['Emulation.setDeviceMetricsOverride', ['width' => 412, 'height' => 915, 'deviceScaleFactor' => 1, 'mobile' => true]],
            ['Emulation.setUserAgentOverride', ['userAgent' => $this->ua, 'acceptLanguage' => 'en,vi;q=0.8']]] as [$method, $params]) {
            $this->call($method, $params, $sid, 5);
        }
        $st['navId'] = $this->send('Page.navigate', ['url' => $url], $sid);
        $end         = $t0 + $waitMs / 1000;
        while (true) {
            $now = microtime(true);
            if ($st['crashed'] || $st['navErr'] !== '' || $now >= $end) {
                $out['timeout'] = $now >= $end;
                break;
            }
            if ($st['loaded']) {
                $quiet = $now - $st['net'];
                $n     = count($st['pending']);
                if (($n === 0 && $quiet >= 0.5) || ($n <= 2 && $quiet >= 1.5) || $quiet >= 3 || $now - $st['loadAt'] >= RENDER_SETTLE_MS / 1000) {
                    break;
                }
            }
            $m = $this->read(min(0.2, max(0.01, $end - $now)));
            if ($m === null) {
                if (!is_resource($this->out) || feof($this->out)) {
                    $st['crashed'] = true;
                }
                continue;
            }
            if (($m['id'] ?? null) === $st['navId']) {
                $st['navErr'] = (string) ($m['result']['errorText'] ?? ($m['error']['message'] ?? ''));
            } elseif (isset($m['method'])) {
                ($this->handler)($m);
            }
        }
        if ($st['crashed']) {
            $out['error'] = 'Chrome dừng đột ngột khi dựng trang';
        } elseif ($st['navErr'] !== '') {
            $out['error'] = 'Không mở được trang: ' . short($st['navErr'], 120);
        } elseif ($out['timeout'] && !$st['loaded'] && $out['status'] === 0) {
            $out['error'] = 'Hết ' . round($waitMs / 1000) . ' giây chờ mà trang chưa tải';
        } else {
            $ev  = $this->call('Runtime.evaluate', ['expression' => '(function(){var h=document.documentElement?document.documentElement.outerHTML:"";return JSON.stringify({u:location.href,h:h.length>4000000?h.slice(0,4000000):h});})()', 'returnByValue' => true], $sid, 8);
            $val = json_decode((string) ($ev['result']['value'] ?? ''), true);
            if (!is_array($val) || (string) $val['h'] === '') {
                $out['error'] = 'Không đọc được trang sau khi dựng';
            } else {
                $out['ok']    = true;
                $out['html']  = '<!DOCTYPE html>' . $val['h'];
                $out['final'] = (string) $val['u'];
                // HTML gốc đúng như Chrome nhận (cùng trình duyệt, cùng thời điểm): chỉ lấy khi trang không tự chuyển sang tài liệu khác
                if ($st['docs'] === 1 && $st['doc'] !== '') {
                    $body = $this->call('Network.getResponseBody', ['requestId' => $st['doc']], $sid, 8);
                    if ($body !== null && isset($body['body'])) {
                        $out['raw'] = !empty($body['base64Encoded']) ? (string) base64_decode((string) $body['body']) : (string) $body['body'];
                    }
                }
            }
        }
        $this->handler = null;
        $this->call('Target.closeTarget', ['targetId' => $tid], '', 3);
        if ($ctx !== '') {
            $this->call('Target.disposeBrowserContext', ['browserContextId' => $ctx], '', 3);
        }
        $out['errors'] = array_slice(array_keys($out['errors']), 0, 10);
        $out['ms']     = (int) round((microtime(true) - $t0) * 1000);
        return $out;
    }

    /** Bộ nhớ thật (PSS, MB) của Chrome và các tiến trình con đang chạy, để báo trong bản kiểm tra. */
    public function memoryMb(): int
    {
        $kb = 0;
        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $f) {
            $cmd = (string) @file_get_contents($f);
            if ($cmd === '' || !str_contains($cmd, $this->dir)) {
                continue;
            }
            $d = dirname($f);
            if (preg_match('/^Pss:\s+(\d+)/m', (string) @file_get_contents($d . '/smaps_rollup'), $m) || preg_match('/^VmRSS:\s+(\d+)/m', (string) @file_get_contents($d . '/status'), $m)) {
                $kb += (int) $m[1];
            }
        }
        return (int) round($kb / 1024);
    }

    /** v0.37.0: giữ thư mục tạm "mới" để sweep() không xóa khi Chrome chạy lâu hơn 1 giờ (quét quảng cáo đối thủ). */
    public function touchDir(): void
    {
        @touch($this->dir);
    }

    public function close(): void
    {
        $this->handler = null;
        if (is_resource($this->in)) {
            $this->send('Browser.close');
            $this->read(1.5);
            @fclose($this->in);
        }
        if (is_resource($this->out)) {
            @fclose($this->out);
        }
        if (is_resource($this->proc)) {
            for ($i = 0; $i < 20 && (proc_get_status($this->proc)['running'] ?? false); $i++) {
                usleep(100000);
            }
            if (proc_get_status($this->proc)['running'] ?? false) {
                @proc_terminate($this->proc, 9);
            }
            @proc_close($this->proc);
        }
        self::rm($this->dir);
    }

    /** Xóa một thư mục tạm của Chrome (chỉ nhận thư mục do launch() tạo). */
    public static function rm(string $dir): void
    {
        if (!str_contains($dir, '/seotool-chrome-') || !is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    /** Dọn thư mục tạm còn sót từ lần chạy bị dừng giữa chừng (cũ hơn 1 giờ). */
    public static function sweep(): void
    {
        foreach (glob(rtrim(sys_get_temp_dir(), '/') . '/seotool-chrome-*', GLOB_ONLYDIR) ?: [] as $d) {
            if ((int) @filemtime($d) < time() - 3600) {
                self::rm($d);
            }
        }
    }
}

final class Render
{
    public static function schema(string $pk, string $tail, bool $mysql): array
    {
        $long = $mysql ? 'MEDIUMTEXT' : 'TEXT';
        return ["CREATE TABLE IF NOT EXISTS renders (
            site_id BIGINT NOT NULL, url_id BIGINT NOT NULL, at DATETIME NOT NULL, ms INT NOT NULL DEFAULT 0, status INT NOT NULL DEFAULT 0,
            error VARCHAR(250) NOT NULL DEFAULT '', final_url VARCHAR(700) NOT NULL DEFAULT '',
            words_raw INT NOT NULL DEFAULT 0, words_dom INT NOT NULL DEFAULT 0, links_raw INT NOT NULL DEFAULT 0, links_dom INT NOT NULL DEFAULT 0, links_js INT NOT NULL DEFAULT 0,
            title TEXT, description TEXT, h1 TEXT, canonical VARCHAR(700) NOT NULL DEFAULT '', robots_meta VARCHAR(190) NOT NULL DEFAULT '', data $long)$tail"];
    }

    public static function indexes(): array
    {
        return ['renders_url' => 'CREATE UNIQUE INDEX renders_url ON renders (url_id)', 'renders_site' => 'CREATE INDEX renders_site ON renders (site_id, at)'];
    }

    /**
     * Cron (dòng lệnh) ghi lại máy chủ có dựng trang được không, để trang web (không được phép chạy Chrome) biết mà hiển thị.
     * Hỏi phiên bản Chrome tối đa mỗi giờ một lần.
     */
    public static function probe(bool $force = false): array
    {
        $old = self::state();
        $bin = Chrome::binary();
        if (!$force && ($old['bin'] ?? null) === $bin && ($old['at'] ?? 0) > time() - 3600 && ($old['spawn'] ?? null) === Chrome::canSpawn()) {
            return $old;
        }
        $s = ['bin' => $bin, 'spawn' => Chrome::canSpawn(), 'ver' => '', 'why' => '', 'user' => '', 'at' => time()];
        if ($bin === '') {
            $s['why'] = 'Chưa cài Chrome trên máy chủ';
        } elseif (!$s['spawn']) {
            $s['why'] = 'PHP dòng lệnh không được dùng proc_open (xem disable_functions trong php-cli.ini)';
        } else {
            $c = Chrome::launch(30);
            if ($c) {
                $s['ver']  = $c->version;
                $s['user'] = (Chrome::dropUser() ?? [2 => function_exists('posix_geteuid') ? (string) (posix_getpwuid(posix_geteuid())['name'] ?? '') : ''])[2];
                $c->close();
            } else {
                $s['why'] = Chrome::$lastError;
            }
        }
        $s['ok'] = $s['ver'] !== '';
        q('DELETE FROM meta WHERE k = ?', ['render:cli']);
        q('INSERT INTO meta (k, v) VALUES (?, ?)', ['render:cli', json_encode($s, JSON_UNESCAPED_UNICODE)]);
        return $s;
    }

    public static function state(): array
    {
        return (array) json_decode((string) val('SELECT v FROM meta WHERE k = ?', ['render:cli']), true);
    }

    public static function ready(): bool
    {
        return !empty(self::state()['ok']);
    }

    /** Số trang dựng tối đa mỗi lần quét của website (0 = tắt). */
    public static function cap(array $site): int
    {
        return max(0, min((int) ($site['render_max'] ?? 0), (int) cfg('render_max_pages', RENDER_MAX_PAGES)));
    }

    /** Lần quét đang chạy của website: ['id', 'started_at'], hoặc null. */
    private static function scan(int $siteId): ?array
    {
        return row("SELECT id, started_at FROM scans WHERE site_id = ? AND status = 'running' ORDER BY id DESC LIMIT 1", [$siteId]);
    }

    private static function meta(string $key, ?string $value = null): string
    {
        if ($value === null) {
            return (string) val('SELECT v FROM meta WHERE k = ?', [$key]);
        }
        q('DELETE FROM meta WHERE k = ?', [$key]);
        if ($value !== '') {
            q('INSERT INTO meta (k, v) VALUES (?, ?)', [$key, $value]);
        }
        return $value;
    }

    private const TODO = "FROM urls u WHERE u.site_id = ? AND u.indexable = 1 AND u.crawled_at IS NOT NULL AND u.crawled_at >= ? AND NOT EXISTS (SELECT 1 FROM renders r WHERE r.url_id = u.id AND r.at >= u.crawled_at)";

    /** Số trang còn phải dựng trong lần quét đang chạy (0 khi tắt, chưa cài Chrome, hết trần, hoặc đã bỏ qua lần này). */
    public static function pending(array $site): int
    {
        $siteId = (int) $site['id'];
        $cap    = self::cap($site);
        $scan   = $cap > 0 && self::ready() ? self::scan($siteId) : null;
        if ($scan === null || self::meta('renderskip:' . $siteId) === (string) $scan['id']) {
            return 0;
        }
        $done = (int) val('SELECT COUNT(*) FROM renders WHERE site_id = ? AND at >= ?', [$siteId, $scan['started_at']]);
        return max(0, min($cap - $done, (int) val('SELECT COUNT(*) ' . self::TODO, [$siteId, $scan['started_at']])));
    }

    /** Bỏ phần dựng trang của lần quét đang chạy (ghi lý do), để lượt quét kết thúc được mà không chờ Chrome. */
    public static function skipScan(int $siteId, string $why): void
    {
        if (($scan = self::scan($siteId)) !== null) {
            self::meta('renderskip:' . $siteId, (string) $scan['id']);
            self::meta('rendernote:' . $siteId, $why);
            self::meta('renderwait:' . $siteId, '');
        }
    }

    /** Ghi chú của lần dựng trang gần nhất (vì sao bỏ qua), để hiện ở giao diện. */
    public static function note(int $siteId): string
    {
        return self::meta('rendernote:' . $siteId);
    }

    public static function freeMb(): ?int
    {
        return preg_match('/^MemAvailable:\s+(\d+)\s*kB/m', (string) @file_get_contents('/proc/meminfo'), $m) ? (int) round((int) $m[1] / 1024) : null;
    }

    /**
     * Dựng một lượt trang trong khoảng $budget giây. Trả ['done' => số trang vừa dựng, 'left' => còn lại, 'wait' => giây nên chờ, 'note'].
     * 'left' = 0 nghĩa là phần dựng trang của lần quét này đã xong (hoặc bị bỏ qua, lý do ở Render::note).
     */
    public static function batch(array $site, float $budget = 25.0): array
    {
        $siteId = (int) $site['id'];
        $start  = (string) (self::scan($siteId)['started_at'] ?? '');
        $left   = self::pending($site);
        if ($start === '' || $left === 0) {
            return ['done' => 0, 'left' => 0, 'wait' => 0, 'note' => ''];
        }
        $skip = function (string $why) use ($siteId): array {
            self::skipScan($siteId, $why);
            return ['done' => 0, 'left' => 0, 'wait' => 0, 'note' => $why];
        };
        // Máy chủ đang bận hoặc thiếu RAM: chờ; quá 10 phút thì bỏ phần dựng trang của lần quét này để không treo lượt quét
        $free  = self::freeMb();
        $load  = function_exists('sys_getloadavg') ? (float) (sys_getloadavg()[0] ?? 0) : 0.0;
        $cores = max(1, cpu_cores());
        $busy  = ($free !== null && $free < (int) cfg('render_min_free_mb', RENDER_MIN_FREE)) ? 'RAM trống còn ' . $free . ' MB' : ($load > (float) cfg('render_max_load', $cores * 2.0) ? 'tải CPU ' . round($load, 1) : '');
        if ($busy !== '') {
            $since = (int) self::meta('renderwait:' . $siteId) ?: (int) self::meta('renderwait:' . $siteId, (string) time());
            if (time() - $since > 600) {
                return $skip('Bỏ qua dựng trang ở lần quét ' . fmt_date($start) . ': máy chủ bận quá 10 phút (' . $busy . ').');
            }
            return ['done' => 0, 'left' => $left, 'wait' => 60, 'note' => 'Chờ máy chủ rảnh để dựng trang (' . $busy . ')'];
        }
        self::meta('renderwait:' . $siteId, '');
        Chrome::sweep();
        $chrome = Chrome::launch((int) $budget + 60);
        if (!$chrome) {
            return $skip('Bỏ qua dựng trang ở lần quét ' . fmt_date($start) . ': ' . Chrome::$lastError . '.');
        }
        self::meta('rendernote:' . $siteId, '');
        $robots  = Crawler::robots((string) $site['home_url']);
        $partial = Scans::partialSince($siteId) !== null;
        $total   = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ?', [$siteId]);
        $end     = microtime(true) + $budget;
        $done    = 0;
        $fails   = 0;
        while ($left > 0 && microtime(true) < $end && $fails < 3) {
            $u = row('SELECT u.id, u.url, u.depth, u.in_sitemap ' . self::TODO . ' ORDER BY u.depth, u.in_sitemap DESC, u.id LIMIT 1', [$siteId, $start]);
            if (!$u) {
                $left = 0;
                break;
            }
            $ok = self::one($chrome, $site, $u, $robots, $partial, $total);
            $fails = $ok ? 0 : $fails + 1;
            $done++;
            $left--;
        }
        $chrome->close();
        return ['done' => $done, 'left' => max(0, min($left, self::pending($site))), 'wait' => 0, 'note' => ''];
    }

    /** Dựng một trang, lưu kết quả và các lỗi js_*. Trả false khi Chrome không dựng được trang. */
    public static function one(Chrome $chrome, array $site, array $u, array $robots, bool $partial, int &$total): bool
    {
        $siteId = (int) $site['id'];
        $urlId  = (int) $u['id'];
        $r      = $chrome->page((string) $u['url'], (int) cfg('render_wait_ms', RENDER_WAIT_MS));
        q('DELETE FROM renders WHERE url_id = ?', [$urlId]);
        q("DELETE FROM issues WHERE url_id = ? AND code IN ('" . implode("','", RENDER_CODES) . "')", [$urlId]);
        if (!$r['ok']) {
            q('INSERT INTO renders (site_id, url_id, at, ms, status, error) VALUES (?,?,?,?,?,?)', [$siteId, $urlId, now(), $r['ms'], $r['status'], short($r['error'], 240)]);
            return false;
        }
        $blank = Crawler::blank($robots, (string) $u['url']);
        $raw   = $r['raw'] !== null ? Crawler::parse($blank, $r['raw'], (string) $u['url'], [], $robots) : null;
        $final = $r['final'] !== '' ? $r['final'] : (string) $u['url'];
        $dom   = Crawler::parse($blank, $r['html'], $final, [], $robots);
        [$issues, $jsLinks] = self::compare($raw, $dom, (string) $u['url'], $final, $r['errors'], !empty($u['in_sitemap']));
        $catalog = Checks::catalog();
        foreach ($issues as $code => $found) {
            [$detail, $sev] = is_array($found) ? $found : [$found, $catalog[$code][0]];
            q('INSERT INTO issues (site_id, url_id, code, severity, detail) VALUES (?,?,?,?,?)', [$siteId, $urlId, $code, $sev, short($detail, 250)]);
        }
        $data = ['links' => array_slice($jsLinks, 0, 30), 'errors' => $r['errors'], 'requests' => $r['requests'], 'blocked' => $r['blocked'], 'timeout' => $r['timeout'],
            'raw' => $raw === null ? null : ['title' => $raw['title'], 'description' => $raw['description'], 'h1' => $raw['h1'], 'canonical' => $raw['canonical'], 'robots_meta' => $raw['robots_meta']]];
        q(
            'INSERT INTO renders (site_id, url_id, at, ms, status, error, final_url, words_raw, words_dom, links_raw, links_dom, links_js, title, description, h1, canonical, robots_meta, data) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$siteId, $urlId, now(), $r['ms'], $r['status'], '', short($final, 690), (int) ($raw['words'] ?? 0), (int) $dom['words'], count($raw['links'] ?? []), count($dom['links']), count($jsLinks),
                $dom['title'], $dom['description'], $dom['h1'], short($dom['canonical'], 690), substr($dom['robots_meta'], 0, 190), json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)]
        );
        // Link chỉ có sau khi dựng: Google cũng đi theo sau khi dựng trang, nên đưa vào sơ đồ link và danh sách quét
        if ($jsLinks && !isset($issues['js_redirect'])) {
            Jobs::linksFound($site, $u, $jsLinks, $partial, $total);
        }
        return true;
    }

    /**
     * So HTML gốc ($raw, null khi không lấy được) với trang đã dựng ($dom), cả hai là kết quả Crawler::parse.
     * Trả [lỗi js_* => chi tiết hoặc [chi tiết, mức], danh sách link nội bộ chỉ có sau khi dựng].
     */
    public static function compare(?array $raw, array $dom, string $url, string $final, array $errors, bool $inSitemap = false): array
    {
        $issues = [];
        $norm   = fn(string $s): string => trim((string) preg_replace('/\s+/u', ' ', $s));
        $path   = fn(string $u): string => short((string) (parse_url($u, PHP_URL_PATH) ?: '/') . (parse_url($u, PHP_URL_QUERY) ? '?' . parse_url($u, PHP_URL_QUERY) : ''), 60);
        if ($errors) {
            $issues['js_error'] = count($errors) . ' lỗi: ' . implode('; ', array_slice($errors, 0, 2)) . (count($errors) > 2 ? '…' : '');
        }
        // Trang tự chuyển sang địa chỉ khác bằng JavaScript: phần so sánh bên dưới sẽ là của trang đích, nên dừng ở đây
        if (!Checks::same($final, $url)) {
            $issues['js_redirect'] = '→ ' . short($final, 200);
            return [$issues, []];
        }
        if ($raw === null) {
            return [$issues, []];
        }
        $wr = (int) $raw['words'];
        $wd = (int) $dom['words'];
        if ($wd >= 50 && $wd - $wr >= 100 && $wr < 0.75 * $wd) {
            $pct                  = (int) round(100 * ($wd - $wr) / $wd);
            $issues['js_content'] = ['HTML gốc ' . $wr . ' từ, sau khi dựng ' . $wd . ' từ (' . $pct . '% nội dung do JavaScript tạo)', $wr < 0.5 * $wd ? Checks::MED : Checks::LOW];
        }
        $have = [];
        foreach ($raw['links'] as $l) {
            $have[Http::clean($l)] = true;
        }
        $js = [];
        foreach ($dom['links'] as $l) {
            $c = Http::clean($l);
            if (!isset($have[$c]) && !Checks::same($c, $url)) {
                $js[$c] = true;
            }
        }
        $js  = array_keys($js);
        $all = count($dom['links']);
        if (count($js) >= 3 || ($js && count($js) >= 0.2 * max(1, $all))) {
            $issues['js_links'] = [count($js) . ' trên ' . $all . ' link nội bộ chỉ có sau khi dựng: ' . implode('; ', array_map($path, array_slice($js, 0, 3))) . (count($js) > 3 ? '…' : ''), count($js) >= 5 && count($js) > 0.5 * $all ? Checks::MED : Checks::LOW];
        }
        if (!Checks::hasNoindex((string) $raw['robots_meta']) && Checks::hasNoindex((string) $dom['robots_meta'])) {
            $issues['js_noindex'] = ['Sau khi dựng: ' . short((string) $dom['robots_meta'], 120) . ($inSitemap ? ' (URL có trong sitemap)' : ''), $inSitemap ? Checks::HIGH : Checks::MED];
        }
        $cr = (string) $raw['canonical'];
        $cd = (string) $dom['canonical'];
        if ($cd !== '' && $cr === '') {
            $issues['js_canonical'] = ['Canonical chỉ có sau khi dựng: ' . short($cd, 160), Checks::LOW];
        } elseif ($cd !== '' && $cr !== '' && !Checks::same($cr, $cd)) {
            $issues['js_canonical'] = 'HTML gốc: ' . $path($cr) . ' → sau khi dựng: ' . $path($cd);
        }
        $meta = [];
        foreach (['title' => 'Title', 'description' => 'Mô tả', 'h1' => 'H1'] as $k => $label) {
            $a = $norm((string) $raw[$k]);
            $b = $norm((string) $dom[$k]);
            if ($a !== $b && $b !== '') {
                $meta[] = $a === '' ? $label . ' chỉ có sau khi dựng: “' . short($b, 50) . '”' : $label . ': “' . short($a, 40) . '” → “' . short($b, 40) . '”';
            }
        }
        if ($meta) {
            $issues['js_meta'] = implode('; ', $meta);
        }
        return [$issues, $js];
    }
}

/** Số lõi CPU của máy chủ (đọc /proc/cpuinfo; không gọi lệnh ngoài). */
function cpu_cores(): int
{
    return max(1, preg_match_all('/^processor\s*:/m', (string) @file_get_contents('/proc/cpuinfo')));
}
