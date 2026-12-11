<?php
/**
 * v0.20.0: báo cáo Tốc độ (PageSpeed Insights / Core Web Vitals) và Sơ đồ cấu trúc website (cây thư mục, độ sâu, đồ thị link nội bộ).
 * Cả hai nằm trong tab Trang (thanh chọn nhỏ: Danh sách trang / Tốc độ / Cấu trúc).
 */
declare(strict_types=1);

/** Thanh chọn trong tab Trang. */
function gx_pages_nav(int $id, string $on): string
{
    $h = '<nav class="seg-control gx-pagesnav" aria-label="Mục trong tab Trang">';
    foreach (['urls' => 'Danh sách trang', 'speed' => 'Tốc độ (Core Web Vitals)', 'structure' => 'Sơ đồ cấu trúc'] as $k => $label) {
        $h .= '<a href="' . e(url('/sites/' . $id . '/' . $k)) . '"' . ($k === $on ? ' class="on" aria-current="page"' : '') . '>' . $label . '</a>';
    }
    return $h . '</nav>';
}

/** Ô màu cho một chỉ số theo ngưỡng Core Web Vitals. */
function ps_cell(string $metric, int|float|null $v, string $text): string
{
    $lv = ps_level($metric, $v);
    return '<td class="num" data-v="' . ($v ?? 999999) . '">' . ($lv !== '' ? '<span class="cwv cwv-' . $lv . '">' . e($text) . '</span>' : '<span class="muted">–</span>') . '</td>';
}

/* ---------- Tốc độ ---------- */

