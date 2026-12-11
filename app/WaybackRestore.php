<?php
/**
 * Khôi phục website cũ từ Wayback Machine (archive.org) tại một thời điểm: tải trang HTML, ảnh, CSS, JS, font
 * của bản lưu gần nhất trước thời điểm chọn, sửa link về địa chỉ gốc, xuất gói HTML tĩnh (.zip) và file nhập WordPress (.xml).
 *
 * Mọi lượt hỏi archive.org đi qua nhịp chung dh_wb_get() (DomainHarvest.php), nên không làm archive.org chặn.
 * File lưu ở storage/wayback/<việc>/site/… (không phục vụ trực tiếp từ tool, chỉ tải về dạng zip).
 */
declare(strict_types=1);

const WR_MAX_PAGES      = 10000;
const WR_DEFAULT_PAGES  = 1000;
const WR_WINDOW_YEARS   = 3;          // lấy danh sách trang có bản lưu trong 3 năm trước thời điểm chọn
const WR_CDX_ROWS       = 300000;     // số dòng CDX đọc tối đa
const WR_PAGE_BYTES     = 6_000_000;
const WR_ASSET_BYTES    = 15_000_000;
const WR_JOB_BYTES      = 3_000_000_000; // tối đa 3 GB cho một việc khôi phục
const WR_SKIP_PATH      = '#(/wp-json/|/xmlrpc\.php|/wp-login\.php|/wp-admin/|/feed/?$|/comments/feed|/trackback/?$|/cgi-bin/|/cdn-cgi/|\.xml$|\.txt$)#i';
const WR_SKIP_QUERY     = '#(^|&)(utm_[a-z]+|fbclid|gclid|replytocom|share|amp|preview|s)=#i';
const WR_SCRIPT_EXT     = ['php', 'asp', 'aspx', 'jsp', 'cgi', 'cfm', 'pl'];

function wr_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS wr_jobs (
            id $pk, user_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, ts VARCHAR(14) NOT NULL, max_pages INT NOT NULL DEFAULT 1000,
            opt_images TINYINT NOT NULL DEFAULT 1, opt_assets TINYINT NOT NULL DEFAULT 1, opt_spam TINYINT NOT NULL DEFAULT 1,
            status VARCHAR(10) NOT NULL DEFAULT 'queued', pages_total INT NOT NULL DEFAULT 0, pages_done INT NOT NULL DEFAULT 0, pages_spam INT NOT NULL DEFAULT 0,
            assets_total INT NOT NULL DEFAULT 0, assets_done INT NOT NULL DEFAULT 0, failed INT NOT NULL DEFAULT 0, bytes BIGINT NOT NULL DEFAULT 0,
            note VARCHAR(500) NULL, created_at DATETIME NOT NULL, finished_at DATETIME NULL, next_at DATETIME NULL, lock_token VARCHAR(32) NULL, locked_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS wr_items (
            id $pk, job_id BIGINT NOT NULL, url_hash CHAR(40) NOT NULL, url VARCHAR(2000) NOT NULL, kind CHAR(1) NOT NULL, ts VARCHAR(14) NOT NULL,
            state TINYINT NOT NULL DEFAULT 0, path VARCHAR(600) NULL, title VARCHAR(300) NULL, bytes INT NOT NULL DEFAULT 0, depth TINYINT NOT NULL DEFAULT 0)$tail",
    ];
}

function wr_indexes(): array
{
    return ['wr_items_key' => 'CREATE UNIQUE INDEX wr_items_key ON wr_items (job_id, url_hash)', 'wr_items_todo' => 'CREATE INDEX wr_items_todo ON wr_items (job_id, state, kind, id)',
        'wr_jobs_user' => 'CREATE INDEX wr_jobs_user ON wr_jobs (user_id, id)'];
}

function wr_dir(int $jobId, string $sub = ''): string
{
    return APP_ROOT . '/storage/wayback/' . $jobId . ($sub !== '' ? '/' . $sub : '');
}

/* ---------- Bản lưu trang chủ để chọn thời điểm ---------- */

/** Các bản lưu trang chủ, mỗi tháng một bản: [['ts' => …, 'url' => …]], hoặc null khi archive.org đang bắt chờ. */
function wr_snapshots(string $domain): ?array
{
    $res = dh_wb_get(dh_wb_base() . '/cdx/search/cdx?' . http_build_query([
        'url' => $domain . '/', 'output' => 'json', 'fl' => 'timestamp,original,statuscode', 'filter' => 'statuscode:200', 'collapse' => 'timestamp:6', 'limit' => 2000,
    ]), 3_000_000);
    if ($res['status'] === -1 || in_array($res['status'], [429, 503], true)) {
        return null;
    }
    $out = [];
    foreach (json_decode((string) $res['body'], true) ?: [] as $i => $r) {
        if ($i === 0 || !isset($r[0]) || !preg_match('/^\d{14}$/', (string) $r[0])) {
            continue;
        }
        $out[] = ['ts' => (string) $r[0], 'url' => (string) $r[1]];
    }
    return $out;
}

function wr_ts_text(string $ts, bool $time = false): string
{
    return substr($ts, 6, 2) . '/' . substr($ts, 4, 2) . '/' . substr($ts, 0, 4) . ($time ? ' ' . substr($ts, 8, 2) . ':' . substr($ts, 10, 2) : '');
}

