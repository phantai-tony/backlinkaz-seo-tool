<?php
/** Ước tính traffic: tra nhiều website, lịch sử các lô, trang chi tiết một website, cài đặt dữ liệu. Phần xử lý ở app/Traffic.php. */
declare(strict_types=1);

function tr_render(string $title, string $body, array $crumbs = [], string $sub = ''): void
{
    render($title, $body, ['nav' => 'traffic', 'tool' => 'traffic', 'crumbs' => array_merge([['Website & audit', '/tools']], $crumbs), 'js' => 'domains.js',
        'sub' => $sub !== '' ? $sub : '<p class="sub">Mức traffic toàn cầu của bất kỳ website nào theo dữ liệu thật của Chrome (CrUX) và bảng xếp hạng Tranco. Miễn phí; cho biết bậc và xu hướng, không đưa ra số lượt truy cập bịa.</p>']);
}

function tr_url(string $more = '', array $q = []): string
{
    return url('/traffic' . $more, $q);
}

function tr_data_note(): string
{
    $m = tr_months();
    if (!$m) {
        $st   = tr_state();
        $user = current_user();
        return '<div class="flash warn" role="status"><b>' . ($st['want'] === 'build' ? 'Đang tải dữ liệu traffic' : 'Chưa có dữ liệu traffic trên máy chủ') . '.</b> '
            . ($st['want'] === 'build' ? e((string) $st['msg']) . ' (' . e((string) $st['pct']) . '%).' : ($user && $user['is_admin'] ? 'Vào <a href="' . e(url('/settings/traffic')) . '">Cài đặt dữ liệu traffic</a> và bấm <b>Tải dữ liệu</b> (khoảng 10–30 phút, chạy nền).' : 'Nhờ quản trị viên tải dữ liệu ở Cài đặt.')) . '</div>';
    }
    $t = tr_tranco_meta();
    return '<p class="hint rd-src">Dữ liệu: Chrome UX Report top 1 triệu toàn cầu, ' . count($m) . ' tháng (' . e(tr_month_label(end($m))) . ' – <b>' . e(tr_month_label($m[0])) . '</b>)'
        . ($t ? '; Tranco top 1 triệu cập nhật ' . e(lc_dt($t['built_at'], 'd/m/Y')) : '') . '. Tool tự lấy tháng mới khi Google phát hành (khoảng giữa tháng).</p>';
}

function tr_level_html(?int $rank): string
{
    [$label, $tone] = tr_level($rank);
    return '<span class="badge ' . $tone . '">' . e($label) . '</span>' . ($rank !== null ? ' <b class="tr-bucket">' . e(tr_bucket_label($rank)) . '</b>' : '');
}

function tr_trend_html(?int $t, ?int $old): string
{
    return match ($t) {
        1       => '<span class="tr-up" title="' . ($old === null ? 'Mới vào top 1 triệu' : 'Trước: ' . e(tr_bucket_label($old))) . '">▲ ' . ($old === null ? 'mới vào' : e(tr_bucket_label($old))) . '</span>',
        -1      => '<span class="tr-down" title="Trước: ' . ($old === null ? '—' : e(tr_bucket_label($old))) . '">▼ ' . ($old === null ? '' : e(tr_bucket_label($old))) . '</span>',
        0       => '<span class="muted" title="Giữ bậc">= giữ bậc</span>',
        default => '<span class="muted">—</span>',
    };
}

/** Tra traffic theo tháng mới nhất, 3 và 12 tháng trước (đủ cho bảng). */
function tr_lookup_table(array $list): array
{
    $all = tr_months();
    if (!$all) {
        return [];
    }
    $need = array_values(array_intersect([$all[0], tr_month_back($all[0], 3), tr_month_back($all[0], 12)], $all));
    $out  = [];
    foreach ($list as $d) {
        $out[$d] = ['crux' => [], 'rank' => null, 'tranco' => null];
    }
    foreach ($need as $ym) {
        foreach (tr_bin_lookup(tr_dir('crux/' . $ym . '.bin'), $list) as $d => $r) {
            $out[$d]['crux'][$ym] = $r;
        }
    }
    foreach ($out as &$x) {
        $x['rank'] = $x['crux'][$all[0]] ?? null;
    }
    unset($x);
    foreach (tr_bin_lookup(tr_dir('tranco/latest.bin'), $list) as $d => $r) {
        $out[$d]['tranco'] = $r;
    }
    return $out;
}

