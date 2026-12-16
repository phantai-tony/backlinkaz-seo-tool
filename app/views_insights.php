<?php
/**
 * Audit website với số liệu Search Console: trang tổng quan, "Cơ hội từ Google" (13 nhóm phân tích),
 * bảng các trang kèm lượt nhấp / hiển thị, trang chi tiết URL. Phân tích ở app/Insights.php, số liệu ở app/GscData.php.
 */
declare(strict_types=1);

/* ---------- Mảnh giao diện dùng chung ---------- */

function gx_n(int|float|null $n): string
{
    return $n === null ? '–' : number_format((float) $n, 0, ',', '.');
}

function gx_pct(float $r, int $dec = 1): string
{
    return number_format($r * 100, $dec, ',', '.') . '%';
}

function gx_pos(?float $p): string
{
    return $p === null ? '–' : number_format($p, 1, ',', '.');
}

/** Mũi tên thay đổi. $lowerBetter: vị trí (số nhỏ là tốt). */
function gx_delta(int|float|null $now, int|float|null $before, bool $lowerBetter = false, bool $abs = false): string
{
    if ($now === null || $before === null || (!$abs && $before == 0)) {
        return '<span class="gd gd-na">–</span>';
    }
    $d    = $abs ? $now - $before : ($now - $before) / $before * 100;
    $good = $lowerBetter ? $d < 0 : $d > 0;
    if (abs($d) < ($abs ? 0.05 : 0.5)) {
        return '<span class="gd gd-eq">= 0' . ($abs ? '' : '%') . '</span>';
    }
    return '<span class="gd ' . ($good ? 'gd-up' : 'gd-down') . '">' . ($d > 0 ? '▲ ' : '▼ ') . number_format(abs($d), $abs ? 1 : 0, ',', '.') . ($abs ? '' : '%') . '</span>';
}

/** Ô URL: đường dẫn ngắn (dẫn tới trang chi tiết nếu tool đã quét trang) và title. */
function gx_url(int $siteId, string $url, ?int $urlId, ?string $title = ''): string
{
    $label = e(url_label($url, 64));
    return '<td class="urlcell">' . ($urlId ? '<a href="' . e(url('/sites/' . $siteId . '/url/' . $urlId)) . '">' . $label . '</a>' : '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . $label . ' ↗</a>')
        . ($title !== null && $title !== '' ? '<span>' . e(short((string) $title, 90)) . '</span>' : '') . '</td>';
}

/** 4 ô số liệu chính có so sánh kỳ trước. $k: ['cur' => [...], 'prev' => [...]]. */
function gx_kpis(array $k, string $note = ''): string
{
    $c = $k['cur'];
    $p = $k['prev'];
    $card = fn(string $label, string $val, string $delta, string $cls) => '<div class="gk-card ' . $cls . '"><span>' . $label . '</span><b>' . $val . '</b>' . $delta . '</div>';
    return '<div class="gk">'
        . $card('Lượt nhấp', gx_n($c['clicks']), gx_delta($c['clicks'], $p['clicks']), 'gk-c')
        . $card('Lượt hiển thị', gx_n($c['impressions']), gx_delta($c['impressions'], $p['impressions']), 'gk-i')
        . $card('CTR trung bình', gx_pct($c['ctr']), gx_delta($c['ctr'] * 100, $p['ctr'] * 100, false, true), 'gk-r')
        . $card('Vị trí trung bình', gx_pos($c['position']), gx_delta($c['position'], $p['position'], true, true), 'gk-p')
        . '</div>' . ($note !== '' ? '<p class="hint gk-note">' . $note . '</p>' : '');
}

/**
 * Biểu đồ đường: lượt nhấp (trục trái) và lượt hiển thị (trục phải). $pts: [[nhãn ngày, clicks, impressions], …].
 * $marks: [nhãn ngày => ghi chú] vẽ vạch dọc (ngày sửa bài).
 */
function gx_chart(array $pts, array $marks = [], string $title = ''): string
{
    if (count($pts) < 2) {
        return '<p class="muted">Chưa đủ số liệu để vẽ biểu đồ.</p>';
    }
    $W  = 820;
    $H  = 230;
    $L  = 46;
    $R  = 54;
    $T  = 14;
    $B  = 28;
    $n  = count($pts);
    $mc = max(1, max(array_column($pts, 1)));
    $mi = max(1, max(array_column($pts, 2)));
    $x  = fn(int $i) => $L + ($W - $L - $R) * $i / ($n - 1);
    $yc = fn(float $v) => $T + ($H - $T - $B) * (1 - $v / $mc);
    $yi = fn(float $v) => $T + ($H - $T - $B) * (1 - $v / $mi);
    $lc = $li = '';
    foreach ($pts as $i => [$d, $c, $im]) {
        $lc .= round($x($i), 1) . ',' . round($yc($c), 1) . ' ';
        $li .= round($x($i), 1) . ',' . round($yi($im), 1) . ' ';
    }
    $svg = '<svg class="gchart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . e($title ?: 'Biểu đồ lượt nhấp và lượt hiển thị') . '">';
    for ($g = 0; $g <= 4; $g++) {
        $yy   = $T + ($H - $T - $B) * $g / 4;
        $svg .= '<line class="gg" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $yy . '" y2="' . $yy . '"/>'
            . '<text class="gl gl-c" x="' . ($L - 6) . '" y="' . ($yy + 4) . '" text-anchor="end">' . e(gx_short($mc * (1 - $g / 4))) . '</text>'
            . '<text class="gl gl-i" x="' . ($W - $R + 6) . '" y="' . ($yy + 4) . '">' . e(gx_short($mi * (1 - $g / 4))) . '</text>';
    }
    $step = max(1, (int) ceil($n / 8));
    foreach ($pts as $i => [$d]) {
        if ($i % $step === 0 || $i === $n - 1) {
            $svg .= '<text class="gl" x="' . round($x($i), 1) . '" y="' . ($H - 8) . '" text-anchor="middle">' . e(gx_dlabel($d)) . '</text>';
        }
    }
    $idx = array_flip(array_column($pts, 0));
    foreach ($marks as $d => $note) {
        if (isset($idx[$d])) {
            $xx   = round($x($idx[$d]), 1);
            $svg .= '<line class="gm" x1="' . $xx . '" x2="' . $xx . '" y1="' . $T . '" y2="' . ($H - $B) . '"><title>' . e($note) . '</title></line><circle class="gmd" cx="' . $xx . '" cy="' . ($T + 4) . '" r="4"><title>' . e($note) . '</title></circle>';
        }
    }
    $svg .= '<polyline class="gli" points="' . trim($li) . '"/><polyline class="glc" points="' . trim($lc) . '"/>';
    $bw   = ($W - $L - $R) / max(1, $n - 1);
    foreach ($pts as $i => [$d, $c, $im]) {
        $svg .= '<rect class="gh" x="' . round($x($i) - $bw / 2, 1) . '" y="' . $T . '" width="' . round($bw, 1) . '" height="' . ($H - $T - $B) . '"><title>' . e(gx_dlabel($d, true) . ': ' . gx_n($c) . ' nhấp, ' . gx_n($im) . ' hiển thị') . '</title></rect>';
    }
    return $svg . '</svg><p class="glegend"><span class="lc"></span>Lượt nhấp (trục trái) <span class="li"></span>Lượt hiển thị (trục phải)' . ($marks ? ' <span class="lm"></span>Ngày sửa bài' : '') . '</p>';
}

function gx_short(float $v): string
{
    return $v >= 1000000 ? rtrim(rtrim(number_format($v / 1000000, 1, ',', ''), '0'), ',') . 'tr' : ($v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1, ',', ''), '0'), ',') . 'k' : (string) (int) round($v));
}

function gx_dlabel(string $d, bool $full = false): string
{
    $t = strtotime($d . ' UTC');
    return $full ? gmdate('d/m/Y', $t) : gmdate('d/m', $t) . (gmdate('m-d', $t) <= '01-07' ? '/' . gmdate('y', $t) : '');
}

/** Gom số liệu theo tuần (biểu đồ 16 tháng dễ đọc hơn theo ngày). */
function gx_weekly(array $days): array
{
    $out = [];
    foreach ($days as $r) {
        $t   = strtotime($r['day'] . ' UTC');
        $wk  = gmdate('Y-m-d', $t - ((int) gmdate('N', $t) - 1) * 86400);
        $out[$wk] ??= [$wk, 0, 0, 0];
        $out[$wk][1] += (int) $r['clicks'];
        $out[$wk][2] += (int) $r['impressions'];
        $out[$wk][3]++;
    }
    // Tuần đầu và tuần cuối thường thiếu ngày: bỏ để đường không bị tụt giả
    $out = array_values(array_filter($out, fn($w) => $w[3] >= 7));
    return array_map(fn($w) => [$w[0], $w[1], $w[2]], $out);
}

/** Thanh tỷ lệ (quốc gia, thiết bị). $rows: [[nhãn, clicks, impressions, position], …]. */
function gx_bars(array $rows, int $limit = 10): string
{
    if (!$rows) {
        return '<p class="muted">Chưa có số liệu.</p>';
    }
    $tot = max(1, array_sum(array_column($rows, 1)));
    $h   = '<table class="gbars" data-sort-table><thead><tr><th data-sort="text">Tên</th><th class="num">Nhấp</th><th class="num">Hiển thị</th><th class="num">Vị trí</th></tr></thead><tbody>';
    foreach (array_slice($rows, 0, $limit) as [$label, $c, $i, $p]) {
        $h .= '<tr><td><span class="gbar-l">' . e($label) . '</span><span class="gbar"><i style="width:' . max(1, round(100 * $c / $tot)) . '%"></i></span></td><td class="num">' . gx_n($c) . ' <small class="muted">' . round(100 * $c / $tot) . '%</small></td><td class="num">' . gx_n($i) . '</td><td class="num">' . gx_pos($p === null ? null : (float) $p) . '</td></tr>';
    }
    return $h . '</tbody></table>';
}

function gx_country_rows(array $dims): array
{
    usort($dims, fn($a, $b) => [$b['clicks'], $b['impressions']] <=> [$a['clicks'], $a['impressions']]);
    return array_map(fn($r) => [gi_country((string) $r['val']), (int) $r['clicks'], (int) $r['impressions'], $r['position']], $dims);
}

function gx_device_rows(array $dims): array
{
    return array_values(array_map(fn($r) => [gi_device_label((string) $r['val']), (int) $r['clicks'], (int) $r['impressions'], $r['position']], $dims));
}

/** Trạng thái kết nối / lấy số liệu Search Console của website. */
function gx_gsc_state(array $site): string
{
    if ($site['gsc_property'] === '') {
        return 'none';
    }
    return gi_window((int) $site['id']) ? 'ready' : 'loading';
}

function gx_loading_panel(array $site): string
{
    $st   = gd_state($site);
    $step = ['days' => 'số liệu theo ngày', 'cur' => 'hiệu suất từng trang', 'prev' => '28 ngày trước', 'q90' => '90 ngày', 'q90p' => '90 ngày trước', 'disc' => 'Discover', 'news' => 'Google News', 'img' => 'tìm kiếm hình ảnh',
        'query' => 'từ khóa', 'sdev' => 'thiết bị', 'sctry' => 'quốc gia', 'pdev' => 'thiết bị từng trang', 'pctry' => 'quốc gia từng trang', 'pdays' => 'số liệu từng ngày của từng trang'][$st['step']] ?? '';
    return '<section class="panel gx-loading"><h2>Đang lấy số liệu Search Console</h2><p>' . ($step !== '' ? 'Đang lấy ' . e($step) . '. ' : '') . 'Tool lấy số liệu 16 tháng của ' . e($site['gsc_property']) . ' ở nền, thường xong trong vài phút; trang này tự có số liệu khi xong.</p>'
        . ($st['error'] !== '' ? '<p class="flash warn">' . e($st['error']) . '. Tool tự thử lại sau.</p>' : '') . '</section>';
}

function gx_connect_panel(): string
{
    return '<section class="panel gx-connect"><div><h2>Kết nối Search Console để audit theo số liệu thật của Google</h2><ul class="gx-list"><li>Trang nào đang tụt traffic, trang nào CTR thấp, từ khóa nào sắp lên trang 1</li><li>Từ khóa Google gán cho trang nhưng nội dung chưa có, trang ăn thịt từ khóa của nhau</li><li>Trang tiềm năng thiếu link nội bộ (kèm gợi ý bài đặt link), traffic theo quốc gia và thiết bị</li><li>So traffic trước và sau mỗi lần sửa bài</li></ul></div><p><a class="btn" href="' . e(url('/google')) . '">' . icon('google') . 'Kết nối Search Console</a></p></section>';
}

