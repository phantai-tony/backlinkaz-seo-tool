<?php
declare(strict_types=1);

/*
 * Google ADS → Quét dự án, v0.45.0: so sánh nhiều dự án và trang chi tiết từng website.
 * - Dashboard /ads: bảng so sánh mỗi dự án một dòng, biểu đồ nhiều chỉ số, ma trận quốc gia × dự án, xem theo một nước,
 *   đối thủ chạy cho nhiều dự án; bảng tất cả tài khoản ở cuối.
 * - /ads/site?d={tên miền}: tổng quan một website (tài khoản, quốc gia chạy, thời gian chạy từng tài khoản, lịch sử quét).
 * - /ads/groups: nhóm dự án (một bộ dự án để so cùng nhau, quét lại cả nhóm một lần).
 * Mọi số liệu lấy từ các lần quét đã có (ads_collect), không gửi thêm yêu cầu nào tới Google.
 */

const ADS_GROUP_MAX = 50; // mỗi người tối đa 50 nhóm

/* ---------------- số liệu ---------------- */

/** Số liệu tổng của một website trong một lần quét (một phần tử của ads_collect). */
function ads_site_stats(array $sl): array
{
    $flat   = ads_flat([$sl]);
    $firsts = array_filter(array_column($flat, 'first_ts'));
    $lasts  = array_filter(array_column($flat, 'last_ts'));
    if ($sl['geo_mode']) {
        $cs = array_values(array_filter($sl['countries'], fn($c) => $c['n'] > 0));
        $nC = count($cs);
        $top = array_map(fn($c) => $c['name'] . ' ' . lc_n($c['n']), array_slice($cs, 0, 3));
    } else {
        $names = [];
        foreach ($flat as $r) {
            foreach ($r['geo_list'] as $g) {
                $names[$g] = ($names[$g] ?? 0) + 1;
            }
        }
        arsort($names);
        $nC  = count($names);
        $top = array_slice(array_keys($names), 0, 3);
    }
    return [
        'domain' => $sl['domain'], 'scan' => $sl['scan'], 'geo_mode' => (bool) $sl['geo_mode'],
        'n' => array_sum(array_column($flat, 'n')), 'act' => array_sum(array_column($flat, 'act')),
        'acc' => count($flat), 'acc_run' => count(array_filter($flat, fn($r) => $r['act'] > 0)),
        'third' => count(array_filter($flat, fn($r) => $r['loai'] === 'Đối thủ')),
        'countries' => $nC, 'top' => $top,
        'first_ts' => $firsts ? min($firsts) : 0, 'last_ts' => $lasts ? max($lasts) : 0,
        'span' => $firsts && $lasts ? ads_span_days(min($firsts), max($lasts)) : null, // v0.47.1
        'complete' => $sl['geo_mode'] ? ($sl['list_end'] === 1 && (!$flat || $sl['geo_end'] === 1)) : null,
    ];
}

/** Đường dẫn trang chi tiết một website (mặc định lần quét mới nhất). */
function ads_site_url(string $dom, ?int $scanId = null, array $more = []): string
{
    return url('/ads/site', array_merge(['d' => $dom], $scanId ? ['scan' => $scanId] : [], $more));
}

/** v0.47.1: số ngày chạy, tính cả ngày đầu và ngày cuối (như cột Số ngày chạy của bảng tài khoản). */
function ads_span_days(int $first, int $last): ?int
{
    return $first && $last && $last >= $first ? intdiv($last - $last % 86400 - ($first - $first % 86400), 86400) + 1 : null;
}

/** Ô số ngày chạy (trống khi chưa rõ). */
function ads_days_td(?int $span): string
{
    return '<td class="num" data-v="' . ($span !== null && $span > 0 ? $span : '') . '">' . ($span !== null && $span > 0 ? lc_n($span) : '') . '</td>';
}

/** Ngày từ dấu thời gian (UTC), dạng d/m/Y. */
function ads_ts_d(int $ts): string
{
    return $ts ? gmdate('d/m/Y', $ts) : '';
}

/**
 * Phạm vi so sánh của dashboard: [cặp (lần quét, tên miền), nhóm đang chọn hoặc null, tên miền của nhóm chưa có lần quét].
 * $f['nhom']: nhóm dự án; $f['u']: người quét (quản trị viên).
 */
function ads_scope_pairs(array $user, array $f): array
{
    $admin = !empty($user['is_admin']);
    $pairs = ads_latest_pairs($user, $admin && $f['u'] ? $f['u'] : null);
    $group = !empty($f['nhom']) ? ads_group_get((int) $f['nhom'], $user) : null;
    if (!$group) {
        return [$pairs, null, []];
    }
    $doms  = ads_group_domains($group);
    $have  = [];
    $pairs = array_values(array_filter($pairs, function ($p) use ($doms, &$have) {
        if (in_array($p[1], $doms, true)) {
            $have[] = $p[1];
            return true;
        }
        return false;
    }));
    // giữ thứ tự dự án như trong nhóm
    usort($pairs, fn($a, $b) => array_search($a[1], $doms, true) <=> array_search($b[1], $doms, true));
    return [$pairs, $group, array_values(array_diff($doms, $have))];
}

/* ---------------- các phần của dashboard so sánh ---------------- */

/** Thanh chọn phạm vi: nhóm dự án, người quét; ghi chú ngày quét lệch nhau; nút quét lại cả nhóm. */
function ads_scope_bar(array $user, array $f, array $pairs, ?array $group, array $missing): string
{
    $admin  = !empty($user['is_admin']);
    $groups = ads_group_list($user);
    $o      = '<option value="0">Tất cả dự án đã quét</option>';
    foreach ($groups as $g) {
        $o .= '<option value="' . (int) $g['id'] . '"' . ((int) $f['nhom'] === (int) $g['id'] ? ' selected' : '') . '>' . e($g['name'] . ' (' . count(ads_group_domains($g)) . ' dự án)' . ($admin && (int) $g['user_id'] !== (int) $user['id'] ? ' · ' . $g['email'] : '')) . '</option>';
    }
    $who = '';
    if ($admin) {
        $uo = '<option value="0">Tất cả</option>';
        foreach (rows('SELECT DISTINCT u.id, u.email FROM ads_scans s JOIN users u ON u.id = s.user_id ORDER BY u.email') as $u) {
            $uo .= '<option value="' . (int) $u['id'] . '"' . ((int) $f['u'] === (int) $u['id'] ? ' selected' : '') . '>' . e($u['email']) . '</option>';
        }
        $who = '<label>Người quét<select name="u">' . $uo . '</select></label>';
    }
    $h = '<form class="ads-filters panel ads-scope" method="get" action="' . e(url('/ads')) . '" aria-label="Phạm vi so sánh">'
        . '<label class="ads-fq">So sánh<select name="nhom">' . $o . '</select></label>' . $who
        . '<div class="ads-fbtns"><button class="btn">Xem</button><a class="btn quiet" href="' . e(url('/ads/groups')) . '">' . ($groups ? 'Quản lý nhóm dự án' : 'Tạo nhóm dự án') . '</a></div></form>';
    if ($group) {
        $h .= '<div class="flash ads-groupnote"><b>Nhóm ' . e($group['name']) . '</b>: ' . e(implode(', ', ads_group_domains($group))) . '. '
            . ads_rescan_btn(ads_group_domains($group), 'Quét lại cả nhóm') . '</div>';
        if ($missing) {
            $h .= '<div class="flash warn">' . count($missing) . ' dự án trong nhóm chưa có lần quét nào: ' . e(implode(', ', $missing)) . '. ' . ads_rescan_btn($missing, 'Quét các dự án này') . '</div>';
        }
    }
    if (count($pairs) > 1) {
        $ts   = array_map(fn($p) => (int) strtotime($p[0]['scanned_at'] . ' UTC'), $pairs);
        $days = intdiv(max($ts) - min($ts), 86400);
        if ($days >= 3) {
            $h .= '<p class="hint ads-pad0">Các dự án đang so được quét cách nhau tới ' . $days . ' ngày (cột Ngày quét). Muốn so cùng thời điểm thì quét lại cả nhóm.</p>';
        }
    }
    return $h;
}

