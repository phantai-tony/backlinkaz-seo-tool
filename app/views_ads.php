<?php
/**
 * Google ADS → Quét nhiều đối thủ (v0.36.0, đổi tên ở v0.36.1): dashboard, các lần quét, một lần quét, cài extension, API cho extension.
 * Quyền: mỗi người chỉ thấy lần quét của mình; quản trị viên thấy và xóa được mọi lần quét.
 */
declare(strict_types=1);

const ADS_PER_PAGE = 100;
/** Cột sắp xếp được: khóa => [trường, chiều mặc định]. */
const ADS_SORTS = [
    'ten_mien' => ['domain', 'asc'], 'tai_khoan' => ['name', 'asc'], 'phap_nhan' => ['legal', 'asc'], 'nuoc_dk' => ['nuoc_dk', 'asc'], 'loai' => ['loai', 'asc'],
    'so_mau' => ['n', 'desc'], 'con_chay' => ['act', 'desc'], 'bat_dau' => ['first_ts', 'desc'], 'gan_nhat' => ['last_ts', 'desc'], 'so_ngay' => ['span', 'desc'],
    'quoc_gia' => ['geo', 'asc'], 'tong_qc' => ['total', 'asc'],
];

function ads_render(string $title, string $body, array $crumbs = [], string $sub = '', string $actions = ''): void
{
    render($title, $body, ['nav' => 'adsrivals', 'tool' => 'adsrivals', 'crumbs' => array_merge([['Google ADS', '/tools']], $crumbs), 'actions' => $actions,
        'sub' => $sub !== '' ? $sub : '<p class="sub">Tài khoản Google Ads đang chạy quảng cáo trỏ về tên miền các sàn, lấy từ Google Ads Transparency Center. Máy chủ tự quét, không cần cài gì.</p>']);
}

/** Ngày dạng 2026-12-19 từ DateTimeImmutable (hoặc chuỗi rỗng). */
function ads_d(?DateTimeImmutable $d): string
{
    return $d ? $d->format('Y-m-d') : '';
}

/* ---------------- bộ lọc, sắp xếp ---------------- */

function ads_filters(array $src): array
{
    $f = [];
    foreach (['san', 'nuoc', 'dk', 'loai', 'tt'] as $k) {
        $f[$k] = short(trim((string) ($src[$k] ?? '')), 190);
    }
    $f['ngay'] = in_array((int) ($src['ngay'] ?? 0), [0, 30, 90, 180, 365], true) ? (int) ($src['ngay'] ?? 0) : 0;
    $f['u']    = max(0, (int) ($src['u'] ?? 0));
    $f['sort'] = isset(ADS_SORTS[$src['sort'] ?? '']) ? (string) $src['sort'] : 'so_mau';
    $f['dir']  = in_array($src['dir'] ?? '', ['asc', 'desc'], true) ? (string) $src['dir'] : ADS_SORTS[$f['sort']][1];
    return $f;
}

/** Tham số trên đường dẫn: bỏ giá trị mặc định cho gọn. */
function ads_query(array $f, array $over = []): array
{
    $q = array_merge($f, $over);
    $o = [];
    foreach ($q as $k => $v) {
        if ($v === null || $v === '' || ($k === 'ngay' && (int) $v === 0) || ($k === 'u' && (int) $v === 0) || ($k === 'p' && (int) $v <= 1)
            || ($k === 'sort' && $v === 'so_mau' && ($q['dir'] ?? 'desc') === 'desc') || ($k === 'dir' && ($q['sort'] ?? 'so_mau') === 'so_mau' && $v === 'desc')) {
            continue;
        }
        $o[$k] = $v;
    }
    return $o;
}

function ads_apply(array $rows, array $f): array
{
    return array_values(array_filter($rows, fn($r) => ($f['san'] === '' || $r['domain'] === $f['san'])
        && ($f['nuoc'] === '' || in_array($f['nuoc'], $r['geo_list'], true))
        && ($f['dk'] === '' || $r['nuoc_dk'] === $f['dk'])
        && ($f['loai'] === '' || $r['loai'] === $f['loai'])
        && ($f['tt'] === '' || $r['con_chay'] === $f['tt'])
        && (int) ($r['span'] ?? 0) >= $f['ngay']));
}

function ads_sort(array $rows, string $key, string $dir): array
{
    $field = ADS_SORTS[$key][0];
    $sign  = $dir === 'asc' ? 1 : -1;
    usort($rows, function ($a, $b) use ($field, $sign) {
        $x = $a[$field] ?? null;
        $y = $b[$field] ?? null;
        $c = is_int($x) || is_int($y) ? ((int) $x <=> (int) $y) : strcmp(mb_strtolower((string) $x), mb_strtolower((string) $y));
        return $c * $sign ?: strcmp($a['domain'] . $a['adv'], $b['domain'] . $b['adv']);
    });
    return $rows;
}

/** Ô chọn của bộ lọc: giá trị nhiều nhất trước, kèm số tài khoản. */
function ads_select(string $name, string $label, string $all, array $counts, string $cur): string
{
    uksort($counts, fn($a, $b) => ($counts[$b] <=> $counts[$a]) ?: strcmp((string) $a, (string) $b));
    $o = '<option value="">' . e($all) . '</option>';
    foreach ($counts as $v => $n) {
        $o .= '<option value="' . e((string) $v) . '"' . ((string) $v === $cur ? ' selected' : '') . '>' . e($v . ' (' . $n . ')') . '</option>';
    }
    if ($cur !== '' && !isset($counts[$cur])) {
        $o .= '<option value="' . e($cur) . '" selected>' . e($cur . ' (0)') . '</option>';
    }
    return '<label>' . e($label) . '<select name="' . e($name) . '">' . $o . '</select></label>';
}

/* ---------------- quét trên máy chủ (v0.37.0) ---------------- */

