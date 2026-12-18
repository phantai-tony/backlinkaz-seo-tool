<?php
/** Trang của công cụ Phân tích tên miền (app/SeRanking.php): danh sách lô, một lô, cài đặt API key. */
declare(strict_types=1);

function sr_url(int $id, string $more = '', array $query = []): string
{
    return url('/domain-metrics/' . $id . $more, $query);
}

function sr_render(string $title, string $body, array $crumbs = [], string $sub = '', string $actions = ''): void
{
    render($title, $body, ['nav' => 'domainmetrics', 'tool' => 'domainmetrics', 'crumbs' => array_merge([['Tên miền', '/tools']], $crumbs), 'js' => 'domains.js', 'actions' => $actions,
        'sub' => $sub !== '' ? $sub : '<p class="sub">Số ref domain, backlink, điểm uy tín và traffic tự nhiên ước tính của một danh sách tên miền, lấy từ SE Ranking.</p>']);
}

/** Số có dấu chấm ngăn hàng nghìn, hoặc dấu gạch khi chưa có. */
function sr_num(mixed $v): string
{
    return $v === null ? '<span class="muted">—</span>' : lc_n((int) $v);
}

/** Câu về số credit còn lại theo lần hỏi tài khoản gần nhất. */
function sr_credit_line(): string
{
    $left  = sr_credits_left();
    $alive = count(sr_keys_alive());
    $used  = (int) gm_meta('sr:spent');
    return ($left !== null ? 'Các tài khoản SE Ranking còn dùng được (' . $alive . ') còn tổng cộng <b>' . lc_n($left) . '</b> credit theo lần kiểm tra gần nhất. ' : '') . 'Công cụ đã dùng khoảng <b>' . lc_n($used) . '</b> credit từ trước tới nay.';
}

/** Thông báo khi chưa có khóa hoặc API đang từ chối. */
function sr_hold_html(array $user): string
{
    $hold = sr_hold();
    if ($hold === '') {
        return '';
    }
    $st  = sr_state();
    $msg = e((string) ($st['msg'] ?? ''));
    $set = $user['is_admin'] ? ' <a href="' . e(url('/settings/seranking')) . '">Mở Cài đặt SE Ranking</a>.' : ' Quản trị viên là người xử lý ở Cài đặt SE Ranking.';
    $txt = match ($hold) {
        'nokey'  => '<b>Chưa có API key của SE Ranking.</b> Công cụ chưa lấy được dữ liệu.' . $set,
        'key', 'funds', 'access' => '<b>Không còn tài khoản SE Ranking nào dùng được</b>: ' . e(implode('; ', array_map(fn($k) => $k['label'] . ' ' . (SR_DEAD[$k['dead']] ?? $k['dead']), sr_keys()))) . '. Các lô đã dừng, kết quả đã lấy vẫn giữ nguyên. Thêm tài khoản khác hoặc nạp thêm credit rồi bấm "Dùng lại".' . $set,
        'down'   => '<b>SE Ranking đang lỗi hoặc không kết nối được</b> (' . $msg . '). Các lô nghỉ tới ' . e(gmdate('H:i', (int) ($st['until'] ?? time()) + 7 * 3600)) . ' rồi tự thử lại.',
        default  => '<b>SE Ranking báo gọi quá nhanh.</b> Các lô nghỉ tới ' . e(gmdate('H:i', (int) ($st['until'] ?? time()) + 7 * 3600)) . ' rồi tự chạy tiếp.',
    };
    return '<div class="flash warn" role="status">' . $txt . '</div>';
}

function sr_row_html(array $it, int $no): string
{
    $todo = (int) $it['todo'];
    $wait = fn(int $bit): string => $todo & $bit ? '<span class="muted">Đang lấy…</span>' : '<span class="muted">—</span>';
    $bl   = $it['backlinks'] !== null ? lc_n((int) $it['backlinks']) . ($it['dofollow'] !== null ? '<small class="cellnote">' . lc_n((int) $it['dofollow']) . ' dofollow</small>' : '') : $wait(SR_LINKS);
    $tr   = $it['traffic'] !== null ? '<b>' . lc_n((int) $it['traffic']) . '</b>' . ($it['price'] !== null && (float) $it['price'] > 0 ? '<small class="cellnote">≈ ' . lc_n((int) round((float) $it['price'])) . ' USD</small>' : '') : $wait(SR_TRAFFIC);
    $top  = (string) ($it['top_country'] ?? '') !== '' ? e((string) $it['top_country']) . '<small class="cellnote">' . lc_n((int) $it['top_traffic']) . '</small>' : '<span class="muted">—</span>';
    $note = (string) ($it['error'] ?? '') !== '' ? '<small class="cellnote badnum">Chưa lấy được: ' . e(short((string) $it['error'], 90)) . '</small>' : ((int) $it['reused'] ? '<small class="cellnote">Dùng lại kết quả đã có</small>' : '');
    return '<td class="num muted dc-no">' . $no . '</td>'
        . '<td class="gm-name"><a href="https://' . e((string) $it['domain']) . '/" target="_blank" rel="noopener noreferrer nofollow"><b>' . e((string) $it['domain']) . '</b></a>' . $note . '</td>'
        . '<td class="num">' . ($it['refdomains'] !== null ? '<b>' . lc_n((int) $it['refdomains']) . '</b>' : $wait(SR_LINKS)) . '</td><td class="num">' . $bl . '</td>'
        . '<td class="num">' . ($it['da'] !== null ? lc_n((int) $it['da']) : $wait(SR_AUTH)) . '</td><td class="num">' . $tr . '</td>'
        . '<td class="num">' . ($it['keywords'] !== null ? lc_n((int) $it['keywords']) : $wait(SR_TRAFFIC)) . '</td><td class="num">' . ($it['traffic_vn'] !== null ? lc_n((int) $it['traffic_vn']) : $wait(SR_TRAFFIC)) . '</td>'
        . '<td>' . $top . '</td>';
}

