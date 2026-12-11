<?php
/**
 * PageSpeed Insights / Core Web Vitals theo trang (v0.20.0). Google đo trên máy chủ của Google (Lighthouse) và trả kèm số liệu
 * người dùng thật Chrome (CrUX) nếu trang đủ lượt truy cập; VPS chỉ gửi yêu cầu và chờ kết quả (10–40 giây mỗi trang).
 *
 * Mỗi website: đo các trang nhiều lượt nhấp nhất (mặc định 30 trang, bản điện thoại), mỗi 7 ngày một lần, qua việc nền "psi".
 * Cần API key miễn phí của PageSpeed Insights API (dán ở Cài đặt, lưu mã hóa). Giới hạn của Google: 25.000 lượt / ngày.
 * Bảng (APP_SCHEMA 20): psi (kết quả mới nhất của mỗi trang), cột sites.psi_at (lần đo gần nhất bắt đầu lúc).
 */
declare(strict_types=1);

/** Ngưỡng Core Web Vitals của Google: [tốt khi ≤, kém khi >]. */
const PS_CWV = ['lcp' => [2500, 4000], 'inp' => [200, 500], 'cls' => [0.1, 0.25]];

function ps_schema(string $pk, string $tail): array
{
    return ["CREATE TABLE IF NOT EXISTS psi (
        id $pk, site_id BIGINT NOT NULL, url_id BIGINT NOT NULL, url VARCHAR(700) NOT NULL, strategy VARCHAR(8) NOT NULL DEFAULT 'mobile', checked_at DATETIME NOT NULL,
        score INT NULL, lcp INT NULL, cls DOUBLE NULL, tbt INT NULL, fcp INT NULL, si INT NULL,
        f_lcp INT NULL, f_inp INT NULL, f_cls DOUBLE NULL, f_cat VARCHAR(12) NOT NULL DEFAULT '', f_scope VARCHAR(8) NOT NULL DEFAULT '',
        opps TEXT, error VARCHAR(190) NOT NULL DEFAULT '')$tail"];
}

function ps_key(): string
{
    $saved = setting('psi_key');
    return $saved !== '' ? secret_open($saved) : (string) cfg('psi_key', '');
}

function ps_enabled(): bool
{
    return ps_key() !== '';
}

function ps_pages(): int
{
    return max(5, min(200, (int) setting('psi_pages', (string) cfg('psi_pages', 30))));
}

function ps_days(): int
{
    return max(1, min(60, (int) setting('psi_days', (string) cfg('psi_days', 7))));
}