/** Ô "cơ hội" ở trang tổng quan: số mục và lượt nhấp có thể thêm của từng nhóm. */
function gx_opportunity_cards(int $siteId, array $sum): string
{
    $h = '<div class="gx-opps">';
    foreach (GI_GROUPS as $g => $gname) {
        $h .= '<div class="gx-oppgroup"><h3>' . e($gname) . '</h3>';
        foreach (GI_CATS as $k => [$title, $desc, , $grp]) {
            if ($grp !== $g || (in_array($k, ['conv', 'convrank'], true) && !ga_map($siteId))) {
                continue;
            }
            [$n, $gain] = $sum[$k];
            $unit = in_array($k, ['near', 'gap', 'cannibal'], true) ? ($k === 'gap' ? 'trang' : ($k === 'near' ? 'từ khóa' : 'từ khóa')) : ($k === 'changes' ? 'lần sửa' : 'trang');
            $h   .= '<a class="gx-opp' . ($n ? '' : ' zero') . '" href="' . e(url('/sites/' . $siteId . '/insights', ['i' => $k])) . '"><span class="t">' . e($title) . '</span>' . (!empty($sum[$k][2]) ? '<b>– <small>chưa đo chuyển đổi</small></b>' : '<b>' . gx_n($n) . ' <small>' . $unit . '</small></b>')
                . ($gain > 0 ? '<span class="g">' . ($k === 'decay' ? 'mất ~' . gx_n($gain) . ' nhấp / 28 ngày' : '+~' . gx_n($gain) . ' nhấp / 28 ngày') . '</span>' : '') . '</a>';
        }
        $h .= '</div>';
    }
    return $h . '</div>';
}

/* ---------- Việc nên làm trước (v0.17.1) ---------- */

/** Bảng việc theo trang: $rows từ gi_todo(), $from = số thứ tự đầu. */
function gx_todo_table(int $siteId, array $rows, int $from = 1, string $head = ''): string
{
    $cat = Checks::catalog();
    // Trang tìm thấy qua Search Console mà chưa có url_id: tra trong dữ liệu quét
    foreach ($rows as &$r) {
        if (!$r['url_id'] && ($id = val('SELECT id FROM urls WHERE site_id = ? AND url_hash = ?', [$siteId, $r['hash']]))) {
            $r['url_id'] = (int) $id;
        }
    }
    unset($r);
    $h = '<table class="gi-table gx-todo" data-sort-table><thead>' . ($head !== '' ? $head : '<tr><th class="num" data-sort="num">#</th><th data-sort="text">Trang</th><th class="num" data-sort="num">Nhấp 28 ngày</th><th class="num" data-sort="num">Hiển thị</th><th class="num" data-sort="num">Vị trí</th><th data-nosort>Việc cần làm</th></tr>') . '</thead><tbody>';
    foreach ($rows as $n => $r) {
        $chips = [];
        foreach ($r['opps'] as $o) {
            $chips[] = '<a class="gx-chip opp" href="' . e(url('/sites/' . $siteId . '/insights', ['i' => $o['k']])) . '">' . e($o['label']) . '</a>';
        }
        foreach ($r['issues'] as $i) {
            $c       = $cat[$i['code']] ?? [1, 'practice', $i['code'], ''];
            $chips[] = '<a class="gx-chip s' . $i['sev'] . ($c[1] === 'practice' ? ' prac' : '') . '" href="' . e(url('/sites/' . $siteId . '/issues', ['code' => $i['code']])) . '" title="' . e(($i['detail'] !== '' ? $i['detail'] . ' · ' : '') . $c[3]) . '">' . e(issue_title($i['code'], $i['sev'])) . ($i['status'] === 'redo' ? ' ↺' : '') . (!empty($i['new']) ? ' <i class="gx-new">mới</i>' : '') . '</a>';
        }
        $more = count($chips) > 6 ? '<details class="gx-more"><summary>+' . (count($chips) - 6) . ' việc khác</summary>' . implode('', array_slice($chips, 6)) . '</details>' : '';
        $h   .= '<tr><td class="num" data-v="' . ($from + $n) . '">' . ($from + $n) . '</td>' . gx_url($siteId, $r['url'], $r['url_id'], $r['title'])
            . '<td class="num" data-v="' . $r['clicks'] . '">' . gx_n($r['clicks']) . ($r['clicks_prev'] ? '<span class="sub">' . gx_delta($r['clicks'], $r['clicks_prev']) . '</span>' : '') . (($r['conv'] ?? 0) > 0 ? '<span class="sub gx-conv">' . gx_n((float) $r['conv']) . ' chuyển đổi</span>' : '') . '</td>'
            . '<td class="num" data-v="' . $r['impressions'] . '">' . gx_n($r['impressions']) . '</td><td class="num" data-v="' . ($r['position'] ?? 999) . '">' . gx_pos($r['position']) . '</td>'
            . '<td class="gx-chips">' . implode('', array_slice($chips, 0, 6)) . $more . '</td></tr>';
    }
    return $h . '</tbody></table>';
}

/** Tab Việc nên làm: mọi trang có lỗi chưa xử lý hoặc có cơ hội, xếp theo mức ảnh hưởng tới traffic. */
function page_todo(int $id): void
{
    $site  = own_site($id);
    $all   = gi_todo($id);
    $gsc   = gx_gsc_state($site) === 'ready';
    $f     = ($_GET['f'] ?? '') === 'traffic' ? 'traffic' : '';
    $list  = $f === 'traffic' ? array_values(array_filter($all, fn($r) => $r['clicks'] > 0 || $r['impressions'] > 0)) : $all;
    $nTraf = count(array_filter($all, fn($r) => $r['clicks'] > 0 || $r['impressions'] > 0));
    $per   = 100;
    $pages = max(1, (int) ceil(count($list) / $per));
    $page  = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
    $h     = '<section class="panel"><div class="panelhead"><h2>Việc nên làm trước</h2><span class="hint">' . gx_n(count($all)) . ' trang có việc cần làm</span></div>'
        . '<p class="hint">' . ($gsc
            ? 'Trang mang nhiều lượt nhấp và hiển thị được xử lý trước. Thứ tự = (lượt nhấp 28 ngày + lượt hiển thị / 100 + 5 × chuyển đổi GA4 nếu đã kết nối) × mức lỗi nặng nhất của trang, cộng lượt nhấp có thể lấy lại hoặc có thêm từ các cơ hội (tụt traffic, CTR thấp, từ khóa sắp lên trang 1). Lỗi theo tài liệu Google được tính nặng hơn lỗi theo thực hành ngành cùng mức.'
            : 'Website chưa có số liệu Search Console nên chỉ xếp theo mức lỗi. Kết nối Search Console để xếp theo lượt nhấp và hiển thị của từng trang.')
        . ' Lỗi đã chọn Đã xử lý hoặc Không xử lý không hiện ở đây.</p>'
        . '<div class="seg-control gx-todof"><a href="' . e(url('/sites/' . $id . '/todo')) . '"' . ($f === '' ? ' class="on"' : '') . '>Tất cả <span>' . gx_n(count($all)) . '</span></a><a href="' . e(url('/sites/' . $id . '/todo', ['f' => 'traffic'])) . '"' . ($f === 'traffic' ? ' class="on"' : '') . '>Trang có traffic <span>' . gx_n($nTraf) . '</span></a></div></section>';
    if (!$list) {
        $h .= '<section class="panel empty"><h2>Không còn việc nào</h2><p class="muted">Lần quét mới nhất không còn lỗi chưa xử lý' . ($gsc ? ' và chưa thấy cơ hội nào từ Search Console' : '') . '.</p></section>';
    } else {
        $h .= '<section class="panel flush">' . gx_todo_table($id, array_slice($list, ($page - 1) * $per, $per), ($page - 1) * $per + 1) . '</section>';
        if ($pages > 1) {
            $h .= '<nav class="pager">';
            for ($i = 1; $i <= $pages; $i++) {
                $h .= '<a href="' . e(url('/sites/' . $id . '/todo', array_filter(['f' => $f ?: null, 'p' => $i > 1 ? $i : null]))) . '"' . ($i === $page ? ' class="on"' : '') . '>' . $i . '</a>';
            }
            $h .= '</nav>';
        }
        $h .= '<p class="hint">Chip xanh: cơ hội từ Search Console. Chip đỏ / cam / xám: lỗi kỹ thuật mức Cao / Trung bình / Thấp; viền nét đứt là thực hành ngành (Google không xác nhận ảnh hưởng thứ hạng). ↺: đã đánh dấu xử lý nhưng lần quét sau vẫn còn. “mới”: lỗi mới phát sinh so với lần quét trước. Bấm chip để xem cách xử lý.</p>';
    }
    site_frame($site, '/todo', $h);
}

/* ---------- Tab Tổng quan ---------- */

/** v0.23.0: cảnh báo lỗi mức Cao mới của lần quét gần nhất (kể cả lần tự quét mỗi 7 ngày), tới khi bấm "Đã xem". */
function gx_new_high_banner(int $id): string
{
    $nh = Scans::newHigh($id);
    if (!$nh) {
        return '';
    }
    $items = '';
    foreach (array_slice($nh['list'], 0, 5) as [$path, $code]) {
        $items .= '<li><a href="' . e(url('/sites/' . $id . '/issues', ['code' => $code])) . '">' . e(issue_title((string) $code, 3)) . '</a> <span class="muted">' . e((string) $path) . '</span></li>';
    }
    return '<section class="panel gx-newhigh" role="alert"><div class="panelhead"><h2>' . icon('alert') . 'Lần quét ' . fmt_date($nh['scan']['finished_at']) . ' có ' . $nh['n'] . ' lỗi mức Cao mới</h2>'
        . '<form method="post" action="' . e(url('/sites/' . $id . '/seen-high')) . '">' . csrf_field() . '<button class="btn quiet">Đã xem</button></form></div>'
        . '<ul class="plain">' . $items . '</ul>' . ($nh['n'] > 5 ? '<p class="hint">và ' . ($nh['n'] - 5) . ' lỗi khác.</p>' : '')
        . '<p><a href="' . e(url('/sites/' . $id . '/scans/' . $nh['scan']['id'])) . '">So với lần quét trước</a></p></section>';
}