/** Bảng so sánh mỗi dự án một dòng, sắp xếp ngay trên trang. */
function ads_compare_table(array $stats, array $user = []): string
{
    $h = '<section class="panel flush" id="so-sanh"><div class="panelhead pad"><h2>So sánh dự án <span class="muted">(' . lc_n(count($stats)) . ' dự án)</span></h2><span class="hint">Bấm tiêu đề cột để sắp xếp; bấm tên dự án hoặc Dashboard để xem tổng quan dự án đó</span></div>'
        . '<div class="ads-tablewrap"><table class="lc-table ads-cmp" data-sort-table><thead><tr><th>Dự án</th><th data-sort="num">Ngày quét</th><th class="num">Số mẫu</th><th class="num">Mẫu còn chạy</th>'
        . '<th class="num">Tài khoản</th><th class="num">Tài khoản còn chạy</th><th class="num">Đối thủ</th><th class="num">Quốc gia có quảng cáo</th><th data-nosort>Nước nhiều mẫu nhất</th>'
        . '<th data-sort="num">Chạy từ</th><th class="num">Số ngày chạy</th><th data-sort="text">Đủ dữ liệu</th></tr></thead><tbody>';
    foreach ($stats as $s) {
        $sid  = (int) $s['scan']['id'];
        $pct  = $s['acc'] ? round($s['third'] / $s['acc'] * 100) : 0;
        $done = $s['complete'] === null ? '<span class="muted">Bản quét cũ</span>' : ($s['complete'] ? lc_badge('Đủ', 'good') : lc_badge('Chưa đủ', 'warning'));
        $h   .= '<tr><td class="nowrap"><a href="' . e(ads_site_url($s['domain'], $sid)) . '"><b>' . e($s['domain']) . '</b></a>'
            . '<div class="ads-rowacts ads-cmpacts"><a href="' . e(ads_site_url($s['domain'], $sid)) . '">Dashboard</a>' . ads_rescan_btn([$s['domain']]) . ($user ? ads_project_delete_btn($s['domain'], null, 'textbtn danger') : '') . '</div></td>'
            . '<td class="nowrap" data-v="' . (int) strtotime($s['scan']['scanned_at'] . ' UTC') . '"><a href="' . e(url('/ads/scans/' . $sid)) . '">' . e(lc_dt($s['scan']['scanned_at'], 'd/m/Y')) . '</a></td>'
            . '<td class="num">' . lc_n($s['n']) . '</td><td class="num' . ($s['act'] ? ' ads-on' : '') . '">' . lc_n($s['act']) . '</td>'
            . '<td class="num">' . lc_n($s['acc']) . '</td><td class="num">' . lc_n($s['acc_run']) . '</td>'
            . '<td class="num" data-v="' . $s['third'] . '">' . lc_n($s['third']) . ($s['acc'] ? ' <small class="muted">(' . $pct . '%)</small>' : '') . '</td>'
            . '<td class="num">' . lc_n($s['countries']) . '</td><td class="ads-geo">' . e(implode(', ', $s['top'])) . '</td>'
            . '<td class="nowrap" data-v="' . ($s['first_ts'] ?: '') . '">' . e(ads_ts_d($s['first_ts'])) . '</td>' . ads_days_td($s['span']) . '<td class="ads-done">' . $done . '</td></tr>';
    }
    return $h . '</tbody></table></div></section>';
}

/** v0.47.0: nút Xóa dự án (xóa dữ liệu của tên miền ở mọi lần quét của mình, bỏ khỏi nhóm dự án). */
function ads_project_delete_btn(string $dom, ?int $nScans, string $cls): string
{
    $msg = 'Xóa dự án ' . $dom . '? Dữ liệu của dự án này ở ' . ($nScans !== null ? $nScans . ' lần quét' : 'mọi lần quét') . ' của bạn sẽ bị xóa (lần quét chỉ có dự án này thì xóa cả lần quét) và dự án được bỏ khỏi các nhóm dự án. Không hoàn tác được.';
    return '<form method="post" action="' . e(url('/ads/site/delete')) . '" class="inline" data-confirm="' . e($msg) . '">' . csrf_field() . '<input type="hidden" name="d" value="' . e($dom) . '">'
        . '<button class="' . e($cls) . '" title="' . e('Xóa dự án ' . $dom) . '">' . ($cls === 'textbtn danger' ? 'Xóa' : 'Xóa dự án') . '</button></form>';
}

function do_ads_project_delete(): void
{
    $user = require_login();
    $dom  = ads_norm_domain((string) ($_POST['d'] ?? ''));
    if ($dom === '') {
        flash('Tên miền không hợp lệ.', 'err');
        redirect('/ads');
    }
    [$edited, $removed] = ads_project_delete($dom, $user);
    flash($edited + $removed ? 'Đã xóa dự án ' . $dom . ': ' . ($removed ? $removed . ' lần quét chỉ có dự án này đã xóa hẳn' : '') . ($removed && $edited ? ', ' : '') . ($edited ? $edited . ' lần quét nhiều dự án đã bỏ phần của ' . $dom : '') . '.'
        : 'Không có lần quét nào của bạn có dự án ' . $dom . '.', $edited + $removed ? 'ok' : 'err');
    redirect('/ads');
}