/** Trang chính: ô nhập + lịch sử các lô. POST: tạo lô rồi mở. */
function page_tr(): void
{
    $user = require_login();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        do_tr_lookup($user);
    }
    $h  = tr_data_note();
    $h .= '<section class="panel"><h2>Tra traffic</h2><form method="post" action="' . e(tr_url()) . '">' . csrf_field()
        . '<label>Website, mỗi dòng một tên (tối đa ' . lc_n(TR_MAX_LOOKUP) . ')<textarea name="domains" rows="7" required spellcheck="false" placeholder="coinmarketcap.com&#10;https://www.website.com/bai-viet"></textarea>'
        . '<span class="hint">Nhận cả URL; tên miền con được tính theo tên miền chính (lấy bậc cao nhất trong các tên miền con). Mỗi lần tra lưu thành một lô để xem lại.</span></label>'
        . '<label>Tên lô (không bắt buộc)<input name="name" maxlength="150" placeholder="Ví dụ: Site guest post crypto"></label>'
        . '<p class="lc-actions"><button class="btn"' . (tr_ready() ? '' : ' disabled') . '>Tra traffic</button></p></form></section>';
    $per   = 30;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $total = (int) val('SELECT COUNT(*) FROM tr_lookups WHERE user_id = ?', [$user['id']]);
    $lots  = rows('SELECT id, name, n, bad, ranked, month, created_at FROM tr_lookups WHERE user_id = ? ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$user['id']]);
    $h    .= '<section class="panel flush"><div class="panelhead pad"><h2>Lịch sử tra <span class="muted">(' . lc_n($total) . ')</span></h2></div><table class="lc-table lc-list"><thead><tr><th>Ngày tra</th><th>Lô</th><th class="num">Số tên</th><th class="num">Trong top 1 triệu</th><th>Tháng dữ liệu</th><th><span class="sr-only">Xóa</span></th></tr></thead><tbody>';
    foreach ($lots as $l) {
        $h .= '<tr><td class="nowrap">' . e(lc_dt($l['created_at'])) . '</td><td class="lc-name"><a href="' . e(tr_url('/history/' . (int) $l['id'])) . '"><b>' . e($l['name']) . '</b></a></td><td class="num">' . lc_n((int) $l['n']) . '</td>'
            . '<td class="num"><b class="goodnum">' . lc_n((int) $l['ranked']) . '</b></td><td>' . e($l['month'] ? tr_month_label((string) $l['month']) : '—') . '</td>'
            . '<td class="nowrap"><form method="post" action="' . e(tr_url('/history/' . (int) $l['id'])) . '" data-confirm="Xóa lô “' . e($l['name']) . '”?">' . csrf_field() . '<button class="textbtn danger" name="act" value="delete">Xóa</button></form></td></tr>';
    }
    if (!$lots) {
        $h .= '<tr><td colspan="6" class="muted">Chưa tra lô nào.</td></tr>';
    }
    $h .= '</tbody></table></section>' . lc_pager($total, $page, $per, fn(int $p) => tr_url('', $p > 1 ? ['p' => $p] : []));
    $h .= '<section class="panel"><h2>Cách đọc kết quả</h2><ul class="rd-how">'
        . '<li><b>Bậc CrUX</b> (Top 1K, 10K, 100K, 1M…): thứ bậc độ phổ biến của website trên toàn cầu theo lượt truy cập thật của người dùng Chrome, Google công bố hằng tháng. Đây là nguồn miễn phí sát thực tế nhất hiện có, nhưng chỉ chia theo bậc, không có số lượt truy cập.</li>'
        . '<li><b>Mức traffic</b>: Cực lớn (top 1 nghìn), Rất lớn (top 10 nghìn), Lớn (top 100 nghìn), Khá (top 500 nghìn), Trung bình (top 1 triệu). Ngoài top 1 triệu: website nhỏ, dữ liệu miễn phí không đủ để ước tính.</li>'
        . '<li><b>Xu hướng</b>: so bậc tháng mới nhất với 3 và 12 tháng trước (▲ lên bậc, ▼ xuống bậc).</li>'
        . '<li><b>Tranco</b>: thứ hạng tổng hợp nhiều nguồn (Chrome, Cloudflare, Umbrella, Majestic…), có số cụ thể nhưng là thứ hạng, không phải lượt truy cập.</li></ul></section>';
    tr_render('Ước tính traffic', $h);
}