function page_site(int $id): void
{
    $site = own_site($id);
    $st   = site_stats($id);
    $cat  = Checks::catalog();
    $gsc  = gx_gsc_state($site);
    $h    = scan_panel($id, $st) . gx_new_high_banner($id);

    if ($gsc === 'ready') {
        $k    = gi_site_kpis($id);
        $w    = $k['window'];
        $sum  = gi_summary($id);
        $h   .= '<section class="panel"><div class="panelhead"><h2>Hiệu suất trên Google</h2><span class="hint">28 ngày ' . e(gx_dlabel($w['cur'][0], true)) . ' – ' . e(gx_dlabel($w['cur'][1], true)) . ', so với 28 ngày trước</span></div>'
            . gx_kpis($k) . gx_chart(gx_weekly(gi_site_days($id)), [], 'Lượt nhấp và hiển thị theo tuần, 16 tháng') . '</section>';
        $h   .= '<section class="panel"><div class="panelhead"><h2>Cơ hội từ Google</h2><a href="' . e(url('/sites/' . $id . '/insights')) . '">Xem tất cả</a></div>' . gx_opportunity_cards($id, $sum)
            . '<p class="hint">“+~ nhấp”: lượt nhấp có thể có thêm mỗi 28 ngày nếu xử lý (ước tính theo tỷ lệ nhấp thường gặp ở từng vị trí).</p></section>';
    } elseif ($gsc === 'loading') {
        $h .= gx_loading_panel($site);
    } else {
        $h .= gx_connect_panel();
    }
    $todo = gi_todo($id);
    if ($todo) {
        $h .= '<section class="panel gx-todopanel"><div class="panelhead"><h2>Việc nên làm trước</h2><a href="' . e(url('/sites/' . $id . '/todo')) . '">Xem đủ ' . gx_n(count($todo)) . ' trang</a></div>'
            . '<p class="hint">' . ($gsc === 'ready' ? 'Xếp theo mức ảnh hưởng: trang nhiều lượt nhấp, hiển thị và lỗi nặng lên đầu.' : 'Chưa có số liệu Search Console nên xếp theo mức lỗi.') . '</p>'
            . gx_todo_table($id, array_slice($todo, 0, 8)) . '</section>';
    }

    $h .= '<div class="cols"><section class="panel"><div class="panelhead"><h2>Lỗi kỹ thuật theo loại</h2><a href="' . e(url('/sites/' . $id . '/issues')) . '">Toàn bộ audit kỹ thuật</a></div>';
    if ($st['issues']) {
        $h .= '<ul class="todo">';
        foreach (array_slice($st['issues'], 0, 7) as $i) {
            $c  = $cat[$i['code']] ?? [1, 'practice', $i['code'], ''];
            $h .= '<li class="s' . (int) $i['severity'] . '"><a href="' . e(url('/sites/' . $id . '/issues', ['code' => $i['code']])) . '"><span class="t">' . e(issue_title($i['code'], (int) $i['severity'])) . ($i['redo'] ? ' ' . status_chip('redo') : ($i['doing'] ? ' ' . status_chip('doing') : '')) . '</span><span class="d">' . e($c[3]) . '</span></a><b>' . (int) $i['c'] . '<small>trang</small></b></li>';
        }
        $h .= '</ul>';
    } else {
        $h .= '<p class="muted">' . ($st['crawled'] ? ($st['groups'] ? 'Không còn lỗi nào cần xử lý.' : 'Không phát hiện lỗi nào trong các mục kiểm tra.') : 'Chưa có dữ liệu. Kết quả hiện ra khi lượt quét đầu tiên xong.') . '</p>';
    }
    if ($st['waiting'] || $st['accepted']) {
        $h .= '<p class="hint decided">' . ($st['waiting'] ? '<a href="' . e(url('/sites/' . $id . '/issues', ['f' => 'done'])) . '">' . $st['waiting'] . ' lỗi đã xử lý</a>, chờ quét lại để xác nhận. ' : '') . ($st['accepted'] ? '<a href="' . e(url('/sites/' . $id . '/issues', ['f' => 'skip'])) . '">' . $st['accepted'] . ' lỗi không xử lý</a>, có ghi lý do.' : '') . '</p>';
    }
    $h .= '<h3 class="gx-sub">Khả năng index của ' . (int) $st['total'] . ' URL</h3>' . coverage_bar($st, $id) . '<p class="hint">' . ($st['gsc_checked'] ? 'Google đã index <b>' . $st['gsc_indexed'] . '</b> trên ' . $st['gsc_checked'] . ' URL đã hỏi.' : '“Index được”: trang đủ điều kiện để Google lập chỉ mục.') . '</p></section>';

    $last  = Scans::latest($id);
    $delta = $last ? scan_delta($last) : '';
    $h    .= '<div class="stack"><section class="panel scorebox"><h2>Điểm audit kỹ thuật <small class="muted">tham khảo</small></h2><p class="score"><b>' . ($st['score'] === null ? '–' : $st['score']) . '</b><span>/100</span></p><p class="hint">Tỷ lệ trang đã quét không có lỗi mức cao hoặc trung bình. Chỉ để nhìn nhanh; thước đo chính là lượt nhấp và thứ hạng trên Google.</p>' . ($delta !== '' ? '<p class="hint">So với lần quét trước: ' . $delta . '. <a href="' . e(url('/sites/' . $id . '/scans/' . $last['id'])) . '">Chi tiết</a></p>' : '') . '</section>';
    $h .= gx_ga_panel($site);
    $h .= gx_speed_panel($id);
    if ($gsc === 'ready') {
        $h .= '<section class="panel"><h2>Quốc gia</h2>' . gx_bars(gx_country_rows(array_values(gi_dims($id, 'country'))), 6) . '</section><section class="panel"><h2>Thiết bị</h2>' . gx_bars(gx_device_rows(gi_dims($id, 'device'))) . '</section>';
    }
    $h .= '<section class="panel"><h2>Search Console</h2>';
    if ($site['gsc_property'] !== '') {
        $h .= '<p><span class="chip ok">' . icon('check') . 'Đã kết nối</span></p><p class="hint">' . e($site['gsc_property']) . '<br>Số liệu cập nhật: ' . fmt_date($site['gsc_data_at'] ?? null) . '</p><p><a href="' . e(url('/google')) . '">Đổi hoặc gỡ kết nối</a></p>';
    } else {
        $h .= '<p><a class="btn quiet" href="' . e(url('/google')) . '">' . icon('google') . 'Kết nối Search Console</a></p>';
    }
    $h .= '</section><section class="panel"><h2>Báo cáo cho khách</h2><p class="hint">Link chỉ xem, không cần đăng nhập.</p><div class="copyrow"><input readonly id="report-link" value="' . e(url('/r/' . $site['report_token'])) . '" aria-label="Link báo cáo"><button type="button" class="btn quiet" data-copy="report-link">Chép</button></div><p><a href="' . e(url('/r/' . $site['report_token'])) . '" target="_blank" rel="noopener">Mở báo cáo</a></p><form method="post" action="' . e(url('/sites/' . $id . '/token')) . '" data-confirm="Tạo link mới? Link cũ sẽ không mở được nữa.">' . csrf_field() . '<button class="textbtn">Thu hồi link này và tạo link mới</button></form></section></div></div>';

    $full  = (int) $st['total'] >= (int) $site['max_urls'];
    $limit = current_user()['is_admin']
        ? '<form method="post" action="' . e(url('/sites/' . $id . '/limit')) . '" class="limitform">' . csrf_field() . '<label for="max-urls">Giới hạn URL mỗi lần quét</label><input id="max-urls" type="number" name="max_urls" min="50" max="' . (int) cfg('max_urls_limit', 5000) . '" step="50" value="' . (int) $site['max_urls'] . '"><button class="btn quiet">Lưu</button></form>'
        : '<span class="hint">Giới hạn ' . (int) $site['max_urls'] . ' URL mỗi lần quét.</span>';
    $h    .= crawl_files_panel($site) . scope_panel($site) . '<section class="panel foot"><div><span class="hint">Sitemap đọc lúc ' . fmt_date($site['last_sitemap_at']) . '.' . ($full ? ' <b>Website đã chạm giới hạn ' . (int) $site['max_urls'] . ' URL</b>, nên có trang chưa được quét; tăng giới hạn rồi quét lại để quét hết.' : '') . '</span>' . $limit . '</div><form method="post" action="' . e(url('/sites/' . $id . '/delete')) . '" data-confirm="Xoá website này và toàn bộ dữ liệu của nó?">' . csrf_field() . '<button class="textbtn danger">Xoá website</button></form></section>';
    site_frame($site, '', $h, rescan_form($id));
}

/* ---------- Tab Cơ hội từ Google ---------- */

function page_insights(int $id): void
{
    $site = own_site($id);
    $gsc  = gx_gsc_state($site);
    if ($gsc !== 'ready') {
        site_frame($site, '/insights', $gsc === 'loading' ? gx_loading_panel($site) : gx_connect_panel());
        return;
    }
    $sum = gi_summary($id);
    $i   = (string) ($_GET['i'] ?? '');
    if (!isset(GI_CATS[$i])) {
        $i = 'decay';
        foreach ($sum as $k => [$n]) {
            if ($n > 0) {
                $i = $k;
                break;
            }
        }
    }
    $r = $i === 'links' ? gi_links($id) : ('gi_' . $i)($id);
    if (($_GET['export'] ?? '') === 'csv') {
        gx_export($site, $i, $r);
    }
    [$title, $desc, $todo] = GI_CATS[$i];
    $nav = '<nav class="gi-nav" aria-label="Nhóm phân tích">';
    foreach (GI_GROUPS as $g => $gname) {
        $nav .= '<p class="gi-ng gi-ng-' . $g . '">' . e($gname) . '</p>';
        foreach (GI_CATS as $k => [$t, , , $grp]) {
            if ($grp === $g) {
                $nav .= '<a href="' . e(url('/sites/' . $id . '/insights', ['i' => $k])) . '"' . ($k === $i ? ' class="on" aria-current="page"' : '') . '><span>' . e($t) . '</span>' . (!empty($sum[$k][2]) ? '<b class="z" title="Chưa tính được">–</b>' : '<b class="' . ($sum[$k][0] ? '' : 'z') . '">' . gx_n($sum[$k][0]) . '</b>') . '</a>';
            }
        }
    }
    $nav .= '</nav>';
    $w    = gi_window($id);
    $body = '<div class="gi-head"><div><h2>' . e($title) . '</h2><p>' . e($desc) . '</p></div><a class="btn quiet" href="' . e(url('/sites/' . $id . '/insights', ['i' => $i, 'export' => 'csv'])) . '">Xuất CSV</a></div>'
        . '<div class="gi-todo"><b>Cách xử lý:</b> ' . e($todo) . '</div>'
        . '<p class="hint">Số liệu Search Console 28 ngày ' . e(gx_dlabel($w['cur'][0], true)) . ' – ' . e(gx_dlabel($w['cur'][1], true)) . ', cập nhật ' . fmt_date($site['gsc_data_at']) . '.</p>'
        . gx_insight_table($id, $i, $r);
    site_frame($site, '/insights', '<div class="gi-layout">' . $nav . '<div class="gi-main">' . $body . '</div></div>');
}

