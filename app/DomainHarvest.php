<?php
/**
 * Gom tên miền để tìm tên hết hạn (đổ vào một lô Check tên miền, app/DomainCheck.php). Chế độ miễn phí:
 *   - Quét website đang chạy: đọc robots.txt, đi theo link nội bộ (tối đa N trang), gom mọi link ra ngoài.
 *   - Quét bản lưu Wayback Machine (archive.org) của website, kể cả khi website đã chết: danh sách trang lấy từ
 *     CDX API, mỗi trang tải bản gốc (đuôi "id_" = không chèn thanh công cụ, link giữ nguyên) rồi gom link ra ngoài.
 *   - Nhập file backlink (CSV / TSV xuất từ Ahrefs, Semrush, Majestic, Search Console…): lấy tên miền trỏ link.
 * Kèm chỉ số miễn phí cho tên mua được: năm đầu / cuối có bản lưu Wayback, số năm, tiêu đề cũ, dấu hiệu spam.
 *
 * archive.org giới hạn khoảng 15 lượt / phút cho mỗi IP và chặn cả giờ nếu vượt, nên mọi lượt hỏi archive.org
 * (của mọi tiến trình: trang web lẫn cron) đi qua một nhịp chung DH_WB_GAP_MS, ghi ở storage/wayback-pace.
 */
declare(strict_types=1);

const DH_MAX_DOMAINS   = DC_MAX_DOMAINS;  // số tên miền tối đa của một lô quét / nhập file
const DH_DEFAULT_PAGES = 500;
const DH_LIMIT_PAGES   = 30000; // trần số trang quét website một lô
const DH_QUEUE_CAP     = 150000; // số trang tối đa trong hàng chờ của một việc quét (giữ lại để "Quét tiếp")
const DH_SITEMAP_FILES = 80;     // số file sitemap tối đa đọc cho một việc quét
const DH_SITEMAP_BYTES = 40_000_000;
const DH_LIMIT_WB      = 1000;  // trần số trang Wayback (mỗi trang khoảng 4 giây)
const DH_WB_GAP_MS     = 4200;  // khoảng 14 lượt / phút
const DH_MAX_DEPTH     = 8;
const DH_IMPORT_BYTES  = 40_000_000;

/** Mã ngôn ngữ ISO 639-1 hay gặp làm thư mục bản dịch (/vi/, /ja/, /zh-tw/, /ar-latn/…). */
const DH_LANGS = ['af', 'am', 'ar', 'az', 'be', 'bg', 'bn', 'bs', 'ca', 'cs', 'cy', 'da', 'de', 'el', 'en', 'eo', 'es', 'et', 'eu', 'fa', 'fi', 'fil', 'fr', 'ga', 'gl',
    'gu', 'he', 'hi', 'hr', 'hu', 'hy', 'id', 'ilo', 'is', 'it', 'iw', 'ja', 'ka', 'kk', 'km', 'kn', 'ko', 'ky', 'lo', 'lt', 'lv', 'mk', 'ml', 'mn', 'mr', 'ms',
    'nb', 'ne', 'nl', 'no', 'pa', 'pl', 'pt', 'ro', 'ru', 'si', 'sk', 'sl', 'sq', 'sr', 'sv', 'sw', 'ta', 'te', 'th', 'tl', 'tr', 'uk', 'ur', 'uz', 'vi', 'zh', 'zu'];

/** Tên miền lớn chắc chắn còn sống: bỏ qua cho đỡ tốn lượt check. */
const DH_SKIP = ['google.com', 'google.com.vn', 'youtube.com', 'youtu.be', 'facebook.com', 'fb.com', 'fb.me', 'instagram.com', 'twitter.com', 'x.com', 't.co',
    'linkedin.com', 'pinterest.com', 'tiktok.com', 'reddit.com', 'wikipedia.org', 'wikimedia.org', 'wordpress.org', 'wordpress.com', 'wp.com', 'gravatar.com',
    'blogger.com', 'blogspot.com', 'tumblr.com', 'medium.com', 'github.com', 'gitlab.com', 'apple.com', 'microsoft.com', 'live.com', 'bing.com', 'yahoo.com',
    'amazon.com', 'amzn.to', 'ebay.com', 'paypal.com', 'cloudflare.com', 'googleapis.com', 'gstatic.com', 'googletagmanager.com', 'google-analytics.com',
    'doubleclick.net', 'googlesyndication.com', 'jquery.com', 'jsdelivr.net', 'cdnjs.com', 'bootstrapcdn.com', 'fontawesome.com', 'w3.org', 'schema.org',
    'archive.org', 'zalo.me', 'shopee.vn', 'lazada.vn', 'tiki.vn', 'vnexpress.net', 'dantri.com.vn', 'tuoitre.vn', 'thanhnien.vn', 'zingnews.vn', 'baomoi.com',
    'gov.vn', 'chinhphu.vn', 'whatsapp.com', 'telegram.org', 't.me', 'discord.gg', 'discord.com', 'vimeo.com', 'soundcloud.com', 'spotify.com', 'flickr.com',
    'imgur.com', 'bit.ly', 'goo.gl', 'tinyurl.com', 'ow.ly', 'feedburner.com', 'addthis.com', 'sharethis.com', 'disqus.com', 'mozilla.org', 'adobe.com',
    'yandex.ru', 'baidu.com', 'vk.com', 'ok.ru', 'msn.com', 'outlook.com', 'office.com', 'icloud.com', 'dropbox.com', 'zoom.us', 'shopify.com', 'wix.com',
    'squarespace.com', 'godaddy.com', 'namecheap.com', 'mailchimp.com', 'hubspot.com', 'trustpilot.com', 'yelp.com', 'tripadvisor.com', 'booking.com',
    'nytimes.com', 'bbc.co.uk', 'bbc.com', 'cnn.com', 'forbes.com', 'theguardian.com', 'reuters.com', 'bloomberg.com', 'creativecommons.org', 'apache.org',
    'php.net', 'python.org', 'stackoverflow.com', 'quora.com', 'play.google.com', 'apps.apple.com', 'chrome.google.com', 'maps.google.com', 'goo.gle'];

/** Chữ hay gặp ở website cờ bạc, thuốc, người lớn, spam (so trên tiêu đề, mô tả và chữ trang cũ). */
const DH_SPAM_WORDS = ['casino', 'slot', 'slots', 'poker', 'baccarat', 'roulette', 'betting', 'sportsbook', 'bookmaker', 'gambling', 'togel', 'judi', 'bandar', 'sbobet',
    'gacor', 'situs', 'viagra', 'cialis', 'levitra', 'pharmacy', 'porn', 'porno', 'xxx', 'sex', 'escort', 'hentai', 'jav', 'payday', 'replica', 'kratom', 'cbd',
    'essay writing', 'cá cược', 'cờ bạc', 'nhà cái', 'xổ số', 'lô đề', 'soi cầu', 'đánh bài', 'tài xỉu', 'game bài', 'nổ hũ', 'bắn cá', 'phim sex', 'kèo nhà cái'];

