<?php
/**
 * Google Analytics 4 (v0.21.0): phiên truy cập, phiên tương tác, sự kiện chính (chuyển đổi) và doanh thu theo trang đích,
 * tách riêng kênh Organic Search, 28 ngày và 28 ngày trước. Dùng chung tài khoản Google đã kết nối cho Search Console
 * (thêm quyền analytics.readonly). Đồng bộ mỗi ngày một lần qua việc nền "ga".
 *
 * API: Google Analytics Admin API (danh sách property) và Google Analytics Data API (runReport); cả hai bật trong Google Cloud.
 * Bảng (APP_SCHEMA 21): ga_pages; cột sites.ga_account_id, sites.ga_property, sites.ga_name, sites.ga_at.
 */
declare(strict_types=1);

function ga_schema(string $pk, string $tail): array
{
    return ["CREATE TABLE IF NOT EXISTS ga_pages (
        site_id BIGINT NOT NULL, page_hash CHAR(40) NOT NULL, path VARCHAR(700) NOT NULL,
        s INT NOT NULL DEFAULT 0, s_prev INT NOT NULL DEFAULT 0, k DOUBLE NOT NULL DEFAULT 0,
        os INT NOT NULL DEFAULT 0, os_prev INT NOT NULL DEFAULT 0, oe INT NOT NULL DEFAULT 0, ok DOUBLE NOT NULL DEFAULT 0, ok_prev DOUBLE NOT NULL DEFAULT 0, orev DOUBLE NOT NULL DEFAULT 0)$tail"];
}

function ga_base(string $which): string
{
    $mock = rtrim((string) cfg('ga_api_base', ''), '/');
    return $which === 'admin' ? ($mock !== '' ? $mock . '/admin' : 'https://analyticsadmin.googleapis.com') : ($mock !== '' ? $mock . '/data' : 'https://analyticsdata.googleapis.com');
}

/** Tài khoản Google này đã cho quyền đọc Analytics chưa? */
function ga_can(int $accountId): bool
{
    return str_contains((string) val('SELECT scope FROM google_accounts WHERE id = ?', [$accountId]), 'analytics.readonly');
}

/** Property GA4 tài khoản xem được: ['properties/123' => 'Tên tài khoản › Tên property']. [] kèm lỗi khi API từ chối. */
function ga_properties(int $accountId, ?string &$err = null): array
{
    [$st, $data] = Gsc::request($accountId, 'GET', ga_base('admin') . '/v1beta/accountSummaries?pageSize=200');
    if ($st !== 200) {
        $err = (string) ($data['error']['message'] ?? ('HTTP ' . $st));
        return [];
    }
    $out = [];
    foreach ($data['accountSummaries'] ?? [] as $a) {
        foreach ($a['propertySummaries'] ?? [] as $p) {
            $out[(string) $p['property']] = trim((string) ($a['displayName'] ?? '')) . ' › ' . (string) ($p['displayName'] ?? $p['property']);
        }
    }
    return $out;
}

/**
 * Lấy số liệu theo trang đích và lưu (thay toàn bộ dữ liệu cũ của website). Trả về null khi xong, hoặc câu lỗi.
 */
function ga_sync(array $site): ?string
{
    $prop = (string) $site['ga_property'];
    if ($prop === '' || !$site['ga_account_id']) {
        return 'Chưa chọn property GA4';
    }
    $body = [
        'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'yesterday', 'name' => 'cur'], ['startDate' => '56daysAgo', 'endDate' => '29daysAgo', 'name' => 'prev']],
        'dimensions' => [['name' => 'landingPage'], ['name' => 'sessionDefaultChannelGroup']],
        'metrics'    => [['name' => 'sessions'], ['name' => 'engagedSessions'], ['name' => 'keyEvents'], ['name' => 'totalRevenue']],
        'limit'      => 100000,
    ];
    [$st, $data] = Gsc::request((int) $site['ga_account_id'], 'POST', ga_base('data') . '/v1beta/' . $prop . ':runReport', $body);
    if ($st !== 200) {
        return short('GA4 từ chối: ' . (string) ($data['error']['message'] ?? ('HTTP ' . $st)), 240);
    }
    $p    = parse_url((string) $site['home_url']);
    $root = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? $site['domain']) . (isset($p['port']) ? ':' . $p['port'] : '');
    $agg  = [];
    foreach ($data['rows'] ?? [] as $r) {
        [$path, $channel] = [(string) ($r['dimensionValues'][0]['value'] ?? ''), (string) ($r['dimensionValues'][1]['value'] ?? '')];
        $range            = (string) ($r['dimensionValues'][2]['value'] ?? 'cur');
        if ($path === '' || $path[0] !== '/') {
            continue; // (not set) và các giá trị không phải đường dẫn
        }
        $m   = array_map(fn($x) => (float) ($x['value'] ?? 0), $r['metricValues'] ?? []);
        $key = $path;
        $agg[$key] ??= ['s' => 0, 's_prev' => 0, 'k' => 0, 'os' => 0, 'os_prev' => 0, 'oe' => 0, 'ok' => 0, 'ok_prev' => 0, 'orev' => 0];
        $org = $channel === 'Organic Search';
        if ($range === 'prev') {
            $agg[$key]['s_prev'] += (int) $m[0];
            if ($org) {
                $agg[$key]['os_prev'] += (int) $m[0];
                $agg[$key]['ok_prev'] += $m[2] ?? 0;
            }
            continue;
        }
        $agg[$key]['s'] += (int) $m[0];
        $agg[$key]['k'] += $m[2] ?? 0;
        if ($org) {
            $agg[$key]['os']   += (int) $m[0];
            $agg[$key]['oe']   += (int) ($m[1] ?? 0);
            $agg[$key]['ok']   += $m[2] ?? 0;
            $agg[$key]['orev'] += $m[3] ?? 0;
        }
    }
    db()->beginTransaction();
    q('DELETE FROM ga_pages WHERE site_id = ?', [$site['id']]);
    foreach ($agg as $path => $a) {
        if ($a['s'] + $a['s_prev'] === 0) {
            continue;
        }
        q('INSERT INTO ga_pages (site_id, page_hash, path, s, s_prev, k, os, os_prev, oe, ok, ok_prev, orev) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$site['id'], sha1(Http::clean($root . $path)), short($path, 690), $a['s'], $a['s_prev'], $a['k'], $a['os'], $a['os_prev'], $a['oe'], $a['ok'], $a['ok_prev'], $a['orev']]);
    }
    q('UPDATE sites SET ga_at = ?, ga_error = NULL WHERE id = ?', [now(), $site['id']]);
    db()->commit();
    return null;
}

