<?php
/** Domain theo dõi: trang tổng, trang từng lô theo dõi, thêm từ lô Check tên miền / Check ref domain. Phần xử lý ở app/DomainWatch.php. */
declare(strict_types=1);

function dw_render(string $title, string $body, array $crumbs = [], array $opt = []): void
{
    render($title, $body, $opt + ['nav' => 'domainwatch', 'tool' => 'domainwatch', 'crumbs' => array_merge([['Tên miền', '/tools']], $crumbs), 'js' => 'domains.js']);
}

function dw_url(int $id = 0, array $query = []): string
{
    return url('/domain-watch' . ($id ? '/' . $id : ''), $query);
}

/** Ô chọn lô theo dõi (dùng ở trang lô Check tên miền, lô ref domain, trang theo dõi). $newLabel: tên lô mới gợi ý. */
function dw_select(int $userId, string $newLabel, string $form = '', string $name = 'dw_list'): string
{
    $lists = dw_lists($userId);
    $last  = (int) ($_COOKIE['dw_last'] ?? 0);
    $o     = '';
    foreach ($lists as $l) {
        $o .= '<option value="' . (int) $l['id'] . '"' . ((int) $l['id'] === $last ? ' selected' : '') . '>' . e($l['name']) . '</option>';
    }
    $o .= '<option value="new"' . ($lists ? '' : ' selected') . '>+ Lô mới: ' . e(mb_substr($newLabel, 0, 60)) . '</option>';
    return '<select name="' . e($name) . '"' . ($form !== '' ? ' form="' . e($form) . '"' : '') . ' aria-label="Lô theo dõi">' . $o . '</select><input type="hidden" name="dw_new" value="' . e($newLabel) . '"' . ($form !== '' ? ' form="' . e($form) . '"' : '') . '>';
}