function page_speed(int $id): void
{
    $site = own_site($id);
    $h    = gx_pages_nav($id, 'speed');
    if (!ps_enabled()) {
        $h .= '<section class="panel empty"><h2>Chưa bật đo tốc độ</h2><p>Quản trị viên dán API key PageSpeed Insights (miễn phí) ở <a href="' . e(url('/settings')) . '">Cài đặt</a>. Sau đó công cụ tự đo ' . ps_pages() . ' trang nhiều lượt nhấp nhất của mỗi website, ' . ps_days() . ' ngày một lần.</p></section>';
        site_frame($site, '/urls', $h);
        return;
    }
    $list    = ps_results($id);
    $running = (bool) val("SELECT id FROM jobs WHERE site_id = ? AND type = 'psi' AND status IN ('queued','running')", [$id]);
    $lv      = ['poor' => 0, 'needs' => 0, 'good' => 0, 'lab' => 0];
    foreach ($list as $r) {
        if ($r['error'] !== '') {
            continue;
        }
        $f = ps_field_level($r);
        $lv[$f !== '' ? $f : 'lab']++;
    }
    $h .= '<section class="panel"><div class="panelhead"><h2>Tốc độ trên điện thoại</h2>'
        . '<form method="post" action="' . e(url('/sites/' . $id . '/speed/run')) . '">' . csrf_field() . '<button class="btn quiet"' . ($running ? ' disabled' : '') . '>' . icon('refresh') . ($running ? 'Đang đo…' : 'Đo lại ngay') . '</button></form></div>'
        . '<div class="kpis"><div><b class="cwv-poor-t">' . $lv['poor'] . '</b><span>trang Core Web Vitals kém</span></div><div><b class="cwv-needs-t">' . $lv['needs'] . '</b><span>cần cải thiện</span></div><div><b class="cwv-good-t">' . $lv['good'] . '</b><span>đạt</span></div><div><b>' . $lv['lab'] . '</b><span>chưa có số liệu người dùng thật</span></div></div>'
        . '<p class="hint">Đo ' . ps_pages() . ' trang nhiều lượt nhấp nhất, bản điện thoại, ' . ps_days() . ' ngày một lần' . ($site['psi_at'] ? ' (lượt gần nhất bắt đầu ' . fmt_date($site['psi_at']) . ')' : '') . '. <b>Người dùng thật</b>: số liệu Chrome (CrUX) 28 ngày của chính trang, là thứ Google dùng để xếp hạng; ngưỡng tốt LCP ≤ 2,5 s, INP ≤ 200 ms, CLS ≤ 0,1. <b>Đo thử</b>: Lighthouse giả lập máy yếu, mạng chậm, dùng để tìm chỗ làm chậm.' . ($running ? ' Đang đo, mỗi trang 10–40 giây; tải lại trang để xem thêm kết quả.' : '') . '</p></section>';
    if (!$list) {
        $h .= '<section class="panel empty"><p class="muted">' . ($running ? 'Đang đo trang đầu tiên…' : 'Chưa có kết quả. Bấm Đo lại ngay hoặc chờ lịch đo.') . '</p></section>';
        site_frame($site, '/urls', $h);
        return;
    }
    $h .= '<section class="panel flush"><table class="gi-table cwv-table" data-sort-table><thead><tr><th data-sort="text">Trang</th><th class="num" data-sort="num">Nhấp 28 ngày</th>'
        . '<th class="num" data-sort="num">LCP</th><th class="num" data-sort="num">INP</th><th class="num" data-sort="num">CLS</th>'
        . '<th class="num" data-sort="num">Điểm đo thử</th><th class="num" data-sort="num">LCP đo thử</th><th class="num" data-sort="num">TBT</th><th data-nosort>Nên sửa (tiết kiệm ước tính)</th></tr>'
        . '<tr class="subhead"><th data-nosort></th><th data-nosort></th><th colspan="3" class="num" data-nosort>người dùng thật (CrUX)</th><th colspan="4" data-nosort></th></tr></thead><tbody>';
    foreach ($list as $r) {
        $h .= '<tr>' . gx_url($id, (string) $r['url'], (int) $r['url_id'], (string) $r['title']) . '<td class="num" data-v="' . (int) $r['clicks'] . '">' . gx_n((int) $r['clicks']) . '</td>';
        if ($r['error'] !== '') {
            $h .= '<td colspan="7" class="hint">Không đo được: ' . e($r['error']) . '</td></tr>';
            continue;
        }
        $own = $r['f_scope'] === 'url';
        if ($own) {
            $h .= ps_cell('lcp', $r['f_lcp'] === null ? null : (int) $r['f_lcp'], ps_ms($r['f_lcp'] === null ? null : (int) $r['f_lcp']))
                . ps_cell('inp', $r['f_inp'] === null ? null : (int) $r['f_inp'], ps_ms($r['f_inp'] === null ? null : (int) $r['f_inp']))
                . ps_cell('cls', $r['f_cls'] === null ? null : (float) $r['f_cls'], ps_cls($r['f_cls'] === null ? null : (float) $r['f_cls']));
        } else {
            $h .= '<td colspan="3" class="hint num">' . ($r['f_scope'] === 'origin' ? 'Chưa đủ lượt truy cập (cả website: ' . e(['FAST' => 'nhanh', 'AVERAGE' => 'trung bình', 'SLOW' => 'chậm'][$r['f_cat']] ?? 'chưa rõ') . ')' : 'Chưa đủ lượt truy cập') . '</td>';
        }
        $sc   = $r['score'] === null ? null : (int) $r['score'];
        $opps = json_decode((string) $r['opps'], true) ?: [];
        $todo = '';
        foreach (array_slice($opps, 0, 3) as [$aid, $title, $ms]) {
            $todo .= '<div>' . e(short((string) $title, 70)) . ' <span class="muted">~' . ps_ms((int) $ms) . '</span></div>';
        }
        $h .= '<td class="num" data-v="' . ($sc ?? -1) . '"><span class="cwv cwv-' . ($sc === null ? '' : ($sc >= 90 ? 'good' : ($sc >= 50 ? 'needs' : 'poor'))) . '">' . ($sc ?? '–') . '</span></td>'
            . '<td class="num" data-v="' . (int) $r['lcp'] . '">' . ps_ms($r['lcp'] === null ? null : (int) $r['lcp']) . '</td><td class="num" data-v="' . (int) $r['tbt'] . '">' . ps_ms($r['tbt'] === null ? null : (int) $r['tbt']) . '</td>'
            . '<td class="cwv-opps">' . ($todo ?: '<span class="muted">Không có mục lớn</span>') . '<a class="hint" href="https://pagespeed.web.dev/analysis?url=' . e(rawurlencode((string) $r['url'])) . '" target="_blank" rel="noopener">Xem đủ trên PageSpeed ↗</a></td></tr>';
    }
    $h .= '</tbody></table></section>';
    site_frame($site, '/urls', $h);
}

function do_speed_run(int $id): never
{
    own_site($id);
    if (!ps_enabled()) {
        flash('Chưa có API key PageSpeed Insights. Quản trị viên dán key ở Cài đặt.', 'err');
        redirect('/sites/' . $id . '/speed');
    }
    ps_start($id);
    flash('Đã xếp lịch đo ' . ps_pages() . ' trang. Mỗi trang 10–40 giây, kết quả hiện dần.');
    redirect('/sites/' . $id . '/speed');
}