/** Bảng của từng nhóm. */
function gx_insight_table(int $id, string $i, array $r): string
{
    $items = $r['items'];
    if (!$items && !empty($r['empty'])) {
        $g = $r['empty'];
        return '<section class="panel empty gi-gap"><h2>' . e($g['title']) . '</h2><p>' . e($g['text']) . '</p>'
            . ($g['steps'] ? '<ol class="howto">' . implode('', array_map(fn($s) => '<li>' . e($s) . '</li>', $g['steps'])) . '</ol>' : '')
            . '<p><a class="btn quiet" href="' . e(url('/sites/' . $id)) . '">Mở ô Google Analytics 4 ở Tổng quan</a></p></section>';
    }
    if (!$items && !($r['canon'] ?? [])) {
        return '<section class="panel empty"><h2>Không có mục nào</h2><p>Website không có vấn đề ở nhóm này theo số liệu hiện tại.</p></section>';
    }
    $t  = fn(string $head) => '<section class="panel flush"><table class="gi-table" data-sort-table><thead><tr>' . $head . '</tr></thead><tbody>';
    $th = fn(string $l, string $type = 'num', string $cls = 'num') => '<th class="' . $cls . '" data-sort="' . $type . '">' . $l . '</th>';
    $end = '</tbody></table></section>';
    $max = 300;
    $more = count($items) > $max ? '<p class="hint">Hiện ' . $max . ' / ' . gx_n(count($items)) . ' mục đầu. Xuất CSV để xem đủ.</p>' : '';
    $items = array_slice($items, 0, $max);
    $h  = '';
    switch ($i) {
        case 'conv':
            $h = $t('<th>Trang đích</th>' . $th('Phiên tự nhiên 28 ngày') . $th('Phiên tương tác') . $th('Sự kiện chính') . $th('Ước tính nếu chuyển đổi bằng trung bình'));
            foreach ($items as $p) {
                $h .= '<tr>' . gx_url($id, (string) ($p['url'] ?? $p['path']), $p['url_id'] ? (int) $p['url_id'] : null, (string) ($p['title'] ?? '')) . '<td class="num" data-v="' . (int) $p['os'] . '"><b>' . gx_n((int) $p['os']) . '</b> ' . gx_delta((int) $p['os'], (int) $p['os_prev']) . '</td>'
                    . '<td class="num" data-v="' . (int) $p['oe'] . '">' . gx_n((int) $p['oe']) . '</td><td class="num"><b class="bad-text">0</b></td><td class="num" data-v="' . $p['lost'] . '">~' . gx_n($p['lost']) . '</td></tr>';
            }
            return '<p class="hint">Số liệu Google Analytics 4, kênh Organic Search, theo trang đích.</p>' . $h . $end . $more;
        case 'convrank':
            $h = $t('<th>Trang</th>' . $th('Vị trí') . $th('Hiển thị') . $th('Phiên tự nhiên') . $th('Sự kiện chính') . $th('Tỷ lệ chuyển đổi'));
            foreach ($items as $p) {
                $h .= '<tr>' . gx_url($id, (string) ($p['url'] ?? $p['page']), $p['url_id'] ? (int) $p['url_id'] : null, (string) ($p['title'] ?? '')) . '<td class="num" data-v="' . (-$p['position']) . '">' . gx_pos($p['position']) . '</td><td class="num" data-v="' . $p['impressions'] . '">' . gx_n($p['impressions']) . '</td>'
                    . '<td class="num" data-v="' . (int) $p['os'] . '">' . gx_n((int) $p['os']) . '</td><td class="num" data-v="' . (float) $p['ok'] . '"><b>' . gx_n((float) $p['ok']) . '</b></td><td class="num" data-v="' . ((float) $p['ok'] / max(1, (int) $p['os'])) . '">' . gx_pct((float) $p['ok'] / max(1, (int) $p['os'])) . '</td></tr>';
            }
            return $h . $end . $more;
        case 'decay':
            $h = $t('<th>Trang</th>' . $th('Nhấp 28 ngày') . $th('Trước đó') . $th('Thay đổi') . $th('Hiển thị') . $th('Vị trí') . $th('Nhấp 90 ngày'));
            foreach ($items as $p) {
                $h .= '<tr>' . gx_url($id, $p['page'], $p['url_id'] ? (int) $p['url_id'] : null, $p['title']) . '<td class="num" data-v="' . $p['clicks'] . '"><b>' . gx_n($p['clicks']) . '</b></td><td class="num" data-v="' . $p['clicks_prev'] . '">' . gx_n($p['clicks_prev']) . '</td>'
                    . '<td class="num" data-v="' . (gi_pct($p['clicks'], $p['clicks_prev']) ?? 0) . '">' . gx_delta($p['clicks'], $p['clicks_prev']) . '</td><td class="num" data-v="' . $p['impressions'] . '">' . gx_n($p['impressions']) . ' ' . gx_delta($p['impressions'], $p['impr_prev']) . '</td>'
                    . '<td class="num" data-v="' . (-(float) $p['position']) . '">' . gx_pos($p['position'] === null ? null : (float) $p['position']) . ' ' . gx_delta($p['position'] === null ? null : (float) $p['position'], $p['pos_prev'] === null ? null : (float) $p['pos_prev'], true, true) . '</td>'
                    . '<td class="num" data-v="' . $p['clicks_90'] . '">' . gx_n($p['clicks_90']) . '<small class="cellnote">trước: ' . gx_n($p['clicks_90p']) . '</small></td></tr>';
            }
            return $h . $end . $more;
        case 'ctr':
            $h = $t('<th>Trang · title hiện tại</th>' . $th('Hiển thị') . $th('Vị trí') . $th('CTR') . $th('CTR thường gặp') . $th('+ nhấp có thể'));
            foreach ($items as $p) {
                $h .= '<tr>' . gx_url($id, $p['page'], $p['url_id'] ? (int) $p['url_id'] : null, ($p['title'] ? $p['title'] . ' (' . mb_strlen((string) $p['title']) . ' ký tự)' : '')) . '<td class="num" data-v="' . $p['impressions'] . '">' . gx_n($p['impressions']) . '</td><td class="num" data-v="' . (-(float) $p['position']) . '">' . gx_pos((float) $p['position']) . '</td>'
                    . '<td class="num" data-v="' . $p['ctr'] . '"><b class="bad-text">' . gx_pct((float) $p['ctr']) . '</b></td><td class="num" data-v="' . $p['expected'] . '">' . gx_pct($p['expected']) . '</td><td class="num" data-v="' . $p['gain'] . '"><b>+' . gx_n($p['gain']) . '</b></td></tr>';
            }
            return $h . $end . $more;
        case 'near':
            $h = $t('<th data-sort="text">Từ khóa</th><th>Trang</th>' . $th('Vị trí') . $th('Hiển thị') . $th('Nhấp') . $th('+ nhấp nếu lên top 3'));
            foreach ($items as $q) {
                $h .= '<tr><td data-v="' . e($q['keyword']) . '"><b>' . e($q['keyword']) . '</b></td>' . gx_url_any($id, (string) $q['page']) . '<td class="num" data-v="' . (-(float) $q['position']) . '">' . gx_pos((float) $q['position']) . '</td>'
                    . '<td class="num" data-v="' . $q['impressions'] . '">' . gx_n($q['impressions']) . '</td><td class="num" data-v="' . $q['clicks'] . '">' . gx_n($q['clicks']) . '</td><td class="num" data-v="' . $q['gain'] . '"><b>+' . gx_n($q['gain']) . '</b></td></tr>';
            }
            return $h . $end . $more;
        case 'gap':
            $kinds = ['missing' => ['Thiếu chữ', 'bad'], 'scattered' => ['Có chữ nhưng rời rạc', 'warn'], 'head' => ['Chưa có ở title / H1', 'warn']];
            $h = $t('<th data-sort="text">Từ khóa</th><th>Trang</th><th>Tình trạng</th>' . $th('Hiển thị') . $th('Vị trí'));
            foreach ($items as $q) {
                [$lab, $cls] = $kinds[$q['kind']];
                $h .= '<tr><td data-v="' . e($q['keyword']) . '"><b>' . e($q['keyword']) . '</b>' . ($q['miss'] ? '<small class="cellnote">Thiếu: ' . e(implode(', ', $q['miss'])) . '</small>' : '') . '</td>' . gx_url($id, $q['url'], $q['url_id'], $q['title'])
                    . '<td><span class="gflag ' . $cls . '">' . $lab . '</span></td><td class="num" data-v="' . $q['impressions'] . '">' . gx_n($q['impressions']) . '</td><td class="num" data-v="' . (-(float) $q['position']) . '">' . gx_pos((float) $q['position']) . '</td></tr>';
            }
            return '<p class="hint">“Thiếu chữ”: nội dung, title và H1 không có một số chữ của từ khóa. “Có chữ nhưng rời rạc”: các chữ có nhưng không đứng liền thành cụm. “Chưa có ở title / H1”: từ khóa chính của trang có trong bài nhưng chưa ở title hay H1. So khớp không phân biệt dấu.</p>' . $h . $end . $more;
        case 'zero':
            $h = $t('<th>Trang</th><th>Google</th>' . $th('Số từ') . $th('Link nội bộ tới') . '<th>Gợi ý</th>');
            foreach ($items as $u) {
                $tip = (int) $u['words'] < 300 ? 'Nội dung mỏng (' . (int) $u['words'] . ' từ): viết thêm hoặc gộp bài' : ((int) $u['inlinks'] <= 1 ? 'Gần như không có link nội bộ trỏ tới: thêm link từ bài liên quan' : 'Xem lại chủ đề: có ai tìm từ khóa này không');
                $h  .= '<tr>' . gx_url($id, $u['url'], (int) $u['url_id'], $u['title']) . '<td>' . ($u['gsc_verdict'] ? ($u['gsc_verdict'] === 'PASS' ? '<span class="st ok">Đã index</span>' : '<span class="st bad">' . e(gsc_explain((string) $u['gsc_coverage'], $u)[0]) . '</span>') : '<span class="muted">Chưa hỏi</span>') . '</td>'
                    . '<td class="num" data-v="' . (int) $u['words'] . '">' . gx_n((int) $u['words']) . '</td><td class="num" data-v="' . (int) $u['inlinks'] . '">' . (int) $u['inlinks'] . '</td><td class="hint">' . e($tip) . '</td></tr>';
            }
            return $h . $end . $more;
        case 'noindex':
            foreach ($items as $title => $g) {
                $go = $g['stale'] ? '<a class="btn quiet" href="' . e(url('/sites/' . $id . '/indexing', ['f' => 'stale'])) . '">' . icon('link') . 'Mở trong Nạp index</a>' : '';
                $h .= '<section class="panel flush gi-group' . ($g['stale'] ? ' gi-stale' : '') . '"><div class="panelhead pad"><h3>' . e($title) . ' <span class="muted">(' . count($g['items']) . ')</span></h3>' . $go . '</div><p class="gi-advice">' . e($g['advice']) . '</p><table class="gi-table" data-sort-table><thead><tr><th>Trang</th><th>Google thu thập lần cuối</th><th class="num">Link nội bộ tới</th><th>Sitemap</th></tr></thead><tbody>';
                foreach (array_slice($g['items'], 0, 100) as $u) {
                    $h .= '<tr>' . gx_url($id, $u['url'], (int) $u['url_id'], $u['title']) . '<td>' . fmt_date($u['gsc_last_crawl']) . '</td><td class="num">' . (int) $u['inlinks'] . '</td><td>' . ($u['in_sitemap'] ? 'Có' : '<span class="st bad">Không</span>') . '</td></tr>';
                }
                $h .= '</tbody></table></section>';
            }
            if ($r['canon']) {
                $h .= '<section class="panel flush gi-group"><div class="panelhead pad"><h3>Google chọn canonical khác với khai báo <span class="muted">(' . count($r['canon']) . ')</span></h3></div><p class="gi-advice">Google coi trang khác là bản chính. Nếu hai trang không thật sự giống nhau, làm nội dung khác biệt hơn và trỏ link nội bộ về đúng trang muốn lên Google.</p><table class="gi-table" data-sort-table><thead><tr><th>Trang</th><th>Canonical khai báo</th><th>Canonical Google chọn</th></tr></thead><tbody>';
                foreach (array_slice($r['canon'], 0, 200) as $u) {
                    $h .= '<tr>' . gx_url($id, $u['url'], (int) $u['url_id'], $u['title']) . '<td class="hint">' . e(url_label($u['canonical'] ?: $u['url'], 60)) . '</td><td class="hint">' . e(url_label((string) $u['gsc_canonical'], 60)) . '</td></tr>';
                }
                $h .= '</tbody></table></section>';
            }
            return $h;
        case 'schema':
            $h = $t('<th>Trang</th><th>Loại Google đọc được</th><th>Lỗi / cảnh báo</th>');
            foreach ($items as $u) {
                $list = '';
                foreach (array_slice($u['issues'], 0, 6) as [$type, $sev, $msg]) {
                    $list .= '<li><span class="gflag ' . ($sev === 'ERROR' ? 'bad' : 'warn') . '">' . ($sev === 'ERROR' ? 'Lỗi' : 'Cảnh báo') . '</span> ' . e($type) . ': ' . e($msg) . '</li>';
                }
                $h .= '<tr>' . gx_url($id, $u['url'], (int) $u['url_id'], $u['title']) . '<td>' . e(implode(', ', array_unique($u['types']))) . '</td><td><ul class="gi-issues">' . ($list ?: '<li>Kết luận: ' . e((string) $u['gsc_rich_verdict']) . '</li>') . '</ul></td></tr>';
            }
            return $h . $end . $more;
        case 'device':
            $h = $t('<th>Trang</th>' . $th('Vị trí điện thoại') . $th('Vị trí máy tính') . $th('Chênh') . $th('Hiển thị điện thoại') . $th('Hiển thị máy tính'));
            foreach ($items as $p) {
                $h .= '<tr>' . gx_url($id, (string) $p['page'], $p['url_id'] ? (int) $p['url_id'] : null, $p['title'] ?? '') . '<td class="num"><b class="bad-text">' . gx_pos((float) $p['m']['position']) . '</b></td><td class="num">' . gx_pos((float) $p['d']['position']) . '</td>'
                    . '<td class="num" data-v="' . $p['diff'] . '">+' . number_format($p['diff'], 1, ',', '.') . '</td><td class="num">' . gx_n((int) $p['m']['impressions']) . '</td><td class="num">' . gx_n((int) $p['d']['impressions']) . '</td></tr>';
            }
            return $h . $end . $more;
        case 'cannibal':
            foreach ($items as $c) {
                $h .= '<section class="panel gi-cannibal"><div class="panelhead"><h3>' . e($c['keyword']) . '</h3><span class="hint">' . gx_n($c['total']) . ' hiển thị, ' . gx_n($c['clicks']) . ' nhấp, ' . count($c['pages']) . ' trang</span></div><table class="gi-table" data-sort-table><thead><tr><th>Trang</th><th class="num">Hiển thị</th><th class="num">Tỷ lệ</th><th class="num">Vị trí</th><th class="num">Nhấp</th></tr></thead><tbody>';
                foreach ($c['pages'] as $j => $q) {
                    $h .= '<tr>' . gx_url_any($id, (string) $q['page'], $j === 0 ? 'Nhiều lượt hiển thị nhất' : '') . '<td class="num">' . gx_n($q['impressions']) . '</td><td class="num">' . round(100 * $q['impressions'] / max(1, $c['total'])) . '%</td><td class="num">' . gx_pos((float) $q['position']) . '</td><td class="num">' . gx_n($q['clicks']) . '</td></tr>';
                }
                $h .= '</tbody></table></section>';
            }
            return $h . $more;
        case 'links':
            $h = $t('<th>Trang cần thêm link</th><th>Từ khóa chính</th>' . $th('Hiển thị') . $th('Link nội bộ tới') . '<th>Gợi ý đặt link từ</th>');
            foreach ($items as $p) {
                $src = '';
                foreach ($p['sources'] as $s) {
                    $src .= '<li><a href="' . e(url('/sites/' . $id . '/url/' . $s['id'])) . '">' . e(url_label($s['url'], 48)) . '</a></li>';
                }
                $h .= '<tr>' . gx_url($id, $p['page'], (int) $p['url_id'], $p['title']) . '<td>' . e($p['keyword']) . '</td><td class="num" data-v="' . $p['impressions'] . '">' . gx_n($p['impressions']) . '</td><td class="num" data-v="' . (int) $p['inlinks'] . '"><b class="bad-text">' . (int) $p['inlinks'] . '</b></td>'
                    . '<td>' . ($src !== '' ? '<ul class="gi-src">' . $src . '</ul>' : '<span class="hint">Chưa thấy bài nào nhắc tới từ khóa; đặt link từ chuyên mục hoặc bài cùng chủ đề.</span>') . '</td></tr>';
            }
            return '<p class="hint">Trang có từ 100 lượt hiển thị trở lên nhưng chỉ có tối đa 3 link nội bộ trỏ tới. Gợi ý là các trang có nhắc cụm từ khóa chính nhưng chưa đặt link về.</p>' . $h . $end;
        case 'media':
            $h = $t('<th>Trang</th>' . $th('Discover nhấp') . $th('Discover hiển thị') . $th('News nhấp') . $th('Hình ảnh nhấp') . $th('Hình ảnh hiển thị') . '<th>Ảnh thiếu alt</th>');
            foreach ($items as $p) {
                $h .= '<tr>' . gx_url($id, $p['page'], $p['url_id'] ? (int) $p['url_id'] : null, $p['title']) . '<td class="num">' . gx_n($p['disc_clicks']) . '</td><td class="num">' . gx_n($p['disc_impr']) . '</td><td class="num">' . gx_n($p['news_clicks']) . '</td><td class="num">' . gx_n($p['img_clicks']) . '</td><td class="num">' . gx_n($p['img_impr']) . '</td>'
                    . '<td>' . ($p['img_impr'] > 0 && (int) $p['images_no_alt'] > 0 ? '<span class="gflag bad">' . (int) $p['images_no_alt'] . ' ảnh</span>' : '<span class="muted">–</span>') . '</td></tr>';
            }
            return $h . $end . $more;
        case 'speed':
            $h = ($r['median'] !== null ? '<div class="gi-stat"><b>' . (int) $r['median'] . ' ngày</b><span>trung vị từ lúc tool thấy bài tới lượt hiển thị đầu tiên trên Google</span></div>' : '')
                . $t('<th>Trang</th><th data-sort="text">Tool thấy bài</th><th data-sort="text">Hiển thị đầu tiên</th>' . $th('Sau (ngày)') . '<th data-sort="text">Nhấp đầu tiên</th>' . $th('Sau hiển thị (ngày)') . $th('Nhấp 28 ngày'));
            foreach ($items as $p) {
                $h .= '<tr>' . gx_url($id, $p['page'], $p['url_id'] ? (int) $p['url_id'] : null, $p['title']) . '<td data-v="' . e((string) $p['seen']) . '">' . ($p['seen'] ? e(gx_dlabel($p['seen'], true)) : '<span class="muted">trước v0.16</span>') . '</td>'
                    . '<td data-v="' . e($p['first_day']) . '">' . e(gx_dlabel($p['first_day'], true)) . '</td><td class="num" data-v="' . ($p['to_impr'] ?? '') . '">' . ($p['to_impr'] ?? '–') . '</td>'
                    . '<td data-v="' . e((string) $p['first_click_day']) . '">' . ($p['first_click_day'] ? e(gx_dlabel($p['first_click_day'], true)) : '<span class="muted">chưa có</span>') . '</td><td class="num" data-v="' . ($p['to_click'] ?? '') . '">' . ($p['to_click'] ?? '–') . '</td><td class="num" data-v="' . $p['clicks'] . '">' . gx_n($p['clicks']) . '</td></tr>';
            }
            return '<p class="hint">Chỉ gồm trang có lượt hiển thị đầu tiên trong 180 ngày qua. “Tool thấy bài” là ngày lần quét đầu tiên gặp URL (gần với ngày đăng nếu website được quét hằng tuần).</p>' . $h . $end . $more;
        case 'changes':
            $wl = ['title' => 'Title', 'h1' => 'H1', 'desc' => 'Mô tả', 'content' => 'Nội dung'];
            $h  = $t('<th>Trang</th><th data-sort="text">Ngày đổi</th><th>Đã đổi</th>' . $th('Nhấp / ngày trước') . $th('Sau') . $th('Vị trí trước') . $th('Sau'));
            foreach ($items as $c) {
                $what = '';
                foreach ($c['what'] as [$wk, $old, $new]) {
                    $what .= '<li><b>' . e($wl[$wk] ?? $wk) . '</b>' . ($wk === 'content' ? ': ' . e($old) . ' → ' . e($new) : '<span class="hint"> “' . e(short($old, 60)) . '” → “' . e(short($new, 60)) . '”</span>') . '</li>';
                }
                [$bc, , $bp] = $c['before'];
                $a = $c['after'];
                $h .= '<tr>' . gx_url($id, $c['url'], $c['url_id'], $c['title']) . '<td data-v="' . e($c['day']) . '">' . e(gx_dlabel($c['day'], true)) . '</td><td><ul class="gi-issues">' . $what . '</ul></td>'
                    . '<td class="num">' . number_format($bc, 1, ',', '.') . '</td><td class="num">' . ($a ? number_format($a[0], 1, ',', '.') . ' ' . gx_delta($a[0], $bc) : '<span class="hint">chờ ' . max(0, 7 - (int) $c['after_days']) . ' ngày nữa</span>') . '</td>'
                    . '<td class="num">' . gx_pos($bp) . '</td><td class="num">' . ($a ? gx_pos($a[2]) . ' ' . gx_delta($a[2], $bp, true, true) : '–') . '</td></tr>';
            }
            return '<p class="hint">So trung bình mỗi ngày của 28 ngày trước ngày đổi với tối đa 28 ngày sau (cần ít nhất 7 ngày sau). Traffic còn chịu ảnh hưởng của mùa vụ và cập nhật thuật toán; xem cùng biểu đồ ở trang chi tiết.</p>' . $h . $end . $more;
    }
    return '';
}