/** Lô theo dõi được chọn trong form (tạo lô mới khi chọn "Lô mới"). */
function dw_pick_list(int $userId): int
{
    $v  = (string) ($_POST['dw_list'] ?? '');
    $id = $v === 'new' || $v === '' ? dw_list_create($userId, (string) ($_POST['dw_new'] ?? '')) : ((int) $v && dw_list((int) $v, $userId) ? (int) $v : dw_list_create($userId, (string) ($_POST['dw_new'] ?? '')));
    setcookie('dw_last', (string) $id, ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    return $id;
}

/** Dấu "Đang theo dõi" cạnh tên miền ở các lô check. */
function dw_mark_html(array $lists): string
{
    $first = (int) array_key_first($lists);
    return '<small class="cellnote dw-mark" title="Đang theo dõi ở lô: ' . e(implode(', ', $lists)) . '. Bấm để mở lô (chuyển lô, bỏ theo dõi ở đó)">★ Đang theo dõi · <a href="' . e(dw_url($first)) . '">'
        . (count($lists) === 1 ? e(short((string) $lists[$first], 30)) : e(short((string) $lists[$first], 24)) . ' +' . (count($lists) - 1) . ' lô') . '</a></small>';
}

function dw_kpis_html(array $s): string
{
    $k = fn(string $label, int $v, string $sub, string $cls = ''): string => '<div><span>' . e($label) . '</span><b' . ($cls ? ' class="' . $cls . '"' : '') . '>' . lc_n($v) . '</b><small>' . e($sub) . '</small></div>';
    return '<div class="kpis kpis-big">'
        . $k('Đang theo dõi', $s['total'], $s['queue'] ? lc_n($s['queue']) . ' tên đang chờ tra lần đầu' : 'tự tra lại theo lịch')
        . $k('Đăng ký được', $s['free'], 'có thể mua ngay', 'goodnum')
        . $k('Sắp bị xóa · chờ chuộc', $s['drop'], 'canh để đăng ký khi được thả')
        . $k('Đã hết hạn', $s['expired'], 'trong thời gian gia hạn')
        . $k('Sắp hết hạn', $s['soon'], 'dưới ' . DC_SOON_DAYS . ' ngày')
        . $k('Thay đổi 7 ngày qua', $s['changed'], 'đổi tình trạng hoặc gia hạn')
        . '</div>';
}

/** Một dòng tên miền theo dõi. $lists: [id => tên] (hiện cột lô khi xem nhiều lô). */
function dw_row_html(array $it, ?array $lists, array $events, bool $tick = true, bool $acts = false): string
{
    $left = dc_days_left($it['expires_on']);
    $leftTxt = $left === null ? '<span class="muted">—</span>' : ($left < 0 ? '<b class="hot">Quá ' . lc_n(-$left) . ' ngày</b>' : ($left <= DC_SOON_DAYS ? '<b class="warn-text">' . lc_n($left) . ' ngày</b>' : lc_n($left) . ' ngày'));
    $met = [];
    if ($it['cc_rd'] !== null) {
        $met[] = 'RD chất lượng ≈ ' . lc_n((int) $it['cc_rd']) . ($it['cc_score'] !== null ? ' · CC ' . (int) $it['cc_score'] : '');
    }
    if ($it['ah_dr'] !== null || $it['ah_rd'] !== null) {
        $met[] = 'Ahrefs' . ($it['ah_dr'] !== null ? ' DR ' . rtrim(rtrim(number_format((float) $it['ah_dr'], 1, '.', ''), '0'), '.') : '') . ($it['ah_rd'] !== null ? ' · ' . lc_n((int) $it['ah_rd']) . ' RD' : '');
    }
    $hist = '';
    if ($events) {
        $hist = '<details class="dw-hist"><summary>Lịch sử</summary><ul>';
        foreach ($events as $ev) {
            $hist .= '<li>' . e(lc_dt($ev['at'], 'd/m/Y')) . ': ' . e($ev['verdict_from'] ? (DC_VERDICTS[$ev['verdict_from']][0] ?? $ev['verdict_from']) . ' → ' : 'Bắt đầu: ') . e(DC_VERDICTS[$ev['verdict_to']][0] ?? $ev['verdict_to'])
                . ($ev['expires_on'] ? ' <span class="muted">(hết hạn ' . e(lc_dt($ev['expires_on'], 'd/m/Y')) . ')</span>' : '') . '</li>';
        }
        $hist .= '</ul></details>';
    }
    $recent = $it['changed_at'] && strtotime($it['changed_at'] . ' UTC') > time() - 7 * 86400;
    $buy    = in_array($it['verdict'], ['available', 'ask_reg', 'premium', 'maybe_free', 'pending_del', 'redemption', 'expired'], true);
    return '<tr data-dc-row="' . (int) $it['id'] . '"' . ($recent ? ' class="dw-new"' : '') . '>'
        . ($tick ? '<td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $it['id'] . '" aria-label="Chọn ' . e($it['domain']) . '"></td>' : '')
        . '<td class="dc-domain" data-v="' . e($it['domain']) . '"><b>' . e($it['domain']) . '</b>' . ($met ? '<small class="cellnote">' . e(implode(' · ', $met)) . '</small>' : '')
        . ($lists !== null ? '<small class="cellnote">Lô: <a href="' . e(dw_url((int) $it['list_id'])) . '">' . e($lists[$it['list_id']] ?? '') . '</a></small>' : '')
        . ($it['origin'] ? '<small class="cellnote muted" title="Nơi thêm vào theo dõi">Từ: ' . e(short((string) $it['origin'], 50)) . '</small>' : '')
        . ($acts ? '<small class="cellnote dw-acts"><button class="textbtn" name="one_move" value="' . (int) $it['id'] . '" title="Chuyển tên này sang lô chọn ở ô &quot;Chuyển sang lô&quot; trên bảng">Chuyển lô</button> · '
            . '<button class="textbtn danger" name="one_remove" value="' . (int) $it['id'] . '" data-lc-confirm="Bỏ theo dõi ' . e($it['domain']) . '?">Bỏ theo dõi</button></small>' : '') . '</td>'
        . '<td class="dc-res" data-v="' . array_search(dw_group((string) $it['verdict']), array_keys(DW_GROUPS), true) . '">' . dc_vbadge((string) $it['verdict']) . ($it['info'] ? '<small class="cellnote">' . e(short((string) $it['info'], 140)) . '</small>' : '')
        . ($it['change_text'] ? '<small class="cellnote dw-change' . ($recent ? ' on' : '') . '">' . e((string) $it['change_text']) . ' · ' . e(lc_dt($it['changed_at'], 'd/m')) . '</small>' : '') . $hist . '</td>'
        . '<td class="nowrap" data-v="' . e((string) $it['expires_on']) . '">' . ($it['expires_on'] ? e(lc_dt($it['expires_on'], 'd/m/Y')) : '<span class="muted">—</span>') . '</td>'
        . '<td class="nowrap" data-v="' . ($left ?? '') . '">' . $leftTxt . '</td>'
        . '<td class="dc-reg">' . ($it['registrar'] ? e(short((string) $it['registrar'], 36)) : '<span class="muted">—</span>')
        . '<small class="cellnote">' . ($it['checked_at'] ? 'Tra ' . e(lc_dt($it['checked_at'], 'd/m H:i')) : 'Chờ tra') . ' · <a href="' . e(dc_manual_url((string) $it['domain'], (string) $it['tld'])) . '" target="_blank" rel="noopener noreferrer">tra tay ↗</a>'
        . ($buy ? ' · <a href="' . e(dc_registrar_url((string) $it['domain'])) . '" target="_blank" rel="noopener noreferrer" title="Xem tên mua được không và giá ở Namecheap">hỏi nhà đăng ký ↗</a>' : '') . '</small></td>'
        . '<td class="dw-note" data-v="' . e((string) $it['note']) . '"><input name="note[' . (int) $it['id'] . ']" form="dw-note" value="' . e((string) $it['note']) . '" maxlength="500" placeholder="Ghi chú" aria-label="Ghi chú cho ' . e($it['domain']) . '"><button class="textbtn" form="dw-note" title="Lưu ghi chú">Lưu</button></td>'
        . '</tr>';
}

/** Sự kiện gần nhất (tối đa 6) của các tên: [item id => [...]]. */
function dw_events_for(array $ids): array
{
    $out = [];
    foreach (array_chunk($ids, 500) as $chunk) {
        foreach (rows('SELECT * FROM dw_events WHERE item_id IN (' . implode(',', array_map('intval', $chunk)) . ') ORDER BY id DESC') as $ev) {
            if (count($out[$ev['item_id']] ?? []) < 6) {
                $out[$ev['item_id']][] = $ev;
            }
        }
    }
    return $out;
}

function dw_add_form(int $userId, int $listId = 0): string
{
    return '<details class="panel lc-add"' . ($listId ? '' : ' open') . '><summary><b>Thêm tên miền theo dõi</b></summary><form method="post" action="' . e($listId ? dw_url($listId) : dw_url()) . '">' . csrf_field() . '<input type="hidden" name="act" value="add">'
        . '<label>Mỗi dòng một tên (nhận cả URL)<textarea name="domains" rows="5" required spellcheck="false" placeholder="tenmien.com&#10;ten-mien-khac.net"></textarea></label>'
        . ($listId ? '' : '<label>Lô theo dõi ' . dw_select($userId, 'Theo dõi ' . lc_dt(now(), 'd/m/Y')) . '<span class="hint">Chọn “Lô mới” rồi đổi tên lô ở trang lô (ví dụ Sport, Finance).</span></label>')
        . '<label>Ghi chú chung (không bắt buộc)<input name="note" maxlength="500" placeholder="Ví dụ: chờ thả, giá tối đa 50 USD"></label>'
        . '<p class="lc-actions"><button class="btn">Thêm vào theo dõi</button></p></form></details>';
}

/** Trang tổng: các lô theo dõi, tên cần chú ý, tạo lô, thêm tên. */
function page_dw(): void
{
    $user = require_login();
    $uid  = (int) $user['id'];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        do_dw_home($uid);
    }
    $s     = dw_stats($uid);
    $lists = rows('SELECT * FROM dw_lists WHERE user_id = ? ORDER BY name', [$uid]);
    $names = array_column($lists, 'name', 'id');
    $h     = '<p class="hint lc-intro">Đưa các tên miền có chỉ số tốt vào theo dõi, chia theo lô (ví dụ Sport, Finance), kèm ghi chú. Tool tự tra lại RDAP / WHOIS theo lịch: tên đăng ký được hoặc đang chờ xóa tra mỗi 12–24 giờ, sắp hết hạn mỗi ngày, còn lâu mỗi tuần; khi đổi tình trạng (hết hạn, chờ chuộc, chờ xóa, đăng ký được, gia hạn) sẽ ghi lại và tô nổi 7 ngày.</p>';
    $h    .= dw_kpis_html($s);

    // Cần chú ý: đăng ký được, sắp bị xóa, đã hết hạn, sắp hết hạn (mọi lô)
    $hot = rows("SELECT * FROM dw_items WHERE user_id = ? AND verdict IN ('available','ask_reg','maybe_free','premium','pending_del','redemption','expired','expiring') ORDER BY
        CASE WHEN verdict IN ('available','ask_reg','maybe_free','premium') THEN 0 WHEN verdict IN ('pending_del','redemption') THEN 1 WHEN verdict = 'expired' THEN 2 ELSE 3 END, expires_on, domain LIMIT 100", [$uid]);
    if ($hot) {
        $ev = dw_events_for(array_map(fn($x) => (int) $x['id'], $hot));
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Cần chú ý <span class="muted">(' . lc_n(count($hot)) . ')</span></h2><span class="hint">Đăng ký được, sắp bị xóa, đã hết hạn, sắp hết hạn: ở mọi lô</span></div>'
            . '<table class="lc-table dc-table dw-table" data-sort-table><thead><tr><th data-sort="text">Tên miền</th><th data-sort="num">Kết quả</th><th data-sort="text">Ngày hết hạn</th><th data-sort="num">Còn lại</th><th>Nhà đăng ký</th><th data-sort="text">Ghi chú</th></tr></thead><tbody>';
        foreach ($hot as $it) {
            $h .= dw_row_html($it, $names, $ev[$it['id']] ?? [], false);
        }
        $h .= '</tbody></table></section>';
    }

    $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Các lô theo dõi <span class="muted">(' . lc_n(count($lists)) . ')</span></h2></div><table class="lc-table lc-list"><thead><tr><th>Lô</th><th class="num">Số tên</th><th class="num">Đăng ký được</th><th class="num">Sắp xóa · chờ chuộc</th><th class="num">Hết hạn / sắp hết hạn</th><th class="num">Thay đổi 7 ngày</th></tr></thead><tbody>';
    foreach ($lists as $l) {
        $ls = dw_stats($uid, (int) $l['id']);
        $h .= '<tr><td class="lc-name"><a href="' . e(dw_url((int) $l['id'])) . '"><b>' . e($l['name']) . '</b></a>' . ($l['note'] ? '<small class="cellnote">' . e($l['note']) . '</small>' : '') . '</td>'
            . '<td class="num">' . lc_n($ls['total']) . '</td><td class="num"><b class="goodnum">' . lc_n($ls['free']) . '</b></td><td class="num">' . lc_n($ls['drop']) . '</td><td class="num">' . lc_n($ls['expired'] + $ls['soon']) . '</td><td class="num">' . ($ls['changed'] ? '<b>' . lc_n($ls['changed']) . '</b>' : '0') . '</td></tr>';
    }
    if (!$lists) {
        $h .= '<tr><td colspan="6" class="muted">Chưa có lô theo dõi nào. Tạo lô ở dưới, hoặc bấm “＋ theo dõi” cạnh một tên ở lô Check tên miền / Check ref domain.</td></tr>';
    }
    $h .= '</tbody></table></section>';
    $h .= '<div class="cols lc-manage">' . dw_add_form($uid)
        . '<section class="panel"><h2>Tạo lô theo dõi</h2><form method="post" action="' . e(dw_url()) . '">' . csrf_field() . '<input type="hidden" name="act" value="create">'
        . '<label>Tên lô<input name="name" maxlength="150" required placeholder="Ví dụ: Sport, Finance"></label><label>Ghi chú<input name="note" maxlength="300"></label><p class="lc-actions"><button class="btn quiet">Tạo lô</button></p></form></section></div>';
    dw_render('Domain theo dõi', $h);
}

function do_dw_home(int $uid): never
{
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'create') {
        $id = dw_list_create($uid, (string) ($_POST['name'] ?? ''), (string) ($_POST['note'] ?? ''));
        flash('Đã tạo lô theo dõi.');
        redirect('/domain-watch/' . $id);
    }
    if ($act === 'add') {
        $list = dw_pick_list($uid);
        dw_add_paste($uid, $list);
    }
    redirect('/domain-watch');
}

/** Thêm tên dán tay vào lô theo dõi rồi về trang lô. */
function dw_add_paste(int $uid, int $listId): never
{
    [$parsed, $bad] = dc_parse((string) ($_POST['domains'] ?? ''));
    if (!$parsed) {
        flash('Chưa có tên miền hợp lệ nào.', 'err');
        redirect('/domain-watch/' . $listId);
    }
    [$new, $dup] = dw_add($listId, $uid, array_map(fn($p) => ['domain' => $p[0], 'tld' => $p[1], 'origin' => 'Dán tay'], $parsed), (string) ($_POST['note'] ?? ''));
    flash('Đã thêm ' . lc_n($new) . ' tên vào theo dõi' . ($dup ? ', ' . lc_n($dup) . ' tên đã có sẵn' : '') . ($bad ? ', bỏ ' . lc_n($bad) . ' dòng không phải tên miền' : '') . '. Tên mới được tra trong vài phút.');
    redirect('/domain-watch/' . $listId);
}

/** Trang một lô theo dõi. */
function page_dw_list(int $id): void
{
    $user = require_login();
    $uid  = (int) $user['id'];
    $l    = dw_list($id, $uid);
    if (!$l) {
        http_response_code(404);
        dw_render('Không tìm thấy lô', '<section class="panel empty"><h2>Không tìm thấy lô theo dõi này</h2><p><a href="' . e(dw_url()) . '">Về Domain theo dõi</a></p></section>', [['Domain theo dõi', '/domain-watch']]);
        return;
    }
    if (in_array($_GET['export'] ?? '', ['xlsx', 'csv'], true)) {
        dw_export_list($id, $l, (string) $_GET['export']);
    }
    $g     = (string) ($_GET['g'] ?? '');
    $g     = isset(DW_GROUPS[$g]) || $g === 'changed' ? $g : '';
    $s     = dw_stats($uid, $id);
    $w     = 'list_id = ?';
    $p     = [$id];
    if ($g === 'changed') {
        $w  .= ' AND changed_at >= ?';
        $p[] = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
    } elseif ($g !== '') {
        $w .= " AND verdict IN ('" . implode("','", DW_GROUPS[$g][1]) . "')";
    }
    $items = rows("SELECT * FROM dw_items WHERE $w ORDER BY CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END, expires_on, domain", $p);
    $ev    = dw_events_for(array_map(fn($x) => (int) $x['id'], $items));
    $others = array_filter(dw_lists($uid), fn($x) => (int) $x['id'] !== $id);

    $h  = dw_kpis_html($s);
    $tab = fn(string $key, string $label, int $n, string $tone): string => '<a href="' . e(dw_url($id, $key !== '' ? ['g' => $key] : [])) . '" class="t-' . $tone . ($g === $key ? ' on" aria-current="page"' : '"') . '>' . e($label) . ' <span>' . lc_n($n) . '</span></a>';
    $tabs = $tab('', 'Tất cả', $s['total'], 'all');
    foreach (DW_GROUPS as $k => [$label, , $tone]) {
        if ($s[$k] || $g === $k) {
            $tabs .= $tab($k, $label, $s[$k], $k === 'free' ? 'buy' : $tone);
        }
    }
    if ($s['changed'] || $g === 'changed') {
        $tabs .= $tab('changed', 'Thay đổi 7 ngày', $s['changed'], 'info');
    }
    $h .= '<div class="toolbar dc-toolbar"><nav class="seg-control dc-vtabs" aria-label="Lọc theo tình trạng">' . $tabs . '</nav></div>';
    $move = '';
    foreach ($others as $o) {
        $move .= '<option value="' . (int) $o['id'] . '">' . e($o['name']) . '</option>';
    }
    $move .= '<option value="new"' . ($others ? '' : ' selected') . '>+ Lô mới…</option>';
    $h .= '<form method="post" action="' . e(dw_url($id)) . '" data-dc-bulk>' . csrf_field() . '<input type="hidden" name="g" value="' . e($g) . '">'
        . '<div class="bulkbar lc-bulkbar"><span class="lc-idle hint">Tick ô đầu dòng (hoặc bấm “Chuyển lô” / “Bỏ theo dõi” dưới mỗi tên) để chuyển lô, bỏ theo dõi, tra lại hoặc xuất file. Bấm tiêu đề cột để sắp xếp; ghi chú sửa ngay trên bảng rồi bấm Lưu.</span><span class="lc-on">Đã chọn <b data-dc-picked>0</b> tên.</span>'
        . '<button class="btn" name="act" value="recheck" data-dc-need disabled>Tra lại ngay</button>'
        . '<button class="btn quiet" name="act" value="export" data-dc-need disabled>Xuất Excel tên đã chọn</button>'
        . '<button class="btn quiet lc-danger" name="act" value="remove" data-dc-need disabled data-lc-confirm="Bỏ theo dõi các tên đã chọn? Lịch sử của các tên này cũng bị xóa.">Bỏ theo dõi</button>'
        . '<span class="dw-pick dw-move"><label>Chuyển sang lô <select name="to" data-dw-to aria-label="Chuyển sang lô">' . $move . '</select></label>'
        . '<input name="to_new" maxlength="150" placeholder="Tên lô mới, ví dụ Finance" aria-label="Tên lô mới" data-dw-newname' . ($others ? ' hidden' : '') . '>'
        . '<button class="btn quiet" name="act" value="move" data-dc-need disabled>Chuyển lô</button></span></div>'
        . '<section class="panel flush"><table class="lc-table dc-table dw-table" data-sort-table><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả"></th>'
        . '<th data-sort="text">Tên miền</th><th data-sort="num">Kết quả</th><th data-sort="text">Ngày hết hạn</th><th data-sort="num">Còn lại</th><th>Nhà đăng ký</th><th data-sort="text">Ghi chú</th></tr></thead><tbody>';
    foreach ($items as $it) {
        $h .= dw_row_html($it, null, $ev[$it['id']] ?? [], true, true);
    }
    if (!$items) {
        $h .= '<tr><td colspan="7" class="muted">' . ($g !== '' ? 'Không có tên nào ở mục này.' : 'Lô chưa có tên nào. Thêm ở ô dưới, hoặc bấm “＋ theo dõi” ở lô Check tên miền / Check ref domain.') . '</td></tr>';
    }
    $h .= '</tbody></table></section></form>'
        . '<form id="dw-note" method="post" action="' . e(dw_url($id)) . '">' . csrf_field() . '<input type="hidden" name="act" value="note"><input type="hidden" name="g" value="' . e($g) . '"></form>';
    $h .= '<div class="cols lc-manage">' . dw_add_form($uid, $id)
        . '<section class="panel"><h2>Thông tin lô</h2><form method="post" action="' . e(dw_url($id)) . '">' . csrf_field() . '<input type="hidden" name="act" value="update"><label>Tên lô<input name="name" value="' . e($l['name']) . '" maxlength="150" required></label><label>Ghi chú<input name="note" value="' . e((string) $l['note']) . '" maxlength="300"></label><p class="lc-actions"><button class="btn quiet">Lưu</button></p></form></section></div>';
    $h .= '<section class="panel foot"><span class="hint">Kết quả theo lần tra gần nhất. “Đăng ký được” ở đuôi ngoài .com/.net/.org/.info/.biz cần hỏi nhà đăng ký; tên sắp bị xóa thường được thả khoảng 5 ngày sau khi vào trạng thái chờ xóa.</span>'
        . '<form method="post" action="' . e(dw_url($id)) . '" data-confirm="Xóa lô theo dõi “' . e($l['name']) . '” cùng ' . lc_n($s['total']) . ' tên?">' . csrf_field() . '<button class="textbtn danger" name="act" value="delete">Xóa lô</button></form></section>';
    $actions = '<a class="btn quiet" href="' . e(dw_url($id, ['export' => 'xlsx'])) . '">Xuất Excel</a><a class="btn quiet" href="' . e(dw_url($id, ['export' => 'csv'])) . '">Xuất CSV</a>';
    dw_render($l['name'], $h, [['Domain theo dõi', '/domain-watch']], ['actions' => $actions, 'sub' => '<p class="sub">Lô theo dõi · ' . lc_n($s['total']) . ' tên' . ($l['note'] ? ' · ' . e($l['note']) : '') . '</p>']);
}

function dw_send(array $rows, string $name, string $fmt): never
{
    session_release();
    if ($fmt !== 'csv' && Xlsx::available()) {
        $bytes = Xlsx::build(['Theo dõi' => [$rows, [6, 32, 18, 22, 13, 13, 10, 30, 40, 30, 16, 14, 9, 10, 10, 30, 16, 16, 50]]]);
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

/** Xuất cả lô (GET ?export=xlsx|csv). */
function dw_export_list(int $id, array $l, string $fmt, string $where = '', array $p = []): never
{
    $items = rows('SELECT * FROM dw_items WHERE list_id = ?' . $where . ' ORDER BY CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END, expires_on, domain', array_merge([$id], $p));
    $slug  = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $l['name']) ?: '')), '-');
    dw_send(dw_export_rows($items, [$id => $l['name']]), 'theo-doi-' . ($slug !== '' ? substr($slug, 0, 50) . '-' : '') . gmdate('Ymd', time() + 7 * 3600), $fmt);
}