function dh_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS dh_jobs (
            id $pk, batch_id BIGINT NOT NULL, user_id BIGINT NOT NULL, target VARCHAR(190) NOT NULL, mode VARCHAR(10) NOT NULL,
            max_pages INT NOT NULL DEFAULT 500, status VARCHAR(10) NOT NULL DEFAULT 'queued', aliases VARCHAR(500) NULL, robots TEXT NULL,
            pages_total INT NOT NULL DEFAULT 0, pages_done INT NOT NULL DEFAULT 0, pages_failed INT NOT NULL DEFAULT 0,
            links_ext INT NOT NULL DEFAULT 0, domains_new INT NOT NULL DEFAULT 0, note VARCHAR(500) NULL,
            next_at DATETIME NULL, lock_token VARCHAR(32) NULL, locked_at DATETIME NULL, created_at DATETIME NOT NULL, finished_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS dh_pages (
            id $pk, job_id BIGINT NOT NULL, url VARCHAR(700) NOT NULL, url_hash CHAR(40) NOT NULL, kind CHAR(1) NOT NULL DEFAULT 's',
            src VARCHAR(700) NULL, depth INT NOT NULL DEFAULT 0, state TINYINT NOT NULL DEFAULT 0, ext_links INT NOT NULL DEFAULT 0)$tail",
    ];
}

/** Cột thêm vào bảng của Check tên miền (lỗi = đã có, bỏ qua). */
function dh_columns(): array
{
    return [
        'ALTER TABLE dc_batches ADD COLUMN source VARCHAR(10) NULL',
        'ALTER TABLE dc_batches ADD COLUMN target VARCHAR(190) NULL',
        'ALTER TABLE dc_items ADD COLUMN refs INT NOT NULL DEFAULT 0',
        'ALTER TABLE dc_items ADD COLUMN ref_url VARCHAR(700) NULL',
        'ALTER TABLE dc_items ADD COLUMN wb_state VARCHAR(8) NULL',
        'ALTER TABLE dc_items ADD COLUMN wb_first DATE NULL',
        'ALTER TABLE dc_items ADD COLUMN wb_last DATE NULL',
        'ALTER TABLE dc_items ADD COLUMN wb_years INT NULL',
        'ALTER TABLE dc_items ADD COLUMN wb_title VARCHAR(255) NULL',
        'ALTER TABLE dc_items ADD COLUMN wb_flag VARCHAR(190) NULL',
        'ALTER TABLE dc_items ADD COLUMN wb_tries INT NOT NULL DEFAULT 0',
        'ALTER TABLE dc_items ADD COLUMN wb_next DATETIME NULL',
        // v0.9.0: lọc đường dẫn, sitemap, bỏ bản dịch, báo đủ số tên miền
        'ALTER TABLE dh_jobs ADD COLUMN only_paths VARCHAR(500) NULL',
        'ALTER TABLE dh_jobs ADD COLUMN skip_paths VARCHAR(500) NULL',
        'ALTER TABLE dh_jobs ADD COLUMN use_sitemap TINYINT NOT NULL DEFAULT 0',
        'ALTER TABLE dh_jobs ADD COLUMN skip_lang TINYINT NOT NULL DEFAULT 0',
        'ALTER TABLE dh_jobs ADD COLUMN sitemap_files INT NOT NULL DEFAULT 0',
        'ALTER TABLE dh_jobs ADD COLUMN sitemap_urls INT NOT NULL DEFAULT 0',
        'ALTER TABLE dh_jobs ADD COLUMN domains_full TINYINT NOT NULL DEFAULT 0',
        // v0.16.2: website chặn công cụ (cf = Cloudflare, http = từ chối 401/403/429)
        'ALTER TABLE dh_jobs ADD COLUMN blocked VARCHAR(8) NULL',
    ];
}

function dh_indexes(): array
{
    return [
        'dh_jobs_batch'  => 'CREATE INDEX dh_jobs_batch ON dh_jobs (batch_id)',
        'dh_jobs_status' => 'CREATE INDEX dh_jobs_status ON dh_jobs (status)',
        'dh_pages_key'   => 'CREATE UNIQUE INDEX dh_pages_key ON dh_pages (job_id, url_hash)',
        'dh_pages_todo'  => 'CREATE INDEX dh_pages_todo ON dh_pages (job_id, state, id)',
        'dc_items_wb'    => 'CREATE INDEX dc_items_wb ON dc_items (wb_state, wb_next)',
    ];
}

const DH_MODES = [
    'site'    => 'Website đang chạy',
    'wayback' => 'Bản lưu Wayback Machine',
    'both'    => 'Cả hai',
];

/* ---------- Mạng ---------- */

function dh_wb_base(): string
{
    return rtrim((string) cfg('wayback_base', 'https://web.archive.org'), '/');
}

/** Địa chỉ thật sẽ gọi (khi kiểm thử, cfg dh_site_mock chuyển https://ten-mien/... sang máy giả lập). */
function dh_real_url(string $url): string
{
    $mock = (string) cfg('dh_site_mock', '');
    if ($mock === '' || str_starts_with($url, dh_wb_base())) {
        return $url;
    }
    $p = parse_url($url);
    return rtrim($mock, '/') . '/site/' . ($p['host'] ?? '') . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
}

/** Nhịp chung cho archive.org giữa mọi tiến trình. Trả về false khi archive.org đang bắt chờ (đã bị 429 gần đây). */
function dh_wb_pace(): bool
{
    $file = dc_store('wayback-pace');
    $fp   = @fopen($file, 'c+');
    if (!$fp) {
        dc_pace('web.archive.org');
        return true;
    }
    flock($fp, LOCK_EX);
    $raw = json_decode((string) stream_get_contents($fp), true) ?: [];
    $now = microtime(true);
    if (($raw['pause'] ?? 0) > $now) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return false;
    }
    $next = max($now, (float) ($raw['next'] ?? 0));
    $raw['next'] = $next + (int) cfg('wayback_gap_ms', DH_WB_GAP_MS) / 1000;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($raw));
    flock($fp, LOCK_UN);
    fclose($fp);
    if ($next > $now) {
        usleep((int) min(15_000_000, ($next - $now) * 1e6));
    }
    return true;
}

/** archive.org báo quá tải (429 / 503): tất cả tạm dừng hỏi archive.org $seconds giây. */
function dh_wb_pause(int $seconds): void
{
    $file = dc_store('wayback-pace');
    $raw  = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $raw['pause'] = microtime(true) + $seconds;
    @file_put_contents($file, json_encode($raw), LOCK_EX);
}

function dh_wb_paused(): int
{
    $file = dc_store('wayback-pace');
    $raw  = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    return max(0, (int) ceil(($raw['pause'] ?? 0) - microtime(true)));
}

/** Gọi archive.org (đã giãn nhịp). Trả về kết quả Http::get, hoặc status -1 khi đang phải chờ. */
function dh_wb_get(string $url, int $maxBytes = 2_000_000): array
{
    if (!dh_wb_pace()) {
        return ['status' => -1, 'body' => '', 'url' => $url, 'content_type' => '', 'headers' => [], 'chain' => [], 'error' => 'paused'];
    }
    $res = Http::get($url, $maxBytes, 40);
    if (in_array($res['status'], [429, 503], true)) {
        dh_wb_pause(600);
    }
    return $res;
}

