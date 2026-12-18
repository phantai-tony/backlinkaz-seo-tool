<?php
/**
 * Check link & index (một mục từ v0.29.0; trước là Check index và Check link): danh sách lô, tạo lô, trang một lô, cài đặt Serper, báo cáo gửi khách.
 * Phần xử lý nằm ở app/LinkCheck.php. Mọi giá trị lấy từ link, trang web hay người dùng đều đi qua e().
 */
declare(strict_types=1);


function lc_badge(string $label, string $kind): string
{
    return '<span class="badge ' . e($kind) . '">' . e($label) . '</span>';
}

function lc_vbadge(string $verdict): string
{
    [$label, $kind] = LC_VERDICTS[$verdict] ?? [$verdict, 'muted'];
    return lc_badge($label, $kind);
}

/** Đường dẫn của một lô; $more là phần sau, vd. '/tick'. */
function lc_url(int $id, string $more = '', array $query = []): string
{
    return url('/batches/' . $id . $more, $query);
}

/** Trang danh sách lô. Từ v0.29.0 Check index và Check link là một mục; tham số chỉ còn để các chỗ gọi cũ không lỗi. */
function lc_home(string $kind = ''): string
{
    return '/link-check';
}

/** Người dùng được dùng chức năng này, hoặc trang báo không có quyền. */
function lc_require(): array
{
    $u = require_login();
    if (!lc_allowed($u)) {
        http_response_code(403);
        render('Check link & index', '<section class="panel empty"><h2>Tài khoản chưa được dùng chức năng này</h2><p>Check link &amp; index dùng credit Serper của hệ thống. Quản trị viên bật cho mọi tài khoản ở trang Cài đặt Serper.</p></section>', ['nav' => 'linkcheck']);
        exit;
    }
    return $u;
}

/** Link rút gọn để hiển thị (bỏ http://, https://), mở tab mới. */
function lc_link_html(string $url): string
{
    $href = preg_match('#^https?://#i', $url) ? $url : 'http://' . $url;
    return '<a class="lc-url" href="' . e($href) . '" target="_blank" rel="noopener noreferrer nofollow" title="' . e($url) . '">' . e(preg_replace('#^https?://#i', '', $url)) . '</a>';
}

/** Ô "Mã trạng thái": mã đầu tiên + ý nghĩa, rồi từng bước chuyển hướng tới đích. */
function lc_status_cell(array $l): string
{
    if ($l['first_code'] === null) {
        return '<span class="muted">' . ($l['verdict'] === 'pending' ? 'Đang chờ' : '—') . '</span>';
    }
    $chain = json_decode((string) ($l['chain'] ?? ''), true) ?: [[(int) $l['first_code'], (string) $l['url']]];
    $h     = '';
    foreach ($chain as $i => $hop) {
        $code          = (int) $hop[0];
        [$label, $cls] = lc_status_label($code, (string) ($hop[2] ?? ''));
        $tag           = '<span class="badge ' . $cls . ' lc-code">' . ($code ?: 'Lỗi') . '</span> <small class="lc-code-txt">' . e($label) . '</small>';
        $h            .= $i === 0 ? '<div class="lc-hop">' . $tag . '</div>' : '<div class="lc-hop lc-hop-next">→ ' . lc_link_html((string) $hop[1]) . '<br>' . $tag . '</div>';
    }
    return $h;
}

/**
 * Ô "Kết quả": nhãn là một menu chọn để sửa tay (tự kiểm tra bằng site: thấy khác công cụ).
 * Link đã sửa tay có thêm dấu "sửa tay" (rê chuột xem ai sửa, công cụ đã báo gì).
 */
function lc_verdict_cell(array $l): string
{
    $v = (string) $l['verdict'];
    if (!in_array($v, LC_MANUAL_VERDICTS, true)) {
        return lc_vbadge($v); // đang chờ / lỗi kiểm tra: chưa sửa tay được
    }
    $opts = '';
    foreach (LC_MANUAL_VERDICTS as $k) {
        $opts .= '<option value="' . $k . '"' . ($k === $v ? ' selected' : '') . '>' . e(LC_VERDICTS[$k][0]) . '</option>';
    }
    $manual = !empty($l['manual']);
    if ($manual) {
        $opts .= '<option value="auto">↺ Theo công cụ' . ($l['auto_verdict'] ? ' (' . e(LC_VERDICTS[$l['auto_verdict']][0] ?? $l['auto_verdict']) . ')' : '') . '</option>';
    }
    $h = '<select class="lc-vsel badge ' . LC_VERDICTS[$v][1] . '" data-lc-set="' . (int) $l['id'] . '" aria-label="Sửa kết quả của link này" title="Bấm để sửa kết quả sau khi tự kiểm tra trên Google">' . $opts . '</select>';
    if ($manual) {
        $who = $l['manual_by'] ? (string) val('SELECT email FROM users WHERE id = ?', [(int) $l['manual_by']]) : '';
        $tip = 'Sửa tay' . ($who !== '' ? ' bởi ' . $who : '') . ($l['manual_at'] ? ' lúc ' . lc_dt($l['manual_at']) : '')
            . ($l['auto_verdict'] ? '. Công cụ báo: ' . (LC_VERDICTS[$l['auto_verdict']][0] ?? $l['auto_verdict']) : '');
        $h .= ' <small class="lc-manual" title="' . e($tip) . '">✎ sửa tay</small>';
    }
    return $h;
}

/** Các ô của một dòng link (trang lô và cập nhật trực tiếp khi đang chạy). */
function lc_row_html(array $l, array $b, int $no): string
{
    // Google index một địa chỉ khác link đã nhập (vd. bản có www, có tham số ngôn ngữ) thì ghi địa chỉ đó dưới link.
    // Trang đích khi chuyển hướng không ghi ở đây nữa: từng bước đã nằm ở cột Mã trạng thái.
    $shown = lc_norm((string) $l['url']);
    $match = $l['matched_url'] ? lc_norm((string) $l['matched_url']) : null;
    $meta  = $l['matched_url'] && (!$shown || !$match || $shown['key'] !== $match['key']) ? '<small class="cellnote">Google index: ' . lc_link_html((string) $l['matched_url']) . '</small>' : '';
    // Ghi chú của lần check nằm ngay dưới link (trước v0.29.0 là một cột riêng ở cuối bảng, phải cuộn ngang mới thấy)
    $noteTxt = lc_note_text($l['note']);
    $meta   .= $noteTxt !== '' ? '<small class="cellnote lc-rownote">' . e($noteTxt) . '</small>' : '';
    $g       = lc_google_url((string) $l['url']);
    $h    = '<td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $l['id'] . '" aria-label="Chọn link ' . e((string) $l['url']) . '"></td>'
        . '<td class="num muted lc-no">' . $no . '</td>'
        . '<td class="lc-link">' . lc_link_html((string) $l['url']) . $meta . '</td>'
        . '<td class="lc-status">' . lc_status_cell($l) . '</td>'
        . '<td class="lc-vcell">' . lc_verdict_cell($l) . '</td>'
        . '<td class="nowrap">' . ($g ? '<a href="' . e($g) . '" target="_blank" rel="noopener noreferrer" title="Mở Google với truy vấn site: của link này để tự kiểm tra">site: ↗</a>' : '<span class="muted">—</span>') . '</td>';
    if ((string) $b['target_domain'] !== '') {
        if ($l['link_found'] === null) {
            $h .= '<td class="muted">—</td>';
        } elseif ((int) $l['link_found']) {
            $h .= '<td class="nowrap">Có' . ($l['link_rel'] ? ' <small class="muted">' . e($l['link_rel']) . '</small>' : '') . '</td>';
        } else {
            $h .= '<td class="nowrap muted" title="Không thấy link trong mã HTML tải về. Trang dựng nội dung bằng JavaScript thì cần mở tay để xem.">Không thấy</td>';
        }
    }
    $when = $l['last_checked_at'] ? e(lc_dt($l['last_checked_at'], 'd/m/Y')) . '<small class="cellnote">' . e(lc_dt($l['last_checked_at'], 'H:i')) . '</small>' : '<span class="muted">—</span>';
    $next = ($l['next_check_at'] && strtotime($l['next_check_at'] . ' UTC') > time() + 60) ? 'Tự check lại ngày ' . lc_dt($l['next_check_at'], 'd/m/Y') : 'Không hẹn tự check lại';
    $del  = '<td><button class="textbtn danger" type="submit" name="del" value="' . (int) $l['id'] . '" formaction="' . e(lc_url((int) $b['id'], '/remove')) . '"'
        . ' data-lc-confirm="Xóa link này khỏi lô? Kết quả và lịch sử check của link cũng bị xóa, không hoàn tác được." aria-label="Xóa link ' . e((string) $l['url']) . '">Xóa</button></td>';
    return $h . '<td class="nowrap" title="' . e($next) . '">' . $when . '</td>' . $del;
}

/** Dãy số liệu tổng hợp của một lô. */
function lc_kpis_html(array $s): string
{
    $k = fn(string $label, string $val, string $sub): string => '<div><b>' . $val . '</b><span>' . e($label) . '</span><small>' . e($sub) . '</small></div>';
    return '<div class="kpis lc-kpis">'
        . $k('Tổng số link', lc_n($s['total']), $s['queue'] ? lc_n($s['queue']) . ' đang chờ check' : ' ')
        . $k('Đã index', lc_n($s['indexed']), 'Google đã ghi nhận')
        . $k('Chưa index', lc_n($s['not_indexed']), 'trang sống, chưa có trên Google')
        . $k('Link chết', lc_n($s['dead']), '404 / tên miền mất')
        . $k('Không index được', lc_n($s['redirect']) . ' · ' . lc_n($s['noindex']), 'chuyển hướng · thẻ noindex')
        . $k('Tỷ lệ index', $s['rate'] === null ? '—' : str_replace('.', ',', (string) $s['rate']) . '%', 'trên ' . lc_n($s['alive']) . ' link còn sống')
        . '</div>';
}