function do_dw_list(int $id): never
{
    $user = require_login();
    $uid  = (int) $user['id'];
    $l    = dw_list($id, $uid);
    if (!$l) {
        redirect('/domain-watch');
    }
    $act  = (string) ($_POST['act'] ?? '');
    $keep = ($g = (string) ($_POST['g'] ?? '')) !== '' ? ['g' => $g] : [];
    $ids  = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
    // Nút ở cuối từng dòng: chỉ tên đó
    foreach (['one_move' => 'move', 'one_remove' => 'remove'] as $k => $a) {
        if (isset($_POST[$k])) {
            $act = $a;
            $ids = [(int) $_POST[$k]];
        }
    }
    $in   = $ids ? ' AND id IN (' . implode(',', array_slice($ids, 0, DW_MAX_ITEMS)) . ')' : null;
    switch ($act) {
        case 'add':
            dw_add_paste($uid, $id);
        case 'note':
            $n = 0;
            $cur = array_column(rows('SELECT id, note FROM dw_items WHERE list_id = ?', [$id]), 'note', 'id');
            foreach ((array) ($_POST['note'] ?? []) as $iid => $note) {
                $note = mb_substr(trim((string) $note), 0, 500);
                if (array_key_exists((int) $iid, $cur) && (string) $cur[(int) $iid] !== $note) {
                    q('UPDATE dw_items SET note = ? WHERE id = ? AND list_id = ?', [$note !== '' ? $note : null, (int) $iid, $id]);
                    $n++;
                }
            }
            flash($n ? 'Đã lưu ' . lc_n($n) . ' ghi chú.' : 'Ghi chú không thay đổi.');
            break;
        case 'recheck':
            $n = $in ? q('UPDATE dw_items SET next_check_at = ?, tries = 0 WHERE list_id = ?' . $in, [now(), $id])->rowCount() : 0;
            flash($n ? 'Đã xếp ' . lc_n($n) . ' tên để tra lại (vài phút).' : 'Chưa tick tên nào.', $n ? 'ok' : 'err');
            break;
        case 'move':
            $to = (string) ($_POST['to'] ?? '') === 'new' ? dw_list_create($uid, (string) ($_POST['to_new'] ?? '')) : (int) ($_POST['to'] ?? 0);
            if ($to === $id) {
                flash('Tên đã ở lô này rồi.', 'err');
                break;
            }
            if (!$in) {
                flash('Chưa chọn tên nào để chuyển.', 'err');
                break;
            }
            if ($to && dw_list($to, $uid)) {
                // Tên đã có ở lô đích thì bỏ bản ở lô này
                $have = array_flip(array_column(rows('SELECT domain FROM dw_items WHERE list_id = ?', [$to]), 'domain'));
                $n    = 0;
                foreach (rows('SELECT id, domain FROM dw_items WHERE list_id = ?' . $in, [$id]) as $it) {
                    isset($have[$it['domain']]) ? q('DELETE FROM dw_items WHERE id = ?', [$it['id']]) : q('UPDATE dw_items SET list_id = ? WHERE id = ?', [$to, $it['id']]);
                    $n++;
                }
                $tl = dw_list($to, $uid);
                flash('Đã chuyển ' . lc_n($n) . ' tên sang lô “' . $tl['name'] . '”.');
            }
            break;
        case 'export':
            if ($in) {
                dw_export_list($id, $l, 'xlsx', $in);
            }
            break;
        case 'remove':
            if (!$in) {
                flash('Chưa chọn tên nào.', 'err');
            } else {
                $gone = array_column(rows('SELECT id FROM dw_items WHERE list_id = ?' . $in, [$id]), 'id');
                if ($gone) {
                    q('DELETE FROM dw_events WHERE item_id IN (' . implode(',', array_map('intval', $gone)) . ')');
                    q('DELETE FROM dw_items WHERE id IN (' . implode(',', array_map('intval', $gone)) . ')');
                }
                flash('Đã bỏ theo dõi ' . lc_n(count($gone)) . ' tên.');
            }
            break;
        case 'update':
            $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
            if ($name !== '') {
                q('UPDATE dw_lists SET name = ?, note = ? WHERE id = ?', [$name, mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, $id]);
                flash('Đã lưu thông tin lô.');
            }
            break;
        case 'delete':
            $all = array_column(rows('SELECT id FROM dw_items WHERE list_id = ?', [$id]), 'id');
            foreach (array_chunk($all, 500) as $c) {
                q('DELETE FROM dw_events WHERE item_id IN (' . implode(',', array_map('intval', $c)) . ')');
            }
            q('DELETE FROM dw_items WHERE list_id = ?', [$id]);
            q('DELETE FROM dw_lists WHERE id = ?', [$id]);
            flash('Đã xóa lô theo dõi “' . $l['name'] . '”.');
            redirect('/domain-watch');
    }
    redirect('/domain-watch/' . $id, $keep);
}