function sr_kpis_html(array $b, array $s): string
{
    $k = fn(string $label, string $value, string $sub = ' ', string $cls = ''): string => '<div><span>' . e($label) . '</span><b' . ($cls ? ' class="' . $cls . '"' : '') . '>' . $value . '</b><small>' . e($sub) . '</small></div>';
    return '<div class="kpis kpis-big">' . $k('Tên miền', lc_n($s['total']), $s['queue'] ? 'còn ' . lc_n($s['queue']) . ' tên miền đang lấy' : 'đã lấy xong')
        . $k('Có số ref domain', lc_n($s['with_links']), ' ', 'goodnum') . $k('Có số traffic', lc_n($s['with_traffic']), ' ', 'goodnum')
        . $k('Credit đã dùng cho lô', lc_n((int) $b['credits']), $s['left'] ? 'cần thêm khoảng ' . lc_n($s['left']) : ($s['reused'] ? lc_n($s['reused']) . ' tên miền dùng lại kết quả cũ' : ' '))
        . ($s['error'] ? $k('Không lấy được', lc_n($s['error']), 'lý do ghi dưới tên miền') : '') . '</div>';
}

/** Dòng giải thích giá credit, dùng ở form tạo lô. */
function sr_price_note(): string
{
    return 'Ref domain và backlink: ' . SR_COST[SR_LINKS] . ' credit mỗi tên miền. Điểm uy tín: ' . SR_COST[SR_AUTH] . ' credit. Traffic: ' . SR_COST[SR_TRAFFIC] . ' credit. '
        . 'Tên miền đã lấy trong ' . SR_FRESH_DAYS . ' ngày gần đây được dùng lại, không tốn credit.';
}


function sr_want_from_post(): int
{
    return (!empty($_POST['want_links']) ? SR_LINKS : 0) | (!empty($_POST['want_traffic']) ? SR_TRAFFIC : 0) | (!empty($_POST['want_auth']) ? SR_AUTH : 0);
}

/* ---------- Danh sách lô ---------- */