/* ---------- Địa chỉ và đường dẫn file ---------- */

/** Bỏ tiền tố Wayback (web.archive.org/web/<ts>id_/) nếu còn sót trong link. */
function wr_unwayback(string $url): string
{
    return (string) preg_replace('#^(?:https?:)?//web\.archive\.org/web/\d{1,14}(?:[a-z]{2}_)?/#i', '', $url);
}

/** Tên miền của link thuộc website đang khôi phục (cả www) không. */
function wr_is_own(string $url, string $domain): bool
{
    $h = strtolower((string) parse_url($url, PHP_URL_HOST));
    return $h === $domain || $h === 'www.' . $domain;
}

/** Khóa để bỏ trùng: không phân biệt http/https, www, phần #…. */
function wr_key(string $url): string
{
    $p = parse_url($url);
    $h = preg_replace('/^www\./', '', strtolower($p['host'] ?? ''));
    return sha1($h . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : ''));
}

/** Làm sạch một đoạn đường dẫn để ghi file (không cho "..", ký tự lạ). */
function wr_seg(string $s): string
{
    $s = rawurldecode($s);
    $s = preg_replace('/[^\p{L}\p{N}._~@+=,-]+/u', '-', $s);
    $s = trim((string) $s, '.');
    return $s === '' ? '_' : mb_substr($s, 0, 120);
}

/**
 * Đường dẫn file trong gói (không có "/" đầu) cho một link của website.
 * Trang: /a/b/ và /a/b -> a/b/index.html; /x.html giữ nguyên; /x.php -> x.php.html; có ?query -> thêm đuôi -q<mã>.
 * File tĩnh: giữ đường dẫn, bỏ ?ver=… .
 */
function wr_local_path(string $url, bool $page): string
{
    $path  = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
    $query = (string) (parse_url($url, PHP_URL_QUERY) ?? '');
    $segs  = array_values(array_filter(explode('/', $path), fn($s) => $s !== '' && $s !== '.' && $s !== '..'));
    $segs  = array_map('wr_seg', $segs);
    $dirLike = $path === '' || str_ends_with($path, '/');
    if (!$page) {
        $file = $segs ? implode('/', $segs) : 'index';
        return $dirLike ? $file . '/index' : $file;
    }
    $last = $segs ? $segs[count($segs) - 1] : '';
    $ext  = strtolower(pathinfo($last, PATHINFO_EXTENSION));
    $q    = $query !== '' ? '-q' . substr(sha1($query), 0, 8) : '';
    if ($dirLike || $last === '' || ($ext === '' && $q === '')) {
        return ($segs ? implode('/', $segs) . '/' : '') . 'index' . $q . '.html';
    }
    if (in_array($ext, ['html', 'htm'], true) && $q === '') {
        return implode('/', $segs);
    }
    return implode('/', $segs) . $q . '.html';
}

/** Địa chỉ trang trên website dựng lại: giữ đúng đường dẫn cũ khi máy chủ tĩnh phục vụ được, không thì đường dẫn file mới. */
function wr_public_url(string $url): string
{
    $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
    if ((string) (parse_url($url, PHP_URL_QUERY) ?? '') === '') {
        return $path; // /a/b, /a/b/, /x.html, /x.php: nginx tìm a/b/index.html, x.php.html… (xem nginx.conf trong gói)
    }
    return '/' . wr_local_path($url, true);
}

/* ---------- Tạo việc, hàng chờ ---------- */