/** Trang sẽ đo: trang index được nhiều lượt nhấp, hiển thị nhất; thiếu thì thêm trang chủ và trang có sức mạnh link nội bộ cao. */
function ps_targets(int $siteId): array
{
    $n    = ps_pages();
    $list = rows('SELECT u.id, u.url FROM urls u LEFT JOIN gsc_pages g ON g.site_id = u.site_id AND g.page_hash = u.url_hash
        WHERE u.site_id = ? AND u.indexable = 1 AND u.crawled_at IS NOT NULL
        ORDER BY COALESCE(g.clicks, 0) DESC, COALESCE(g.impressions, 0) DESC, (u.depth = 0) DESC, COALESCE(u.link_score, 0) DESC, u.id LIMIT ' . $n, [$siteId]);
    return $list;
}

/** Đến hạn đo lại (cron gọi). */
function ps_due(array $site): bool
{
    if (!ps_enabled() || !val('SELECT id FROM urls WHERE site_id = ? AND indexable = 1 AND crawled_at IS NOT NULL LIMIT 1', [$site['id']])) {
        return false;
    }
    return !$site['psi_at'] || strtotime($site['psi_at'] . ' UTC') < time() - ps_days() * 86400;
}

/** Bắt đầu một lượt đo cho website (cron hoặc nút "Đo lại ngay"). */
function ps_start(int $siteId): void
{
    q('UPDATE sites SET psi_at = ? WHERE id = ?', [now(), $siteId]);
    Jobs::enqueue($siteId, 'psi');
}

/** Trang tiếp theo cần đo trong lượt này (chưa có kết quả từ lúc bắt đầu lượt). */
function ps_next(array $site): ?array
{
    $since = (string) $site['psi_at'];
    foreach (ps_targets((int) $site['id']) as $t) {
        $at = val("SELECT checked_at FROM psi WHERE site_id = ? AND url_id = ? AND strategy = 'mobile'", [$site['id'], $t['id']]);
        if (!$at || $at < $since) {
            return $t;
        }
    }
    return null;
}

/** Gọi PageSpeed Insights API cho một trang. Trả về dòng kết quả (chưa lưu). */
function ps_fetch(string $url): array
{
    $api = rtrim((string) cfg('psi_api_base', 'https://www.googleapis.com/pagespeedonline/v5'), '/') . '/runPagespeed?'
        . http_build_query(['url' => $url, 'strategy' => 'mobile', 'category' => 'performance', 'locale' => 'vi', 'key' => ps_key()]);
    $res  = Http::get($api, 8_000_000, 90);
    $data = json_decode((string) $res['body'], true);
    $out  = ['error' => ''];
    if ($res['status'] !== 200 || !is_array($data) || empty($data['lighthouseResult'])) {
        $msg          = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
        $out['error'] = short('HTTP ' . $res['status'] . ($msg !== '' ? ': ' . $msg : ($res['error'] ? ' ' . $res['error'] : '')), 180);
        return $out;
    }
    $lh   = $data['lighthouseResult'];
    $a    = $lh['audits'] ?? [];
    $num  = fn(string $k): ?float => isset($a[$k]['numericValue']) ? (float) $a[$k]['numericValue'] : null;
    $out += [
        'score' => isset($lh['categories']['performance']['score']) ? (int) round(100 * (float) $lh['categories']['performance']['score']) : null,
        'lcp'   => ($v = $num('largest-contentful-paint')) !== null ? (int) round($v) : null,
        'cls'   => $num('cumulative-layout-shift'),
        'tbt'   => ($v = $num('total-blocking-time')) !== null ? (int) round($v) : null,
        'fcp'   => ($v = $num('first-contentful-paint')) !== null ? (int) round($v) : null,
        'si'    => ($v = $num('speed-index')) !== null ? (int) round($v) : null,
    ];
    // Số liệu người dùng thật (CrUX): của chính URL, hoặc cả website nếu URL chưa đủ lượt truy cập
    $le    = !empty($data['loadingExperience']['metrics']) ? $data['loadingExperience'] : null;
    $scope = $le ? (!empty($le['origin_fallback']) ? 'origin' : 'url') : '';
    $m     = $le['metrics'] ?? [];
    $out  += [
        'f_lcp'   => isset($m['LARGEST_CONTENTFUL_PAINT_MS']['percentile']) ? (int) $m['LARGEST_CONTENTFUL_PAINT_MS']['percentile'] : null,
        'f_inp'   => isset($m['INTERACTION_TO_NEXT_PAINT']['percentile']) ? (int) $m['INTERACTION_TO_NEXT_PAINT']['percentile'] : null,
        'f_cls'   => isset($m['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile']) ? (float) $m['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile'] / 100 : null,
        'f_cat'   => (string) ($le['overall_category'] ?? ''),
        'f_scope' => $scope,
    ];
    // Việc nên làm: các mục Lighthouse ước tính tiết kiệm thời gian tải, nhiều nhất trước
    $opps = [];
    foreach ($a as $id => $x) {
        $save = (float) ($x['details']['overallSavingsMs'] ?? 0);
        if ($save >= 100 && isset($x['score']) && (float) $x['score'] < 0.9) {
            $opps[] = [$id, (string) ($x['title'] ?? $id), (int) round($save)];
        }
    }
    usort($opps, fn($p, $q) => $q[2] <=> $p[2]);
    $out['opps'] = json_encode(array_slice($opps, 0, 6), JSON_UNESCAPED_UNICODE);
    return $out;
}

function ps_save(int $siteId, array $t, array $r): void
{
    q("DELETE FROM psi WHERE site_id = ? AND url_id = ? AND strategy = 'mobile'", [$siteId, $t['id']]);
    q('INSERT INTO psi (site_id, url_id, url, strategy, checked_at, score, lcp, cls, tbt, fcp, si, f_lcp, f_inp, f_cls, f_cat, f_scope, opps, error) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
        $siteId, $t['id'], short((string) $t['url'], 690), 'mobile', now(), $r['score'] ?? null, $r['lcp'] ?? null, $r['cls'] ?? null, $r['tbt'] ?? null, $r['fcp'] ?? null, $r['si'] ?? null,
        $r['f_lcp'] ?? null, $r['f_inp'] ?? null, $r['f_cls'] ?? null, $r['f_cat'] ?? '', $r['f_scope'] ?? '', $r['opps'] ?? null, $r['error'] ?? '',
    ]);
}

/** Mức của một chỉ số: good / needs / poor, hoặc '' khi không có số. */
function ps_level(string $metric, int|float|null $v): string
{
    if ($v === null) {
        return '';
    }
    [$good, $poor] = PS_CWV[$metric];
    return $v <= $good ? 'good' : ($v > $poor ? 'poor' : 'needs');
}

/** Đánh giá Core Web Vitals người dùng thật của một kết quả: poor / needs / good / '' (không có số liệu của chính URL). */
function ps_field_level(array $r): string
{
    if (($r['f_scope'] ?? '') !== 'url') {
        return '';
    }
    $lv = [ps_level('lcp', $r['f_lcp']), ps_level('inp', $r['f_inp']), ps_level('cls', $r['f_cls'] === null ? null : (float) $r['f_cls'])];
    return in_array('poor', $lv, true) ? 'poor' : (in_array('needs', $lv, true) ? 'needs' : (array_filter($lv) ? 'good' : ''));
}

function ps_ms(?int $ms): string
{
    return $ms === null ? '–' : ($ms >= 1000 ? number_format($ms / 1000, 1, ',', '.') . ' s' : $ms . ' ms');
}

function ps_cls(int|float|null $v): string
{
    return $v === null ? '–' : number_format((float) $v, 2, ',', '.');
}

/** Kết quả đo mới nhất của website, kèm lượt nhấp 28 ngày. */
function ps_results(int $siteId): array
{
    return rows("SELECT p.*, COALESCE(g.clicks, 0) clicks, COALESCE(g.impressions, 0) impressions, u.title FROM psi p JOIN urls u ON u.id = p.url_id
        LEFT JOIN gsc_pages g ON g.site_id = u.site_id AND g.page_hash = u.url_hash WHERE p.site_id = ? AND p.strategy = 'mobile' ORDER BY COALESCE(g.clicks, 0) DESC, p.id", [$siteId]);
}