function page_sr_list(): void
{
    $user  = require_login();
    $per   = 30;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $total = (int) val('SELECT COUNT(*) FROM sr_batches WHERE user_id = ?', [$user['id']]);
    $list  = rows('SELECT * FROM sr_batches WHERE user_id = ? ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$user['id']]);
    $h     = sr_hold_html($user);
    $h    .= '<p class="hint lc-intro">Dán danh sách tên miền của đối thủ hoặc của các website định mua link. Công cụ hỏi Data API của SE Ranking và trả bảng: <b>số ref domain</b>, <b>backlink</b>, <b>điểm uy tín tên miền</b>, '
        . '<b>traffic tự nhiên ước tính mỗi tháng</b> (toàn cầu và riêng Việt Nam) và <b>số từ khóa</b>. Số liệu là của SE Ranking nên khác với Ahrefs; traffic là con số ước tính.</p>';
    $h .= '<section class="panel" id="new"><h2>Tạo lô phân tích</h2><form method="post" action="' . e(url('/domain-metrics')) . '">' . csrf_field()
        . '<label>Danh sách tên miền, mỗi dòng một tên miền (tối đa ' . lc_n(SR_MAX_DOMAINS) . ')<textarea name="domains" rows="9" required spellcheck="false" placeholder="doithu.com&#10;https://www.website-khac.vn/&#10;baochi.com.vn"></textarea>'
        . '<span class="hint">Nhận cả URL; tên miền trùng tự bỏ. Tên miền con (blog.tenmien.com) được gộp về tên miền gốc.</span></label>'
        . '<div class="lc-grid"><label>Tên lô<input name="name" maxlength="150" placeholder="Có thể để trống"></label><label>Ghi chú<input name="note" maxlength="300" placeholder="Có thể để trống"></label></div>'
        . '<label class="chk"><input type="checkbox" name="want_links" value="1" checked> Ref domain và backlink (' . SR_COST[SR_LINKS] . ' credit mỗi tên miền)</label>'
        . '<label class="chk"><input type="checkbox" name="want_traffic" value="1" checked> Traffic tự nhiên và số từ khóa (' . SR_COST[SR_TRAFFIC] . ' credit mỗi tên miền)</label>'
        . '<label class="chk"><input type="checkbox" name="want_auth" value="1" checked> Điểm uy tín tên miền (' . SR_COST[SR_AUTH] . ' credit mỗi tên miền)</label>'
        . '<p class="hint">' . sr_credit_line() . ' Một lô không được vượt ' . lc_n(sr_max_credits()) . ' credit. Tên miền đã lấy trong ' . SR_FRESH_DAYS . ' ngày gần đây được dùng lại, không tốn credit.</p>'
        . '<p class="lc-actions"><button class="btn"' . (sr_enabled() ? '' : ' disabled') . '>Tạo lô và bắt đầu lấy</button></p></form></section>';
    $h .= '<form method="post" action="' . e(url('/domain-metrics/delete')) . '" data-dc-bulk>' . csrf_field()
        . '<section class="panel flush"><div class="panelhead pad"><h2>Các lô đã tạo <span class="muted">(' . lc_n($total) . ')</span></h2></div>'
        . ($list ? '<div class="bulkbar lc-bulkbar"><span class="lc-idle hint">Tick ô đầu dòng để xóa nhiều lô cùng lúc.</span><span class="lc-on">Đã chọn <b data-dc-picked>0</b> lô.</span>'
            . '<button class="btn quiet lc-danger" type="submit" data-dc-need disabled data-lc-confirm="Xóa các lô đã chọn cùng toàn bộ kết quả? Không hoàn tác được. Credit đã dùng không được trả lại.">Xóa lô đã chọn</button></div>' : '')
        . '<table class="lc-table lc-list"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả lô trên trang này"></th><th>Ngày tạo</th><th>Lô</th><th class="num">Số tên miền</th><th class="num">Có ref domain</th><th class="num">Có traffic</th><th class="num">Credit đã dùng</th><th>Tình trạng</th><th><span class="sr-only">Xóa</span></th></tr></thead><tbody>';
    foreach ($list as $b) {
        $s  = sr_stats((int) $b['id']);
        $st = $s['queue'] ? lc_badge('Đang lấy ' . lc_n($s['total'] - $s['queue']) . '/' . lc_n($s['total']), 'warning') : ($s['error'] ? lc_badge('Xong, ' . lc_n($s['error']) . ' chưa lấy được', 'warning') : lc_badge('Xong', 'good'));
        $h .= '<tr data-dc-row="' . (int) $b['id'] . '"><td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $b['id'] . '" aria-label="Chọn lô ' . e($b['name']) . '"></td><td class="nowrap">' . e(lc_dt($b['created_at'], 'd/m/Y')) . '</td><td class="lc-name"><a href="' . e(sr_url((int) $b['id'])) . '"><b>' . e($b['name']) . '</b></a>' . ($b['note'] ? '<small class="cellnote">' . e($b['note']) . '</small>' : '') . '</td>'
            . '<td class="num">' . lc_n($s['total']) . '</td><td class="num">' . lc_n($s['with_links']) . '</td><td class="num">' . lc_n($s['with_traffic']) . '</td><td class="num">' . lc_n((int) $b['credits']) . '</td><td class="nowrap">' . $st . '</td>'
            . '<td class="nowrap"><button class="textbtn danger" type="submit" name="one" value="' . (int) $b['id'] . '" data-lc-confirm="Xóa lô “' . e($b['name']) . '” (' . lc_n($s['total']) . ' tên miền) cùng toàn bộ kết quả? Không hoàn tác được.">Xóa</button></td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="9" class="muted">Chưa có lô nào. Dán danh sách tên miền ở ô phía trên để bắt đầu.</td></tr>';
    }
    $h .= '</tbody></table></section></form>' . lc_pager($total, $page, $per, fn(int $p) => url('/domain-metrics', $p > 1 ? ['p' => $p] : []));
    sr_render('Phân tích tên miền', $h, [], '', $user['is_admin'] ? '<a class="btn quiet" href="' . e(url('/settings/seranking')) . '">Cài đặt SE Ranking</a>' : '');
}

/** Kiểm tra một danh sách mới trước khi thêm: trả về câu báo lỗi, hoặc chuỗi rỗng khi được phép. */
function sr_guard(array $domains, int $want, int $already = 0): string
{
    if (!sr_enabled()) {
        return 'Chưa có API key của SE Ranking. Quản trị viên dán khóa ở Cài đặt SE Ranking.';
    }
    if (!$want) {
        return 'Hãy chọn ít nhất một loại dữ liệu cần lấy.';
    }
    if (!$domains) {
        return 'Chưa có tên miền hợp lệ nào. Mỗi dòng cần là một tên miền hoặc URL, ví dụ tenmien.com.';
    }
    $cost = 0;
    foreach ($domains as $d) {
        $cost += sr_cost($want & ~sr_cached($d)[0]);
    }
    if ($already + $cost > sr_max_credits()) {
        return 'Danh sách này cần khoảng ' . lc_n($cost) . ' credit' . ($already ? ' (lô đã dùng ' . lc_n($already) . ')' : '') . ', vượt mức ' . lc_n(sr_max_credits()) . ' credit cho một lô. Hãy bớt tên miền, bỏ chọn Traffic, hoặc nhờ quản trị viên nâng mức này ở Cài đặt SE Ranking.';
    }
    $left = sr_credits_left();
    if ($left !== null && $cost > $left) {
        return 'Danh sách này cần khoảng ' . lc_n($cost) . ' credit, nhưng SE Ranking báo chỉ còn ' . lc_n($left) . ' credit. Hãy bớt tên miền hoặc bỏ chọn Traffic.';
    }
    return '';
}

function do_sr_create(): never
{
    $user            = require_login();
    [$domains, $bad] = sr_parse((string) ($_POST['domains'] ?? ''));
    $want            = sr_want_from_post();
    sr_account_refresh(300);
    $over            = max(0, count($domains) - SR_MAX_DOMAINS);
    $domains         = array_slice($domains, 0, SR_MAX_DOMAINS);
    if (($err = sr_guard($domains, $want)) !== '') {
        flash($err, 'err');
        redirect('/domain-metrics');
    }
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: 'Phân tích ' . lc_dt(now());
    db()->beginTransaction();
    q('INSERT INTO sr_batches (user_id, name, note, want, created_at) VALUES (?,?,?,?,?)', [$user['id'], $name, mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, $want, now()]);
    $id         = (int) db()->lastInsertId();
    [$n, $cost] = sr_add($id, $domains, $want);
    db()->commit();
    flash('Đã tạo lô với ' . lc_n($n) . ' tên miền' . ($bad ? ', bỏ ' . $bad . ' mục không phải tên miền' : '') . ($over ? ', bỏ ' . $over . ' tên miền vượt giới hạn ' . lc_n(SR_MAX_DOMAINS) : '') . '. Ước tính tốn ' . lc_n($cost) . ' credit.');
    redirect('/domain-metrics/' . $id);
}

/* ---------- Trang một lô ---------- */

function sr_label(array $s): string
{
    return 'Đang lấy ' . lc_n($s['total'] - $s['queue']) . '/' . lc_n($s['total']) . ' tên miền…';
}

function page_sr_batch(int $id): void
{
    $user  = require_login();
    $b     = sr_batch($id);
    $s     = sr_stats($id);
    [$sort, $dir] = sr_sort_from($_GET['sort'] ?? '', $_GET['dir'] ?? '');
    $per   = 200;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $items = rows('SELECT * FROM sr_items WHERE batch_id = ? ORDER BY ' . sr_order($sort, $dir) . " LIMIT $per OFFSET " . (($page - 1) * $per), [$id]);
    // Chiều chỉ ghi lên URL khi khác chiều mặc định của cột, để đường dẫn ngắn và bản lưu cũ (?sort=traffic) vẫn đúng
    $sortq = fn(string $k, string $d): array => ['sort' => $k, 'dir' => $d !== ($k !== '' ? SR_SORTS[$k][1] : 'asc') ? $d : ''];
    $link  = fn(array $over = []): string => sr_url($id, '', array_filter(array_merge($sortq($sort, $dir), $over), fn($x) => $x !== '' && $x !== null));

    $h = sr_hold_html($user);
    if ($s['queue'] && sr_hold() === '') {
        $h .= '<div class="panel scan" data-dc-run="' . e(sr_url($id, '/tick')) . '" data-csrf="' . e(csrf_token()) . '" data-dc-idle="Lô vẫn được lấy nền mỗi phút. Tải lại trang sau ít phút để xem kết quả mới."><div class="scanhead"><b data-dc-text>' . e(sr_label($s)) . '</b></div>'
            . '<div class="bar"><span data-dc-fill style="width:' . e(number_format($s['total'] ? 100 * ($s['total'] - $s['queue']) / $s['total'] : 0, 1, '.', '')) . '%"></span></div>'
            . '<p class="hint">Ref domain và điểm uy tín lấy theo nhóm 100 tên miền. Traffic lấy từng tên miền, khoảng một tên miền mỗi giây. Đóng trang thì công cụ vẫn chạy nền mỗi phút.</p><p class="flash warn" data-dc-error hidden></p></div>';
    }
    $h .= '<div data-dc-kpis>' . sr_kpis_html($b, $s) . '</div>';
    // Mỗi tiêu đề cột là một nút xếp có biểu tượng hai mũi tên: bấm cột đang xếp thì đổi chiều, bấm cột khác thì xếp theo chiều mặc định của cột đó
    $th  = function (string $key, string $label, bool $num = false, string $title = '') use ($sort, $dir, $link, $sortq): string {
        $on   = $key === $sort;
        $next = $on ? ($dir === 'asc' ? 'desc' : 'asc') : ($key !== '' ? SR_SORTS[$key][1] : 'asc');
        return '<th' . ($num ? ' class="num"' : '') . ($on ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>'
            . sort_button($label, $link(array_merge($sortq($key, $next), ['p' => null])), $on ? $dir : '', sort_say($key === '' ? 'thứ tự nhập' : $label, $on, $dir, $next), $title) . '</th>';
    };
    $h .= '<p class="hint sr-sorthint">Bấm nút ở tiêu đề cột để sắp xếp, bấm lần nữa để đổi chiều tăng hoặc giảm. Nút đang dùng có màu xanh, mũi tên đậm chỉ chiều xếp. Bấm # để về thứ tự nhập. Tệp xuất theo đúng thứ tự đang xem.</p>';
    $h .= '<section class="panel flush gm-tablewrap"><table class="lc-table sr-table"><thead><tr>' . $th('', '#', true, 'Thứ tự nhập') . $th('name', 'Tên miền') . $th('rd', 'Ref domain', true) . $th('bl', 'Backlink', true)
        . $th('da', 'Điểm uy tín', true, 'Chỉ số domain_inlink_rank của SE Ranking') . $th('traffic', 'Traffic / tháng', true) . $th('kw', 'Từ khóa', true)
        . $th('vn', 'Traffic VN', true, 'Traffic tự nhiên ước tính từ Google Việt Nam') . $th('country', 'Nước chính') . '</tr></thead><tbody>';
    foreach ($items as $i => $it) {
        $no = ($page - 1) * $per + $i + 1;
        $h .= '<tr data-dc-row="' . (int) $it['id'] . '" data-no="' . $no . '">' . sr_row_html($it, $no) . '</tr>';
    }
    if (!$items) {
        $h .= '<tr><td colspan="9" class="muted">Lô chưa có tên miền nào.</td></tr>';
    }
    $h .= '</tbody></table></section>' . lc_pager($s['total'], $page, $per, fn(int $pg) => $link(['p' => $pg > 1 ? (string) $pg : null]));

    $want = (int) $b['want'];
    $h   .= '<div class="cols lc-manage"><details class="panel lc-add"><summary><b>Thêm tên miền vào lô này</b></summary><form method="post" action="' . e(sr_url($id, '/add')) . '">' . csrf_field()
        . '<label>Mỗi dòng một tên miền (tên miền đã có trong lô tự bỏ)<textarea name="domains" rows="6" required spellcheck="false"></textarea></label><p class="hint">' . e(sr_price_note()) . '</p><p class="lc-actions"><button class="btn">Thêm và lấy</button></p></form></details>'
        . '<section class="panel"><h2>Thông tin lô</h2><ul class="gm-facts"><li>Dữ liệu lấy: ' . e(implode(', ', array_filter([$want & SR_LINKS ? 'ref domain và backlink' : '', $want & SR_TRAFFIC ? 'traffic và từ khóa' : '', $want & SR_AUTH ? 'điểm uy tín' : '']))) . '</li>'
        . '<li>Credit đã dùng: ' . lc_n((int) $b['credits']) . '</li>' . ($b['note'] ? '<li>Ghi chú: ' . e((string) $b['note']) . '</li>' : '') . '</ul>'
        . ($s['error'] ? '<form method="post" action="' . e(sr_url($id, '/retry')) . '">' . csrf_field() . '<button class="btn quiet">Lấy lại ' . lc_n($s['error']) . ' tên miền chưa lấy được</button></form>' : '') . '</section></div>';
    $h .= '<section class="panel foot"><span class="hint">Nguồn: Data API của SE Ranking, dữ liệu làm mới mỗi tháng. Traffic là ước tính từ thứ hạng từ khóa, không phải số đo thật. Kết quả dùng nội bộ và làm báo cáo cho khách; không bán lại hay phát tán hàng loạt.</span>'
        . '<form method="post" action="' . e(sr_url($id, '/delete')) . '" data-confirm="Xóa lô “' . e($b['name']) . '” cùng toàn bộ kết quả?">' . csrf_field() . '<button class="textbtn danger">Xóa lô</button></form></section>';

    $sub     = '<p class="sub">' . implode(' · ', array_filter(['Tạo ' . e(lc_dt($b['created_at'])), $s['last'] ? 'Lấy gần nhất ' . e(lc_dt((string) $s['last'])) : ''])) . '</p>';
    $actions = '<a class="btn quiet" href="' . e(sr_url($id, '/export', array_filter(['fmt' => 'xlsx'] + $sortq($sort, $dir)))) . '">Xuất Excel</a><a class="btn quiet" href="' . e(sr_url($id, '/export', array_filter(['fmt' => 'csv'] + $sortq($sort, $dir)))) . '">Xuất CSV</a>';
    sr_render((string) $b['name'], $h, [['Phân tích tên miền', '/domain-metrics']], $sub, $actions);
}

function do_sr_tick(int $id): never
{
    $b = sr_batch($id);
    session_release();
    @set_time_limit(120);
    header('Content-Type: application/json; charset=utf-8');
    $out     = ['processed' => 0, 'rows' => []];
    $touched = [];
    $end     = microtime(true) + 8;
    $state   = '';
    while (microtime(true) < $end) {
        $state = sr_step($id, $touched);
        if ($state !== 'did') {
            break;
        }
        $out['processed']++;
    }
    $touched = array_slice(array_unique(array_map('intval', $touched)), 0, 300);
    if ($touched) {
        foreach (rows('SELECT * FROM sr_items WHERE batch_id = ? AND id IN (' . implode(',', $touched) . ')', [$id]) as $it) {
            $out['rows'][(int) $it['id']] = sr_row_html($it, 0);
        }
    }
    // Dòng vừa được lượt chạy nền (cron) lấy xong trong 20 giây qua cũng được vẽ lại
    foreach (rows('SELECT * FROM sr_items WHERE batch_id = ? AND fetched_at >= ? ORDER BY id LIMIT 300', [$id, gmdate('Y-m-d H:i:s', time() - 20)]) as $it) {
        $out['rows'][(int) $it['id']] ??= sr_row_html($it, 0);
    }
    $s              = sr_stats($id);
    $b              = row('SELECT * FROM sr_batches WHERE id = ?', [$id]) ?? $b;
    $out['pending'] = $state === 'hold' ? 0 : $s['queue']; // đang phải dừng: cho trang tải lại để hiện thông báo
    $out['label']   = sr_label($s);
    $out['pct']     = $s['total'] ? round(100 * ($s['total'] - $s['queue']) / $s['total'], 1) : 100;
    $out['kpis']    = sr_kpis_html($b, $s);
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

function do_sr_add(int $id): never
{
    $b               = sr_batch($id);
    [$domains, $bad] = sr_parse((string) ($_POST['domains'] ?? ''));
    $have            = array_flip(array_column(rows('SELECT domain FROM sr_items WHERE batch_id = ?', [$id]), 'domain'));
    $domains         = array_values(array_filter($domains, fn($d) => !isset($have[$d])));
    $room            = SR_MAX_DOMAINS - count($have);
    $domains         = array_slice($domains, 0, max(0, $room));
    sr_account_refresh(300);
    if (!$domains) {
        flash($room <= 0 ? 'Lô đã đủ ' . lc_n(SR_MAX_DOMAINS) . ' tên miền.' : 'Không có tên miền mới nào để thêm.', 'err');
        redirect('/domain-metrics/' . $id);
    }
    if (($err = sr_guard($domains, (int) $b['want'], (int) $b['credits'])) !== '') {
        flash($err, 'err');
        redirect('/domain-metrics/' . $id);
    }
    [$n, $cost] = sr_add($id, $domains, (int) $b['want']);
    flash('Đã thêm ' . lc_n($n) . ' tên miền' . ($bad ? ', bỏ ' . $bad . ' mục không phải tên miền' : '') . '. Ước tính tốn ' . lc_n($cost) . ' credit.');
    redirect('/domain-metrics/' . $id);
}

/** Lấy lại các phần chưa lấy được (dòng có ghi lỗi): chỉ hỏi lại đúng phần còn thiếu. */
function do_sr_retry(int $id): never
{
    $b = sr_batch($id);
    $n = 0;
    foreach (rows('SELECT * FROM sr_items WHERE batch_id = ? AND todo = 0 AND error IS NOT NULL', [$id]) as $it) {
        $miss = ((int) $b['want'] & SR_LINKS && $it['refdomains'] === null ? SR_LINKS : 0) | ((int) $b['want'] & SR_AUTH && $it['da'] === null ? SR_AUTH : 0) | ((int) $b['want'] & SR_TRAFFIC && $it['traffic'] === null ? SR_TRAFFIC : 0);
        q('UPDATE sr_items SET todo = ?, tries = 0, next_at = NULL, error = NULL WHERE id = ?', [$miss, (int) $it['id']]);
        $n += $miss ? 1 : 0;
    }
    flash($n ? 'Đang lấy lại ' . lc_n($n) . ' tên miền.' : 'Không còn tên miền nào cần lấy lại.');
    redirect('/domain-metrics/' . $id);
}

/** Xóa lô từ danh sách: một lô (nút Xóa trên dòng) hoặc các lô đã tick. Chỉ xóa lô của chính tài khoản. */
function do_sr_delete_many(): never
{
    $user = require_login();
    $ids  = isset($_POST['one']) && ctype_digit((string) $_POST['one']) ? [(int) $_POST['one']]
        : array_values(array_unique(array_map('intval', array_filter((array) ($_POST['ids'] ?? []), fn($x) => is_string($x) && ctype_digit($x)))));
    $own  = $ids ? array_column(rows('SELECT id, name FROM sr_batches WHERE user_id = ? AND id IN (' . implode(',', array_slice($ids, 0, 500)) . ')', [$user['id']]), 'name', 'id') : [];
    if (!$own) {
        flash('Chưa chọn lô nào để xóa.', 'err');
        redirect('/domain-metrics');
    }
    db()->beginTransaction();
    foreach (array_keys($own) as $id) {
        q('DELETE FROM sr_items WHERE batch_id = ?', [$id]);
        q('DELETE FROM sr_batches WHERE id = ?', [$id]);
    }
    db()->commit();
    flash((count($own) === 1 ? 'Đã xóa lô “' . reset($own) . '”.' : 'Đã xóa ' . lc_n(count($own)) . ' lô.') . ' Kết quả của từng tên miền vẫn được giữ ' . SR_FRESH_DAYS . ' ngày để dùng lại.');
    redirect('/domain-metrics');
}

function do_sr_delete(int $id): never
{
    $b = sr_batch($id);
    q('DELETE FROM sr_items WHERE batch_id = ?', [$id]);
    q('DELETE FROM sr_batches WHERE id = ?', [$id]);
    flash('Đã xóa lô “' . $b['name'] . '”. Kết quả của từng tên miền vẫn được giữ ' . SR_FRESH_DAYS . ' ngày để dùng lại.');
    redirect('/domain-metrics');
}

function do_sr_export(int $id): never
{
    sr_batch($id);
    [$sort, $dir] = sr_sort_from($_GET['sort'] ?? '', $_GET['dir'] ?? '');
    $rows = sr_export_rows(rows('SELECT * FROM sr_items WHERE batch_id = ? ORDER BY ' . sr_order($sort, $dir), [$id]));
    rd_send_rows($rows, 'phan-tich-ten-mien-' . $id . '-' . gmdate('Ymd-Hi', time() + 7 * 3600), (string) ($_GET['fmt'] ?? ''), [6, 34, 13, 14, 16, 12, 18, 12, 16, 16, 22, 16, 12, 40]);
}

/* ---------- Cài đặt (quản trị viên) ---------- */

const SR_DEAD = ['funds' => 'hết credit', 'key' => 'khóa sai hoặc đã bị xóa', 'access' => 'chưa có quyền Data API'];

function page_sr_settings(): void
{
    $user = require_login();
    if (!$user['is_admin']) {
        render('Cài đặt SE Ranking', '<section class="panel empty"><h2>Chỉ quản trị viên xem được trang này</h2></section>', ['nav' => 'settings']);
        return;
    }
    $keys   = sr_keys();
    $active = sr_active();
    $h      = cron_note() . sr_hold_html($user);
    $h     .= '<section class="panel"><div class="panelhead"><h2>Tài khoản SE Ranking</h2><span class="hint">' . count($keys) . ' tài khoản · ' . count(sr_keys_alive()) . ' còn dùng được</span></div>'
        . '<p class="hint">Công cụ dùng tài khoản đầu tiên còn dùng được. Khi tài khoản đó hết credit, sai khóa hay không có quyền Data API, công cụ tự chuyển sang tài khoản kế tiếp và chạy tiếp, không cần bấm gì. Mỗi ngày công cụ hỏi lại số dư (không tốn credit) của tài khoản đã hết credit; khi có credit trở lại thì dùng lại tài khoản đó.</p>';
    if ($keys) {
        $h .= '<table class="pj-table sr-keys"><thead><tr><th>#</th><th>Tài khoản</th><th>Tình trạng</th><th class="num">Credit còn</th><th class="num">Công cụ đã dùng</th><th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
        foreach ($keys as $i => $k) {
            $id   = (string) $k['id'];
            $info = sr_account_info($id);
            $left = sr_credits_left_key($id);
            $st   = (string) ($k['dead'] ?? '') !== '' ? lc_badge(ucfirst(SR_DEAD[$k['dead']] ?? $k['dead']), 'critical') . '<small class="cellnote">' . e(short((string) $k['dead_msg'], 120)) . ' · ' . e(lc_dt((string) $k['dead_at'])) . '</small>'
                : ($active && $active['id'] === $id ? lc_badge('Đang dùng', 'good') : lc_badge('Dự phòng', 'info'));
            $form = fn(string $act, string $label, string $cls, string $confirm = '') => '<form method="post" action="' . e(url('/settings/seranking')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="action" value="' . $act . '"><input type="hidden" name="id" value="' . e($id) . '"><button class="' . $cls . '"' . ($confirm !== '' ? ' data-pj-confirm="' . e($confirm) . '"' : '') . '>' . e($label) . '</button></form>';
            $h   .= '<tr><td>' . ($i + 1) . '</td><td><b>' . e($k['label']) . '</b><small class="cellnote">' . e(sr_key_mask($k)) . ' · thêm ' . e(lc_dt((string) ($k['added_at'] ?? ''), 'd/m/Y')) . '</small></td><td>' . $st . '</td>'
                . '<td class="num">' . ($left === null ? '<span class="muted">Chưa kiểm tra</span>' : lc_n($left)) . ($info ? '<small class="cellnote">' . e(lc_dt((string) $info['at'])) . '</small>' : '') . '</td><td class="num">' . lc_n((int) ($k['spent'] ?? 0)) . '</td>'
                . '<td class="nowrap">' . $form('check', 'Kiểm tra', 'textbtn') . ' · ' . ((string) ($k['dead'] ?? '') !== '' ? $form('revive', 'Dùng lại', 'textbtn') . ' · ' : '')
                . ($i > 0 ? $form('up', 'Lên trên', 'textbtn') . ' · ' : '') . $form('delete', 'Xóa', 'textbtn danger', 'Xóa tài khoản ' . $k['label'] . ' khỏi công cụ?') . '</td></tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<p class="muted">Chưa có tài khoản nào.</p>';
    }
    $h .= '<form method="post" action="' . e(url('/settings/seranking')) . '" class="pj-gap">' . csrf_field() . '<input type="hidden" name="action" value="add"><div class="pj-grid3"><label>Tên gợi nhớ<input name="label" maxlength="60" placeholder="Ví dụ: trial mail 2"></label>'
        . '<label>API key (Data API)<input type="password" name="sr_key" required autocomplete="new-password" placeholder="Dán Data API key"></label></div><p class="hint">Lấy khóa trong tài khoản SE Ranking, mục API, loại <b>Data API</b>. Khóa được mã hóa khi lưu và không hiển thị lại; đừng gửi khóa qua chat hay email.</p><p class="lc-actions"><button class="btn">Thêm tài khoản</button></p></form></section>';
    $h .= '<section class="panel"><h2>Giới hạn</h2><form method="post" action="' . e(url('/settings/seranking')) . '">' . csrf_field() . '<input type="hidden" name="action" value="save">'
        . '<label>Số credit tối đa cho một lô<input type="number" name="sr_max_credits" min="100" max="5000000" value="' . sr_max_credits() . '"><span class="hint">Chặn việc dán nhầm một danh sách quá dài. ' . e(sr_price_note()) . '</span></label>'
        . '<p class="lc-actions"><button class="btn quiet">Lưu</button></p></form><p>' . sr_credit_line() . '</p>';
    if (in_array(sr_hold(), ['rate', 'down'], true) || sr_state()) {
        $h .= '<form method="post" action="' . e(url('/settings/seranking')) . '">' . csrf_field() . '<input type="hidden" name="action" value="resume"><p class="lc-actions"><button class="btn quiet">Cho các lô chạy tiếp</button></p></form>';
    }
    $h .= '</section>';
    $h .= '<section class="panel"><h2>Cách dùng tiết kiệm credit</h2><ul class="gm-facts"><li>' . e(sr_price_note()) . '</li><li>100.000 credit lấy đủ ba loại dữ liệu cho khoảng ' . lc_n(intdiv(100000, sr_cost(SR_LINKS | SR_TRAFFIC | SR_AUTH))) . ' tên miền, hoặc riêng ref domain cho ' . lc_n(intdiv(100000, SR_COST[SR_LINKS])) . ' tên miền.</li>'
        . '<li>Nên lấy ref domain và điểm uy tín cho cả danh sách trước, rồi chỉ lấy traffic cho những tên miền đáng xem.</li><li>Kết quả đã lấy nằm lại trong công cụ sau khi tài khoản dùng thử hết hạn.</li></ul></section>';
    render('Cài đặt SE Ranking', $h, ['nav' => 'settings', 'crumbs' => [['Cài đặt', '/settings']], 'js' => 'domains.js',
        'sub' => '<p class="sub">Các tài khoản SE Ranking (tự đổi khi hết credit) và mức dùng credit của Phân tích tên miền, Đối thủ trong Dự án SEO.</p>', 'actions' => '<a class="btn quiet" href="' . e(url('/domain-metrics')) . '">Mở Phân tích tên miền</a>']);
}

function do_sr_settings(): never
{
    $user = require_login();
    if (!$user['is_admin']) {
        http_response_code(403);
        exit('Chỉ quản trị viên được đổi cài đặt.');
    }
    $action = (string) ($_POST['action'] ?? 'save');
    $id     = (string) ($_POST['id'] ?? '');
    $known  = $id !== '' && in_array($id, array_column(sr_keys(), 'id'), true);
    $okRes  = fn(array $r) => $r['status'] >= 200 && $r['status'] < 300;
    if ($action === 'add') {
        $plain = trim((string) ($_POST['sr_key'] ?? ''));
        if ($plain === '') {
            flash('Cần dán API key.', 'err');
            redirect('/settings/seranking');
        }
        foreach (sr_keys() as $k) {
            if (secret_open((string) $k['box']) === $plain) {
                flash('Khóa này đã có trong danh sách (' . $k['label'] . ').', 'err');
                redirect('/settings/seranking');
            }
        }
        $keys   = sr_keys();
        $nid    = 'k' . bin2hex(random_bytes(4));
        $label  = short(trim((string) ($_POST['label'] ?? '')), 60) ?: 'Tài khoản ' . (count($keys) + 1);
        $keys[] = ['id' => $nid, 'label' => $label, 'box' => secret_box($plain), 'dead' => '', 'dead_msg' => '', 'dead_at' => null, 'spent' => 0, 'added_at' => now()];
        sr_keys_save($keys);
        $res = sr_with_key($nid, fn() => sr_account());
        if (!$okRes($res) && in_array(sr_classify($res), ['key', 'access', 'funds'], true)) {
            sr_key_update($nid, ['dead' => sr_classify($res), 'dead_msg' => 'HTTP ' . $res['status'] . ' ' . sr_err_text($res), 'dead_at' => now()]);
        }
        $left = sr_credits_left_key($nid);
        flash($okRes($res) ? 'Đã thêm ' . $label . '. SE Ranking nhận khóa' . ($left !== null ? ', còn ' . lc_n($left) . ' credit' : '') . '.' : 'Đã thêm ' . $label . ', nhưng SE Ranking trả HTTP ' . $res['status'] . (sr_err_text($res) !== '' ? ': ' . sr_err_text($res) : '') . '. Kiểm tra lại khóa (loại Data API).', $okRes($res) ? 'ok' : 'err');
    } elseif ($action === 'save') {
        setting_save('sr_max_credits', (string) max(100, min(5_000_000, (int) ($_POST['sr_max_credits'] ?? 30000))));
        flash('Đã lưu cài đặt.');
    } elseif ($known && $action === 'check') {
        $res  = sr_with_key($id, fn() => sr_account());
        $left = sr_credits_left_key($id);
        if ($okRes($res) && ($left === null || $left > 0)) {
            sr_key_update($id, ['dead' => '', 'dead_msg' => '', 'dead_at' => null]);
        } elseif (!$okRes($res) && in_array(sr_classify($res), ['key', 'access', 'funds'], true)) {
            sr_key_update($id, ['dead' => sr_classify($res), 'dead_msg' => 'HTTP ' . $res['status'] . ' ' . sr_err_text($res), 'dead_at' => now()]);
        }
        flash($okRes($res) ? 'SE Ranking nhận khóa.' . ($left !== null ? ' Còn ' . lc_n($left) . ' credit.' : '') : 'SE Ranking trả HTTP ' . $res['status'] . (sr_err_text($res) !== '' ? ': ' . sr_err_text($res) : '') . '.', $okRes($res) ? 'ok' : 'err');
    } elseif ($known && $action === 'revive') {
        sr_key_update($id, ['dead' => '', 'dead_msg' => '', 'dead_at' => null]);
        flash('Đã cho dùng lại tài khoản này. Nếu SE Ranking vẫn từ chối, công cụ chuyển sang tài khoản kế tiếp.');
    } elseif ($known && $action === 'up') {
        $keys = sr_keys();
        $i    = array_search($id, array_column($keys, 'id'), true);
        if ($i > 0) {
            [$keys[$i - 1], $keys[$i]] = [$keys[$i], $keys[$i - 1]];
            sr_keys_save($keys);
        }
    } elseif ($known && $action === 'delete') {
        sr_keys_save(array_filter(sr_keys(), fn($k) => $k['id'] !== $id));
        gm_meta_set('sr:account:' . $id, null);
        flash('Đã xóa tài khoản khỏi công cụ.');
    } elseif ($action === 'resume') {
        sr_state_set(null);
        gm_meta_set('sr:rate_hits', null);
        gm_meta_set('sr:fail_hits', null);
        flash('Các lô sẽ chạy tiếp.');
    }
    redirect('/settings/seranking');
}