/** Số liệu GA4 theo url_hash của website (đã đồng bộ). */
function ga_map(int $siteId): array
{
    static $cache = [];
    if (!isset($cache[$siteId])) {
        $cache[$siteId] = [];
        foreach (rows('SELECT * FROM ga_pages WHERE site_id = ?', [$siteId]) as $r) {
            $cache[$siteId][$r['page_hash']] = $r;
        }
    }
    return $cache[$siteId];
}

/** Tổng của website: phiên tự nhiên, sự kiện chính, doanh thu (28 ngày, 28 ngày trước). */
function ga_totals(int $siteId): array
{
    $r = row('SELECT SUM(os) os, SUM(os_prev) os_prev, SUM(oe) oe, SUM(ok) ok, SUM(ok_prev) ok_prev, SUM(orev) orev, SUM(s) s, SUM(k) k FROM ga_pages WHERE site_id = ?', [$siteId]) ?? [];
    return array_map(fn($v) => (float) $v, $r);
}

/** Trang có traffic tự nhiên nhưng không có sự kiện chính (chỉ khi website có sự kiện chính ở trang khác). */
function gi_conv(int $siteId): array
{
    $tot = ga_totals($siteId);
    if (($tot['ok'] ?? 0) <= 0) {
        return ['items' => [], 'gain' => 0];
    }
    $rate = $tot['ok'] / max(1, $tot['os']); // tỷ lệ chuyển đổi trung bình của website (kênh tự nhiên)
    $out  = [];
    foreach (rows('SELECT g.*, u.id url_id, u.url, u.title FROM ga_pages g LEFT JOIN urls u ON u.site_id = g.site_id AND u.url_hash = g.page_hash WHERE g.site_id = ? AND g.os >= 100 AND g.ok = 0 ORDER BY g.os DESC', [$siteId]) as $r) {
        $out[] = $r + ['lost' => (int) round($r['os'] * $rate)];
    }
    return ['items' => $out, 'gain' => 0];
}

/** Trang chuyển đổi tốt (tỷ lệ ≥ trung bình website) nhưng vị trí trung bình trên Google ngoài top 3: đáng đẩy thứ hạng. */
function gi_convrank(int $siteId): array
{
    $tot = ga_totals($siteId);
    if (($tot['ok'] ?? 0) <= 0) {
        return ['items' => [], 'gain' => 0];
    }
    $rate = $tot['ok'] / max(1, $tot['os']);
    $gsc  = [];
    foreach (gi_pages($siteId) as $p) {
        $gsc[$p['page_hash']] = $p;
    }
    $out = [];
    foreach (rows('SELECT g.*, u.id url_id, u.url, u.title FROM ga_pages g LEFT JOIN urls u ON u.site_id = g.site_id AND u.url_hash = g.page_hash WHERE g.site_id = ? AND g.ok >= 1 AND g.os >= 20', [$siteId]) as $r) {
        $s = $gsc[$r['page_hash']] ?? null;
        if (!$s || $s['position'] === null || (float) $s['position'] <= 3 || (float) $s['position'] > 20 || $r['ok'] / max(1, $r['os']) < $rate) {
            continue;
        }
        $out[] = $r + ['position' => (float) $s['position'], 'impressions' => (int) $s['impressions'], 'clicks' => (int) $s['clicks'], 'page' => $s['page']];
    }
    usort($out, fn($a, $b) => $b['ok'] <=> $a['ok']);
    return ['items' => $out, 'gain' => 0];
}