/** Ô URL từ địa chỉ trang Search Console (tìm trang đã quét để dẫn vào chi tiết). */
function gx_url_any(int $siteId, string $page, string $note = ''): string
{
    static $map = [];
    $map[$siteId] ??= array_column(rows('SELECT id, url_hash, title FROM urls WHERE site_id = ?', [$siteId]), null, 'url_hash');
    $u = $map[$siteId][gd_hash($page)] ?? null;
    return gx_url($siteId, $page, $u ? (int) $u['id'] : null, $note !== '' ? $note : ($u['title'] ?? ''));
}

/** Xuất CSV một nhóm. */
function gx_export(array $site, string $i, array $r): never
{
    $rows = [];
    $u    = fn($x) => (string) ($x['page'] ?? $x['url'] ?? '');
    switch ($i) {
        case 'conv':
            $rows[] = ['URL / đường dẫn', 'Title', 'Phiên tự nhiên 28 ngày', 'Phiên 28 ngày trước', 'Phiên tương tác', 'Ước tính chuyển đổi'];
            foreach ($r['items'] as $p) {
                $rows[] = [$p['url'] ?? $p['path'], $p['title'] ?? '', $p['os'], $p['os_prev'], $p['oe'], $p['lost']];
            }
            break;
        case 'convrank':
            $rows[] = ['URL', 'Title', 'Vị trí', 'Hiển thị', 'Phiên tự nhiên', 'Sự kiện chính'];
            foreach ($r['items'] as $p) {
                $rows[] = [$p['url'] ?? $p['page'], $p['title'] ?? '', $p['position'], $p['impressions'], $p['os'], $p['ok']];
            }
            break;
        case 'decay':
            $rows[] = ['URL', 'Title', 'Nhấp 28 ngày', 'Nhấp 28 ngày trước', 'Hiển thị', 'Hiển thị trước', 'Vị trí', 'Vị trí trước', 'Nhấp 90 ngày', 'Nhấp 90 ngày trước'];
            foreach ($r['items'] as $p) {
                $rows[] = [$p['page'], $p['title'], $p['clicks'], $p['clicks_prev'], $p['impressions'], $p['impr_prev'], $p['position'], $p['pos_prev'], $p['clicks_90'], $p['clicks_90p']];
            }
            break;
        case 'ctr':
            $rows[] = ['URL', 'Title', 'Hiển thị', 'Vị trí', 'CTR', 'CTR thường gặp', 'Nhấp có thể thêm'];
            foreach ($r['items'] as $p) {
                $rows[] = [$p['page'], $p['title'], $p['impressions'], $p['position'], round($p['ctr'] * 100, 2) . '%', round($p['expected'] * 100, 1) . '%', $p['gain']];
            }
            break;
        case 'near': case 'gap':
            $rows[] = ['Từ khóa', 'URL', 'Hiển thị', 'Nhấp', 'Vị trí', $i === 'near' ? 'Nhấp có thể thêm' : 'Tình trạng'];
            foreach ($r['items'] as $q) {
                $rows[] = [$q['keyword'], $u($q), $q['impressions'], $q['clicks'], $q['position'], $i === 'near' ? $q['gain'] : $q['kind'] . ($q['miss'] ? ' (thiếu: ' . implode(', ', $q['miss']) . ')' : '')];
            }
            break;
        case 'cannibal':
            $rows[] = ['Từ khóa', 'URL', 'Hiển thị', 'Nhấp', 'Vị trí'];
            foreach ($r['items'] as $c) {
                foreach ($c['pages'] as $q) {
                    $rows[] = [$c['keyword'], $q['page'], $q['impressions'], $q['clicks'], $q['position']];
                }
            }
            break;
        case 'noindex':
            $rows[] = ['Lý do', 'URL'];
            foreach ($r['items'] as $title => $g) {
                foreach ($g['items'] as $x) {
                    $rows[] = [$title, $x['url']];
                }
            }
            foreach ($r['canon'] as $x) {
                $rows[] = ['Google chọn canonical khác: ' . $x['gsc_canonical'], $x['url']];
            }
            break;
        case 'links':
            $rows[] = ['URL', 'Từ khóa chính', 'Hiển thị', 'Link nội bộ tới', 'Gợi ý đặt link từ'];
            foreach ($r['items'] as $p) {
                $rows[] = [$p['page'], $p['keyword'], $p['impressions'], $p['inlinks'], implode(' | ', array_column($p['sources'], 'url'))];
            }
            break;
        default:
            $rows[] = ['URL', 'Title'];
            foreach ($r['items'] as $x) {
                $rows[] = [$u($x), (string) ($x['title'] ?? '')];
            }
    }
    session_release();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9.-]+/i', '-', $site['domain']) . '-' . $i . '-' . gmdate('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $row) {
        fputcsv($out, array_map(fn($x) => is_string($x) && preg_match('/^[=+\-@]/', $x) ? "'" . $x : $x, $row), ',', '"', '');
    }
    exit;
}

/**
 * Tiêu đề cột sắp xếp phía máy chủ (bảng có nhiều trang): bấm lần đầu theo chiều mặc định, bấm lại thì đảo chiều.
 * $keep: tham số đang dùng của trang (lọc, tìm); $defDir: chiều mặc định của cột ('desc' cho số liệu, 'asc' cho chữ).
 */
function gx_sort_th(string $path, array $keep, string $key, string $label, string $sort, string $dir, string $defDir = 'desc', string $cls = 'num'): string
{
    $on   = $sort === $key;
    $next = $on ? ($dir === 'desc' ? 'asc' : 'desc') : $defDir;
    $q    = array_merge($keep, ['sort' => $key, 'dir' => $next]);
    unset($q['p']);
    return '<th class="sortable ' . $cls . '"' . ($on ? ' aria-sort="' . ($dir === 'desc' ? 'descending' : 'ascending') . '"' : '') . '><a href="' . e(url($path, $q)) . '" title="Bấm để sắp xếp">' . $label . '</a></th>';
}

/** Chiều sắp xếp từ ?dir= (mặc định theo cột). */
function gx_dir(string $default): string
{
    return in_array($_GET['dir'] ?? '', ['asc', 'desc'], true) ? (string) $_GET['dir'] : $default;
}

/* ---------- Tab Trang ---------- */