/** Gọi website đang quét (giãn nhịp theo máy chủ). */
function dh_site_get(string $url, int $maxBytes = 2_000_000, int $timeout = 15): array
{
    dc_pace((string) parse_url($url, PHP_URL_HOST));
    $res = Http::get(dh_real_url($url), $maxBytes, $timeout);
    if ($res['url'] !== '' && cfg('dh_site_mock', '') !== '' && preg_match('#/site/([^/]+)(/.*)?$#', $res['url'], $m)) {
        $res['url'] = 'https://' . $m[1] . ($m[2] ?? '/'); // đổi lại địa chỉ giả lập thành địa chỉ thật
    }
    return $res;
}

/**
 * Website chặn công cụ? 'cf' = Cloudflare bắt kiểm tra người thật (cf-mitigated, hoặc 403/429/503 từ máy chủ Cloudflare),
 * 'http' = website từ chối (401/403/429), null = không phải bị chặn (lỗi mạng, 404, 5xx…: có thể website đã chết).
 */
function dh_block_kind(array $res): ?string
{
    $st = (int) $res['status'];
    $h  = $res['headers'] ?? [];
    if (!empty($h['cf-mitigated']) || (in_array($st, [403, 429, 503], true) && str_contains(strtolower(implode(' ', $h['server'] ?? [])), 'cloudflare'))) {
        return 'cf';
    }
    return in_array($st, [401, 403, 429], true) ? 'http' : null;
}

/** Câu báo trang chủ không mở được, theo lý do. */
function dh_home_fail_note(array $res, ?string $kind, string $mode): string
{
    $code = $res['status'] ? 'HTTP ' . $res['status'] : $res['error'];
    return match ($kind) {
        'cf'    => 'Website chặn công cụ bằng Cloudflare (' . $code . '; website vẫn hoạt động nhưng không cho máy chủ đọc)' . ($mode === 'site' ? '. Bấm “Quét lại bằng Wayback” để lấy link từ bản lưu trên archive.org' : '; chỉ quét bản lưu Wayback'),
        'http'  => 'Website từ chối công cụ (' . $code . ')' . ($mode === 'site' ? '; nếu cả lô không đọc được trang nào, bấm “Quét lại bằng Wayback”' : ''),
        default => 'Trang chủ không mở được (' . $code . ')' . ($mode === 'site' ? '; website có thể đã chết, hãy quét lại bằng Wayback' : ''),
    };
}

/* ---------- Đọc trang ---------- */

/** Link trên một trang HTML: [tiêu đề, [link tuyệt đối…]]. $base để đổi link tương đối. */
function dh_links(string $html, string $base): array
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
    libxml_clear_errors();
    $xp = new DOMXPath($doc);
    if (($b = $xp->query('//base[@href]')->item(0)) instanceof DOMElement) {
        $base = Http::absolute($b->getAttribute('href'), $base) ?: $base;
    }
    $title = trim(preg_replace('/\s+/u', ' ', (string) ($xp->query('//title')->item(0)?->textContent)));
    $out   = [];
    foreach ($xp->query('//a[@href] | //area[@href]') as $a) {
        $abs = Http::absolute(dh_unwrap($a->getAttribute('href')), $base);
        if ($abs !== '') {
            $out[] = $abs;
        }
    }
    return [$title, $out];
}

/** Link đã bị Wayback viết lại (/web/2015.../http://abc.com/) -> link gốc. */
function dh_unwrap(string $href): string
{
    return preg_match('#^(?:https?://web\.archive\.org)?/web/\d{1,14}[a-z_]*/(.+)$#i', trim($href), $m) ? $m[1] : $href;
}

/** Link tới tệp (ảnh, tài liệu…): không phải trang để quét tiếp. */
function dh_is_file(string $url): bool
{
    return (bool) preg_match('/\.(jpe?g|png|gif|webp|svg|ico|bmp|pdf|docx?|xlsx?|pptx?|zip|rar|7z|gz|mp[34]|avi|mov|wmv|webm|css|js|json|xml|txt|exe|dmg|apk)(\?|$)/i', (string) parse_url($url, PHP_URL_PATH));
}

/* ---------- Tạo lô quét ---------- */

/**
 * Tạo lô + việc quét. Trả về id lô.
 * $opt: only (đường dẫn phải chứa), skip (đường dẫn bỏ qua), sitemap (đọc sitemap trước), lang (bỏ bản dịch /vi/, /ja/…).
 */