/** Các nút lọc theo kết quả kèm số lượng. $base: địa chỉ không có tham số v. */
function lc_tabs_html(callable $link, array $s, string $v): string
{
    $h = '<a href="' . e($link(null)) . '"' . ($v === '' ? ' class="on" aria-current="page"' : '') . '>Tất cả <span>' . lc_n($s['total']) . '</span></a>';
    foreach (LC_VERDICTS as $key => [$label]) {
        if (!$s[$key] && $v !== $key) {
            continue;
        }
        $h .= '<a href="' . e($link($key)) . '"' . ($v === $key ? ' class="on" aria-current="page"' : '') . '>' . e($label) . ' <span>' . lc_n($s[$key]) . '</span></a>';
    }
    return $h;
}

function lc_pager(int $total, int $page, int $per, callable $link): string
{
    $pages = (int) ceil($total / $per);
    $h     = '<p class="pager"><span>' . lc_n($total) . ' kết quả</span>';
    if ($pages > 1) {
        $h .= ($page > 1 ? '<a href="' . e($link($page - 1)) . '">Trang trước</a>' : '') . '<span>Trang ' . $page . '/' . $pages . '</span>' . ($page < $pages ? '<a href="' . e($link($page + 1)) . '">Trang sau</a>' : '');
    }
    return $h . '</p>';
}

/** Dòng nhỏ: tài khoản Serper đang dùng + số credit còn lại. */
function lc_credit_line(array $c): string
{
    $k = $c['api_key'] !== '' ? lc_key_find($c, (string) $c['current']) : null;
    if (!$k) {
        return '';
    }
    $others = array_sum(array_map(fn($x) => $x['on'] && (string) $x['id'] !== (string) $c['current'] ? (int) $x['balance'] : 0, $c['keys']));
    $bal    = $k['balance'];
    return '<p class="hint lc-credit' . ($bal !== null && (int) $bal < 200 ? ' low' : '') . '">Serper: đang dùng <b>' . e($k['label'] ?: 'Tài khoản') . '</b>'
        . ($bal !== null ? ', còn <b>' . lc_n((int) $bal) . '</b> credit' : '')
        . ($others > 0 ? ' · các tài khoản khác còn ' . lc_n($others) . ' credit' . (!empty($c['auto_switch']) ? ' (tự chuyển khi hết)' : '') : '')
        . (current_user()['is_admin'] ? ' · <a href="' . e(url('/settings/serper')) . '">Quản lý tài khoản Serper</a>' : '') . '</p>';
}

function lc_no_key_note(): string
{
    return '<div class="flash warn" role="status">Chưa nhập API key Serper nên chỉ check được tình trạng link, chưa check index được. '
        . (current_user()['is_admin'] ? '<a href="' . e(url('/settings/serper')) . '">Mở Cài đặt Serper</a> để nhập key.' : 'Nhờ quản trị viên nhập key ở trang Cài đặt Serper.') . '</div>';
}

/** Chọn kiểu check của một lô: check index link còn sống, mọi link, hay chỉ check tình trạng link (LC_INDEX_MODES). */
function lc_mode_field(string $mode, bool $noKey): string
{
    $h = '<fieldset class="radios lc-mode"><legend>Kiểu check</legend>';
    foreach (LC_INDEX_MODES as $k => [$label, $hint]) {
        $off = $noKey && $k !== 'none';
        $h  .= '<label><input type="radio" name="index_mode" value="' . $k . '"' . ($k === $mode ? ' checked' : '') . ($off ? ' disabled' : '') . '> <span><b>' . e($label) . '</b>'
            . ($k === 'ok' ? ' <small class="muted">(nên dùng)</small>' : '') . '<small class="hint">' . e($off ? 'Cần API key Serper' : $hint) . '</small></span></label>';
    }
    return $h . '</fieldset>';
}

/** Cách đang xem trang lô (bộ lọc kết quả, nhóm mã, cột xếp, chiều), đọc từ $_GET hoặc $_POST và đã kiểm tra hợp lệ. */
function lc_view(array $src): array
{
    $v            = is_string($src['v'] ?? null) ? $src['v'] : '';
    $sc           = is_string($src['sc'] ?? null) ? $src['sc'] : '';
    [$sort, $dir] = lc_sort_from($src['sort'] ?? '', $src['dir'] ?? '');
    return ['v' => isset(LC_VERDICTS[$v]) ? $v : '', 'sc' => isset(LC_STATUS_CLASSES[$sc]) ? $sc : '', 'sort' => $sort, 'dir' => $dir];
}

/** Tham số URL của một cách xem; $over thay một phần (vd. ['v' => 'dead'], ['p' => 2]). Giá trị mặc định được bỏ để đường dẫn ngắn. */
function lc_view_query(array $view, array $over = []): array
{
    $page = $over['p'] ?? null;
    unset($over['p']);
    $view = array_merge($view, $over);
    $def  = $view['sort'] !== '' ? LC_SORTS[$view['sort']][1] : 'asc';
    return array_filter(['v' => $view['v'], 'sc' => $view['sc'], 'sort' => $view['sort'], 'dir' => $view['dir'] !== $def ? $view['dir'] : '', 'p' => $page], fn($x) => $x !== '' && $x !== null);
}

/** Các ô ẩn mang cách đang xem theo form, để sau thao tác quay lại đúng bộ lọc và cách xếp. */
function lc_view_inputs(array $view): string
{
    $h = '';
    foreach (['v', 'sc', 'sort', 'dir'] as $k) {
        $h .= '<input type="hidden" name="' . $k . '" value="' . e($view[$k]) . '">';
    }
    return $h;
}

/** Câu hỏi xác nhận trước khi xóa một lô: nói rõ mất gì và không hoàn tác được. */
function lc_delete_ask(string $name, int $links, bool $shared): string
{
    return 'Xóa lô “' . $name . '” (' . lc_n($links) . ' link) cùng toàn bộ kết quả và lịch sử check?' . ($shared ? ' Link báo cáo đã gửi khách của lô này sẽ không mở được nữa.' : '') . ' Không hoàn tác được.';
}

/* ---------- Danh sách lô + tạo lô mới ---------- */