function page_urls(int $id): void
{
    $site   = own_site($id);
    $where  = 'u.site_id = ?';
    $params = [$id];
    $f      = (string) ($_GET['f'] ?? '');
    $search = trim((string) ($_GET['s'] ?? ''));
    if (isset($_GET['reason'])) {
        $where   .= ' AND u.indexable = 0 AND u.index_reason = ?';
        $params[] = (string) $_GET['reason'];
    } elseif ($f === 'ok') {
        $where .= ' AND u.indexable = 1';
    } elseif ($f === 'no') {
        $where .= ' AND u.indexable = 0';
    } elseif ($f === 'gno') {
        $where .= " AND u.gsc_checked_at IS NOT NULL AND u.gsc_verdict <> 'PASS'";
    } elseif ($f === 'nomap') {
        $where .= ' AND u.indexable = 1 AND u.in_sitemap = 0';
    } elseif ($f === 'paged') {
        $where .= ' AND u.paged >= 2'; // v0.26.0: trang 2, 3… của các chuỗi phân trang
    } elseif ($f === 'traffic') {
        $where .= ' AND g.clicks > 0';
    } elseif ($f === 'down') {
        $where .= ' AND g.clicks_prev >= 10 AND g.clicks <= 0.7 * g.clicks_prev';
    } elseif ($f === 'zero') {
        $where .= ' AND u.indexable = 1 AND u.crawled_at IS NOT NULL AND (g.impr_90 IS NULL OR g.impr_90 = 0) AND (g.impressions IS NULL OR g.impressions = 0)';
    }
    if ($search !== '') {
        $where   .= ' AND (u.url LIKE ? OR u.title LIKE ?)';
        $like     = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
        $params[] = $like;
        $params[] = $like;
    }
    // Cột sắp xếp: [biểu thức SQL, chiều mặc định]
    $sorts = [
        'url'    => ['u.url', 'asc'],
        'idx'    => ["(CASE WHEN u.crawled_at IS NULL THEN 3 WHEN u.indexable = 0 THEN 2 WHEN u.gsc_checked_at IS NOT NULL AND u.gsc_verdict <> 'PASS' THEN 1 ELSE 0 END)", 'asc'],
        'clicks' => ['COALESCE(g.clicks, 0)', 'desc'],
        'change' => ['(COALESCE(g.clicks, 0) - COALESCE(g.clicks_prev, 0))', 'asc'],
        'impr'   => ['COALESCE(g.impressions, 0)', 'desc'],
        'ctr'    => ['COALESCE(g.ctr, 0)', 'desc'],
        'pos'    => ['COALESCE(g.position, 999)', 'asc'],
        'kw'     => ['topkw', 'asc'],
        'links'  => ['u.inlinks', 'desc'],
        'score'  => ['COALESCE(u.link_score, -1)', 'desc'],
        'err'    => ['(SELECT COUNT(*) FROM issues i WHERE i.url_id = u.id)', 'desc'],
        'words'  => ['u.words', 'desc'],
    ];
    $hasGsc = gx_gsc_state($site) === 'ready';
    $sort   = (string) ($_GET['sort'] ?? ($hasGsc ? 'clicks' : ''));
    $sort   = isset($sorts[$sort]) ? $sort : '';
    $dir    = $sort !== '' ? gx_dir($sorts[$sort][1]) : 'asc';
    // Ô trống (chưa có số liệu / từ khóa) luôn ở cuối
    $order  = $sort === 'kw' ? '(topkw IS NULL), topkw ' . strtoupper($dir) : ($sort !== '' ? $sorts[$sort][0] . ' ' . strtoupper($dir) : 'u.indexable, u.in_sitemap DESC');
    $page   = max(1, (int) ($_GET['p'] ?? 1));
    $from   = 'urls u LEFT JOIN gsc_pages g ON g.site_id = u.site_id AND g.page_hash = u.url_hash';
    $total  = (int) val("SELECT COUNT(*) FROM $from WHERE $where", $params);
    $topkw  = $sort === 'kw' ? ", (SELECT k.keyword FROM keywords k WHERE k.site_id = u.site_id AND k.source = 'gsc' AND k.page = u.url ORDER BY k.impressions DESC LIMIT 1) AS topkw" : '';
    $list   = rows("SELECT u.*, g.clicks, g.impressions, g.ctr, g.position, g.clicks_prev, g.impr_prev$topkw FROM $from WHERE $where ORDER BY $order, u.id LIMIT 100 OFFSET " . (($page - 1) * 100), $params);
    $top    = $hasGsc ? gi_top_queries($id) : [];
    $issues = [];
    foreach (rows('SELECT url_id, MAX(severity) s, COUNT(*) c FROM issues WHERE site_id = ? GROUP BY url_id', [$id]) as $r) {
        $issues[$r['url_id']] = $r;
    }
    $keep = array_filter(['f' => $f, 's' => $search, 'reason' => $_GET['reason'] ?? null, 'sort' => $sort, 'dir' => $sort !== '' ? $dir : null], fn($v) => $v !== null && $v !== '');
    $h    = '<div class="toolbar"><div class="seg-control">';
    $tabs = ['' => 'Tất cả', 'ok' => 'Index được', 'no' => 'Không index được', 'gno' => 'Google chưa index', 'nomap' => 'Ngoài sitemap'] + ($hasGsc ? ['traffic' => 'Có lượt nhấp', 'down' => 'Đang tụt', 'zero' => '0 hiển thị'] : []);
    foreach ($tabs as $k => $label) {
        $h .= '<a href="' . e(url('/sites/' . $id . '/urls', array_filter(['f' => $k ?: null, 'sort' => $sort ?: null, 'dir' => $sort !== '' ? $dir : null]))) . '"' . ($f === $k && !isset($_GET['reason']) ? ' class="on"' : '') . '>' . $label . '</a>';
    }
    $h .= '</div><form method="get" class="search"><input type="search" name="s" value="' . e($search) . '" placeholder="Tìm theo URL hoặc title" aria-label="Tìm URL">' . ($f !== '' ? '<input type="hidden" name="f" value="' . e($f) . '">' : '') . ($sort !== '' ? '<input type="hidden" name="sort" value="' . e($sort) . '"><input type="hidden" name="dir" value="' . e($dir) . '">' : '') . '</form></div>';
    if (isset($_GET['reason'])) {
        $h .= '<p class="filternote">Đang lọc: ' . e(reason_label((string) $_GET['reason'])) . '. <a href="' . e(url('/sites/' . $id . '/urls')) . '">Bỏ lọc</a></p>';
    } elseif ($f === 'paged') {
        $h .= '<p class="filternote">Đang lọc: trang 2 trở đi của các chuỗi phân trang. ' . PAGED_SKIPS . ' <a href="' . e(url('/sites/' . $id . '/urls')) . '">Bỏ lọc</a></p>';
    }
    $base = array_filter(['f' => $f, 's' => $search, 'reason' => $_GET['reason'] ?? null], fn($v) => $v !== null && $v !== '');
    $sh   = fn(string $key, string $label, string $cls = 'num') => gx_sort_th('/sites/' . $id . '/urls', $base, $key, $label, $sort, $dir, $sorts[$key][1], $cls);
    $h .= '<p class="hint gx-sorthint">Bấm tiêu đề cột để sắp xếp toàn bộ ' . gx_n($total) . ' trang (bấm lại để đảo chiều).</p>';
    $h .= '<section class="panel flush"><table class="gi-table"><thead><tr>' . $sh('url', 'Trang', '') . $sh('idx', 'Index', '') . ($hasGsc ? $sh('clicks', 'Nhấp 28 ngày') . $sh('change', 'Thay đổi') . $sh('impr', 'Hiển thị') . $sh('ctr', 'CTR') . $sh('pos', 'Vị trí') . $sh('kw', 'Từ khóa chính', '') : '') . $sh('links', 'Link tới') . $sh('score', 'Sức mạnh link') . $sh('err', 'Lỗi') . '</tr></thead><tbody>';
    foreach ($list as $u) {
        $idx = $u['crawled_at'] ? ($u['indexable'] ? ($u['gsc_checked_at'] ? ($u['gsc_verdict'] === 'PASS' ? '<span class="st ok">Đã index</span>' : '<span class="st bad" title="' . e((string) $u['gsc_coverage']) . '">Google chưa index</span>') : '<span class="st ok">Index được</span>') : '<span class="st bad">' . e(reason_label($u['index_reason'])) . '</span>') : '<span class="muted">Chờ quét</span>';
        $is  = $issues[$u['id']] ?? null;
        $h  .= '<tr>' . gx_url($id, $u['url'], (int) $u['id'], (string) $u['title']) . '<td>' . $idx . '</td>';
        if ($hasGsc) {
            $hg = $u['impressions'] !== null;
            $h .= '<td class="num"><b>' . ($hg ? gx_n((int) $u['clicks']) : '<span class="muted">0</span>') . '</b></td><td class="num">' . ($hg ? gx_delta((int) $u['clicks'], (int) $u['clicks_prev']) : '') . '</td><td class="num">' . ($hg ? gx_n((int) $u['impressions']) : '<span class="muted">0</span>') . '</td>'
                . '<td class="num">' . ($hg && $u['impressions'] ? gx_pct((float) $u['ctr']) : '–') . '</td><td class="num">' . ($hg ? gx_pos($u['position'] === null ? null : (float) $u['position']) : '–') . '</td><td class="hint">' . e(short($top[$u['url_hash']] ?? '', 40)) . '</td>';
        }
        $h .= '<td class="num">' . (int) $u['inlinks'] . '</td><td class="num" title="Sức mạnh link nội bộ 0–100 (kiểu PageRank)">' . ($u['link_score'] === null ? '<span class="muted">–</span>' : (int) $u['link_score']) . '</td><td class="num">' . ($is ? '<span class="gflag ' . ((int) $is['s'] === 3 ? 'bad' : 'warn') . '">' . (int) $is['c'] . '</span>' : '<span class="muted">0</span>') . '</td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="10" class="muted">Không có URL nào khớp bộ lọc.</td></tr>';
    }
    $h .= '</tbody></table></section>' . pager($total, $page, url('/sites/' . $id . '/urls', $keep));
    $h = gx_pages_nav($id, 'urls') . $h;
    site_frame($site, '/urls', $h);
}

/* ---------- Chi tiết một URL ---------- */