/** Ô nhỏ ở Tổng quan. */
function gx_speed_panel(int $id): string
{
    if (!ps_enabled()) {
        return '';
    }
    $list = ps_results($id);
    if (!$list) {
        return '';
    }
    $lv = ['poor' => 0, 'needs' => 0, 'good' => 0, 'lab' => 0];
    foreach ($list as $r) {
        if ($r['error'] === '') {
            $f = ps_field_level($r);
            $lv[$f !== '' ? $f : 'lab']++;
        }
    }
    return '<section class="panel"><div class="panelhead"><h2>Tốc độ trên điện thoại</h2><a href="' . e(url('/sites/' . $id . '/speed')) . '">Chi tiết</a></div>'
        . '<ul class="cwv-sum"><li><b class="cwv-poor-t">' . $lv['poor'] . '</b> kém</li><li><b class="cwv-needs-t">' . $lv['needs'] . '</b> cần cải thiện</li><li><b class="cwv-good-t">' . $lv['good'] . '</b> đạt</li><li><b>' . $lv['lab'] . '</b> chưa có số liệu thật</li></ul>'
        . '<p class="hint">Core Web Vitals người dùng thật của ' . count($list) . ' trang nhiều lượt nhấp nhất.</p></section>';
}

/* ---------- Sơ đồ cấu trúc ---------- */