function dh_create_job(int $userId, string $target, string $mode, int $maxPages, string $name, array $opt = []): int
{
    db()->beginTransaction();
    q('INSERT INTO dc_batches (user_id, name, note, created_at, source, target) VALUES (?,?,?,?,?,?)', [$userId, $name, null, now(), $mode, $target]);
    $batchId = (int) db()->lastInsertId();
    q('INSERT INTO dh_jobs (batch_id, user_id, target, mode, max_pages, status, next_at, created_at, only_paths, skip_paths, use_sitemap, skip_lang) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$batchId, $userId, $target, $mode, $maxPages, 'queued', now(), now(), dh_paths_str($opt['only'] ?? []), dh_paths_str($opt['skip'] ?? []), empty($opt['sitemap']) ? 0 : 1, empty($opt['lang']) ? 0 : 1]);
    db()->commit();
    return $batchId;
}

/** Ô "đường dẫn chứa" (cách nhau dấu phẩy hoặc xuống dòng) -> danh sách chữ thường, tối đa 20 mục. */
function dh_paths_parse(string $raw): array
{
    $out = [];
    foreach (preg_split('/[,\n\r;]+/', mb_strtolower($raw)) as $p) {
        $p = trim($p);
        if ($p !== '' && mb_strlen($p) <= 100 && !in_array($p, $out, true)) {
            $out[] = $p;
        }
    }
    return array_slice($out, 0, 20);
}

function dh_paths_str(array $paths): ?string
{
    $s = mb_substr(implode("\n", $paths), 0, 500);
    return $s === '' ? null : $s;
}

function dh_paths(?string $stored): array
{
    return $stored === null || $stored === '' ? [] : explode("\n", $stored);
}

/** Đường dẫn có phần đầu là thư mục ngôn ngữ (/vi/…, /zh-tw/…, /ar-latn/…)? */
function dh_lang_prefixed(string $url): bool
{
    $path = (string) parse_url($url, PHP_URL_PATH);
    return (bool) preg_match('#^/([a-z]{2,3})(?:[-_][a-z0-9]{2,4})?(?:/|$)#i', $path, $m) && in_array(strtolower($m[1]), DH_LANGS, true);
}

/** File sitemap của một bản dịch (…/sitemap/ar/sitemap-index.xml, /vi/sitemap.xml)? */
function dh_lang_sitemap(string $url): bool
{
    $dirs = explode('/', trim(dirname((string) parse_url($url, PHP_URL_PATH)), '/'));
    foreach ($dirs as $d) {
        if (preg_match('#^([a-z]{2,3})(?:[-_][a-z0-9]{2,4})?$#i', $d, $m) && in_array(strtolower($m[1]), DH_LANGS, true)) {
            return true;
        }
    }
    return false;
}

/** Trang có được quét không theo bộ lọc đường dẫn của việc quét (trang chủ luôn được quét). */
function dh_path_ok(array $job, string $url): bool
{
    $path = mb_strtolower(rawurldecode((string) parse_url($url, PHP_URL_PATH)));
    $full = $path . (($qs = parse_url($url, PHP_URL_QUERY)) ? '?' . mb_strtolower(rawurldecode((string) $qs)) : '');
    if (($path === '' || $path === '/') && !$qs) {
        return true;
    }
    if ((int) ($job['skip_lang'] ?? 0) && dh_lang_prefixed($url)) {
        return false;
    }
    foreach (dh_paths($job['skip_paths'] ?? null) as $p) {
        if (str_contains($full, $p)) {
            return false;
        }
    }
    $only = dh_paths($job['only_paths'] ?? null);
    if (!$only) {
        return true;
    }
    foreach ($only as $p) {
        if (str_contains($full, $p)) {
            return true;
        }
    }
    return false;
}

function dh_job_for(int $batchId): ?array
{
    return row('SELECT * FROM dh_jobs WHERE batch_id = ? ORDER BY id DESC LIMIT 1', [$batchId]);
}

/** Thêm trang vào hàng chờ của việc quét (bỏ trùng). */
function dh_enqueue(int $jobId, string $url, string $kind, int $depth, ?string $src = null): bool
{
    $hash = sha1($kind . $url);
    if (val('SELECT id FROM dh_pages WHERE job_id = ? AND url_hash = ?', [$jobId, $hash])) {
        return false;
    }
    q('INSERT INTO dh_pages (job_id, url, url_hash, kind, src, depth) VALUES (?,?,?,?,?,?)', [$jobId, mb_substr($url, 0, 700), $hash, $kind, $src !== null ? mb_substr($src, 0, 700) : null, $depth]);
    return true;
}

/**
 * Ghi các tên miền tìm thấy vào lô: tên đã có thì cộng số link, tên mới thì thêm và xếp hàng check.
 * $found: [domain => [số link, tld, trang đầu tiên thấy]]. Trả về số tên mới.
 */
function dh_store_domains(int $batchId, array $found, array $exclude, int &$over = 0): int
{
    static $count = [];
    $count[$batchId] ??= (int) val('SELECT COUNT(*) FROM dc_items WHERE batch_id = ?', [$batchId]);
    $new = 0;
    foreach ($found as $domain => [$n, $tld, $ref]) {
        if (in_array($domain, $exclude, true) || in_array($domain, DH_SKIP, true)) {
            continue;
        }
        if (q('UPDATE dc_items SET refs = refs + ? WHERE batch_id = ? AND domain = ?', [$n, $batchId, $domain])->rowCount() > 0) {
            continue;
        }
        if ($count[$batchId] >= DH_MAX_DOMAINS) {
            $over++;
            continue;
        }
        q('INSERT INTO dc_items (batch_id, sort, domain, tld, verdict, next_check_at, refs, ref_url) VALUES (?,?,?,?,?,?,?,?)',
            [$batchId, ++$count[$batchId], $domain, $tld, 'pending', now(), $n, $ref !== '' ? mb_substr($ref, 0, 700) : null]);
        $new++;
    }
    return $new;
}

/** Gom tên miền từ danh sách link (bỏ link nội bộ). */
function dh_collect(array $links, array $internal, string $pageUrl, array &$found): int
{
    $n = 0;
    foreach ($links as $l) {
        $d = dc_norm($l);
        if (!$d || in_array($d[0], $internal, true)) {
            continue;
        }
        $found[$d[0]] ??= [0, $d[1], $pageUrl];
        $found[$d[0]][0]++;
        $n++;
    }
    return $n;
}

/* ---------- Chạy việc quét ---------- */

/** Nhận một việc quét tới lượt (khóa để trang web và cron không chạy trùng). */
function dh_claim(?int $batchId = null): ?array
{
    $token = bin2hex(random_bytes(8));
    $stale = gmdate('Y-m-d H:i:s', time() - 180);
    $w     = "status IN ('queued','running') AND (next_at IS NULL OR next_at <= ?) AND (locked_at IS NULL OR locked_at < ?)";
    $p     = [now(), $stale];
    if ($batchId) {
        $w  .= ' AND batch_id = ?';
        $p[] = $batchId;
    }
    $id = val("SELECT id FROM dh_jobs WHERE $w ORDER BY id LIMIT 1", $p);
    if (!$id) {
        return null;
    }
    if (q('UPDATE dh_jobs SET lock_token = ?, locked_at = ? WHERE id = ? AND (locked_at IS NULL OR locked_at < ?)', [$token, now(), $id, $stale])->rowCount() !== 1) {
        return null;
    }
    return row('SELECT * FROM dh_jobs WHERE id = ?', [$id]);
}

/** Bước đầu: robots.txt + trang chủ (website), danh sách trang từ CDX (Wayback). */
function dh_start(array $job): array
{
    $target = (string) $job['target'];
    $note   = [];
    if ($job['mode'] !== 'wayback') {
        $robots = Crawler::robots(dh_real_url('https://' . $target . '/'));
        q('UPDATE dh_jobs SET robots = ? WHERE id = ?', [json_encode(['allow' => $robots['allow'], 'disallow' => $robots['disallow']]), $job['id']]);
        dh_enqueue((int) $job['id'], 'https://' . $target . '/', 's', 0);
        if ((int) ($job['use_sitemap'] ?? 0)) {
            // Sitemap khai trong robots.txt (có thể nằm ở tên miền con, vd. s3.coinmarketcap.com), không có thì thử các tên quen thuộc
            $maps = array_values(array_filter($robots['sitemaps'], fn($u) => ($d = dc_norm((string) $u)) && $d[0] === $target));
            if (!$maps) {
                $maps = ['https://' . $target . '/sitemap.xml', 'https://' . $target . '/sitemap_index.xml', 'https://' . $target . '/wp-sitemap.xml'];
            }
            foreach (array_slice($maps, 0, DH_SITEMAP_FILES) as $m) {
                if (!((int) $job['skip_lang'] && dh_lang_sitemap($m))) {
                    dh_enqueue((int) $job['id'], $m, 'm', 0);
                }
            }
        }
    }
    if ($job['mode'] !== 'site') {
        $limit = min(DH_LIMIT_WB, (int) $job['max_pages']);
        $res   = dh_wb_get(dh_wb_base() . '/cdx/search/cdx?' . http_build_query([
            'url' => $target, 'matchType' => 'domain', 'output' => 'json', 'fl' => 'timestamp,original',
            'filter' => 'statuscode:200', 'collapse' => 'urlkey', 'limit' => $limit * 3,
        ]) . '&filter=mimetype:text/html', 8_000_000);
        if ($res['status'] === -1 || in_array($res['status'], [429, 503], true)) {
            q('UPDATE dh_jobs SET status = ?, next_at = ?, note = ? WHERE id = ?', ['queued', gmdate('Y-m-d H:i:s', time() + max(60, dh_wb_paused())), 'archive.org đang giới hạn số lượt hỏi, tự thử lại sau ít phút', $job['id']]);
            return ['wait' => true];
        }
        $rows = $res['status'] === 200 ? (json_decode($res['body'], true) ?: []) : [];
        array_shift($rows); // dòng tiêu đề
        // Ưu tiên trang ngắn (trang chủ, chuyên mục) rồi tới bài viết; bỏ tệp
        $rows = array_values(array_filter($rows, fn($r) => is_array($r) && count($r) >= 2 && !dh_is_file((string) $r[1])));
        usort($rows, fn($a, $b) => strlen((string) $a[1]) <=> strlen((string) $b[1]));
        $added = 0;
        foreach ($rows as [$ts, $orig]) {
            if ($added >= $limit) {
                break;
            }
            if (dh_enqueue((int) $job['id'], dh_wb_base() . '/web/' . $ts . 'id_/' . $orig, 'w', 0, (string) $orig)) {
                $added++;
            }
        }
        $note[] = $res['status'] === 200 ? 'Wayback có ' . lc_n(count($rows)) . ' trang lưu' . (count($rows) > $added ? ', lấy ' . lc_n($added) . ' trang' : '') : 'Không đọc được danh sách trang của Wayback (HTTP ' . $res['status'] . ')';
    }
    $total = (int) val("SELECT COUNT(*) FROM dh_pages WHERE job_id = ? AND kind <> 'm'", [$job['id']]);
    q('UPDATE dh_jobs SET status = ?, pages_total = ?, note = COALESCE(?, note) WHERE id = ?', ['running', $total, $note ? implode('. ', $note) : null, $job['id']]);
    return ['wait' => false];
}

/** Chạy một việc quét trong khoảng $seconds giây. Trả về số trang đã đọc. */
function dh_run_job(array $job, float $seconds): int
{
    $end = microtime(true) + $seconds;
    try {
        if ($job['status'] === 'queued') {
            if (dh_start($job)['wait']) {
                return 0;
            }
            $job = row('SELECT * FROM dh_jobs WHERE id = ?', [$job['id']]);
        }
        $robots   = json_decode((string) $job['robots'], true) ?: ['allow' => [], 'disallow' => []];
        $internal = array_values(array_filter(array_merge([(string) $job['target']], explode(',', (string) $job['aliases']))));
        $done     = 0;
        while (microtime(true) < $end) {
            if ((int) $job['pages_done'] >= (int) $job['max_pages']) {
                $left = (int) val("SELECT COUNT(*) FROM dh_pages WHERE job_id = ? AND state = 0 AND kind <> 'm'", [$job['id']]);
                q('UPDATE dh_jobs SET status = ?, finished_at = ?, next_at = NULL, note = ? WHERE id = ?', ['done', now(), short(dh_note_add($job['note'], 'Đã đọc đủ ' . lc_n((int) $job['max_pages']) . ' trang (số trang tối đa)' . ($left ? ', còn ' . lc_n($left) . ' trang chưa đọc: bấm Quét tiếp để đọc thêm' : '')), 480), $job['id']]);
                break;
            }
            $wbWait = dh_wb_paused();
            // File sitemap đọc trước (kind m), rồi tới trang theo tầng
            $page   = row("SELECT * FROM dh_pages WHERE job_id = ? AND state = 0" . ($wbWait ? " AND kind <> 'w'" : '') . " ORDER BY CASE WHEN kind = 'm' THEN 0 ELSE 1 END, depth, id LIMIT 1", [$job['id']]);
            if (!$page) {
                if ($wbWait && val("SELECT COUNT(*) FROM dh_pages WHERE job_id = ? AND state = 0", [$job['id']])) {
                    q('UPDATE dh_jobs SET next_at = ?, note = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() + $wbWait), 'archive.org đang giới hạn số lượt hỏi, tạm dừng ' . ceil($wbWait / 60) . ' phút rồi chạy tiếp', $job['id']]);
                    break;
                }
                q('UPDATE dh_jobs SET status = ?, finished_at = ?, next_at = NULL WHERE id = ?', ['done', now(), $job['id']]);
                break;
            }
            if ($page['kind'] === 'm') {
                dh_read_sitemap($job, $page, $internal, $robots);
                $job = row('SELECT * FROM dh_jobs WHERE id = ?', [$job['id']]);
                continue;
            }
            if ($page['kind'] === 's' && (int) $page['depth'] > 0 && !dh_path_ok($job, (string) $page['url'])) {
                q('UPDATE dh_pages SET state = 4 WHERE id = ?', [$page['id']]); // ngoài bộ lọc đường dẫn: bỏ, không tính lượt
                continue;
            }
            $found = [];
            $ext   = 0;
            $state = 1;
            if ($page['kind'] === 's') {
                if (Crawler::blocked($robots, (string) $page['url'])) {
                    $state = 3;
                } else {
                    $res = dh_site_get((string) $page['url']);
                    if ($res['status'] !== 200 || !str_contains($res['content_type'], 'html')) {
                        $state = 2;
                        if ((int) $page['depth'] === 0 && !$done && (int) $job['pages_done'] === 0) {
                            $kind        = dh_block_kind($res);
                            $job['note'] = short(dh_note_add($job['note'], dh_home_fail_note($res, $kind, (string) $job['mode'])), 480);
                            q('UPDATE dh_jobs SET note = ?, blocked = ? WHERE id = ?', [$job['note'], $kind, $job['id']]);
                            if ($kind === 'cf') {
                                // Cloudflare chặn cả website: bỏ các trang website còn trong hàng (sitemap…), không hỏi tiếp cho đỡ bị chặn lâu.
                                // Chế độ "Cả hai" vẫn đọc tiếp bản lưu Wayback; chế độ website thì vòng sau hết trang và lô xong.
                                q("UPDATE dh_pages SET state = 4 WHERE job_id = ? AND state = 0 AND kind IN ('s','m') AND id <> ?", [$job['id'], $page['id']]);
                            }
                        }
                    } else {
                        $final = dc_norm($res['url']);
                        if ((int) $page['depth'] === 0) {
                            if ($final && !in_array($final[0], $internal, true)) {
                                // Trang chủ chuyển sang tên miền khác: coi tên mới là nội bộ
                                $internal[] = $final[0];
                                $job['note'] = dh_note_add($job['note'], 'Trang chủ chuyển sang ' . $final[0]);
                                q('UPDATE dh_jobs SET aliases = ?, note = ? WHERE id = ?', [implode(',', array_slice($internal, 1)), short($job['note'], 480), $job['id']]);
                            }
                            if ((int) $job['skip_lang'] && dh_lang_prefixed($res['url'])) {
                                // Website đặt cả nội dung chính trong thư mục ngôn ngữ (/vi/, /en/…): không bỏ bản dịch nữa
                                $job['skip_lang'] = 0;
                                $job['note']      = dh_note_add($job['note'], 'Trang chủ nằm ở ' . parse_url($res['url'], PHP_URL_PATH) . ' nên không bỏ qua thư mục ngôn ngữ');
                                q('UPDATE dh_jobs SET skip_lang = 0, note = ? WHERE id = ?', [short($job['note'], 480), $job['id']]);
                            }
                        }
                        [, $links] = dh_links($res['body'], $res['url']);
                        $room      = DH_QUEUE_CAP - (int) val('SELECT COUNT(*) FROM dh_pages WHERE job_id = ?', [$job['id']]);
                        if ($room > 0 && (int) $page['depth'] < DH_MAX_DEPTH) {
                            db()->beginTransaction();
                            foreach ($links as $l) {
                                $d = dc_norm($l);
                                if ($room > 0 && $d && in_array($d[0], $internal, true) && !dh_is_file($l) && dh_path_ok($job, $l) && !Crawler::blocked($robots, $l)
                                    && dh_enqueue((int) $job['id'], dh_clean_url($l), 's', (int) $page['depth'] + 1)) {
                                    $room--;
                                }
                            }
                            db()->commit();
                        }
                        $ext = dh_collect($links, $internal, (string) $res['url'], $found);
                    }
                }
            } else {
                $res = dh_wb_get((string) $page['url']);
                if ($res['status'] === -1 || in_array($res['status'], [429, 503], true)) {
                    continue; // archive.org bắt chờ: vòng sau chỉ còn trang website (nếu có)
                }
                if ($res['status'] !== 200) {
                    $state = 2;
                } else {
                    [, $links] = dh_links($res['body'], (string) $page['src']);
                    $ext       = dh_collect($links, $internal, (string) $page['src'], $found);
                }
            }
            $over = 0;
            $new  = $found ? dh_store_domains((int) $job['batch_id'], $found, $internal, $over) : 0;
            q('UPDATE dh_pages SET state = ?, ext_links = ? WHERE id = ?', [$state, $ext, $page['id']]);
            q("UPDATE dh_jobs SET pages_done = pages_done + 1, pages_failed = pages_failed + ?, links_ext = links_ext + ?, domains_new = domains_new + ?, pages_total = (SELECT COUNT(*) FROM dh_pages WHERE job_id = ? AND kind <> 'm' AND state <> 4), locked_at = ? WHERE id = ?",
                [$state === 2 ? 1 : 0, $ext, $new, $job['id'], now(), $job['id']]);
            $job['pages_done']++;
            $done++;
            if ($over) {
                // Lô đã đủ số tên miền tối đa: dừng quét để không tốn thời gian
                q('UPDATE dh_jobs SET status = ?, finished_at = ?, next_at = NULL, domains_full = 1, note = ? WHERE id = ?',
                    ['done', now(), short(dh_note_add($job['note'], 'Lô đã đủ ' . lc_n(DH_MAX_DOMAINS) . ' tên miền (tối đa một lô) nên dừng quét; tên miền mới sau đó không được thêm'), 480), $job['id']]);
                break;
            }
        }
        return $done;
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        q('UPDATE dh_jobs SET note = ?, next_at = ? WHERE id = ?', [short('Lỗi khi quét: ' . $e->getMessage(), 480), gmdate('Y-m-d H:i:s', time() + 120), $job['id']]);
        return 0;
    } finally {
        q('UPDATE dh_jobs SET lock_token = NULL, locked_at = NULL WHERE id = ?', [$job['id']]);
    }
}

/** Nối thêm một câu vào ghi chú của việc quét (bỏ câu trùng). */
function dh_note_add(?string $note, string $add): string
{
    $note = trim((string) $note);
    return $note === '' ? $add : (str_contains($note, $add) ? $note : $note . '. ' . $add);
}

/** Bỏ phần #… của link (cùng một trang). */
function dh_clean_url(string $url): string
{
    return preg_replace('/#.*$/s', '', $url);
}

/**
 * Đọc một file sitemap: sitemap con thì xếp hàng đọc tiếp, danh sách trang thì đưa trang (đúng bộ lọc) vào hàng chờ.
 * Nhận cả file .xml.gz. Không tính vào số trang đã đọc.
 */
function dh_read_sitemap(array $job, array $page, array $internal, array $robots): void
{
    $res   = dh_site_get((string) $page['url'], DH_SITEMAP_BYTES, 60);
    $body  = (string) $res['body'];
    if ($res['status'] === 200 && str_starts_with($body, "\x1f\x8b")) {
        $body = (string) @gzdecode($body);
    }
    $added = 0;
    $files = 0;
    if ($res['status'] === 200 && preg_match_all('#<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]]+?)\s*(?:\]\]>)?\s*</loc>#i', $body, $m)) {
        $isIndex = stripos(substr($body, 0, 4000), '<sitemapindex') !== false;
        $room    = DH_QUEUE_CAP - (int) val('SELECT COUNT(*) FROM dh_pages WHERE job_id = ?', [$job['id']]);
        $maps    = (int) val("SELECT COUNT(*) FROM dh_pages WHERE job_id = ? AND kind = 'm'", [$job['id']]);
        db()->beginTransaction();
        foreach ($m[1] as $loc) {
            $loc = html_entity_decode(trim($loc), ENT_QUOTES | ENT_XML1, 'UTF-8');
            $d   = dc_norm($loc);
            if (!$d || !in_array($d[0], $internal, true) || $room <= 0) {
                continue;
            }
            if ($isIndex) {
                if ($maps < DH_SITEMAP_FILES && !((int) $job['skip_lang'] && dh_lang_sitemap($loc)) && dh_enqueue((int) $job['id'], $loc, 'm', 0)) {
                    $maps++;
                    $files++;
                }
            } elseif (!dh_is_file($loc) && dh_path_ok($job, $loc) && !Crawler::blocked($robots, $loc) && dh_enqueue((int) $job['id'], dh_clean_url($loc), 's', 1, (string) $page['url'])) {
                $added++;
                $room--;
            }
        }
        db()->commit();
    }
    q('UPDATE dh_pages SET state = ?, ext_links = ? WHERE id = ?', [$res['status'] === 200 ? 1 : 2, $added, $page['id']]);
    q("UPDATE dh_jobs SET sitemap_files = sitemap_files + " . ($res['status'] === 200 ? 1 : 0) . ", sitemap_urls = sitemap_urls + ?, pages_total = (SELECT COUNT(*) FROM dh_pages WHERE job_id = ? AND kind <> 'm' AND state <> 4), locked_at = ? WHERE id = ?",
        [$added, $job['id'], now(), $job['id']]);
}

/** Cron: chạy các việc quét trong khoảng $seconds giây. */
function dh_run_queue(float $seconds): int
{
    $end = microtime(true) + $seconds;
    $n   = 0;
    while (microtime(true) < $end - 1 && ($job = dh_claim())) {
        $n += dh_run_job($job, $end - microtime(true));
    }
    return $n;
}

function dh_stop(int $batchId): void
{
    q("UPDATE dh_jobs SET status = 'stopped', finished_at = ?, next_at = NULL WHERE batch_id = ? AND status IN ('queued','running')", [now(), $batchId]);
}

/** Số trang dự kiến đọc: số trang tối đa, hoặc ít hơn nếu website không có nhiều trang tới vậy. */
function dh_goal(array $job): int
{
    return max((int) $job['pages_done'], min((int) $job['max_pages'], (int) $job['pages_total']));
}

/** Việc quét đã xong / đã dừng mà còn đọc thêm được (website, chưa đủ số tên miền)? */
function dh_can_continue(?array $job): bool
{
    return $job && $job['mode'] !== 'wayback' && in_array($job['status'], ['done', 'stopped'], true) && !(int) $job['domains_full'] && ($job['blocked'] ?? null) !== 'cf';
}

/** Lô quét website đã xong mà bị chặn / không đọc được trang nào: cho chuyển sang quét bản lưu Wayback. */
function dh_can_wayback(?array $job): bool
{
    return $job && $job['mode'] === 'site' && in_array($job['status'], ['done', 'stopped'], true) && !(int) $job['domains_full']
        && (($job['blocked'] ?? null) !== null || ((int) $job['pages_done'] > 0 && (int) $job['pages_done'] === (int) $job['pages_failed']));
}

/**
 * Chuyển lô quét website sang quét bản lưu Wayback (archive.org), ngay trong lô này.
 * Bỏ hàng trang website đã có; tên miền đã tìm thấy giữ nguyên.
 */
function dh_to_wayback(array $job, int $maxPages): void
{
    $why = ($job['blocked'] ?? null) === 'cf' ? 'website chặn công cụ bằng Cloudflare' : (($job['blocked'] ?? null) === 'http' ? 'website từ chối công cụ' : 'không đọc được trang nào của website');
    db()->beginTransaction();
    q('DELETE FROM dh_pages WHERE job_id = ?', [$job['id']]);
    q("UPDATE dh_jobs SET mode = 'wayback', max_pages = ?, status = 'queued', next_at = ?, finished_at = NULL, robots = NULL, pages_total = 0, pages_done = 0, pages_failed = 0, links_ext = 0, sitemap_files = 0, sitemap_urls = 0, blocked = NULL, lock_token = NULL, locked_at = NULL, note = ? WHERE id = ?",
        [$maxPages, now(), 'Chuyển sang quét bản lưu Wayback vì ' . $why, $job['id']]);
    q("UPDATE dc_batches SET source = 'wayback' WHERE id = ?", [$job['batch_id']]);
    db()->commit();
}

/**
 * Quét tiếp một lô đã xong / đã dừng: nâng số trang tối đa, đổi bộ lọc, đọc sitemap nếu chưa đọc.
 * Trang đã đọc không đọc lại; tên miền đã có giữ nguyên.
 */
function dh_continue(array $job, int $maxPages, array $opt): void
{
    $note = preg_replace('/(?:^|\.\s)(?:Đã đọc đủ|Lô đã đủ)[^.]*/u', '', (string) $job['note']);
    $note = trim((string) preg_replace('/^\.\s*/', '', (string) $note));
    // Bộ lọc mới có thể nhận lại trang đã bỏ; đọc lại file sitemap để lấy trang hợp bộ lọc mới (trang trùng tự bỏ)
    q("UPDATE dh_pages SET state = 0 WHERE job_id = ? AND (state = 4 OR kind = 'm')", [$job['id']]);
    q('UPDATE dh_jobs SET sitemap_files = 0 WHERE id = ?', [$job['id']]);
    q('UPDATE dh_jobs SET max_pages = ?, only_paths = ?, skip_paths = ?, use_sitemap = ?, skip_lang = ?, status = ?, next_at = ?, finished_at = NULL, note = ? WHERE id = ?',
        [$maxPages, dh_paths_str($opt['only'] ?? []), dh_paths_str($opt['skip'] ?? []), empty($opt['sitemap']) ? 0 : 1, empty($opt['lang']) ? 0 : 1, 'queued', now(), $note !== '' ? $note : null, $job['id']]);
}

/* ---------- Chỉ số Wayback cho từng tên miền ---------- */

/** Xếp hàng lấy lịch sử Wayback cho các tên mua được vừa có kết quả. */
function dh_wb_queue_buyable(array $ids): void
{
    if ($ids) {
        q("UPDATE dc_items SET wb_state = 'wait', wb_next = NULL WHERE wb_state IS NULL AND verdict IN ('" . implode("','", DC_BUYABLE) . "') AND id IN (" . implode(',', array_map('intval', $ids)) . ')');
    }
}

/** Dấu hiệu spam trong chữ của trang cũ: danh sách chữ khớp. */
function dh_spam_words(string $text): array
{
    $hit = [];
    foreach (DH_SPAM_WORDS as $w) {
        if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?![\p{L}\p{N}])/iu', $text)) {
            $hit[] = $w;
        }
    }
    return $hit;
}