function page_url(int $id, int $urlId): void
{
    $site = own_site($id);
    $u    = row('SELECT * FROM urls WHERE id = ? AND site_id = ?', [$urlId, $id]);
    if (!$u) {
        not_found();
    }
    $hash = (string) $u['url_hash'];
    $gsc  = gx_gsc_state($site) === 'ready';
    $g    = $gsc ? row('SELECT * FROM gsc_pages WHERE site_id = ? AND page_hash = ?', [$id, $hash]) : null;

    // Đầu trang: địa chỉ, tình trạng
    $chips = ($u['crawled_at'] ? ($u['indexable'] ? '<span class="st ok">Index được</span>' : '<span class="st bad">' . e(reason_label($u['index_reason'])) . '</span>') : '<span class="muted">Chờ quét</span>')
        . ($u['gsc_checked_at'] ? ' <span class="st ' . ($u['gsc_verdict'] === 'PASS' ? 'ok' : 'bad') . '">Google: ' . e($u['gsc_verdict'] === 'PASS' ? 'đã index' : gsc_explain((string) $u['gsc_coverage'])[0]) . '</span>' : '')
        . ' <span class="chip">' . ($u['in_sitemap'] ? 'Trong sitemap' : 'Ngoài sitemap') . '</span> <span class="chip">' . (int) $u['inlinks'] . ' link nội bộ trỏ tới</span>'
        . ($u['link_score'] !== null ? ' <span class="chip" title="0–100, kiểu PageRank: trang được nhiều trang mạnh trỏ tới thì cao">Sức mạnh link nội bộ ' . (int) $u['link_score'] . '/100</span>' : '')
        . ($u['click_depth'] !== null ? ' <span class="chip">' . (int) $u['click_depth'] . ' lần bấm từ trang chủ</span>' : '')
        . (lc_allowed(current_user()) ? ' <a class="chip" href="' . e(url('/content', ['url' => $u['url'], 'site' => $id, 'kw' => (string) val("SELECT keyword FROM keywords WHERE site_id = ? AND source = 'gsc' AND page = ? ORDER BY impressions DESC LIMIT 1", [$id, $u['url']])])) . '">Tối ưu theo top 10 Google →</a>' : '')
        . (($gp = ga_map($id)[$u['url_hash']] ?? null) ? ' <span class="chip">GA4: ' . gx_n((int) $gp['os']) . ' phiên tự nhiên, ' . gx_n((float) $gp['ok']) . ' chuyển đổi / 28 ngày</span>' : '')
        . (($ps = row("SELECT * FROM psi WHERE site_id = ? AND url_id = ? AND strategy = 'mobile' AND error = ''", [$id, $urlId])) ? ' <a class="chip" href="' . e(url('/sites/' . $id . '/speed')) . '">Tốc độ: ' . ($ps['f_scope'] === 'url' ? 'LCP ' . e(ps_ms($ps['f_lcp'] === null ? null : (int) $ps['f_lcp'])) . ', INP ' . e(ps_ms($ps['f_inp'] === null ? null : (int) $ps['f_inp'])) . ', CLS ' . e(ps_cls($ps['f_cls'] === null ? null : (float) $ps['f_cls'])) : 'điểm đo thử ' . (int) $ps['score'] . '/100') . '</a>' : '');
    $h = '<p class="crumb"><a href="' . e(url('/sites/' . $id . '/urls')) . '">Trang</a> / chi tiết</p><section class="panel gx-urlhead"><h2 class="urltitle"><a href="' . e($u['url']) . '" target="_blank" rel="noopener noreferrer">' . e($u['url']) . '</a></h2>'
        . ($u['title'] ? '<p class="gx-title">' . e($u['title']) . '</p>' : '') . '<p>' . $chips . ($u['gsc_link'] ? ' <a class="textbtn" href="' . e($u['gsc_link']) . '" target="_blank" rel="noopener noreferrer">Mở trong Search Console ↗</a>' : '') . '</p>'
        . '<form method="post" action="' . e(url('/sites/' . $id . '/recrawl')) . '" class="gx-recrawl">' . csrf_field() . '<input type="hidden" name="ids[]" value="' . $urlId . '"><input type="hidden" name="back" value="url"><input type="hidden" name="url_id" value="' . $urlId . '"><button class="textbtn">' . icon('refresh') . 'Quét lại trang này</button><span class="hint">Đọc lúc ' . fmt_date($u['crawled_at']) . '</span></form></section>';

    // Số liệu + biểu đồ 180 ngày, đánh dấu ngày sửa bài
    if ($gsc) {
        if ($g) {
            $k  = ['cur' => ['clicks' => (int) $g['clicks'], 'impressions' => (int) $g['impressions'], 'ctr' => (float) $g['ctr'], 'position' => $g['position'] === null ? null : (float) $g['position']],
                'prev' => ['clicks' => (int) $g['clicks_prev'], 'impressions' => (int) $g['impr_prev'], 'ctr' => $g['impr_prev'] ? $g['clicks_prev'] / $g['impr_prev'] : 0, 'position' => $g['pos_prev'] === null ? null : (float) $g['pos_prev']]];
            $days  = rows('SELECT day, clicks, impressions FROM gsc_page_days WHERE site_id = ? AND page_hash = ? ORDER BY day', [$id, $hash]);
            $pts   = gx_fill_days($days);
            $marks = [];
            foreach (rows('SELECT changed_at, what FROM url_changes WHERE site_id = ? AND url_id = ? ORDER BY id', [$id, $urlId]) as $c) {
                $d          = substr((string) $c['changed_at'], 0, 10);
                $marks[$d]  = trim(($marks[$d] ?? 'Sửa bài ' . gx_dlabel($d, true) . ':') . ' ' . ['title' => 'title', 'h1' => 'H1', 'desc' => 'mô tả', 'content' => 'nội dung'][$c['what']]);
            }
            $extra = ($g['disc_impr'] || $g['news_impr'] || $g['img_impr']) ? 'Ngoài tìm kiếm web: Discover ' . gx_n((int) $g['disc_clicks']) . ' nhấp / ' . gx_n((int) $g['disc_impr']) . ' hiển thị, Google News ' . gx_n((int) $g['news_clicks']) . ' nhấp, tìm kiếm hình ảnh ' . gx_n((int) $g['img_clicks']) . ' nhấp / ' . gx_n((int) $g['img_impr']) . ' hiển thị.' : '';
            $h .= '<section class="panel"><div class="panelhead"><h2>Hiệu suất trên Google</h2><span class="hint">28 ngày gần nhất so với 28 ngày trước</span></div>' . gx_kpis($k, $extra) . gx_chart($pts, $marks, 'Lượt nhấp và hiển thị theo ngày, 180 ngày') . '</section>';
        } else {
            $h .= '<section class="panel"><h2>Hiệu suất trên Google</h2><p class="muted">Trang không có lượt hiển thị nào trên Google trong 90 ngày qua.</p></section>';
        }
    }

    // Việc nên làm cho trang này
    $todo = gx_page_todo($id, $u, $g);
    $h   .= '<section class="panel"><h2>Việc nên làm cho trang này</h2>' . ($todo !== '' ? '<ul class="todo detail gx-todo">' . $todo . '</ul>' : '<p class="muted">Không có việc nào cần làm theo số liệu hiện tại.</p>') . '</section>';

    // Từ khóa của trang
    if ($gsc) {
        $qs = array_values(array_filter(gi_queries($id), fn($q) => gd_hash((string) $q['page']) === $hash));
        usort($qs, fn($a, $b) => $b['impressions'] <=> $a['impressions']);
        if ($qs) {
            $gap    = [];
            foreach (gi_gap($id, $urlId)['items'] as $x) {
                $gap[mb_strtolower((string) $x['keyword'])] = $x['kind'];
            }
            $multi = [];
            foreach (gi_cannibal($id)['items'] as $c) {
                foreach ($c['pages'] as $q) {
                    if (gd_hash((string) $q['page']) === $hash) {
                        $multi[mb_strtolower((string) $c['keyword'])] = count($c['pages']) - 1;
                    }
                }
            }
            $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Từ khóa của trang <span class="muted">(' . count($qs) . ')</span></h2><span class="hint">28 ngày</span></div><table class="gi-table" data-sort-table><thead><tr><th data-sort="text">Từ khóa</th><th class="num" data-sort="num">Nhấp</th><th class="num" data-sort="num">Hiển thị</th><th class="num" data-sort="num">CTR</th><th class="num" data-sort="num">Vị trí</th><th>Ghi chú</th></tr></thead><tbody>';
            foreach (array_slice($qs, 0, 300) as $q) {
                $kw    = mb_strtolower((string) $q['keyword']);
                $flags = '';
                if ($q['position'] > 7.5 && $q['position'] <= 20 && $q['impressions'] >= 30) {
                    $flags .= '<span class="gflag ok">Sắp lên trang 1</span>';
                }
                if (isset($gap[$kw])) {
                    $flags .= '<span class="gflag ' . ($gap[$kw] === 'missing' ? 'bad' : 'warn') . '">' . ['missing' => 'Thiếu trong nội dung', 'scattered' => 'Chữ rời rạc', 'head' => 'Chưa ở title / H1'][$gap[$kw]] . '</span>';
                }
                if (isset($multi[$kw])) {
                    $flags .= '<span class="gflag warn">Chia với ' . $multi[$kw] . ' trang khác</span>';
                }
                $h .= '<tr><td data-v="' . e($q['keyword']) . '">' . e($q['keyword']) . '</td><td class="num" data-v="' . $q['clicks'] . '">' . gx_n($q['clicks']) . '</td><td class="num" data-v="' . $q['impressions'] . '">' . gx_n($q['impressions']) . '</td><td class="num" data-v="' . $q['ctr'] . '">' . gx_pct((float) $q['ctr']) . '</td><td class="num" data-v="' . (-(float) $q['position']) . '">' . gx_pos((float) $q['position']) . '</td><td>' . $flags . '</td></tr>';
            }
            $h .= '</tbody></table></section>';
        }
        // Quốc gia, thiết bị
        $ctry = gx_country_rows(array_values(gi_dims($id, 'country', $hash)));
        $dev  = gx_device_rows(gi_dims($id, 'device', $hash));
        if ($ctry || $dev) {
            $h .= '<div class="cols2 gx-dims"><section class="panel"><h2>Quốc gia</h2>' . gx_bars($ctry, 8) . '</section><section class="panel"><h2>Thiết bị</h2>' . gx_bars($dev) . '</section></div>';
        }
    }

    // Link nội bộ
    $in  = rows('SELECT u.id, u.url, u.title FROM url_links l JOIN urls u ON u.id = l.from_id WHERE l.site_id = ? AND l.to_id = ? ORDER BY u.inlinks DESC LIMIT 30', [$id, $urlId]);
    $top = $gsc ? (gi_top_queries($id)[$hash] ?? '') : '';
    $sug = $top !== '' ? gi_link_sources($id, $urlId, $top, 8) : [];
    $h  .= '<div class="cols2 gx-links"><section class="panel"><h2>Trang đang trỏ link tới <span class="muted">(' . (int) $u['inlinks'] . ')</span></h2>';
    $li  = fn($x) => '<li><a href="' . e(url('/sites/' . $id . '/url/' . $x['id'])) . '">' . e(url_label($x['url'], 60)) . '</a></li>';
    $h  .= $in ? '<ul class="gi-src">' . implode('', array_map($li, array_slice($in, 0, 8))) . '</ul>' . (count($in) > 8 ? '<details class="gx-more"><summary>Xem thêm ' . (count($in) - 8) . ' trang</summary><ul class="gi-src">' . implode('', array_map($li, array_slice($in, 8))) . '</ul></details>' : '')
        : '<p class="muted">Chưa có trang nào trên website trỏ link tới (theo lần quét gần nhất).</p>';
    $h  .= '</section><section class="panel"><h2>Gợi ý đặt thêm link</h2>' . ($top !== '' ? '<p class="hint">Các trang có nhắc “' . e($top) . '” (từ khóa chính) nhưng chưa trỏ link về trang này.</p>' : '')
        . ($sug ? '<ul class="gi-src">' . implode('', array_map(fn($x) => '<li><a href="' . e(url('/sites/' . $id . '/url/' . $x['id'])) . '">' . e(url_label($x['url'], 60)) . '</a>' . ($x['clicks'] ? ' <small class="muted">' . gx_n((int) $x['clicks']) . ' nhấp</small>' : '') . '</li>', $sug)) . '</ul>' : '<p class="muted">' . ($top !== '' ? 'Không tìm thấy trang phù hợp.' : 'Cần số liệu Search Console để biết từ khóa chính của trang.') . '</p>') . '</section></div>';

    // Lịch sử thay đổi
    $ch = gi_changes($id, $urlId)['items'];
    if ($ch) {
        $h .= '<h2 class="gx-h">Lịch sử sửa bài</h2>' . gx_insight_table($id, 'changes', ['items' => $ch]);
    }

    // Kỹ thuật
    $cat    = Checks::catalog();
    $issues = rows('SELECT * FROM issues WHERE url_id = ? ORDER BY severity DESC', [$urlId]);
    $marks  = Marks::forSite($id);
    $h     .= '<div class="cols"><section class="panel"><h2>Lỗi kỹ thuật</h2>';
    if ($issues) {
        $h .= '<ul class="todo detail">';
        foreach ($issues as $i) {
            $c  = $cat[$i['code']] ?? [1, 'practice', $i['code'], ''];
            $h .= '<li class="s' . (int) $i['severity'] . '"><div><span class="t">' . e(issue_title($i['code'], (int) $i['severity'])) . ($i['detail'] !== '' ? ' <em>' . e($i['detail']) . '</em>' : '') . '</span><span class="d">' . e($c[3]) . '</span><div class="issue-meta">' . src_tag($c[1], $i['code']) . (($m = Marks::effective($marks, $i['code'], $urlId, $u['crawled_at']))['status'] !== 'open' ? status_chip($m['status'], $m['note']) : '') . '</div></div>' . sev_badge((int) $i['severity']) . '</li>';
        }
        $h .= '</ul>';
    } else {
        $h .= '<p class="muted">' . ($u['crawled_at'] ? 'Không phát hiện lỗi nào trong các mục kiểm tra.' : 'Trang chưa được quét.') . '</p>';
    }
    $rich = json_decode((string) ($u['gsc_rich'] ?? ''), true) ?: [];
    if ($rich) {
        $h .= '<h3 class="gx-sub">Dữ liệu có cấu trúc Google đọc được</h3><ul class="gi-issues">';
        foreach ($rich as [$type, $list]) {
            $h .= '<li><b>' . e($type) . '</b>' . ($list ? '' : ' <span class="gflag ok">Hợp lệ</span>') . '</li>';
            foreach ($list as [$sev, $msg]) {
                $h .= '<li><span class="gflag ' . ($sev === 'ERROR' ? 'bad' : 'warn') . '">' . ($sev === 'ERROR' ? 'Lỗi' : 'Cảnh báo') . '</span> ' . e($msg) . '</li>';
            }
        }
        $h .= '</ul>';
    }
    $h   .= '</section><section class="panel"><h2>Dữ liệu đọc được</h2><dl class="facts">';
    $rows = [
        'HTTP' => $u['http_status'] . ($u['final_url'] && !Checks::same($u['final_url'], $u['url']) ? ' → ' . $u['final_url'] : ''),
    ] + ((int) ($u['paged'] ?? 0) >= 2 ? ['Phân trang' => 'Trang ' . (int) $u['paged'] . ' của chuỗi ' . (string) (parse_url(Crawler::pagedBase((string) $u['url']), PHP_URL_PATH) ?: '/')] : []) + [
        'Title, ' . mb_strlen((string) $u['title']) . ' ký tự' => $u['title'], 'Meta description, ' . mb_strlen((string) $u['description']) . ' ký tự' => $u['description'],
        'H1, ' . (int) $u['h1_count'] . ' thẻ' => $u['h1'], 'Canonical' => $u['canonical'], 'Robots' => $u['robots_meta'], 'Ngôn ngữ, số hreflang' => trim($u['lang'] . ', ' . (int) $u['hreflang_count'], ', '),
        'Số từ nội dung chính' => $u['words'], 'Ảnh, trong đó thiếu alt' => $u['images'] . ', ' . $u['images_no_alt'], 'Link nội bộ, ra ngoài, trỏ tới' => $u['links_internal'] . ', ' . $u['links_external'] . ', ' . $u['inlinks'],
        'Dữ liệu có cấu trúc' => $u['schema_types'], 'Thời gian tải HTML' => $u['ms'] . ' ms', 'Tool thấy URL lần đầu' => fmt_date($u['first_seen'] ?? null), 'Quét lúc' => fmt_date($u['crawled_at']),
    ];
    if ($u['gsc_checked_at']) {
        $rows += ['Google nói' => $u['gsc_coverage'], 'Google thu thập lần cuối' => fmt_date($u['gsc_last_crawl']), 'Canonical Google chọn' => $u['gsc_canonical'], 'Google hỏi lúc' => fmt_date($u['gsc_checked_at'])];
    }
    foreach ($rows as $k => $v) {
        $h .= '<dt>' . e($k) . '</dt><dd>' . ((string) $v === '' ? '<span class="muted">–</span>' : e($v)) . '</dd>';
    }
    site_frame($site, '/urls', $h . '</dl></section></div>' . render_panel($u));
}