/**
 * Thêm vào theo dõi từ lô Check tên miền (from=dc, batch, ids[] hoặc one) hoặc lô Check ref domain (from=rd, lot, domain hoặc domains).
 * Kết quả tra và chỉ số đã có được chép sang để thấy ngay.
 */
function do_dw_from(): never
{
    $user = require_login();
    $uid  = (int) $user['id'];
    $from = (string) ($_POST['from'] ?? '');
    $back = '/domain-watch';
    $q    = [];
    $entries = [];
    if ($from === 'dc') {
        $bid  = (int) ($_POST['batch'] ?? 0);
        $b    = row('SELECT * FROM dc_batches WHERE id = ? AND user_id = ?', [$bid, $uid]);
        $back = '/domains/' . $bid;
        $q    = array_filter(['v' => (string) ($_POST['v'] ?? '') ?: null, 'tld' => (string) ($_POST['tld'] ?? '') ?: null]);
        $ids  = isset($_POST['one']) ? [(int) $_POST['one']] : array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
        if ($b && $ids) {
            foreach (rows('SELECT * FROM dc_items WHERE batch_id = ? AND id IN (' . implode(',', array_slice($ids, 0, DW_MAX_ITEMS)) . ')', [$bid]) as $it) {
                $entries[] = ['domain' => $it['domain'], 'tld' => $it['tld'], 'origin' => 'Lô check tên miền: ' . $b['name'],
                    'cc_rd' => ($it['cc_rel'] ?? null) !== null ? (int) $it['cc_rd'] : null, 'cc_score' => $it['cc_score'] ?? null, 'ah_dr' => $it['ah_dr'] ?? null, 'ah_rd' => $it['ah_rd'] ?? null,
                    'verdict' => $it['verdict'], 'source' => $it['source'], 'registrar' => $it['registrar'], 'created_on' => $it['created_on'], 'expires_on' => $it['expires_on'],
                    'statuses' => $it['statuses'], 'nameservers' => $it['nameservers'], 'note' => $it['note'], 'checked_at' => $it['checked_at']];
            }
        }
    } elseif ($from === 'rd') {
        $lid  = (int) ($_POST['lot'] ?? 0);
        $lot  = rd_lot($lid, $uid);
        $back = '/refdomains/history/' . $lid;
        if ($lot) {
            [$list, $hit] = rd_unpack((string) $lot['results']);
            $want = isset($_POST['domain']) ? [(string) $_POST['domain']] : rd_parse((string) ($_POST['domains'] ?? ''))[0];
            $in   = array_flip($list);
            foreach ($want as $d) {
                if (isset($in[$d]) && ($n = dc_norm($d))) {
                    $entries[] = ['domain' => $n[0], 'tld' => $n[1], 'origin' => 'Lô ref domain: ' . $lot['name'], 'cc_rd' => $hit[$d]['rd'] ?? 0, 'cc_score' => $hit[$d]['score'] ?? null];
                }
            }
        }
    }
    if (!$entries) {
        flash('Chưa chọn tên miền nào để theo dõi.', 'err');
        redirect($back, $q);
    }
    $listId      = dw_pick_list($uid);
    [$new, $dup] = dw_add($listId, $uid, $entries);
    $l           = dw_list($listId, $uid);
    flash('Đã thêm ' . lc_n($new) . ' tên vào lô theo dõi “' . $l['name'] . '”' . ($dup ? ' (' . lc_n($dup) . ' tên đã có sẵn)' : '') . '.');
    redirect($back, $q);
}