/** Lấy lịch sử Wayback của một tên miền. Trả về null khi archive.org đang bắt chờ. */
function dh_wb_meta(string $domain): ?array
{
    $res = dh_wb_get(dh_wb_base() . '/cdx/search/cdx?' . http_build_query(['url' => $domain . '/', 'output' => 'json', 'fl' => 'timestamp,statuscode', 'collapse' => 'timestamp:4', 'limit' => 100]));
    if ($res['status'] === -1 || in_array($res['status'], [429, 503], true)) {
        return null;
    }
    if ($res['status'] !== 200) {
        throw new RuntimeException('Wayback trả lời HTTP ' . $res['status']);
    }
    $rows = json_decode($res['body'], true) ?: [];
    array_shift($rows);
    $rows = array_values(array_filter($rows, fn($r) => is_array($r) && preg_match('/^\d{8}/', (string) ($r[0] ?? ''))));
    $out  = ['first' => null, 'last' => null, 'years' => 0, 'title' => null, 'flag' => ''];
    if (!$rows) {
        return $out;
    }
    $d            = fn(string $ts): string => substr($ts, 0, 4) . '-' . substr($ts, 4, 2) . '-' . substr($ts, 6, 2);
    $out['first'] = $d((string) $rows[0][0]);
    $out['last']  = $d((string) end($rows)[0]);
    $out['years'] = count(array_unique(array_map(fn($r) => substr((string) $r[0], 0, 4), $rows)));
    // Tiêu đề và chữ của bản lưu có nội dung gần nhất
    $ok = array_values(array_filter($rows, fn($r) => ($r[1] ?? '') === '200'));
    if ($ok) {
        $ts   = (string) end($ok)[0];
        $page = dh_wb_get(dh_wb_base() . '/web/' . $ts . 'id_/http://' . $domain . '/', 1_000_000);
        if ($page['status'] === 200 && $page['body'] !== '') {
            [$title]      = dh_links($page['body'], 'http://' . $domain . '/');
            $out['title'] = $title !== '' ? mb_substr($title, 0, 200) . ' (' . substr($ts, 0, 4) . ')' : null;
            $text         = $title . ' ' . preg_replace('/\s+/u', ' ', strip_tags(preg_replace('#<(script|style)[^>]*>.*?</\1>#is', ' ', mb_substr($page['body'], 0, 300_000))));
            $out['flag']  = implode(', ', array_slice(dh_spam_words($text), 0, 6));
        }
    } else {
        $out['title'] = 'Chỉ có bản lưu chuyển hướng / lỗi';
    }
    return $out;
}