function do_tr_lookup(array $user): never
{
    if (!tr_ready()) {
        flash('Chưa có dữ liệu traffic trên máy chủ.', 'err');
        redirect('/traffic');
    }
    [$parsed, $bad] = dc_parse((string) ($_POST['domains'] ?? ''));
    $list = array_slice(array_values(array_unique(array_column($parsed, 0))), 0, TR_MAX_LOOKUP);
    if (!$list) {
        flash('Chưa có tên miền hợp lệ nào.', 'err');
        redirect('/traffic');
    }
    $sorted = $list;
    sort($sorted);
    $hash  = md5(implode("\n", $sorted));
    $month = tr_months()[0];
    $have  = row('SELECT id, name, created_at FROM tr_lookups WHERE user_id = ? AND list_hash = ? AND month = ? ORDER BY id DESC LIMIT 1', [$user['id'], $hash, $month]);
    if ($have) {
        flash('Danh sách này đã tra lúc ' . lc_dt($have['created_at']) . ' (lô “' . $have['name'] . '”) với cùng dữ liệu tháng ' . tr_month_label($month) . ', mở lại lô cũ.');
        redirect('/traffic/history/' . (int) $have['id']);
    }
    $ranked = count(tr_bin_lookup(tr_dir('crux/' . $month . '.bin'), $list));
    $name   = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: (count($list) === 1 ? $list[0] : $list[0] . ' và ' . lc_n(count($list) - 1) . ' tên khác');
    q('INSERT INTO tr_lookups (user_id, name, n, bad, ranked, month, list_hash, domains, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
        [$user['id'], $name, count($list), $bad, $ranked, $month, $hash, implode("\n", $list), now()]);
    redirect('/traffic/history/' . (int) db()->lastInsertId());
}

