<?php
/** Giao diện Tìm email website (app/EmailFinder.php). Dùng chung script public/assets/domains.js (cùng thuộc tính data-dc-*). */
declare(strict_types=1);

function em_url(int $id, string $more = '', array $query = []): string
{
    return url('/emails/' . $id . $more, $query);
}

function em_badge(string $status): string
{
    [$label, $cls] = EM_STATUS[$status] ?? [$status, 'neutral'];
    return lc_badge($label, $cls);
}

/** Các ô của một dòng. */
function em_row_html(array $it, int $no): string
{
    $em  = em_list($it);
    $eml = '';
    foreach ($em as $e) {
        $eml .= '<div class="em-mail' . ($e['own'] ? ' own' : '') . '"><a href="mailto:' . e($e['e']) . '">' . e($e['e']) . '</a>'
            . ' <a class="em-src" href="' . e($e['src']) . '" target="_blank" rel="noopener noreferrer nofollow" title="Thấy ở ' . e($e['src']) . '">' . e(em_src_label($e['src'])) . '</a></div>';
    }
    $soc = '';
    foreach (array_filter(explode("\n", (string) $it['socials'])) as $s) {
        if (preg_match('#^https?://#i', $s)) {
            $soc .= '<a href="' . e($s) . '" target="_blank" rel="noopener noreferrer nofollow">' . e(short(preg_replace('#^https?://(www\.|m\.)?#', '', $s), 34)) . '</a><br>';
        }
    }
    $phones = array_filter(array_map('trim', explode(',', (string) $it['phones'])));
    $site   = '<b>' . e($it['site']) . '</b>';
    if ($it['final_url'] && preg_match('#^https?://#i', (string) $it['final_url'])) {
        $site = '<a href="' . e($it['final_url']) . '" target="_blank" rel="noopener noreferrer nofollow"><b>' . e($it['site']) . '</b></a>';
    }
    return '<td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $it['id'] . '" aria-label="Chọn ' . e($it['site']) . '"></td>'
        . '<td class="num muted dc-no">' . $no . '</td>'
        . '<td class="em-site">' . $site . ($it['title'] ? '<small class="cellnote">' . e(short((string) $it['title'], 70)) . '</small>' : '') . '</td>'
        . '<td class="nowrap">' . em_badge((string) $it['status']) . ($it['note'] ? '<small class="cellnote">' . e(short((string) $it['note'], 90)) . '</small>' : '')
        . ($it['checked_at'] && (int) $it['pages'] ? '<small class="cellnote"' . (($it['visited'] ?? '') !== '' ? ' title="' . e("Các trang đã đọc:\n" . (string) $it['visited']) . '"' : '') . '>Đã đọc ' . (int) $it['pages'] . ' trang</small>' : '') . '</td>'
        . '<td class="em-mails">' . ($eml !== '' ? $eml : '<span class="muted">—</span>') . '</td>'
        . '<td class="nowrap">' . ($phones ? implode('<br>', array_map(fn($p) => '<a href="tel:' . e($p) . '">' . e(em_phone_fmt($p)) . '</a>', $phones)) : '<span class="muted">—</span>') . '</td>'
        . '<td class="em-soc">' . ($soc !== '' ? $soc : '<span class="muted">—</span>') . '</td>';
}

/** Nhãn ngắn cho trang thấy email: "trang chủ", "/lien-he"… */
function em_src_label(string $url): string
{
    $p = (string) parse_url($url, PHP_URL_PATH);
    return $p === '' || $p === '/' ? 'trang chủ' : short(rawurldecode($p), 24);
}

function em_phone_fmt(string $p): string
{
    if (preg_match('/^(02\d)(\d{4})(\d{4})$/', $p, $m) || preg_match('/^(0\d{3})(\d{3})(\d{3})$/', $p, $m) || preg_match('/^(1[89]00)(\d{2,3})(\d{2,3})$/', $p, $m)) {
        return $m[1] . ' ' . $m[2] . ' ' . $m[3]; // 028 3822 1234 · 0912 345 678 · 1900 68 68
    }
    return $p;
}

function em_kpis_html(array $s): string
{
    $k = fn(string $label, int $v, string $sub, string $cls = ''): string => '<div><span>' . e($label) . '</span><b' . ($cls ? ' class="' . $cls . '"' : '') . '>' . lc_n($v) . '</b><small>' . e($sub) . '</small></div>';
    return '<div class="kpis kpis-big">'
        . $k('Tổng số website', $s['total'], $s['queue'] ? lc_n($s['queue']) . ' đang chờ' : ' ')
        . $k('Có email', $s['found'], lc_n($s['emails']) . ' email', 'goodnum')
        . $k('Chỉ có điện thoại', $s['phone'], 'không thấy email công khai')
        . $k('Không thấy email', $s['none'], 'không có cả điện thoại')
        . $k('Không mở được', $s['error'], 'website lỗi hoặc chặn')
        . '</div>';
}