/** Ô tạo lần quét và các lần quét đang chờ / đang chạy / vừa xong của người dùng (quản trị viên: của mọi người). */
function ads_jobs_panel(array $user, bool $open = true): string
{
    [$ready, $why] = ads_server_ready();
    $admin = !empty($user['is_admin']);
    $where = $admin ? '' : ' AND j.user_id = ' . (int) $user['id'];
    $jobs  = rows("SELECT j.*, u.email FROM ads_jobs j LEFT JOIN users u ON u.id = j.user_id WHERE (j.status IN ('queued','running') OR j.finished_at > ?)" . $where . ' ORDER BY j.id DESC LIMIT 20', [gmdate('Y-m-d H:i:s', time() - 86400)]);
    $live  = (bool) array_filter($jobs, fn($j) => in_array($j['status'], ADS_JOB_ACTIVE, true));
    $h     = '<section class="panel" id="quet"' . ($live ? ' data-autoreload="15"' : '') . '><h2>Quét trên máy chủ</h2>';
    if (!$ready) {
        $h .= '<div class="flash warn">Máy chủ chưa quét được: ' . e($why) . ($admin ? ' Cài Chrome trên VPS theo README (mục Nâng cấp lên v0.37.0), cron tự kiểm tra lại trong 1 phút.' : ' Báo quản trị viên cài Chrome trên máy chủ.') . ' Trong lúc chờ, dùng <a href="' . e(url('/ads/extension')) . '">extension Chrome</a>.</div>';
    }
    $h .= '<form method="post" action="' . e(url('/ads/jobs')) . '" class="ads-jobform">' . csrf_field()
        . '<label>Tên miền sàn, mỗi dòng một tên miền (tối đa ' . ADS_MAX_DOMAINS . ')<textarea name="domains" rows="3" required spellcheck="false" placeholder="deriv.com&#10;exness.com"></textarea></label>'
        . '<div class="ads-jobopts"><label>Số mẫu mở mỗi tài khoản<input type="number" name="per_adv" min="1" max="10" value="3"></label><button class="btn"' . ($ready ? '' : ' disabled') . '>Quét</button></div>'
        . '<p class="hint">Máy chủ tự quét bằng Chrome chạy ngầm, bạn đóng trang này cũng được; xong thì kết quả hiện ở bảng bên dưới và trang Các lần quét. Mỗi lúc máy chủ quét một lần, các lần khác xếp hàng. Mở khoảng 1 mẫu mỗi 7 đến 10 giây: sàn có 16 tài khoản, 3 mẫu mỗi tài khoản mất khoảng 7 phút sau khi liệt kê xong. Google giới hạn liên tục thì máy chủ dừng và lưu phần đã quét.</p></form>';
    if ($jobs) {
        $h .= '<div class="ads-tablewrap"><table class="lc-table ads-jobs"><thead><tr><th>Tạo lúc</th><th>Tên miền</th><th>Tình trạng</th>' . ($admin ? '<th>Người tạo</th>' : '') . '<th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
        $badge = ['queued' => ['Đang chờ', 'muted'], 'running' => ['Đang quét', 'info'], 'done' => ['Xong', 'good'], 'stopped' => ['Đã dừng', 'muted'], 'blocked' => ['Google giới hạn', 'serious'], 'error' => ['Lỗi', 'critical']];
        foreach ($jobs as $j) {
            [$lab, $kind] = $badge[$j['status']] ?? [$j['status'], 'muted'];
            $mine = (int) $j['user_id'] === (int) $user['id'] || $admin;
            $h   .= '<tr><td class="nowrap">' . e(lc_dt($j['created_at'], 'd/m H:i')) . '</td><td class="ads-doms">' . e($j['domains']) . '<small class="cellnote">' . (int) $j['per_adv'] . ' mẫu mỗi tài khoản</small></td>'
                . '<td>' . lc_badge($lab, $kind) . '<small class="cellnote ads-jobline">' . e(ads_job_line($j)) . '</small></td>' . ($admin ? '<td>' . e((string) $j['email']) . '</td>' : '')
                . '<td class="nowrap"><div class="ads-rowacts">' . ($j['scan_id'] ? '<a href="' . e(url('/ads/scans/' . $j['scan_id'])) . '">Xem kết quả</a>' : '')
                . ($mine && in_array($j['status'], ADS_JOB_ACTIVE, true) && !(int) $j['stop_req'] ? '<form method="post" action="' . e(url('/ads/jobs/' . $j['id'] . '/stop')) . '" class="inline" data-confirm="Dừng lần quét ' . e($j['domains']) . '? Các tên miền đã quét xong vẫn được lưu.">' . csrf_field() . '<button class="textbtn danger">Dừng</button></form>' : '')
                . ((int) $j['stop_req'] && in_array($j['status'], ADS_JOB_ACTIVE, true) ? '<span class="muted">Đang dừng…</span>' : '') . '</div></td></tr>';
        }
        $h .= '</tbody></table></div>';
    }
    return $h . '<p class="hint">Cách khác: <a href="' . e(url('/ads/extension')) . '">extension Chrome</a> quét bằng trình duyệt của bạn (cần để cửa sổ quét hiện trên màn hình).</p></section>';
}

function do_ads_job_create(): void
{
    $user = require_login();
    [$ready, $why] = ads_server_ready();
    if (!$ready) {
        flash('Máy chủ chưa quét được: ' . $why, 'err');
        redirect('/ads');
    }
    [$id, $err] = ads_job_create((int) $user['id'], preg_split('/[\s,;]+/', (string) ($_POST['domains'] ?? '')) ?: [], (int) ($_POST['per_adv'] ?? 3));
    if (!$id) {
        flash((string) $err, 'err');
        redirect('/ads');
    }
    flash('Đã thêm vào hàng đợi. Máy chủ bắt đầu quét trong khoảng 1 phút; trang này tự cập nhật tiến độ.');
    header('Location: ' . url('/ads') . '#quet');
    exit;
}

function do_ads_job_stop(int $id): void
{
    $user = require_login();
    $j    = row('SELECT * FROM ads_jobs WHERE id = ?', [$id]);
    if (!$j || ((int) $j['user_id'] !== (int) $user['id'] && empty($user['is_admin']))) {
        http_response_code(404);
        exit('Không tìm thấy lần quét này.');
    }
    if ($j['status'] === 'queued') {
        q("UPDATE ads_jobs SET status = 'stopped', msg = 'Đã hủy trước khi bắt đầu', finished_at = ? WHERE id = ? AND status = 'queued'", [now(), $id]);
    } else {
        q('UPDATE ads_jobs SET stop_req = 1 WHERE id = ?', [$id]);
    }
    flash('Đã yêu cầu dừng. Các tên miền đã quét xong sẽ được lưu.');
    header('Location: ' . url('/ads') . '#quet');
    exit;
}

/* ---------------- dashboard ---------------- */

