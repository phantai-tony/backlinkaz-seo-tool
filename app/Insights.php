<?php
/**
 * Phân tích số liệu Search Console + dữ liệu quét thành danh sách việc cần làm cho từng trang (app/views_insights.php hiển thị).
 * Mọi hàm gi_* đọc số liệu đã lưu (app/GscData.php), không gọi Google.
 */
declare(strict_types=1);

/**
 * Các nhóm phân tích: khóa => [tên, ý nghĩa, cách xử lý, nhóm hiển thị].
 * Nhóm: perf (hiệu suất), content (nội dung), tech (index / kỹ thuật), site (cả website).
 */
const GI_CATS = [
    'decay'    => ['Trang đang tụt traffic', 'Lượt nhấp 28 ngày gần nhất giảm mạnh so với 28 ngày trước đó (hoặc 90 ngày so với 90 ngày trước).', 'Mở trang, so với các bài đang đứng trên Google cho từ khóa chính: cập nhật số liệu, bổ sung ý còn thiếu, làm mới ngày đăng, kiểm tra trang có bị lỗi hay đổi URL không.', 'perf'],
    'ctr'      => ['CTR thấp so với vị trí', 'Trang đứng top 10 nhưng tỷ lệ nhấp chưa bằng một nửa mức thường gặp ở vị trí đó.', 'Viết lại title và meta description: đưa từ khóa chính lên đầu, nêu lợi ích cụ thể, số liệu, năm; tránh title bị Google cắt (quá 60 ký tự).', 'perf'],
    'near'     => ['Từ khóa sắp lên trang 1', 'Từ khóa ở vị trí 8–20 có nhiều lượt hiển thị: chỉ cần tăng vài bậc là có thêm nhiều lượt nhấp.', 'Bổ sung một đoạn trả lời đúng ý từ khóa, đưa từ khóa vào H2, thêm link nội bộ từ các bài liên quan trỏ về trang này.', 'perf'],
    'gap'      => ['Từ khóa chưa có trong nội dung', 'Google đang hiển thị trang cho từ khóa này nhưng nội dung (hoặc title / H1) chưa nhắc tới.', 'Thêm từ khóa vào title hoặc H1 nếu là ý chính của trang; viết thêm một đoạn có từ khóa nếu đúng nội dung người tìm cần.', 'content'],
    'zero'     => ['Trang không có lượt hiển thị 90 ngày', 'Trang index được nhưng 90 ngày qua không xuất hiện trên Google lần nào.', 'Gộp vào bài mạnh hơn cùng chủ đề (đặt chuyển hướng 301), viết lại cho đầy đủ, hoặc noindex nếu trang không cần lên Google.', 'content'],
    'cannibal' => ['Ăn thịt từ khóa', 'Nhiều trang của website cùng được Google hiển thị cho một từ khóa, chia nhau lượt hiển thị.', 'Chọn một trang chính cho từ khóa; gộp nội dung trang phụ vào trang chính (chuyển hướng 301) hoặc đổi trọng tâm trang phụ sang từ khóa khác, và trỏ link nội bộ về trang chính.', 'content'],
    'links'    => ['Trang tiềm năng thiếu link nội bộ', 'Trang có nhiều lượt hiển thị nhưng rất ít trang khác trên website trỏ link tới.', 'Đặt link từ các bài gợi ý (đã có nhắc tới từ khóa của trang) về trang này, anchor là từ khóa chính.', 'content'],
    'noindex'  => ['Google chưa index', 'Theo URL Inspection, Google chưa index trang (gom theo lý do), hoặc chọn canonical khác với canonical khai báo.', 'Xử lý theo từng lý do bên dưới, rồi yêu cầu index lại ở mục Nạp index.', 'tech'],
    'schema'   => ['Lỗi dữ liệu có cấu trúc', 'Google đọc được schema của trang nhưng có lỗi hoặc cảnh báo, nên trang có thể mất kết quả nhiều định dạng (sao đánh giá, FAQ…).', 'Sửa theo từng thông báo bên dưới, kiểm tra lại bằng Rich Results Test của Google.', 'tech'],
    'device'   => ['Chênh lệch mobile / desktop', 'Trên điện thoại trang đứng thấp hơn máy tính từ 3 bậc trở lên.', 'Kiểm tra trang trên điện thoại: tốc độ, nội dung bị ẩn, quảng cáo che nội dung, chữ quá nhỏ.', 'tech'],
    'media'    => ['Discover, News, Hình ảnh', 'Trang có lượt hiển thị trên Google Discover, Google News hoặc tìm kiếm hình ảnh.', 'Giữ ảnh lớn (rộng từ 1200px) cho Discover; ảnh mang traffic cần có alt mô tả đúng nội dung.', 'site'],
    'speed'    => ['Bài mới bao lâu có traffic', 'Số ngày từ lúc tool thấy bài tới lượt hiển thị và lượt nhấp đầu tiên trên Google (trong 180 ngày).', 'Bài lâu có lượt hiển thị: gửi lại sitemap, thêm link nội bộ từ trang chủ / chuyên mục, yêu cầu index.', 'site'],
    'conv'     => ['Có traffic nhưng không chuyển đổi', 'Theo Google Analytics 4: trang đích có từ 100 phiên tự nhiên / 28 ngày nhưng không có sự kiện chính nào, trong khi website có chuyển đổi ở trang khác.', 'Thêm lời kêu gọi hành động rõ ràng (gọi điện, Zalo, form báo giá) ở đầu và cuối bài, link sang trang dịch vụ / sản phẩm liên quan; kiểm tra nút gọi, form có ghi nhận sự kiện trong GA4 không.', 'perf'],
    'convrank' => ['Trang ra chuyển đổi chưa lên top 3', 'Theo Google Analytics 4: trang có tỷ lệ chuyển đổi từ tìm kiếm tự nhiên bằng hoặc cao hơn trung bình website, nhưng vị trí trung bình trên Google ở 4–20.', 'Ưu tiên đẩy thứ hạng: bổ sung nội dung theo từ khóa chính, thêm link nội bộ từ trang mạnh, cập nhật title; mỗi bậc tăng mang thêm khách thật.', 'perf'],
    'changes'  => ['Trước / sau khi sửa bài', 'Lần quét phát hiện title, H1, mô tả hoặc nội dung đã đổi; so lượt nhấp và vị trí 28 ngày trước và sau ngày đổi.', 'Thay đổi làm tụt: cân nhắc khôi phục bản cũ. Thay đổi làm tăng: áp dụng cách làm tương tự cho các bài khác.', 'site'],
];