function em_where(string $v): string
{
    return isset(EM_STATUS[$v]) ? " AND status = '" . $v . "'" : '';
}

/* ---------- Danh sách lô ---------- */

function page_em_list(): void
{
    $user  = require_login();
    $per   = 30;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $total = (int) val('SELECT COUNT(*) FROM em_batches WHERE user_id = ?', [$user['id']]);
    $list  = rows('SELECT * FROM em_batches WHERE user_id = ? ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$user['id']]);
    $h     = '<p class="hint lc-intro">Với mỗi website, công cụ mở trang chủ (đọc cả footer) và tối đa ' . EM_MAX_EXTRA . ' trang liên hệ / giới thiệu: đường dẫn bắt đầu bằng <code>lien-he</code>, <code>contact</code>, <code>gioi-thieu</code>, <code>about</code>… có hay không có phần đuôi (<code>/lien-he-voi-chung-toi</code>, <code>/gioi-thieu-cong-ty</code>, <code>/contact.html</code>), tìm qua link trên website, link ở footer và sitemap; chưa thấy email thì mở thêm trang chính sách, hỗ trợ và vài trang ở footer, lấy <b>email</b>, <b>số điện thoại</b> và link <b>Facebook / Zalo</b> công khai. Nhận cả email bị Cloudflare che hoặc viết dạng “ten [at] mien.com”. Theo robots.txt, hỏi chậm từng website. Miễn phí.</p>';
    $h    .= '<section class="panel" id="new"><h2>Tạo lô tìm email</h2><form method="post" action="' . e(url('/email-finder')) . '">' . csrf_field()
        . '<label>Danh sách website, mỗi dòng một website (tối đa ' . lc_n(EM_MAX_SITES) . ')<textarea name="sites" rows="9" required spellcheck="false" placeholder="tenmien.com&#10;https://www.website-khach.vn/&#10;shop.ten-mien.net" data-dc-count="em_count" data-dc-rate="8"></textarea>'
        . '<span class="hint" id="em_count">Nhận cả URL, có hay không có www; website trùng tự bỏ. Khoảng 5–10 giây mỗi website.</span></label>'
        . '<div class="lc-grid"><label>Tên lô<input name="name" maxlength="150" placeholder="Có thể để trống"></label><label>Ghi chú<input name="note" maxlength="300" placeholder="Có thể để trống"></label></div>'
        . '<p class="hint">Chỉ lấy thông tin website tự công bố. Dùng để liên hệ, chăm sóc khách hàng; không gửi thư hàng loạt khi chưa được đồng ý.</p>'
        . '<p class="lc-actions"><button class="btn">Tạo lô và bắt đầu tìm</button></p></form></section>';
    $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Các lô đã tìm <span class="muted">(' . lc_n($total) . ')</span></h2></div><table class="lc-list"><thead><tr><th>Ngày tạo</th><th>Lô</th><th class="num">Số website</th><th class="num">Có email</th><th class="num">Số email</th><th class="num">Không mở được</th><th>Tình trạng</th></tr></thead><tbody>';
    foreach ($list as $b) {
        $s  = em_stats((int) $b['id']);
        $st = $s['queue'] ? lc_badge('Đang tìm ' . lc_n($s['total'] - $s['queue']) . '/' . lc_n($s['total']), 'warning') : lc_badge('Xong', 'good');
        $h .= '<tr><td class="nowrap">' . e(lc_dt($b['created_at'], 'd/m/Y')) . '</td><td class="lc-name"><a href="' . e(em_url((int) $b['id'])) . '"><b>' . e($b['name']) . '</b></a>' . ($b['note'] ? '<small class="cellnote">' . e($b['note']) . '</small>' : '') . '</td>'
            . '<td class="num">' . lc_n($s['total']) . '</td><td class="num"><b class="goodnum">' . lc_n($s['found']) . '</b></td><td class="num">' . lc_n($s['emails']) . '</td><td class="num">' . lc_n($s['error']) . '</td><td class="nowrap">' . $st . '</td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="7" class="muted">Chưa có lô nào. Dán danh sách website ở ô phía trên để bắt đầu.</td></tr>';
    }
    $h .= '</tbody></table></section>' . lc_pager($total, $page, $per, fn(int $p) => url('/email-finder', $p > 1 ? ['p' => $p] : []));
    render('Tìm email website', $h, ['nav' => 'emailfinder', 'tool' => 'emailfinder', 'crumbs' => [['Khách hàng', '/tools']], 'js' => 'domains.js',
        'sub' => '<p class="sub">Nhập danh sách website, công cụ tìm email, số điện thoại, Facebook / Zalo công khai để chăm sóc khách hàng.</p>']);
}

function do_em_create(): never
{
    $user        = require_login();
    [$hosts, $bad] = em_parse((string) ($_POST['sites'] ?? ''));
    if (!$hosts) {
        flash('Chưa có website hợp lệ nào. Mỗi dòng cần là một tên miền hoặc URL, ví dụ tenmien.com.', 'err');
        redirect('/email-finder');
    }
    $over = max(0, count($hosts) - EM_MAX_SITES);
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: 'Tìm email ' . lc_dt(now());
    db()->beginTransaction();
    q('INSERT INTO em_batches (user_id, name, note, created_at) VALUES (?,?,?,?)', [$user['id'], $name, mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, now()]);
    $id = (int) db()->lastInsertId();
    $n  = em_add($id, array_slice($hosts, 0, EM_MAX_SITES));
    db()->commit();
    flash('Đã tạo lô với ' . lc_n($n) . ' website' . ($bad ? ', bỏ ' . $bad . ' dòng không phải website' : '') . ($over ? ', bỏ ' . $over . ' website vượt giới hạn ' . lc_n(EM_MAX_SITES) : '') . '. Đang tìm…');
    redirect('/emails/' . $id);
}

/* ---------- Trang một lô ---------- */

function page_em_batch(int $id): void
{
    require_login();
    $b     = em_batch($id);
    $s     = em_stats($id);
    $v     = (string) ($_GET['v'] ?? '');
    $v     = isset(EM_STATUS[$v]) ? $v : '';
    $per   = 200;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $w     = 'batch_id = ?' . em_where($v);
    $n     = (int) val("SELECT COUNT(*) FROM em_items WHERE $w", [$id]);
    $items = rows("SELECT * FROM em_items WHERE $w ORDER BY sort, id LIMIT $per OFFSET " . (($page - 1) * $per), [$id]);

    $h = '';
    if ($s['queue']) {
        $done = $s['total'] - $s['queue'];
        $h   .= '<div class="panel scan" data-dc-run="' . e(em_url($id, '/tick')) . '" data-csrf="' . e(csrf_token()) . '"><div class="scanhead"><b data-dc-text>Đang tìm ' . lc_n($done) . '/' . lc_n($s['total']) . ' website…</b></div>'
            . '<div class="bar"><span data-dc-fill style="width:' . e(number_format($s['total'] ? 100 * $done / $s['total'] : 0, 1, '.', '')) . '%"></span></div>'
            . '<p class="hint">Mỗi website mở trang chủ và vài trang liên hệ, hỏi chậm để không bị chặn: khoảng 5–10 giây một website. Đóng trang thì công cụ vẫn chạy nền mỗi phút.</p><p class="flash warn" data-dc-error hidden></p></div>';
    }
    $h .= '<div data-dc-kpis>' . em_kpis_html($s) . '</div>';

    $tab = fn(string $key, string $label, int $c): string => '<a href="' . e(em_url($id, '', $key !== '' ? ['v' => $key] : [])) . '"' . ($v === $key ? ' class="on" aria-current="page"' : '') . '>' . e($label) . ' <span>' . lc_n($c) . '</span></a>';
    $tabs = $tab('', 'Tất cả', $s['total']);
    foreach (EM_STATUS as $key => [$label]) {
        if ($s[$key] || $v === $key) {
            $tabs .= $tab($key, $label, $s[$key]);
        }
    }
    // Tất cả email của lô (bỏ trùng) để chép nhanh
    $all = [];
    foreach (rows('SELECT emails FROM em_items WHERE batch_id = ? AND emails IS NOT NULL ORDER BY sort', [$id]) as $r) {
        foreach (json_decode((string) $r['emails'], true) ?: [] as $e) {
            $all[$e['e']] = true;
        }
    }
    $h .= '<div class="toolbar"><nav class="seg-control" aria-label="Lọc theo kết quả">' . $tabs . '</nav>'
        . ($all ? '<span class="em-copy"><textarea id="em_all" class="sr-only" readonly tabindex="-1" aria-hidden="true">' . e(implode("\n", array_keys($all))) . '</textarea><button type="button" class="btn quiet" data-copy="em_all">Chép ' . lc_n(count($all)) . ' email</button></span>' : '') . '</div>';

    $h .= '<form method="post" action="' . e(em_url($id, '/recheck')) . '" data-dc-bulk>' . csrf_field() . '<input type="hidden" name="v" value="' . e($v) . '">'
        . '<div class="bulkbar lc-bulkbar"><span class="lc-idle hint">Tick ô đầu dòng để tìm lại hoặc xóa nhiều website. Email in đậm là email cùng tên miền website.</span><span class="lc-on">Đã chọn <b data-dc-picked>0</b> website.</span>'
        . '<button class="btn" type="submit" name="scope" value="picked" data-dc-need disabled>Tìm lại website đã chọn</button>'
        . '<button class="btn quiet" type="submit" name="scope" value="view" data-lc-confirm="Tìm lại ' . lc_n($n) . ' website đang xem?">Tìm lại ' . lc_n($n) . ' website đang xem</button>'
        . '<button class="btn quiet lc-danger lc-on" type="submit" formaction="' . e(em_url($id, '/remove')) . '" data-dc-need data-lc-confirm="Xóa các website đã chọn khỏi lô?" disabled>Xóa website đã chọn</button></div>';
    $h .= '<section class="panel flush"><table class="lc-table em-table"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả website trên trang này"></th><th class="num">#</th><th>Website</th><th>Kết quả</th><th>Email</th><th>Điện thoại</th><th>Facebook / Zalo</th></tr></thead><tbody>';
    foreach ($items as $i => $it) {
        $no = ($page - 1) * $per + $i + 1;
        $h .= '<tr data-dc-row="' . (int) $it['id'] . '" data-no="' . $no . '">' . em_row_html($it, $no) . '</tr>';
    }
    if (!$items) {
        $h .= '<tr><td colspan="7" class="muted">Không có website nào ở mục này.</td></tr>';
    }
    $h .= '</tbody></table></section></form>' . lc_pager($n, $page, $per, fn(int $pg) => em_url($id, '', array_filter(['v' => $v ?: null, 'p' => $pg > 1 ? $pg : null])));

    $h .= '<div class="cols lc-manage"><details class="panel lc-add"><summary><b>Thêm website vào lô này</b></summary><form method="post" action="' . e(em_url($id, '/add')) . '">' . csrf_field()
        . '<label>Mỗi dòng một website (website đã có trong lô tự bỏ)<textarea name="sites" rows="6" required spellcheck="false"></textarea></label><p class="lc-actions"><button class="btn">Thêm và tìm</button></p></form></details>'
        . '<section class="panel"><h2>Thông tin lô</h2><form method="post" action="' . e(em_url($id, '/update')) . '">' . csrf_field() . '<label>Tên lô<input name="name" value="' . e($b['name']) . '" maxlength="150" required></label><label>Ghi chú<input name="note" value="' . e($b['note']) . '" maxlength="300"></label><p class="lc-actions"><button class="btn quiet">Lưu</button></p></form></section></div>';
    $h .= '<section class="panel foot"><span class="hint">Chỉ đọc trang công khai, theo robots.txt. Website dựng bằng JavaScript (thông tin chỉ hiện sau khi trang chạy script) hoặc để email trong ảnh thì công cụ không đọc được; mở website để xem tay.</span><form method="post" action="' . e(em_url($id, '/delete')) . '" data-confirm="Xóa lô “' . e($b['name']) . '” cùng toàn bộ kết quả?">' . csrf_field() . '<button class="textbtn danger">Xóa lô</button></form></section>';

    $sub     = '<p class="sub">' . implode(' · ', array_filter(['Tạo ' . e(lc_dt($b['created_at'])), $s['last'] ? 'Tìm gần nhất ' . e(lc_dt($s['last'])) : '', $b['note'] ? e($b['note']) : ''])) . '</p>';
    $actions = '<a class="btn quiet" href="' . e(em_url($id, '/export', ['fmt' => 'xlsx'])) . '">Xuất Excel</a><a class="btn quiet" href="' . e(em_url($id, '/export', ['fmt' => 'csv'])) . '">Xuất CSV</a>';
    render($b['name'], $h, ['nav' => 'emailfinder', 'tool' => 'emailfinder', 'crumbs' => [['Khách hàng', '/tools'], ['Tìm email website', '/email-finder']], 'sub' => $sub, 'actions' => $actions, 'js' => 'domains.js']);
}

function do_em_tick(int $id): never
{
    em_batch($id);
    session_release();
    @set_time_limit(120);
    header('Content-Type: application/json; charset=utf-8');
    $out   = ['processed' => 0, 'rows' => []];
    $items = em_claim(EM_WEB_CHUNK, $id);
    if ($items) {
        $out['processed'] = em_run($items, 20);
        foreach (rows('SELECT * FROM em_items WHERE id IN (' . implode(',', array_map(fn($x) => (int) $x['id'], $items)) . ') AND lock_token IS NULL') as $it) {
            $out['rows'][(int) $it['id']] = em_row_html($it, 0);
        }
    }
    $s              = em_stats($id);
    $done           = $s['total'] - $s['queue'];
    $out['pending'] = $s['queue'];
    $out['label']   = 'Đang tìm ' . lc_n($done) . '/' . lc_n($s['total']) . ' website…';
    $out['pct']     = $s['total'] ? round(100 * $done / $s['total'], 1) : 100;
    $out['kpis']    = em_kpis_html($s);
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

function em_scope_where(): ?string
{
    if (($_POST['scope'] ?? '') === 'view') {
        return em_where((string) ($_POST['v'] ?? ''));
    }
    $ids = array_slice(array_values(array_unique(array_map('intval', array_filter((array) ($_POST['ids'] ?? []), fn($x) => is_string($x) && ctype_digit($x))))), 0, EM_MAX_SITES);
    return $ids ? ' AND id IN (' . implode(',', $ids) . ')' : null;
}

function do_em_recheck(int $id): never
{
    em_batch($id);
    $w = em_scope_where();
    if ($w === null) {
        flash('Chưa tick website nào.', 'err');
    } else {
        $n = q('UPDATE em_items SET next_check_at = ?, tries = 0 WHERE batch_id = ?' . $w, [now(), $id])->rowCount();
        flash($n ? 'Đã xếp ' . lc_n($n) . ' website vào hàng tìm lại.' : 'Không có website nào để tìm lại.', $n ? 'ok' : 'err');
    }
    redirect('/emails/' . $id, array_filter(['v' => (string) ($_POST['v'] ?? '') ?: null]));
}

function do_em_remove(int $id): never
{
    em_batch($id);
    $w = em_scope_where();
    $n = $w === null || ($_POST['scope'] ?? '') === 'view' ? 0 : q('DELETE FROM em_items WHERE batch_id = ?' . $w, [$id])->rowCount();
    flash($n ? 'Đã xóa ' . lc_n($n) . ' website khỏi lô.' : 'Chưa tick website nào.', $n ? 'ok' : 'err');
    redirect('/emails/' . $id);
}

function do_em_add(int $id): never
{
    em_batch($id);
    [$hosts, $bad] = em_parse((string) ($_POST['sites'] ?? ''));
    $room          = max(0, EM_MAX_SITES - (int) val('SELECT COUNT(*) FROM em_items WHERE batch_id = ?', [$id]));
    $n             = $hosts && $room ? em_add($id, array_slice($hosts, 0, $room)) : 0;
    flash($n ? 'Đã thêm ' . lc_n($n) . ' website' . ($bad ? ', bỏ ' . $bad . ' dòng không phải website' : '') . '.' : 'Không có website mới nào được thêm (đã có trong lô, không hợp lệ, hoặc lô đã đủ ' . lc_n(EM_MAX_SITES) . ').', $n ? 'ok' : 'err');
    redirect('/emails/' . $id);
}

function do_em_update(int $id): never
{
    $b = em_batch($id);
    q('UPDATE em_batches SET name = ?, note = ? WHERE id = ?', [mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: $b['name'], mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, $id]);
    flash('Đã lưu thông tin lô.');
    redirect('/emails/' . $id);
}

function do_em_delete(int $id): never
{
    $b = em_batch($id);
    q('DELETE FROM em_items WHERE batch_id = ?', [$id]);
    q('DELETE FROM em_batches WHERE id = ?', [$id]);
    flash('Đã xóa lô “' . $b['name'] . '”.');
    redirect('/email-finder');
}

function do_em_export(int $id): never
{
    em_batch($id);
    session_release();
    $items = rows('SELECT * FROM em_items WHERE batch_id = ? ORDER BY sort, id', [$id]);
    $sites = em_export_rows($items, false);
    $mails = em_export_rows($items, true);
    $name  = 'tim-email-' . gmdate('Ymd-Hi', time() + 7 * 3600);
    if (($_GET['fmt'] ?? '') !== 'csv' && Xlsx::available()) {
        $bytes = Xlsx::build(['Website' => [$sites, [6, 30, 40, 18, 50, 26, 50, 10, 50, 17, 40, 80]], 'Email' => [$mails, [36, 12, 30, 40, 50, 26]]]);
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
    foreach ($sites as $r) {
        fputcsv($out, array_map(fn($x) => is_string($x) && preg_match('/^[=+\-@]/', $x) ? "'" . $x : $x, $r), ',', '"', '');
    }
    exit;
}