function wr_create(int $userId, string $domain, string $ts, int $maxPages, array $opt): int
{
    q('INSERT INTO wr_jobs (user_id, domain, ts, max_pages, opt_images, opt_assets, opt_spam, status, created_at, next_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$userId, $domain, $ts, $maxPages, empty($opt['images']) ? 0 : 1, empty($opt['assets']) ? 0 : 1, empty($opt['spam']) ? 0 : 1, 'queued', now(), now()]);
    return (int) db()->lastInsertId();
}

function wr_enqueue(int $jobId, string $url, string $kind, string $ts, int $depth = 0): bool
{
    if (preg_match('#^https?://[^/]+/cdn-cgi/#i', $url)) {
        return false; // script / ảnh Cloudflare tự sinh (bảo vệ email…), không phải của website
    }
    $key = wr_key($url);
    if (val('SELECT id FROM wr_items WHERE job_id = ? AND url_hash = ?', [$jobId, $key])) {
        return false;
    }
    q('INSERT INTO wr_items (job_id, url_hash, url, kind, ts, depth) VALUES (?,?,?,?,?,?)', [$jobId, $key, mb_substr($url, 0, 2000), $kind, $ts, $depth]);
    return true;
}

function wr_claim(): ?array
{
    $token = bin2hex(random_bytes(8));
    $stale = gmdate('Y-m-d H:i:s', time() - 180);
    $id    = val("SELECT id FROM wr_jobs WHERE status IN ('queued','running') AND (next_at IS NULL OR next_at <= ?) AND (locked_at IS NULL OR locked_at < ?) ORDER BY id LIMIT 1", [now(), $stale]);
    if (!$id || q('UPDATE wr_jobs SET lock_token = ?, locked_at = ? WHERE id = ? AND (locked_at IS NULL OR locked_at < ?)', [$token, now(), $id, $stale])->rowCount() !== 1) {
        return null;
    }
    return row('SELECT * FROM wr_jobs WHERE id = ?', [$id]);
}

/**
 * Bước đầu: danh sách trang có bản lưu (CDX) trong WR_WINDOW_YEARS năm trước thời điểm chọn; mỗi trang lấy bản lưu mới nhất
 * không sau thời điểm đó. Trang chủ và đường dẫn ngắn trước. Trả về false khi archive.org đang bắt chờ.
 */
function wr_start(array $job): bool
{
    $domain = (string) $job['domain'];
    $to     = (string) $job['ts'];
    $from   = (string) ((int) substr($to, 0, 4) - WR_WINDOW_YEARS) . substr($to, 4);
    $latest = [];
    $resume = '';
    $rows   = 0;
    do {
        // CDX cần lặp tham số filter=… (http_build_query sẽ viết thành filter[0]=… nên ghép tay)
        $res = dh_wb_get(dh_wb_base() . '/cdx/search/cdx?' . http_build_query(array_filter([
            'url' => $domain, 'matchType' => 'domain', 'output' => 'json', 'fl' => 'urlkey,timestamp,original,mimetype',
            'from' => $from, 'to' => $to, 'limit' => 50000, 'showResumeKey' => 'true', 'resumeKey' => $resume ?: null,
        ])) . '&filter=statuscode:200&filter=mimetype:text/html', 40_000_000);
        if ($res['status'] === -1 || in_array($res['status'], [429, 503], true)) {
            return false;
        }
        if ($res['status'] !== 200) {
            throw new RuntimeException('archive.org không trả danh sách bản lưu (mã ' . ($res['status'] ?: $res['error']) . ')');
        }
        $data   = json_decode((string) $res['body'], true) ?: [];
        $resume = '';
        foreach ($data as $i => $r) {
            if ($i === 0 || !is_array($r)) {
                continue;
            }
            if (count($r) === 1) {
                $resume = (string) $r[0]; // dòng cuối: khóa để đọc tiếp
                continue;
            }
            if (count($r) < 3) {
                continue;
            }
            $rows++;
            [$key, $ts, $orig] = $r;
            if (!wr_is_own((string) $orig, $domain)) {
                continue; // tên miền con khác (mail., shop.…) không thuộc website chính
            }
            $path = (string) (parse_url((string) $orig, PHP_URL_PATH) ?: '/');
            $qs   = (string) (parse_url((string) $orig, PHP_URL_QUERY) ?? '');
            if (preg_match(WR_SKIP_PATH, $path) || ($qs !== '' && preg_match(WR_SKIP_QUERY, $qs))) {
                continue;
            }
            if (!isset($latest[$key]) || $ts > $latest[$key][0]) {
                $latest[$key] = [(string) $ts, (string) $orig];
            }
        }
    } while ($resume !== '' && $rows < WR_CDX_ROWS);
    // Trang chủ luôn có, kể cả khi CDX không trả (dùng đúng bản lưu đã chọn)
    $home = 'https://' . $domain . '/';
    $list = array_values($latest);
    usort($list, fn($a, $b) => [strlen(parse_url($a[1], PHP_URL_PATH) ?? '/') + (str_contains($a[1], '?') ? 50 : 0), $a[1]] <=> [strlen(parse_url($b[1], PHP_URL_PATH) ?? '/') + (str_contains($b[1], '?') ? 50 : 0), $b[1]]);
    db()->beginTransaction();
    wr_enqueue((int) $job['id'], $home, 'p', $to, 0);
    $n      = 1;
    $capped = false;
    foreach ($list as [$ts, $orig]) {
        if ($n >= (int) $job['max_pages']) {
            $capped = true;
            break;
        }
        $orig = preg_replace('#^http://#i', 'https://', (string) preg_replace('/#.*$/', '', $orig));
        if (wr_enqueue((int) $job['id'], $orig, 'p', $ts, 1)) {
            $n++;
        }
    }
    db()->commit();
    $found = count($latest);
    q("UPDATE wr_jobs SET status = 'running', pages_total = ?, note = ? WHERE id = ?", [$n, $capped ? 'Wayback có ' . lc_n($found) . ' trang trong ' . WR_WINDOW_YEARS . ' năm trước thời điểm chọn, lấy ' . lc_n($n) . ' trang (số trang tối đa)' : null, $job['id']]);
    return true;
}

/* ---------- Tải và xử lý ---------- */

/** Các link file tĩnh (ảnh, CSS, JS, font, video poster) trong HTML. */
function wr_html_assets(string $html, string $base, bool $images, bool $assets): array
{
    $out = [];
    $add = function (string $u) use (&$out, $base) {
        $u = trim(html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($u === '' || str_starts_with($u, 'data:') || str_starts_with($u, '#') || str_starts_with($u, 'javascript:')) {
            return;
        }
        $abs = Http::absolute(wr_unwayback($u), $base);
        if ($abs) {
            $out[] = $abs;
        }
    };
    if ($images) {
        preg_match_all('#<(?:img|source|input)\b[^>]*?\s(?:src|data-src|data-lazy-src|data-original)\s*=\s*["\']([^"\']+)["\']#i', $html, $m);
        array_map($add, $m[1]);
        preg_match_all('#\s(?:srcset|data-srcset)\s*=\s*["\']([^"\']+)["\']#i', $html, $m);
        foreach ($m[1] as $set) {
            foreach (explode(',', $set) as $part) {
                $add((string) preg_split('/\s+/', trim($part))[0]);
            }
        }
        preg_match_all('#<link\b[^>]*rel\s*=\s*["\'][^"\']*icon[^"\']*["\'][^>]*href\s*=\s*["\']([^"\']+)["\']#i', $html, $m);
        array_map($add, $m[1]);
        preg_match_all('#\sposter\s*=\s*["\']([^"\']+)["\']#i', $html, $m);
        array_map($add, $m[1]);
        preg_match_all('#url\(\s*["\']?([^"\')]+)["\']?\s*\)#i', $html, $m); // ảnh nền trong style
        array_map($add, $m[1]);
    }
    if ($assets) {
        preg_match_all('#<link\b[^>]*rel\s*=\s*["\'](?:stylesheet|preload)["\'][^>]*href\s*=\s*["\']([^"\']+)["\']#i', $html, $m);
        array_map($add, $m[1]);
        preg_match_all('#<link\b[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*rel\s*=\s*["\'](?:stylesheet|preload)["\']#i', $html, $m);
        array_map($add, $m[1]);
        preg_match_all('#<script\b[^>]*\ssrc\s*=\s*["\']([^"\']+)["\']#i', $html, $m);
        array_map($add, $m[1]);
    }
    return array_values(array_unique($out));
}

/** Các link trong CSS (url(...), @import). */
function wr_css_assets(string $css, string $base): array
{
    $out = [];
    preg_match_all('#url\(\s*["\']?([^"\')]+)["\']?\s*\)|@import\s+["\']([^"\']+)["\']#i', $css, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        $u = trim($x[1] !== '' ? $x[1] : ($x[2] ?? ''));
        if ($u !== '' && !str_starts_with($u, 'data:') && ($abs = Http::absolute(wr_unwayback($u), $base))) {
            $out[] = $abs;
        }
    }
    return array_values(array_unique($out));
}

/** Đổi một link trong trang / CSS: link của website -> đường dẫn trên website dựng lại; bỏ tiền tố Wayback. */
function wr_rewrite_url(string $u, string $base, string $domain, ?array $pages = null): string
{
    $raw = trim(html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($raw === '' || preg_match('#^(data:|mailto:|tel:|javascript:|\#)#i', $raw)) {
        return $u;
    }
    $clean = wr_unwayback($raw);
    $abs   = Http::absolute($clean, $base);
    if (!$abs || !wr_is_own($abs, $domain)) {
        return $clean !== $raw ? htmlspecialchars($clean, ENT_QUOTES) : $u;
    }
    $frag = (string) (parse_url($abs, PHP_URL_FRAGMENT) ?? '');
    $abs  = (string) preg_replace('/#.*$/', '', $abs);
    $path = (string) (parse_url($abs, PHP_URL_PATH) ?: '/');
    $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $isPage = $ext === '' || in_array($ext, array_merge(['html', 'htm'], WR_SCRIPT_EXT), true);
    $new  = $isPage ? wr_public_url($abs) : '/' . wr_local_path($abs, false);
    return htmlspecialchars($new . ($frag !== '' ? '#' . $frag : ''), ENT_QUOTES);
}

/** Sửa link trong HTML đã tải. */
function wr_rewrite_html(string $html, string $base, string $domain): string
{
    $html = (string) preg_replace_callback('#(\s(?:href|src|action|data-src|data-lazy-src|data-original|poster)\s*=\s*)(["\'])(.*?)\2#is',
        fn($m) => $m[1] . $m[2] . wr_rewrite_url($m[3], $base, $domain) . $m[2], $html);
    $html = (string) preg_replace_callback('#(\s(?:srcset|data-srcset)\s*=\s*)(["\'])(.*?)\2#is', function ($m) use ($base, $domain) {
        $parts = array_map(function ($p) use ($base, $domain) {
            $bits    = preg_split('/\s+/', trim($p), 2);
            $bits[0] = wr_rewrite_url($bits[0], $base, $domain);
            return implode(' ', $bits);
        }, explode(',', $m[3]));
        return $m[1] . $m[2] . implode(', ', $parts) . $m[2];
    }, $html);
    $html = (string) preg_replace_callback('#url\(\s*(["\']?)([^"\')]+)\1\s*\)#i', fn($m) => 'url(' . $m[1] . wr_rewrite_url($m[2], $base, $domain) . $m[1] . ')', $html);
    // Bỏ phần Wayback chèn (nếu có) và thẻ base trỏ về archive.org
    $html = (string) preg_replace('#<!--\s*BEGIN WAYBACK TOOLBAR INSERT\s*-->.*?<!--\s*END WAYBACK TOOLBAR INSERT\s*-->#is', '', $html);
    return (string) preg_replace('#<base\b[^>]*web\.archive\.org[^>]*>#i', '', $html);
}

function wr_rewrite_css(string $css, string $base, string $domain): string
{
    return (string) preg_replace_callback('#url\(\s*(["\']?)([^"\')]+)\1\s*\)|(@import\s+)(["\'])([^"\']+)\4#i', function ($m) use ($base, $domain) {
        if (($m[3] ?? '') !== '') {
            return $m[3] . $m[4] . wr_rewrite_url($m[5], $base, $domain) . $m[4];
        }
        return 'url(' . $m[1] . wr_rewrite_url($m[2], $base, $domain) . $m[1] . ')';
    }, $css);
}

/** Ghi file vào thư mục site của việc (tạo thư mục, không cho thoát ra ngoài). */
function wr_save(int $jobId, string $rel, string $body): int
{
    $rel = ltrim(str_replace(['\\', "\0"], ['/', ''], $rel), '/');
    if ($rel === '' || str_contains('/' . $rel . '/', '/../')) {
        return 0;
    }
    $file = wr_dir($jobId, 'site/' . $rel);
    if (is_dir($file)) {
        $file .= '/index.html';
    }
    @mkdir(dirname($file), 0775, true);
    if (is_file(dirname($file)) ) {
        return 0; // trùng tên file với thư mục
    }
    return (int) @file_put_contents($file, $body);
}

/** Chạy một việc trong $seconds giây. Trả về số mục đã xử lý. */
function wr_run_job(array $job, float $seconds): int
{
    $end  = microtime(true) + $seconds;
    $done = 0;
    try {
        if ($job['status'] === 'queued') {
            if (!wr_start($job)) {
                q('UPDATE wr_jobs SET next_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() + max(60, dh_wb_paused())), $job['id']]);
                return 0;
            }
            $job = row('SELECT * FROM wr_jobs WHERE id = ?', [$job['id']]);
        }
        $domain = (string) $job['domain'];
        while (microtime(true) < $end) {
            if ((int) $job['bytes'] > WR_JOB_BYTES) {
                wr_finish($job, 'Đủ ' . number_format(WR_JOB_BYTES / 1e9, 0) . ' GB dữ liệu (tối đa một việc), dừng tải thêm');
                break;
            }
            $it = row("SELECT * FROM wr_items WHERE job_id = ? AND state = 0 ORDER BY CASE kind WHEN 'p' THEN 0 WHEN 'c' THEN 1 ELSE 2 END, depth, id LIMIT 1", [$job['id']]);
            if (!$it) {
                wr_finish($job, null);
                break;
            }
            $page = $it['kind'] === 'p';
            $res  = dh_wb_get(dh_wb_base() . '/web/' . $it['ts'] . 'id_/' . $it['url'], $page ? WR_PAGE_BYTES : WR_ASSET_BYTES);
            if ($res['status'] === -1 || in_array($res['status'], [429, 503], true)) {
                q('UPDATE wr_jobs SET next_at = ?, note = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() + max(60, dh_wb_paused())), 'archive.org đang giới hạn số lượt hỏi, tạm dừng rồi chạy tiếp', $job['id']]);
                break;
            }
            $state = 1;
            $bytes = 0;
            $title = null;
            $path  = null;
            if ($res['status'] !== 200 || $res['body'] === '') {
                $state = 2;
            } elseif ($page) {
                $html = (string) $res['body'];
                if (!str_contains(strtolower($res['content_type']), 'html') && !preg_match('#<html|<body|<!doctype#i', substr($html, 0, 2000))) {
                    $state = 2;
                } else {
                    if (!mb_check_encoding($html, 'UTF-8') && preg_match('#charset\s*=\s*["\']?([\w-]+)#i', $res['content_type'] . substr($html, 0, 3000), $cs)) {
                        $html = (string) @mb_convert_encoding($html, 'UTF-8', $cs[1]);
                    }
                    preg_match('#<title[^>]*>(.*?)</title>#is', $html, $tm);
                    $title = isset($tm[1]) ? mb_substr(trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 300) : null;
                    $text  = ($title ?? '') . ' ' . mb_substr(strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $html)), 0, 200000);
                    if ((int) $job['opt_spam'] && count(dh_spam_words($text)) >= 2) {
                        $state = 3; // trang rác / spam: bỏ
                    } else {
                        $base = (string) $it['url'];
                        // Link trang mới trong website (cùng bản lưu) và file tĩnh
                        foreach (dh_links($html, $base)[1] as $l) {
                            $l = (string) preg_replace('/#.*$/', '', wr_unwayback($l));
                            if (wr_is_own($l, $domain) && (int) $job['pages_total'] < (int) $job['max_pages'] && (int) $it['depth'] < 6) {
                                $p  = (string) (parse_url($l, PHP_URL_PATH) ?: '/');
                                $qs = (string) (parse_url($l, PHP_URL_QUERY) ?? '');
                                $ex = strtolower(pathinfo($p, PATHINFO_EXTENSION));
                                if (($ex === '' || in_array($ex, array_merge(['html', 'htm'], WR_SCRIPT_EXT), true)) && !preg_match(WR_SKIP_PATH, $p) && !($qs !== '' && preg_match(WR_SKIP_QUERY, $qs))
                                    && wr_enqueue((int) $job['id'], (string) preg_replace('#^http://#i', 'https://', $l), 'p', (string) $it['ts'], (int) $it['depth'] + 1)) {
                                    $job['pages_total']++;
                                    q('UPDATE wr_jobs SET pages_total = pages_total + 1 WHERE id = ?', [$job['id']]);
                                }
                            }
                        }
                        $na = 0;
                        foreach (wr_html_assets($html, $base, (bool) $job['opt_images'], (bool) $job['opt_assets']) as $a) {
                            if (wr_is_own($a, $domain)) {
                                $ext = strtolower(pathinfo((string) parse_url($a, PHP_URL_PATH), PATHINFO_EXTENSION));
                                $na += wr_enqueue((int) $job['id'], $a, $ext === 'css' ? 'c' : 'a', (string) $it['ts'], (int) $it['depth']) ? 1 : 0;
                            }
                        }
                        if ($na) {
                            q('UPDATE wr_jobs SET assets_total = assets_total + ? WHERE id = ?', [$na, $job['id']]);
                        }
                        $path  = wr_local_path($base, true);
                        $bytes = wr_save((int) $job['id'], $path, wr_rewrite_html($html, $base, $domain));
                    }
                }
            } else {
                $body = (string) $res['body'];
                $path = wr_local_path((string) $it['url'], false);
                if ($it['kind'] === 'c' || str_contains(strtolower($res['content_type']), 'css')) {
                    $na = 0;
                    foreach (wr_css_assets($body, (string) $it['url']) as $a) {
                        if (wr_is_own($a, $domain)) {
                            $na += wr_enqueue((int) $job['id'], $a, strtolower(pathinfo((string) parse_url($a, PHP_URL_PATH), PATHINFO_EXTENSION)) === 'css' ? 'c' : 'a', (string) $it['ts'], (int) $it['depth']) ? 1 : 0;
                        }
                    }
                    if ($na) {
                        q('UPDATE wr_jobs SET assets_total = assets_total + ? WHERE id = ?', [$na, $job['id']]);
                    }
                    $body = wr_rewrite_css($body, (string) $it['url'], $domain);
                }
                $bytes = wr_save((int) $job['id'], $path, $body);
            }
            q('UPDATE wr_items SET state = ?, path = ?, title = ?, bytes = ? WHERE id = ?', [$state, $path, $title, $bytes, $it['id']]);
            $col = $page ? ($state === 1 ? 'pages_done = pages_done + 1' : ($state === 3 ? 'pages_spam = pages_spam + 1' : 'failed = failed + 1')) : ($state === 1 ? 'assets_done = assets_done + 1' : 'failed = failed + 1');
            q("UPDATE wr_jobs SET $col, bytes = bytes + ?, locked_at = ? WHERE id = ?", [$bytes, now(), $job['id']]);
            $job['bytes'] = (int) $job['bytes'] + $bytes;
            $done++;
        }
        return $done;
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        q('UPDATE wr_jobs SET note = ?, next_at = ? WHERE id = ?', [short('Lỗi: ' . $e->getMessage(), 480), gmdate('Y-m-d H:i:s', time() + 300), $job['id']]);
        return $done;
    } finally {
        q('UPDATE wr_jobs SET lock_token = NULL, locked_at = NULL WHERE id = ?', [$job['id']]);
    }
}

/** Kết thúc việc: tạo gói .zip, file nhập WordPress và file hướng dẫn. */
function wr_finish(array $job, ?string $note): void
{
    q("UPDATE wr_jobs SET status = 'building', note = COALESCE(?, note) WHERE id = ?", [$note, $job['id']]);
    wr_build_outputs((int) $job['id']);
    q("UPDATE wr_jobs SET status = 'done', finished_at = ?, next_at = NULL WHERE id = ?", [now(), $job['id']]);
}

/** Cron: chạy các việc khôi phục trong $seconds giây. */
function wr_run_queue(int $seconds): int
{
    $end  = microtime(true) + $seconds;
    $done = 0;
    while (microtime(true) < $end - 1 && ($job = wr_claim())) {
        $done += wr_run_job($job, $end - microtime(true));
    }
    return $done;
}

function wr_stop(int $jobId): void
{
    $job = row('SELECT * FROM wr_jobs WHERE id = ?', [$jobId]);
    if ($job && in_array($job['status'], ['queued', 'running'], true)) {
        wr_finish($job, 'Đã dừng theo yêu cầu; gói gồm các trang đã tải');
    }
}

function wr_delete(int $jobId): void
{
    cc_rmdir(wr_dir($jobId));
    q('DELETE FROM wr_items WHERE job_id = ?', [$jobId]);
    q('DELETE FROM wr_jobs WHERE id = ?', [$jobId]);
}

/* ---------- Gói đầu ra ---------- */

/** Tạo site.zip (HTML tĩnh + nginx.conf + HUONG-DAN.txt) và wordpress.xml. */
function wr_build_outputs(int $jobId): void
{
    $job = row('SELECT * FROM wr_jobs WHERE id = ?', [$jobId]);
    if (!$job) {
        return;
    }
    @mkdir(wr_dir($jobId, 'site'), 0775, true);
    // Trang có đuôi .php / ?query đổi tên file: ghi quy tắc chuyển hướng cho nginx
    $rules = [];
    foreach (rows("SELECT url, path FROM wr_items WHERE job_id = ? AND kind = 'p' AND state = 1", [$jobId]) as $p) {
        $path = (string) (parse_url($p['url'], PHP_URL_PATH) ?: '/');
        if ((string) (parse_url($p['url'], PHP_URL_QUERY) ?? '') === '' && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), WR_SCRIPT_EXT, true) && !preg_match('/[\s;{}"\']/', $path)) {
            $rules[] = 'location = ' . $path . ' { default_type text/html; try_files /' . ltrim((string) $p['path'], '/') . ' =404; }';
        }
    }
    $conf = "# Cấu hình nginx cho website dựng lại từ Wayback (" . $job['domain'] . ")\n# Dán vào phần cấu hình site trong aaPanel (Website -> Conf), trong khối server { … }\n"
        . "index index.html;\nlocation / { try_files \$uri \$uri/ \$uri/index.html \$uri.html =404; }\n" . implode("\n", $rules) . "\n";
    file_put_contents(wr_dir($jobId, 'nginx.conf'), $conf);
    $guide = "Website " . $job['domain'] . " khôi phục từ Wayback Machine, bản lưu ngày " . wr_ts_text((string) $job['ts']) . ".\n\n"
        . "1. Giải nén thư mục site/ vào thư mục website (vd. /www/wwwroot/" . $job['domain'] . "/).\n"
        . "2. Dán nội dung nginx.conf vào cấu hình site trong aaPanel rồi lưu.\n"
        . "3. Mở thử vài trang cũ để kiểm tra; đường dẫn trang giữ như website cũ để giữ backlink.\n\n"
        . "Trang có đuôi .php hoặc có ?tham-số được lưu thành file .html; nginx.conf đã có quy tắc cho các trang .php.\n"
        . "Nội dung là của chủ website cũ: nên viết lại / bổ sung trước khi dùng lâu dài.\n";
    file_put_contents(wr_dir($jobId, 'HUONG-DAN.txt'), $guide);
    if (class_exists('ZipArchive')) {
        $zipF = wr_dir($jobId, 'site.zip');
        @unlink($zipF);
        $z = new ZipArchive();
        if ($z->open($zipF, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $root = wr_dir($jobId, 'site');
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->isFile()) {
                    $z->addFile($f->getPathname(), 'site/' . substr($f->getPathname(), strlen($root) + 1));
                }
            }
            $z->addFile(wr_dir($jobId, 'nginx.conf'), 'nginx.conf');
            $z->addFile(wr_dir($jobId, 'HUONG-DAN.txt'), 'HUONG-DAN.txt');
            $z->close();
        }
    }
    file_put_contents(wr_dir($jobId, 'wordpress.xml'), wr_wxr($job));
}