const GI_GROUPS = ['perf' => 'Hiệu suất', 'content' => 'Nội dung', 'tech' => 'Index & kỹ thuật', 'site' => 'Toàn website'];

/** Tỷ lệ nhấp thường gặp theo vị trí trung bình (ước lượng chung cho kết quả tự nhiên). */
function gi_ctr_expected(?float $pos): float
{
    if ($pos === null || $pos <= 0) {
        return 0.0;
    }
    $t = [1 => 0.28, 2 => 0.16, 3 => 0.11, 4 => 0.08, 5 => 0.065, 6 => 0.05, 7 => 0.04, 8 => 0.032, 9 => 0.027, 10 => 0.023];
    $p = (int) round($pos);
    return $t[$p] ?? ($p <= 15 ? 0.012 : ($p <= 20 ? 0.008 : 0.003));
}

/** Ngày cuối có số liệu và các khoảng 28 ngày của website (theo gsc_days). */
function gi_window(int $siteId): ?array
{
    $last = (string) val('SELECT MAX(day) FROM gsc_days WHERE site_id = ?', [$siteId]);
    if ($last === '') {
        return null;
    }
    $t = strtotime($last . ' UTC');
    $d = fn(int $n) => gmdate('Y-m-d', $t - $n * 86400);
    return ['last' => $last, 'cur' => [$d(27), $last], 'prev' => [$d(55), $d(28)]];
}

/** Tổng của website: lượt nhấp, hiển thị, CTR, vị trí trung bình (có trọng số) cho 28 ngày và 28 ngày trước. */
function gi_site_kpis(int $siteId): ?array
{
    $w = gi_window($siteId);
    if (!$w) {
        return null;
    }
    $sum = function (array $r) use ($siteId) {
        $x = row('SELECT SUM(clicks) c, SUM(impressions) i, SUM(position * impressions) pw FROM gsc_days WHERE site_id = ? AND day BETWEEN ? AND ?', [$siteId, $r[0], $r[1]]);
        $c = (int) $x['c'];
        $i = (int) $x['i'];
        return ['clicks' => $c, 'impressions' => $i, 'ctr' => $i ? $c / $i : 0, 'position' => $i ? (float) $x['pw'] / $i : null];
    };
    return ['cur' => $sum($w['cur']), 'prev' => $sum($w['prev']), 'window' => $w];
}

/** Số liệu từng ngày của website (16 tháng). */
function gi_site_days(int $siteId): array
{
    return rows('SELECT day, clicks, impressions, position FROM gsc_days WHERE site_id = ? ORDER BY day', [$siteId]);
}