/** Chạy hàng đợi lịch sử Wayback trong khoảng $seconds giây (mỗi tên 2 lượt hỏi archive.org, khoảng 8 giây). */
function dh_wb_run(float $seconds, ?int $batchId = null): array
{
    $end  = microtime(true) + $seconds;
    $done = [];
    while (microtime(true) < $end - 2 && !dh_wb_paused()) {
        $w  = "wb_state = 'wait' AND (wb_next IS NULL OR wb_next <= ?)" . ($batchId ? ' AND batch_id = ?' : '');
        $id = val("SELECT id FROM dc_items WHERE $w ORDER BY id LIMIT 1", $batchId ? [now(), $batchId] : [now()]);
        if (!$id || q("UPDATE dc_items SET wb_state = 'run', wb_next = ? WHERE id = ? AND wb_state = 'wait'", [gmdate('Y-m-d H:i:s', time() + 600), $id])->rowCount() !== 1) {
            break;
        }
        $it = row('SELECT id, domain, wb_tries FROM dc_items WHERE id = ?', [$id]);
        try {
            $m = dh_wb_meta((string) $it['domain']);
            if ($m === null) {
                q("UPDATE dc_items SET wb_state = 'wait', wb_next = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', time() + max(60, dh_wb_paused())), $id]);
                break;
            }
            q("UPDATE dc_items SET wb_state = 'done', wb_first = ?, wb_last = ?, wb_years = ?, wb_title = ?, wb_flag = ?, wb_tries = 0, wb_next = NULL WHERE id = ?",
                [$m['first'], $m['last'], $m['years'], $m['title'], $m['flag'] !== '' ? $m['flag'] : null, $id]);
        } catch (Throwable $e) {
            $tries = (int) $it['wb_tries'] + 1;
            q('UPDATE dc_items SET wb_state = ?, wb_tries = ?, wb_next = ?, wb_title = ? WHERE id = ?', [$tries >= 3 ? 'err' : 'wait', $tries, gmdate('Y-m-d H:i:s', time() + 300 * $tries), $tries >= 3 ? short($e->getMessage(), 180) : null, $id]);
        }
        $done[] = (int) $id;
    }
    return $done;
}

/* ---------- Nhập file backlink ---------- */

/** Nội dung file -> UTF-8 (Ahrefs xuất UTF-16 có BOM, phân cách bằng tab). */
function dh_utf8(string $raw): string
{
    if (str_starts_with($raw, "\xFF\xFE")) {
        return (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
    }
    if (str_starts_with($raw, "\xFE\xFF")) {
        return (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
    }
    if (substr_count(substr($raw, 0, 2000), "\0") > 200) {
        return (string) mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE');
    }
    if (str_starts_with($raw, "\xEF\xBB\xBF")) {
        $raw = substr($raw, 3);
    }
    return mb_check_encoding($raw, 'UTF-8') ? $raw : (string) mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
}

/** Tên cột (chữ thường) theo thứ tự ưu tiên. */
const DH_COL_PAGE   = ['referring page url', 'source url', 'source_url', 'sourceurl', 'url from', 'from url', 'referring url', 'linking page', 'backlink url', 'source page', 'page url', 'url'];
const DH_COL_DOMAIN = ['referring domain', 'referring domains', 'domain', 'source domain', 'root domain', 'linking site', 'top linking sites', 'site', 'domain ascii', 'referring_domain'];
const DH_COL_COUNT  = ['links to target', 'backlinks', 'links', 'external links', 'backlinks num', 'linking pages', 'incoming links'];

/**
 * Đọc file backlink. Trả về ['found' => [domain => [số link, tld, trang]], 'rows' => số dòng, 'column' => cột đã dùng, 'excluded' => [domain…]].
 * $exclude: tên miền được trỏ tới (bỏ khỏi kết quả).
 */
function dh_import_parse(string $raw, array $exclude): array
{
    $text  = dh_utf8($raw);
    $first = strtok($text, "\n") ?: '';
    $delim = "\t";
    $best  = -1;
    foreach (["\t", ',', ';', '|'] as $d) {
        if (substr_count($first, $d) > $best) {
            $best  = substr_count($first, $d);
            $delim = $d;
        }
    }
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $text);
    rewind($fh);
    $head = fgetcsv($fh, 0, $delim, '"', '') ?: [];
    $norm = array_map(fn($h) => strtolower(trim((string) $h, " \t\"'\xEF\xBB\xBF")), $head);
    $pick = function (array $names, bool $count = false) use ($norm): ?int {
        foreach ($names as $n) {
            foreach ($norm as $i => $h) {
                if ($h === $n && ($count || !str_contains($h, 'target'))) {
                    return $i;
                }
            }
        }
        return null;
    };
    $colPage   = $pick(DH_COL_PAGE);
    $colDomain = $pick(DH_COL_DOMAIN);
    $colCount  = $pick(DH_COL_COUNT, true);
    $colTarget = [];
    foreach ($norm as $i => $h) {
        if (str_contains($h, 'target') && $i !== $colCount) {
            $colTarget[] = $i;
        }
    }
    $hasHeader = $colPage !== null || $colDomain !== null;
    $rows      = [];
    if (!$hasHeader) {
        $rows[] = $head; // không có dòng tiêu đề: dòng đầu cũng là dữ liệu
    }
    $n = 0;
    while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false && $n < 300_000) {
        $rows[] = $r;
        $n++;
    }
    fclose($fh);
    if (!$hasHeader) {
        // Chọn cột có nhiều tên miền / URL nhất trong 50 dòng đầu
        $score = [];
        foreach (array_slice($rows, 0, 50) as $r) {
            foreach ($r as $i => $cell) {
                if (dc_norm((string) $cell)) {
                    $score[$i] = ($score[$i] ?? 0) + 1;
                }
            }
        }
        arsort($score);
        $colPage = $score ? (int) array_key_first($score) : 0;
    }
    $col   = $colPage ?? $colDomain;
    $found = [];
    foreach ($rows as $r) {
        foreach ($colTarget as $i) {
            if (($t = dc_norm((string) ($r[$i] ?? ''))) && !in_array($t[0], $exclude, true)) {
                $exclude[] = $t[0];
            }
        }
        $cell = trim((string) ($r[$col] ?? ''));
        $d    = dc_norm($cell);
        if (!$d) {
            continue;
        }
        $cnt = $colPage === null && $colCount !== null ? max(1, (int) preg_replace('/\D/', '', (string) ($r[$colCount] ?? '1'))) : 1;
        $found[$d[0]] ??= [0, $d[1], preg_match('#^https?://#i', $cell) ? $cell : ''];
        $found[$d[0]][0] += $cnt;
    }
    foreach ($exclude as $x) {
        unset($found[$x]);
    }
    uasort($found, fn($a, $b) => $b[0] <=> $a[0]);
    return ['found' => $found, 'rows' => count($rows), 'column' => $col !== null ? (string) ($hasHeader ? ($head[$col] ?? '') : 'cột ' . ($col + 1)) : '', 'excluded' => $exclude];
}
