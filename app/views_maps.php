<?php
/** Giao diện Quét Google Maps (app/Maps.php). Dùng chung script public/assets/domains.js (các thuộc tính data-dc-*). */
declare(strict_types=1);

function gm_url(int $id, string $more = '', array $query = []): string
{
    return url('/maps/' . $id . $more, $query);
}

/** Người đang đăng nhập và được dùng công cụ, hoặc trang báo chưa được bật. */
function gm_user(): array
{
    $user = require_login();
    if (!gm_allowed($user)) {
        http_response_code(403);
        render('Quét Google Maps', '<section class="panel empty"><h2>Tài khoản của bạn chưa được bật công cụ này</h2><p>Mọi lượt quét đi từ cùng một địa chỉ của máy chủ, nên quản trị viên quyết định ai được dùng.</p></section>', ['nav' => 'mapscan']);
        exit;
    }
    return $user;
}

/** Thông báo chung: Google đang giới hạn máy chủ, hoặc hôm nay đã đủ số lượt gọi. */
/** Dòng lưu ý về việc Google chặn (v0.27.5), dùng ở trang Quét Google Maps và trang lượt quét đang chạy. */
function gm_block_note(): string
{
    return '<p class="hint gm-note"><b>Lưu ý:</b> khi lượt quét bị treo vì Google chặn, hãy bấm <b>Tạm dừng</b> và chạy lại vào ngày hôm sau. Chạy lại sớm dễ bị chặn lâu hơn.</p>';
}

function gm_hold_html(array $user): string
{
    $st = gm_state();
    if (!empty($st['blocked_at'])) {
        $at   = (int) strtotime($st['blocked_at'] . ' UTC');
        $free = $at + 1800;
        $h    = '<div class="flash warn gm-hold" role="status"><p><b>Google đang giới hạn máy chủ từ ' . e(fmt_date((string) $st['blocked_at'])) . '.</b> ' . e((string) ($st['reason'] ?? '')) . '. Mọi lượt quét đã dừng và không tự chạy lại. Nên bấm <b>Tạm dừng</b> ở lượt quét đang chạy và chạy lại vào ngày hôm sau, vì gọi lại sớm dễ bị giới hạn lâu hơn.</p>';
        if ($user['is_admin']) {
            $h .= '<form method="post" action="' . e(url('/maps/admin')) . '">' . csrf_field() . '<input type="hidden" name="action" value="unblock">'
                . (time() < $free ? '<button class="btn quiet" disabled>Chạy tiếp</button> <span class="hint">Bấm được từ ' . e(gmdate('H:i', $free + 7 * 3600)) . '.</span>' : '<button class="btn quiet" data-lc-confirm="Cho các lượt quét chạy tiếp? Nếu Google vẫn giới hạn, công cụ sẽ dừng lại ngay ở lượt gọi đầu tiên.">Chạy tiếp</button>')
                . '</form>';
        } else {
            $h .= '<p class="hint">Quản trị viên là người bấm cho chạy tiếp.</p>';
        }
        return $h . '</div>';
    }
    if (gm_signed()['hold_until'] > time()) {
        return '<div class="flash warn" role="status"><b>Google đang chỉ đưa link có chữ ký</b> (' . GM_SIGNED_LIMIT . ' trang liên tiếp). Câu trả lời của loại link này không ở dạng công cụ đọc được, và công cụ không tìm cách giải mã. Các lượt quét đang nghỉ, tự thử lại lúc ' . e(gmdate('H:i d/m', gm_signed()['hold_until'] + 7 * 3600)) . '.</div>';
    }
    if (gm_calls_today() >= gm_daily_cap()) {
        return '<div class="flash warn" role="status"><b>Hôm nay đã dùng đủ ' . lc_n(gm_daily_cap()) . ' lượt gọi Google</b> (trần mỗi ngày của công cụ). Các lượt quét tự chạy tiếp vào ngày mai.</div>';
    }
    return '';
}

/** Nhãn tình trạng của một lượt quét, có tính tới tình trạng chung. */
function gm_state_badge(array $scan, array $s): string
{
    if ($scan['status'] === 'running') {
        $hold = gm_hold();
        if ($hold === 'blocked') {
            return lc_badge('Chờ: Google đang giới hạn', 'serious');
        }
        if ($hold === 'signed') {
            return lc_badge('Chờ: Google chỉ đưa link có chữ ký', 'neutral');
        }
        if ($hold === 'cap') {
            return lc_badge('Chờ tới ngày mai', 'neutral');
        }
        return lc_badge('Đang quét ' . lc_n($s['cells_done']) . '/' . lc_n($s['cells']) . ' ô', 'warning');
    }
    [$label, $cls] = GM_STATUS[$scan['status']] ?? [$scan['status'], 'neutral'];
    return lc_badge($label, $cls);
}

/** Số phút gần đúng cho $calls lượt gọi. */
function gm_eta(int $calls): string
{
    $min = (int) ceil($calls * gm_gap() / 60);
    return $min < 90 ? lc_n(max(1, $min)) . ' phút' : lc_n((int) round($min / 60)) . ' giờ';
}

/** Hình dáng ranh giới (SVG nhỏ) để người dùng nhận ra đúng khu vực. */
function gm_shape_svg(?array $polys, array $bbox): string
{
    [$s, $w, $n, $e] = $bbox;
    $k  = cos(deg2rad(($s + $n) / 2));
    $bw = max(1e-6, ($e - $w) * $k);
    $bh = max(1e-6, $n - $s);
    $sc = 96 / max($bw, $bh);
    $W  = round($bw * $sc + 4, 1);
    $H  = round($bh * $sc + 4, 1);
    $pt = fn(float $lng, float $lat): string => round(2 + ($lng - $w) * $k * $sc, 1) . ',' . round(2 + ($n - $lat) * $sc, 1);
    $d  = '';
    if ($polys) {
        $total = array_sum(array_map(fn($r) => count($r[0]), $polys));
        $step  = max(1, (int) ceil($total / 500));
        foreach ($polys as $rings) {
            $ring = $rings[0];
            $c    = count($ring);
            if ($c / $step < 4) {
                continue;
            }
            $d .= 'M';
            for ($i = 0; $i < $c; $i += $step) {
                $d .= $pt($ring[$i][0], $ring[$i][1]) . ' ';
            }
            $d .= 'Z';
        }
    }
    if ($d === '') {
        $d = 'M' . $pt($w, $s) . ' ' . $pt($e, $s) . ' ' . $pt($e, $n) . ' ' . $pt($w, $n) . ' Z';
    }
    return '<svg class="gm-shape" viewBox="0 0 ' . $W . ' ' . $H . '" width="' . $W . '" height="' . $H . '" aria-hidden="true"><path d="' . $d . '" fill="#e6edfd" stroke="#1e40af" stroke-width="1" stroke-linejoin="round" fill-rule="evenodd"/></svg>';
}