/** Biểu đồ cột so sánh các dự án, đổi chỉ số bằng nút (không có JS thì hiện số mẫu). */
function ads_compare_chart(array $stats): string
{
    $metrics = ['n' => 'Số mẫu', 'act' => 'Mẫu còn chạy', 'acc' => 'Tài khoản', 'acc_run' => 'Tài khoản còn chạy', 'third' => 'Đối thủ', 'countries' => 'Quốc gia'];
    $rows    = $stats;
    usort($rows, fn($a, $b) => $b['n'] <=> $a['n']);
    $max = max(1, ...array_column($rows, 'n'));
    $h   = '<section class="panel" id="bieu-do-so-sanh" data-mchart><div class="ads-chead"><h2>Biểu đồ so sánh</h2><div class="seg-control ads-seg" role="group" aria-label="Chỉ số so sánh">';
    foreach ($metrics as $k => $l) {
        $h .= '<button type="button" class="' . ($k === 'n' ? 'on' : '') . '" data-m="' . $k . '" aria-pressed="' . ($k === 'n' ? 'true' : 'false') . '">' . e($l) . '</button>';
    }
    $h .= '</div></div><div class="ads-bars" role="list">';
    foreach ($rows as $s) {
        $data = '';
        foreach ($metrics as $k => $_) {
            $data .= ' data-v-' . $k . '="' . (int) $s[$k] . '"';
        }
        $h .= '<div class="ads-bar" role="listitem"' . $data . '><span class="lab"><a href="' . e(ads_site_url($s['domain'], (int) $s['scan']['id'])) . '">' . e($s['domain']) . '</a></span>'
            . '<span class="track"><i class="run" style="width:' . round($s['n'] / $max * 100, 2) . '%"></i></span><span class="val">' . lc_n($s['n']) . '</span></div>';
    }
    return $h . '</div></section>';
}

/** Màu ô của bảng tô màu: nền xanh đậm dần theo giá trị (căn bậc hai để ô nhỏ vẫn thấy). */
function ads_heat(int $n, int $max): string
{
    if ($n <= 0) {
        return '';
    }
    $a = round(0.1 + 0.8 * sqrt($n / max(1, $max)), 3);
    return ' style="background:rgba(30,64,175,' . $a . ')' . ($a > 0.5 ? ';color:#fff' : '') . '"';
}

/** Ma trận quốc gia × dự án: số mẫu của từng dự án ở từng nước, kèm số đối thủ ở nước đó. */
function ads_country_matrix(array $slices, array $f, bool $linkCountry = true): string
{
    $geo  = array_values(array_filter($slices, fn($s) => $s['geo_mode']));
    $old  = count($slices) - count($geo);
    $h    = '<section class="panel flush" id="ma-tran"><div class="panelhead pad"><h2>Quốc gia × dự án</h2><span class="hint">Số mẫu quảng cáo của từng dự án ở từng nước; ô càng đậm càng nhiều</span></div>';
    if (!$geo) {
        return $h . '<p class="muted ads-pad">Chưa có lần quét nào có số theo từng nước (các lần quét trước v0.38.0). Quét lại để có bảng này.</p></section>';
    }
    $m = $names = $rivals = [];
    foreach ($geo as $s) {
        foreach ($s['countries'] as $c) {
            if ($c['n'] > 0) {
                $m[$c['iso']][$s['domain']] = $c['n'];
                $names[$c['iso']] = $c['name'];
            }
        }
    }
    // v0.46.0: số đối thủ (tài khoản không phải chủ dự án, không đếm trùng) có mẫu ở từng nước
    $byName = array_flip($names);
    foreach (ads_flat($geo) as $r) {
        if ($r['loai'] !== 'Đối thủ') {
            continue;
        }
        foreach ($r['geo_mc'] as $nm => $n) {
            if ($n > 0 && isset($byName[$nm])) {
                $rivals[$byName[$nm]][$r['adv']] = true;
            }
        }
    }
    if (!$m) {
        return $h . '<p class="muted ads-pad">Các dự án đang so chưa có quảng cáo ở nước nào.</p></section>';
    }
    $nr = fn(string $iso): int => count($rivals[$iso] ?? []);
    uksort($m, fn($a, $b) => ($nr((string) $b) <=> $nr((string) $a)) ?: (array_sum($m[$b]) <=> array_sum($m[$a])) ?: strcmp($names[$a], $names[$b]));
    $max  = max(array_map('max', $m));
    $doms = array_column($geo, 'domain');
    $nd   = count($doms);
    $head = '<thead><tr><th>Quốc gia</th><th class="num">Số đối thủ</th>' . ($nd > 1 ? '<th class="num">Số dự án có quảng cáo</th>' : '') . '<th class="num">Tổng mẫu</th>';
    foreach ($doms as $d) {
        $head .= '<th class="num ads-mx-dom"><a href="' . e(ads_site_url($d)) . '">' . e($d) . '</a></th>';
    }
    $head .= '</tr></thead>';
    $row = function (string $iso, array $by) use ($doms, $names, $max, $nd, $f, $linkCountry, $nr): string {
        $r = '<tr><th scope="row" class="nowrap">' . ($linkCountry ? '<a href="' . e(url('/ads', ads_query($f, ['xn' => $iso, 'p' => null]))) . '#theo-nuoc" title="Xem các dự án và tài khoản ở ' . e($names[$iso]) . '">' . e($names[$iso]) . '</a>' : e($names[$iso])) . '</th>'
            . '<td class="num"><b>' . lc_n($nr($iso)) . '</b></td>' . ($nd > 1 ? '<td class="num">' . count($by) . '<small class="muted">/' . $nd . '</small></td>' : '') . '<td class="num">' . lc_n(array_sum($by)) . '</td>';
        foreach ($doms as $d) {
            $n  = $by[$d] ?? 0;
            $r .= '<td class="num ads-mx"' . ads_heat($n, $max) . ' title="' . e($d . ' ở ' . $names[$iso] . ': ' . $n . ' mẫu') . '">' . ($n ? lc_n($n) : '<span class="muted">·</span>') . '</td>';
        }
        return $r . '</tr>';
    };
    $isos = array_keys($m);
    $h   .= '<p class="hint ads-pad">' . lc_n(count($m)) . ' nước có quảng cáo của ít nhất một dự án. "Số đối thủ" là số tài khoản quảng cáo không phải chủ dự án có mẫu ở nước đó (không đếm trùng). Xếp theo số đối thủ rồi tổng mẫu: nước ở trên là nơi cạnh tranh nhiều nhất, nước ít đối thủ là chỗ còn ít người chạy. ' . ($linkCountry ? 'Bấm tên nước để xem chi tiết.' : '')
        . ($old ? ' ' . $old . ' dự án quét bằng cách cũ (trước v0.38.0) không có trong bảng.' : '') . '</p>'
        . '<div class="ads-tablewrap"><table class="lc-table ads-matrix" data-sort-table>' . $head . '<tbody>';
    foreach (array_slice($isos, 0, 30) as $iso) {
        $h .= $row($iso, $m[$iso]);
    }
    $h .= '</tbody></table></div>';
    if (count($isos) > 30) {
        $h .= '<details class="ads-more"><summary class="pad">Xem thêm ' . (count($isos) - 30) . ' nước</summary><div class="ads-tablewrap"><table class="lc-table ads-matrix" data-sort-table>' . $head . '<tbody>';
        foreach (array_slice($isos, 30) as $iso) {
            $h .= $row($iso, $m[$iso]);
        }
        $h .= '</tbody></table></div></details>';
    }
    return $h . '</section>';
}

