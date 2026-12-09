<?php
/** Check tên miền hết hạn: danh sách lô, tạo lô, trang lô, xuất file. Phần tra cứu ở app/DomainCheck.php. */
declare(strict_types=1);

function dc_vbadge(string $v): string
{
    [$label, $kind, $why] = DC_VERDICTS[$v] ?? [$v, 'muted', ''];
    return '<span class="badge ' . e($kind) . '" title="' . e($why) . '">' . e($label) . '</span>';
}

function dc_url(int $id, string $more = '', array $query = []): string
{
    return url('/domains/' . $id . $more, $query);
}

/** Các ô của một dòng (trang lô và cập nhật trực tiếp khi đang chạy). */
function dc_row_html(array $it, int $no): string
{
    $left = dc_days_left($it['expires_on']);
    $leftTxt = $left === null ? '<span class="muted">—</span>' : ($left < 0 ? '<b class="hot">Quá ' . lc_n(-$left) . ' ngày</b>' : ($left <= DC_SOON_DAYS ? '<b class="warn-text">' . lc_n($left) . ' ngày</b>' : lc_n($left) . ' ngày'));
    $note = array_filter([dc_notable_statuses($it['statuses']), (string) $it['note']]);
    $src  = ['rdap' => 'RDAP', 'whois' => 'WHOIS', 'dns' => 'DNS'][(string) $it['source']] ?? '';
    return '<td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $it['id'] . '" aria-label="Chọn ' . e($it['domain']) . '"></td>'
        . '<td class="num muted dc-no">' . $no . '</td>'
        . '<td class="dc-domain"><b>' . e($it['domain']) . '</b>' . ($it['nameservers'] ? '<small class="cellnote">NS: ' . e(short((string) $it['nameservers'], 70)) . '</small>' : '') . '</td>'
        . '<td class="dc-res"' . ($it['statuses'] ? ' title="Trạng thái đầy đủ: ' . e((string) $it['statuses']) . '"' : '') . '>' . dc_vbadge((string) $it['verdict']) . ($note ? '<small class="cellnote">' . e(short(implode('. ', $note), 160)) . '</small>' : '') . '</td>'
        . '<td class="nowrap">' . ($it['created_on'] ? e(lc_dt($it['created_on'], 'd/m/Y')) : '<span class="muted">—</span>') . '</td>'
        . '<td class="nowrap">' . ($it['expires_on'] ? e(lc_dt($it['expires_on'], 'd/m/Y')) : '<span class="muted">—</span>') . '</td>'
        . '<td class="nowrap">' . $leftTxt . '</td>'
        . '<td class="dc-reg">' . ($it['registrar'] ? e(short((string) $it['registrar'], 40)) : '<span class="muted">—</span>') . '</td>'
        . '<td class="nowrap"><span class="muted" title="Nguồn dữ liệu">' . e($src ?: '—') . '</span><br><a href="' . e(dc_manual_url((string) $it['domain'], (string) $it['tld'])) . '" target="_blank" rel="noopener noreferrer" title="Tra tay ở ' . ($it['tld'] === 'vn' ? 'cổng tracuutenmien.gov.vn của VNNIC' : 'ICANN Lookup') . '">tra tay ↗</a></td>';
}

function dc_kpis_html(array $s): string
{
    $k = fn(string $label, int $v, string $sub, string $cls = ''): string => '<div><span>' . e($label) . '</span><b' . ($cls ? ' class="' . $cls . '"' : '') . '>' . lc_n($v) . '</b><small>' . e($sub) . '</small></div>';
    return '<div class="kpis kpis-big">'
        . $k('Tổng số tên miền', $s['total'], $s['queue'] ? lc_n($s['queue']) . ' đang chờ check' : ' ')
        . $k('Có thể đăng ký', $s['available'] + $s['maybe_free'], $s['maybe_free'] ? lc_n($s['maybe_free']) . ' cần xác nhận tay (.vn…)' : 'chưa ai đăng ký', 'goodnum')
        . $k('Sắp bị xóa · chờ chuộc', $s['pending_del'] + $s['redemption'], 'canh để đăng ký khi được thả')
        . $k('Đã hết hạn', $s['expired'], 'trong thời gian gia hạn')
        . $k('Sắp hết hạn', $s['expiring'], 'dưới ' . DC_SOON_DAYS . ' ngày')
        . $k('Còn hạn / đã đăng ký', $s['active'] + $s['registered'], $s['error'] ? lc_n($s['error']) . ' chưa kiểm tra được' : ' ')
        . '</div>';
}