/** Dòng thống kê cho quản trị viên: số trang Google Maps đã mở theo mức zoom, bao nhiêu trang đưa link có chữ ký. */
function gm_pages_html(): string
{
    $parts = [];
    foreach (gm_pages() as $zoom => [$plain, $signed]) {
        $parts[] = 'zoom ' . (int) $zoom . ': ' . lc_n((int) $plain) . ' không chữ ký, ' . lc_n((int) $signed) . ' có chữ ký';
    }
    if (!$parts) {
        return '';
    }
    return '<p class="hint">Trang Google Maps đã mở, theo link dữ liệu mà trang đưa ra: ' . e(implode(' · ', $parts)) . '.'
        . (gm_signed()['bad_until'] > time() ? ' Trang đưa link có chữ ký bị bỏ qua, vì câu trả lời của loại link này không ở dạng công cụ đọc được.' : '') . '</p>';
}

/* ---------- Danh sách lượt quét, tạo lượt quét ---------- */

function page_gm_list(): void
{
    $user  = gm_user();
    $per   = 30;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $total = (int) val('SELECT COUNT(*) FROM gm_scans WHERE user_id = ?', [$user['id']]);
    $list  = rows('SELECT id, user_id, name, note, area, area_kind, keywords, status, reason, calls, em_batches, created_at FROM gm_scans WHERE user_id = ? ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$user['id']]);
    $h     = '<p class="hint lc-intro">Chọn một khu vực (tỉnh, thành phố, quốc gia) và từ khóa hoặc danh mục. Công cụ chia khu vực thành lưới ô, hỏi Google Maps từng ô, gộp địa điểm trùng rồi lọc theo ranh giới lấy từ OpenStreetMap. Mỗi địa điểm có <b>tên</b>, <b>danh mục</b>, <b>số điện thoại</b>, <b>website</b>, <b>số sao</b>, <b>số đánh giá</b> và <b>địa chỉ</b>; website gửi được sang Tìm email website để lấy <b>email</b>. Miễn phí, không cần API. Công cụ hỏi chậm, cách ' . e(gm_num(gm_gap(), 1)) . ' giây một lượt, và dừng hẳn khi Google báo giới hạn.</p>' . gm_block_note();
    $h    .= gm_hold_html($user);
    $h    .= '<section class="panel" id="new"><h2>Tạo lượt quét</h2><form method="post" action="' . e(url('/maps')) . '">' . csrf_field()
        . '<div class="lc-grid"><label>Khu vực<input name="area" required maxlength="120" value="' . e((string) ($_GET['area'] ?? '')) . '" placeholder="Ví dụ: Nghệ An · Đà Nẵng · Việt Nam"><span class="hint">Tên tỉnh, thành phố, phường xã hoặc quốc gia. Bước sau bạn chọn đúng khu vực trong danh sách tìm được.</span></label>'
        . '<label>Ngôn ngữ kết quả<select name="lang"><option value="vi">Tiếng Việt</option><option value="en"' . (($_GET['lang'] ?? '') === 'en' ? ' selected' : '') . '>English</option></select><span class="hint">Tên danh mục và địa chỉ hiện theo ngôn ngữ này.</span></label></div>'
        . '<label>Từ khóa hoặc danh mục, mỗi dòng một từ (tối đa ' . GM_MAX_KEYWORDS . ')<textarea name="keywords" rows="4" required spellcheck="false" placeholder="nha khoa&#10;phòng khám răng hàm mặt">' . e((string) ($_GET['kw'] ?? '')) . '</textarea>'
        . '<span class="hint">Gõ như khi tìm trên Google Maps. Mỗi từ khóa quét trọn khu vực một lần, nên số lượt gọi tăng theo số từ khóa.</span></label>'
        . '<div class="lc-grid"><label>Tên lượt quét<input name="name" maxlength="150" placeholder="Có thể để trống"></label><label>Ghi chú<input name="note" maxlength="300" placeholder="Có thể để trống"></label></div>'
        . '<p class="hint">Chỉ lấy thông tin doanh nghiệp tự công bố trên Google Maps. Dùng để liên hệ, chăm sóc khách hàng; không gửi tin hàng loạt khi chưa được đồng ý.</p>'
        . '<p class="lc-actions"><button class="btn">Tìm khu vực</button></p></form></section>';

    $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Các lượt quét <span class="muted">(' . lc_n($total) . ')</span></h2></div><table class="lc-list"><thead><tr><th>Ngày tạo</th><th>Lượt quét</th><th class="num">Địa điểm</th><th class="num">Có điện thoại</th><th class="num">Có website</th><th class="num">Lượt gọi</th><th>Tình trạng</th></tr></thead><tbody>';
    foreach ($list as $b) {
        $s  = gm_stats($b);
        $h .= '<tr><td class="nowrap">' . e(lc_dt($b['created_at'], 'd/m/Y')) . '</td><td class="lc-name"><a href="' . e(gm_url((int) $b['id'])) . '"><b>' . e($b['name']) . '</b></a>'
            . '<small class="cellnote">' . e(short((string) $b['area'], 70)) . ' · ' . e(short(str_replace("\n", ', ', (string) $b['keywords']), 60)) . '</small></td>'
            . '<td class="num"><b class="goodnum">' . lc_n($s['in']) . '</b></td><td class="num">' . lc_n($s['phone']) . '</td><td class="num">' . lc_n($s['web']) . '</td><td class="num">' . lc_n((int) $b['calls']) . '</td><td class="nowrap">' . gm_state_badge($b, $s) . '</td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="7" class="muted">Chưa có lượt quét nào. Nhập khu vực và từ khóa ở ô phía trên để bắt đầu.</td></tr>';
    }
    $h .= '</tbody></table></section>' . lc_pager($total, $page, $per, fn(int $p) => url('/maps', $p > 1 ? ['p' => $p] : []));

    if ($user['is_admin']) {
        $h .= '<details class="panel gm-admin" id="admin"><summary><b>Cài đặt của quản trị viên</b> <span class="muted">· hôm nay đã gọi ' . lc_n(gm_calls_today()) . '/' . lc_n(gm_daily_cap()) . ' lượt</span></summary><form method="post" action="' . e(url('/maps/admin')) . '">' . csrf_field() . '<input type="hidden" name="action" value="save">'
            . '<div class="lc-grid"><label>Giãn cách giữa hai lượt gọi (giây)<input type="number" name="gap" min="3" max="120" step="0.5" value="' . e(gm_num(gm_gap(), 1)) . '"><span class="hint">Ít nhất 3 giây. Giãn càng dài càng ít khi bị Google giới hạn.</span></label>'
            . '<label>Trần số lượt gọi mỗi ngày<input type="number" name="cap" min="100" max="50000" step="100" value="' . gm_daily_cap() . '"><span class="hint">Tính chung mọi lượt quét của mọi tài khoản.</span></label></div>'
            . '<p class="hint">Cách gọi Google đang dùng: ' . (gm_tpl_on() ? '<b>dựng yêu cầu từ mẫu không có chữ ký</b> (1 lượt gọi mỗi trang kết quả, mẫu giữ tối đa 6 giờ).' : '<b>chỉ gọi đúng nguyên văn link của từng trang Google Maps</b> (2 lượt gọi mỗi ô, không lật trang) tới ' . e(gmdate('H:i d/m', gm_tpl_mode()['off_until'] + 7 * 3600)) . ', vì Google vừa từ chối yêu cầu dựng từ mẫu.') . '</p>'
            . gm_pages_html()
            . '<label class="chk"><input type="checkbox" name="all_users" value="1"' . (setting('gm_all_users') === '1' ? ' checked' : '') . '> Cho mọi tài khoản dùng Quét Google Maps (mặc định chỉ quản trị viên)</label>'
            . '<p class="lc-actions"><button class="btn quiet">Lưu cài đặt</button></p></form></details>';
    }
    render('Quét Google Maps', $h, ['nav' => 'mapscan', 'tool' => 'mapscan', 'crumbs' => [['Khách hàng', '/tools']], 'js' => 'domains.js',
        'sub' => '<p class="sub">Gom địa điểm trên Google Maps theo khu vực và từ khóa: tên, điện thoại, website, email, số sao.</p>']);
}

/** Bước 1: tìm khu vực trên OpenStreetMap rồi chuyển sang trang chọn. */
function do_gm_lookup(): never
{
    $user = gm_user();
    $area = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($_POST['area'] ?? ''))), 0, 120);
    $raw  = mb_substr((string) ($_POST['keywords'] ?? ''), 0, 4000);
    $kws  = gm_keywords($raw);
    $lang = ($_POST['lang'] ?? '') === 'en' ? 'en' : 'vi';
    $back = ['area' => $area, 'kw' => implode("\n", $kws), 'lang' => $lang === 'en' ? 'en' : null];
    session_release();
    if ($area === '' || !$kws) {
        flash('Cần nhập khu vực và ít nhất một từ khóa (mỗi từ khóa tối đa 80 ký tự).', 'err');
        redirect('/maps', array_filter($back));
    }
    if ((int) val("SELECT COUNT(*) FROM gm_scans WHERE user_id = ? AND status = 'running'", [$user['id']]) >= 5) {
        flash('Bạn đang có 5 lượt quét chạy cùng lúc. Hãy chờ một lượt xong hoặc tạm dừng bớt.', 'err');
        redirect('/maps', array_filter($back));
    }
    [$cands, $err] = gm_geocode($area);
    $cands = array_values(array_filter($cands, fn($c) => $c['zoom'] > 0));
    if (!$cands) {
        flash($err !== '' ? $err : 'Khu vực này quá rộng để quét một lần. Hãy chia theo từng tỉnh hoặc từng vùng.', 'err');
        redirect('/maps', array_filter($back));
    }
    $token = gm_draft_save((int) $user['id'], ['area' => $area, 'keywords' => $kws, 'lang' => $lang,
        'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150), 'note' => mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300), 'cands' => $cands]);
    redirect('/maps/new', ['t' => $token]);
}

/** Bước 2: chọn đúng khu vực trong các kết quả OpenStreetMap, xem số ô và thời gian ước tính. */
function page_gm_pick(): void
{
    $user  = gm_user();
    $token = (string) ($_GET['t'] ?? '');
    $d     = gm_draft($token, (int) $user['id']);
    if (!$d) {
        flash('Phiên chọn khu vực đã hết hạn. Hãy nhập lại khu vực.', 'err');
        redirect('/maps');
    }
    $nk = count($d['keywords']);
    $h  = gm_hold_html($user) . '<section class="panel"><h2>Chọn đúng khu vực</h2><p class="hint">OpenStreetMap tìm được ' . count($d['cands']) . ' khu vực tên “' . e($d['area']) . '”. Hình bên cạnh là ranh giới của từng khu vực. Từ khóa: <b>' . e(implode(', ', $d['keywords'])) . '</b>.</p>'
        . '<form method="post" action="' . e(url('/maps/new')) . '">' . csrf_field() . '<input type="hidden" name="t" value="' . e($token) . '"><div class="gm-cands">';
    $first = true;
    foreach ($d['cands'] as $i => $c) {
        $cells = count($c['cells']) * $nk;
        $calls = $cells * gm_calls_per_cell();
        $over  = $cells > GM_MAX_CELLS;
        $h    .= '<label class="gm-cand' . ($over ? ' off' : '') . '"><input type="radio" name="pick" value="' . $i . '"' . ($over ? ' disabled' : ($first ? ' checked' : '')) . ' required>' . gm_shape_svg($c['polys'], $c['bbox'])
            . '<span class="gm-cand-text"><b>' . e($c['name']) . '</b><small>' . e($c['kind']) . ' · khoảng ' . lc_n((int) round($c['km2'])) . ' km²' . ($c['polys'] ? '' : ' · không có ranh giới, dùng khung chữ nhật') . '</small>'
            . '<small>' . ($over ? 'Quá rộng với ' . $nk . ' từ khóa (' . lc_n($cells) . ' ô). Hãy bớt từ khóa hoặc chia theo vùng.'
                : 'Lưới ban đầu ' . lc_n(count($c['cells'])) . ' ô' . ($nk > 1 ? ' × ' . $nk . ' từ khóa' : '') . (gm_calls_per_cell() > 1 ? ', mỗi ô 2 lượt gọi' : '') . ' = ít nhất ' . lc_n($calls) . ' lượt gọi, khoảng ' . e(gm_eta($calls)) . '. Khu đông địa điểm được chia nhỏ thêm nên thường cần gấp 2 đến 5 lần.') . '</small></span></label>';
        $first = $first && $over;
    }
    $h .= '</div><p class="lc-actions"><button class="btn"' . ($first ? ' disabled' : '') . '>Bắt đầu quét</button> <a class="btn quiet" href="' . e(url('/maps', array_filter(['area' => $d['area'], 'kw' => implode("\n", $d['keywords']), 'lang' => $d['lang'] === 'en' ? 'en' : null]))) . '#new">Nhập lại khu vực</a></p>'
        . '<p class="hint">Không thấy khu vực cần tìm? Hãy nhập rõ hơn, ví dụ “Vinh, Nghệ An” hoặc thêm tên quốc gia. Ranh giới © những người đóng góp cho OpenStreetMap.</p></form></section>';
    render('Chọn khu vực', $h, ['nav' => 'mapscan', 'tool' => 'mapscan', 'crumbs' => [['Khách hàng', '/tools'], ['Quét Google Maps', '/maps']], 'js' => 'domains.js']);
}

function do_gm_create(): never
{
    $user  = gm_user();
    $token = (string) ($_POST['t'] ?? '');
    $d     = gm_draft($token, (int) $user['id']);
    $c     = $d['cands'][(int) ($_POST['pick'] ?? -1)] ?? null;
    if (!$d || !$c || !ctype_digit((string) ($_POST['pick'] ?? ''))) {
        flash('Phiên chọn khu vực đã hết hạn hoặc chưa chọn khu vực. Hãy nhập lại.', 'err');
        redirect('/maps');
    }
    if (!$c['cells'] || count($c['cells']) * count($d['keywords']) > GM_MAX_CELLS) {
        flash('Khu vực này quá rộng với số từ khóa đã nhập. Hãy bớt từ khóa hoặc chia theo vùng.', 'err');
        redirect('/maps/new', ['t' => $token]);
    }
    $short = trim(explode(',', (string) $c['name'])[0]);
    $name  = $d['name'] !== '' ? $d['name'] : mb_substr($d['keywords'][0] . (count($d['keywords']) > 1 ? ' +' . (count($d['keywords']) - 1) : '') . ' · ' . $short, 0, 150);
    $id    = gm_create((int) $user['id'], $name, $d['note'] !== '' ? $d['note'] : null, $c, $d['keywords'], (string) $d['lang']);
    q('DELETE FROM gm_drafts WHERE token = ?', [$token]);
    flash('Đã tạo lượt quét với ' . lc_n(count($c['cells']) * count($d['keywords'])) . ' ô ban đầu. Đang quét…');
    redirect('/maps/' . $id);
}

/** Quản trị viên: cho chạy tiếp sau khi Google giới hạn, hoặc lưu cài đặt. */
function do_gm_admin(): never
{
    $user = require_login();
    if (!$user['is_admin']) {
        http_response_code(403);
        exit('Chỉ quản trị viên được đổi cài đặt.');
    }
    if (($_POST['action'] ?? '') === 'unblock') {
        $st = gm_state();
        if (!empty($st['blocked_at']) && time() < (int) strtotime($st['blocked_at'] . ' UTC') + 1800) {
            flash('Chưa đủ 30 phút từ lúc Google giới hạn. Hãy chờ thêm.', 'err');
        } else {
            gm_meta_set('gm:state', null);
            cache_set('gm:tpl:vi', null);
            cache_set('gm:tpl:en', null);
            flash('Các lượt quét sẽ chạy tiếp. Nếu Google vẫn giới hạn, công cụ dừng lại ngay ở lượt gọi đầu tiên.');
        }
        redirect('/maps');
    }
    setting_save('gm_gap', gm_num(max(3.0, min(120.0, (float) ($_POST['gap'] ?? 5))), 1));
    setting_save('gm_daily_cap', (string) max(100, min(50000, (int) ($_POST['cap'] ?? 5000))));
    setting_save('gm_all_users', empty($_POST['all_users']) ? '0' : '1');
    flash('Đã lưu cài đặt Quét Google Maps.');
    redirect('/maps');
}

/* ---------- Trang một lượt quét ---------- */

function gm_kpis_html(array $scan, array $s): string
{
    $k = fn(string $label, string $v, string $sub, string $cls = ''): string => '<div><span>' . e($label) . '</span><b' . ($cls ? ' class="' . $cls . '"' : '') . '>' . $v . '</b><small>' . e($sub) . '</small></div>';
    return '<div class="kpis kpis-big">'
        . $k('Địa điểm trong khu vực', lc_n($s['in']), $s['out'] ? lc_n($s['out']) . ' địa điểm ngoài ranh giới' : ' ', 'goodnum')
        . $k('Có số điện thoại', lc_n($s['phone']), $s['in'] ? round(100 * $s['phone'] / $s['in']) . '% số địa điểm' : ' ')
        . $k('Có website riêng', lc_n($s['web']), lc_n($s['domains']) . ' tên miền khác nhau')
        . $k('Có email', lc_n($s['email']), gm_em_ids($scan) ? ($s['em_wait'] ? 'đang tìm, còn ' . lc_n($s['em_wait']) . ' website' : 'đã tìm xong') : 'chưa tìm email')
        . $k('Lượt gọi Google', lc_n((int) $scan['calls']), lc_n($s['cells_done']) . '/' . lc_n($s['cells']) . ' ô đã quét')
        . '</div>';
}

/** Các ô của một dòng địa điểm. */
function gm_row_html(array $p, array $mails, int $no): string
{
    $cats = (string) $p['cats'] !== '' ? '<small class="cellnote">' . e(short((string) $p['cats'], 70)) . '</small>' : '';
    $tel  = (string) $p['phone'] !== '' ? '<a href="tel:' . e($p['phone']) . '">' . e(em_phone_fmt((string) $p['phone'])) . '</a>' : ((string) $p['phone_intl'] !== '' ? e($p['phone_intl']) : '<span class="muted">—</span>');
    if ((string) $p['website'] === '') {
        $web = '<span class="muted">Chưa có</span>';
    } else {
        $label = (int) $p['own_site'] ? (string) $p['domain'] : ((string) $p['domain'] !== '' ? (string) $p['domain'] : 'Mở link');
        $web   = '<a href="' . e($p['website']) . '" target="_blank" rel="noopener noreferrer nofollow">' . e(short($label, 34)) . '</a>' . ((int) $p['own_site'] ? '' : '<small class="cellnote">không phải website riêng</small>');
    }
    $m = $mails[(string) $p['domain']] ?? null;
    if (!(int) $p['own_site'] || !$m) {
        $eml = '<span class="muted">—</span>';
    } elseif ($m['emails']) {
        $eml = implode('', array_map(fn($x) => '<div class="em-mail"><a href="mailto:' . e($x) . '">' . e($x) . '</a></div>', array_slice($m['emails'], 0, 4))) . (count($m['emails']) > 4 ? '<small class="cellnote">và ' . (count($m['emails']) - 4) . ' email khác</small>' : '');
    } else {
        $eml = '<span class="muted">' . e(['pending' => 'Đang tìm…', 'error' => 'Không mở được website'][$m['status']] ?? 'Không thấy email') . '</span>';
    }
    $star = $p['rating'] !== null ? '<b>' . e(number_format((float) $p['rating'], 1, ',', '.')) . '</b> <span class="gm-star" aria-hidden="true">★</span><small class="cellnote">' . lc_n((int) $p['reviews']) . ' đánh giá</small>' : '<span class="muted">—</span>';
    return '<td class="num muted dc-no">' . $no . '</td>'
        . '<td class="gm-name"><a href="' . e(gm_place_url($p)) . '" target="_blank" rel="noopener noreferrer nofollow"><b>' . e($p['name']) . '</b></a>' . $cats . '</td>'
        . '<td class="nowrap">' . $tel . '</td><td class="gm-web">' . $web . '</td><td class="gm-mails">' . $eml . '</td>'
        . '<td class="nowrap gm-rate" data-v="' . e((string) ($p['rating'] ?? '')) . '">' . $star . '</td><td class="gm-addr">' . e((string) $p['address']) . (!(int) $p['inside'] && ($p['out_m'] ?? null) !== null ? '<small class="cellnote">Cách ranh giới ' . e(gm_dist_text((int) $p['out_m'])) . '</small>' : '') . '</td>';
}

/** Cách đang xem bảng kết quả, đọc từ địa chỉ: ['v', 'sort', 's', 'kw']. */
function gm_view(array $kws): array
{
    return [
        'v'    => in_array($_GET['v'] ?? '', ['web', 'noweb', 'phone', 'email', 'out', 'far'], true) ? (string) $_GET['v'] : '',
        'sort' => in_array($_GET['sort'] ?? '', ['reviews', 'rating', 'name'], true) ? (string) $_GET['sort'] : '',
        's'    => mb_substr(trim((string) ($_GET['s'] ?? '')), 0, 80),
        'kw'   => isset($_GET['kw']) && ctype_digit((string) $_GET['kw']) && (int) $_GET['kw'] < count($kws) ? (int) $_GET['kw'] : -1,
    ];
}

/** Tham số địa chỉ của một cách xem (bỏ giá trị mặc định), có thể ghi đè vài tham số. */
function gm_view_query(array $view, array $over = []): array
{
    return array_filter(array_merge(['v' => $view['v'], 'sort' => $view['sort'], 's' => $view['s'], 'kw' => $view['kw'] >= 0 ? (string) $view['kw'] : ''], $over), fn($x) => $x !== '' && $x !== null);
}

/** Phần đầu trang lượt quét, được làm mới sau mỗi lượt gọi: số liệu, khối tìm email, các tab lọc. */
function gm_head_html(array $scan, array $s, array $view): string
{
    $id    = (int) $scan['id'];
    $h     = gm_kpis_html($scan, $s);
    $sent  = 0;
    $emIds = gm_em_ids($scan);
    if ($emIds) {
        $sent = (int) val("SELECT COUNT(DISTINCT p.domain) FROM gm_places p WHERE p.scan_id = ? AND p.inside = 1 AND p.own_site = 1 AND EXISTS (SELECT 1 FROM em_items i WHERE i.batch_id IN (" . implode(',', $emIds) . ') AND i.site = p.domain)', [$id]);
    }
    $todo = max(0, $s['domains'] - $sent);
    $h   .= '<section class="panel gm-email"><div><b>Email của các website</b><p class="hint">'
        . ($s['domains'] === 0 ? 'Chưa có địa điểm nào có website riêng.' : ($todo ? 'Còn ' . lc_n($todo) . ' website chưa tìm email. Công cụ mở trang chủ và trang liên hệ của từng website (mỗi lần tối đa ' . lc_n(EM_MAX_SITES) . ' website).' : 'Mọi website của lượt quét đã được gửi đi tìm email.'))
        . ($emIds ? ' Lô đã tạo: ' . implode(', ', array_map(fn($b) => '<a href="' . e(em_url($b)) . '">#' . $b . '</a>', $emIds)) . '.' : '') . '</p></div>'
        . ($todo ? '<form method="post" action="' . e(gm_url($id, '/emails')) . '">' . csrf_field() . '<button class="btn">Tìm email cho ' . lc_n(min($todo, EM_MAX_SITES)) . ' website</button></form>' : '') . '</section>';
    $v   = $view['v'];
    $tab = fn(string $key, string $label, int $c): string => '<a href="' . e(gm_url($id, '', gm_view_query($view, ['v' => $key]))) . '"' . ($v === $key ? ' class="on" aria-current="page"' : '') . '>' . e($label) . ' <span>' . lc_n($c) . '</span></a>';
    $isOut  = $v === 'out' || $v === 'far';
    $outTab = $s['out'] || $isOut ? '<a href="' . e(gm_url($id, '', gm_view_query($view, ['v' => 'out']))) . '"' . ($isOut ? ' class="on" aria-current="page"' : '') . '>Ngoài khu vực <span>' . lc_n($s['out']) . '</span></a>' : '';
    $h .= '<div class="toolbar gm-tabs"><nav class="seg-control" aria-label="Lọc địa điểm">' . $tab('', 'Trong khu vực', $s['in']) . $tab('web', 'Có website', $s['web']) . $tab('noweb', 'Chưa có website', $s['noweb']) . $tab('phone', 'Có điện thoại', $s['phone'])
        . ($emIds ? $tab('email', 'Có email', $s['email']) : '') . $outTab . '</nav></div>';
    if ($isOut) {
        // v0.27.4: giải thích mục này và tách nhóm sát ranh giới khỏi nhóm ở xa
        $h .= '<section class="panel gm-out"><p class="hint">Các địa điểm ở mục này do Google trả về kèm nhưng nằm ngoài ranh giới khu vực quét. Ô sát ranh giới có một phần đất của nơi bên cạnh; ở ô ít kết quả, Google có thể thêm cả địa điểm ở rất xa. '
            . 'Chúng không được tính vào kết quả, không được gửi đi tìm email, và chỉ có trong tệp xuất khi bạn xuất từ chính mục này.</p>'
            . '<nav class="seg-control" aria-label="Khoảng cách tới ranh giới">' . $tab('out', 'Sát ranh giới (trong ' . gm_dist_text(GM_NEAR_M) . ')', $s['near']) . $tab('far', 'Ở xa', $s['far']) . '</nav></section>';
    }
    return $h;
}

function gm_label(array $scan, array $s): string
{
    return 'Đang quét: ' . lc_n($s['cells_done']) . '/' . lc_n($s['cells']) . ' ô · ' . lc_n($s['in']) . ' địa điểm · ' . lc_n((int) $scan['calls']) . ' lượt gọi';
}

function page_gm_scan(int $id): void
{
    $user = gm_user();
    $scan = gm_scan($id);
    $s    = gm_stats($scan);
    $kws  = explode("\n", (string) $scan['keywords']);
    $view = gm_view($kws);
    ['v' => $v, 'sort' => $sort, 's' => $qs, 'kw' => $kw] = $view;
    $per  = 200;
    $page = max(1, (int) ($_GET['p'] ?? 1));
    [$w, $wp] = gm_filter($scan, $v, $qs, $kw);
    $n      = (int) val('SELECT COUNT(*) FROM gm_places WHERE scan_id = ?' . $w, [$id, ...$wp]);
    $places = rows('SELECT * FROM gm_places WHERE scan_id = ?' . $w . ' ORDER BY ' . gm_order($sort) . " LIMIT $per OFFSET " . (($page - 1) * $per), [$id, ...$wp]);
    $mails  = gm_emails($scan, array_column($places, 'domain'));
    $link   = fn(array $over = []): string => gm_url($id, '', gm_view_query($view, $over));
    $hold   = gm_hold();
    $live   = $scan['status'] === 'running' && $hold === '';

    $h = gm_hold_html($user);
    if ($live) {
        $h .= '<div class="panel scan" data-dc-run="' . e(gm_url($id, '/tick', gm_view_query($view))) . '" data-csrf="' . e(csrf_token()) . '" data-dc-idle="Lượt quét vẫn chạy nền mỗi phút. Tải lại trang sau ít phút để xem kết quả mới."><div class="scanhead"><b data-dc-text>' . e(gm_label($scan, $s)) . '…</b>'
            . '<form method="post" action="' . e(gm_url($id, '/pause')) . '">' . csrf_field() . '<button class="btn quiet">Tạm dừng</button></form></div>'
            . '<div class="bar"><span data-dc-fill style="width:' . e(number_format($s['cells'] ? 100 * $s['cells_done'] / $s['cells'] : 0, 1, '.', '')) . '%"></span></div>'
            . '<p class="hint">Công cụ gọi Google Maps cách ' . e(gm_num(gm_gap(), 1)) . ' giây một lượt. Ô đông địa điểm được chia thành 4 ô nhỏ hơn, nên tổng số ô tăng dần trong lúc quét. Đóng trang thì công cụ vẫn chạy nền mỗi phút.</p>' . gm_block_note() . '<p class="flash warn" data-dc-error hidden></p></div>';
    } elseif ($scan['status'] === 'running' && $hold === 'blocked') {
        $h .= '<div class="panel scan"><div class="scanhead"><b>Lượt quét đang đứng yên vì Google giới hạn · còn ' . lc_n($s['pending']) . ' ô chưa quét</b>'
            . '<form method="post" action="' . e(gm_url($id, '/pause')) . '">' . csrf_field() . '<button class="btn quiet">Tạm dừng</button></form></div>'
            . '<p class="hint">Nên bấm Tạm dừng và chạy lại vào ngày hôm sau: quản trị viên bấm Chạy tiếp ở thông báo phía trên, rồi bấm Quét tiếp ở lượt quét này. Kết quả đã có vẫn giữ nguyên.</p></div>';
    } elseif ($scan['status'] === 'paused' || $scan['status'] === 'failed') {
        $h .= '<div class="panel scan"><div class="scanhead"><b>' . ($scan['status'] === 'failed' ? 'Lượt quét dừng vì lỗi' : 'Lượt quét đang tạm dừng') . ' · còn ' . lc_n($s['pending']) . ' ô chưa quét</b>'
            . '<form method="post" action="' . e(gm_url($id, '/resume')) . '">' . csrf_field() . '<button class="btn">' . ($scan['status'] === 'failed' ? 'Thử lại' : 'Quét tiếp') . '</button></form></div>'
            . ((string) $scan['reason'] !== '' ? '<p class="hint">' . e((string) $scan['reason']) . '</p>' : '') . '</div>';
    } elseif ($scan['status'] === 'done' && $s['cells_err']) {
        $h .= '<div class="panel scan"><div class="scanhead"><b>Đã quét xong, còn ' . lc_n($s['cells_err']) . ' ô không lấy được dữ liệu sau 3 lần thử</b>'
            . '<form method="post" action="' . e(gm_url($id, '/retry')) . '">' . csrf_field() . '<button class="btn quiet">Quét lại các ô lỗi</button></form></div></div>';
    }
    $h .= '<div data-dc-kpis>' . gm_head_html($scan, $s, $view) . '</div>';
    $sorts = '';
    foreach (['' => 'Thứ tự tìm thấy', 'reviews' => 'Nhiều đánh giá nhất', 'rating' => 'Số sao cao nhất', 'name' => 'Tên A → Z'] as $key => $label) {
        $sorts .= '<option value="' . e($link(['sort' => $key, 'p' => null])) . '"' . ($sort === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $kwSel = '';
    if (count($kws) > 1) {
        $kwSel = '<label class="dc-sort' . ($kw >= 0 ? ' on' : '') . '">Từ khóa <select data-dc-go aria-label="Lọc theo từ khóa"><option value="' . e($link(['kw' => '', 'p' => null])) . '">Tất cả</option>';
        foreach ($kws as $i => $name) {
            $kwSel .= '<option value="' . e($link(['kw' => (string) $i, 'p' => null])) . '"' . ($kw === $i ? ' selected' : '') . '>' . e($name) . '</option>';
        }
        $kwSel .= '</select></label>';
    }
    $h .= '<div class="toolbar gm-toolbar"><div class="dc-pick">' . $kwSel . '<label class="dc-sort">Xếp theo <select data-dc-go>' . $sorts . '</select></label>'
        . '<form method="get" class="search" action="' . e(gm_url($id)) . '"><input type="search" name="s" value="' . e($qs) . '" placeholder="Tìm tên, địa chỉ, số điện thoại" aria-label="Tìm trong kết quả">'
        . ($v !== '' ? '<input type="hidden" name="v" value="' . e($v) . '">' : '') . ($sort !== '' ? '<input type="hidden" name="sort" value="' . e($sort) . '">' : '') . ($kw >= 0 ? '<input type="hidden" name="kw" value="' . $kw . '">' : '') . '<button class="btn quiet">Tìm</button></form></div></div>';

    // Dòng mới tự thêm vào cuối bảng khi đang xem mặc định (trang 1, không lọc, thứ tự tìm thấy)
    $append = $live && $v === '' && $sort === '' && $qs === '' && $kw < 0 && $page === 1 && count($places) < $per;
    $h .= '<section class="panel flush gm-tablewrap"><table class="lc-table gm-table"><thead><tr><th class="num">#</th><th>Địa điểm</th><th>Điện thoại</th><th>Website</th><th>Email</th><th>Số sao</th><th>Địa chỉ</th></tr></thead><tbody' . ($append ? ' data-dc-append' : '') . '>';
    foreach ($places as $i => $p) {
        $no = ($page - 1) * $per + $i + 1;
        $h .= '<tr data-dc-row="' . (int) $p['id'] . '" data-no="' . $no . '">' . gm_row_html($p, $mails, $no) . '</tr>';
    }
    if (!$places) {
        $h .= '<tr><td colspan="7" class="muted">' . ($live && $v === '' && $qs === '' ? 'Chưa có địa điểm nào. Kết quả hiện dần trong lúc quét.' : 'Không có địa điểm nào ở mục này.') . '</td></tr>';
    }
    $h .= '</tbody></table></section>' . lc_pager($n, $page, $per, fn(int $pg) => $link(['p' => $pg > 1 ? (string) $pg : null]));

    $h .= '<div class="cols lc-manage"><section class="panel"><h2>Thông tin lượt quét</h2><form method="post" action="' . e(gm_url($id, '/update')) . '">' . csrf_field() . '<label>Tên lượt quét<input name="name" value="' . e($scan['name']) . '" maxlength="150" required></label><label>Ghi chú<input name="note" value="' . e((string) $scan['note']) . '" maxlength="300"></label><p class="lc-actions"><button class="btn quiet">Lưu</button></p></form></section>'
        . '<section class="panel"><h2>Cách quét</h2><ul class="gm-facts"><li>Khu vực: <b>' . e((string) $scan['area']) . '</b> (' . e((string) $scan['area_kind']) . ')</li><li>Từ khóa: ' . e(implode(', ', $kws)) . '</li>'
        . '<li>Lưới bắt đầu ở mức zoom ' . (int) $scan['zoom'] . ', ô nhỏ nhất ở mức ' . (GM_MAX_ZOOM + ((int) $scan['paging'] ? 0 : 2)) . '</li><li>' . ((int) $scan['paging'] && gm_tpl_on() ? 'Ô còn nhiều kết quả: lật trang khi có mẫu không chữ ký, nếu không thì chia 4' : 'Không lật trang được ở lượt này, công cụ chỉ chia ô') . '</li>'
        . ($s['cells_err'] ? '<li>' . lc_n($s['cells_err']) . ' ô không lấy được dữ liệu</li>' : '') . '</ul></section></div>';
    $h .= '<section class="panel foot"><span class="hint">Dữ liệu là thông tin doanh nghiệp tự công bố trên Google Maps tại thời điểm quét. Ranh giới khu vực © những người đóng góp cho OpenStreetMap. Địa điểm sát ranh giới có thể bị xếp nhầm vào mục Ngoài khu vực.</span><form method="post" action="' . e(gm_url($id, '/delete')) . '" data-confirm="Xóa lượt quét “' . e($scan['name']) . '” cùng toàn bộ địa điểm?">' . csrf_field() . '<button class="textbtn danger">Xóa lượt quét</button></form></section>';

    $sub     = '<p class="sub">' . implode(' · ', array_filter([e(short((string) $scan['area'], 80)), 'Tạo ' . e(lc_dt($scan['created_at'])), $scan['finished_at'] ? 'Xong ' . e(lc_dt($scan['finished_at'])) : '', (string) $scan['note'] !== '' ? e((string) $scan['note']) : ''])) . '</p>';
    $exq     = array_filter(['v' => $v, 'kw' => $kw >= 0 ? (string) $kw : '', 's' => $qs], fn($x) => $x !== '');
    $actions = '<a class="btn quiet" href="' . e(gm_url($id, '/export', ['fmt' => 'xlsx'] + $exq)) . '">Xuất Excel</a><a class="btn quiet" href="' . e(gm_url($id, '/export', ['fmt' => 'csv'] + $exq)) . '">Xuất CSV</a>';
    render($scan['name'], $h, ['nav' => 'mapscan', 'tool' => 'mapscan', 'crumbs' => [['Khách hàng', '/tools'], ['Quét Google Maps', '/maps']], 'sub' => $sub, 'actions' => $actions, 'js' => 'domains.js']);
}

function do_gm_tick(int $id): never
{
    $scan = gm_scan($id);
    session_release();
    @set_time_limit(90);
    header('Content-Type: application/json; charset=utf-8');
    $r    = $scan['status'] === 'running' ? gm_step($id, gm_gap() + 4) : 'idle';
    $scan = row('SELECT * FROM gm_scans WHERE id = ?', [$id]);
    $s    = gm_stats($scan);
    $out  = ['processed' => $r === 'did' ? 1 : 0, 'newrows' => []];
    $out['pending'] = $scan['status'] === 'running' && !in_array($r, ['blocked', 'cap', 'signed'], true) ? max(1, $s['pending']) : 0;
    $out['label']   = gm_label($scan, $s) . '…';
    $out['pct']     = $s['cells'] ? round(100 * $s['cells_done'] / $s['cells'], 1) : 0;
    $out['kpis']    = gm_head_html($scan, $s, gm_view(explode("\n", (string) $scan['keywords'])));
    if (isset($_POST['after']) && ctype_digit((string) $_POST['after'])) {
        $new   = rows('SELECT * FROM gm_places WHERE scan_id = ? AND inside = 1 AND id > ? ORDER BY id LIMIT 40', [$id, (int) $_POST['after']]);
        $mails = gm_emails($scan, array_column($new, 'domain'));
        foreach ($new as $p) {
            $out['newrows'][] = ['id' => (int) $p['id'], 'html' => gm_row_html($p, $mails, 0)];
        }
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

function do_gm_pause(int $id): never
{
    $scan = gm_scan($id);
    if ($scan['status'] === 'running') {
        q("UPDATE gm_scans SET status = 'paused', reason = NULL WHERE id = ?", [$id]);
        flash('Đã tạm dừng lượt quét. Kết quả đã có vẫn giữ nguyên.');
    }
    redirect('/maps/' . $id);
}

function do_gm_resume(int $id): never
{
    $scan = gm_scan($id);
    $user = current_user();
    if (in_array($scan['status'], ['paused', 'failed'], true)) {
        if ((int) val("SELECT COUNT(*) FROM gm_scans WHERE user_id = ? AND status = 'running'", [$user['id']]) >= 5) {
            flash('Bạn đang có 5 lượt quét chạy cùng lúc. Hãy chờ một lượt xong hoặc tạm dừng bớt.', 'err');
        } elseif ((int) $scan['calls'] >= GM_MAX_CALLS * 3) {
            flash('Lượt quét này đã dùng quá nhiều lượt gọi. Hãy tạo lượt quét mới với khu vực nhỏ hơn.', 'err');
        } else {
            q("UPDATE gm_scans SET status = 'running', reason = NULL, fails = 0 WHERE id = ?", [$id]);
            q("UPDATE gm_cells SET next_at = NULL WHERE scan_id = ? AND status = 'pending'", [$id]);
            gm_finish();
            flash('Lượt quét chạy tiếp.');
        }
    }
    redirect('/maps/' . $id);
}

/** Quét lại các ô đã bỏ qua vì lỗi. */
function do_gm_retry(int $id): never
{
    $scan = gm_scan($id);
    $n    = q("UPDATE gm_cells SET status = 'pending', tries = 0, next_at = NULL, note = NULL WHERE scan_id = ? AND status = 'error'", [$id])->rowCount();
    if ($n && in_array($scan['status'], ['done', 'failed'], true)) {
        q("UPDATE gm_scans SET status = 'running', reason = NULL, fails = 0, finished_at = NULL WHERE id = ?", [$id]);
    }
    flash($n ? 'Đã xếp ' . lc_n($n) . ' ô vào hàng quét lại.' : 'Không có ô lỗi nào.', $n ? 'ok' : 'err');
    redirect('/maps/' . $id);
}

function do_gm_update(int $id): never
{
    $scan = gm_scan($id);
    q('UPDATE gm_scans SET name = ?, note = ? WHERE id = ?', [mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: $scan['name'], mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, $id]);
    flash('Đã lưu thông tin lượt quét.');
    redirect('/maps/' . $id);
}

function do_gm_delete(int $id): never
{
    $scan = gm_scan($id);
    q('DELETE FROM gm_places WHERE scan_id = ?', [$id]);
    q('DELETE FROM gm_cells WHERE scan_id = ?', [$id]);
    q('DELETE FROM gm_scans WHERE id = ?', [$id]);
    flash('Đã xóa lượt quét “' . $scan['name'] . '”. Các lô Tìm email đã tạo từ lượt quét này vẫn giữ.');
    redirect('/maps');
}

function do_gm_emails(int $id): never
{
    $scan      = gm_scan($id);
    [$bid, $n] = gm_send_emails($scan);
    flash($n ? 'Đã gửi ' . lc_n($n) . ' website sang Tìm email website (lô #' . $bid . '). Email hiện dần trong cột Email của bảng này.' : 'Không còn website nào chưa tìm email.', $n ? 'ok' : 'err');
    redirect('/maps/' . $id);
}

function do_gm_export(int $id): never
{
    $scan = gm_scan($id);
    session_release();
    $view     = gm_view(explode("\n", (string) $scan['keywords']));
    gm_backfill_out($scan);
    [$w, $wp] = gm_filter($scan, $view['v'], $view['s'], $view['kw']);
    $rows = gm_export_rows($scan, rows('SELECT * FROM gm_places WHERE scan_id = ?' . $w . ' ORDER BY COALESCE(reviews, -1) DESC, id', [$id, ...$wp]));
    $name = 'google-maps-' . $id . '-' . gmdate('Ymd-Hi', time() + 7 * 3600);
    if (($_GET['fmt'] ?? '') !== 'csv' && Xlsx::available()) {
        $bytes = Xlsx::build(['Địa điểm' => [$rows, [6, 42, 30, 16, 40, 40, 8, 11, 60, 20, 12, 14, 12, 12, 60]]]);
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