/** Xem theo một nước: các dự án xếp theo số mẫu ở nước đó và các tài khoản đang có mẫu ở đó. */
function ads_country_view(array $slices, array $f): string
{
    $by = $names = [];
    foreach ($slices as $s) {
        foreach ($s['geo_mode'] ? $s['countries'] : [] as $c) {
            if ($c['n'] > 0) {
                $by[$c['iso']] = ($by[$c['iso']] ?? 0) + 1;
                $names[$c['iso']] = $c['name'];
            }
        }
    }
    if (!$by) {
        return '';
    }
    uksort($by, fn($a, $b) => ($by[$b] <=> $by[$a]) ?: strcmp($names[$a], $names[$b]));
    $iso = isset($names[$f['xn']]) ? $f['xn'] : (string) array_key_first($by);
    $nm  = $names[$iso];
    $o   = '';
    foreach ($by as $k => $n) {
        $o .= '<option value="' . e($k) . '"' . ($k === $iso ? ' selected' : '') . '>' . e($names[$k] . ' (' . $n . ' dự án)') . '</option>';
    }
    $keep = '';
    foreach (ads_query($f, ['xn' => null, 'p' => null]) as $k => $v) {
        $keep .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
    }
    $h = '<section class="panel flush" id="theo-nuoc"><div class="panelhead pad"><h2>Xem theo một nước: ' . e($nm) . '</h2></div>'
        . '<form class="ads-filters ads-tf" method="get" action="' . e(url('/ads')) . '#theo-nuoc">' . $keep . '<label class="ads-fq">Quốc gia<select name="xn">' . $o . '</select></label><div class="ads-fbtns"><button class="btn quiet">Xem</button></div></form>';
    // dự án
    $rows = [];
    foreach ($slices as $s) {
        if (!$s['geo_mode']) {
            continue;
        }
        $c = array_values(array_filter($s['countries'], fn($c) => $c['iso'] === $iso))[0] ?? null;
        if ($c && $c['n'] > 0) {
            $rows[] = ['domain' => $s['domain'], 'n' => $c['n'], 'accs' => $c['accs'], 'all' => array_sum(array_column($s['accounts'], 'n')), 'link' => $c['link']];
        }
    }
    usort($rows, fn($a, $b) => $b['n'] <=> $a['n']);
    $max = max(1, ...array_column($rows, 'n'));
    $h  .= '<div class="ads-pad ads-cv"><h3>Dự án có quảng cáo ở ' . e($nm) . '</h3><div class="ads-bars ads-cvbars" role="list">';
    foreach ($rows as $r) {
        $tip = $r['domain'] . ': ' . $r['n'] . ' mẫu ở ' . $nm . ' (' . ($r['all'] ? round($r['n'] / $r['all'] * 100) : 0) . '% tổng mẫu của dự án), ' . $r['accs'] . ' tài khoản';
        $h  .= '<div class="ads-bar" role="listitem" title="' . e($tip) . '"><span class="lab"><a href="' . e(ads_site_url($r['domain'])) . '">' . e($r['domain']) . '</a></span><span class="track"><i class="run" style="width:' . round($r['n'] / $max * 100, 2) . '%"></i></span><span class="val">' . lc_n($r['n']) . '<span class="sr-only">. ' . e($tip) . '</span></span></div>';
    }
    $h .= '</div></div>';
    // tài khoản ở nước này (bảng rộng hết khung)
    $accs = [];
    foreach (ads_flat($slices) as $r) {
        $n = (int) ($r['geo_mc'][$nm] ?? 0);
        if ($n > 0 && $r['geo_mode']) {
            $accs[] = $r + ['n_here' => $n];
        }
    }
    usort($accs, fn($a, $b) => ($b['n_here'] <=> $a['n_here']) ?: strcmp($a['name'], $b['name']));
    $h .= '<h3 class="ads-pad">Tài khoản có mẫu ở ' . e($nm) . ' <span class="muted">(' . lc_n(count($accs)) . ')</span></h3><div class="ads-tablewrap ads-scrollbox"><table class="lc-table" data-sort-table><thead><tr><th>Tài khoản</th><th>Dự án</th><th data-sort="text">Loại</th><th class="num">Mẫu ở ' . e($nm) . '</th><th class="num">Tổng mẫu</th><th class="num">Còn chạy</th><th class="num">Số ngày chạy</th></tr></thead><tbody>';
    foreach ($accs as $r) {
        $h .= '<tr><td><a href="' . e($r['link']) . '" target="_blank" rel="noopener"><b>' . e($r['name']) . '</b></a><small class="cellnote">' . e($r['legal'] !== '' ? $r['legal'] . ' · ' . $r['nuoc_dk'] : $r['nuoc_dk']) . '</small></td>'
            . '<td class="nowrap">' . e($r['domain']) . '</td><td>' . e($r['loai']) . '</td><td class="num">' . lc_n($r['n_here']) . '</td><td class="num">' . lc_n($r['n']) . '</td><td class="num' . ($r['act'] ? ' ads-on' : '') . '">' . lc_n($r['act']) . '</td>' . ads_days_td($r['span']) . '</tr>';
    }
    if (!$accs) {
        $h .= '<tr><td colspan="7" class="muted">Không có tài khoản nào.</td></tr>';
    }
    return $h . '</tbody></table></div></section>';
}

/** Tài khoản quảng cáo chạy cho từ hai dự án trở lên (thường là affiliate, agency). */
function ads_shared_accounts(array $flat): array
{
    $g = [];
    foreach ($flat as $r) {
        $g[$r['adv']][] = $r;
    }
    $out = [];
    foreach ($g as $adv => $rs) {
        $doms = array_unique(array_column($rs, 'domain'));
        if (count($doms) < 2) {
            continue;
        }
        usort($rs, fn($a, $b) => $b['n'] <=> $a['n']);
        $out[] = ['adv' => $adv, 'name' => $rs[0]['name'], 'legal' => $rs[0]['legal'], 'nuoc_dk' => $rs[0]['nuoc_dk'], 'link' => $rs[0]['link'], 'rows' => $rs,
            'n' => array_sum(array_column($rs, 'n')), 'act' => array_sum(array_column($rs, 'act')), 'doms' => count($doms)];
    }
    usort($out, fn($a, $b) => ($b['doms'] <=> $a['doms']) ?: ($b['n'] <=> $a['n']));
    return $out;
}