/** Nội dung chính của trang (bài viết) và thông tin cho WordPress. */
function wr_extract(string $html, string $url, string $domain, string $ts): ?array
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
    libxml_clear_errors();
    $xp    = new DOMXPath($doc);
    $meta  = fn(string $q) => ($n = $xp->query($q)->item(0)) ? trim((string) $n->getAttribute('content')) : '';
    $body  = $xp->query('//body')->item(0);
    $class = $body ? ' ' . strtolower((string) $body->getAttribute('class')) . ' ' : ' ';
    $node  = null;
    foreach (['//article//*[contains(concat(" ",normalize-space(@class)," ")," entry-content ")]', '//*[contains(concat(" ",normalize-space(@class)," ")," entry-content ")]',
        '//*[contains(concat(" ",normalize-space(@class)," ")," post-content ")]', '//*[contains(concat(" ",normalize-space(@class)," ")," article-content ")]', '//article', '//main', '//*[@id="content"]'] as $q) {
        if (($n = $xp->query($q)->item(0)) && mb_strlen(trim($n->textContent)) > 200) {
            $node = $n;
            break;
        }
    }
    if (!$node) {
        return null; // không tìm thấy phần nội dung chính: không đưa vào WordPress
    }
    foreach (['.//script', './/style', './/noscript', './/form', './/*[contains(@class,"share")]', './/*[contains(@class,"related")]', './/*[contains(@class,"comments")]'] as $q) {
        foreach (iterator_to_array($xp->query($q, $node)) as $rm) {
            $rm->parentNode?->removeChild($rm);
        }
    }
    $h1    = $xp->query('//h1')->item(0);
    $title = $meta('//meta[@property="og:title"]') ?: ($h1 ? trim($h1->textContent) : '');
    if ($title === '' && ($t = $xp->query('//title')->item(0))) {
        $title = trim((string) preg_replace('/\s*[|\-–—]\s*[^|\-–—]+$/u', '', $t->textContent));
    }
    $content = '';
    foreach ($node->childNodes as $c) {
        $content .= $doc->saveHTML($c);
    }
    // Ảnh / link trong bài trỏ về đường dẫn trên tên miền gốc
    $content = (string) preg_replace_callback('#(\s(?:href|src)\s*=\s*)(["\'])(.*?)\2#is', function ($m) use ($url, $domain) {
        $abs = Http::absolute(wr_unwayback(html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8')), $url);
        if ($abs && wr_is_own($abs, $domain)) {
            $abs = 'https://' . $domain . (parse_url($abs, PHP_URL_PATH) ?: '/') . (($q = parse_url($abs, PHP_URL_QUERY)) ? '?' . $q : '');
        }
        return $m[1] . $m[2] . htmlspecialchars((string) ($abs ?: $m[3]), ENT_QUOTES) . $m[2];
    }, $content);
    $content = (string) preg_replace('/\s(srcset|sizes|data-srcset)\s*=\s*(["\']).*?\2/is', '', $content);
    $date    = $meta('//meta[@property="article:published_time"]') ?: (($t = $xp->query('//time[@datetime]')->item(0)) ? (string) $t->getAttribute('datetime') : '');
    $stamp   = $date !== '' && strtotime($date) ? strtotime($date) : (int) gmmktime((int) substr($ts, 8, 2), (int) substr($ts, 10, 2), 0, (int) substr($ts, 4, 2), (int) substr($ts, 6, 2), (int) substr($ts, 0, 4));
    $cats    = [];
    foreach ($xp->query('//a[contains(@rel,"category")]') as $a) {
        $c = trim($a->textContent);
        if ($c !== '' && count($cats) < 5) {
            $cats[$c] = true;
        }
    }
    $path  = trim((string) parse_url($url, PHP_URL_PATH), '/');
    $slug  = $path === '' ? '' : (string) preg_replace('/\.(html?|php|aspx?)$/i', '', basename($path));
    $isPost = $date !== '' || str_contains($class, ' single ') || str_contains($class, ' single-post ') || preg_match('#/\d{4}/\d{2}/#', '/' . $path . '/');
    $type  = str_contains($class, ' page ') && !$isPost ? 'page' : 'post';
    return ['title' => $title !== '' ? $title : $slug, 'content' => trim($content), 'date' => $stamp, 'slug' => rawurldecode($slug), 'type' => $type, 'cats' => array_keys($cats)];
}

function wr_cdata(string $s): string
{
    return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $s) . ']]>';
}

