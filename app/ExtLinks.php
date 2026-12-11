<?php
/**
 * Link ra ngoài của website đang audit (v0.18.0): gom trong lúc quét (Crawler::page trả 'ext'), kiểm tra sau khi quét xong
 * bằng việc nền "extlinks" (Jobs::jobExtlinks), rồi báo lỗi ở trang chứa link (Checks: ext_dead_domain, ext_broken).
 *
 * Nhẹ cho VPS: mỗi URL chỉ hỏi một lần mỗi lần quét, chỉ đọc vài KB đầu rồi ngắt; tối đa ext_check_max URL / lần quét
 * (mặc định 500), cách nhau ít nhất 1,2 giây với cùng một máy chủ; bỏ qua mạng xã hội / website lớn luôn chặn bot.
 *
 * Bảng (APP_SCHEMA 18): ext_links (mỗi URL ngoài một dòng + kết quả), ext_refs (trang nào trỏ tới, chữ link, rel).
 */
declare(strict_types=1);

const EL_PER_PAGE = 100; // số link ra ngoài tối đa ghi lại cho một trang

/** Kết quả kiểm tra: mã => [nhãn, giải thích ngắn]. */
const EL_STATUS = [
    'dead'    => ['Tên miền đã chết', 'Tên miền không còn máy chủ tên (NS): có thể đã hết hạn, ai cũng mua lại được.'],
    'broken'  => ['Link hỏng', 'Trang đích trả 404 / 410, hoặc tên máy chủ không còn địa chỉ.'],
    'error'   => ['Lỗi tạm thời', 'Máy chủ trả 5xx, quá thời gian chờ hoặc lỗi kết nối; có thể tự hết.'],
    'blocked' => ['Chặn công cụ', 'Website trả 401 / 403 / 429 cho công cụ (thường do chống bot); người đọc vẫn mở được.'],
    'ok'      => ['Hoạt động', 'Trả 200 (sau chuyển hướng nếu có).'],
    'skip'    => ['Không kiểm tra', 'Mạng xã hội, website lớn luôn còn sống hoặc vượt giới hạn số link mỗi lần quét.'],
];

/** Máy chủ không kiểm tra: luôn chặn bot hoặc trả 200 kể cả khi nội dung đã gỡ. */
const EL_SKIP = ['facebook.com', 'fb.com', 'fb.me', 'm.me', 'messenger.com', 'instagram.com', 'twitter.com', 'x.com', 't.co', 'linkedin.com', 'lnkd.in',
    'tiktok.com', 'youtube.com', 'youtu.be', 'zalo.me', 'chat.zalo.me', 'pinterest.com', 'threads.net', 'shopee.vn', 'lazada.vn', 'tiki.vn', 'maps.google.com',
    'goo.gl', 'maps.app.goo.gl', 'g.page', 'wa.me', 'api.whatsapp.com', 't.me', 'bit.ly', 'google.com', 'play.google.com', 'apps.apple.com', 'amazon.com'];

function el_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS ext_links (
            id $pk, site_id BIGINT NOT NULL, url_hash CHAR(40) NOT NULL, url VARCHAR(700) NOT NULL, host VARCHAR(190) NOT NULL, domain VARCHAR(190) NOT NULL DEFAULT '',
            status VARCHAR(8) NULL, code INT NULL, final_url VARCHAR(700) NOT NULL DEFAULT '', pages INT NOT NULL DEFAULT 0, checked_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS ext_refs (site_id BIGINT NOT NULL, ext_id BIGINT NOT NULL, from_id BIGINT NOT NULL, anchor VARCHAR(190) NOT NULL DEFAULT '', rel VARCHAR(40) NOT NULL DEFAULT '')$tail",
    ];
}

function el_indexes(): array
{
    return [
        'ext_links_key'  => 'CREATE UNIQUE INDEX ext_links_key ON ext_links (site_id, url_hash)',
        'ext_links_todo' => 'CREATE INDEX ext_links_todo ON ext_links (site_id, status)',
        'ext_refs_ext'   => 'CREATE INDEX ext_refs_ext ON ext_refs (site_id, ext_id)',
        'ext_refs_from'  => 'CREATE INDEX ext_refs_from ON ext_refs (site_id, from_id)',
    ];
}

/** Bắt đầu lần quét mới: bỏ kết quả cũ (link có thể đã đổi, trang đích có thể đã sống lại). */
function el_reset(int $siteId): void
{
    q('DELETE FROM ext_refs WHERE site_id = ?', [$siteId]);
    q('DELETE FROM ext_links WHERE site_id = ?', [$siteId]);
}

/** Máy chủ thuộc danh sách bỏ qua (kể cả tên miền con: www.facebook.com, vi-vn.facebook.com…). */
function el_skip_host(string $host): bool
{
    $host = preg_replace('/^www\./', '', strtolower($host));
    foreach (EL_SKIP as $s) {
        if ($host === $s || str_ends_with($host, '.' . $s)) {
            return true;
        }
    }
    return false;
}