/** Các trang có số liệu, kèm dữ liệu quét (nếu trang đã quét). */
function gi_pages(int $siteId): array
{
    static $cache = [];
    if (!isset($cache[$siteId])) {
        $cache[$siteId] = rows('SELECT g.*, u.id url_id, u.title, u.h1, u.description, u.words, u.inlinks, u.indexable, u.in_sitemap, u.gsc_verdict, u.gsc_coverage, u.images, u.images_no_alt, u.first_seen
            FROM gsc_pages g LEFT JOIN urls u ON u.site_id = g.site_id AND u.url_hash = g.page_hash WHERE g.site_id = ?', [$siteId]);
    }
    return $cache[$siteId];
}

/** Từ khóa × trang 28 ngày. */
function gi_queries(int $siteId): array
{
    static $cache = [];
    if (!isset($cache[$siteId])) {
        $cache[$siteId] = rows("SELECT keyword, page, clicks, impressions, ctr, position FROM keywords WHERE site_id = ? AND source = 'gsc'", [$siteId]);
    }
    return $cache[$siteId];
}

function gi_pct(int|float $now, int|float $before): ?float
{
    return $before > 0 ? ($now - $before) / $before * 100 : null;
}

/* ---------- Từng nhóm: mỗi hàm trả về ['items' => [...], 'gain' => lượt nhấp có thể thêm / đã mất mỗi tháng] ---------- */

function gi_decay(int $siteId): array
{
    $out = [];
    foreach (gi_pages($siteId) as $p) {
        $d28 = $p['clicks_prev'] >= 10 && $p['clicks'] <= 0.7 * $p['clicks_prev'];
        $d90 = $p['clicks_90p'] >= 30 && $p['clicks_90'] <= 0.7 * $p['clicks_90p'];
        $di  = $p['impr_prev'] >= 300 && $p['impressions'] <= 0.6 * $p['impr_prev'];
        if (!$d28 && !$d90 && !$di) {
            continue;
        }
        $loss  = max($p['clicks_prev'] - $p['clicks'], (int) round(($p['clicks_90p'] - $p['clicks_90']) / 3), 0);
        $out[] = $p + ['loss' => $loss, 'why' => $d28 ? '28 ngày' : ($d90 ? '90 ngày' : 'lượt hiển thị')];
    }
    usort($out, fn($a, $b) => [$b['loss'], $b['impr_prev']] <=> [$a['loss'], $a['impr_prev']]);
    return ['items' => $out, 'gain' => array_sum(array_column($out, 'loss'))];
}

function gi_ctr(int $siteId): array
{
    $out = [];
    foreach (gi_pages($siteId) as $p) {
        if ($p['impressions'] < 300 || $p['position'] === null || $p['position'] > 10) {
            continue;
        }
        $exp = gi_ctr_expected((float) $p['position']);
        if ($p['ctr'] < 0.5 * $exp) {
            $out[] = $p + ['expected' => $exp, 'gain' => (int) round($p['impressions'] * (0.8 * $exp - $p['ctr']))];
        }
    }
    usort($out, fn($a, $b) => $b['gain'] <=> $a['gain']);
    return ['items' => $out, 'gain' => array_sum(array_column($out, 'gain'))];
}

function gi_near(int $siteId): array
{
    $out = [];
    foreach (gi_queries($siteId) as $q) {
        if ($q['position'] === null || $q['position'] <= 7.5 || $q['position'] > 20 || $q['impressions'] < 30) {
            continue;
        }
        $out[] = $q + ['gain' => max(0, (int) round($q['impressions'] * (gi_ctr_expected(3) - (float) $q['ctr'])))];
    }
    usort($out, fn($a, $b) => $b['gain'] <=> $a['gain']);
    return ['items' => array_slice($out, 0, 500), 'gain' => array_sum(array_column($out, 'gain')), 'total' => count($out)];
}

/** Từ khóa (tối đa 5 từ khóa nhiều lượt hiển thị nhất của mỗi trang) chưa có trong nội dung / title / H1. */
function gi_gap(int $siteId, ?int $urlId = null): array
{
    $byPage = [];
    foreach (gi_queries($siteId) as $q) {
        if ($q['impressions'] >= 20) {
            $byPage[gd_hash((string) $q['page'])][] = $q;
        }
    }
    $out = [];
    // Đọc nội dung theo từng nhóm 200 trang (nội dung mỗi trang tới 20.000 ký tự, không giữ cả website trong bộ nhớ)
    foreach (array_chunk(array_keys($byPage), 200) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        foreach (rows("SELECT id, url, url_hash, title, h1, body_fold FROM urls WHERE site_id = ? AND body_fold IS NOT NULL AND url_hash IN ($in)" . ($urlId ? ' AND id = ' . (int) $urlId : ''), array_merge([$siteId], $chunk)) as $u) {
            gi_gap_page($u, $byPage[$u['url_hash']], $out);
        }
    }
    usort($out, fn($a, $b) => $b['impressions'] <=> $a['impressions']);
    return ['items' => $out, 'gain' => 0, 'pages' => count(array_unique(array_column($out, 'url_id')))];
}

/** Đối chiếu từ khóa của một trang với title / H1 / nội dung; thêm các từ khóa thiếu vào $out. */
function gi_gap_page(array $u, array $qs, array &$out): void
{
    usort($qs, fn($a, $b) => $b['impressions'] <=> $a['impressions']);
    $head = ' ' . gd_fold($u['title'] . ' ' . $u['h1']) . ' ';
    $body = ' ' . $u['body_fold'] . ' ';
    foreach (array_slice($qs, 0, 5) as $i => $q) {
        $f = gd_fold((string) $q['keyword']);
        if ($f === '' || mb_strlen($f) < 3) {
            continue;
        }
        $inHead = str_contains($head, ' ' . $f . ' ');
        $inBody = str_contains($body, ' ' . $f . ' ');
        $words  = array_filter(explode(' ', $f), fn($w) => mb_strlen($w) > 1);
        $miss   = array_values(array_filter($words, fn($w) => !str_contains($body, ' ' . $w . ' ') && !str_contains($head, ' ' . $w . ' ')));
        if ($miss) {
            $kind = 'missing';
        } elseif (!$inHead && !$inBody) {
            $kind = 'scattered';
        } elseif (!$inHead && $i === 0) {
            $kind = 'head';
        } else {
            continue;
        }
        $out[] = $q + ['url_id' => (int) $u['id'], 'url' => $u['url'], 'title' => $u['title'], 'kind' => $kind, 'miss' => $miss];
    }
}

function gi_zero(int $siteId): array
{
    if (!gi_window($siteId)) {
        return ['items' => [], 'gain' => 0];
    }
    $items = rows("SELECT u.id url_id, u.url, u.title, u.words, u.inlinks, u.in_sitemap, u.gsc_verdict, u.gsc_coverage, u.first_seen
        FROM urls u LEFT JOIN gsc_pages g ON g.site_id = u.site_id AND g.page_hash = u.url_hash
        WHERE u.site_id = ? AND u.crawled_at IS NOT NULL AND u.indexable = 1 AND u.http_status = 200 AND (g.impr_90 IS NULL OR g.impr_90 = 0) AND (g.impressions IS NULL OR g.impressions = 0)
          AND (u.first_seen IS NULL OR u.first_seen < ?) ORDER BY u.inlinks, u.words LIMIT 2000", [$siteId, gmdate('Y-m-d H:i:s', time() - 60 * 86400)]);
    return ['items' => $items, 'gain' => 0];
}

function gi_noindex(int $siteId): array
{
    $groups = [];
    foreach (rows("SELECT id url_id, url, title, gsc_coverage, gsc_last_crawl, inlinks, in_sitemap, indexable, crawled_at FROM urls WHERE site_id = ? AND gsc_checked_at IS NOT NULL AND gsc_verdict <> 'PASS' AND indexable = 1 ORDER BY inlinks DESC", [$siteId]) as $u) {
        [$title, $advice] = gsc_explain((string) $u['gsc_coverage'], $u);
        $groups[$title]['advice']  = $advice;
        $groups[$title]['stale']   = $title === 'Đã gỡ noindex, Google chưa thu thập lại';
        $groups[$title]['items'][] = $u;
    }
    // Trang đã gỡ noindex đứng đầu: sửa xong rồi, chỉ cần báo Google; còn lại xếp theo số trang
    uasort($groups, fn($a, $b) => [$b['stale'], count($b['items'])] <=> [$a['stale'], count($a['items'])]);
    $canon = [];
    foreach (rows("SELECT id url_id, url, title, canonical, gsc_canonical FROM urls WHERE site_id = ? AND gsc_canonical <> '' AND gsc_checked_at IS NOT NULL", [$siteId]) as $u) {
        $mine = Http::clean($u['canonical'] !== '' ? $u['canonical'] : $u['url']);
        if (Http::clean((string) $u['gsc_canonical']) !== $mine) {
            $canon[] = $u;
        }
    }
    $n = array_sum(array_map(fn($g) => count($g['items']), $groups)) + count($canon);
    return ['items' => $groups, 'canon' => $canon, 'gain' => 0, 'count' => $n];
}

function gi_schema(int $siteId): array
{
    $out = [];
    foreach (rows("SELECT id url_id, url, title, schema_types, gsc_rich, gsc_rich_verdict FROM urls WHERE site_id = ? AND gsc_rich IS NOT NULL", [$siteId]) as $u) {
        $items  = json_decode((string) $u['gsc_rich'], true) ?: [];
        $issues = [];
        foreach ($items as [$type, $list]) {
            foreach ($list as [$sev, $msg]) {
                $issues[] = [$type, $sev, $msg];
            }
        }
        if ($issues || in_array($u['gsc_rich_verdict'], ['FAIL', 'PARTIAL'], true)) {
            $out[] = $u + ['types' => array_column($items, 0), 'issues' => $issues];
        }
    }
    usort($out, fn($a, $b) => count($b['issues']) <=> count($a['issues']));
    return ['items' => $out, 'gain' => 0];
}

/** Thiết bị của một trang hoặc cả website: [thiết bị => [clicks, impressions, position]]. */
function gi_dims(int $siteId, string $dim, string $pageHash = ''): array
{
    $out = [];
    foreach (rows('SELECT val, clicks, impressions, position FROM gsc_dims WHERE site_id = ? AND dim = ? AND page_hash = ? ORDER BY impressions DESC', [$siteId, $dim, $pageHash]) as $r) {
        $out[$r['val']] = $r;
    }
    return $out;
}

function gi_device(int $siteId): array
{
    $by = [];
    foreach (rows("SELECT page_hash, val, clicks, impressions, position FROM gsc_dims WHERE site_id = ? AND dim = 'device' AND page_hash <> ''", [$siteId]) as $r) {
        $by[$r['page_hash']][$r['val']] = $r;
    }
    $pages = [];
    foreach (gi_pages($siteId) as $p) {
        $pages[$p['page_hash']] = $p;
    }
    $out = [];
    foreach ($by as $h => $d) {
        $m = $d['mobile'] ?? null;
        $c = $d['desktop'] ?? null;
        if (!$m || !$c || $m['impressions'] < 50 || $c['impressions'] < 50 || $m['position'] === null || $c['position'] === null) {
            continue;
        }
        if ((float) $m['position'] - (float) $c['position'] >= 3) {
            $out[] = ($pages[$h] ?? ['page' => '', 'url_id' => null, 'title' => '']) + ['m' => $m, 'd' => $c, 'diff' => (float) $m['position'] - (float) $c['position']];
        }
    }
    usort($out, fn($a, $b) => $b['m']['impressions'] <=> $a['m']['impressions']);
    return ['items' => $out, 'gain' => 0];
}

function gi_cannibal(int $siteId): array
{
    $by = [];
    foreach (gi_queries($siteId) as $q) {
        $by[mb_strtolower((string) $q['keyword'])][] = $q;
    }
    $out = [];
    foreach ($by as $kw => $list) {
        if (count($list) < 2) {
            continue;
        }
        $total = array_sum(array_column($list, 'impressions'));
        $big   = array_values(array_filter($list, fn($q) => $q['impressions'] >= 10 && $q['impressions'] >= 0.1 * $total));
        if ($total < 50 || count($big) < 2) {
            continue;
        }
        usort($big, fn($a, $b) => $b['impressions'] <=> $a['impressions']);
        $out[] = ['keyword' => $list[0]['keyword'], 'total' => $total, 'clicks' => array_sum(array_column($list, 'clicks')), 'pages' => $big];
    }
    usort($out, fn($a, $b) => $b['total'] <=> $a['total']);
    return ['items' => $out, 'gain' => 0];
}

/** Gợi ý trang nguồn cho một trang đích: trang khác có nhắc tới từ khóa chính nhưng chưa trỏ link về. */
function gi_link_sources(int $siteId, int $targetId, string $keyword, int $limit = 5): array
{
    $f = gd_fold($keyword);
    if (mb_strlen($f) < 4) {
        return [];
    }
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], ' ' . $f . ' ') . '%';
    return rows("SELECT u.id, u.url, u.title, COALESCE(g.clicks, 0) clicks FROM urls u LEFT JOIN gsc_pages g ON g.site_id = u.site_id AND g.page_hash = u.url_hash
        WHERE u.site_id = ? AND u.id <> ? AND u.indexable = 1 AND " . (db_driver(db()) === 'mysql' ? "CONCAT(' ', u.body_fold, ' ')" : "(' ' || u.body_fold || ' ')") . " LIKE ? ESCAPE '!'
          AND NOT EXISTS (SELECT 1 FROM url_links l WHERE l.site_id = u.site_id AND l.from_id = u.id AND l.to_id = ?)
        ORDER BY clicks DESC, u.inlinks DESC LIMIT " . $limit, [$siteId, $targetId, $like, $targetId]);
}

/** Từ khóa chính (nhiều lượt hiển thị nhất) của mỗi trang: [page_hash => keyword]. */
function gi_top_queries(int $siteId): array
{
    $top = [];
    foreach (gi_queries($siteId) as $q) {
        $h = gd_hash((string) $q['page']);
        if (!isset($top[$h]) || $q['impressions'] > $top[$h]['impressions']) {
            $top[$h] = $q;
        }
    }
    return array_map(fn($q) => $q['keyword'], $top);
}

function gi_links(int $siteId, int $limitTargets = 40, bool $countOnly = false): array
{
    $pages = array_values(array_filter(gi_pages($siteId), fn($p) => $p['url_id'] && (int) $p['indexable'] === 1 && $p['impressions'] >= 100 && (int) $p['inlinks'] <= 3));
    usort($pages, fn($a, $b) => $b['impressions'] <=> $a['impressions']);
    if ($countOnly) {
        return ['items' => [], 'gain' => 0, 'total' => count($pages)];
    }
    $top = gi_top_queries($siteId);
    $out = [];
    foreach (array_slice($pages, 0, $limitTargets) as $p) {
        $kw    = $top[$p['page_hash']] ?? '';
        $out[] = $p + ['keyword' => $kw, 'sources' => $kw !== '' ? gi_link_sources($siteId, (int) $p['url_id'], $kw, 3) : []];
    }
    return ['items' => $out, 'gain' => 0, 'total' => count($pages)];
}

function gi_media(int $siteId): array
{
    $out = array_values(array_filter(gi_pages($siteId), fn($p) => $p['disc_impr'] > 0 || $p['news_impr'] > 0 || $p['img_impr'] > 0));
    usort($out, fn($a, $b) => ($b['disc_clicks'] + $b['news_clicks'] + $b['img_clicks']) <=> ($a['disc_clicks'] + $a['news_clicks'] + $a['img_clicks']));
    return ['items' => $out, 'gain' => 0];
}

function gi_speed(int $siteId): array
{
    $out  = [];
    $days = [];
    foreach (gi_pages($siteId) as $p) {
        if (!$p['first_day']) {
            continue;
        }
        $seen = $p['first_seen'] ? substr((string) $p['first_seen'], 0, 10) : null;
        $toImpr  = $seen ? (int) round((strtotime($p['first_day']) - strtotime($seen)) / 86400) : null;
        $toClick = $p['first_click_day'] ? (int) round((strtotime($p['first_click_day']) - strtotime($p['first_day'])) / 86400) : null;
        if ($toImpr !== null && $toImpr >= 0) {
            $days[] = $toImpr;
        }
        $out[] = $p + ['seen' => $seen, 'to_impr' => $toImpr !== null && $toImpr >= 0 ? $toImpr : null, 'to_click' => $toClick];
    }
    usort($out, fn($a, $b) => strcmp((string) $b['first_day'], (string) $a['first_day']));
    sort($days);
    return ['items' => $out, 'gain' => 0, 'median' => $days ? $days[intdiv(count($days), 2)] : null];
}

/** Số liệu trung bình mỗi ngày của một trang trong [từ, đến]: [clicks/ngày, hiển thị/ngày, vị trí, số ngày]. */
function gi_page_avg(int $siteId, string $hash, string $from, string $to): array
{
    $x    = row('SELECT SUM(clicks) c, SUM(impressions) i, SUM(position * impressions) pw FROM gsc_page_days WHERE site_id = ? AND page_hash = ? AND day BETWEEN ? AND ?', [$siteId, $hash, $from, $to]);
    $days = max(1, (int) round((strtotime($to) - strtotime($from)) / 86400) + 1);
    return [(int) $x['c'] / $days, (int) $x['i'] / $days, (int) $x['i'] ? (float) $x['pw'] / (int) $x['i'] : null, $days];
}

function gi_changes(int $siteId, ?int $urlId = null): array
{
    $last = (string) val('SELECT MAX(day) FROM gsc_page_days WHERE site_id = ?', [$siteId]);
    $out  = [];
    $seen = [];
    $rows = rows('SELECT c.*, u.url, u.url_hash, u.title cur_title FROM url_changes c JOIN urls u ON u.id = c.url_id WHERE c.site_id = ? AND c.changed_at >= ?' . ($urlId ? ' AND c.url_id = ' . (int) $urlId : '') . ' ORDER BY c.id DESC LIMIT 500',
        [$siteId, gmdate('Y-m-d H:i:s', time() - 180 * 86400)]);
    foreach ($rows as $c) {
        $day = substr((string) $c['changed_at'], 0, 10);
        $key = $c['url_id'] . '|' . $day;
        if (isset($seen[$key])) {
            $out[$seen[$key]]['what'][] = [$c['what'], $c['old_val'], $c['new_val']];
            continue;
        }
        $t      = strtotime($day . ' UTC');
        $before = gi_page_avg($siteId, $c['url_hash'], gmdate('Y-m-d', $t - 28 * 86400), gmdate('Y-m-d', $t - 86400));
        $after  = $last !== '' && $last > $day ? gi_page_avg($siteId, $c['url_hash'], gmdate('Y-m-d', $t + 86400), min($last, gmdate('Y-m-d', $t + 28 * 86400))) : null;
        $seen[$key] = count($out);
        $out[]      = ['url_id' => (int) $c['url_id'], 'url' => $c['url'], 'title' => $c['cur_title'], 'day' => $day, 'what' => [[$c['what'], $c['old_val'], $c['new_val']]],
            'before' => $before, 'after' => $after !== null && $after[3] >= 7 ? $after : null, 'after_days' => $after[3] ?? 0];
    }
    return ['items' => $out, 'gain' => 0];
}

/** Google báo noindex và thu thập lần cuối trước lần công cụ đọc thấy trang index được (hoặc không rõ lúc nào): đã gỡ, chỉ chờ Google quay lại. */
function gsc_noindex_stale(array $u): bool
{
    return empty($u['gsc_last_crawl']) || (string) $u['gsc_last_crawl'] < (string) $u['crawled_at'];
}

/** Đếm nhanh mọi nhóm cho trang tổng quan: [khóa => [số mục, lượt nhấp có thể thêm]]. */
function gi_summary(int $siteId): array
{
    $out = [];
    foreach (array_keys(GI_CATS) as $k) {
        $r       = $k === 'links' ? gi_links($siteId, 0, true) : ('gi_' . $k)($siteId);
        $n       = $r['count'] ?? ($k === 'gap' ? $r['pages'] : ($r['total'] ?? count($r['items'])));
        $out[$k] = [(int) $n, (int) $r['gain'], !empty($r['empty'])];
    }
    return $out;
}

/* ---------- Việc nên làm trước (v0.17.1) ---------- */

/** Hệ số theo mức lỗi và nguồn quy tắc: lỗi theo tài liệu Google nặng hơn lỗi theo thực hành ngành cùng mức. */
const GP_FACTOR = [3 => ['google' => 1.0, 'practice' => 1.0], 2 => ['google' => 0.6, 'practice' => 0.4], 1 => ['google' => 0.25, 'practice' => 0.1]];

/**
 * Gộp lỗi kỹ thuật chưa xử lý và cơ hội từ Search Console theo từng trang, xếp theo mức ảnh hưởng tới traffic.
 * Điểm ưu tiên = (lượt nhấp 28 ngày + lượt hiển thị 28 ngày / 100 + 0,1) × hệ số lỗi nặng nhất của trang
 *              + lượt nhấp có thể lấy lại / có thêm từ các cơ hội (tụt traffic, CTR thấp, từ khóa sắp lên trang 1).
 * Trả về danh sách trang: url, url_id, title, clicks, impressions, position, issues[], opps[], gain, score.
 */
function gi_todo(int $siteId): array
{
    static $cache = [];
    if (isset($cache[$siteId])) {
        return $cache[$siteId];
    }
    $cat     = Checks::catalog();
    $traffic = [];
    foreach (gi_pages($siteId) as $g) {
        $traffic[$g['page_hash']] = $g;
    }
    $pages = [];
    $add   = function (string $hash, string $url, ?int $urlId, ?string $title) use (&$pages, $traffic): void {
        if (!isset($pages[$hash])) {
            $t            = $traffic[$hash] ?? null;
            $pages[$hash] = ['hash' => $hash, 'url' => $url, 'url_id' => $urlId, 'title' => $title, 'clicks' => (int) ($t['clicks'] ?? 0), 'impressions' => (int) ($t['impressions'] ?? 0),
                'position' => isset($t['position']) ? (float) $t['position'] : null, 'clicks_prev' => (int) ($t['clicks_prev'] ?? 0), 'issues' => [], 'opps' => [], 'top' => 0.0, 'gain' => 0];
        }
        if ($urlId && !$pages[$hash]['url_id']) {
            $pages[$hash]['url_id'] = $urlId;
        }
        if (($pages[$hash]['title'] ?? '') === '' && $title) {
            $pages[$hash]['title'] = $title;
        }
    };
    $prevKeys = Scans::previousKeys($siteId);
    foreach (Marks::issues($siteId) as $i) {
        if (!in_array($i['status'], ['open', 'doing', 'redo'], true)) {
            continue;
        }
        $hash = sha1(Http::clean((string) $i['url']));
        $add($hash, (string) $i['url'], (int) $i['url_id'], (string) $i['title']);
        $sev                     = (int) $i['severity'];
        $f                       = GP_FACTOR[$sev][$cat[$i['code']][1] ?? 'practice'] ?? 0.1;
        $pages[$hash]['issues'][] = ['code' => $i['code'], 'sev' => $sev, 'detail' => (string) $i['detail'], 'status' => $i['status'], 'f' => $f,
            'new' => $prevKeys !== null && !isset($prevKeys[$i['url'] . "\t" . $i['code']])];
        $pages[$hash]['top']      = max($pages[$hash]['top'], $f);
    }
    if ($traffic) {
        foreach (gi_decay($siteId)['items'] as $p) {
            $add($p['page_hash'], $p['page'], $p['url_id'] ? (int) $p['url_id'] : null, $p['title']);
            $pages[$p['page_hash']]['opps'][] = ['k' => 'decay', 'gain' => (int) $p['loss'], 'label' => 'Tụt traffic' . ($p['loss'] ? ' (mất ~' . lc_n((int) $p['loss']) . ' nhấp)' : '')];
            $pages[$p['page_hash']]['gain'] += (int) $p['loss'];
        }
        foreach (gi_ctr($siteId)['items'] as $p) {
            $add($p['page_hash'], $p['page'], $p['url_id'] ? (int) $p['url_id'] : null, $p['title']);
            $pages[$p['page_hash']]['opps'][] = ['k' => 'ctr', 'gain' => (int) $p['gain'], 'label' => 'CTR thấp (+~' . lc_n((int) $p['gain']) . ' nhấp)'];
            $pages[$p['page_hash']]['gain'] += (int) $p['gain'];
        }
        $near = [];
        foreach (gi_near($siteId)['items'] as $q) {
            $h          = gd_hash((string) $q['page']);
            $near[$h] ??= ['page' => (string) $q['page'], 'n' => 0, 'gain' => 0];
            $near[$h]['n']++;
            $near[$h]['gain'] += (int) $q['gain'];
        }
        foreach ($near as $h => $x) {
            $add($h, $x['page'], null, null);
            $pages[$h]['opps'][] = ['k' => 'near', 'gain' => $x['gain'], 'label' => $x['n'] . ' từ khóa sắp lên trang 1 (+~' . lc_n($x['gain']) . ' nhấp)'];
            $pages[$h]['gain']  += $x['gain'];
        }
        foreach (array_slice(gi_cannibal($siteId)['items'], 0, 200) as $c) {
            foreach ($c['pages'] as $q) {
                $h = gd_hash((string) $q['page']);
                $add($h, (string) $q['page'], null, null);
                $pages[$h]['opps'][] = ['k' => 'cannibal', 'gain' => 0, 'label' => 'Ăn thịt từ khóa “' . short((string) $c['keyword'], 40) . '”'];
            }
        }
    }
    $ga = ga_map($siteId);
    foreach ($pages as &$p) {
        // GA4 (v0.21.0): mỗi sự kiện chính (chuyển đổi) từ tìm kiếm tự nhiên tính như 5 lượt nhấp: trang ra khách được làm trước
        $p['conv'] = isset($ga[$p['hash']]) ? (float) $ga[$p['hash']]['ok'] : 0.0;
        // Trang chỉ có cơ hội (không lỗi kỹ thuật) vẫn được tính theo traffic với hệ số thấp nhất
        $p['score'] = ($p['clicks'] + $p['impressions'] / 100 + 5 * $p['conv'] + 0.1) * ($p['top'] ?: ($p['opps'] ? 0.1 : 0)) + $p['gain'];
        usort($p['issues'], fn($a, $b) => [$b['f'], $b['sev']] <=> [$a['f'], $a['sev']]);
    }
    unset($p);
    $pages = array_values($pages);
    usort($pages, fn($a, $b) => [$b['score'], $b['clicks'], $b['impressions'], count($b['issues'])] <=> [$a['score'], $a['clicks'], $a['impressions'], count($a['issues'])]);
    return $cache[$siteId] = $pages;
}

/** Tên nước (mã ISO 3 chữ Search Console trả về). */
function gi_country(string $code): string
{
    static $n = ['vnm' => 'Việt Nam', 'usa' => 'Hoa Kỳ', 'gbr' => 'Anh', 'ind' => 'Ấn Độ', 'can' => 'Canada', 'aus' => 'Úc', 'deu' => 'Đức', 'fra' => 'Pháp', 'jpn' => 'Nhật Bản', 'kor' => 'Hàn Quốc',
        'chn' => 'Trung Quốc', 'twn' => 'Đài Loan', 'hkg' => 'Hồng Kông', 'sgp' => 'Singapore', 'mys' => 'Malaysia', 'tha' => 'Thái Lan', 'idn' => 'Indonesia', 'phl' => 'Philippines', 'khm' => 'Campuchia', 'lao' => 'Lào',
        'pak' => 'Pakistan', 'bgd' => 'Bangladesh', 'nga' => 'Nigeria', 'zaf' => 'Nam Phi', 'ken' => 'Kenya', 'egy' => 'Ai Cập', 'tur' => 'Thổ Nhĩ Kỳ', 'are' => 'UAE', 'sau' => 'Ả Rập Xê Út', 'rus' => 'Nga',
        'ukr' => 'Ukraina', 'pol' => 'Ba Lan', 'nld' => 'Hà Lan', 'bel' => 'Bỉ', 'esp' => 'Tây Ban Nha', 'ita' => 'Ý', 'prt' => 'Bồ Đào Nha', 'che' => 'Thụy Sĩ', 'aut' => 'Áo', 'swe' => 'Thụy Điển',
        'nor' => 'Na Uy', 'dnk' => 'Đan Mạch', 'fin' => 'Phần Lan', 'irl' => 'Ireland', 'nzl' => 'New Zealand', 'bra' => 'Brazil', 'mex' => 'Mexico', 'arg' => 'Argentina', 'col' => 'Colombia', 'chl' => 'Chile',
        'per' => 'Peru', 'isr' => 'Israel', 'grc' => 'Hy Lạp', 'cze' => 'Séc', 'rou' => 'Romania', 'hun' => 'Hungary', 'zzz' => 'Không rõ'];
    return $n[$code] ?? strtoupper($code);
}

function gi_device_label(string $d): string
{
    return ['mobile' => 'Điện thoại', 'desktop' => 'Máy tính', 'tablet' => 'Máy tính bảng'][$d] ?? $d;
}

/** Lý do Google chưa index (coverageState của URL Inspection) bằng tiếng Việt: [tên, cách xử lý]. */
function gsc_explain(string $coverage, ?array $u = null): array
{
    $c = strtolower($coverage);
    // Google báo noindex nhưng lần quét của công cụ thấy trang index được: so thời điểm Google thu thập với lần công cụ đọc trang
    if (str_contains($c, 'noindex') && $u !== null && (int) ($u['indexable'] ?? 0) === 1 && !empty($u['crawled_at'])) {
        return gsc_noindex_stale($u)
            ? ['Đã gỡ noindex, Google chưa thu thập lại', 'Lần quét gần nhất thấy trang đã index được, nhưng Google thu thập lần cuối khi trang còn noindex. Gửi lại sitemap rồi yêu cầu index trong Search Console, ưu tiên trang mang traffic, chuyển đổi hoặc nhiều link nội bộ; Google index khi thu thập lại.']
            : ['Google vẫn thấy noindex', 'Công cụ đọc trang không thấy noindex, nhưng Google thu thập sau đó vẫn thấy. Thường do noindex chèn bằng JavaScript, plugin cache trả bản cũ, hoặc header X-Robots-Tag chỉ gửi cho Googlebot. Mở URL Inspection, xem bản Google thu thập (View crawled page) để tìm chỗ còn noindex.'];
    }
    return match (true) {
        str_contains($c, 'crawled - currently not indexed') => ['Google đã thu thập nhưng chưa index', 'Thường gặp và không hẳn là lỗi: Google không index mọi trang. Với trang quan trọng, xem lại nội dung và link nội bộ, rồi kiểm tra trong URL Inspection.'],
        str_contains($c, 'discovered - currently not indexed') => ['Google đã biết URL nhưng chưa thu thập', 'Google hoãn thu thập, thường để không làm quá tải máy chủ. Chờ thêm; có thể yêu cầu index cho trang quan trọng.'],
        str_contains($c, 'unknown to google') => ['Google chưa gặp URL này', 'Đưa URL vào sitemap, thêm link nội bộ trỏ tới, gửi lại sitemap, rồi yêu cầu index.'],
        str_contains($c, 'duplicate without user-selected canonical') => ['Trang trùng lặp, chưa khai báo canonical', 'Google đã chọn một trang khác làm bản chính. Khai báo canonical nếu Google chọn sai, hoặc làm nội dung khác hẳn nếu đây không phải bản trùng.'],
        str_contains($c, 'google chose different canonical') => ['Google chọn canonical khác với khai báo', 'So canonical Google chọn với canonical bạn khai báo trong URL Inspection; hai trang phải thật sự giống nhau thì Google mới theo khai báo.'],
        str_contains($c, 'alternate page with proper canonical') => ['Bản thay thế, canonical đúng', 'Trang trỏ đúng về bản chính đã được index. Không cần làm gì.'],
        str_contains($c, 'redirect') => ['Trang chuyển hướng', 'URL này không được index; trang đích có thể được. Sitemap nên chứa URL đích.'],
        str_contains($c, 'soft 404') => ['Soft 404', 'Trang báo “không tìm thấy” nhưng trả mã 200. Trang đã mất thì trả 404; trang có nội dung thật thì bổ sung nội dung.'],
        str_contains($c, 'not found') => ['Không tìm thấy (404)', 'Trang đã chuyển thì đặt chuyển hướng 301; sửa link nội bộ và sitemap còn trỏ tới URL này.'],
        str_contains($c, 'noindex') => ['Bị loại do thẻ noindex', 'Muốn index thì gỡ noindex rồi yêu cầu index; nếu cố ý thì không cần làm gì.'],
        str_contains($c, 'robots.txt') => ['Bị robots.txt chặn', 'Google không thu thập được. Muốn index thì bỏ dòng chặn.'],
        str_contains($c, 'server error') => ['Lỗi máy chủ (5xx)', 'Kiểm tra máy chủ, tường lửa và chống DDoS có chặn Googlebot không.'],
        default => [$coverage !== '' ? $coverage : 'Chưa index', 'Mở URL trong Search Console để xem chi tiết.'],
    };
}