/** File nhập WordPress (WXR 1.2): bài viết / trang từ các trang đã tải, bỏ trang chủ và trang danh mục, thẻ, tác giả, phân trang. */
function wr_wxr(array $job): string
{
    $domain = (string) $job['domain'];
    $items  = '';
    $cats   = [];
    $n      = 0;
    foreach (rows("SELECT url, ts, path FROM wr_items WHERE job_id = ? AND kind = 'p' AND state = 1 ORDER BY id", [$job['id']]) as $p) {
        $path = (string) (parse_url($p['url'], PHP_URL_PATH) ?: '/');
        if ($path === '/' || preg_match('#/(category|tag|author|page|search|feed)/|/page/\d+/?$#i', $path) || str_contains((string) $p['url'], '?')) {
            continue;
        }
        $file = wr_dir((int) $job['id'], 'site/' . $p['path']);
        if (!is_file($file) || !($e = wr_extract((string) file_get_contents($file), (string) $p['url'], $domain, (string) $p['ts']))) {
            continue;
        }
        $n++;
        $cx = '';
        foreach ($e['cats'] as $c) {
            $nice      = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(fold($c))), '-') ?: 'chuyen-muc';
            $cats[$nice] = $c;
            $cx       .= '<category domain="category" nicename="' . htmlspecialchars($nice) . '">' . wr_cdata($c) . '</category>';
        }
        $d      = gmdate('Y-m-d H:i:s', $e['date']);
        $items .= '<item><title>' . wr_cdata($e['title']) . '</title><link>https://' . $domain . $path . '</link><pubDate>' . gmdate('D, d M Y H:i:s +0000', $e['date']) . '</pubDate>'
            . '<dc:creator>' . wr_cdata('admin') . '</dc:creator><guid isPermaLink="false">https://' . $domain . $path . '</guid><description></description>'
            . '<content:encoded>' . wr_cdata($e['content']) . '</content:encoded><excerpt:encoded>' . wr_cdata('') . '</excerpt:encoded>'
            . '<wp:post_id>' . $n . '</wp:post_id><wp:post_date>' . wr_cdata($d) . '</wp:post_date><wp:post_date_gmt>' . wr_cdata($d) . '</wp:post_date_gmt>'
            . '<wp:comment_status>' . wr_cdata('closed') . '</wp:comment_status><wp:ping_status>' . wr_cdata('closed') . '</wp:ping_status>'
            . '<wp:post_name>' . wr_cdata($e['slug']) . '</wp:post_name><wp:status>' . wr_cdata('publish') . '</wp:status><wp:post_parent>0</wp:post_parent><wp:menu_order>0</wp:menu_order>'
            . '<wp:post_type>' . wr_cdata($e['type']) . '</wp:post_type><wp:post_password>' . wr_cdata('') . '</wp:post_password><wp:is_sticky>0</wp:is_sticky>' . $cx . "</item>\n";
    }
    $catx = '';
    foreach ($cats as $nice => $name) {
        $catx .= '<wp:category><wp:category_nicename>' . wr_cdata($nice) . '</wp:category_nicename><wp:category_parent>' . wr_cdata('') . '</wp:category_parent><wp:cat_name>' . wr_cdata($name) . "</wp:cat_name></wp:category>\n";
    }
    q('UPDATE wr_jobs SET note = ? WHERE id = ?', [short(trim((string) $job['note'] . ($job['note'] ? '. ' : '') . 'File WordPress có ' . $n . ' bài / trang'), 480), $job['id']]);
    return '<?xml version="1.0" encoding="UTF-8" ?>' . "\n"
        . '<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wfw="http://wellformedweb.org/CommentAPI/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">' . "\n"
        . '<channel><title>' . wr_cdata($domain) . '</title><link>https://' . $domain . '</link><description></description><language>vi</language>'
        . '<wp:wxr_version>1.2</wp:wxr_version><wp:base_site_url>https://' . $domain . '</wp:base_site_url><wp:base_blog_url>https://' . $domain . '</wp:base_blog_url>'
        . '<wp:author><wp:author_id>1</wp:author_id><wp:author_login>' . wr_cdata('admin') . '</wp:author_login><wp:author_email>' . wr_cdata('') . '</wp:author_email><wp:author_display_name>' . wr_cdata('admin') . '</wp:author_display_name></wp:author>' . "\n"
        . $catx . $items . '</channel></rss>' . "\n";
}