function ads_shared_section(array $shared): string
{
    $h = '<section class="panel flush" id="chay-nhieu-san"><div class="panelhead pad"><h2>Đối thủ chạy cho nhiều dự án <span class="muted">(' . lc_n(count($shared)) . ')</span></h2></div>'
        . '<p class="hint ads-pad">Cùng một tài khoản quảng cáo có mẫu trỏ về từ hai dự án trở lên: thường là affiliate, IB hoặc agency. Đây là đối thủ trực tiếp về từ khóa và cũng có thể là đối tác.</p>';
    if (!$shared) {
        return $h . '<p class="muted ads-pad">Không có tài khoản nào chạy cho từ hai dự án trở lên trong phạm vi đang so.</p></section>';
    }
    $h .= '<div class="ads-tablewrap"><table class="lc-table" data-sort-table><thead><tr><th>Tài khoản</th><th>Nước đăng ký</th><th class="num">Số dự án</th><th data-nosort>Dự án (số mẫu)</th><th class="num">Tổng mẫu</th><th class="num">Còn chạy</th><th data-nosort><span class="sr-only">Xem</span></th></tr></thead><tbody>';
    foreach ($shared as $s) {
        $h .= '<tr><td><b>' . e($s['name']) . '</b><small class="cellnote">' . e(($s['legal'] !== '' ? $s['legal'] . ' · ' : '') . $s['adv']) . '</small></td><td>' . e($s['nuoc_dk']) . '</td><td class="num">' . $s['doms'] . '</td>'
            . '<td>' . implode(', ', array_map(fn($r) => '<a href="' . e(ads_site_url($r['domain'])) . '">' . e($r['domain']) . '</a> (' . lc_n($r['n']) . ')', $s['rows'])) . '</td>'
            . '<td class="num">' . lc_n($s['n']) . '</td><td class="num' . ($s['act'] ? ' ads-on' : '') . '">' . lc_n($s['act']) . '</td><td class="nowrap"><a href="' . e($s['link']) . '" target="_blank" rel="noopener">Xem</a></td></tr>';
    }
    return $h . '</tbody></table></div></section>';
}

/* ---------------- trang chi tiết một website ---------------- */

/** Biểu đồ cột đơn giản: [[nhãn, giá trị, chú thích, lớp màu], ...]. */
function ads_simple_bars(array $items): string
{
    if (!$items) {
        return '<p class="muted">Chưa có dữ liệu.</p>';
    }
    $max = max(1, ...array_map(fn($i) => (int) $i[1], $items));
    $h   = '<div class="ads-bars" role="list">';
    foreach ($items as [$lab, $v, $tip, $cls]) {
        $h .= '<div class="ads-bar" role="listitem" title="' . e($tip) . '"><span class="lab">' . e($lab) . '</span><span class="track"><i class="' . $cls . '" style="width:' . round($v / $max * 100, 2) . '%"></i></span><span class="val">' . lc_n($v) . '<span class="sr-only">. ' . e($tip) . '</span></span></div>';
    }
    return $h . '</div>';
}