function page_structure(int $id): void
{
    $site  = own_site($id);
    $pages = rows('SELECT u.id, u.url, u.click_depth, u.link_score, u.inlinks, COALESCE(g.clicks, 0) clicks FROM urls u LEFT JOIN gsc_pages g ON g.site_id = u.site_id AND g.page_hash = u.url_hash
        WHERE u.site_id = ? AND u.indexable = 1 AND u.crawled_at IS NOT NULL', [$id]);
    $h = gx_pages_nav($id, 'structure');
    if (!$pages) {
        $h .= '<section class="panel empty"><p class="muted">Chưa có trang index được. Sơ đồ có sau lần quét đầu tiên.</p></section>';
        site_frame($site, '/urls', $h);
        return;
    }
    // Độ sâu (số lần bấm từ trang chủ)
    $depth = [];
    foreach ($pages as $p) {
        $k          = $p['click_depth'] === null ? 'x' : min(10, (int) $p['click_depth']);
        $depth[$k] = ($depth[$k] ?? 0) + 1;
    }
    ksort($depth, SORT_NATURAL);
    $max = max($depth);
    $bar = '<div class="gx-depth">';
    foreach ($depth as $k => $n) {
        $bar .= '<div class="row"><span>' . ($k === 'x' ? 'Không tới được' : ($k === 10 ? '10+ lần bấm' : ($k === 0 ? 'Trang chủ' : $k . ' lần bấm'))) . '</span><i style="width:' . max(2, (int) round(100 * $n / $max)) . '%"' . ($k !== 'x' && $k >= 4 ? ' class="deep"' : ($k === 'x' ? ' class="lost"' : '')) . '></i><b>' . lc_n($n) . '</b></div>';
    }
    $bar .= '</div>';
    // Cây thư mục (3 cấp)
    $tree = [];
    foreach ($pages as $p) {
        $segs = array_values(array_filter(explode('/', (string) parse_url((string) $p['url'], PHP_URL_PATH)), 'strlen'));
        $node = &$tree;
        foreach (array_slice($segs, 0, 3) as $i => $seg) {
            $key = $i < count($segs) - 1 || count($segs) > 3 ? $seg . '/' : $seg . (str_ends_with((string) $p['url'], '/') ? '/' : '');
            $node[$key] ??= ['n' => 0, 'clicks' => 0, 'score' => 0, 'kids' => []];
            $node[$key]['n']++;
            $node[$key]['clicks'] += (int) $p['clicks'];
            $node[$key]['score']  += (int) $p['link_score'];
            $node = &$node[$key]['kids'];
        }
        unset($node);
    }
    $render = function (array $nodes, int $level) use (&$render): string {
        uasort($nodes, fn($a, $b) => [$b['n'], $b['clicks']] <=> [$a['n'], $a['clicks']]);
        $h = '<ul class="gx-tree">';
        $i = 0;
        foreach ($nodes as $name => $x) {
            if (++$i > 60) {
                $h .= '<li class="muted">và ' . (count($nodes) - 60) . ' mục khác</li>';
                break;
            }
            $meta = '<span class="m">' . lc_n($x['n']) . ' trang · ' . lc_n($x['clicks']) . ' nhấp · link nội bộ TB ' . (int) round($x['score'] / max(1, $x['n'])) . '</span>';
            $h   .= $x['kids'] && $x['n'] > 1 ? '<li><details' . ($level === 0 ? ' open' : '') . '><summary><b>/' . e((string) $name) . '</b>' . $meta . '</summary>' . $render($x['kids'], $level + 1) . '</details></li>' : '<li><b>/' . e((string) $name) . '</b>' . $meta . '</li>';
        }
        return $h . '</ul>';
    };
    $h .= '<div class="gx-cols2"><section class="panel"><h2>Số lần bấm từ trang chủ</h2>' . $bar . '<p class="hint">Trang index được cần từ 4 lần bấm trở lên (màu cam) nằm quá sâu; "Không tới được" là trang không có đường link nào từ trang chủ (chỉ thấy qua sitemap).</p></section>'
        . '<section class="panel"><h2>Thư mục</h2>' . $render($tree, 0) . '<p class="hint">Theo đường dẫn URL, 3 cấp. "Link nội bộ TB": sức mạnh link nội bộ trung bình (0–100) của các trang trong thư mục.</p></section></div>';
    $h .= '<section class="panel"><div class="panelhead"><h2>Đồ thị link nội bộ</h2><span class="hint">Tối đa 300 trang mạnh nhất; chấm càng to sức mạnh link nội bộ càng cao; màu theo số lần bấm từ trang chủ; kéo để xoay, rê chuột để xem URL, bấm để mở chi tiết</span></div>'
        . '<canvas id="gx-graph" class="gx-graph" data-src="' . e(url('/sites/' . $id . '/structure.json')) . '" data-url="' . e(url('/sites/' . $id . '/url/')) . '" height="560"></canvas><p class="gx-graph-tip hint" id="gx-graph-tip">&nbsp;</p>'
        . '<p class="gx-legend"><i style="background:#1d4ed8"></i>Trang chủ <i style="background:#0891b2"></i>1 lần bấm <i style="background:#16a34a"></i>2 <i style="background:#ca8a04"></i>3 <i style="background:#ea580c"></i>4+ <i style="background:#94a3b8"></i>không tới được</p></section>';
    render($site['domain'], site_tabs($site, '/urls') . $h, ['nav' => 'sites', 'tool' => 'sites', 'site' => $site['id'], 'sub' => '<p class="sub">Sơ đồ cấu trúc</p>',
        'crumbs' => [['Website & audit', '/sites']], 'js' => 'structure.js']);
}

/** Dữ liệu đồ thị: tối đa 300 trang (sức mạnh link, lượt nhấp cao nhất) và link giữa chúng. */
function do_structure_json(int $id): never
{
    own_site($id);
    $nodes = rows('SELECT u.id, u.url, u.click_depth d, COALESCE(u.link_score, 0) s, COALESCE(g.clicks, 0) c FROM urls u LEFT JOIN gsc_pages g ON g.site_id = u.site_id AND g.page_hash = u.url_hash
        WHERE u.site_id = ? AND u.indexable = 1 AND u.crawled_at IS NOT NULL ORDER BY COALESCE(u.link_score, 0) DESC, COALESCE(g.clicks, 0) DESC, u.id LIMIT 300', [$id]);
    $ids   = array_map(fn($n) => (int) $n['id'], $nodes);
    $edges = [];
    if ($ids) {
        $in = implode(',', $ids);
        foreach (rows("SELECT from_id, to_id FROM url_links WHERE site_id = ? AND from_id IN ($in) AND to_id IN ($in) LIMIT 4000", [$id]) as $l) {
            if ($l['from_id'] !== $l['to_id']) {
                $edges[] = [(int) $l['from_id'], (int) $l['to_id']];
            }
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['nodes' => array_map(fn($n) => ['id' => (int) $n['id'], 'p' => (string) (parse_url((string) $n['url'], PHP_URL_PATH) ?: '/'), 'd' => $n['d'] === null ? -1 : (int) $n['d'], 's' => (int) $n['s'], 'c' => (int) $n['c']], $nodes), 'edges' => $edges], JSON_UNESCAPED_UNICODE);
    exit;
}