/** Điền các ngày không có số liệu bằng 0 để biểu đồ đúng nhịp thời gian. */
function gx_fill_days(array $days): array
{
    if (!$days) {
        return [];
    }
    $by  = array_column($days, null, 'day');
    $out = [];
    for ($t = strtotime($days[0]['day'] . ' UTC'), $end = strtotime(end($days)['day'] . ' UTC'); $t <= $end; $t += 86400) {
        $d     = gmdate('Y-m-d', $t);
        $out[] = [$d, (int) ($by[$d]['clicks'] ?? 0), (int) ($by[$d]['impressions'] ?? 0)];
    }
    return $out;
}

/** Danh sách việc cho một trang, gộp từ các nhóm phân tích. */
function gx_page_todo(int $id, array $u, ?array $g): string
{
    $li   = fn(int $sev, string $t, string $d) => '<li class="s' . $sev . '"><div><span class="t">' . $t . '</span><span class="d">' . $d . '</span></div></li>';
    $h    = '';
    $hash = (string) $u['url_hash'];
    if ($g) {
        if (($g['clicks_prev'] >= 10 && $g['clicks'] <= 0.7 * $g['clicks_prev']) || ($g['clicks_90p'] >= 30 && $g['clicks_90'] <= 0.7 * $g['clicks_90p'])) {
            $h .= $li(3, 'Đang tụt traffic: ' . gx_n((int) $g['clicks']) . ' nhấp so với ' . gx_n((int) $g['clicks_prev']) . ' của 28 ngày trước', e(GI_CATS['decay'][2]));
        }
        if ($g['impressions'] >= 300 && $g['position'] !== null && $g['position'] <= 10 && $g['ctr'] < 0.5 * gi_ctr_expected((float) $g['position'])) {
            $h .= $li(2, 'CTR thấp: ' . gx_pct((float) $g['ctr']) . ' ở vị trí ' . gx_pos((float) $g['position']) . ' (thường khoảng ' . gx_pct(gi_ctr_expected((float) $g['position'])) . ')', 'Title hiện tại ' . mb_strlen((string) $u['title']) . ' ký tự, mô tả ' . mb_strlen((string) $u['description']) . ' ký tự. ' . e(GI_CATS['ctr'][2]));
        }
        $near = array_filter(gi_near($id)['items'], fn($q) => gd_hash((string) $q['page']) === $hash);
        if ($near) {
            $h .= $li(2, count($near) . ' từ khóa ở vị trí 8–20: ' . e(implode(', ', array_slice(array_column($near, 'keyword'), 0, 4))), 'Lên top 3 có thể thêm khoảng ' . gx_n(array_sum(array_column($near, 'gain'))) . ' nhấp / 28 ngày. ' . e(GI_CATS['near'][2]));
        }
        $gap = gi_gap($id, (int) $u['id'])['items'];
        if ($gap) {
            $h .= $li(2, count($gap) . ' từ khóa chưa có trong nội dung / title: ' . e(implode(', ', array_slice(array_column($gap, 'keyword'), 0, 4))), e(GI_CATS['gap'][2]));
        }
        $dev = gi_dims($id, 'device', $hash);
        if (isset($dev['mobile'], $dev['desktop']) && $dev['mobile']['impressions'] >= 50 && $dev['desktop']['impressions'] >= 50 && (float) $dev['mobile']['position'] - (float) $dev['desktop']['position'] >= 3) {
            $h .= $li(2, 'Trên điện thoại đứng thấp hơn: vị trí ' . gx_pos((float) $dev['mobile']['position']) . ' so với ' . gx_pos((float) $dev['desktop']['position']) . ' trên máy tính', e(GI_CATS['device'][2]));
        }
        if ($g['impressions'] >= 100 && (int) $u['inlinks'] <= 3) {
            $h .= $li(2, 'Chỉ có ' . (int) $u['inlinks'] . ' link nội bộ trỏ tới dù có ' . gx_n((int) $g['impressions']) . ' lượt hiển thị', 'Xem phần Gợi ý đặt thêm link bên dưới.');
        }
        if ($g['img_impr'] > 0 && (int) $u['images_no_alt'] > 0) {
            $h .= $li(1, (int) $u['images_no_alt'] . ' ảnh thiếu alt trên trang có traffic tìm kiếm hình ảnh', e(GI_CATS['media'][2]));
        }
    } elseif ($u['indexable'] && $u['crawled_at'] && gi_window($id)) {
        $h .= $li(2, 'Không có lượt hiển thị trong 90 ngày', e(GI_CATS['zero'][2]));
    }
    if ($u['gsc_checked_at'] && $u['gsc_verdict'] !== 'PASS' && $u['indexable']) {
        [$t, $a] = gsc_explain((string) $u['gsc_coverage'], $u);
        $h .= $li(3, 'Google chưa index: ' . e($t), e($a));
    }
    if ($u['gsc_canonical'] && Http::clean((string) $u['gsc_canonical']) !== Http::clean($u['canonical'] !== '' ? $u['canonical'] : $u['url'])) {
        $h .= $li(2, 'Google chọn canonical khác: ' . e(url_label((string) $u['gsc_canonical'], 60)), e(GI_CATS['noindex'][2]));
    }
    foreach (gi_cannibal($id)['items'] as $c) {
        $hashes = array_map(fn($q) => gd_hash((string) $q['page']), $c['pages']);
        if (in_array($hash, $hashes, true)) {
            $h .= $li(2, 'Ăn thịt từ khóa “' . e($c['keyword']) . '” với ' . (count($c['pages']) - 1) . ' trang khác', e(GI_CATS['cannibal'][2]));
        }
    }
    return $h;
}


/* ---------- v0.26.0: trang sau khi dựng bằng Chrome, đặt cạnh HTML gốc ---------- */

/** Câu nói rõ những mục không báo ở trang 2, 3… của chuỗi phân trang (dùng ở tab Audit và bộ lọc tab Trang). */
const PAGED_SKIPS = 'Ở các trang này công cụ không báo: trùng title / mô tả / H1, không có trong sitemap, độ dài title và mô tả, nội dung mỏng, trang nằm sâu.';

function render_panel(array $u): string
{
    $r = row('SELECT * FROM renders WHERE url_id = ?', [$u['id']]);
    if (!$r) {
        return '';
    }
    $head = '<section class="panel render-box"><div class="panelhead"><h2>Trang sau khi dựng bằng Chrome</h2><span class="hint">Dựng lúc ' . fmt_date((string) $r['at']) . ', mất ' . e(str_replace('.', ',', (string) round((int) $r['ms'] / 1000, 1))) . ' giây</span></div>';
    if ((string) $r['error'] !== '') {
        return $head . '<p class="muted">Không dựng được trang này: ' . e((string) $r['error']) . '.</p></section>';
    }
    $d   = (array) json_decode((string) $r['data'], true);
    $raw = $d['raw'] ?? null;
    if (!Checks::same((string) $r['final_url'], (string) $u['url'])) {
        return $head . '<p>Khi mở bằng Chrome, trang tự chuyển sang <a href="' . e((string) $r['final_url']) . '" target="_blank" rel="noopener noreferrer">' . e(url_label((string) $r['final_url'], 90)) . '</a>, nên không có phần so sánh với HTML gốc.</p></section>';
    }
    $h = $head . '<p class="hint">Cột “HTML gốc” là tài liệu Chrome nhận từ máy chủ trước khi chạy JavaScript; cột “Sau khi dựng” là trang sau khi JavaScript chạy xong. Dòng được tô là chỗ hai bản khác nhau.</p>';
    if (is_array($raw)) {
        $h   .= '<table class="gi-table cmp-table"><thead><tr><th></th><th>HTML gốc</th><th>Sau khi dựng</th></tr></thead><tbody>';
        $norm = fn(string $x): string => trim((string) preg_replace('/\s+/u', ' ', $x));
        $cell = fn(string $x): string => $x === '' ? '<span class="muted">–</span>' : e(short($x, 300));
        foreach (['title' => 'Title', 'description' => 'Meta description', 'h1' => 'H1', 'canonical' => 'Canonical', 'robots_meta' => 'Thẻ robots'] as $k => $label) {
            $a  = $norm((string) ($raw[$k] ?? ''));
            $b  = $norm((string) $r[$k]);
            $h .= '<tr' . ($a !== $b ? ' class="diff"' : '') . '><th>' . $label . '</th><td>' . $cell($a) . '</td><td>' . $cell($b) . '</td></tr>';
        }
        $h .= '<tr' . ((int) $r['words_raw'] !== (int) $r['words_dom'] ? ' class="diff"' : '') . '><th>Số từ nội dung chính</th><td>' . lc_n((int) $r['words_raw']) . '</td><td>' . lc_n((int) $r['words_dom']) . '</td></tr>';
        $h .= '<tr' . ((int) $r['links_js'] > 0 ? ' class="diff"' : '') . '><th>Link nội bộ (không tính nofollow, tệp)</th><td>' . lc_n((int) $r['links_raw']) . '</td><td>' . lc_n((int) $r['links_dom']) . ((int) $r['links_js'] > 0 ? ', trong đó ' . lc_n((int) $r['links_js']) . ' link chỉ có sau khi dựng' : '') . '</td></tr></tbody></table>';
    } else {
        $h .= '<p class="muted">Không lấy được HTML gốc từ Chrome ở lần dựng này nên không có bảng so sánh.</p>';
    }
    if (!empty($d['links'])) {
        $h .= '<h3 class="gx-sub">Link chỉ có sau khi dựng</h3><ul class="gi-src">' . implode('', array_map(fn($l) => '<li>' . e(url_label((string) $l, 90)) . '</li>', array_slice((array) $d['links'], 0, 30))) . '</ul>' . ((int) $r['links_js'] > 30 ? '<p class="hint">Hiện 30 trên ' . (int) $r['links_js'] . ' link.</p>' : '');
    }
    if (!empty($d['errors'])) {
        $h .= '<h3 class="gx-sub">Lỗi JavaScript</h3><ul class="gi-src">' . implode('', array_map(fn($x) => '<li><code>' . e((string) $x) . '</code></li>', (array) $d['errors'])) . '</ul>';
    }
    return $h . '<p class="hint">' . lc_n((int) ($d['requests'] ?? 0)) . ' yêu cầu mạng' . ((int) ($d['blocked'] ?? 0) ? ', trong đó công cụ không cho tải ' . lc_n((int) $d['blocked']) . ' (ảnh, video, font, khung nhúng)' : '') . (!empty($d['timeout']) ? '. Trang chưa tải xong khi hết thời gian chờ, kết quả có thể thiếu' : '') . '. Muốn dựng lại: bấm “Quét lại trang này” ở đầu trang.</p></section>';
}