/** Ghi các link ra ngoài của một trang vừa quét. $ext: [url => [chữ link, rel]]. */
function el_save(int $siteId, int $fromId, array $ext): void
{
    q('DELETE FROM ext_refs WHERE site_id = ? AND from_id = ?', [$siteId, $fromId]);
    foreach (array_slice($ext, 0, EL_PER_PAGE, true) as $url => [$anchor, $rel]) {
        $url  = Http::clean((string) $url);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($url === '' || $host === '' || strlen($url) > 690) {
            continue;
        }
        $hash = sha1($url);
        $id   = val('SELECT id FROM ext_links WHERE site_id = ? AND url_hash = ?', [$siteId, $hash]);
        if (!$id) {
            $dom = dc_norm($host)[0] ?? $host;
            q('INSERT INTO ext_links (site_id, url_hash, url, host, domain, status) VALUES (?,?,?,?,?,?)', [$siteId, $hash, $url, substr($host, 0, 190), substr((string) $dom, 0, 190), el_skip_host($host) ? 'skip' : null]);
            $id = db()->lastInsertId();
        }
        q('UPDATE ext_links SET pages = pages + 1 WHERE id = ?', [$id]);
        q('INSERT INTO ext_refs (site_id, ext_id, from_id, anchor, rel) VALUES (?,?,?,?,?)', [$siteId, $id, $fromId, mb_substr((string) $anchor, 0, 180), substr((string) $rel, 0, 40)]);
    }
}

/** Tên miền còn máy chủ tên (NS)? Kết quả nhớ trong lượt chạy. Kiểm thử: cfg ext_dns_mock = [tên miền => false]. */
function el_domain_alive(string $domain): bool
{
    static $cache = [];
    if (!isset($cache[$domain])) {
        $mock = cfg('ext_dns_mock');
        if (is_array($mock)) {
            $cache[$domain] = (bool) ($mock[$domain] ?? true);
        } else {
            // Không có NS mà vẫn có A (hiếm) thì coi là còn sống
            $cache[$domain] = checkdnsrr($domain . '.', 'NS') || checkdnsrr($domain . '.', 'A');
            if (!$cache[$domain]) {
                // Hỏi lại một lần (máy chủ DNS đôi khi trả lỗi tạm thời) trước khi kết luận tên miền đã chết
                usleep(500_000);
                $cache[$domain] = checkdnsrr($domain . '.', 'NS') || checkdnsrr($domain . '.', 'SOA') || checkdnsrr($domain . '.', 'A');
            }
        }
    }
    return $cache[$domain];
}

/** Kiểm tra một URL ngoài: [trạng thái, mã HTTP, địa chỉ cuối]. */
function el_check(array $l): array
{
    $host = (string) $l['host'];
    if ($l['domain'] !== '' && !el_domain_alive((string) $l['domain'])) {
        return ['dead', null, ''];
    }
    $mock = is_array(cfg('ext_dns_mock'));
    if (!$mock && !filter_var($host, FILTER_VALIDATE_IP) && !gethostbynamel($host) && !checkdnsrr($host . '.', 'AAAA')) {
        return ['broken', null, '']; // tên miền còn nhưng máy chủ con không còn địa chỉ (vd. blog.abc.com đã gỡ)
    }
    dc_pace($host);
    $res  = Http::get((string) $l['url'], 1, (int) cfg('ext_timeout', 10));
    $code = (int) $res['status'];
    $st   = match (true) {
        $res['error'] === 'blocked_host'          => 'skip', // địa chỉ nội bộ / cổng lạ: không hỏi
        $code === 0                               => 'error',
        in_array($code, [404, 410], true)         => 'broken',
        in_array($code, [401, 403, 429, 999], true) => 'blocked',
        $code >= 500                              => 'error',
        $code >= 400                              => 'error',
        default                                   => 'ok',
    };
    return [$st, $code ?: null, $res['url'] !== $l['url'] ? (string) $res['url'] : ''];
}

/**
 * Kiểm tra các link chưa có kết quả trong khoảng $seconds giây. Trả về số còn lại (0 = xong).
 * Quá ext_check_max link / lần quét thì phần còn lại để "skip" (link nhiều trang trỏ tới được ưu tiên).
 */
function el_run(int $siteId, float $seconds): int
{
    $end  = microtime(true) + $seconds;
    $max  = (int) cfg('ext_check_max', 500);
    $done = (int) val("SELECT COUNT(*) FROM ext_links WHERE site_id = ? AND status IS NOT NULL AND status <> 'skip'", [$siteId]);
    while (microtime(true) < $end) {
        if ($done >= $max) {
            q("UPDATE ext_links SET status = 'skip' WHERE site_id = ? AND status IS NULL", [$siteId]);
            return 0;
        }
        $l = row('SELECT * FROM ext_links WHERE site_id = ? AND status IS NULL ORDER BY pages DESC, id LIMIT 1', [$siteId]);
        if (!$l) {
            return 0;
        }
        [$st, $code, $final] = el_check($l);
        q('UPDATE ext_links SET status = ?, code = ?, final_url = ?, checked_at = ? WHERE id = ?', [$st, $code, short($final, 690), now(), $l['id']]);
        $done++;
    }
    return (int) val('SELECT COUNT(*) FROM ext_links WHERE site_id = ? AND status IS NULL', [$siteId]);
}

/** Số link theo trạng thái: [trạng thái => [số URL, số tên miền]]. */
function el_counts(int $siteId): array
{
    $out = [];
    foreach (rows("SELECT COALESCE(status, 'wait') st, COUNT(*) c, COUNT(DISTINCT domain) d FROM ext_links WHERE site_id = ? GROUP BY COALESCE(status, 'wait')", [$siteId]) as $r) {
        $out[$r['st']] = [(int) $r['c'], (int) $r['d']];
    }
    return $out;
}

/** Tên miền đã chết (để gửi sang Check tên miền hết hạn). */
function el_dead_domains(int $siteId): array
{
    return array_column(rows("SELECT domain, SUM(pages) p FROM ext_links WHERE site_id = ? AND status = 'dead' AND domain <> '' GROUP BY domain ORDER BY p DESC, domain", [$siteId]), 'domain');
}