function page_ads(): void
{
    $user  = require_login();
    $f     = ads_filters($_GET);
    $admin = !empty($user['is_admin']);
    $pairs = ads_latest_pairs($user, $admin && $f['u'] ? $f['u'] : null);
    $all   = ads_flat(ads_collect($pairs));
    $rows  = ads_apply($all, $f);
    $link  = fn(array $over = []): string => url('/ads', ads_query($f, $over));

    $acts = '<a class="btn quiet" href="' . e(url('/ads/scans')) . '">Các lần quét</a><a class="btn quiet" href="' . e(url('/ads/extension')) . '">Extension</a>'
        . ($rows ? '<a class="btn" href="' . e(url('/ads/export', ads_query($f))) . '">Tải Excel</a>' : '');
    if (!$pairs) {
        ads_render('Quét nhiều đối thủ', ads_jobs_panel($user) . '<p class="muted">Chưa có kết quả nào. Gõ tên miền sàn ở ô phía trên rồi bấm Quét; xong thì dashboard, bảng tài khoản và file Excel 4 trang hiện ở đây.</p>', [], '', $acts);
        return;
    }

    // bộ lọc
    $cnt = ['san' => [], 'nuoc' => [], 'dk' => []];
    foreach ($all as $r) {
        $cnt['san'][$r['domain']] = ($cnt['san'][$r['domain']] ?? 0) + 1;
        $cnt['dk'][$r['nuoc_dk']] = ($cnt['dk'][$r['nuoc_dk']] ?? 0) + 1;
        foreach ($r['geo_list'] as $g) {
            $cnt['nuoc'][$g] = ($cnt['nuoc'][$g] ?? 0) + 1;
        }
    }
    $opt = fn(string $name, array $vals, string $cur): string => '<select name="' . $name . '">' . implode('', array_map(fn($v, $l) => '<option value="' . e((string) $v) . '"' . ((string) $v === (string) $cur ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($vals), $vals)) . '</select>';
    $who = '';
    if ($admin) {
        $us = rows('SELECT DISTINCT u.id, u.email FROM ads_scans s JOIN users u ON u.id = s.user_id ORDER BY u.email');
        $uo = ['0' => 'Tất cả'];
        foreach ($us as $u) {
            $uo[(string) $u['id']] = $u['email'];
        }
        $who = '<label>Người quét' . $opt('u', $uo, (string) $f['u']) . '</label>';
    }
    $h = ads_jobs_panel($user) . '<form class="ads-filters panel" method="get" action="' . e(url('/ads')) . '" aria-label="Bộ lọc">'
        . ads_select('san', 'Sàn (tên miền)', 'Tất cả sàn', $cnt['san'], $f['san'])
        . ads_select('nuoc', 'Quốc gia đang chạy', 'Tất cả quốc gia', $cnt['nuoc'], $f['nuoc'])
        . ads_select('dk', 'Nước đăng ký tài khoản', 'Tất cả nước', $cnt['dk'], $f['dk'])
        . '<label>Loại tài khoản' . $opt('loai', ['' => 'Tất cả', 'Bên thứ ba' => 'Bên thứ ba (đối thủ)', 'Chính sàn' => 'Chính sàn'], $f['loai']) . '</label>'
        . '<label>Trạng thái' . $opt('tt', ['' => 'Tất cả', 'Còn chạy' => 'Còn chạy (7 ngày gần đây)', 'Đã ngừng' => 'Đã ngừng'], $f['tt']) . '</label>'
        . '<label>Thời gian chạy tối thiểu' . $opt('ngay', ['0' => 'Bất kỳ', '30' => 'Từ 30 ngày', '90' => 'Từ 90 ngày', '180' => 'Từ 180 ngày', '365' => 'Từ 1 năm'], (string) $f['ngay']) . '</label>'
        . $who
        . ($f['sort'] !== 'so_mau' || $f['dir'] !== 'desc' ? '<input type="hidden" name="sort" value="' . e($f['sort']) . '"><input type="hidden" name="dir" value="' . e($f['dir']) . '">' : '')
        . '<div class="ads-fbtns"><button class="btn">Lọc</button><a class="btn quiet" href="' . e(url('/ads')) . '">Xóa lọc</a></div></form>';

    // số liệu
    $nThird = count(array_filter($rows, fn($r) => $r['loai'] === 'Bên thứ ba'));
    $nRun   = count(array_filter($rows, fn($r) => $r['con_chay'] === 'Còn chạy'));
    $nCr    = array_sum(array_column($rows, 'n'));
    $nSan   = count(array_unique(array_column($rows, 'domain')));
    $h .= '<p class="ads-lead">' . ($rows ? 'Trên <b>' . lc_n($nSan) . '</b> sàn đang xem có <b>' . lc_n(count($rows)) . '</b> tài khoản quảng cáo, trong đó <b>' . lc_n($nThird) . '</b> là bên thứ ba (đối thủ) và <b>' . lc_n($nRun) . '</b> tài khoản còn chạy trong 7 ngày gần đây.' : 'Không có tài khoản nào khớp bộ lọc đang chọn.') . '</p>';
    $h .= '<div class="kpis"><div><b>' . lc_n(count($rows)) . '</b><span>tài khoản quảng cáo</span></div><div><b>' . lc_n($nThird) . '</b><span>tài khoản bên thứ ba (đối thủ)</span></div><div><b>' . lc_n($nRun) . '</b><span>tài khoản còn chạy (7 ngày)</span></div><div><b>' . lc_n($nCr) . '</b><span>mẫu quảng cáo</span></div></div>';

    if ($rows) {
        $h .= '<div class="ads-grid2">' . ads_chart_san($rows) . ads_chart_nuoc($rows) . '</div>' . ads_chart_time($rows);
    }

    // bảng
    $sorted = ads_sort($rows, $f['sort'], $f['dir']);
    $total  = count($sorted);
    $pages  = max(1, (int) ceil($total / ADS_PER_PAGE));
    $page   = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
    $slice  = array_slice($sorted, ($page - 1) * ADS_PER_PAGE, ADS_PER_PAGE);
    $back   = '/ads' . (($q = http_build_query(ads_query($f, ['p' => $page]))) !== '' ? '?' . $q : '');
    $h .= '<section class="panel flush" id="bang"><div class="panelhead pad"><h2>Danh sách tài khoản <span class="muted">(' . lc_n($total) . ')</span></h2></div>'
        . '<p class="hint ads-pad">Bấm tiêu đề cột để sắp xếp, bấm lần nữa để đổi chiều. "Xem" mở mọi quảng cáo của tài khoản trên Transparency Center. Nút Chính sàn / Bên thứ ba ghi nhận loại tài khoản cho các lần xuất Excel sau.</p>'
        . ads_table($slice, $f, $link, $back, $user, true) . '</section>'
        . lc_pager($total, $page, ADS_PER_PAGE, fn(int $p) => $link(['p' => $p]) . '#bang');
    $h .= '<details class="panel ads-notes"><summary>Cách đọc số liệu</summary><p>Nguồn là Google Ads Transparency Center, vùng "Anywhere", mọi thời gian. Mỗi sàn lấy lần quét mới nhất' . ($admin ? ' (trong phạm vi người quét đang chọn)' : ' của bạn') . '; ngày quét hiện khi rê chuột vào cột Sàn. "Còn chạy" là có mẫu hiển thị trong 7 ngày trước ngày quét. Quốc gia chỉ lấy từ các mẫu đã mở (vài mẫu mỗi tài khoản), nên có thể thiếu nước. "Loại" do tool đoán theo tên tài khoản, cộng các tài khoản đã xác nhận là chính sàn hoặc bên thứ ba.</p></details>';
    ads_render('Quét nhiều đối thủ', $h, [], '', $acts);
}

/** Bảng tài khoản (dashboard và trang một lần quét). $sortable: tiêu đề cột là nút sắp xếp. */
function ads_table(array $rows, array $f, callable $link, string $back, array $user, bool $sortable): string
{
    $th = function (string $key, string $label, bool $num = false) use ($f, $link, $sortable): string {
        if (!$sortable) {
            return '<th' . ($num ? ' class="num"' : '') . '>' . e($label) . '</th>';
        }
        $on   = $f['sort'] === $key;
        $next = $on ? ($f['dir'] === 'asc' ? 'desc' : 'asc') : ADS_SORTS[$key][1];
        return '<th' . ($num ? ' class="num"' : '') . ($on ? ' aria-sort="' . ($f['dir'] === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>'
            . sort_button($label, $link(['sort' => $key, 'dir' => $next, 'p' => null]) . '#bang', $on ? $f['dir'] : '', sort_say($label, $on, $f['dir'], $next)) . '</th>';
    };
    $h = '<div class="ads-tablewrap"><table class="lc-table ads-table lc-sortable"><thead><tr>' . $th('ten_mien', 'Sàn') . $th('tai_khoan', 'Tài khoản') . $th('phap_nhan', 'Pháp nhân đã xác minh')
        . $th('nuoc_dk', 'Nước đăng ký') . $th('loai', 'Loại') . $th('so_mau', 'Số mẫu', true) . $th('con_chay', 'Còn chạy', true) . $th('bat_dau', 'Bắt đầu') . $th('gan_nhat', 'Gần nhất')
        . $th('so_ngay', 'Số ngày chạy', true) . $th('quoc_gia', 'Quốc gia chạy (mẫu đã mở)') . $th('tong_qc', 'Tổng QC của TK') . '<th>Link</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td class="nowrap" title="Quét ngày ' . e(lc_dt($r['scanned_at'], 'd/m/Y')) . '">' . e($r['domain']) . '</td>'
            . '<td class="ads-name"><b>' . e($r['name']) . '</b><small class="cellnote">' . e($r['adv']) . '</small></td><td>' . e($r['legal']) . '</td><td>' . e($r['nuoc_dk']) . '</td>'
            . '<td class="ads-type">' . ads_type_cell($r, $back, $user) . '</td><td class="num">' . lc_n($r['n']) . '</td>'
            . '<td class="num' . ($r['act'] > 0 ? ' ads-on' : '') . '">' . lc_n($r['act']) . '</td><td class="nowrap">' . e(ads_d($r['first'])) . '</td><td class="nowrap">' . e(ads_d($r['last'])) . '</td>'
            . '<td class="num">' . ($r['span'] !== null ? lc_n($r['span']) : '') . '</td><td class="ads-geo">' . ($r['geo'] !== '' ? e($r['geo']) : '<span class="muted">Chưa mở mẫu</span>') . '</td>'
            . '<td class="nowrap">' . e($r['total']) . '</td><td><a href="' . e($r['link']) . '" target="_blank" rel="noopener">Xem</a></td></tr>';
    }
    if (!$rows) {
        $h .= '<tr><td colspan="13" class="muted">Không có tài khoản nào khớp bộ lọc.</td></tr>';
    }
    return $h . '</tbody></table></div>';
}

/** Ô Loại: nhãn và nút xác nhận chính sàn / bên thứ ba. */
function ads_type_cell(array $r, string $back, array $user): string
{
    $m     = $r['mark'];
    $kind  = $r['type'] === ADS_TYPE_OWN ? 'good' : ($r['type'] === ADS_TYPE_MAYBE ? 'warning' : 'muted');
    $label = $r['type'] . ($m && $m['kind'] === 'third' ? ' (đã xác nhận)' : '') . ($m && $m['shared'] ? ', dùng chung' : '');
    $form  = function (string $k, string $text, string $cls = 'textbtn') use ($r, $back): string {
        return '<form method="post" action="' . e(url('/ads/mark')) . '" class="inline">' . csrf_field() . '<input type="hidden" name="scan" value="' . (int) $r['scan_id'] . '"><input type="hidden" name="domain" value="' . e($r['domain']) . '">'
            . '<input type="hidden" name="adv" value="' . e($r['adv']) . '"><input type="hidden" name="kind" value="' . $k . '"><input type="hidden" name="back" value="' . e($back) . '">'
            . '<button class="' . $cls . '" title="' . e($text . ': ' . $r['name']) . '">' . e($text) . '</button></form>';
    };
    $btns = '';
    if ($m && (!$m['shared'] || !empty($user['is_admin']))) {
        $btns = $form('clear', 'Bỏ xác nhận');
    } elseif (!$m) {
        $btns = ($r['type'] !== ADS_TYPE_OWN ? $form('own', 'Chính sàn') : '') . ($r['type'] !== ADS_TYPE_THIRD ? $form('third', 'Bên thứ ba') : '');
    }
    return lc_badge($label, $kind) . ($btns !== '' ? '<span class="ads-markbtns">' . $btns . '</span>' : '');
}

/* ---------------- biểu đồ (HTML/CSS, không thư viện ngoài) ---------------- */

function ads_chart_san(array $rows): string
{
    $by = [];
    foreach ($rows as $r) {
        $o = $by[$r['domain']] ?? ['run' => 0, 'stop' => 0, 'third' => 0, 'n' => 0];
        $r['con_chay'] === 'Còn chạy' ? $o['run']++ : $o['stop']++;
        $o['third'] += $r['loai'] === 'Bên thứ ba' ? 1 : 0;
        $o['n']     += $r['n'];
        $by[$r['domain']] = $o;
    }
    uasort($by, fn($a, $b) => ($b['run'] + $b['stop']) <=> ($a['run'] + $a['stop']));
    $max = max(1, ...array_values(array_map(fn($o) => $o["run"] + $o["stop"], $by)));
    $h   = '<section class="panel" id="so-sanh-san"><h2>So sánh các sàn</h2><p class="hint">Số tài khoản quảng cáo trỏ về từng sàn, theo bộ lọc</p>'
        . '<p class="ads-legend"><span><i class="sw run"></i>Còn chạy</span><span><i class="sw stop"></i>Đã ngừng</span></p><div class="ads-bars" role="list">';
    foreach ($by as $dom => $o) {
        $tot = $o['run'] + $o['stop'];
        $tip = $dom . ': ' . $o['run'] . ' tài khoản còn chạy, ' . $o['stop'] . ' đã ngừng, ' . $o['third'] . ' là bên thứ ba, ' . lc_n($o['n']) . ' mẫu quảng cáo';
        $h  .= '<div class="ads-bar" role="listitem" title="' . e($tip) . '"><span class="lab">' . e($dom) . '</span><span class="track"><i class="run" style="width:' . round($o['run'] / $max * 100, 2) . '%"></i><i class="stop" style="width:' . round($o['stop'] / $max * 100, 2) . '%"></i></span><span class="val">' . lc_n($tot) . '<span class="sr-only">. ' . e($tip) . '</span></span></div>';
    }
    return $h . '</div></section>';
}

function ads_chart_nuoc(array $rows): string
{
    $c = [];
    foreach ($rows as $r) {
        foreach ($r['geo_list'] as $g) {
            $c[$g] = ($c[$g] ?? 0) + 1;
        }
    }
    uksort($c, fn($a, $b) => ($c[$b] <=> $c[$a]) ?: strcmp((string) $a, (string) $b));
    $c = array_slice($c, 0, 15, true);
    $h = '<section class="panel" id="theo-quoc-gia"><h2>Quốc gia đối thủ đang nhắm</h2><p class="hint">Số tài khoản có mẫu đã mở hiển thị ở nước đó (15 nước nhiều nhất)</p><div class="ads-bars" role="list">';
    if (!$c) {
        return $h . '<p class="muted">Chưa có mẫu nào được mở để biết quốc gia.</p></div></section>';
    }
    $max = max($c);
    foreach ($c as $g => $n) {
        $h .= '<div class="ads-bar" role="listitem" title="' . e($g . ': ' . $n . ' tài khoản có mẫu hiển thị ở đây') . '"><span class="lab">' . e((string) $g) . '</span><span class="track"><i class="run" style="width:' . round($n / $max * 100, 2) . '%"></i></span><span class="val">' . lc_n($n) . '</span></div>';
    }
    return $h . '</div></section>';
}

function ads_chart_time(array $rows): string
{
    $rows = array_values(array_filter($rows, fn($r) => $r['first_ts'] && $r['last_ts']));
    usort($rows, fn($a, $b) => $b['n'] <=> $a['n']);
    $rows = array_slice($rows, 0, 40);
    usort($rows, fn($a, $b) => ($a['first_ts'] <=> $b['first_ts']) ?: strcmp($a['name'], $b['name']));
    $h = '<section class="panel" id="dong-thoi-gian"><h2>Thời gian chạy của từng tài khoản</h2><p class="hint">Mỗi vạch đi từ ngày bắt đầu sớm nhất đến ngày hiển thị gần nhất (40 tài khoản nhiều mẫu nhất theo bộ lọc)</p>'
        . '<p class="ads-legend"><span><i class="sw run"></i>Bên thứ ba, còn chạy</span><span><i class="sw third"></i>Bên thứ ba, đã ngừng</span><span><i class="sw stop"></i>Chính sàn</span></p>';
    if (!$rows) {
        return $h . '<p class="muted">Không có tài khoản nào có ngày chạy.</p></section>';
    }
    $lo   = (int) strtotime(gmdate('Y-m-01', min(array_column($rows, 'first_ts'))) . ' UTC');
    $hiTs = max(array_column($rows, 'last_ts'));
    $hi   = (int) strtotime(gmdate('Y-m-01', $hiTs) . ' +1 month UTC');
    $span = max(1, $hi - $lo);
    $pct  = fn(int $t): float => round(($t - $lo) / $span * 100, 3);
    // vạch tháng: khoảng 6 mốc
    $months = (int) round(($hi - $lo) / (30.44 * 86400));
    $step   = max(1, (int) ceil($months / 6));
    $ticks  = '';
    for ($t = $lo; $t <= $hi; $t = (int) strtotime(gmdate('Y-m-01', $t) . ' +' . $step . ' month UTC')) {
        $ticks .= '<span style="left:' . $pct($t) . '%">' . gmdate('m/Y', $t) . '</span>';
    }
    $h .= '<div class="ads-time" role="list">';
    foreach ($rows as $r) {
        $cls  = $r['loai'] === 'Chính sàn' ? 'stop' : ($r['con_chay'] === 'Còn chạy' ? 'run' : 'third');
        $tip  = $r['name'] . ' · ' . $r['domain'] . ' · ' . $r['loai'] . ' · ' . $r['nuoc_dk'] . '. ' . ads_d($r['first']) . ' → ' . ads_d($r['last']) . ' (' . lc_n($r['span']) . ' ngày), ' . lc_n($r['n']) . ' mẫu, ' . mb_strtolower($r['con_chay']);
        $left = $pct($r['first_ts']);
        $w    = max(0.6, $pct($r['last_ts'] + 86400) - $left);
        $name = mb_strlen($r['name']) > 28 ? mb_substr($r['name'], 0, 27) . '…' : $r['name'];
        $h   .= '<div class="row" role="listitem" title="' . e($tip) . '"><span class="lab">' . e($name) . '</span><span class="track"><i class="' . $cls . '" style="left:' . $left . '%;width:' . round($w, 3) . '%"></i></span><span class="sr-only">' . e($tip) . '</span></div>';
    }
    return $h . '<div class="row axis" aria-hidden="true"><span class="lab"></span><span class="track ticks">' . $ticks . '</span></div></div></section>';
}

/* ---------------- xuất Excel ---------------- */

function do_ads_export(): void
{
    $user  = require_login();
    $f     = ads_filters($_GET);
    $pairs = ads_latest_pairs($user, !empty($user['is_admin']) && $f['u'] ? $f['u'] : null);
    $sl    = ads_collect($pairs);
    foreach ($sl as &$s) {
        $flat = ads_apply(ads_flat([$s]), $f);
        $keep = array_flip(array_column($flat, 'adv'));
        $s['accounts'] = array_values(array_filter($s['accounts'], fn($a) => isset($keep[$a['adv']])));
    }
    unset($s);
    ads_send_excel($sl);
}

function do_ads_scan_export(int $id): void
{
    $user = require_login();
    $scan = ads_scan_for($id, $user);
    $doms = array_column(rows('SELECT domain FROM ads_domains WHERE scan_id = ? ORDER BY id', [$id]), 'domain');
    ads_send_excel(ads_collect(array_map(fn($d) => [$scan, $d], $doms)));
}

function ads_send_excel(array $slices): never
{
    if (!Xlsx::available()) {
        http_response_code(500);
        exit('Máy chủ thiếu phần mở rộng zip của PHP nên chưa tạo được file Excel.');
    }
    [$bytes, $name] = ads_excel($slices);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: no-store');
    echo $bytes;
    exit;
}

/* ---------------- danh sách lần quét, một lần quét ---------------- */

function page_ads_scans(): void
{
    $user  = require_login();
    $admin = !empty($user['is_admin']);
    $per   = 30;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $where = $admin ? '' : ' WHERE s.user_id = ' . (int) $user['id'];
    $total = (int) val('SELECT COUNT(*) FROM ads_scans s' . $where);
    $list  = rows('SELECT s.*, u.email FROM ads_scans s LEFT JOIN users u ON u.id = s.user_id' . $where . ' ORDER BY s.scanned_at DESC, s.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
    $h     = '<section class="panel flush"><div class="panelhead pad"><h2>Các lần quét <span class="muted">(' . lc_n($total) . ')</span></h2></div><div class="ads-tablewrap"><table class="lc-table lc-list"><thead><tr><th>Ngày quét</th><th>Tên miền</th><th class="num">Tài khoản</th><th class="num">Mẫu quảng cáo</th><th class="num">Mẫu đã mở</th><th>Tình trạng</th>'
        . ($admin ? '<th>Người quét</th>' : '') . '<th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
    foreach ($list as $s) {
        $st = ($s['status'] === 'partial' ? lc_badge('Dừng giữa chừng', 'warning') : lc_badge('Xong', 'good')) . '<small class="cellnote">' . (str_starts_with((string) $s['ext_version'], 'máy chủ') ? 'Quét trên máy chủ' : 'Quét bằng extension') . '</small>';
        $h .= '<tr><td class="nowrap">' . e(lc_dt($s['scanned_at'], 'd/m/Y H:i')) . '</td><td class="ads-doms"><a href="' . e(url('/ads/scans/' . $s['id'])) . '"><b>' . e($s['domains']) . '</b></a></td>'
            . '<td class="num">' . lc_n((int) $s['n_accounts']) . '</td><td class="num">' . lc_n((int) $s['n_creatives']) . '</td><td class="num">' . lc_n((int) $s['n_opened']) . '</td><td class="nowrap">' . $st . '</td>'
            . ($admin ? '<td>' . e((string) $s['email']) . '</td>' : '')
            . '<td class="nowrap"><div class="ads-rowacts"><a href="' . e(url('/ads/scans/' . $s['id'])) . '">Xem</a><a href="' . e(url('/ads/scans/' . $s['id'] . '/export')) . '">Excel</a>'
            . (ads_can_delete($s, $user) ? '<form method="post" action="' . e(url('/ads/scans/' . $s['id'] . '/delete')) . '" class="inline" data-confirm="Xóa lần quét ' . e($s['domains']) . ' ngày ' . e(lc_dt($s['scanned_at'], 'd/m/Y')) . '? Không hoàn tác được.">' . csrf_field() . '<button class="textbtn danger">Xóa</button></form>' : '') . '</div></td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="' . ($admin ? 8 : 7) . '" class="muted">Chưa có lần quét nào. Gõ tên miền ở trang <a href="' . e(url('/ads')) . '#quet">Quét nhiều đối thủ</a> rồi bấm Quét.</td></tr>';
    }
    $h .= '</tbody></table></div></section>' . lc_pager($total, $page, $per, fn(int $p) => url('/ads/scans', $p > 1 ? ['p' => $p] : []));
    ads_render('Các lần quét', $h, [['Quét nhiều đối thủ', '/ads']], '<p class="sub">' . ($admin ? 'Lần quét của mọi người (bạn là quản trị viên).' : 'Lần quét của bạn. Mỗi lần quét do extension gửi về.') . '</p>',
        '<a class="btn" href="' . e(url('/ads')) . '#quet">Quét mới</a>');
}

function page_ads_scan(int $id): void
{
    $user  = require_login();
    $scan  = ads_scan_for($id, $user);
    $doms  = rows('SELECT * FROM ads_domains WHERE scan_id = ? ORDER BY id', [$id]);
    $sl    = ads_collect(array_map(fn($d) => [$scan, $d['domain']], $doms));
    $flat  = ads_flat($sl);
    $owner = (int) $scan['user_id'] !== (int) $user['id'] ? (string) val('SELECT email FROM users WHERE id = ?', [$scan['user_id']]) : '';
    $h     = '<div class="kpis"><div><b>' . lc_n(count($doms)) . '</b><span>tên miền</span></div><div><b>' . lc_n(count($flat)) . '</b><span>tài khoản quảng cáo</span></div><div><b>' . lc_n((int) $scan['n_creatives']) . '</b><span>mẫu quảng cáo</span></div>'
        . '<div><b>' . lc_n((int) $scan['n_opened']) . '</b><span>mẫu đã mở (' . (int) $scan['per_adv'] . ' mỗi tài khoản)</span></div><div><b>' . lc_n((int) $scan['err429']) . '</b><span>lần Google báo 429</span></div></div>';
    if ($scan['status'] === 'partial') {
        $h .= '<div class="flash warn">Lần quét này dừng giữa chừng: chỉ có các tên miền đã quét xong.</div>';
    }
    $miss = 0;
    $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Tổng quan theo tên miền</h2></div><div class="ads-tablewrap"><table class="lc-table"><thead><tr><th>Tên miền</th><th class="num">Số mẫu</th><th class="num">Tài khoản</th><th class="num">Có thể là chính sàn</th><th class="num">Bên thứ ba</th><th class="num">Còn chạy</th><th>Google báo</th><th><span class="sr-only">Xem</span></th></tr></thead><tbody>';
    foreach ($doms as $i => $d) {
        $accs  = $sl[$i]['accounts'];
        $own   = count(array_filter($accs, fn($x) => $x['type'] !== ADS_TYPE_THIRD));
        $bound = $d['bound_lo'] !== '' ? ($d['bound_lo'] === $d['bound_hi'] || $d['bound_hi'] === '' ? $d['bound_lo'] : $d['bound_lo'] . '–' . $d['bound_hi']) . ' mẫu' : '';
        $short = ctype_digit($d['bound_lo']) && (int) $d['creatives'] < (int) $d['bound_lo']; // v0.36.2: lấy được ít hơn số Google báo
        $miss += $short ? 1 : 0;
        $h    .= '<tr><td><b>' . e($d['domain']) . '</b></td>' . ($accs
            ? '<td class="num">' . lc_n((int) $d['creatives']) . '</td><td class="num">' . lc_n(count($accs)) . '</td><td class="num">' . lc_n($own) . '</td><td class="num">' . lc_n(count($accs) - $own) . '</td><td class="num">' . lc_n(count(array_filter($accs, fn($x) => $x['act'] > 0))) . '</td>'
            : '<td colspan="5" class="muted">Không thấy quảng cáo nào trỏ về tên miền này.</td>')
            . '<td class="nowrap">' . e($bound) . ($short ? ' ' . lc_badge('Thiếu mẫu', 'warning') : '') . '</td><td class="nowrap"><a href="' . e(ADS_ATC . '/?region=anywhere&domain=' . $d['domain']) . '" target="_blank" rel="noopener">Transparency Center</a></td></tr>';
    }
    $h .= '</tbody></table></div></section>';
    if ($miss) {
        $h .= '<div class="flash warn">' . $miss . ' tên miền lấy được ít mẫu hơn số Google báo, nên danh sách tài khoản có thể thiếu. Thường gặp nhất khi cửa sổ Transparency Center bị ẩn hoặc thu nhỏ lúc quét (extension từ bản 1.0.1 tự tạm dừng khi bị ẩn). Quét lại tên miền đó và để cửa sổ quét hiện trên màn hình.</div>';
    }
    $f  = ads_filters([]);
    $h .= '<section class="panel flush" id="bang"><div class="panelhead pad"><h2>Tài khoản nhà quảng cáo <span class="muted">(' . lc_n(count($flat)) . ')</span></h2></div>'
        . ads_table(ads_sort($flat, 'so_mau', 'desc'), $f, fn() => '', '/ads/scans/' . $id, $user, false) . '</section>';
    $crs = [];
    foreach ($sl as $s) {
        foreach ($s['accounts'] as $x) {
            foreach ($x['creatives'] as $c) {
                $crs[] = [$s['domain'], $x['name'], $c];
            }
        }
    }
    $h .= '<details class="panel flush ads-crs"><summary class="pad">Mẫu quảng cáo đã mở (' . lc_n(count($crs)) . ')</summary><div class="ads-tablewrap"><table class="lc-table"><thead><tr><th>Tên miền</th><th>Tài khoản</th><th>Định dạng</th><th>Bắt đầu</th><th>Gần nhất</th><th class="num">Số ngày có hiển thị</th><th>Còn chạy</th><th>Quốc gia chạy</th><th>Bên trả tiền</th><th><span class="sr-only">Xem</span></th></tr></thead><tbody>';
    foreach ($crs as [$dom, $name, $c]) {
        $h .= '<tr><td class="nowrap">' . e($dom) . '</td><td>' . e($name) . '</td><td>' . e($c['fmt']) . '</td><td class="nowrap">' . e(ads_d($c['first'])) . '</td><td class="nowrap">' . e(ads_d($c['last'])) . '</td><td class="num">' . lc_n($c['days']) . '</td>'
            . '<td>' . ($c['active'] ? 'Có' : 'Không') . '</td><td class="ads-geo">' . e($c['geo']) . '</td><td>' . e($c['funded']) . '</td><td><a href="' . e($c['link']) . '" target="_blank" rel="noopener">Xem</a></td></tr>';
    }
    $h .= '</tbody></table></div></details>';
    $acts = '<a class="btn" href="' . e(url('/ads/scans/' . $id . '/export')) . '">Tải Excel</a>'
        . (ads_can_delete($scan, $user) ? '<form method="post" action="' . e(url('/ads/scans/' . $id . '/delete')) . '" class="inline" data-confirm="Xóa lần quét này cùng toàn bộ kết quả? Không hoàn tác được.">' . csrf_field() . '<button class="btn quiet lc-danger">Xóa lần quét</button></form>' : '');
    ads_render('Lần quét ' . lc_dt($scan['scanned_at'], 'd/m/Y H:i'), $h, [['Quét nhiều đối thủ', '/ads'], ['Các lần quét', '/ads/scans']],
        '<p class="sub">' . e($scan['domains']) . ($owner !== '' ? ' · người quét ' . e($owner) : '') . '</p>', $acts);
}

function do_ads_scan_delete(int $id): void
{
    $user = require_login();
    $scan = ads_scan_for($id, $user);
    if (!ads_can_delete($scan, $user)) {
        flash('Chỉ người quét hoặc quản trị viên xóa được lần quét này.', 'err');
        redirect('/ads/scans/' . $id);
    }
    ads_delete($id);
    flash('Đã xóa lần quét ' . $scan['domains'] . '.');
    redirect('/ads/scans');
}

/** Xác nhận chính sàn / bên thứ ba, hoặc bỏ xác nhận. Người thường ghi vào danh sách của mình; quản trị viên ghi vào danh sách chung. */
function do_ads_mark(): void
{
    $user   = require_login();
    $scan   = ads_scan_for((int) ($_POST['scan'] ?? 0), $user);
    $dom    = ads_norm_domain((string) ($_POST['domain'] ?? ''));
    $adv    = (string) ($_POST['adv'] ?? '');
    $kind   = (string) ($_POST['kind'] ?? '');
    $back   = (string) ($_POST['back'] ?? '/ads');
    $back   = preg_match('#^/ads(/[\w/-]*)?(\?[^\s"<>]*)?$#', $back) ? $back : '/ads';
    $admin  = !empty($user['is_admin']);
    $target = $admin ? 0 : (int) $user['id'];
    if ($dom === '' || !preg_match('/^AR\d{5,30}$/', $adv) || !in_array($kind, ['own', 'third', 'clear'], true)
        || !val('SELECT id FROM ads_accounts WHERE scan_id = ? AND domain = ? AND adv_id = ?', [$scan['id'], $dom, $adv])) {
        flash('Không tìm thấy tài khoản này.', 'err');
        header('Location: ' . url('/') . ltrim($back, '/'));
        exit;
    }
    $name = (string) (val('SELECT name FROM ads_advertisers WHERE scan_id = ? AND adv_id = ?', [$scan['id'], $adv]) ?: val('SELECT name FROM ads_accounts WHERE scan_id = ? AND adv_id = ?', [$scan['id'], $adv]));
    if ($kind === 'clear') {
        $mine = (int) val('SELECT COUNT(*) FROM ads_own WHERE user_id = ? AND domain = ? AND adv_id = ?', [(int) $user['id'], $dom, $adv]);
        if ($mine && !$admin) {
            q('DELETE FROM ads_own WHERE user_id = ? AND domain = ? AND adv_id = ?', [(int) $user['id'], $dom, $adv]);
        } elseif ($admin) {
            q('DELETE FROM ads_own WHERE user_id IN (0, ?) AND domain = ? AND adv_id = ?', [(int) $user['id'], $dom, $adv]);
        } else {
            flash('Tài khoản này nằm trong danh sách dùng chung; chỉ quản trị viên bỏ xác nhận được.', 'err');
            header('Location: ' . url('/') . ltrim($back, '/'));
            exit;
        }
        flash('Đã bỏ xác nhận ' . $name . ' (' . $dom . ').');
    } else {
        q('DELETE FROM ads_own WHERE user_id = ? AND domain = ? AND adv_id = ?', [$target, $dom, $adv]);
        q('INSERT INTO ads_own (user_id, domain, adv_id, kind, note, created_at) VALUES (?,?,?,?,?,?)', [$target, $dom, $adv, $kind, short('Xác nhận bởi ' . $user['email'], 300), now()]);
        flash('Đã ghi ' . $name . ' (' . $dom . ') là ' . ($kind === 'own' ? 'chính sàn' : 'bên thứ ba') . ($admin ? ', áp dụng cho mọi người.' : '.'));
    }
    header('Location: ' . url('/') . ltrim($back, '/'));
    exit;
}

/* ---------------- extension: khóa, tải về, hướng dẫn ---------------- */

/** Gốc địa chỉ của tool mà extension gửi kết quả về (https://tool.backlinkaz.com). */
function ads_tool_origin(): string
{
    $b = base_url();
    if ($b !== '' && preg_match('#^(https?://[^/]+)#', $b, $m)) {
        return $m[1];
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https' : 'http') . '://' . preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
}

/** Đường dẫn đầy đủ (có https://tên-miền) tới một trang của tool. */
function ads_abs(string $path): string
{
    $u = url($path);
    return preg_match('#^https?://#', $u) ? $u : ads_tool_origin() . $u;
}

function page_ads_extension(?string $newKey = null): void
{
    $user = require_login();
    $keys = rows('SELECT * FROM api_keys WHERE user_id = ? AND revoked_at IS NULL ORDER BY id DESC', [$user['id']]);
    $h    = '';
    if ($newKey !== null) {
        $h .= '<section class="panel ads-newkey" aria-live="polite"><h2>Khóa mới của bạn</h2><p>Sao chép khóa này và dán vào extension ngay bây giờ. <b>Khóa chỉ hiện một lần</b>; tool chỉ lưu bản mã hóa nên không xem lại được.</p>'
            . '<div class="copyrow"><input id="ads-key" readonly value="' . e($newKey) . '" aria-label="Khóa extension" spellcheck="false"><button class="btn" type="button" data-copy="ads-key">Sao chép</button></div></section>';
    }
    $h .= '<ol class="steps">'
        . '<li class="step' . ($keys ? ' done' : '') . '"><span class="n">' . ($keys ? icon('check') : '1') . '</span><div><h2>Tạo khóa cho extension</h2>'
        . '<p>Extension dùng khóa này để gửi kết quả quét về tài khoản của bạn. Khóa chỉ dùng được cho việc gửi kết quả quét quảng cáo, thu hồi được bất cứ lúc nào.</p>'
        . '<form method="post" action="' . e(url('/ads/extension/key')) . '" class="ads-keyform">' . csrf_field() . '<label>Tên gợi nhớ<input name="name" maxlength="100" placeholder="Ví dụ: Chrome máy văn phòng"></label><button class="btn">Tạo khóa</button></form>';
    if ($keys) {
        $h .= '<div class="ads-tablewrap"><table class="lc-table ads-keys"><thead><tr><th>Tên</th><th>Khóa</th><th>Tạo lúc</th><th>Dùng gần nhất</th><th><span class="sr-only">Thu hồi</span></th></tr></thead><tbody>';
        foreach ($keys as $k) {
            $h .= '<tr><td>' . e($k['name']) . '</td><td><code>' . e($k['prefix']) . '…</code></td><td class="nowrap">' . e(lc_dt($k['created_at'])) . '</td><td class="nowrap">' . ($k['last_used_at'] ? e(lc_dt($k['last_used_at'])) : '<span class="muted">Chưa dùng</span>') . '</td>'
                . '<td><form method="post" action="' . e(url('/ads/extension/key/' . $k['id'] . '/revoke')) . '" class="inline" data-confirm="Thu hồi khóa ' . e($k['name']) . '? Extension đang dùng khóa này sẽ không gửi được kết quả nữa.">' . csrf_field() . '<button class="textbtn danger">Thu hồi</button></form></td></tr>';
        }
        $h .= '</tbody></table></div>';
    }
    $h .= '</div></li>'
        . '<li class="step"><span class="n">2</span><div><h2>Tải và cài extension vào Chrome</h2>'
        . '<p><a class="btn" href="' . e(url('/ads/extension.zip')) . '">' . icon('indexing') . 'Tải extension (zip)</a></p><ol class="plain-ol">'
        . '<li>Giải nén file zip vừa tải vào một thư mục cố định (đừng xóa thư mục này sau khi cài).</li>'
        . '<li>Mở <code>chrome://extensions</code>, bật <b>Developer mode</b> (Chế độ dành cho nhà phát triển) ở góc trên bên phải.</li>'
        . '<li>Bấm <b>Load unpacked</b> (Tải tiện ích đã giải nén), chọn thư mục vừa giải nén.</li>'
        . '<li>Bấm biểu tượng mảnh ghép trên thanh Chrome, ghim <b>BacklinkAZ: Quét quảng cáo đối thủ</b>.</li></ol>'
        . '<p class="hint">Extension chỉ có quyền trên adstransparency.google.com và ' . e(parse_url(ads_tool_origin(), PHP_URL_HOST) ?: '') . '. Bản extension: ' . ADS_EXT_VERSION . '. Khi tool có bản extension mới, tải lại zip, giải nén đè lên thư mục cũ rồi bấm nút tải lại ở chrome://extensions.</p></div></li>'
        . '<li class="step"><span class="n">3</span><div><h2>Quét</h2><ol class="plain-ol">'
        . '<li>Mở extension, dán khóa vào ô <b>Khóa</b>, bấm Lưu (chỉ làm một lần).</li>'
        . '<li>Gõ tên miền sàn, mỗi dòng một tên miền (ví dụ <code>deriv.com</code>), chọn số mẫu mở mỗi tài khoản (mặc định 3), bấm <b>Quét</b>. Extension tự mở Transparency Center trong một cửa sổ riêng.</li>'
        . '<li><b>Để cửa sổ đó hiện trên màn hình</b> (không thu nhỏ, không bị cửa sổ khác che kín) cho tới khi xong; bạn làm việc ở cửa sổ khác. Cửa sổ bị ẩn thì Chrome gần như dừng trang, nên extension tạm dừng và quét tiếp khi cửa sổ hiện lại. Extension mở khoảng 1 mẫu mỗi 7 đến 10 giây và nghỉ 30 giây khi Google báo 429; Google báo 429 liên tiếp nhiều lần thì extension dừng và báo quét lại sau.</li>'
        . '<li>Xong, kết quả tự gửi về trang <a href="' . e(url('/ads')) . '">Quét nhiều đối thủ</a>. Bấm Dừng giữa chừng thì có thể gửi phần đã quét xong.</li></ol>'
        . '<p class="hint">Extension chỉ đọc dữ liệu mà trang Transparency Center tự tải về trong Chrome của bạn, không tự gửi yêu cầu tới Google và không đọc token đăng nhập. Máy chủ của tool không gọi Transparency Center.</p></div></li></ol>';
    ads_render('Cài extension', $h, [['Quét nhiều đối thủ', '/ads']], '<p class="sub">Quét chạy trong Chrome của bạn; tool chỉ nhận kết quả.</p>');
}

function do_ads_key_create(): void
{
    $user = require_login();
    if ((int) val('SELECT COUNT(*) FROM api_keys WHERE user_id = ? AND revoked_at IS NULL', [$user['id']]) >= 10) {
        flash('Mỗi người tối đa 10 khóa đang dùng. Thu hồi khóa cũ trước khi tạo khóa mới.', 'err');
        redirect('/ads/extension');
    }
    $key = api_key_create((int) $user['id'], trim((string) ($_POST['name'] ?? '')));
    session_release();
    header('Cache-Control: no-store');
    page_ads_extension($key); // hiện khóa ngay trong trang trả về, không đưa qua phiên hay đường dẫn
}

function do_ads_key_revoke(int $id): void
{
    $user = require_login();
    q('UPDATE api_keys SET revoked_at = ? WHERE id = ? AND user_id = ? AND revoked_at IS NULL', [now(), $id, $user['id']]);
    flash('Đã thu hồi khóa.');
    redirect('/ads/extension');
}

/** Gói extension: thư mục extension/ của tool, điền sẵn địa chỉ tool. */
function do_ads_extension_zip(): void
{
    require_login();
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        exit('Máy chủ thiếu phần mở rộng zip của PHP.');
    }
    $dir   = dirname(__DIR__) . '/extension';
    $atc   = ads_atc_origin();
    $speed = $atc === ADS_ATC ? 1 : max(1, min(50, (int) cfg('ads_test_speed', 1))); // chỉ trang giả lập mới chạy nhanh hơn
    $repl  = ['__TOOL_ORIGIN__' => ads_tool_origin(), '__ATC_ORIGIN__' => $atc, '__EXT_VERSION__' => ADS_EXT_VERSION, '__SPEED__' => (string) $speed];
    $tmp   = tempnam(sys_get_temp_dir(), 'ext');
    $zip   = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    foreach (scandir($dir) ?: [] as $f) {
        if ($f[0] === '.' || !is_file("$dir/$f")) {
            continue;
        }
        $body = (string) file_get_contents("$dir/$f");
        if (preg_match('/\.(js|json|html|css)$/', $f)) {
            $body = strtr($body, $repl);
        }
        $zip->addFromString('backlinkaz-quet-ads/' . $f, $body);
    }
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="backlinkaz-quet-ads-v' . ADS_EXT_VERSION . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

/* ---------------- API cho extension (không dùng phiên, không CSRF; xác thực bằng khóa) ---------------- */

function api_json(int $code, array $data): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_user(): array
{
    $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    $key  = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? $m[1] : (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
    $u    = $key !== '' ? api_key_user($key) : null;
    if (!$u) {
        api_json(401, ['ok' => false, 'error' => 'Khóa không đúng hoặc đã bị thu hồi. Tạo khóa mới ở trang Cài extension của tool.']);
    }
    return $u;
}

function api_route(string $path): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($path === '/api/ads/ping' && $method === 'GET') {
        $u = api_user();
        api_json(200, ['ok' => true, 'email' => $u['email'], 'version' => APP_VERSION, 'extension' => ADS_EXT_VERSION]);
    }
    if ($path === '/api/ads/scans' && $method === 'POST') {
        $u   = api_user();
        $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($len > ADS_MAX_BYTES) {
            api_json(413, ['ok' => false, 'error' => 'Dữ liệu quá lớn.']);
        }
        $raw  = (string) file_get_contents('php://input', false, null, 0, ADS_MAX_BYTES + 1);
        $body = strlen($raw) <= ADS_MAX_BYTES ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            api_json(400, ['ok' => false, 'error' => 'Dữ liệu gửi lên không đúng định dạng JSON.']);
        }
        [$sid, $err] = ads_store((int) $u['id'], $body);
        if (!$sid) {
            api_json(422, ['ok' => false, 'error' => $err]);
        }
        $s = row('SELECT * FROM ads_scans WHERE id = ?', [$sid]);
        api_json(201, ['ok' => true, 'scan_id' => $sid, 'url' => ads_abs('/ads/scans/' . $sid), 'extension' => ADS_EXT_VERSION, 'accounts' => (int) $s['n_accounts'], 'creatives' => (int) $s['n_creatives'], 'opened' => (int) $s['n_opened']]);
    }
    api_json(404, ['ok' => false, 'error' => 'Không có đường dẫn này.']);
}