/** Một lô: bảng kết quả theo dữ liệu mới nhất. */
function page_tr_lot(int $id): void
{
    $user = require_login();
    $l    = row('SELECT * FROM tr_lookups WHERE id = ? AND user_id = ?', [$id, $user['id']]);
    if (!$l) {
        http_response_code(404);
        tr_render('Không tìm thấy lô', '<section class="panel empty"><h2>Không tìm thấy lô này</h2><p><a href="' . e(tr_url()) . '">Về Ước tính traffic</a></p></section>', [['Ước tính traffic', '/traffic']]);
        return;
    }
    $list = array_values(array_filter(explode("\n", (string) $l['domains'])));
    $all  = tr_months();
    $hit  = tr_lookup_table($list);
    $cc   = function_exists('cc_meta') && cc_meta() ? cc_lookup($list) : [];
    if (in_array($_GET['export'] ?? '', ['xlsx', 'csv'], true) || in_array($_POST['fmt'] ?? '', ['xlsx', 'csv'], true)) {
        tr_export($l, $list, $hit, $cc);
    }
    $m0   = $all[0] ?? '';
    $m3   = $m0 ? tr_month_back($m0, 3) : '';
    $m12  = $m0 ? tr_month_back($m0, 12) : '';
    $tlds = [];
    foreach ($list as $d) {
        $t        = substr($d, strpos($d, '.') + 1);
        $tlds[$t] = ($tlds[$t] ?? 0) + 1;
    }
    arsort($tlds);
    $opts = '<option value="">Mọi đuôi (' . lc_n(count($list)) . ')</option>';
    foreach ($tlds as $t => $c) {
        $opts .= '<option value="' . e((string) $t) . '">.' . e((string) $t) . ' (' . lc_n($c) . ')</option>';
    }
    $ranked = count(array_filter($hit, fn($x) => $x['rank'] !== null));
    $h  = tr_data_note();
    $h .= '<section class="panel"><p class="hint" style="margin:0">Tra lúc <b>' . e(lc_dt($l['created_at'])) . '</b> · ' . lc_n(count($list)) . ' tên, <b>' . lc_n($ranked) . '</b> tên trong top 1 triệu toàn cầu tháng ' . e($m0 ? tr_month_label($m0) : '—') . '. Kết quả luôn theo dữ liệu mới nhất trên máy chủ.</p></section>';
    $th = fn(string $label, string $type, string $cls = '') => '<th' . ($cls ? ' class="' . $cls . '"' : '') . ' data-sort="' . $type . '" title="Bấm để sắp xếp">' . $label . '</th>';
    $h .= '<section class="panel flush"><div class="panelhead pad rd-head"><h2>Kết quả <span class="muted">(<span data-rd-shown>' . lc_n(count($list)) . '</span> tên)</span></h2>'
        . '<label class="dc-sort">Đuôi <select data-rd-tld aria-label="Lọc theo đuôi tên miền">' . $opts . '</select></label>'
        . '<form method="post" action="' . e(tr_url('/history/' . $id)) . '" class="rd-exp" data-rd-export>' . csrf_field() . '<input type="hidden" name="domains" value="' . e(implode("\n", $list)) . '" data-rd-domains>'
        . '<button class="btn quiet" name="fmt" value="xlsx">Xuất Excel</button><button class="btn quiet" name="fmt" value="csv">Xuất CSV</button></form></div>'
        . '<p class="hint rd-tip">Bấm tiêu đề cột để sắp xếp (lần đầu: traffic cao trước). Bấm tên để xem lịch sử từng tháng.</p>'
        . '<table class="lc-table rd-table tr-table" data-sort-table><thead><tr>' . $th('#', 'num', 'num') . $th('Website', 'text') . $th('Mức traffic (CrUX ' . ($m0 ? tr_month_label($m0) : '') . ')', 'num')
        . $th('So với 3 tháng', 'num') . $th('So với 12 tháng', 'num') . $th('Tranco', 'num', 'num') . ($cc ? $th('Điểm CC', 'num') : '') . '</tr></thead><tbody>';
    foreach ($list as $i => $d) {
        $x   = $hit[$d] ?? ['crux' => [], 'rank' => null, 'tranco' => null];
        $t3  = tr_trend($x['crux'], 3);
        $t12 = tr_trend($x['crux'], 12);
        $c   = $cc[$d] ?? null;
        $h  .= '<tr data-tld="' . e(substr($d, strpos($d, '.') + 1)) . '" data-domain="' . e($d) . '"><td class="num muted" data-v="' . ($i + 1) . '">' . ($i + 1) . '</td>'
            . '<td data-v="' . e($d) . '"><a href="' . e(tr_url('/site', ['d' => $d])) . '"><b>' . e($d) . '</b></a></td>'
            . '<td data-v="' . ($x['rank'] !== null ? -$x['rank'] : '') . '">' . tr_level_html($x['rank']) . '</td>'
            . '<td data-v="' . ($t3 ?? '') . '">' . tr_trend_html($t3, $x['crux'][$m3] ?? null) . '</td>'
            . '<td data-v="' . ($t12 ?? '') . '">' . tr_trend_html($t12, $x['crux'][$m12] ?? null) . '</td>'
            . '<td class="num" data-v="' . ($x['tranco'] !== null ? -$x['tranco'] : '') . '">' . ($x['tranco'] !== null ? '#' . lc_n($x['tranco']) : '<span class="muted">—</span>') . '</td>'
            . ($cc ? '<td data-v="' . ($c['score'] ?? '') . '">' . rd_score_html($c['score'] ?? null, $c['pos'] ?? null) . '</td>' : '') . '</tr>';
    }
    $h .= '</tbody></table></section>';
    $h .= '<section class="panel foot"><span class="hint">Bậc CrUX chỉ gồm website trong top 1 triệu toàn cầu; website nhỏ hơn hiện “Ngoài top 1 triệu”. <a href="' . e(tr_url()) . '">Tra lô mới</a></span>'
        . '<form method="post" action="' . e(tr_url('/history/' . $id)) . '" data-confirm="Xóa lô “' . e($l['name']) . '”?">' . csrf_field() . '<button class="textbtn danger" name="act" value="delete">Xóa lô</button></form></section>';
    tr_render($l['name'], $h, [['Ước tính traffic', '/traffic']]);
}