/** Ma trận tài khoản × quốc gia của một website: tài khoản nhiều mẫu nhất, các nước nhiều mẫu nhất. */
function ads_account_country_matrix(array $sl, array $flat): string
{
    $h = '<section class="panel flush" id="tk-quoc-gia"><div class="panelhead pad"><h2>Quốc gia chạy của từng tài khoản</h2><span class="hint">Số mẫu của tài khoản hiển thị ở nước đó</span></div>';
    if (!$sl['geo_mode']) {
        return $h . '<p class="muted ads-pad">Lần quét này theo cách cũ (trước v0.38.0), chưa có số theo nước. Quét lại để có bảng này.</p></section>';
    }
    $cs = array_slice(array_values(array_filter($sl['countries'], fn($c) => $c['n'] > 0)), 0, 12);
    if (!$cs || !$flat) {
        return $h . '<p class="muted ads-pad">Chưa có tài khoản nào có quảng cáo theo nước.</p></section>';
    }
    $rows = $flat;
    usort($rows, fn($a, $b) => ($b['n'] <=> $a['n']) ?: strcmp($a['name'], $b['name']));
    $max = 1;
    foreach ($rows as $r) {
        foreach ($cs as $c) {
            $max = max($max, (int) ($r['geo_mc'][$c['name']] ?? 0));
        }
    }
    $more = count($rows) > 40 ? count($rows) - 40 : 0;
    $h   .= '<p class="hint ads-pad">' . ($more ? '40 tài khoản nhiều mẫu nhất' : 'Mọi tài khoản') . ' × ' . count($cs) . ' nước nhiều mẫu nhất của website. Cột "Số nước" đếm mọi nước tài khoản có mẫu.</p>'
        . '<div class="ads-tablewrap"><table class="lc-table ads-matrix" data-sort-table><thead><tr><th>Tài khoản</th><th data-sort="text">Loại</th><th class="num">Tổng mẫu</th><th class="num">Số ngày chạy</th><th class="num">Số nước</th>';
    foreach ($cs as $c) {
        $h .= '<th class="num ads-mx-dom">' . e($c['name']) . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    foreach (array_slice($rows, 0, 40) as $r) {
        $h .= '<tr><th scope="row"><a href="' . e($r['link']) . '" target="_blank" rel="noopener" title="' . e($r['name']) . '">' . e($r['name']) . '</a><small class="cellnote">' . e($r['adv']) . '</small></th><td>' . e($r['loai']) . '</td><td class="num">' . lc_n($r['n']) . '</td>' . ads_days_td($r['span']) . '<td class="num">' . count($r['geo_mc']) . '</td>';
        foreach ($cs as $c) {
            $n  = (int) ($r['geo_mc'][$c['name']] ?? 0);
            $h .= '<td class="num ads-mx"' . ads_heat($n, $max) . ' title="' . e($r['name'] . ' ở ' . $c['name'] . ': ' . $n . ' mẫu') . '">' . ($n ? lc_n($n) : '<span class="muted">·</span>') . '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>' . ($more ? '<p class="hint ads-pad">Còn ' . $more . ' tài khoản ít mẫu hơn: xem cột Quốc gia chạy ở bảng tài khoản bên dưới.</p>' : '') . '</section>';
}

/**
 * v0.45.1: dashboard tổng quan một website trong một lần quét: ô số liệu, dòng tình trạng, ba biểu đồ nhỏ,
 * 10 tài khoản nhiều mẫu nhất, quốc gia chạy của từng tài khoản, thời gian chạy của từng tài khoản.
 * Dùng ở trang chi tiết website và trang một lần quét chỉ có một website. $err429: số lần Google báo 429 (trang lần quét).
 */
function ads_site_overview(array $sl, array $scan, ?int $err429 = null): string
{
    $dom = $sl['domain'];
    $all = ads_flat([$sl]);
    $st  = ads_site_stats($sl);
    $ref = (int) strtotime($scan['scanned_at'] . ' UTC');
    $new = count(array_filter($all, fn($r) => $r['first_ts'] && $ref - $r['first_ts'] <= 30 * 86400));
    $pct = $st['acc'] ? round($st['third'] / $st['acc'] * 100) : 0;
    $h   = '<section class="ads-dash" id="tong-quan" aria-label="Tổng quan ' . e($dom) . '"><div class="kpis ads-kpis6">'
        . '<div><b>' . lc_n($st['acc']) . '</b><span>tài khoản quảng cáo<br><small>' . lc_n($st['acc_run']) . ' còn chạy 7 ngày</small></span></div>'
        . '<div><b>' . lc_n($st['third']) . '</b><span>tài khoản đối thủ<br><small>' . $pct . '% số tài khoản</small></span></div>'
        . '<div><b>' . lc_n($st['n']) . '</b><span>mẫu quảng cáo<br><small>' . lc_n($st['act']) . ' còn chạy 7 ngày</small></span></div>'
        . '<div><b>' . lc_n($st['countries']) . '</b><span>quốc gia có quảng cáo<br><small>' . e($st['top'] ? 'nhiều nhất: ' . $st['top'][0] : '') . '</small></span></div>'
        . '<div><b>' . lc_n($new) . '</b><span>tài khoản mới<br><small>bắt đầu chạy trong 30 ngày</small></span></div>'
        . '<div><b>' . e(ads_ts_d($st['first_ts']) ?: '–') . '</b><span>chạy quảng cáo từ<br><small>' . ($st['first_ts'] ? lc_n(intdiv(max(0, $ref - $st['first_ts']), 86400)) . ' ngày trước ngày quét' : '') . '</small></span></div></div>';
    // dòng tình trạng: một câu, không lặp số
    $state = $st['complete'] === null ? lc_badge('Bản quét cũ', 'muted') . ' Lần quét trước v0.38.0, chưa có số theo từng nước.'
        : ($st['complete'] ? lc_badge('Đủ dữ liệu', 'good') . ' Đã liệt kê hết mẫu và xét đủ các nước.'
            : lc_badge('Chưa đủ', 'warning') . ' ' . e(ads_complete_text($sl)));
    $h .= '<p class="ads-state">' . $state . ' <span class="muted">Quét ' . e(lc_dt($scan['scanned_at'], 'd/m/Y H:i'))
        . ($err429 ? ', Google báo 429 ' . lc_n($err429) . ' lần' : '') . '.</span>' . ($st['complete'] === false || $st['complete'] === null ? ' ' . ads_rescan_btn([$dom], 'Quét lại') : '') . '</p>';
    if ($scan['status'] === 'running') {
        $h .= '<div class="flash" data-autoreload="20">Kết quả tạm: tool đang xét tiếp quốc gia; trang tự cập nhật.</div>';
    }
    // ba biểu đồ nhỏ
    $type = [];
    foreach (['Chủ dự án', 'Đối thủ'] as $l) {
        foreach (['Còn chạy', 'Đã ngừng'] as $t) {
            $n      = count(array_filter($all, fn($r) => $r['loai'] === $l && $r['con_chay'] === $t));
            $type[] = [$l . ', ' . mb_strtolower($t), $n, $n . ' tài khoản ' . mb_strtolower($l) . ', ' . mb_strtolower($t), $t === 'Còn chạy' ? ($l === 'Chủ dự án' ? 'run' : 'third') : 'stop'];
        }
    }
    $reg = [];
    foreach ($all as $r) {
        $reg[$r['nuoc_dk']] = ($reg[$r['nuoc_dk']] ?? 0) + 1;
    }
    arsort($reg);
    $reg = array_slice($reg, 0, 8, true);
    $cs  = $sl['geo_mode'] ? array_slice(array_values(array_filter($sl['countries'], fn($c) => $c['n'] > 0)), 0, 10) : [];
    $h  .= '<div class="ads-grid3">'
        . '<section class="panel"><h2>Loại và trạng thái tài khoản</h2>' . ads_simple_bars($type) . '</section>'
        . '<section class="panel"><h2>Nước đăng ký tài khoản</h2>' . ads_simple_bars(array_map(fn($k, $v) => [(string) $k, $v, $k . ': ' . $v . ' tài khoản', 'run'], array_keys($reg), $reg)) . '</section>'
        . '<section class="panel" id="quoc-gia-chart"><h2>10 nước nhiều mẫu nhất</h2>' . ($sl['geo_mode'] ? ads_simple_bars(array_map(fn($c) => [$c['name'], $c['n'], $c['name'] . ': ' . $c['n'] . ' mẫu, ' . $c['accs'] . ' tài khoản', 'run'], $cs)) : '<p class="muted">Bản quét cũ chưa có số theo nước.</p>') . '</section>'
        . '</div>';
    // 10 tài khoản nhiều mẫu nhất
    $top = $all;
    usort($top, fn($a, $b) => ($b['n'] <=> $a['n']) ?: strcmp($a['name'], $b['name']));
    if ($top) {
        $h .= '<section class="panel flush" id="top-tai-khoan"><div class="panelhead pad"><h2>10 tài khoản nhiều mẫu nhất</h2><span class="hint">Chiếm ' . ($st['n'] ? round(array_sum(array_column(array_slice($top, 0, 10), 'n')) / $st['n'] * 100) : 0) . '% số mẫu của website</span></div>'
            . '<div class="ads-tablewrap"><table class="lc-table" data-sort-table><thead><tr><th>Tài khoản</th><th data-sort="text">Loại</th><th>Nước đăng ký</th><th class="num">Số mẫu</th><th class="num">Còn chạy</th><th class="num">Số nước</th><th data-sort="num">Bắt đầu</th><th data-sort="num">Gần nhất</th><th class="num">Số ngày chạy</th><th data-nosort>Nước nhiều mẫu nhất</th></tr></thead><tbody>';
        foreach (array_slice($top, 0, 10) as $r) {
            $h .= '<tr><td><a href="' . e($r['link']) . '" target="_blank" rel="noopener"><b>' . e($r['name']) . '</b></a><small class="cellnote">' . e($r['adv']) . '</small></td><td class="nowrap">' . e($r['loai']) . '</td><td>' . e($r['nuoc_dk']) . '</td>'
                . '<td class="num">' . lc_n($r['n']) . '</td><td class="num' . ($r['act'] ? ' ads-on' : '') . '">' . lc_n($r['act']) . '</td><td class="num">' . count($r['geo_mc']) . '</td>'
                . '<td class="nowrap" data-v="' . ($r['first_ts'] ?: '') . '">' . e(ads_ts_d($r['first_ts'])) . '</td><td class="nowrap" data-v="' . ($r['last_ts'] ?: '') . '">' . e(ads_ts_d($r['last_ts'])) . '</td>' . ads_days_td($r['span'])
                . '<td class="ads-geo">' . e(implode(', ', array_map(fn($k, $v) => $k . ' ' . $v, array_keys(array_slice($r['geo_mc'], 0, 3, true)), array_slice($r['geo_mc'], 0, 3, true)))) . '</td></tr>';
        }
        $h .= '</tbody></table></div></section>';
    }
    $h .= ads_account_country_matrix($sl, $all);
    $h .= ads_chart_time($all, 150, 'Thời gian chạy của từng tài khoản', 'Mỗi vạch đi từ ngày bắt đầu sớm nhất đến ngày hiển thị gần nhất của tài khoản');
    return $h . '</section>';
}

function page_ads_site(string $dom): void
{
    $user  = require_login();
    $admin = !empty($user['is_admin']);
    $dom   = ads_norm_domain($dom);
    $want  = (int) ($_GET['scan'] ?? 0);
    $own   = $admin ? '' : ' AND s.user_id = ' . (int) $user['id'];
    $hist  = $dom === '' ? [] : rows('SELECT s.*, d.creatives AS d_creatives, d.list_end AS d_list_end, d.geo_end AS d_geo_end,'
        . ' (SELECT COUNT(*) FROM ads_accounts a WHERE a.scan_id = s.id AND a.domain = d.domain) AS d_accounts,'
        . ' (SELECT COUNT(*) FROM ads_countries c WHERE c.scan_id = s.id AND c.domain = d.domain AND c.n > 0) AS d_countries'
        . ' FROM ads_domains d JOIN ads_scans s ON s.id = d.scan_id WHERE d.domain = ?' . $own . ' ORDER BY s.scanned_at DESC, s.id DESC LIMIT 60', [$dom]);
    if (!$hist) {
        http_response_code(404);
        ads_render('Không có dữ liệu', '<p class="muted">Chưa có lần quét nào của ' . e($dom !== '' ? $dom : 'tên miền này') . '. ' . ($dom !== '' ? ads_rescan_btn([$dom], 'Quét ngay') : '') . '</p>', [['Quét dự án', '/ads']]);
        return;
    }
    $scan = $hist[0];
    foreach ($hist as $hs) {
        if ((int) $hs['id'] === $want) {
            $scan = $hs;
        }
    }
    $sid  = (int) $scan['id'];
    $sl   = ads_collect([[$scan, $dom]])[0];
    $all  = ads_flat([$sl]);
    $keep = array_merge(['d' => $dom], $sid !== (int) $hist[0]['id'] ? ['scan' => $sid] : []);
    $path = '/ads/site';

    $h = ads_site_overview($sl, $scan);
    $h .= ads_geo_section([$sl]);

    // bảng tài khoản: lọc, sắp xếp, chia trang
    $f      = ads_filters($_GET);
    $f['u'] = 0;
    $f['san'] = '';
    $rows   = ads_sort(ads_apply($all, $f), $f['sort'], $f['dir']);
    $total  = count($rows);
    $pages  = max(1, (int) ceil($total / ADS_PER_PAGE));
    $page   = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
    $link   = fn(array $over = []): string => url($path, array_merge(ads_query($f, $over), $keep));
    $back   = $path . (($q = http_build_query(array_merge(ads_query($f, ['p' => $page]), $keep))) !== '' ? '?' . $q : '');
    $h .= '<section class="panel flush" id="bang"><div class="panelhead pad"><h2>Tài khoản nhà quảng cáo <span class="muted">(' . ($total !== count($all) ? lc_n($total) . ' / ' : '') . lc_n(count($all)) . ')</span></h2>'
        . ($all ? '<a class="btn quiet" href="' . e(url('/ads/scans/' . $sid . '/export', array_merge(ads_query($f), ['san' => $dom]))) . '">Tải Excel</a>' : '') . '</div>'
        . ($all ? ads_filter_form($all, $f, $path, '', 'bang', $keep) : '')
        . ads_table(array_slice($rows, ($page - 1) * ADS_PER_PAGE, ADS_PER_PAGE), $f, $link, $back, $user, true) . '</section>'
        . lc_pager($total, $page, ADS_PER_PAGE, fn(int $p) => $link(['p' => $p]) . '#bang');
    $h .= ads_hidden_section([$sl], $back, $user);

    // lịch sử quét
    $h .= '<section class="panel flush" id="lich-su"><div class="panelhead pad"><h2>Các lần quét ' . e($dom) . ' <span class="muted">(' . count($hist) . ')</span></h2></div><div class="ads-tablewrap"><table class="lc-table" data-sort-table><thead><tr>'
        . '<th data-sort="num">Ngày quét</th><th class="num">Số mẫu</th><th class="num">Tài khoản</th><th class="num">Quốc gia có quảng cáo</th><th data-sort="text">Đủ dữ liệu</th><th data-nosort><span class="sr-only">Xem</span></th></tr></thead><tbody>';
    foreach ($hist as $hs) {
        $gm   = !empty($hs['geo_mode']);
        $done = !$gm ? '<span class="muted">Bản quét cũ</span>' : ((int) $hs['d_list_end'] === 1 && ((int) $hs['d_accounts'] === 0 || (int) $hs['d_geo_end'] === 1) ? lc_badge('Đủ', 'good') : lc_badge('Chưa đủ', 'warning'));
        $h   .= '<tr' . ((int) $hs['id'] === $sid ? ' class="ads-cur"' : '') . '><td class="nowrap" data-v="' . (int) strtotime($hs['scanned_at'] . ' UTC') . '">' . e(lc_dt($hs['scanned_at'], 'd/m/Y H:i')) . ((int) $hs['id'] === $sid ? ' <small class="muted">(đang xem)</small>' : '') . '</td>'
            . '<td class="num">' . lc_n((int) $hs['d_creatives']) . '</td><td class="num">' . lc_n((int) $hs['d_accounts']) . '</td><td class="num">' . ($gm ? lc_n((int) $hs['d_countries']) : '') . '</td><td>' . $done . '</td>'
            . '<td class="nowrap"><div class="ads-rowacts"><a href="' . e(ads_site_url($dom, (int) $hs['id'] === (int) $hist[0]['id'] ? null : (int) $hs['id'])) . '">Xem chi tiết</a><a href="' . e(url('/ads/scans/' . $hs['id'])) . '">Cả lần quét</a></div></td></tr>';
    }
    $h .= '</tbody></table></div></section>';

    $acts = ads_rescan_btn([$dom], 'Quét lại', 'btn') . '<a class="btn quiet" href="' . e(ADS_ATC . '/?region=anywhere&domain=' . $dom) . '" target="_blank" rel="noopener">Transparency Center</a>'
        . ads_project_delete_btn($dom, count($hist), 'btn quiet lc-danger');
    ads_render($dom, $h, [['Quét dự án', '/ads']],
        '<p class="sub">Lần quét ' . e(lc_dt($scan['scanned_at'], 'd/m/Y H:i')) . ($sid !== (int) $hist[0]['id'] ? ' (bản cũ; <a href="' . e(ads_site_url($dom)) . '">xem lần mới nhất</a>)' : '') . ' · ' . count($hist) . ' lần quét có ' . e($dom) . '</p>', $acts, 'domains.js');
}

/* ---------------- nhóm dự án ---------------- */

/** @return string[] tên miền của nhóm, giữ thứ tự */
function ads_group_domains(array $g): array
{
    return array_values(array_filter(array_map('trim', explode(',', (string) $g['domains']))));
}

/** Nhóm người dùng thấy được (quản trị viên: mọi nhóm). */
function ads_group_list(array $user): array
{
    return !empty($user['is_admin'])
        ? rows('SELECT g.*, u.email FROM ads_groups g LEFT JOIN users u ON u.id = g.user_id ORDER BY g.user_id = ? DESC, g.name', [(int) $user['id']])
        : rows('SELECT g.*, ? AS email FROM ads_groups g WHERE g.user_id = ? ORDER BY g.name', [$user['email'], (int) $user['id']]);
}

function ads_group_get(int $id, array $user): ?array
{
    $g = row('SELECT * FROM ads_groups WHERE id = ?', [$id]);
    return $g && ((int) $g['user_id'] === (int) $user['id'] || !empty($user['is_admin'])) ? $g : null;
}

/** Kiểm tra tên và tên miền gửi lên: [tên, tên miền[], lỗi]. */
function ads_group_input(): array
{
    $name = short(trim((string) ($_POST['name'] ?? '')), 120);
    $doms = [];
    foreach (preg_split('/[\s,;]+/', (string) ($_POST['domains'] ?? '')) ?: [] as $d) {
        if (($n = ads_norm_domain((string) $d)) !== '' && !in_array($n, $doms, true)) {
            $doms[] = $n;
        }
    }
    $err = $name === '' ? 'Đặt tên cho nhóm.' : (!$doms ? 'Nhóm cần ít nhất một tên miền dự án.' : (count($doms) > ADS_MAX_DOMAINS ? 'Một nhóm tối đa ' . ADS_MAX_DOMAINS . ' tên miền (bằng số tên miền một lần quét).' : null));
    return [$name, $doms, $err];
}

function page_ads_groups(): void
{
    $user   = require_login();
    $admin  = !empty($user['is_admin']);
    $groups = ads_group_list($user);
    $have   = array_flip(array_column(ads_latest_pairs($user), 1));
    $h      = '<section class="panel" id="tao-nhom"><h2>Tạo nhóm dự án</h2><p class="hint">Một nhóm là bộ dự án anh muốn so với nhau, ví dụ các dự án cùng nhắm một thị trường. Dashboard Quét dự án chọn được nhóm để chỉ so các dự án đó; nút "Quét lại cả nhóm" quét các dự án cùng lúc để số liệu cùng thời điểm.</p>'
        . '<form method="post" action="' . e(url('/ads/groups')) . '" class="ads-groupform">' . csrf_field()
        . '<label>Tên nhóm<input name="name" maxlength="120" required placeholder="vd. Forex nhắm Việt Nam"></label>'
        . '<label>Tên miền các dự án<textarea name="domains" rows="4" required placeholder="Mỗi dòng một tên miền, vd.&#10;deriv.com&#10;exness.com"></textarea></label>'
        . '<div><button class="btn">Tạo nhóm</button></div></form></section>';
    $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Nhóm dự án <span class="muted">(' . count($groups) . ')</span></h2></div>';
    if (!$groups) {
        $h .= '<p class="muted ads-pad">Chưa có nhóm nào.</p>';
    }
    foreach ($groups as $g) {
        $doms = ads_group_domains($g);
        $miss = array_values(array_filter($doms, fn($d) => !isset($have[$d])));
        $h   .= '<div class="ads-group"><div class="ads-group-head"><div><h3>' . e($g['name']) . '</h3><p class="muted">' . count($doms) . ' dự án: ' . e(implode(', ', $doms))
            . ($miss ? ' · <span class="ads-warn">' . count($miss) . ' dự án chưa quét</span>' : '') . ($admin && (int) $g['user_id'] !== (int) $user['id'] ? ' · của ' . e((string) $g['email']) : '') . '</p></div>'
            . '<div class="ads-rowacts"><a class="btn" href="' . e(url('/ads', ['nhom' => $g['id']])) . '">Xem so sánh</a>' . ads_rescan_btn($doms, 'Quét lại cả nhóm') . '</div></div>'
            . '<details><summary>Sửa hoặc xóa nhóm</summary><form method="post" action="' . e(url('/ads/groups/' . $g['id'])) . '" class="ads-groupform">' . csrf_field()
            . '<label>Tên nhóm<input name="name" maxlength="120" required value="' . e($g['name']) . '"></label>'
            . '<label>Tên miền các dự án<textarea name="domains" rows="4" required>' . e(implode("\n", $doms)) . '</textarea></label>'
            . '<div class="ads-rowacts"><button class="btn">Lưu</button></div></form>'
            . '<form method="post" action="' . e(url('/ads/groups/' . $g['id'] . '/delete')) . '" class="inline" data-confirm="Xóa nhóm ' . e($g['name']) . '? Các lần quét vẫn giữ nguyên.">' . csrf_field() . '<button class="textbtn danger">Xóa nhóm</button></form></details></div>';
    }
    $h .= '</section>';
    ads_render('Nhóm dự án', $h, [['Quét dự án', '/ads']], '<p class="sub">Bộ dự án để so sánh với nhau trên dashboard và quét lại cùng lúc.</p>', '<a class="btn quiet" href="' . e(url('/ads')) . '">Về dashboard</a>');
}

function do_ads_group_save(?int $id): void
{
    $user = require_login();
    $g    = $id ? ads_group_get($id, $user) : null;
    if ($id && !$g) {
        http_response_code(404);
        exit('Không tìm thấy nhóm này.');
    }
    [$name, $doms, $err] = ads_group_input();
    if (!$err && !$id && (int) val('SELECT COUNT(*) FROM ads_groups WHERE user_id = ?', [(int) $user['id']]) >= ADS_GROUP_MAX) {
        $err = 'Mỗi người tối đa ' . ADS_GROUP_MAX . ' nhóm.';
    }
    if ($err) {
        flash($err, 'err');
        redirect('/ads/groups');
    }
    if ($g) {
        q('UPDATE ads_groups SET name = ?, domains = ?, updated_at = ? WHERE id = ?', [$name, implode(',', $doms), now(), $id]);
        flash('Đã lưu nhóm ' . $name . ' (' . count($doms) . ' dự án).');
    } else {
        q('INSERT INTO ads_groups (user_id, name, domains, created_at, updated_at) VALUES (?,?,?,?,?)', [(int) $user['id'], $name, implode(',', $doms), now(), now()]);
        flash('Đã tạo nhóm ' . $name . ' (' . count($doms) . ' dự án). Bấm "Xem so sánh" để so các dự án này.');
    }
    redirect('/ads/groups');
}

function do_ads_group_delete(int $id): void
{
    $user = require_login();
    $g    = ads_group_get($id, $user);
    if (!$g) {
        http_response_code(404);
        exit('Không tìm thấy nhóm này.');
    }
    q('DELETE FROM ads_groups WHERE id = ?', [$id]);
    flash('Đã xóa nhóm ' . $g['name'] . '.');
    redirect('/ads/groups');
}