function dc_tabs_html(int $id, array $s, string $v): string
{
    $tab = fn(string $key, string $label, int $n): string => '<a href="' . e(dc_url($id, '', $key !== '' ? ['v' => $key] : [])) . '"' . ($v === $key ? ' class="on" aria-current="page"' : '') . '>' . e($label) . ' <span>' . lc_n($n) . '</span></a>';
    $h   = $tab('', 'Tất cả', $s['total']) . ($s['buy'] ? $tab('buy', 'Đáng chú ý để mua', $s['buy']) : '');
    foreach (DC_VERDICTS as $key => [$label]) {
        if ($s[$key] || $v === $key) {
            $h .= $tab($key, $label, $s[$key]);
        }
    }
    return $h;
}

/* ---------- Danh sách lô + tạo lô ---------- */

function page_dc_list(): void
{
    $user  = require_login();
    $per   = 30;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $total = (int) val('SELECT COUNT(*) FROM dc_batches WHERE user_id = ?', [$user['id']]);
    $list  = rows('SELECT * FROM dc_batches WHERE user_id = ? ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$user['id']]);
    $h     = '<p class="hint lc-intro">Dán danh sách tên miền (hoặc URL), công cụ tra từng tên ở nguồn chính thức, miễn phí: <b>RDAP</b> của nhà quản lý đuôi (.com, .net, .org và hầu hết đuôi quốc tế), <b>WHOIS</b> khi đuôi không có RDAP, và <b>DNS</b> cho đuôi không công bố dữ liệu (.vn, .com.vn: chỉ biết đã có người đăng ký hay chưa, không có ngày). Kết quả cho biết tên nào đăng ký được, tên nào đã hết hạn hoặc sắp bị xóa.</p>';
    $h    .= '<section class="panel" id="new"><h2>Tạo lô check tên miền</h2><form method="post" action="' . e(url('/domain-check')) . '">' . csrf_field()
        . '<label>Danh sách tên miền, mỗi dòng một tên (tối đa ' . lc_n(DC_MAX_DOMAINS) . ')<textarea name="domains" rows="9" required spellcheck="false" placeholder="tenmien.com&#10;https://www.ten-mien-khac.net/trang&#10;tenmien.com.vn" data-dc-count="dc_count"></textarea>'
        . '<span class="hint" id="dc_count">Nhận cả URL, có hay không có www; tên trùng tự bỏ. Miễn phí, không tốn credit.</span></label>'
        . '<div class="lc-grid"><label>Tên lô<input name="name" maxlength="150" placeholder="vd. Tên miền hết hạn ngành bất động sản"></label><label>Ghi chú<input name="note" maxlength="300" placeholder="Có thể để trống"></label></div>'
        . '<p class="lc-actions"><button class="btn">Tạo lô và bắt đầu check</button></p></form></section>';
    $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Các lô đã check <span class="muted">(' . lc_n($total) . ')</span></h2></div><table class="lc-list"><thead><tr><th>Ngày tạo</th><th>Lô</th><th class="num">Số tên miền</th><th class="num">Có thể đăng ký</th><th class="num">Sắp xóa / chờ chuộc</th><th class="num">Đã hết hạn</th><th>Tình trạng</th></tr></thead><tbody>';
    foreach ($list as $b) {
        $s  = dc_stats((int) $b['id']);
        $h .= '<tr><td class="nowrap">' . e(lc_dt($b['created_at'], 'd/m/Y')) . '</td><td class="lc-name"><a href="' . e(dc_url((int) $b['id'])) . '"><b>' . e($b['name']) . '</b></a>' . ($b['note'] ? '<small class="cellnote">' . e($b['note']) . '</small>' : '') . '</td>'
            . '<td class="num">' . lc_n($s['total']) . '</td><td class="num"><b class="goodnum">' . lc_n($s['available'] + $s['maybe_free']) . '</b></td><td class="num">' . lc_n($s['pending_del'] + $s['redemption']) . '</td><td class="num">' . lc_n($s['expired']) . '</td>'
            . '<td class="nowrap">' . ($s['queue'] ? lc_badge('Đang check ' . lc_n($s['total'] - $s['queue']) . '/' . lc_n($s['total']), 'warning') : ($s['error'] ? lc_badge(lc_n($s['error']) . ' chưa kiểm tra được', 'serious') : lc_badge('Xong', 'good'))) . '</td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="7" class="muted">Chưa có lô nào. Dán danh sách tên miền vào ô phía trên để bắt đầu.</td></tr>';
    }
    $h .= '</tbody></table></section>' . lc_pager($total, $page, $per, fn(int $p) => url('/domain-check', $p > 1 ? ['p' => $p] : []));
    render('Check tên miền hết hạn', $h, ['nav' => 'domaincheck', 'tool' => 'domaincheck', 'crumbs' => [['Tên miền', '/tools']], 'js' => 'domains.js',
        'sub' => '<p class="sub">Tìm tên miền đăng ký được, đã hết hạn hoặc sắp bị xóa. Chế độ miễn phí.</p>']);
}

function do_dc_create(): never
{
    $user           = require_login();
    [$parsed, $bad] = dc_parse((string) ($_POST['domains'] ?? ''));
    if (!$parsed) {
        flash('Chưa có tên miền hợp lệ nào. Mỗi dòng cần là một tên miền dạng tenmien.com.', 'err');
        redirect('/domain-check');
    }
    $over   = max(0, count($parsed) - DC_MAX_DOMAINS);
    $name   = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: 'Check tên miền ' . lc_dt(now());
    db()->beginTransaction();
    q('INSERT INTO dc_batches (user_id, name, note, created_at) VALUES (?,?,?,?)', [$user['id'], $name, mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, now()]);
    $id = (int) db()->lastInsertId();
    $n  = dc_add($id, array_slice($parsed, 0, DC_MAX_DOMAINS));
    db()->commit();
    flash('Đã tạo lô với ' . lc_n($n) . ' tên miền' . ($bad ? ', bỏ ' . $bad . ' dòng không phải tên miền' : '') . ($over ? ', bỏ ' . $over . ' tên vượt giới hạn ' . lc_n(DC_MAX_DOMAINS) : '') . '. Đang check…');
    redirect('/domains/' . $id);
}

/* ---------- Trang một lô ---------- */

function page_dc_batch(int $id): void
{
    require_login();
    $b     = dc_batch($id);
    $s     = dc_stats($id);
    $v     = (string) ($_GET['v'] ?? '');
    $v     = $v === 'buy' || isset(DC_VERDICTS[$v]) ? $v : '';
    $sort  = ($_GET['sort'] ?? '') === 'exp' ? 'exp' : '';
    $per   = 200;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $w     = 'batch_id = ?' . ($v === 'buy' ? " AND verdict IN ('" . implode("','", DC_BUYABLE) . "')" : ($v !== '' ? ' AND verdict = ?' : ''));
    $p     = [$id] + ($v !== '' && $v !== 'buy' ? [1 => $v] : []);
    $n     = $v === 'buy' ? $s['buy'] : ($v !== '' ? $s[$v] : $s['total']);
    $order = $sort === 'exp' ? '(expires_on IS NULL), expires_on, sort' : 'sort, id';
    $items = rows("SELECT * FROM dc_items WHERE $w ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), $p);
    $keep  = array_filter(['v' => $v ?: null, 'sort' => $sort ?: null]);

    $h = '';
    if ($s['queue']) {
        $done = $s['total'] - $s['queue'];
        $h   .= '<div class="panel scan" data-dc-run="' . e(dc_url($id, '/tick')) . '" data-csrf="' . e(csrf_token()) . '" data-total="' . (int) $s['total'] . '">'
            . '<div class="scanhead"><b data-dc-text>Đang check ' . lc_n($done) . '/' . lc_n($s['total']) . ' tên miền…</b></div>'
            . '<div class="bar"><span data-dc-fill style="width:' . ($s['total'] ? e(number_format(100 * $done / $s['total'], 1, '.', '')) : 0) . '%"></span></div>'
            . '<p class="hint">Mỗi máy chủ tra cứu chỉ được hỏi chậm (khoảng 1 tên mỗi giây) để không bị chặn: 100 tên mất vài phút. Đóng trang thì công cụ vẫn check nền mỗi phút.</p><p class="flash warn" data-dc-error hidden></p></div>';
    }
    $h .= '<div data-dc-kpis>' . dc_kpis_html($s) . '</div>';
    $h .= '<div class="toolbar"><nav class="seg-control" aria-label="Lọc theo kết quả">' . dc_tabs_html($id, $s, $v) . '</nav>'
        . '<a class="btn quiet" href="' . e(dc_url($id, '', array_filter(['v' => $v ?: null, 'sort' => $sort ? null : 'exp']))) . '">' . ($sort ? 'Xếp theo thứ tự nhập' : 'Xếp theo ngày hết hạn') . '</a></div>';

    $h .= '<form method="post" action="' . e(dc_url($id, '/recheck')) . '" data-dc-bulk>' . csrf_field() . '<input type="hidden" name="v" value="' . e($v) . '">'
        . '<div class="bulkbar lc-bulkbar"><span class="lc-idle hint">Tick ô đầu dòng để check lại hoặc xóa nhiều tên. “tra tay” mở trang tra cứu chính thức để tự kiểm tra.</span><span class="lc-on">Đã chọn <b data-dc-picked>0</b> tên.</span>'
        . '<button class="btn" type="submit" name="scope" value="picked" data-dc-need disabled>Check lại tên đã chọn</button>'
        . '<button class="btn quiet" type="submit" name="scope" value="view" data-lc-confirm="Check lại ' . lc_n($n) . ' tên miền đang xem?">Check lại ' . lc_n($n) . ' tên đang xem</button>'
        . '<button class="btn quiet lc-danger lc-on" type="submit" formaction="' . e(dc_url($id, '/remove')) . '" data-dc-need data-lc-confirm="Xóa các tên miền đã chọn khỏi lô?" disabled>Xóa tên đã chọn</button></div>';
    $h .= '<section class="panel flush"><table class="lc-table dc-table"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả tên miền trên trang này"></th><th class="num">#</th><th>Tên miền</th><th>Kết quả</th><th>Ngày đăng ký</th><th>Ngày hết hạn</th><th>Còn lại</th><th>Nhà đăng ký</th><th>Nguồn</th></tr></thead><tbody>';
    foreach ($items as $i => $it) {
        $no = ($page - 1) * $per + $i + 1;
        $h .= '<tr data-dc-row="' . (int) $it['id'] . '" data-no="' . $no . '">' . dc_row_html($it, $no) . '</tr>';
    }
    if (!$items) {
        $h .= '<tr><td colspan="9" class="muted">Không có tên miền nào ở mục này.</td></tr>';
    }
    $h .= '</tbody></table></section></form>' . lc_pager($n, $page, $per, fn(int $pg) => dc_url($id, '', $keep + ($pg > 1 ? ['p' => $pg] : [])));

    $h .= '<div class="cols lc-manage"><details class="panel lc-add"><summary><b>Thêm tên miền vào lô này</b></summary><form method="post" action="' . e(dc_url($id, '/add')) . '">' . csrf_field()
        . '<label>Mỗi dòng một tên (tên đã có trong lô tự bỏ)<textarea name="domains" rows="6" required spellcheck="false"></textarea></label><p class="lc-actions"><button class="btn">Thêm và check</button></p></form></details>'
        . '<section class="panel"><h2>Thông tin lô</h2><form method="post" action="' . e(dc_url($id, '/update')) . '">' . csrf_field() . '<label>Tên lô<input name="name" value="' . e($b['name']) . '" maxlength="150" required></label><label>Ghi chú<input name="note" value="' . e($b['note']) . '" maxlength="300"></label><p class="lc-actions"><button class="btn quiet">Lưu</button></p></form></section></div>';
    $h .= '<section class="panel foot"><span class="hint">Kết quả đúng tại thời điểm kiểm tra. “Có thể đăng ký” theo dữ liệu của nhà quản lý đuôi; tên miền đặc biệt (premium, bị giữ) vẫn có thể bị từ chối khi đăng ký.</span><form method="post" action="' . e(dc_url($id, '/delete')) . '" data-confirm="Xóa lô “' . e($b['name']) . '” cùng toàn bộ kết quả?">' . csrf_field() . '<button class="textbtn danger">Xóa lô</button></form></section>';

    $sub     = '<p class="sub">' . implode(' · ', array_filter(['Tạo ' . e(lc_dt($b['created_at'])), $s['last'] ? 'Check gần nhất ' . e(lc_dt($s['last'])) : '', $b['note'] ? e($b['note']) : ''])) . '</p>';
    $actions = '<a class="btn quiet" href="' . e(dc_url($id, '/export', ['fmt' => 'xlsx'])) . '">Xuất Excel</a><a class="btn quiet" href="' . e(dc_url($id, '/export', ['fmt' => 'csv'])) . '">Xuất CSV</a>';
    render($b['name'], $h, ['nav' => 'domaincheck', 'tool' => 'domaincheck', 'crumbs' => [['Tên miền', '/tools'], ['Check tên miền hết hạn', '/domain-check']], 'sub' => $sub, 'actions' => $actions, 'js' => 'domains.js']);
}

/** Trang lô gọi liên tục khi đang mở: check vài tên miền rồi trả tiến độ + các dòng vừa có kết quả (JSON). */
function do_dc_tick(int $id): never
{
    dc_batch($id);
    session_release();
    @set_time_limit(90);
    header('Content-Type: application/json; charset=utf-8');
    $out   = ['processed' => 0, 'rows' => []];
    $items = dc_claim(DC_WEB_CHUNK, $id);
    if ($items) {
        $out['processed'] = dc_run($items, 15);
        $in = implode(',', array_map(fn($x) => (int) $x['id'], $items));
        foreach (rows("SELECT * FROM dc_items WHERE id IN ($in) AND lock_token IS NULL") as $it) {
            $out['rows'][(int) $it['id']] = dc_row_html($it, 0);
        }
    }
    $s              = dc_stats($id);
    $out['pending'] = $s['queue'];
    $out['total']   = $s['total'];
    $out['kpis']    = dc_kpis_html($s);
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Điều kiện các tên đã tick, hoặc các tên đang xem theo bộ lọc. */
function dc_scope_where(): ?string
{
    if (($_POST['scope'] ?? '') === 'view') {
        $v = (string) ($_POST['v'] ?? '');
        return $v === 'buy' ? " AND verdict IN ('" . implode("','", DC_BUYABLE) . "')" : (isset(DC_VERDICTS[$v]) ? " AND verdict = '" . $v . "'" : '');
    }
    $ids = array_slice(array_values(array_unique(array_map('intval', array_filter((array) ($_POST['ids'] ?? []), fn($x) => is_string($x) && ctype_digit($x))))), 0, DC_MAX_DOMAINS);
    return $ids ? ' AND id IN (' . implode(',', $ids) . ')' : null;
}

function do_dc_recheck(int $id): never
{
    dc_batch($id);
    $w = dc_scope_where();
    if ($w === null) {
        flash('Chưa tick tên miền nào.', 'err');
    } else {
        $n = q('UPDATE dc_items SET next_check_at = ?, tries = 0 WHERE batch_id = ?' . $w, [now(), $id])->rowCount();
        flash($n ? 'Đã xếp ' . lc_n($n) . ' tên miền vào hàng đợi check lại.' : 'Không có tên miền nào để check lại.', $n ? 'ok' : 'err');
    }
    redirect('/domains/' . $id, array_filter(['v' => (string) ($_POST['v'] ?? '') ?: null]));
}

function do_dc_remove(int $id): never
{
    dc_batch($id);
    $w = dc_scope_where();
    $n = $w === null || ($_POST['scope'] ?? '') === 'view' ? 0 : q('DELETE FROM dc_items WHERE batch_id = ?' . $w, [$id])->rowCount();
    flash($n ? 'Đã xóa ' . lc_n($n) . ' tên miền khỏi lô.' : 'Chưa tick tên miền nào.', $n ? 'ok' : 'err');
    redirect('/domains/' . $id);
}

function do_dc_add(int $id): never
{
    dc_batch($id);
    [$parsed, $bad] = dc_parse((string) ($_POST['domains'] ?? ''));
    $n              = $parsed ? dc_add($id, $parsed) : 0;
    flash($n ? 'Đã thêm ' . lc_n($n) . ' tên miền' . ($bad ? ', bỏ ' . $bad . ' dòng không phải tên miền' : '') . '.' : 'Không có tên miền mới nào được thêm (đã có trong lô hoặc không hợp lệ).', $n ? 'ok' : 'err');
    redirect('/domains/' . $id);
}

function do_dc_update(int $id): never
{
    $b = dc_batch($id);
    q('UPDATE dc_batches SET name = ?, note = ?, updated_at = ? WHERE id = ?', [mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: $b['name'], mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, now(), $id]);
    flash('Đã lưu thông tin lô.');
    redirect('/domains/' . $id);
}

function do_dc_delete(int $id): never
{
    $b = dc_batch($id);
    q('DELETE FROM dc_items WHERE batch_id = ?', [$id]);
    q('DELETE FROM dc_batches WHERE id = ?', [$id]);
    flash('Đã xóa lô “' . $b['name'] . '”.');
    redirect('/domain-check');
}

function do_dc_export(int $id): never
{
    $b = dc_batch($id);
    session_release();
    $rows = dc_export_rows(rows('SELECT * FROM dc_items WHERE batch_id = ? ORDER BY sort, id', [$id]));
    $name = 'check-ten-mien-' . gmdate('Ymd-Hi', time() + 7 * 3600);
    if (($_GET['fmt'] ?? '') !== 'csv' && Xlsx::available()) {
        $bytes = Xlsx::build(['Tên miền' => [$rows, [6, 32, 20, 14, 14, 10, 30, 40, 40, 8, 17, 50]]]);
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
        fputcsv($out, array_map(fn($x) => is_string($x) && preg_match('/^[=+\-@]/', $x) ? "'" . $x : $x, $r), ',', '"', '');
    }
    exit;
}