function do_tr_lot(int $id): never
{
    $user = require_login();
    $l    = row('SELECT * FROM tr_lookups WHERE id = ? AND user_id = ?', [$id, $user['id']]);
    if ($l && ($_POST['act'] ?? '') === 'delete') {
        q('DELETE FROM tr_lookups WHERE id = ?', [$id]);
        flash('Đã xóa lô “' . $l['name'] . '”.');
        redirect('/traffic');
    }
    page_tr_lot($id); // xuất file
    exit;
}

function tr_export(array $l, array $list, array $hit, array $cc): never
{
    $want = $_POST['domains'] ?? '';
    if ($want !== '') {
        $in   = array_flip($list);
        $list = array_values(array_filter(array_map('trim', explode("\n", (string) $want)), fn($d) => isset($in[$d])));
    }
    $all  = tr_months();
    $m0   = $all[0] ?? '';
    $rows = [['STT', 'Website', 'Mức traffic', 'Bậc CrUX ' . tr_month_label($m0), 'Bậc 3 tháng trước', 'Bậc 12 tháng trước', 'Xu hướng 3 tháng', 'Xu hướng 12 tháng', 'Thứ hạng Tranco', 'Điểm CC', 'RD chất lượng (ước tính)']];
    $tt   = fn(?int $t) => $t === 1 ? 'Lên' : ($t === -1 ? 'Xuống' : ($t === 0 ? 'Giữ' : ''));
    foreach ($list as $i => $d) {
        $x      = $hit[$d] ?? ['crux' => [], 'rank' => null, 'tranco' => null];
        $o3     = $x['crux'][tr_month_back($m0, 3)] ?? null;
        $o12    = $x['crux'][tr_month_back($m0, 12)] ?? null;
        $rows[] = [$i + 1, $d, tr_level($x['rank'])[0], $x['rank'] !== null ? tr_bucket_label($x['rank']) : '', $o3 !== null ? tr_bucket_label($o3) : '', $o12 !== null ? tr_bucket_label($o12) : '',
            $tt(tr_trend($x['crux'], 3)), $tt(tr_trend($x['crux'], 12)), $x['tranco'] ?? '', $cc[$d]['score'] ?? '', isset($cc[$d]) ? $cc[$d]['rd'] : ''];
    }
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $l['name']) ?: '')), '-');
    session_release();
    $name = 'traffic-' . ($slug !== '' ? substr($slug, 0, 50) . '-' : '') . gmdate('Ymd', time() + 7 * 3600);
    if (($_POST['fmt'] ?? $_GET['export'] ?? '') !== 'csv' && Xlsx::available()) {
        $bytes = Xlsx::build(['Traffic' => [$rows, [6, 34, 16, 16, 16, 16, 14, 14, 14, 10, 14]]]);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $name . '.xlsx"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $r) {
        fputcsv($out, $r, ',', '"', '');
    }
    exit;
}