function page_lc_list(): void
{
    $user   = lc_require();
    $c      = lc_cfg();
    $noKey  = $c['api_key'] === '';
    $per    = 30;
    $page   = max(1, (int) ($_GET['p'] ?? 1));
    $total  = (int) val('SELECT COUNT(*) FROM lc_batches WHERE user_id = ?', [$user['id']]);
    $pages  = max(1, (int) ceil($total / $per));
    if ($page > $pages) {
        redirect(lc_home(), $pages > 1 ? ['p' => $pages] : []); // vd. vừa xóa hết các lô của trang cuối
    }
    $list   = rows('SELECT * FROM lc_batches WHERE user_id = ? ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$user['id']]);
    $cnt    = $queue = $scCnt = [];
    if ($list) {
        $in = implode(',', array_map(fn($b) => (int) $b['id'], $list));
        foreach (rows("SELECT batch_id, verdict, COUNT(*) n FROM lc_links WHERE batch_id IN ($in) GROUP BY batch_id, verdict") as $r) {
            $cnt[(int) $r['batch_id']][$r['verdict']] = (int) $r['n'];
        }
        foreach (rows("SELECT batch_id, COUNT(*) n FROM lc_links WHERE batch_id IN ($in) AND next_check_at IS NOT NULL AND next_check_at <= ? GROUP BY batch_id", [now()]) as $r) {
            $queue[(int) $r['batch_id']] = (int) $r['n'];
        }
        foreach (rows('SELECT batch_id, ' . LC_SC_SQL . " sc, COUNT(*) n FROM lc_links WHERE batch_id IN ($in) AND first_code IS NOT NULL GROUP BY batch_id, 2") as $r) {
            $scCnt[(int) $r['batch_id']][$r['sc']] = (int) $r['n'];
        }
    }
    $days = lc_schedule($c);

    $h = cron_note();
    $h .= '<p class="hint lc-intro">Dán danh sách link bàn giao (Entity, Textlink báo, Báo PR…) hoặc bất kỳ danh sách link nào. Công cụ mở từng link như trình duyệt để lấy <b>mã trạng thái thật</b> (200, 301, 404, 503…) và <b>chuỗi chuyển hướng</b>, '
        . 'rồi hỏi Google qua Serper xem link đã được <b>index</b> chưa. Công cụ không truy cập Google trực tiếp nên máy chủ không bị chặn. Chọn “Chỉ check tình trạng link” thì không tốn credit Serper.</p>';
    $h .= $noKey ? lc_no_key_note() : lc_credit_line($c);

    $f  = '<section class="panel" id="new"><h2>Tạo lô check mới</h2><form method="post" action="' . e(url(lc_home())) . '" class="lc-new">' . csrf_field();
    $f .= '<label>Danh sách link, mỗi dòng một link (tối đa ' . lc_n(LC_MAX_LINKS) . ')<textarea name="links" rows="9" required spellcheck="false" placeholder="https://www.linkedin.com/in/backlinkaz&#10;https://backlinkaz.weebly.com/&#10;…" data-lc-count="lc_count"></textarea>'
        . '<span class="hint" id="lc_count">Link được check index tốn 1 truy vấn Serper, thêm 1 truy vấn xác nhận nếu lần đầu chưa thấy; chỉ check tình trạng thì không tốn. Link trùng tự bỏ.</span></label>';
    $f .= '<div class="lc-grid"><label>Tên lô<input name="name" maxlength="150" placeholder="vd. Entity Brand 200 – tháng 12"><span class="hint">Tên này hiện trên báo cáo gửi khách.</span></label>'
        . '<label>Khách hàng<input name="client" maxlength="110" placeholder="Có thể để trống"></label>'
        . '<label>Website của khách<input name="target_domain" maxlength="190" autocomplete="off" placeholder="vd. tenmienkhach.com"><span class="hint">Có nhập thì công cụ kiểm tra thêm mỗi trang còn link trỏ về website này không (dofollow / nofollow).</span></label></div>';
    $f .= lc_mode_field($noKey ? 'none' : 'ok', $noKey);
    $f .= '<label class="chk"><input type="checkbox" name="auto_recheck" value="1"> Tự check lại link chưa index sau ' . e($days ? implode(', ', $days) . ' ngày' : '(chưa đặt mốc ngày)') . '</label>';
    $f .= '<p class="lc-actions"><button class="btn">Tạo lô và bắt đầu check</button></p></form></section>';
    $h .= $f;

    // Một form bọc cả bảng: tick nhiều lô rồi "Xóa lô đã chọn" (gửi về /link-check/delete), hoặc bấm "Xóa lô" ở từng dòng (formaction riêng của lô đó)
    $h .= '<form method="post" action="' . e(url('/link-check/delete')) . '" data-lc-batches>' . csrf_field() . '<input type="hidden" name="p" value="' . $page . '">';
    if ($list) {
        $h .= '<div class="bulkbar lc-bulkbar lc-batchbar"><span class="lc-idle hint">Tick ô đầu dòng để chọn nhiều lô rồi xóa một lần. Nút “Xóa lô” ở cuối mỗi dòng xóa riêng lô đó.</span>'
            . '<span class="lc-on">Đã chọn <b data-lc-picked>0</b> lô.</span>'
            . '<button class="btn lc-danger" type="submit" data-lc-batches-del disabled>Xóa lô đã chọn</button></div>';
    }
    $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Các lô đã check <span class="muted">(' . lc_n($total) . ')</span></h2></div><table class="lc-list lc-blist"><thead><tr>'
        . '<th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả lô trên trang này"></th><th>Ngày tạo</th><th>Lô</th><th class="num">Số link</th>'
        . '<th class="num" title="Mã 2xx">Hoạt động</th><th class="num" title="Mã 3xx">Chuyển hướng</th><th class="num" title="Mã 4xx, 5xx hoặc không kết nối được">Lỗi</th>'
        . '<th class="num">Đã index</th><th class="num">Chưa index</th><th>Tỷ lệ index</th><th>Tình trạng</th><th>Xóa</th></tr></thead><tbody>';
    foreach ($list as $b) {
        $n     = ($cnt[(int) $b['id']] ?? []) + array_fill_keys(array_keys(LC_VERDICTS), 0);
        $tot   = array_sum($n);
        $alive = $n['indexed'] + $n['not_indexed'] + $n['redirect'] + $n['noindex'];
        $qn    = $queue[(int) $b['id']] ?? 0;
        $h    .= '<tr><td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $b['id'] . '" data-links="' . (int) $tot . '" aria-label="Chọn lô ' . e($b['name']) . '"></td>'
            . '<td class="nowrap">' . e(lc_dt($b['created_at'], 'd/m/Y')) . '</td><td class="lc-name"><a href="' . e(lc_url((int) $b['id'])) . '"><b>' . e($b['name']) . '</b></a>'
            . ((string) $b['client'] !== '' || (string) $b['target_domain'] !== '' ? '<small class="cellnote">' . e(implode(' · ', array_filter([(string) $b['client'], (string) $b['target_domain']]))) . '</small>' : '') . '</td><td class="num">' . lc_n($tot) . '</td>';
        $scn  = $scCnt[(int) $b['id']] ?? [];
        $errN = ($scn['4xx'] ?? 0) + ($scn['5xx'] ?? 0) + ($scn['err'] ?? 0);
        $h   .= '<td class="num">' . lc_n($scn['2xx'] ?? 0) . '</td><td class="num">' . lc_n($scn['3xx'] ?? 0) . '</td><td class="num' . ($errN ? ' hot' : '') . '">' . lc_n($errN) . '</td>';
        $h   .= '<td class="num">' . lc_n($n['indexed']) . '</td><td class="num">' . lc_n($n['not_indexed']) . '</td>';
        if ($alive) {
            $rate = 100 * $n['indexed'] / $alive;
            $h   .= '<td class="nowrap"><span class="lc-bar" role="img" aria-label="Tỷ lệ index ' . e(number_format($rate, 0)) . '%"><i style="width:' . e(number_format($rate, 1, '.', '')) . '%"></i></span> ' . e(number_format($rate, 0)) . '%</td>';
        } else {
            $h .= '<td class="muted">—</td>';
        }
        $h .= '<td class="nowrap">' . ($qn ? lc_badge('Đang check ' . lc_n($tot - $qn) . '/' . lc_n($tot), 'warning') : ($n['error'] ? lc_badge(lc_n($n['error']) . ' link lỗi', 'serious') : lc_badge('Xong', 'good'))) . '</td>'
            . '<td class="nowrap"><button class="btn quiet lc-danger lc-rowdel" type="submit" formaction="' . e(lc_url((int) $b['id'], '/delete')) . '" data-lc-confirm="' . e(lc_delete_ask((string) $b['name'], $tot, (string) ($b['share_token'] ?? '') !== ''))
            . '" aria-label="Xóa lô ' . e($b['name']) . '">Xóa lô</button></td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="12" class="muted">Chưa có lô nào. Dán danh sách link vào ô phía trên để bắt đầu.</td></tr>';
    }
    $h .= '</tbody></table></section></form>' . lc_pager($total, $page, $per, fn(int $p) => url(lc_home(), $p > 1 ? ['p' => $p] : []));

    $actions = $user['is_admin'] ? '<a class="btn quiet" href="' . e(url('/settings/serper')) . '">' . icon('settings') . 'Cài đặt Serper</a>' : '';
    render('Check link & index', $h, ['nav' => 'linkcheck', 'tool' => 'linkcheck',
        'crumbs' => [['Index & backlink', '/tools']], 'actions' => $actions, 'js' => 'links.js']);
}

function do_lc_create(): never
{
    $user = lc_require();
    $mode = isset(LC_INDEX_MODES[(string) ($_POST['index_mode'] ?? '')]) ? (string) $_POST['index_mode'] : 'ok';
    if ($mode !== 'none' && lc_cfg()['api_key'] === '') {
        flash('Chưa nhập API key Serper nên chưa check index được. Chọn “Chỉ check tình trạng link” hoặc nhập API key trước.', 'err');
        redirect(lc_home());
    }
    [$parsed, $bad] = lc_parse_links((string) ($_POST['links'] ?? ''));
    if (!$parsed) {
        flash('Chưa có link hợp lệ nào. Mỗi dòng cần là một địa chỉ dạng https://tenmien.com/duong-dan.', 'err');
        redirect(lc_home());
    }
    $over   = max(0, count($parsed) - LC_MAX_LINKS);
    $parsed = array_slice($parsed, 0, LC_MAX_LINKS);
    $name   = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
    if ($name === '') {
        $name = 'Lô check ' . lc_dt(now());
    }
    db()->beginTransaction();
    q('INSERT INTO lc_batches (user_id, kind, index_mode, name, client, target_domain, check_live, auto_recheck, created_at) VALUES (?,?,?,?,?,?,?,?,?)', [
        $user['id'], 'link', $mode, $name, mb_substr(trim((string) ($_POST['client'] ?? '')), 0, 110), lc_domain((string) ($_POST['target_domain'] ?? '')) ?: null,
        1, !empty($_POST['auto_recheck']) ? 1 : 0, now(), // kind và check_live giữ cột cũ: mọi lô đều là lô chung và luôn mở thử link
    ]);
    $id = (int) db()->lastInsertId();
    $n  = lc_add_links($id, $parsed);
    db()->commit();
    flash('Đã tạo lô với ' . lc_n($n) . ' link' . ($bad ? ', bỏ ' . $bad . ' dòng không phải link' : '') . ($over ? ', bỏ ' . $over . ' link vượt giới hạn ' . lc_n(LC_MAX_LINKS) : '') . '. Đang check…');
    redirect('/batches/' . $id);
}

/* ---------- Trang một lô ---------- */

function page_lc_batch(int $id): void
{
    lc_require();
    $b      = lc_batch($id);
    $c      = lc_cfg();
    $s      = lc_stats($id);
    $state  = lc_state();
    $mode   = lc_index_mode($b);
    $view   = lc_view($_GET);
    $v      = $view['v'];
    $sc     = $view['sc'];
    $per    = 200;
    $page   = max(1, (int) ($_GET['p'] ?? 1));
    $w      = 'batch_id = :b' . ($v !== '' ? ' AND verdict = :v' : '') . ($sc !== '' ? ' AND ' . LC_SC_SQL . ' = :sc' : '');
    $p      = ['b' => $id] + ($v !== '' ? ['v' => $v] : []) + ($sc !== '' ? ['sc' => $sc] : []);
    $n      = $sc !== '' ? (int) val("SELECT COUNT(*) FROM lc_links WHERE $w", $p) : ($v !== '' ? $s[$v] : $s['total']);
    $links  = rows("SELECT * FROM lc_links WHERE $w ORDER BY " . lc_order($view['sort'], $view['dir']) . " LIMIT $per OFFSET " . (($page - 1) * $per), $p);
    $hasT   = (string) $b['target_domain'] !== '';
    $running = $s['queue'] > 0 && ($c['api_key'] !== '' || $mode === 'none');
    $share  = $b['share_token'] ? url('/lr/' . $b['share_token']) : '';
    $vlink  = fn(?string $vv) => lc_url($id, '', lc_view_query($view, ['v' => (string) $vv]));

    $sub = '<p class="sub">' . implode(' · ', array_filter([
        (string) $b['client'] !== '' ? 'Khách: ' . e($b['client']) : '',
        $hasT ? 'Website: ' . e($b['target_domain']) : '',
        'Tạo ' . e(lc_dt($b['created_at'])),
        $s['last'] ? 'Check gần nhất ' . e(lc_dt($s['last'])) : '',
        e(LC_INDEX_MODES[$mode][0]),
        'Đã dùng ' . lc_n($s['queries']) . ' truy vấn Serper',
    ])) . '</p>';
    $ask     = lc_delete_ask((string) $b['name'], (int) $s['total'], (string) ($b['share_token'] ?? '') !== '');
    $sortq   = array_intersect_key(lc_view_query($view), ['sort' => 1, 'dir' => 1]); // tệp xuất theo đúng cột và chiều đang xem (vẫn gồm mọi link của lô)
    $actions = '<a class="btn quiet" href="' . e(lc_url($id, '/export', ['fmt' => 'xlsx'] + $sortq)) . '">Xuất Excel</a><a class="btn quiet" href="' . e(lc_url($id, '/export', ['fmt' => 'csv'] + $sortq)) . '">Xuất CSV</a>'
        . '<form method="post" action="' . e(lc_url($id, '/delete')) . '" class="lc-headform" data-confirm="' . e($ask) . '">' . csrf_field() . '<button class="btn quiet lc-danger">Xóa lô</button></form>';

    $h = '';
    if ($c['api_key'] === '' && $mode !== 'none') {
        $h .= lc_no_key_note();
    }
    if ($running) {
        $done = $s['total'] - $s['queue'];
        $h   .= '<div class="panel scan" data-lc-run="' . e(lc_url($id, '/tick')) . '" data-csrf="' . e(csrf_token()) . '" data-total="' . (int) $s['total'] . '" data-v="' . e($v) . '" data-sc="' . e($sc) . '" data-sort="' . e($view['sort']) . '" data-dir="' . e($view['dir']) . '">'
            . '<div class="scanhead"><b data-lc-text>Đang check ' . lc_n($done) . '/' . lc_n($s['total']) . ' link…</b></div>'
            . '<div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="' . (int) $s['total'] . '" aria-valuenow="' . (int) $done . '"><span data-lc-fill style="width:' . ($s['total'] ? e(number_format(100 * $done / $s['total'], 1, '.', '')) : 0) . '%"></span></div>'
            . '<p class="hint">Cứ để trang mở, kết quả hiện dần bên dưới. Đóng trang thì công cụ vẫn chạy nền (mỗi phút một lượt).</p><p class="flash warn" data-lc-error hidden></p></div>';
    } elseif ($state['last_error'] !== '' && $s['queue'] > 0) {
        $h .= '<div class="flash warn">' . e(lc_fatal_text($state['last_error'])) . '</div>';
    }
    $h .= '<div data-lc-kpis>' . lc_kpis_html($s) . '</div>';

    $h .= '<div class="toolbar"><div class="seg-control" aria-label="Lọc theo mã trạng thái"><a href="' . e(lc_url($id, '', lc_view_query($view, ['sc' => '']))) . '"' . ($sc === '' ? ' class="on"' : '') . '>Mọi mã</a>';
    foreach (LC_STATUS_CLASSES as $k => [$label]) {
        if (!$s['sc'][$k] && $sc !== $k) {
            continue;
        }
        $h .= '<a href="' . e(lc_url($id, '', lc_view_query($view, ['sc' => $k]))) . '"' . ($sc === $k ? ' class="on"' : '') . '>' . e($label) . ' <span>' . lc_n($s['sc'][$k]) . '</span></a>';
    }
    $h .= '</div></div>';
    $h .= '<div class="toolbar"><nav class="seg-control" aria-label="Lọc theo kết quả" data-lc-tabs>' . lc_tabs_html($vlink, $s, $v) . '</nav></div>';

    if (!$running && $s['total'] - $s['pending'] > 0) {
        $h .= '<form method="post" action="' . e(lc_url($id, '/recheck')) . '" class="panel lc-groups" data-lc-groups>' . csrf_field() . '<input type="hidden" name="scope" value="groups">' . lc_view_inputs($view)
            . '<fieldset class="radios"><legend>Check lại hoặc xóa theo nhóm kết quả</legend>';
        foreach (LC_VERDICTS as $key => [$label]) {
            if ($key === 'pending' || !$s[$key]) {
                continue;
            }
            $h .= '<label><input type="checkbox" name="verdicts[]" value="' . e($key) . '" data-n="' . (int) $s[$key] . '"' . (in_array($key, ['not_indexed', 'error'], true) ? ' checked' : '') . '> ' . e($label) . ' <b>' . lc_n($s[$key]) . '</b></label>';
        }
        $h .= '</fieldset><div class="lc-groupbar">';
        $h .= '<label class="lc-inline">Kiểu check <select name="index_mode" data-lc-mode>';
        foreach (LC_INDEX_MODES as $mk => [$ml]) {
            $h .= '<option value="' . $mk . '"' . ($mk === $mode ? ' selected' : '') . '>' . e($ml) . '</option>';
        }
        $h .= '</select></label>';
        $h .= '<button class="btn" type="submit" data-lc-groups-apply>Check lại nhóm đã tick</button><button class="btn quiet lc-danger" type="submit" formaction="' . e(lc_url($id, '/remove')) . '" data-lc-groups-del>Xóa nhóm đã tick</button></div></form>';
    }

    $h .= '<form method="post" action="' . e(lc_url($id, '/recheck')) . '" data-lc-bulk data-verdict-url="' . e(lc_url($id, '/verdict')) . '">' . csrf_field()
        . '<input type="hidden" name="scope" value="picked">' . lc_view_inputs($view) . '<input type="hidden" name="page" value="' . $page . '">'
        . '<div class="bulkbar lc-bulkbar"><span class="lc-idle hint">Tick ô đầu dòng để check lại, đánh dấu kết quả hoặc xóa nhiều link. Cột “Check tay” mở Google với truy vấn <code>site:</code>; thấy khác thì bấm vào nhãn ở cột Index để sửa. Bấm nút ở tiêu đề cột để sắp xếp, bấm lần nữa để đổi chiều.</span>'
        . '<span class="lc-on">Đã chọn <b data-lc-picked>0</b> link.</span>'
        . '<button class="btn" type="submit" data-lc-bulk-apply disabled>Check lại link đã chọn</button>'
        . '<span class="lc-on lc-inline">Hoặc đánh dấu là <select name="set_verdict" data-lc-bulk-verdict><option value="">— Chọn kết quả —</option>';
    foreach (LC_MANUAL_VERDICTS as $k) {
        $h .= '<option value="' . $k . '">' . e(LC_VERDICTS[$k][0]) . '</option>';
    }
    $h .= '<option value="auto">↺ Bỏ sửa tay (theo công cụ)</option></select> <button class="btn quiet" type="submit" formaction="' . e(lc_url($id, '/verdict')) . '" data-lc-bulk-set disabled>Áp dụng</button></span>'
        . '<button class="btn quiet lc-danger lc-on" type="submit" formaction="' . e(lc_url($id, '/remove')) . '" data-lc-bulk-del disabled>Xóa link đã chọn</button></div>';
    // Tiêu đề cột là nút sắp xếp: bấm cột đang xếp thì đổi chiều, bấm cột khác thì xếp theo chiều mặc định của cột đó; bấm # để về thứ tự nhập
    $th = function (string $key, string $label, string $title = '', string $cls = '') use ($view, $id): string {
        $on   = $key === $view['sort'];
        $next = $on ? ($view['dir'] === 'asc' ? 'desc' : 'asc') : ($key !== '' ? LC_SORTS[$key][1] : 'asc');
        return '<th' . ($cls !== '' ? ' class="' . $cls . '"' : '') . ($on ? ' aria-sort="' . ($view['dir'] === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>'
            . sort_button($label, lc_url($id, '', lc_view_query($view, ['sort' => $key, 'dir' => $next])), $on ? $view['dir'] : '', sort_say($key === '' ? 'thứ tự nhập' : $label, $on, $view['dir'], $next), $title) . '</th>';
    };
    $h .= '<section class="panel flush"><table class="lc-table lc-sortable"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả link trên trang này"></th>'
        . $th('', '#', 'Thứ tự nhập', 'num') . $th('link', 'Link', 'Xếp theo chữ của link, không tính http:// và https://')
        . $th('code', 'Mã trạng thái', 'Mã trạng thái khi mở link như trình duyệt; có chuyển hướng thì hiện từng bước tới trang đích. Xếp giảm dần: lỗi kết nối, 5xx, 4xx, 3xx rồi 2xx')
        . $th('index', 'Index', 'Google đã index link này chưa. Xếp tăng dần: đã index, chưa index, noindex, chuyển hướng, link chết, không check')
        . '<th title="Mở Google với truy vấn site: của link để tự kiểm tra">Check tay</th>'
        . ($hasT ? $th('site', 'Link về site', 'Trang còn link trỏ về ' . $b['target_domain'] . ' không. Xếp giảm dần: có link (dofollow trước), rồi không thấy') : '')
        . $th('checked', 'Đã check', 'Lần check gần nhất (giờ Việt Nam). Rê chuột vào từng ô để xem ngày tự check lại') . '<th>Xóa</th></tr></thead><tbody>';
    foreach ($links as $i => $l) {
        $no = ($page - 1) * $per + $i + 1;
        $h .= '<tr data-lc-row="' . (int) $l['id'] . '" data-no="' . $no . '">' . lc_row_html($l, $b, $no) . '</tr>';
    }
    if (!$links) {
        $h .= '<tr><td colspan="' . (8 + ($hasT ? 1 : 0)) . '" class="muted">Không có link nào ở mục này.</td></tr>';
    }
    $h .= '</tbody></table></section></form>';
    $h .= lc_pager($n, $page, $per, fn(int $pg) => lc_url($id, '', lc_view_query($view, ['p' => $pg > 1 ? $pg : null])));

    // Báo cáo khách + thông tin lô
    $h .= '<div class="cols lc-manage"><section class="panel"><h2>Link báo cáo gửi khách</h2>';
    if ($share) {
        $h .= '<p class="hint">Ai có link này đều xem được bảng kết quả của lô, không cần đăng nhập, không thấy dữ liệu khác của công cụ. Số liệu tự cập nhật sau mỗi lần check.</p>'
            . '<div class="copyrow"><input readonly id="lc_share" value="' . e($share) . '" aria-label="Link báo cáo"><button type="button" class="btn quiet" data-copy="lc_share">Chép</button></div>'
            . '<p><a href="' . e($share) . '" target="_blank" rel="noopener">Mở xem thử</a></p>'
            . '<form method="post" action="' . e(lc_url($id, '/share')) . '" data-confirm="Tắt link báo cáo? Link đã gửi khách sẽ không mở được nữa.">' . csrf_field() . '<input type="hidden" name="on" value="0"><button class="textbtn danger">Tắt link báo cáo</button></form>';
    } else {
        $h .= '<p class="hint">Tạo một link riêng cho lô này để gửi khách qua Zalo / email. Khách mở là thấy bảng kết quả và tải được file Excel, không cần đăng nhập.</p>'
            . '<form method="post" action="' . e(lc_url($id, '/share')) . '">' . csrf_field() . '<input type="hidden" name="on" value="1"><p><button class="btn">' . icon('link') . 'Tạo link báo cáo</button></p></form>';
    }
    $h .= '</section><section class="panel"><h2>Thông tin lô</h2><form method="post" action="' . e(lc_url($id, '/update')) . '">' . csrf_field()
        . '<label>Tên lô<input name="name" value="' . e($b['name']) . '" maxlength="150" required></label>'
        . '<label>Khách hàng<input name="client" value="' . e($b['client']) . '" maxlength="110"></label>'
        . '<label>Website của khách<input name="target_domain" value="' . e($b['target_domain']) . '" autocomplete="off" placeholder="vd. tenmienkhach.com"></label>'
        . lc_mode_field($mode, $c['api_key'] === '')
        . '<label class="chk"><input type="checkbox" name="auto_recheck" value="1"' . ($b['auto_recheck'] ? ' checked' : '') . '> Tự check lại sau ' . e(implode(', ', lc_schedule($c)) ?: '…') . ' ngày kể từ ngày tạo lô</label>'
        . '<p class="lc-actions"><button class="btn quiet">Lưu</button></p></form></section></div>';

    $h .= '<details class="panel lc-add"><summary><b>Thêm link vào lô này</b></summary><form method="post" action="' . e(lc_url($id, '/add')) . '">' . csrf_field()
        . '<label>Mỗi dòng một link (link đã có trong lô tự bỏ)<textarea name="links" rows="6" required spellcheck="false"></textarea></label><p class="lc-actions"><button class="btn">Thêm và check</button></p></form></details>';
    $h .= '<section class="panel foot"><span class="hint">Xóa lô thì mất toàn bộ kết quả và link báo cáo đã gửi khách.</span><form method="post" action="' . e(lc_url($id, '/delete')) . '" data-confirm="' . e($ask) . '">' . csrf_field() . '<button class="btn quiet lc-danger">Xóa lô</button></form></section>';

    render($b['name'], $h, ['nav' => 'linkcheck', 'tool' => 'linkcheck', 'sub' => $sub, 'actions' => $actions, 'js' => 'links.js',
        'crumbs' => [['Index & backlink', '/tools'], ['Check link & index', lc_home()]]]);
}

/** Trang lô gọi liên tục khi đang mở: check một nhóm nhỏ link rồi trả tiến độ + các dòng vừa có kết quả (JSON). */
function do_lc_tick(int $id): never
{
    lc_require();
    $b = lc_batch($id);
    session_release(); // không giữ khóa phiên: các tab khác của người dùng vẫn dùng bình thường
    @set_time_limit(150);
    header('Content-Type: application/json; charset=utf-8');
    $c   = lc_cfg();
    $out = ['processed' => 0, 'error' => '', 'rows' => []];
    if ($c['api_key'] === '' && lc_index_mode($b) !== 'none') {
        $out['error'] = 'Chưa nhập API key Serper.';
    } elseif ($links = lc_claim(LC_WEB_CHUNK, $id, $c['api_key'] === '')) {
        try {
            $r = lc_run($links, $c, true);
        } catch (Throwable $e) {
            lc_release($links);
            error_log('[seotool] link check: ' . $e->getMessage());
            $r = ['done' => 0, 'queries' => 0, 'fatal' => 'Lỗi hệ thống khi check link. Xem log PHP của website.'];
        }
        $out['processed'] = $r['done'];
        lc_key_spend($r['queries']);
        if ($r['fatal'] !== '' && ($to = lc_key_failover($r['fatal'])) !== '') {
            $r['fatal']    = ''; // key hết credit: đã tự chuyển sang tài khoản khác, các link chưa check trả về hàng đợi
            $out['notice'] = 'Tài khoản Serper đang dùng hết credit, đã tự chuyển sang “' . $to . '”.';
        }
        if ($r['fatal'] !== '') {
            $out['error'] = lc_fatal_text($r['fatal']);
            lc_state_set(['last_error' => $r['fatal'], 'last_error_at' => now()]);
        } elseif (lc_state()['last_error'] !== '') {
            lc_state_set(['last_error' => '', 'last_error_at' => '', 'paused_until' => '']);
        }
        if ($r['done']) {
            $in = implode(',', array_map(fn($l) => (int) $l['id'], $links));
            foreach (rows("SELECT * FROM lc_links WHERE id IN ($in)") as $l) {
                $out['rows'][(int) $l['id']] = lc_row_html($l, $b, 0);
            }
        }
    }
    $s              = lc_stats($id);
    $view           = lc_view($_POST);
    $out['pending'] = $s['queue'];
    $out['total']   = $s['total'];
    $out['kpis']    = lc_kpis_html($s);
    $out['tabs']    = lc_tabs_html(fn(?string $vv) => lc_url($id, '', lc_view_query($view, ['v' => (string) $vv])), $s, $view['v']);
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Địa chỉ quay lại trang lô sau một thao tác (giữ bộ lọc, cách xếp và trang đang xem). */
function lc_back(int $id, bool $keepPage = true): array
{
    $p = (int) ($_POST['page'] ?? 1);
    return lc_view_query(lc_view($_POST), ['p' => $keepPage && $p > 1 ? $p : null]);
}

/** Số id dòng đã tick (chỉ nhận số nguyên). */
function lc_ticked(): array
{
    $ids = array_filter((array) ($_POST['ids'] ?? []), fn($x) => is_string($x) && ctype_digit($x));
    return array_slice(array_values(array_unique(array_map('intval', $ids))), 0, LC_MAX_LINKS);
}

/** Các nhóm kết quả đã tick (chỉ nhận tên có trong LC_VERDICTS). */
function lc_ticked_groups(): array
{
    return array_values(array_intersect(array_keys(LC_VERDICTS), array_map('strval', (array) ($_POST['verdicts'] ?? []))));
}

function do_lc_recheck(int $id): never
{
    lc_require();
    $b    = lc_batch($id);
    $back = lc_back($id);
    if (($_POST['scope'] ?? '') === 'picked') {
        $ids = lc_ticked();
        if (!$ids) {
            flash('Chưa tick link nào để check lại.', 'err');
            redirect('/batches/' . $id, $back);
        }
        $w = ' AND id IN (' . implode(',', $ids) . ')';
    } else {
        $vs = lc_ticked_groups();
        if (!$vs) {
            flash('Chưa tick nhóm nào để check lại.', 'err');
            redirect('/batches/' . $id, $back);
        }
        $w = " AND verdict IN ('" . implode("','", $vs) . "')";
    }
    // Đổi kiểu check ngay khi check lại (vd. lượt đầu chỉ check tình trạng, giờ check index các link còn sống)
    $newMode = (string) ($_POST['index_mode'] ?? '');
    if (isset(LC_INDEX_MODES[$newMode]) && $newMode !== lc_index_mode($b)) {
        if ($newMode !== 'none' && lc_cfg()['api_key'] === '') {
            flash('Chưa nhập API key Serper nên chưa check index được.', 'err');
            redirect('/batches/' . $id, $back);
        }
        q('UPDATE lc_batches SET index_mode = ?, updated_at = ? WHERE id = ?', [$newMode, now(), $id]);
    }
    $n = q('UPDATE lc_links SET next_check_at = ?, err_count = 0 WHERE batch_id = ?' . $w, [now(), $id])->rowCount();
    flash($n ? 'Đã xếp ' . lc_n($n) . ' link vào hàng đợi check lại.' : 'Không có link nào cần check lại.', $n ? 'ok' : 'err');
    redirect('/batches/' . $id, $back);
}

/** Sửa tay kết quả: một link (menu ở cột Kết quả, trả JSON) hoặc các link đã tick (form, quay lại trang lô). */
function do_lc_verdict(int $id): never
{
    lc_require();
    $b       = lc_batch($id);
    $verdict = (string) ($_POST['verdict'] ?? ($_POST['set_verdict'] ?? ''));
    $ajax    = ($_POST['ajax'] ?? '') === '1';
    $ids     = $ajax ? [(int) ($_POST['link'] ?? 0)] : lc_ticked();
    $n       = lc_set_manual($id, $ids, $verdict);
    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        $l = row('SELECT * FROM lc_links WHERE id = ? AND batch_id = ?', [(int) ($_POST['link'] ?? 0), $id]);
        $s    = lc_stats($id);
        $view = lc_view($_POST);
        echo json_encode(['ok' => (bool) $n, 'row' => $l ? lc_row_html($l, $b, 0) : '', 'kpis' => lc_kpis_html($s),
            'tabs' => lc_tabs_html(fn(?string $vv) => lc_url($id, '', lc_view_query($view, ['v' => (string) $vv])), $s, $view['v'])], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($verdict === '') {
        flash('Chọn kết quả cần đánh dấu cho các link đã tick.', 'err');
    } else {
        flash($n ? 'Đã đánh dấu ' . lc_n($n) . ' link là “' . ($verdict === 'auto' ? 'theo kết quả công cụ' : (LC_VERDICTS[$verdict][0] ?? $verdict)) . '”.' : 'Không có link nào thay đổi.', $n ? 'ok' : 'err');
    }
    redirect('/batches/' . $id, lc_back($id));
}

/** Xóa link khỏi lô: một link (nút Xóa trên dòng), các link đã tick, hoặc cả nhóm kết quả đã tick. Xóa luôn lịch sử check. */
function do_lc_remove(int $id): never
{
    lc_require();
    $b    = lc_batch($id);
    $back = lc_back($id);
    if (ctype_digit((string) ($_POST['del'] ?? ''))) {
        $w = ' AND id = ' . (int) $_POST['del'];
    } elseif (($_POST['scope'] ?? '') === 'groups') {
        $vs = lc_ticked_groups();
        if (!$vs) {
            flash('Chưa tick nhóm nào để xóa.', 'err');
            redirect('/batches/' . $id, $back);
        }
        $w = " AND verdict IN ('" . implode("','", $vs) . "')";
    } else {
        $ids = lc_ticked();
        if (!$ids) {
            flash('Chưa tick link nào để xóa.', 'err');
            redirect('/batches/' . $id, $back);
        }
        $w = ' AND id IN (' . implode(',', $ids) . ')';
    }
    db()->beginTransaction();
    q('DELETE FROM lc_checks WHERE link_id IN (SELECT id FROM lc_links WHERE batch_id = ?' . $w . ')', [$id]);
    $n = q('DELETE FROM lc_links WHERE batch_id = ?' . $w, [$id])->rowCount();
    q('UPDATE lc_batches SET updated_at = ? WHERE id = ?', [now(), $id]);
    db()->commit();
    flash($n ? 'Đã xóa ' . lc_n($n) . ' link khỏi lô “' . $b['name'] . '”. Số liệu và báo cáo gửi khách chỉ còn tính các link còn lại.' : 'Không có link nào để xóa (có thể đã bị xóa trước đó).', $n ? 'ok' : 'err');
    redirect('/batches/' . $id, lc_back($id, false)); // trang đang xem có thể không còn dòng nào
}

function do_lc_add(int $id): never
{
    lc_require();
    $b              = lc_batch($id);
    [$parsed, $bad] = lc_parse_links((string) ($_POST['links'] ?? ''));
    $n              = $parsed ? lc_add_links($id, $parsed) : 0;
    $skip           = count($parsed) - $n;
    flash($n ? 'Đã thêm ' . lc_n($n) . ' link' . ($skip ? ', bỏ ' . $skip . ' link đã có hoặc vượt giới hạn' : '') . ($bad ? ', bỏ ' . $bad . ' dòng không phải link' : '') . '.'
        : 'Không có link mới nào được thêm (link đã có trong lô hoặc không hợp lệ).', $n ? 'ok' : 'err');
    redirect('/batches/' . (int) $b['id']);
}

function do_lc_update(int $id): never
{
    lc_require();
    $b    = lc_batch($id);
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: (string) $b['name'];
    $mode = isset(LC_INDEX_MODES[(string) ($_POST['index_mode'] ?? '')]) ? (string) $_POST['index_mode'] : lc_index_mode($b);
    if ($mode !== 'none' && $mode !== lc_index_mode($b) && lc_cfg()['api_key'] === '') {
        $mode = lc_index_mode($b); // chưa có API key Serper: không chuyển sang kiểu có check index
    }
    $auto = !empty($_POST['auto_recheck']);
    q('UPDATE lc_batches SET name = ?, client = ?, target_domain = ?, check_live = ?, auto_recheck = ?, index_mode = ?, updated_at = ? WHERE id = ?', [
        $name, mb_substr(trim((string) ($_POST['client'] ?? '')), 0, 110), lc_domain((string) ($_POST['target_domain'] ?? '')) ?: null,
        1, $auto ? 1 : 0, $mode, now(), $id,
    ]);
    if (!$auto) {
        q('UPDATE lc_links SET next_check_at = NULL WHERE batch_id = ? AND next_check_at > ?', [$id, now()]); // bỏ các lần check lại đã hẹn
    } elseif (!$b['auto_recheck']) {
        // Vừa bật lại: hẹn lịch cho các link đã check theo kết quả hiện tại
        $days = lc_schedule(lc_cfg());
        foreach (rows('SELECT id, verdict FROM lc_links WHERE batch_id = ? AND next_check_at IS NULL AND check_count > 0', [$id]) as $l) {
            if ($next = lc_next_check(true, (string) $b['created_at'], (string) $l['verdict'], $days)) {
                q('UPDATE lc_links SET next_check_at = ? WHERE id = ?', [$next, (int) $l['id']]);
            }
        }
    }
    flash('Đã lưu thông tin lô.');
    redirect('/batches/' . $id);
}

function do_lc_share(int $id): never
{
    lc_require();
    $b  = lc_batch($id);
    $on = ($_POST['on'] ?? '') === '1';
    q('UPDATE lc_batches SET share_token = ?, updated_at = ? WHERE id = ?', [$on ? ($b['share_token'] ?: bin2hex(random_bytes(24))) : null, now(), $id]);
    flash($on ? 'Đã tạo link báo cáo. Bấm “Chép” để gửi khách.' : 'Đã tắt link báo cáo.');
    redirect('/batches/' . $id);
}

function do_lc_delete(int $id): never
{
    lc_require();
    $b = lc_batch($id);
    db()->beginTransaction();
    q('DELETE FROM lc_checks WHERE link_id IN (SELECT id FROM lc_links WHERE batch_id = ?)', [$id]);
    q('DELETE FROM lc_links WHERE batch_id = ?', [$id]);
    q('DELETE FROM lc_batches WHERE id = ?', [$id]);
    db()->commit();
    flash('Đã xóa lô “' . $b['name'] . '”.');
    redirect(lc_home());
}

/** Xóa các lô đã tick ở trang danh sách. Chỉ xóa lô của chính tài khoản đang đăng nhập; id của tài khoản khác bị bỏ qua. */
function do_lc_bulk_delete(): never
{
    $user = lc_require();
    $back = max(1, (int) ($_POST['p'] ?? 1)) > 1 ? ['p' => (int) $_POST['p']] : [];
    $ids  = array_slice(lc_ticked(), 0, 500);
    if (!$ids) {
        flash('Chưa tick lô nào để xóa.', 'err');
        redirect(lc_home(), $back);
    }
    $own = array_map('intval', array_column(rows('SELECT id FROM lc_batches WHERE user_id = ? AND id IN (' . implode(',', $ids) . ')', [$user['id']]), 'id'));
    if (!$own) {
        flash('Không tìm thấy lô nào đã tick trong tài khoản của bạn. Có thể lô đã bị xóa trước đó.', 'err');
        redirect(lc_home(), $back);
    }
    $in    = implode(',', $own);
    $links = (int) val("SELECT COUNT(*) FROM lc_links WHERE batch_id IN ($in)");
    db()->beginTransaction();
    q("DELETE FROM lc_checks WHERE link_id IN (SELECT id FROM lc_links WHERE batch_id IN ($in))");
    q("DELETE FROM lc_links WHERE batch_id IN ($in)");
    q("DELETE FROM lc_batches WHERE id IN ($in) AND user_id = ?", [$user['id']]);
    db()->commit();
    flash('Đã xóa ' . lc_n(count($own)) . ' lô (' . lc_n($links) . ' link).');
    redirect(lc_home(), $back);
}

function do_lc_export(int $id): never
{
    lc_require();
    $b = lc_batch($id);
    session_release();
    $view  = lc_view($_GET);
    $links = rows('SELECT * FROM lc_links WHERE batch_id = ? ORDER BY ' . lc_order($view['sort'], $view['dir']), [$id]);
    if (($_GET['fmt'] ?? '') === 'csv') {
        lc_export_csv($b, $links, true, lc_filename($b));
    }
    lc_export_xlsx($b, $links, lc_stats($id), true, lc_filename($b));
}

/* ---------- Cài đặt Serper (quản trị viên) ---------- */

function lc_require_admin(): array
{
    $u = require_login();
    if (!$u['is_admin']) {
        http_response_code(403);
        render('Cài đặt Serper', '<section class="panel empty"><h2>Chỉ quản trị viên xem được trang này</h2></section>', ['nav' => 'settings']);
        exit;
    }
    return $u;
}

function page_lc_settings(): void
{
    lc_require_admin();
    $c = lc_cfg();
    // Số credit: tự hỏi lại Serper cho key nào đã quá 30 phút chưa kiểm tra (không tốn credit)
    $stale = false;
    foreach ($c['keys'] as $k) {
        if ($k['on'] && $k['plain'] !== '' && (!$k['checked_at'] || strtotime($k['checked_at'] . ' UTC') < time() - 1800)) {
            lc_key_refresh($c, (string) $k['id']);
            $stale = true;
        }
    }
    if ($stale) {
        lc_cfg_save($c);
        $c = lc_cfg();
    }
    $state   = lc_state();
    $m0      = gmdate('Y-m-01 00:00:00', time() + 7 * 3600); // đầu tháng theo giờ Việt Nam, xấp xỉ
    $use     = row('SELECT COALESCE(SUM(CASE WHEN checked_at >= ? THEN queries ELSE 0 END), 0) month, COALESCE(SUM(queries), 0) total, COUNT(*) checks FROM lc_checks', [$m0]);
    $queue   = (int) val('SELECT COUNT(*) FROM lc_links WHERE next_check_at IS NOT NULL AND next_check_at <= ?', [now()]);
    $planned = (int) val('SELECT COUNT(*) FROM lc_links WHERE next_check_at > ?', [now()]);
    $act     = fn(array $k, string $a, string $label, string $cls = 'btn quiet', string $confirm = ''): string => '<form method="post" action="' . e(url('/settings/serper')) . '" class="lc-inlineform"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . csrf_field() . '<input type="hidden" name="key" value="' . e((string) $k['id']) . '"><input type="hidden" name="a" value="' . $a . '"><button class="' . $cls . '">' . e($label) . '</button></form>';

    $h = cron_note();
    if ($state['last_error'] !== '') {
        $h .= '<div class="flash warn">Lỗi gần nhất (' . e(lc_dt($state['last_error_at'])) . '): ' . e(lc_fatal_text($state['last_error'])) . '</div>';
    }
    $h .= '<section class="panel"><h2>1. Tài khoản Serper (API key)</h2><p class="hint">Thêm được nhiều tài khoản Serper. Công cụ dùng tài khoản <b>Đang dùng</b>; khi tài khoản đó hết credit' . ($c['auto_switch'] ? ' thì <b>tự chuyển</b> sang tài khoản bật khác còn credit' : ' thì dừng check (đang tắt tự chuyển)') . '. Số credit lấy trực tiếp từ Serper (không tốn credit), tự cập nhật mỗi 30 phút khi mở trang này và trừ dần theo số truy vấn đã dùng. Key và cấu hình này riêng của tool, không dùng chung với CRM.</p>';
    if (!empty($state['last_switch'])) {
        $h .= '<p class="hint">' . e($state['last_switch']) . '</p>';
    }
    if ($c['keys']) {
        $h .= '<table class="inner"><thead><tr><th>Tài khoản</th><th>API key</th><th class="num">Credit còn lại</th><th>Tình trạng</th><th>Kiểm tra lúc</th><th></th></tr></thead><tbody>';
        foreach ($c['keys'] as $k) {
            $isCur = (string) $k['id'] === (string) $c['current'];
            $st    = !$k['on'] ? lc_badge('Đã tắt', 'muted') : match ($k['status']) {
                'ok' => lc_badge('Còn credit', 'good'), 'empty' => lc_badge('Hết credit', 'critical'), 'invalid' => lc_badge('Key sai / bị khóa', 'critical'),
                'error' => lc_badge('Chưa kiểm tra được', 'warning'), default => lc_badge('Chưa kiểm tra', 'muted'),
            };
            $h .= '<tr><td><b>' . e($k['label'] ?: 'Tài khoản') . '</b>' . ($isCur ? ' ' . lc_badge('Đang dùng', 'info') : '') . '</td><td><code>' . e(lc_key_mask((string) $k['plain'])) . '</code></td>'
                . '<td class="num">' . ($k['balance'] === null ? '<span class="muted">—</span>' : '<b' . ((int) $k['balance'] <= 0 ? ' class="hot"' : '') . '>' . lc_n((int) $k['balance']) . '</b>') . '</td>'
                . '<td>' . $st . ($k['err'] && $k['status'] !== 'ok' ? '<small class="cellnote">' . e(mb_substr((string) $k['err'], 0, 120)) . '</small>' : '') . '</td>'
                . '<td class="nowrap">' . ($k['checked_at'] ? e(lc_dt($k['checked_at'])) : '<span class="muted">—</span>') . '</td>'
                . '<td class="lc-keyacts">' . $act($k, 'check', 'Kiểm tra credit') . (!$isCur && $k['on'] ? $act($k, 'use', 'Dùng key này') : '') . $act($k, 'toggle', $k['on'] ? 'Tắt' : 'Bật', 'textbtn')
                . $act($k, 'delete', 'Xóa', 'textbtn danger', 'Xóa tài khoản “' . ($k['label'] ?: 'Tài khoản') . '” khỏi công cụ? Tài khoản trên serper.dev không bị ảnh hưởng.') . '</td></tr>';
        }
        $sum = array_sum(array_map(fn($k) => $k['on'] ? (int) $k['balance'] : 0, $c['keys']));
        $h  .= '</tbody></table><p class="hint">Tổng credit các tài khoản đang bật: <b>' . lc_n($sum) . '</b>, đủ cho khoảng ' . lc_n(intdiv($sum, 2)) . '–' . lc_n($sum) . ' link (mỗi link 1–2 truy vấn).</p>'
            . '<div class="lc-groupbar"><form method="post" action="' . e(url('/settings/serper')) . '" class="lc-inlineform">' . csrf_field() . '<input type="hidden" name="a" value="checkall"><button class="btn quiet">Kiểm tra credit tất cả</button></form>'
            . '<form method="post" action="' . e(url('/settings/serper')) . '" class="lc-inlineform">' . csrf_field() . '<input type="hidden" name="a" value="test"><button class="btn quiet"' . ($c['api_key'] !== '' ? '' : ' disabled') . '>Chạy thử 1 truy vấn</button></form><span class="hint">Chạy thử dùng tài khoản đang dùng, tốn 1 credit.</span></div>';
    } else {
        $h .= '<p>' . lc_badge('Chưa có API key', 'critical') . '</p>';
    }
    $h .= '<details class="lc-keyadd"' . ($c['keys'] ? '' : ' open') . '><summary><b>+ Thêm tài khoản Serper</b></summary><ol class="howto"><li>Mở <a href="https://serper.dev" target="_blank" rel="noopener noreferrer">serper.dev</a>, đăng nhập (hoặc đăng ký tài khoản mới, có sẵn lượt dùng thử).</li><li>Vào mục <b>API Key</b>, chép key và dán vào ô dưới. Công cụ tự kiểm tra key và số credit khi lưu.</li></ol>'
        . '<form method="post" action="' . e(url('/settings/serper')) . '">' . csrf_field() . '<input type="hidden" name="a" value="keyadd"><div class="lc-grid">'
        . '<label>Tên gợi nhớ<input name="label" maxlength="60" placeholder="vd. Serper - mail công ty" autocomplete="off"></label>'
        . '<label>API key<input name="api_key" type="password" required autocomplete="new-password" placeholder="Dán API key vào đây"></label></div>'
        . '<label class="chk"><input type="checkbox" name="use" value="1"' . ($c['keys'] ? '' : ' checked') . '> Dùng ngay tài khoản này</label><p class="lc-actions"><button class="btn">Thêm tài khoản</button></p></form></details></section>';

    $h .= '<div class="cols"><section class="panel"><h2>2. Cách check</h2><form method="post" action="' . e(url('/settings/serper')) . '">' . csrf_field() . '<input type="hidden" name="a" value="save"><div class="lc-grid">'
        . '<label>Quốc gia tìm kiếm (gl)<input name="gl" value="' . e($c['gl']) . '" maxlength="2" pattern="[A-Za-z]{2}" required></label>'
        . '<label>Ngôn ngữ (hl)<input name="hl" value="' . e($c['hl']) . '" maxlength="5" pattern="[A-Za-z\-]{2,5}" required></label></div>'
        . '<label class="chk"><input type="checkbox" name="auto_switch" value="1"' . ($c['auto_switch'] ? ' checked' : '') . '> Tài khoản đang dùng hết credit thì tự chuyển sang tài khoản khác còn credit</label>'
        . '<label class="chk"><input type="checkbox" name="second_query" value="1"' . ($c['second_query'] ? ' checked' : '') . '> Hỏi xác nhận lần 2 khi lần đầu chưa thấy (chính xác hơn, tốn thêm 1 truy vấn cho mỗi link chưa index)</label>'
        . '<div class="lc-grid"><label>Các mốc tự check lại (ngày, cách nhau dấu phẩy)<input name="schedule" value="' . e(implode(',', lc_schedule($c))) . '" placeholder="3,7,14,30" autocomplete="off"></label>'
        . '<label>Số link mỗi lượt chạy nền<input name="cron_chunk" type="number" min="4" max="40" value="' . (int) $c['cron_chunk'] . '"></label></div>'
        . '<p class="hint">Mốc ngày tính từ ngày tạo lô. Link chưa index được check lại ở từng mốc; link đã index chỉ xác nhận lại một lần ở mốc cuối. Để trống ô mốc ngày thì không tự check lại.</p>'
        . '<label class="chk"><input type="checkbox" name="all_users" value="1"' . (setting('lc_all_users') === '1' ? ' checked' : '') . '> Cho mọi tài khoản dùng Check link &amp; index</label>'
        . '<p class="hint">Mọi lô đều tốn credit Serper của các key ở trên. Tắt mục này thì chỉ quản trị viên dùng được.' . (registration_open() ? ' <b>Lưu ý:</b> trang Cài đặt đang cho người lạ tự tạo tài khoản, bật mục này thì họ cũng dùng được credit Serper.' : '') . '</p>'
        . '<p class="lc-actions"><button class="btn">Lưu</button></p></form></section>';
    $h .= '<section class="panel"><h2>3. Tình trạng</h2><dl class="facts">'
        . '<dt>Truy vấn đã dùng tháng này</dt><dd><b>' . lc_n((int) $use['month']) . '</b></dd>'
        . '<dt>Tổng truy vấn từ trước tới nay</dt><dd>' . lc_n((int) $use['total']) . ' <span class="muted">(' . lc_n((int) $use['checks']) . ' lượt check link)</span></dd>'
        . '<dt>Link đang chờ check</dt><dd>' . lc_n($queue) . '</dd><dt>Link đã hẹn check lại</dt><dd>' . lc_n($planned) . '</dd>'
        . '<dt>Lượt chạy nền gần nhất</dt><dd>' . ($state['last_cron_at'] ? e(lc_dt($state['last_cron_at'])) : '<span class="muted">chưa chạy lần nào</span>') . '</dd></dl>'
        . '<p class="hint">Đang mở trang lô thì công cụ check ngay trong trình duyệt; check tiếp sau khi đóng trang và check lại theo lịch thì cần cron <code>bin/cron.php</code> chạy mỗi phút (dùng chung với phần quét website).</p></section></div>';

    render('Cài đặt Serper', $h, ['nav' => 'settings', 'crumbs' => [['Cài đặt', '/settings']], 'sub' => '<p class="sub">Check link &amp; index hỏi Google qua Serper.dev.</p>']);
}

function do_lc_settings(): never
{
    lc_require_admin();
    $c     = lc_cfg();
    $a     = (string) ($_POST['a'] ?? '');
    $back  = '/settings/serper';
    if ($a === 'save') {
        $c['auto_switch']  = !empty($_POST['auto_switch']) ? 1 : 0;
        $c['gl']           = preg_match('/^[a-z]{2}$/', strtolower((string) ($_POST['gl'] ?? ''))) ? strtolower((string) $_POST['gl']) : 'vn';
        $c['hl']           = preg_match('/^[a-z]{2}(-[a-z]{2})?$/', strtolower((string) ($_POST['hl'] ?? ''))) ? strtolower((string) $_POST['hl']) : 'vi';
        $c['second_query'] = !empty($_POST['second_query']) ? 1 : 0;
        $c['schedule']     = implode(',', lc_schedule(['schedule' => (string) ($_POST['schedule'] ?? '')]));
        $c['cron_chunk']   = max(4, min(40, (int) ($_POST['cron_chunk'] ?? 16)));
        lc_cfg_save($c);
        setting_save('lc_all_users', !empty($_POST['all_users']) ? '1' : '0');
        flash('Đã lưu cài đặt check index.');
        redirect($back);
    }
    if ($a === 'keyadd') {
        $key = trim((string) ($_POST['api_key'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_\-]{16,200}$/', $key)) {
            flash('API key không hợp lệ.', 'err');
            redirect($back);
        }
        foreach ($c['keys'] as $k) {
            if (hash_equals((string) $k['plain'], $key)) {
                flash('Key này đã có trong danh sách (“' . $k['label'] . '”).', 'err');
                redirect($back);
            }
        }
        $id          = 'k' . bin2hex(random_bytes(4));
        $label       = mb_substr(trim((string) ($_POST['label'] ?? '')), 0, 60) ?: 'Tài khoản ' . (count($c['keys']) + 1);
        $c['keys'][] = ['id' => $id, 'label' => $label, 'plain' => $key, 'on' => 1, 'balance' => null, 'rate' => null, 'checked_at' => '', 'status' => '', 'err' => ''];
        $r           = lc_key_refresh($c, $id);
        if (!empty($_POST['use']) || $c['current'] === '' || $c['api_key'] === '') {
            $c['current'] = $id;
        }
        lc_cfg_save($c);
        if ((string) $c['current'] === $id) {
            lc_state_set(['last_error' => '', 'last_error_at' => '', 'paused_until' => '']);
        }
        flash($r['ok'] ? 'Đã thêm “' . $label . '”: còn ' . lc_n((int) $r['balance']) . ' credit.' : 'Đã thêm “' . $label . '” nhưng chưa kiểm tra được credit: ' . $r['err'], $r['ok'] ? 'ok' : 'err');
        redirect($back);
    }
    if ($a === 'checkall') {
        $msgs = [];
        foreach ($c['keys'] as $kk) {
            if ($kk['plain'] === '') {
                continue;
            }
            $r      = lc_key_refresh($c, (string) $kk['id']);
            $msgs[] = ($kk['label'] ?: 'Tài khoản') . ': ' . ($r['ok'] ? lc_n((int) $r['balance']) . ' credit' : $r['err']);
        }
        lc_cfg_save($c);
        flash($msgs ? 'Đã kiểm tra credit. ' . implode(' · ', $msgs) : 'Chưa có tài khoản nào.');
        redirect($back);
    }
    if ($a === 'test') {
        if ($c['api_key'] === '') {
            flash('Nhập API key trước.', 'err');
            redirect($back);
        }
        $r = lc_serper_search(['t' => 'site:backlinkaz.com'], $c)['t'];
        if ($r['ok']) {
            lc_state_set(['last_error' => '', 'last_error_at' => '', 'paused_until' => '']);
            $cur = (string) $c['current'];
            lc_key_refresh($c, $cur);
            lc_cfg_save($c);
            $bal = lc_key_find($c, $cur)['balance'] ?? null;
            flash('Kết nối tốt: Serper trả ' . count($r['links']) . ' kết quả cho truy vấn thử site:backlinkaz.com, tốn ' . (int) $r['credits'] . ' credit' . ($bal !== null ? '; còn ' . lc_n((int) $bal) . ' credit' : '') . '.');
        } else {
            flash('Chưa kết nối được: ' . ($r['fatal'] ? lc_fatal_text($r['err']) : $r['err']), 'err');
        }
        redirect($back);
    }
    $id = (string) ($_POST['key'] ?? '');
    $k  = lc_key_find($c, $id);
    if (!$k) {
        flash('Không tìm thấy tài khoản.', 'err');
        redirect($back);
    }
    $label = $k['label'] ?: 'Tài khoản';
    if ($a === 'check') {
        $r = lc_key_refresh($c, $id);
        lc_cfg_save($c);
        flash($r['ok'] ? '“' . $label . '” còn ' . lc_n((int) $r['balance']) . ' credit.' : '“' . $label . '”: ' . $r['err'], $r['ok'] ? 'ok' : 'err');
    } elseif ($a === 'use') {
        $r            = lc_key_refresh($c, $id);
        $c['current'] = $id;
        lc_cfg_save($c);
        lc_state_set(['last_error' => '', 'last_error_at' => '', 'paused_until' => '']);
        flash('Đang dùng “' . $label . '”' . ($r['ok'] ? ' (còn ' . lc_n((int) $r['balance']) . ' credit).' : '. Chưa kiểm tra được credit: ' . $r['err']), $r['ok'] && $r['balance'] > 0 ? 'ok' : 'err');
    } elseif ($a === 'toggle') {
        foreach ($c['keys'] as &$kk) {
            if ((string) $kk['id'] === $id) {
                $kk['on'] = $kk['on'] ? 0 : 1;
            }
        }
        unset($kk);
        lc_cfg_save($c);
        flash(($k['on'] ? 'Đã tắt' : 'Đã bật') . ' “' . $label . '”.');
    } elseif ($a === 'delete') {
        $c['keys'] = array_values(array_filter($c['keys'], fn($kk) => (string) $kk['id'] !== $id));
        if ((string) $c['current'] === $id) {
            $c['current'] = '';
        }
        lc_cfg_save($c);
        flash('Đã xóa “' . $label . '” khỏi công cụ.');
    }
    redirect($back);
}

/* ---------- Báo cáo công khai gửi khách (không cần đăng nhập, mở bằng link có mã riêng) ---------- */

function page_lc_report(string $token): void
{
    $b = row('SELECT * FROM lc_batches WHERE share_token = ?', [$token]);
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: private, no-store');
    if (!$b) {
        http_response_code(404);
        render('Không tìm thấy báo cáo', '<section class="panel empty"><h1>Không tìm thấy báo cáo</h1><p>Link báo cáo không đúng hoặc đã được tắt. Vui lòng liên hệ BacklinkAZ để nhận link mới.</p></section>', ['public' => true]);
        return;
    }
    $id = (int) $b['id'];
    $s  = lc_stats($id);
    $dl = (string) ($_GET['dl'] ?? '');
    if ($dl === 'xlsx' || $dl === 'csv') {
        $links = rows('SELECT * FROM lc_links WHERE batch_id = ? ORDER BY sort, id', [$id]);
        if ($dl === 'csv') {
            lc_export_csv($b, $links, false, lc_filename($b));
        }
        lc_export_xlsx($b, $links, $s, false, lc_filename($b));
    }
    $v      = (string) ($_GET['v'] ?? '');
    $v      = isset(LC_VERDICTS[$v]) ? $v : '';
    $per    = 500;
    $page   = max(1, (int) ($_GET['p'] ?? 1));
    $w      = 'batch_id = :b' . ($v !== '' ? ' AND verdict = :v' : '');
    $links  = rows("SELECT * FROM lc_links WHERE $w ORDER BY sort, id LIMIT $per OFFSET " . (($page - 1) * $per), ['b' => $id] + ($v !== '' ? ['v' => $v] : []));
    $hasT   = (string) $b['target_domain'] !== '';
    $self   = fn(array $qy = []) => url('/lr/' . $token, $qy);

    $h  = '<div class="reporthead"><div><h1>' . e($b['name']) . '</h1><p class="sub">' . e(implode(' · ', array_filter([
        (string) $b['client'] !== '' ? 'Khách hàng: ' . $b['client'] : '',
        $hasT ? 'Website: ' . $b['target_domain'] : '',
        $s['last'] ? 'Kiểm tra gần nhất: ' . lc_dt($s['last']) . ' (giờ Việt Nam)' : 'Chưa kiểm tra',
        $s['queue'] ? 'Đang kiểm tra ' . lc_n($s['queue']) . ' link' : '',
    ]))) . '</p></div><div class="actions noprint"><a class="btn" href="' . e($self(['dl' => 'xlsx'])) . '">Tải file Excel</a><button type="button" class="btn quiet" onclick="window.print()">In hoặc lưu PDF</button></div></div>';
    $h .= '<div class="kpis"><div><b>' . lc_n($s['total']) . '</b><span>Tổng số link</span></div><div><b>' . lc_n($s['indexed']) . '</b><span>Đã index</span></div><div><b>' . lc_n($s['not_indexed']) . '</b><span>Chưa index</span></div>'
        . '<div><b>' . lc_n($s['dead'] + $s['redirect'] + $s['noindex']) . '</b><span>Link lỗi: ' . lc_n($s['dead']) . ' chết · ' . lc_n($s['redirect']) . ' chuyển hướng · ' . lc_n($s['noindex']) . ' noindex</span></div>'
        . '<div><b>' . ($s['rate'] === null ? '—' : e(str_replace('.', ',', (string) $s['rate'])) . '%') . '</b><span>Tỷ lệ index trên ' . lc_n($s['alive']) . ' link còn sống</span></div></div>';
    $h .= '<div class="toolbar noprint"><nav class="seg-control" aria-label="Lọc theo kết quả">' . lc_tabs_html(fn(?string $vv) => $self(array_filter(['v' => $vv])), $s, $v) . '</nav></div>';
    $h .= '<section class="panel flush"><table class="lc-table"><thead><tr><th class="num">#</th><th>Link</th><th>Mã trạng thái</th><th>Index</th>'
        . ($hasT ? '<th>Link về ' . e($b['target_domain']) . '</th>' : '') . '<th>Ngày kiểm tra</th></tr></thead><tbody>';
    foreach ($links as $i => $l) {
        $note = lc_link_note($l, false); // ghi chú nằm dưới link; trang đích khi chuyển hướng đã có ở cột Mã trạng thái
        $h   .= '<tr><td class="num muted">' . (($page - 1) * $per + $i + 1) . '</td><td class="lc-link">' . lc_link_html((string) $l['url']) . ($note !== '' ? '<small class="cellnote lc-rownote">' . e($note) . '</small>' : '') . '</td>'
            . '<td class="lc-status">' . lc_status_cell($l) . '</td><td class="nowrap">' . lc_vbadge((string) $l['verdict']) . '</td>'
            . ($hasT ? '<td class="nowrap">' . ($l['link_found'] === null ? '<span class="muted">—</span>' : ((int) $l['link_found'] ? 'Có' . ($l['link_rel'] ? ' <small class="muted">' . e($l['link_rel']) . '</small>' : '') : '<span class="muted">Không thấy</span>')) . '</td>' : '')
            . '<td class="nowrap">' . ($l['last_checked_at'] ? e(lc_dt($l['last_checked_at'], 'd/m/Y')) : '<span class="muted">—</span>') . '</td></tr>';
    }
    if (!$links) {
        $h .= '<tr><td colspan="' . (5 + ($hasT ? 1 : 0)) . '" class="muted">Không có link nào ở mục này.</td></tr>';
    }
    $h .= '</tbody></table></section>' . lc_pager($v !== '' ? $s[$v] : $s['total'], $page, $per, fn(int $pg) => $self(array_filter(['v' => $v ?: null, 'p' => $pg > 1 ? $pg : null])));
    $h .= '<p class="hint reportfoot"><b>Cách kiểm tra:</b> từng link được tìm đúng địa chỉ trên Google (toán tử <code>site:</code>). “Đã index” là Google đang có trang này trong kết quả tìm kiếm; “Chưa index” là trang còn hoạt động nhưng Google chưa ghi nhận. Cột Mã trạng thái là mã máy chủ trả về khi mở link (200 là hoạt động, 301 và 302 là chuyển hướng, 404 là không còn tồn tại). Google cập nhật chỉ mục liên tục nên kết quả đúng tại thời điểm kiểm tra ghi ở trên.</p>';
    render($b['name'], $h, ['public' => true]);
}