/** Trang một website: bậc từng tháng, Tranco, điểm CC, Cloudflare (nếu có token), link so sánh. */
function page_tr_site(): void
{
    require_login();
    $n = dc_norm((string) ($_GET['d'] ?? ''));
    if (!$n) {
        redirect('/traffic');
    }
    $d   = $n[0];
    $all = tr_months();
    $x   = tr_lookup([$d], count($all))[$d];
    $h   = tr_data_note();
    $h  .= '<div class="kpis kpis-big tr-kpis"><div><span>Mức traffic ' . e($all ? tr_month_label($all[0]) : '') . '</span><b>' . e(tr_level($x['rank'])[0]) . '</b><small>' . e($x['rank'] !== null ? 'CrUX ' . tr_bucket_label($x['rank']) . ' toàn cầu' : 'không có trong top 1 triệu') . '</small></div>'
        . '<div><span>So với 3 tháng</span><b>' . tr_trend_html(tr_trend($x['crux'], 3), $all ? ($x['crux'][tr_month_back($all[0], 3)] ?? null) : null) . '</b><small>&nbsp;</small></div>'
        . '<div><span>So với 12 tháng</span><b>' . tr_trend_html(tr_trend($x['crux'], 12), $all ? ($x['crux'][tr_month_back($all[0], 12)] ?? null) : null) . '</b><small>&nbsp;</small></div>'
        . '<div><span>Thứ hạng Tranco</span><b>' . ($x['tranco'] !== null ? '#' . lc_n($x['tranco']) : '—') . '</b><small>trong top 1 triệu</small></div>';
    $c = function_exists('cc_meta') && cc_meta() ? (cc_lookup([$d])[$d] ?? null) : null;
    if (function_exists('cc_meta') && cc_meta()) {
        $h .= '<div><span>Điểm CC · RD chất lượng</span><b>' . ($c && $c['score'] !== null ? (int) $c['score'] : '—') . '</b><small>' . ($c ? lc_n($c['rd']) . ' website trỏ link về' : 'không có trong Common Crawl') . '</small></div>';
    }
    $h .= '</div>';

    // Biểu đồ bậc theo tháng (cột cao = bậc cao)
    if ($all) {
        $h .= '<section class="panel"><h2>Bậc traffic theo tháng (Chrome UX Report)</h2><div class="tr-chart" role="img" aria-label="Bậc CrUX từng tháng của ' . e($d) . '">';
        foreach (array_reverse($all) as $ym) {
            $r   = $x['crux'][$ym] ?? null;
            $pct = $r === null ? 0 : max(8, min(100, (int) round((7 - log10($r)) / 4 * 100))); // 1K = 100%, 10M = 0%
            $h  .= '<div class="tr-col" title="' . e(tr_month_label($ym) . ': ' . ($r === null ? 'ngoài top 1 triệu' : tr_bucket_label($r))) . '"><span class="tr-lab">' . e($r === null ? '' : tr_bucket_label($r)) . '</span><i style="height:' . $pct . '%"></i><small>' . e(substr($ym, 4, 2) . '/' . substr($ym, 2, 2)) . '</small></div>';
        }
        $h .= '</div><p class="hint">Cột càng cao càng nhiều người dùng Chrome truy cập. Tháng không có cột: website nằm ngoài top 1 triệu toàn cầu.</p></section>';
    }

    // Cloudflare Radar
    $cf = tr_cloudflare($d);
    $h .= '<section class="panel"><h2>Cloudflare Radar</h2>';
    if ($cf === null) {
        $h .= '<p class="muted">Chưa bật. Quản trị viên nhập API token Cloudflare (miễn phí) ở <a href="' . e(url('/settings/traffic')) . '">Cài đặt dữ liệu traffic</a> để xem bậc theo DNS 1.1.1.1 và các nước truy cập nhiều.</p>';
    } elseif (!empty($cf['error'])) {
        $h .= '<p class="flash warn">' . e($cf['error']) . '</p>';
    } else {
        $h .= '<p>Bậc toàn cầu: <b>' . e($cf['rank'] ? '#' . lc_n((int) $cf['rank']) : ($cf['bucket'] ? 'Top ' . lc_n((int) $cf['bucket']) : 'ngoài top 1 triệu')) . '</b>' . ($cf['categories'] ? ' · Nhóm: ' . e(implode(', ', array_slice($cf['categories'], 0, 4))) : '') . '</p>';
        if ($cf['locations']) {
            $h .= '<table class="lc-table"><thead><tr><th>Nước truy cập nhiều</th><th class="num">Thứ hạng tại nước đó</th></tr></thead><tbody>';
            foreach ($cf['locations'] as $loc) {
                $h .= '<tr><td>' . e($loc['name'] ?: $loc['code']) . '</td><td class="num">' . ($loc['rank'] ? '#' . lc_n((int) $loc['rank']) : '—') . '</td></tr>';
            }
            $h .= '</tbody></table>';
        }
    }
    $h .= '</section>';
    $h .= '<section class="panel"><h2>So sánh với công cụ khác</h2><p>Mở trang của công cụ trả phí để đối chiếu (mỗi trang tự giới hạn số lần xem miễn phí): '
        . '<a href="https://www.similarweb.com/website/' . e(rawurlencode($d)) . '/" target="_blank" rel="noopener noreferrer">SimilarWeb ↗</a> · '
        . '<a href="https://ahrefs.com/traffic-checker/?input=' . e(rawurlencode($d)) . '&amp;mode=subdomains" target="_blank" rel="noopener noreferrer">Ahrefs Traffic Checker ↗</a> · '
        . '<a href="https://web.archive.org/web/*/' . e(rawurlencode($d)) . '" target="_blank" rel="noopener noreferrer">Wayback ↗</a></p></section>';
    tr_render($d, $h, [['Ước tính traffic', '/traffic']], '<p class="sub">Mức traffic toàn cầu và xu hướng của ' . e($d) . '</p>');
}

/* ---------- Cài đặt (quản trị viên) ---------- */

function page_tr_settings(): void
{
    $user = require_login();
    if (!$user['is_admin']) {
        render('Cài đặt dữ liệu traffic', '<section class="panel empty"><h2>Chỉ quản trị viên xem được trang này</h2></section>', ['nav' => 'settings']);
        return;
    }
    $st   = tr_state();
    $m    = tr_months();
    $t    = tr_tranco_meta();
    $busy = $st['want'] === 'build';
    $h    = cron_note();
    $h   .= '<section class="panel"><h2>Dữ liệu đang dùng</h2>'
        . ($m ? '<p>Chrome UX Report top 1 triệu toàn cầu: <b>' . count($m) . ' tháng</b> (' . e(tr_month_label(end($m))) . ' – ' . e(tr_month_label($m[0])) . ').' . ($t ? ' Tranco: ' . lc_n((int) $t['domains']) . ' tên, cập nhật ' . e(lc_dt($t['built_at'])) . '.' : '') . '</p>'
            : '<p class="muted">Chưa có dữ liệu.</p>')
        . '<p class="hint">Dung lượng trong <code>storage/traffic/</code>: <b>' . e(cc_size_text(tr_disk_usage())) . '</b> (khoảng 10 MB mỗi tháng). Tool tự lấy tháng CrUX mới khi phát hành và cập nhật Tranco mỗi tuần.</p></section>';
    if ($busy || in_array($st['step'], ['error', 'stopped'], true)) {
        $h .= '<section class="panel"><h2>Tiến trình</h2>';
        if ($busy) {
            $h .= '<p><b>' . e($st['msg'] ?: 'Đang chờ cron bắt đầu (trong vòng 1 phút)') . '</b></p><div class="bar"><span style="width:' . e(number_format((float) $st['pct'], 1, '.', '')) . '%"></span></div>'
                . '<p class="hint">Chạy nền trong tiến trình cron; tải lại trang để xem tiến độ.</p><form method="post" action="' . e(url('/settings/traffic')) . '">' . csrf_field() . '<button class="btn quiet" name="act" value="stop">Dừng</button></form>';
        } elseif ($st['step'] === 'error') {
            $h .= '<p class="flash err">Lỗi: ' . e((string) $st['error']) . '</p>';
        } else {
            $h .= '<p>' . e((string) $st['msg']) . '</p>';
        }
        $h .= '</section>';
    }
    if (!$busy) {
        $opt = '';
        foreach ([12 => '12 tháng', 24 => '24 tháng', 36 => '36 tháng', 72 => 'Tất cả (từ 02/2021)'] as $k => $v) {
            $opt .= '<option value="' . $k . '"' . ((int) $st['months'] === $k ? ' selected' : '') . '>' . $v . '</option>';
        }
        $h .= '<section class="panel"><h2>' . ($m ? 'Cập nhật / đổi số tháng lưu' : 'Tải dữ liệu') . '</h2><form method="post" action="' . e(url('/settings/traffic')) . '">' . csrf_field()
            . '<p>Tool tải các file công khai: Chrome UX Report top 1 triệu toàn cầu mỗi tháng (khoảng 9 MB / tháng, từ github.com/zakird/crux-top-lists) và danh sách Tranco top 1 triệu (tranco-list.eu), rồi chuyển sang dạng tra nhanh. Khoảng 1 phút mỗi tháng dữ liệu.</p>'
            . '<label>Số tháng lịch sử<select name="months">' . $opt . '</select></label>'
            . '<p class="lc-actions"><button class="btn" name="act" value="start">' . ($m ? 'Cập nhật ngay' : 'Tải dữ liệu') . '</button></p></form></section>';
    }
    $has = tr_cf_token() !== '';
    $h  .= '<section class="panel"><h2>Cloudflare Radar (tùy chọn)</h2><p>Thêm bậc theo DNS 1.1.1.1 và danh sách nước truy cập nhiều ở trang chi tiết website. Tạo token miễn phí tại dash.cloudflare.com → My Profile → API Tokens → Create Custom Token, quyền <b>Account · Radar · Read</b>.</p>'
        . '<form method="post" action="' . e(url('/settings/traffic')) . '">' . csrf_field() . '<label>API token' . ($has ? ' <span class="badge good">đã lưu</span>' : '') . '<input type="password" name="cf_token" autocomplete="off" placeholder="' . ($has ? 'Để trống nếu giữ token cũ' : 'Dán token vào đây') . '"></label>'
        . '<p class="lc-actions"><button class="btn quiet" name="act" value="cf">Lưu token</button>' . ($has ? '<button class="btn quiet lc-danger" name="act" value="cf_del">Xóa token</button>' : '') . '</p></form></section>';
    $h .= '<section class="panel"><h2>Xóa dữ liệu</h2><form method="post" action="' . e(url('/settings/traffic')) . '" data-confirm="Xóa toàn bộ dữ liệu traffic trên máy chủ?">' . csrf_field()
        . '<button class="btn quiet lc-danger" name="act" value="delete"' . ($busy ? ' disabled' : '') . '>Xóa dữ liệu traffic</button></form><p class="hint">Hoặc chạy trên VPS: <code>rm -rf ' . e(tr_dir()) . '</code></p></section>';
    render('Cài đặt dữ liệu traffic', $h, ['nav' => 'settings', 'crumbs' => [['Cài đặt', '/settings']], 'sub' => '<p class="sub">Dữ liệu mở cho công cụ Ước tính traffic: Chrome UX Report, Tranco, Cloudflare Radar.</p>']);
}

function do_tr_settings(): never
{
    $user = require_login();
    if (!$user['is_admin']) {
        redirect('/settings');
    }
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'start') {
        $months = in_array((int) ($_POST['months'] ?? 24), [12, 24, 36, 72], true) ? (int) $_POST['months'] : 24;
        tr_state_set(['want' => 'build', 'months' => $months, 'cancel' => false, 'error' => '', 'step' => 'queued', 'pct' => 0, 'msg' => 'Đang chờ cron bắt đầu (trong vòng 1 phút)', 'started_at' => now()]);
        flash('Đã yêu cầu tải dữ liệu traffic (' . $months . ' tháng). Tác vụ nền bắt đầu trong vòng 1 phút.');
    } elseif ($act === 'stop') {
        tr_state_set(['cancel' => true, 'want' => tr_running() ? 'build' : '', 'step' => tr_running() ? 'run' : 'stopped', 'msg' => tr_running() ? 'Đang dừng…' : 'Đã dừng.']);
        flash('Đã gửi yêu cầu dừng.');
    } elseif ($act === 'delete') {
        flash(tr_delete_all() ? 'Đã xóa dữ liệu traffic.' : 'Đang có tiến trình chạy, hãy dừng trước rồi xóa.', tr_running() ? 'err' : 'ok');
    } elseif ($act === 'cf') {
        $tok = trim((string) ($_POST['cf_token'] ?? ''));
        if ($tok !== '') {
            setting_save('tr_cf_token', secret_box($tok));
            q('DELETE FROM tr_cf');
            flash('Đã lưu token Cloudflare (mã hóa trong cơ sở dữ liệu).');
        }
    } elseif ($act === 'cf_del') {
        setting_save('tr_cf_token', '');
        q('DELETE FROM tr_cf');
        flash('Đã xóa token Cloudflare.');
    }
    redirect('/settings/traffic');
}
