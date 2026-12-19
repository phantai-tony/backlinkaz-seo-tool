<?php
/**
 * Google ADS → Quét dự án (v0.36.0, đổi tên ở v0.36.1): dashboard, các lần quét, một lần quét, quét trên máy chủ.
 * Extension Chrome và API của nó đã gỡ ở v0.37.1; đường dẫn cũ chỉ còn báo đã gỡ.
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

function ads_render(string $title, string $body, array $crumbs = [], string $sub = '', string $actions = '', string $js = ''): void
{
    render($title, $body, ['nav' => 'adsrivals', 'tool' => 'adsrivals', 'crumbs' => array_merge([['Google ADS', '/tools']], $crumbs), 'actions' => $actions, 'js' => $js,
        'sub' => $sub !== '' ? $sub : '<p class="sub">Tài khoản Google Ads đang chạy quảng cáo trỏ về tên miền các dự án, lấy từ Google Ads Transparency Center. Máy chủ tự quét, không cần cài gì.</p>']);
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
    foreach (['san', 'nuoc', 'dk', 'loai', 'tt', 'q'] as $k) {
        $f[$k] = short(trim((string) ($src[$k] ?? '')), 190);
    }
    $f['loai'] = ['Bên thứ ba' => 'Đối thủ', 'Chính sàn' => 'Chủ dự án'][$f['loai']] ?? $f['loai']; // v0.46.0: link cũ trước khi đổi tên
    $f['ngay'] = in_array((int) ($src['ngay'] ?? 0), [0, 30, 90, 180, 365], true) ? (int) ($src['ngay'] ?? 0) : 0;
    $f['u']    = max(0, (int) ($src['u'] ?? 0));
    $f['nhom'] = max(0, (int) ($src['nhom'] ?? 0)); // v0.45.0: nhóm dự án
    $f['xn']   = preg_match('/^[A-Z]{2}$/', (string) ($src['xn'] ?? '')) ? (string) $src['xn'] : ''; // v0.45.0: xem theo một nước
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
        if ($v === null || $v === '' || ($k === 'ngay' && (int) $v === 0) || (($k === 'u' || $k === 'nhom') && (int) $v === 0) || ($k === 'p' && (int) $v <= 1)
            || ($k === 'sort' && $v === 'so_mau' && ($q['dir'] ?? 'desc') === 'desc') || ($k === 'dir' && ($q['sort'] ?? 'so_mau') === 'so_mau' && $v === 'desc')) {
            continue;
        }
        $o[$k] = $v;
    }
    return $o;
}

function ads_apply(array $rows, array $f): array
{
    $q = fold((string) ($f['q'] ?? ''));
    return array_values(array_filter($rows, fn($r) => ($f['san'] === '' || $r['domain'] === $f['san'])
        && ($q === '' || str_contains(fold($r['name'] . ' ' . $r['legal'] . ' ' . $r['adv'] . ' ' . $r['domain']), $q))
        && ($f['nuoc'] === '' || in_array($f['nuoc'], $r['geo_list'], true))
        && ($f['dk'] === '' || $r['nuoc_dk'] === $f['dk'])
        && ($f['loai'] === '' || $r['loai'] === $f['loai'])
        && ($f['tt'] === '' || $r['con_chay'] === $f['tt'])
        && (!$f['ngay'] || (int) ($r['span'] ?? 0) >= $f['ngay'])));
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

/**
 * v0.44.0: bộ lọc bảng tài khoản, dùng chung cho dashboard và trang một lần quét.
 * $all: mọi tài khoản trước khi lọc (để đếm số ở từng lựa chọn); $extra: ô lọc riêng của trang; $hash: neo trang trả về.
 */
function ads_filter_form(array $all, array $f, string $path, string $extra = '', string $hash = '', array $keepQ = []): string
{
    foreach ($keepQ as $k => $v) { // tham số của trang giữ nguyên khi lọc và khi xóa lọc
        $extra .= '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">';
    }
    $cnt = ['san' => [], 'nuoc' => [], 'dk' => []];
    foreach ($all as $r) {
        $cnt['san'][$r['domain']] = ($cnt['san'][$r['domain']] ?? 0) + 1;
        $cnt['dk'][$r['nuoc_dk']] = ($cnt['dk'][$r['nuoc_dk']] ?? 0) + 1;
        foreach ($r['geo_list'] as $g) {
            $cnt['nuoc'][$g] = ($cnt['nuoc'][$g] ?? 0) + 1;
        }
    }
    $opt = fn(string $name, array $vals, string $cur): string => '<select name="' . $name . '">' . implode('', array_map(fn($v, $l) => '<option value="' . e((string) $v) . '"' . ((string) $v === (string) $cur ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($vals), $vals)) . '</select>';
    $on  = $f['q'] !== '' || $f['san'] !== '' || $f['nuoc'] !== '' || $f['dk'] !== '' || $f['loai'] !== '' || $f['tt'] !== '' || $f['ngay'];
    return '<form class="ads-filters panel" method="get" action="' . e(url($path)) . ($hash !== '' ? '#' . $hash : '') . '" aria-label="Bộ lọc tài khoản">'
        . '<label class="ads-fq">Tìm tài khoản<input type="search" name="q" value="' . e($f['q']) . '" placeholder="Tên, pháp nhân hoặc mã AR"></label>'
        . (count($cnt['san']) > 1 || $f['san'] !== '' ? ads_select('san', 'Dự án (tên miền)', 'Tất cả dự án', $cnt['san'], $f['san']) : '')
        . ads_select('nuoc', 'Quốc gia đang chạy', 'Tất cả quốc gia', $cnt['nuoc'], $f['nuoc'])
        . ads_select('dk', 'Nước đăng ký tài khoản', 'Tất cả nước', $cnt['dk'], $f['dk'])
        . '<label>Loại tài khoản' . $opt('loai', ['' => 'Tất cả', 'Đối thủ' => 'Đối thủ', 'Chủ dự án' => 'Chủ dự án'], $f['loai']) . '</label>'
        . '<label>Trạng thái' . $opt('tt', ['' => 'Tất cả', 'Còn chạy' => 'Còn chạy (7 ngày gần đây)', 'Đã ngừng' => 'Đã ngừng'], $f['tt']) . '</label>'
        . '<label>Thời gian chạy tối thiểu' . $opt('ngay', ['0' => 'Bất kỳ', '30' => 'Từ 30 ngày', '90' => 'Từ 90 ngày', '180' => 'Từ 180 ngày', '365' => 'Từ 1 năm'], (string) $f['ngay']) . '</label>'
        . $extra
        . ($f['sort'] !== 'so_mau' || $f['dir'] !== 'desc' ? '<input type="hidden" name="sort" value="' . e($f['sort']) . '"><input type="hidden" name="dir" value="' . e($f['dir']) . '">' : '')
        . '<div class="ads-fbtns"><button class="btn">Lọc</button>' . ($on ? '<a class="btn quiet" href="' . e(url($path, $keepQ)) . ($hash !== '' ? '#' . $hash : '') . '">Xóa lọc</a>' : '') . '</div></form>';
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
    $jobs  = rows("SELECT j.*, u.email FROM ads_jobs j LEFT JOIN users u ON u.id = j.user_id WHERE j.kind = 'domain' AND (j.status IN ('queued','running') OR j.finished_at > ?)" . $where . ' ORDER BY j.id DESC LIMIT 20', [gmdate('Y-m-d H:i:s', time() - 86400)]);
    $live  = (bool) array_filter($jobs, fn($j) => in_array($j['status'], ADS_JOB_ACTIVE, true));
    $h     = '<section class="panel" id="quet"' . ($live ? ' data-autoreload="15"' : '') . '><h2>Quét trên máy chủ</h2>';
    if (!$ready) {
        $h .= '<div class="flash warn">Máy chủ chưa quét được: ' . e($why) . ($admin ? ' Cài Chrome trên VPS theo README (mục Nâng cấp lên v0.37.0), cron tự kiểm tra lại trong 1 phút.' : ' Báo quản trị viên cài Chrome trên máy chủ.') . '</div>';
    }
    $h .= '<form method="post" action="' . e(url('/ads/jobs')) . '" class="ads-jobform">' . csrf_field()
        . '<label>Tên miền dự án, mỗi dòng một tên miền (tối đa ' . ADS_MAX_DOMAINS . ')<textarea name="domains" rows="3" required spellcheck="false" placeholder="deriv.com&#10;exness.com"></textarea></label>'
        . '<div class="ads-jobopts"><button class="btn"' . ($ready ? '' : ' disabled') . '>Quét</button></div>'
        . '<p class="hint">Máy chủ tự quét bằng Chrome chạy ngầm, bạn đóng trang này cũng được; xong thì kết quả hiện ở bảng bên dưới và trang Các lần quét. Mỗi lúc máy chủ quét một lần; nếu máy ở nhà đang kết nối thì nó nhận lần quét tiếp theo, hai máy chạy song song. Các lần khác xếp hàng. Với mỗi tên miền, tool liệt kê hết mẫu, đọc trang từng tài khoản, rồi xét lần lượt ' . count(ads_geo_list()) . ' nước để biết số mẫu thật ở mỗi nước: khoảng 3 đến 4 phút một tên miền nhỏ, 5 đến 8 phút với dự án có nhiều quảng cáo. Google giới hạn liên tục thì máy chủ dừng và lưu các tên miền đã quét xong.</p></form>' . ads_agent_line() . ($admin ? '<p class="hint"><a href="' . e(url('/ads/agents')) . '">Máy ở nhà</a>: quét tiếp khi máy chủ bị Google giới hạn.</p>' : '');
    if ($jobs) {
        $h .= '<div class="ads-tablewrap"><table class="lc-table ads-jobs"><thead><tr><th>Tạo lúc</th><th>Tên miền</th><th>Tình trạng</th>' . ($admin ? '<th>Người tạo</th>' : '') . '<th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
        $badge = ['queued' => ['Đang chờ', 'muted'], 'running' => ['Đang quét', 'info'], 'done' => ['Xong', 'good'], 'stopped' => ['Đã dừng', 'muted'], 'blocked' => ['Google giới hạn', 'serious'], 'error' => ['Lỗi', 'critical']];
        foreach ($jobs as $j) {
            [$lab, $kind] = $badge[$j['status']] ?? [$j['status'], 'muted'];
            $mine = (int) $j['user_id'] === (int) $user['id'] || $admin;
            $h   .= '<tr><td class="nowrap">' . e(lc_dt($j['created_at'], 'd/m H:i')) . '</td><td class="ads-doms">' . e($j['domains']) . (($j['runner'] ?? 'server') === 'pc' ? ' ' . lc_badge('Máy ở nhà', 'info') : '') . ((int) $j['per_adv'] ? '<small class="cellnote">Cách quét cũ (' . (int) $j['per_adv'] . ' mẫu mỗi tài khoản), nên quét lại</small>' : '') . '</td>'
                . '<td>' . lc_badge($lab, $kind) . '<small class="cellnote ads-jobline">' . e(ads_job_line($j)) . '</small></td>' . ($admin ? '<td>' . e((string) $j['email']) . '</td>' : '')
                . '<td class="nowrap"><div class="ads-rowacts">' . ($j['scan_id'] ? '<a href="' . e(url('/ads/scans/' . $j['scan_id'])) . '">Xem kết quả</a>' : '')
                . ($mine && in_array($j['status'], ADS_JOB_ACTIVE, true) && !(int) $j['stop_req'] ? '<form method="post" action="' . e(url('/ads/jobs/' . $j['id'] . '/stop')) . '" class="inline" data-confirm="Dừng lần quét ' . e($j['domains']) . '? Các tên miền đã quét xong vẫn được lưu.">' . csrf_field() . '<button class="textbtn danger">Dừng</button></form>' : '')
                . ((int) $j['stop_req'] && in_array($j['status'], ADS_JOB_ACTIVE, true) ? '<span class="muted">Đang dừng…</span>' : '')
                . (!in_array($j['status'], ADS_JOB_ACTIVE, true) ? ads_rescan_btn(explode(',', (string) $j['domains'])) : '') . '</div></td></tr>';
        }
        $h .= '</tbody></table></div>';
    }
    return $h . '</section>';
}

/** Nút Quét lại: xếp một lần quét mới (trên máy chủ) cho các tên miền này. */
function ads_rescan_btn(array $domains, string $label = 'Quét lại', string $cls = 'textbtn'): string
{
    $doms = array_values(array_filter(array_map('trim', $domains)));
    if (!$doms) {
        return '';
    }
    return '<form method="post" action="' . e(url('/ads/jobs')) . '" class="inline">' . csrf_field() . '<input type="hidden" name="domains" value="' . e(implode("\n", $doms)) . '">'
        . '<button class="' . e($cls) . '" title="' . e('Quét lại ' . implode(', ', $doms) . ' bằng một lần quét mới') . '">' . e($label) . '</button></form>';
}

function do_ads_job_create(): void
{
    $user = require_login();
    [$ready, $why] = ads_server_ready();
    if (!$ready) {
        flash('Máy chủ chưa quét được: ' . $why, 'err');
        redirect('/ads');
    }
    [$id, $err] = ads_job_create((int) $user['id'], preg_split('/[\s,;]+/', (string) ($_POST['domains'] ?? '')) ?: []);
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
    header('Location: ' . url(($_POST['back'] ?? '') === '/ads/watch' ? '/ads/watch' : '/ads') . '#quet');
    exit;
}

/* ---------------- dashboard ---------------- */

function page_ads(): void
{
    $user  = require_login();
    $f     = ads_filters($_GET);
    $admin = !empty($user['is_admin']);
    [$pairs, $group, $missing] = ads_scope_pairs($user, $f);
    $sl    = ads_collect($pairs);
    $all   = ads_flat($sl);
    $rows  = ads_apply($all, $f);
    $link  = fn(array $over = []): string => url('/ads', ads_query($f, $over));

    $acts = '<a class="btn quiet" href="' . e(url('/ads/scans')) . '">Các lần quét</a><a class="btn quiet" href="' . e(url('/ads/groups')) . '">Nhóm dự án</a>'
        . ($rows ? '<a class="btn" href="' . e(url('/ads/export', ads_query($f, ['xn' => null]))) . '">Tải Excel</a>' : '');
    if (!$pairs) {
        $h = ads_jobs_panel($user) . ($group || ads_group_list($user) ? ads_scope_bar($user, $f, $pairs, $group, $missing) : '')
            . '<p class="muted">' . ($group ? 'Chưa dự án nào trong nhóm này có lần quét.' : 'Chưa có kết quả nào. Gõ tên miền các dự án ở ô phía trên rồi bấm Quét; xong thì bảng so sánh, ma trận quốc gia và chi tiết từng dự án hiện ở đây.') . '</p>';
        ads_render('Quét dự án', $h, [], '', $acts, 'domains.js');
        return;
    }

    // v0.45.0: so sánh các dự án trước, chi tiết tài khoản ở cuối
    $stats  = array_map('ads_site_stats', $sl);
    $shared = ads_shared_accounts($all);
    $nAdv   = count(array_unique(array_column($all, 'adv')));
    $nRunA  = count(array_unique(array_column(array_filter($all, fn($r) => $r['act'] > 0), 'adv')));
    $geoAll = [];
    foreach ($sl as $x) {
        foreach ($x['geo_mode'] ? $x['countries'] : [] as $c) {
            if ($c['n'] > 0) {
                $geoAll[$c['iso']] = true;
            }
        }
    }
    $lead = $stats;
    usort($lead, fn($a, $b) => $b['n'] <=> $a['n']);
    $h = ads_jobs_panel($user) . ads_scope_bar($user, $f, $pairs, $group, $missing);
    $h .= '<div class="kpis"><div><b>' . lc_n(count($stats)) . '</b><span>dự án đang so</span></div><div><b>' . lc_n($nAdv) . '</b><span>tài khoản quảng cáo (không trùng)</span></div>'
        . '<div><b>' . lc_n($nRunA) . '</b><span>tài khoản còn chạy (7 ngày)</span></div><div><b>' . lc_n(count($geoAll)) . '</b><span>quốc gia có quảng cáo</span></div>'
        . '<div><b>' . lc_n(count($shared)) . '</b><span>đối thủ chạy cho nhiều dự án</span></div></div>';
    if (count($lead) > 1) {
        $h .= '<p class="ads-lead">Nhiều quảng cáo nhất: <b>' . e($lead[0]['domain']) . '</b> với ' . lc_n($lead[0]['n']) . ' mẫu, ' . lc_n($lead[0]['acc']) . ' tài khoản'
            . ($lead[0]['countries'] ? ', ở ' . lc_n($lead[0]['countries']) . ' nước' : '') . '. Ít nhất: <b>' . e($lead[count($lead) - 1]['domain']) . '</b> với ' . lc_n($lead[count($lead) - 1]['n']) . ' mẫu.</p>';
    }
    $h .= ads_compare_table($stats, $user);
    if (count($stats) > 1) {
        $h .= ads_compare_chart($stats);
    }
    $h .= ads_country_matrix($sl, $f) . ads_country_view($sl, $f) . ads_shared_section($shared);

    // tất cả tài khoản: lọc, sắp xếp, chia trang
    $sorted = ads_sort($rows, $f['sort'], $f['dir']);
    $total  = count($sorted);
    $pages  = max(1, (int) ceil($total / ADS_PER_PAGE));
    $page   = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
    $slice  = array_slice($sorted, ($page - 1) * ADS_PER_PAGE, ADS_PER_PAGE);
    $back   = '/ads' . (($q = http_build_query(ads_query($f, ['p' => $page]))) !== '' ? '?' . $q : '');
    $keepQ  = array_filter(['nhom' => $f['nhom'] ?: null, 'u' => $f['u'] ?: null, 'xn' => $f['xn'] ?: null]);
    $h .= '<section class="panel flush" id="bang"><div class="panelhead pad"><h2>Tất cả tài khoản <span class="muted">(' . ($total !== count($all) ? lc_n($total) . ' / ' : '') . lc_n(count($all)) . ')</span></h2></div>'
        . ads_filter_form($all, $f, '/ads', '', 'bang', $keepQ)
        . '<p class="hint ads-pad">Bấm tiêu đề cột để sắp xếp, bấm tên dự án để xem chi tiết dự án đó. "Xem" mở mọi quảng cáo của tài khoản trên Transparency Center. Nút Chủ dự án / Đối thủ ghi nhận loại tài khoản cho các lần xuất Excel sau.</p>'
        . ads_table($slice, $f, $link, $back, $user, true) . '</section>'
        . lc_pager($total, $page, ADS_PER_PAGE, fn(int $p) => $link(['p' => $p]) . '#bang');
    $h .= ads_hidden_section($sl, $back, $user);
    $h .= '<details class="panel ads-notes"><summary>Cách đọc số liệu</summary><p>Nguồn là Google Ads Transparency Center, vùng "Anywhere", mọi thời gian. Mỗi dự án lấy lần quét mới nhất' . ($admin ? ' (trong phạm vi người quét đang chọn)' : ' của bạn') . ', ngày quét ở cột Ngày quét. "Còn chạy" là có mẫu hiển thị trong 7 ngày trước ngày quét. Số mẫu là số đếm thật khi tool cuộn hết danh sách. Số theo quốc gia: tool liệt kê lại danh sách mẫu với bộ lọc vùng của từng nước, là số mẫu từng hiển thị ở nước đó (chưa tách mẫu còn chạy theo nước). Một mẫu chạy ở nhiều nước được đếm ở mỗi nước. "Loại" do tool đoán theo tên tài khoản, cộng các tài khoản đã xác nhận là chủ dự án hoặc đối thủ.</p></details>';
    ads_render('Quét dự án', $h, [], '', $acts, 'domains.js');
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
    $h = '<div class="ads-tablewrap"><table class="lc-table ads-table lc-sortable"><thead><tr>' . $th('ten_mien', 'Dự án') . $th('tai_khoan', 'Tài khoản') . $th('phap_nhan', 'Pháp nhân đã xác minh')
        . $th('nuoc_dk', 'Nước đăng ký') . $th('loai', 'Loại') . $th('so_mau', 'Số mẫu', true) . $th('con_chay', 'Còn chạy', true) . $th('bat_dau', 'Bắt đầu') . $th('gan_nhat', 'Gần nhất')
        . $th('so_ngay', 'Số ngày chạy', true) . $th('quoc_gia', 'Quốc gia chạy (số mẫu)') . $th('tong_qc', 'Tổng QC của TK') . '<th>Link</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td class="nowrap" title="Quét ngày ' . e(lc_dt($r['scanned_at'], 'd/m/Y')) . '"><a href="' . e(ads_site_url($r['domain'])) . '">' . e($r['domain']) . '</a></td>'
            . '<td class="ads-name"><b>' . e($r['name']) . '</b><small class="cellnote">' . e($r['adv']) . '</small></td><td>' . e($r['legal']) . '</td><td>' . e($r['nuoc_dk']) . '</td>'
            . '<td class="ads-type">' . ads_type_cell($r, $back, $user) . '</td><td class="num">' . lc_n($r['n']) . '</td>'
            . '<td class="num' . ($r['act'] > 0 ? ' ads-on' : '') . '">' . lc_n($r['act']) . '</td><td class="nowrap">' . e(ads_d($r['first'])) . '</td><td class="nowrap">' . e(ads_d($r['last'])) . '</td>'
            . '<td class="num">' . ($r['span'] !== null ? lc_n($r['span']) : '') . '</td><td class="ads-geo">' . ($r['geo'] !== '' ? e($r['geo']) : '<span class="muted">' . ($r['geo_mode'] ? 'Không rõ' : 'Chưa mở mẫu') . '</span>') . '</td>'
            . '<td class="nowrap">' . e($r['total']) . '</td><td><a href="' . e($r['link']) . '" target="_blank" rel="noopener">Xem</a></td></tr>';
    }
    if (!$rows) {
        $h .= '<tr><td colspan="13" class="muted">Không có tài khoản nào khớp bộ lọc.</td></tr>';
    }
    return $h . '</tbody></table></div>';
}

/** Ô Loại: nhãn và nút xác nhận chủ dự án / đối thủ. */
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
        $btns = ($r['type'] !== ADS_TYPE_OWN ? $form('own', 'Chủ dự án') : '') . ($r['type'] !== ADS_TYPE_THIRD ? $form('third', 'Đối thủ') : '');
    }
    $btns .= '<form method="post" action="' . e(url('/ads/mark')) . '" class="inline" data-confirm="' . e('Loại ' . $r['name'] . ' khỏi dự án ' . $r['domain'] . '? Tài khoản này sẽ không còn tính trong bảng, số liệu và Excel; khôi phục được ở mục "Đối thủ đã loại".') . '">' . csrf_field()
        . '<input type="hidden" name="scan" value="' . (int) $r['scan_id'] . '"><input type="hidden" name="domain" value="' . e($r['domain']) . '"><input type="hidden" name="adv" value="' . e($r['adv']) . '"><input type="hidden" name="kind" value="hide"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<button class="textbtn danger" title="' . e('Loại khỏi dự án: ' . $r['name']) . '">Loại</button></form>'; // v0.47.0
    return lc_badge($label, $kind) . '<span class="ads-markbtns">' . $btns . aw_follow_btn($r, $back, $user) . '</span>';
}

/** v0.47.0: danh sách tài khoản đã loại khỏi các dự án đang xem, kèm nút Khôi phục. */
function ads_hidden_section(array $slices, string $back, array $user): string
{
    $rows = array_merge([], ...array_map(fn($x) => $x['hidden'] ?? [], $slices));
    if (!$rows) {
        return '';
    }
    $multi = count(array_unique(array_column($rows, 'domain'))) > 1 || count($slices) > 1;
    $h = '<details class="panel flush ads-more" id="da-loai"><summary class="pad">Đối thủ đã loại (' . count($rows) . ')</summary><p class="hint ads-pad">Các tài khoản này không tính trong bảng, số liệu, quốc gia và Excel của dự án. Bấm Khôi phục để tính lại.</p>'
        . '<div class="ads-tablewrap"><table class="lc-table"><thead><tr><th>Tài khoản</th>' . ($multi ? '<th>Dự án</th>' : '') . '<th class="num">Số mẫu</th><th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $can = !$r['shared'] || !empty($user['is_admin']);
        $h  .= '<tr><td><b>' . e($r['name']) . '</b><small class="cellnote">' . e(($r['legal'] !== '' ? $r['legal'] . ' · ' : '') . $r['adv']) . ($r['shared'] ? ' · loại cho mọi người' : '') . '</small></td>'
            . ($multi ? '<td>' . e($r['domain']) . '</td>' : '') . '<td class="num">' . lc_n($r['n']) . '</td><td class="nowrap">'
            . ($can ? '<form method="post" action="' . e(url('/ads/mark')) . '" class="inline">' . csrf_field() . '<input type="hidden" name="scan" value="' . (int) $r['scan_id'] . '"><input type="hidden" name="domain" value="' . e($r['domain']) . '"><input type="hidden" name="adv" value="' . e($r['adv']) . '"><input type="hidden" name="kind" value="clear"><input type="hidden" name="back" value="' . e($back) . '"><button class="textbtn">Khôi phục</button></form>'
                : '<span class="muted">Quản trị viên đã loại</span>') . '</td></tr>';
    }
    return $h . '</tbody></table></div></details>';
}

/* ---------------- biểu đồ (HTML/CSS, không thư viện ngoài) ---------------- */

function ads_chart_time(array $rows, int $max = 40, string $title = 'Thời gian chạy của từng tài khoản', string $hint = 'Mỗi vạch đi từ ngày bắt đầu sớm nhất đến ngày hiển thị gần nhất'): string
{
    $rows = array_values(array_filter($rows, fn($r) => $r['first_ts'] && $r['last_ts']));
    $all  = count($rows);
    usort($rows, fn($a, $b) => $b['n'] <=> $a['n']);
    $rows = array_slice($rows, 0, $max);
    usort($rows, fn($a, $b) => ($a['first_ts'] <=> $b['first_ts']) ?: strcmp($a['name'], $b['name']));
    $h = '<section class="panel" id="dong-thoi-gian"><h2>' . e($title) . '</h2><p class="hint">' . e($hint) . ($all > $max ? ' (' . $max . ' tài khoản nhiều mẫu nhất trong ' . $all . ')' : ' (' . $all . ' tài khoản, xếp theo ngày bắt đầu)') . '. Rê chuột vào vạch để xem ngày và số mẫu.</p>'
        . '<p class="ads-legend"><span><i class="sw run"></i>Đối thủ, còn chạy</span><span><i class="sw third"></i>Đối thủ, đã ngừng</span><span><i class="sw stop"></i>Chủ dự án</span></p>';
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
        $cls  = $r['loai'] === 'Chủ dự án' ? 'stop' : ($r['con_chay'] === 'Còn chạy' ? 'run' : 'third');
        $tip  = $r['name'] . ' · ' . $r['domain'] . ' · ' . $r['loai'] . ' · ' . $r['nuoc_dk'] . '. ' . ads_d($r['first']) . ' → ' . ads_d($r['last']) . ' (' . lc_n($r['span']) . ' ngày), ' . lc_n($r['n']) . ' mẫu, ' . mb_strtolower($r['con_chay']);
        $left = $pct($r['first_ts']);
        $w    = max(0.6, $pct($r['last_ts'] + 86400) - $left);
        $name = mb_strlen($r['name']) > 28 ? mb_substr($r['name'], 0, 27) . '…' : $r['name'];
        $h   .= '<div class="row" role="listitem" title="' . e($tip) . '"><span class="lab">' . e($name) . '</span><span class="track"><i class="' . $cls . '" style="left:' . $left . '%;width:' . round($w, 3) . '%"></i></span><span class="days" aria-hidden="true">' . ($r['span'] > 0 ? lc_n($r['span']) . ' ngày' : '') . '</span><span class="sr-only">' . e($tip) . '</span></div>';
    }
    return $h . '<div class="row axis" aria-hidden="true"><span class="lab"></span><span class="track ticks">' . $ticks . '</span><span class="days"></span></div></div></section>';
}

/* ---------------- xuất Excel ---------------- */

function do_ads_export(): void
{
    $user  = require_login();
    $f     = ads_filters($_GET);
    [$pairs] = ads_scope_pairs($user, $f);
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
    $sl   = ads_collect(array_map(fn($d) => [$scan, $d], $doms));
    $f    = ads_filters($_GET);
    $f['u'] = 0;
    if (ads_query($f) !== []) { // v0.44.0: tải Excel theo bộ lọc đang chọn ở trang lần quét
        foreach ($sl as &$s) {
            $keep = array_flip(array_column(ads_apply(ads_flat([$s]), $f), 'adv'));
            $s['accounts'] = array_values(array_filter($s['accounts'], fn($a) => isset($keep[$a['adv']])));
        }
        unset($s);
    }
    ads_send_excel($sl);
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

/** v0.44.0: cột sắp xếp của danh sách lần quét: khóa => [biểu thức SQL, chiều mặc định, tên cột]. */
const ADS_SCAN_SORTS = [
    'ngay' => ['s.scanned_at', 'desc', 'ngày quét'], 'ten' => ['s.domains', 'asc', 'tên miền'], 'so_tm' => ['n_domains', 'desc', 'số tên miền'],
    'tk' => ['s.n_accounts', 'desc', 'số tài khoản'], 'mau' => ['s.n_creatives', 'desc', 'số mẫu quảng cáo'], 'mo' => ['s.n_opened', 'desc', 'số mẫu đã mở'],
    'tt' => ['s.status', 'asc', 'tình trạng'], 'nguoi' => ['u.email', 'asc', 'người quét'],
];

/** Bộ lọc danh sách lần quét từ đường dẫn. */
function ads_scan_filters(array $src, bool $admin): array
{
    $day = fn(string $k): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($src[$k] ?? '')) ? (string) $src[$k] : '';
    $f = [
        'q'   => short(strtolower(trim((string) ($src['q'] ?? ''))), 190),
        'tt'  => in_array($src['tt'] ?? '', ['finished', 'running', 'partial'], true) ? (string) $src['tt'] : '',
        'may' => in_array($src['may'] ?? '', ['server', 'pc', 'ext'], true) ? (string) $src['may'] : '',
        'tu'  => $day('tu'), 'den' => $day('den'),
        'u'   => $admin ? max(0, (int) ($src['u'] ?? 0)) : 0,
    ];
    $f['sort'] = isset(ADS_SCAN_SORTS[$src['sort'] ?? '']) && (($src['sort'] ?? '') !== 'nguoi' || $admin) ? (string) $src['sort'] : 'ngay';
    $f['dir']  = in_array($src['dir'] ?? '', ['asc', 'desc'], true) ? (string) $src['dir'] : ADS_SCAN_SORTS[$f['sort']][1];
    return $f;
}

/** Tham số đường dẫn của danh sách lần quét, bỏ giá trị mặc định. */
function ads_scan_query(array $f, array $over = []): array
{
    $q = array_merge($f, $over);
    $o = [];
    foreach ($q as $k => $v) {
        if ($v === null || $v === '' || ($k === 'u' && (int) $v === 0) || ($k === 'p' && (int) $v <= 1)
            || ($k === 'sort' && $v === 'ngay' && ($q['dir'] ?? 'desc') === 'desc') || ($k === 'dir' && ($q['sort'] ?? 'ngay') === 'ngay' && $v === 'desc')) {
            continue;
        }
        $o[$k] = $v;
    }
    return $o;
}

/** Ngày giờ Việt Nam (đầu hoặc cuối ngày) đổi sang UTC để so với scanned_at. */
function ads_vn_day_utc(string $day, bool $end): string
{
    $d = new DateTimeImmutable($day . ($end ? ' 23:59:59' : ' 00:00:00'), new DateTimeZone('Asia/Ho_Chi_Minh'));
    return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function page_ads_scans(): void
{
    $user  = require_login();
    $admin = !empty($user['is_admin']);
    $f     = ads_scan_filters($_GET, $admin);
    $per   = 30;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $w     = [];
    $args  = [];
    if (!$admin) {
        $w[] = 's.user_id = ' . (int) $user['id'];
    } elseif ($f['u']) {
        $w[] = 's.user_id = ' . (int) $f['u'];
    }
    if ($f['q'] !== '') {
        $w[] = 'LOWER(s.domains) LIKE ?';
        $args[] = '%' . str_replace(['%', '_'], ['', ''], $f['q']) . '%';
    }
    if ($f['tt'] !== '') {
        $w[] = 's.status = ?';
        $args[] = $f['tt'];
    }
    if ($f['may'] === 'server' || $f['may'] === 'pc') {
        $w[] = 's.ext_version LIKE ?';
        $args[] = ($f['may'] === 'server' ? 'máy chủ' : 'máy ở nhà') . '%';
    } elseif ($f['may'] === 'ext') {
        $w[] = "s.ext_version NOT LIKE 'máy chủ%' AND s.ext_version NOT LIKE 'máy ở nhà%'";
    }
    if ($f['tu'] !== '') {
        $w[] = 's.scanned_at >= ?';
        $args[] = ads_vn_day_utc($f['tu'], false);
    }
    if ($f['den'] !== '') {
        $w[] = 's.scanned_at <= ?';
        $args[] = ads_vn_day_utc($f['den'], true);
    }
    $where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
    $from  = ' FROM ads_scans s LEFT JOIN users u ON u.id = s.user_id' . $where;
    $sum   = row('SELECT COUNT(*) AS n, COALESCE(SUM(s.n_accounts), 0) AS acc, COALESCE(SUM(s.n_creatives), 0) AS cr' . $from, $args);
    $total = (int) $sum['n'];
    $pages = max(1, (int) ceil($total / $per));
    $page  = min($page, $pages);
    [$col, , ] = ADS_SCAN_SORTS[$f['sort']];
    $dir   = $f['dir'] === 'asc' ? 'ASC' : 'DESC';
    $list  = rows('SELECT s.*, u.email, (SELECT COUNT(*) FROM ads_domains d WHERE d.scan_id = s.id) AS n_domains' . $from . ' ORDER BY ' . $col . ' ' . $dir . ', s.id ' . $dir . ' LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $args);
    $link  = fn(array $over = []): string => url('/ads/scans', ads_scan_query($f, $over));
    $th    = function (string $key, bool $num = false) use ($f, $link): string {
        $label = ['ngay' => 'Ngày quét', 'ten' => 'Tên miền', 'so_tm' => 'Số tên miền', 'tk' => 'Tài khoản', 'mau' => 'Mẫu quảng cáo', 'mo' => 'Mẫu đã mở', 'tt' => 'Tình trạng', 'nguoi' => 'Người quét'][$key];
        $on    = $f['sort'] === $key;
        $next  = $on ? ($f['dir'] === 'asc' ? 'desc' : 'asc') : ADS_SCAN_SORTS[$key][1];
        return '<th' . ($num ? ' class="num"' : '') . ($on ? ' aria-sort="' . ($f['dir'] === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>'
            . sort_button($label, $link(['sort' => $key, 'dir' => $next, 'p' => null]) . '#lan-quet', $on ? $f['dir'] : '', sort_say(ADS_SCAN_SORTS[$key][2], $on, $f['dir'], $next)) . '</th>';
    };
    $sel = fn(string $name, array $vals, string $cur): string => '<select name="' . $name . '">' . implode('', array_map(fn($v, $l) => '<option value="' . e((string) $v) . '"' . ((string) $v === (string) $cur ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($vals), $vals)) . '</select>';
    $who = '';
    if ($admin) {
        $uo = ['0' => 'Tất cả'];
        foreach (rows('SELECT DISTINCT u.id, u.email FROM ads_scans s JOIN users u ON u.id = s.user_id ORDER BY u.email') as $u) {
            $uo[(string) $u['id']] = $u['email'];
        }
        $who = '<label>Người quét' . $sel('u', $uo, (string) $f['u']) . '</label>';
    }
    $on = $f['q'] !== '' || $f['tt'] !== '' || $f['may'] !== '' || $f['tu'] !== '' || $f['den'] !== '' || $f['u'];
    $h  = '<form class="ads-filters panel" method="get" action="' . e(url('/ads/scans')) . '" aria-label="Lọc lần quét">'
        . '<label class="ads-fq">Tên miền<input type="search" name="q" value="' . e($f['q']) . '" placeholder="vd. deriv"></label>'
        . '<label>Tình trạng' . $sel('tt', ['' => 'Tất cả', 'finished' => 'Xong', 'running' => 'Đang quét tiếp', 'partial' => 'Dừng giữa chừng'], $f['tt']) . '</label>'
        . '<label>Máy quét' . $sel('may', ['' => 'Tất cả', 'server' => 'Máy chủ', 'pc' => 'Máy ở nhà', 'ext' => 'Extension (bản cũ)'], $f['may']) . '</label>'
        . '<label>Từ ngày<input type="date" name="tu" value="' . e($f['tu']) . '"></label>'
        . '<label>Đến ngày<input type="date" name="den" value="' . e($f['den']) . '"></label>'
        . $who
        . ($f['sort'] !== 'ngay' || $f['dir'] !== 'desc' ? '<input type="hidden" name="sort" value="' . e($f['sort']) . '"><input type="hidden" name="dir" value="' . e($f['dir']) . '">' : '')
        . '<div class="ads-fbtns"><button class="btn">Lọc</button>' . ($on ? '<a class="btn quiet" href="' . e(url('/ads/scans')) . '">Xóa lọc</a>' : '') . '</div></form>';
    $h .= '<section class="panel flush" id="lan-quet"><div class="panelhead pad"><h2>' . ($on ? 'Lần quét khớp bộ lọc' : 'Các lần quét') . ' <span class="muted">(' . lc_n($total) . ')</span></h2>'
        . ($total ? '<span class="hint">Cộng lại ' . lc_n((int) $sum['acc']) . ' tài khoản, ' . lc_n((int) $sum['cr']) . ' mẫu quảng cáo</span>' : '') . '</div>'
        . '<div class="ads-tablewrap"><table class="lc-table lc-list lc-sortable"><thead><tr>' . $th('ngay') . $th('ten') . $th('so_tm', true) . $th('tk', true) . $th('mau', true) . $th('mo', true) . $th('tt')
        . ($admin ? $th('nguoi') : '') . '<th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
    foreach ($list as $s) {
        $ev = (string) $s['ext_version'];
        $st = ($s['status'] === 'running' ? lc_badge('Đang quét tiếp', 'info') : ($s['status'] === 'partial' ? lc_badge('Dừng giữa chừng', 'warning') : lc_badge('Xong', 'good')))
            . '<small class="cellnote">' . (str_starts_with($ev, 'máy chủ') ? 'Quét trên máy chủ' : (str_starts_with($ev, 'máy ở nhà') ? 'Quét trên máy ở nhà' : 'Quét bằng extension')) . '</small>';
        $h .= '<tr><td class="nowrap">' . e(lc_dt($s['scanned_at'], 'd/m/Y H:i')) . '</td><td class="ads-doms"><a href="' . e(url('/ads/scans/' . $s['id'])) . '"><b>' . e($s['domains']) . '</b></a></td>'
            . '<td class="num">' . lc_n((int) $s['n_domains']) . '</td><td class="num">' . lc_n((int) $s['n_accounts']) . '</td><td class="num">' . lc_n((int) $s['n_creatives']) . '</td><td class="num">' . lc_n((int) $s['n_opened']) . '</td><td class="nowrap">' . $st . '</td>'
            . ($admin ? '<td>' . e((string) $s['email']) . '</td>' : '')
            . '<td class="nowrap"><div class="ads-rowacts"><a href="' . e(url('/ads/scans/' . $s['id'])) . '">Xem</a><a href="' . e(url('/ads/scans/' . $s['id'] . '/export')) . '">Excel</a>' . ads_rescan_btn(explode(',', (string) $s['domains']))
            . (ads_can_delete($s, $user) ? '<form method="post" action="' . e(url('/ads/scans/' . $s['id'] . '/delete')) . '" class="inline" data-confirm="Xóa lần quét ' . e($s['domains']) . ' ngày ' . e(lc_dt($s['scanned_at'], 'd/m/Y')) . '? Không hoàn tác được.">' . csrf_field() . '<button class="textbtn danger">Xóa</button></form>' : '') . '</div></td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="' . ($admin ? 9 : 8) . '" class="muted">' . ($on ? 'Không có lần quét nào khớp bộ lọc.' : 'Chưa có lần quét nào. Gõ tên miền ở trang <a href="' . e(url('/ads')) . '#quet">Quét dự án</a> rồi bấm Quét.') . '</td></tr>';
    }
    $h .= '</tbody></table></div></section>' . lc_pager($total, $page, $per, fn(int $p) => $link(['p' => $p]) . '#lan-quet');
    ads_render('Các lần quét', $h, [['Quét dự án', '/ads']], '<p class="sub">' . ($admin ? 'Lần quét của mọi người (bạn là quản trị viên).' : 'Lần quét của bạn.') . ' Bấm tiêu đề cột để sắp xếp.</p>',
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
    $one   = count($doms) === 1 && $sl[0]['accounts'];
    $h     = $one ? '' : '<div class="kpis"><div><b>' . lc_n(count($doms)) . '</b><span>tên miền</span></div><div><b>' . lc_n(count($flat)) . '</b><span>tài khoản quảng cáo</span></div><div><b>' . lc_n((int) $scan['n_creatives']) . '</b><span>mẫu quảng cáo</span></div>'
        . (!empty($scan['geo_mode']) ? '<div><b>' . lc_n(count(array_unique(array_merge([], ...array_map(fn($x) => array_column(array_filter($x['countries'], fn($c) => $c['n'] > 0), 'iso'), $sl))))) . '</b><span>quốc gia có quảng cáo</span></div>'
            : '<div><b>' . lc_n((int) $scan['n_opened']) . '</b><span>mẫu đã mở (' . (int) $scan['per_adv'] . ' mỗi tài khoản)</span></div>') . '<div><b>' . lc_n((int) $scan['err429']) . '</b><span>lần Google báo 429</span></div></div>';
    if ($one) { // v0.45.1: lần quét một website: dashboard tổng quan ở đầu trang
        $h .= ads_site_overview($sl[0], $scan, (int) $scan['err429']);
    } elseif (count($doms) > 1) { // nhiều website: so sánh trước
        $stats = array_map('ads_site_stats', array_values(array_filter($sl, fn($x) => $x['accounts'])));
        if ($stats) {
            $h .= ads_compare_table($stats) . (count($stats) > 1 ? ads_compare_chart($stats) : '') . (array_filter($sl, fn($x) => $x['geo_mode']) ? ads_country_matrix($sl, ads_filters([]), false) : '');
        }
    }
    if ($scan['status'] === 'partial') {
        $h .= '<div class="flash warn">Lần quét này dừng giữa chừng: chỉ có các tên miền đã quét xong.</div>';
    } elseif ($scan['status'] === 'running' && !$one) { // v0.43.0: kết quả tạm
        $h .= '<div class="flash" data-autoreload="20">Kết quả tạm: số mẫu, số tài khoản, tài khoản còn chạy đã đủ cho các tên miền đã liệt kê xong. Tool đang xét tiếp quốc gia (và các tên miền còn lại); trang tự cập nhật.</div>';
    }
    $miss = 0;
    $ov   = '<section class="panel flush" id="tinh-trang"><div class="panelhead pad"><h2>' . ($one ? 'Tình trạng quét' : 'Tình trạng quét từng tên miền') . '</h2>' . (count($doms) > 1 ? '<span class="hint">Bấm tiêu đề cột để sắp xếp</span>' : '') . '</div><div class="ads-tablewrap"><table class="lc-table" data-sort-table><thead><tr><th>Tên miền</th><th class="num">Số mẫu</th><th class="num">Tài khoản</th><th class="num">Có thể là chủ dự án</th><th class="num">Đối thủ</th><th class="num">Còn chạy</th><th data-sort="num">Google báo</th><th data-sort="text">Đủ chưa</th><th data-nosort><span class="sr-only">Xem</span></th></tr></thead><tbody>';
    foreach ($doms as $i => $d) {
        $accs  = $sl[$i]['accounts'];
        $own   = count(array_filter($accs, fn($x) => $x['type'] !== ADS_TYPE_THIRD));
        $bound = $d['bound_lo'] !== '' ? ($d['bound_lo'] === $d['bound_hi'] || $d['bound_hi'] === '' ? $d['bound_lo'] : $d['bound_lo'] . '–' . $d['bound_hi']) . ' mẫu' : '';
        // v0.38.0: biết chắc đã liệt kê đủ hay chưa; bản cũ so với số Google báo
        $short = $sl[$i]['geo_mode'] ? ($sl[$i]['list_end'] !== 1 || ($accs && $sl[$i]['geo_end'] !== 1)) : ctype_digit($d['bound_lo']) && (int) $d['creatives'] < (int) $d['bound_lo'];
        $done  = $sl[$i]['geo_mode'] ? ($short ? lc_badge('Chưa đủ', 'warning') . '<small class="cellnote">' . e(ads_complete_text($sl[$i])) . '</small>' : lc_badge('Đủ', 'good')) : '<span class="muted">Bản quét cũ</span>';
        $miss += $short ? 1 : 0;
        $ov   .= '<tr><td><a href="' . e(ads_site_url($d['domain'], $id)) . '"><b>' . e($d['domain']) . '</b></a></td>' . ($accs
            ? '<td class="num">' . lc_n((int) $d['creatives']) . '</td><td class="num">' . lc_n(count($accs)) . '</td><td class="num">' . lc_n($own) . '</td><td class="num">' . lc_n(count($accs) - $own) . '</td><td class="num">' . lc_n(count(array_filter($accs, fn($x) => $x['act'] > 0))) . '</td>'
            : '<td colspan="5" class="muted">Không thấy quảng cáo nào trỏ về tên miền này.</td>')
            . '<td class="nowrap" data-v="' . (ctype_digit((string) $d['bound_lo']) ? (int) $d['bound_lo'] : '') . '">' . e($bound) . (!$sl[$i]['geo_mode'] && $short ? ' ' . lc_badge('Thiếu mẫu', 'warning') : '') . '</td><td>' . $done . '</td><td class="nowrap"><div class="ads-rowacts">' . ($accs && !$one ? '<a href="' . e(ads_site_url($d['domain'], $id)) . '">Dashboard</a>' : '') . ads_rescan_btn([$d['domain']]) . '<a href="' . e(ADS_ATC . '/?region=anywhere&domain=' . $d['domain']) . '" target="_blank" rel="noopener">Transparency Center</a></div></td></tr>';
    }
    $ov .= '</tbody></table></div></section>';
    // một website: bảng tình trạng (số Google báo, đủ chưa) thu gọn, dòng tình trạng ở dashboard đã nói đủ
    $h  .= $one ? '<details class="panel flush ads-more" id="tinh-trang"><summary class="pad">Chi tiết tình trạng quét (số Google báo, nước chưa liệt kê đủ)</summary>' . preg_replace(['#^<section class="panel flush" id="tinh-trang"><div class="panelhead pad"><h2>[^<]*</h2>.*?</div>#s', '#</section>$#'], '', $ov) . '</details>' : $ov;
    if ($miss && $scan['status'] !== 'running' && !$one) {
        $h .= '<div class="flash warn">' . $miss . ' tên miền chưa liệt kê đủ (Google giới hạn giữa chừng, trang không tải hết, hoặc lần quét cũ trước v0.38.0), nên số liệu có thể thiếu. Quét lại tên miền đó ở ô Quét trên máy chủ.</div>';
    }
    // v0.44.0: bảng tài khoản lọc, sắp xếp, chia trang như dashboard
    $f      = ads_filters($_GET);
    $f['u'] = 0;
    $path   = '/ads/scans/' . $id;
    $rows   = ads_sort(ads_apply($flat, $f), $f['sort'], $f['dir']);
    $total  = count($rows);
    $pages  = max(1, (int) ceil($total / ADS_PER_PAGE));
    $page   = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
    $link   = fn(array $over = []): string => url($path, ads_query($f, $over));
    $back   = $path . (($q = http_build_query(ads_query($f, ['p' => $page]))) !== '' ? '?' . $q : '');
    $nRun   = count(array_filter($rows, fn($r) => $r['con_chay'] === 'Còn chạy'));
    $nThird = count(array_filter($rows, fn($r) => $r['loai'] === 'Đối thủ'));
    $h .= '<section class="panel flush" id="bang"><div class="panelhead pad"><h2>Tài khoản nhà quảng cáo <span class="muted">(' . ($total !== count($flat) ? lc_n($total) . ' / ' : '') . lc_n(count($flat)) . ')</span></h2>'
        . ($flat ? '<a class="btn quiet" href="' . e(url($path . '/export', ads_query($f))) . '">Tải Excel' . ($total !== count($flat) ? ' theo bộ lọc' : '') . '</a>' : '') . '</div>'
        . ($flat ? ads_filter_form($flat, $f, $path, '', 'bang')
            . '<p class="hint ads-pad">' . ($rows ? lc_n($total) . ' tài khoản, ' . lc_n($nThird) . ' đối thủ, ' . lc_n($nRun) . ' còn chạy, ' . lc_n(array_sum(array_column($rows, 'n'))) . ' mẫu. ' : '') . 'Bấm tiêu đề cột để sắp xếp, bấm lần nữa để đổi chiều.</p>' : '')
        . ads_table(array_slice($rows, ($page - 1) * ADS_PER_PAGE, ADS_PER_PAGE), $f, $link, $back, $user, true) . '</section>'
        . lc_pager($total, $page, ADS_PER_PAGE, fn(int $p) => $link(['p' => $p]) . '#bang');
    $h .= ads_hidden_section($sl, $back, $user);
    $h .= ads_geo_section($sl);
    $crs = [];
    foreach ($sl as $s) {
        foreach ($s['accounts'] as $x) {
            foreach ($x['creatives'] as $c) {
                $crs[] = [$s['domain'], $x['name'], $c];
            }
        }
    }
    $h .= !$crs ? '' : '<details class="panel flush ads-crs"><summary class="pad">Mẫu quảng cáo đã mở (' . lc_n(count($crs)) . ')</summary><div class="ads-tablewrap"><table class="lc-table" data-sort-table><thead><tr><th>Tên miền</th><th>Tài khoản</th><th>Định dạng</th><th>Bắt đầu</th><th>Gần nhất</th><th class="num">Số ngày có hiển thị</th><th>Còn chạy</th><th>Quốc gia chạy</th><th>Bên trả tiền</th><th><span class="sr-only">Xem</span></th></tr></thead><tbody>';
    foreach ($crs as [$dom, $name, $c]) {
        $h .= '<tr><td class="nowrap">' . e($dom) . '</td><td>' . e($name) . '</td><td>' . e($c['fmt']) . '</td><td class="nowrap">' . e(ads_d($c['first'])) . '</td><td class="nowrap">' . e(ads_d($c['last'])) . '</td><td class="num">' . lc_n($c['days']) . '</td>'
            . '<td>' . ($c['active'] ? 'Có' : 'Không') . '</td><td class="ads-geo">' . e($c['geo']) . '</td><td>' . e($c['funded']) . '</td><td><a href="' . e($c['link']) . '" target="_blank" rel="noopener">Xem</a></td></tr>';
    }
    $h .= $crs ? '</tbody></table></div></details>' : '';
    $acts = '<a class="btn" href="' . e(url('/ads/scans/' . $id . '/export')) . '">Tải Excel</a>'
        . (ads_can_delete($scan, $user) ? '<form method="post" action="' . e(url('/ads/scans/' . $id . '/delete')) . '" class="inline" data-confirm="Xóa lần quét này cùng toàn bộ kết quả? Không hoàn tác được.">' . csrf_field() . '<button class="btn quiet lc-danger">Xóa lần quét</button></form>' : '');
    ads_render('Lần quét ' . lc_dt($scan['scanned_at'], 'd/m/Y H:i'), $h, [['Quét dự án', '/ads'], ['Các lần quét', '/ads/scans']],
        '<p class="sub">' . e($scan['domains']) . ($owner !== '' ? ' · người quét ' . e($owner) : '') . '</p>', $acts, 'domains.js');
}

/** Bảng Quốc gia chạy (trang lần quét, trang chi tiết website): sắp xếp và lọc ngay trên trang. */
function ads_geo_section(array $sl): string
{
    $h = '';
    $geoRows = '';
    foreach ($sl as $s) {
        foreach ($s['countries'] as $c) {
            $geoRows .= '<tr data-dom="' . e($s['domain']) . '" data-n="' . (int) $c['n'] . '" data-q="' . e(fold($c['name']) . ' ' . strtolower((string) $c['iso'])) . '"><td class="nowrap">' . e($s['domain']) . '</td><td>' . e($c['name']) . '</td><td class="num">' . lc_n($c['n']) . '</td><td class="num">' . lc_n($c['accs']) . '</td><td class="nowrap" data-v="' . (ctype_digit(explode('–', (string) $c['bound'])[0]) ? (int) $c['bound'] : '') . '">' . e($c['bound']) . '</td>'
                . '<td>' . ($c['end'] ? 'Có' : lc_badge('Chưa', 'warning')) . '</td><td><a href="' . e($c['link']) . '" target="_blank" rel="noopener">Xem</a></td></tr>';
        }
    }
    if ($geoRows !== '') {
        $nGeo  = substr_count($geoRows, '<tr ');
        $gdoms = array_values(array_filter(array_map(fn($x) => $x['countries'] ? $x['domain'] : null, $sl)));
        $h .= '<section class="panel flush" id="quoc-gia"><div class="panelhead pad"><h2>Quốc gia chạy</h2></div><p class="hint ads-pad">Số mẫu thật hiển thị ở từng nước (tool liệt kê với bộ lọc vùng của Transparency Center tới trang cuối). Một mẫu chạy ở nhiều nước được đếm ở mỗi nước. Bấm tiêu đề cột để sắp xếp.</p>'
            . '<form class="ads-filters ads-tf" data-tf="ads-geo-table" aria-label="Lọc quốc gia">'
            . (count($gdoms) > 1 ? '<label>Tên miền<select name="dom"><option value="">Tất cả</option>' . implode('', array_map(fn($d) => '<option value="' . e($d) . '">' . e($d) . '</option>', $gdoms)) . '</select></label>' : '')
            . '<label class="ads-fq">Tìm nước<input type="search" name="q" placeholder="vd. viet nam, VN"></label>'
            . '<label class="ads-fchk"><input type="checkbox" name="min" checked> Chỉ nước có quảng cáo</label>'
            . '<p class="hint" aria-live="polite">Đang hiện <b data-tf-shown>' . lc_n($nGeo) . '</b> / ' . lc_n($nGeo) . ' dòng</p></form>'
            . '<div class="ads-tablewrap"><table class="lc-table" id="ads-geo-table" data-sort-table><thead><tr><th>Tên miền</th><th>Quốc gia</th><th class="num">Số mẫu</th><th class="num">Số tài khoản</th><th data-sort="num">Google báo</th><th data-sort="text">Đã liệt kê đủ</th><th data-nosort><span class="sr-only">Xem</span></th></tr></thead><tbody>'
            . $geoRows . '</tbody></table></div></section>';
    }
    return $h;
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

/** Xác nhận chủ dự án / đối thủ, hoặc bỏ xác nhận. Người thường ghi vào danh sách của mình; quản trị viên ghi vào danh sách chung. */
function do_ads_mark(): void
{
    $user   = require_login();
    $scan   = ads_scan_for((int) ($_POST['scan'] ?? 0), $user);
    $dom    = ads_norm_domain((string) ($_POST['domain'] ?? ''));
    $adv    = (string) ($_POST['adv'] ?? '');
    $kind   = (string) ($_POST['kind'] ?? '');
    $back   = (string) ($_POST['back'] ?? '/ads');
    $back   = preg_match('#^/ads(/[\w/.-]*)?(\?[^\s"<>]*)?$#', $back) && !str_contains($back, '..') ? $back : '/ads';
    $admin  = !empty($user['is_admin']);
    $target = $admin ? 0 : (int) $user['id'];
    if ($dom === '' || !preg_match('/^AR\d{5,30}$/', $adv) || !in_array($kind, ['own', 'third', 'hide', 'clear'], true)
        || !val('SELECT id FROM ads_accounts WHERE scan_id = ? AND domain = ? AND adv_id = ?', [$scan['id'], $dom, $adv])) {
        flash('Không tìm thấy tài khoản này.', 'err');
        header('Location: ' . url('/') . ltrim($back, '/'));
        exit;
    }
    $name = (string) (val('SELECT name FROM ads_advertisers WHERE scan_id = ? AND adv_id = ?', [$scan['id'], $adv]) ?: val('SELECT name FROM ads_accounts WHERE scan_id = ? AND adv_id = ?', [$scan['id'], $adv]));
    $wasHidden = (string) val("SELECT kind FROM ads_own WHERE user_id IN (0, ?) AND domain = ? AND adv_id = ? ORDER BY user_id DESC", [(int) $user['id'], $dom, $adv]) === 'hide';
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
        flash(($wasHidden ? 'Đã khôi phục ' : 'Đã bỏ xác nhận ') . $name . ' (' . $dom . ').');
    } else {
        q('DELETE FROM ads_own WHERE user_id = ? AND domain = ? AND adv_id = ?', [$target, $dom, $adv]);
        q('INSERT INTO ads_own (user_id, domain, adv_id, kind, note, created_at) VALUES (?,?,?,?,?,?)', [$target, $dom, $adv, $kind, short('Xác nhận bởi ' . $user['email'], 300), now()]);
        flash($kind === 'hide'
            ? 'Đã loại ' . $name . ' khỏi dự án ' . $dom . ': không còn tính trong bảng, số liệu và Excel' . ($admin ? ' (áp dụng cho mọi người)' : '') . '. Khôi phục ở mục "Đối thủ đã loại".'
            : 'Đã ghi ' . $name . ' (' . $dom . ') là ' . ($kind === 'own' ? 'chủ dự án' : 'đối thủ') . ($admin ? ', áp dụng cho mọi người.' : '.'));
    }
    header('Location: ' . url('/') . ltrim($back, '/'));
    exit;
}

/* ---------------- đường dẫn cũ của extension (đã gỡ ở v0.37.1) ---------------- */

const ADS_EXT_GONE = 'Extension Chrome quét quảng cáo đã gỡ từ bản 0.37.1. Quét ngay trên tool: Google ADS → Quét dự án → Quét trên máy chủ. Gỡ extension khỏi Chrome ở chrome://extensions.';

/** Trang và nút cũ của extension: về trang Quét dự án kèm lời nhắn. */
function page_ads_extension_gone(): void
{
    require_login();
    flash(ADS_EXT_GONE, 'warn');
    redirect('/ads');
}

/** Mọi đường dẫn /api/... (extension cũ còn cài trong Chrome gọi tới): 410, không đọc khóa, không lưu gì. */
function api_route(string $path): void
{
    http_response_code(410);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['ok' => false, 'error' => ADS_EXT_GONE], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------------- máy ở nhà (v0.39.0, chỉ quản trị viên) ---------------- */

function ads_require_admin(): array
{
    $user = require_login();
    if (empty($user['is_admin'])) {
        http_response_code(404);
        exit('Không tìm thấy trang này.');
    }
    return $user;
}

/** Dòng trạng thái máy ở nhà, hiện trong ô Quét trên máy chủ. */
function ads_agent_line(): string
{
    if (!ads_agent_count()) {
        return '';
    }
    $on = ads_agent_online();
    return '<p class="hint">Máy ở nhà: ' . ($on ? lc_badge('Đang kết nối', 'good') . ' ' . e($on['name']) . ', hỏi việc lúc ' . e(lc_dt($on['last_seen_at'], 'H:i')) : lc_badge('Chưa kết nối', 'warning') . ' (máy tắt, mất mạng hoặc chưa cài)')
        . '. Máy chủ bị Google giới hạn thì các tên miền còn lại tự chuyển sang máy ở nhà.</p>';
}

function page_ads_agents(): void
{
    $user   = ads_require_admin();
    $newKey = null;
    if (!empty($_SESSION['ads_agent_key'])) { // khóa chỉ hiện một lần: mở lại phiên (đã nhả sớm) để xóa
        session_boot();
        $newKey = $_SESSION['ads_agent_key'] ?? null;
        unset($_SESSION['ads_agent_key']);
        session_release();
    }
    $h = '<section class="panel"><h2>Máy ở nhà là gì</h2><p>Khi máy chủ quét quảng cáo bị Google giới hạn (báo 429 liên tục), các tên miền chưa quét xong tự chuyển thành một lần quét mới cho máy ở nhà. '
        . 'Máy ở nhà chạy một chương trình nhỏ (Node.js), hỏi tool mỗi 30 giây; có việc thì mở Chrome chạy ngầm bằng hồ sơ riêng, quét bằng mạng ở nhà rồi gửi kết quả lên tool. Mỗi lần quét vẫn thử máy chủ trước.</p>'
        . '<ol class="ads-steps"><li>Tạo khóa bên dưới, sao chép khóa (chỉ hiện một lần).</li><li><a href="' . e(url('/ads/agents/download')) . '">Tải bộ cài máy ở nhà (zip)</a>, giải nén vào một thư mục cố định trên máy, ví dụ <code>C:\\BacklinkAZ-Agent</code>.</li>'
        . '<li>Máy cần Node.js 22 trở lên (<a href="https://nodejs.org" target="_blank" rel="noopener">nodejs.org</a>, bản LTS) và Chrome hoặc Edge.</li><li>Nhấp đúp <code>cai-dat.cmd</code>, dán khóa, Enter. Từ đó máy quét tự chạy ngầm mỗi khi đăng nhập Windows.</li></ol></section>';
    if ($newKey) {
        $h .= '<section class="panel ads-newkey"><h2>Khóa vừa tạo</h2><p>Sao chép ngay, tool không hiện lại khóa này. Dán vào <code>cai-dat.cmd</code> trên máy ở nhà; đừng gửi qua chat hay email.</p>'
            . '<label>Khóa máy<input type="text" readonly value="' . e($newKey) . '" onfocus="this.select()"></label></section>';
    }
    $rows = rows('SELECT * FROM ads_agents ORDER BY id DESC');
    $h   .= '<section class="panel flush"><div class="panelhead pad"><h2>Các máy</h2></div>'
        . '<form method="post" action="' . e(url('/ads/agents')) . '" class="ads-keyform pad">' . csrf_field() . '<label>Tên máy<input name="name" maxlength="100" placeholder="PC ở nhà" required></label><button class="btn">Tạo khóa</button></form>';
    if ($rows) {
        $h .= '<div class="ads-tablewrap"><table class="lc-table"><thead><tr><th>Tên</th><th>Khóa</th><th>Tạo lúc</th><th>Lần cuối hỏi việc</th><th>Máy, phiên bản</th><th>Tình trạng</th><th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
        foreach ($rows as $a) {
            $on  = !$a['revoked_at'] && $a['last_seen_at'] && strtotime($a['last_seen_at'] . ' UTC') > time() - ADS_AGENT_ONLINE;
            $h  .= '<tr><td>' . e($a['name']) . '</td><td><code>' . e($a['prefix']) . '…</code></td><td class="nowrap">' . e(lc_dt($a['created_at'], 'd/m/Y H:i')) . '</td>'
                . '<td class="nowrap">' . ($a['last_seen_at'] ? e(lc_dt($a['last_seen_at'], 'd/m H:i')) : '<span class="muted">Chưa</span>') . '</td>'
                . '<td>' . e(trim($a['host'] . ($a['version'] !== '' ? ' · ' . $a['version'] : ''))) . '</td>'
                . '<td>' . ($a['revoked_at'] ? lc_badge('Đã thu hồi', 'muted') : ($on ? lc_badge('Đang kết nối', 'good') : lc_badge('Chưa kết nối', 'warning'))) . '</td>'
                . '<td>' . ($a['revoked_at'] ? '' : '<form method="post" action="' . e(url('/ads/agents/' . $a['id'] . '/revoke')) . '" class="inline" data-confirm="Thu hồi khóa ' . e($a['name']) . '? Máy này sẽ không nhận việc quét nữa.">' . csrf_field() . '<button class="textbtn danger">Thu hồi</button></form>') . '</td></tr>';
        }
        $h .= '</tbody></table></div>';
    } else {
        $h .= '<p class="muted pad">Chưa có máy nào.</p>';
    }
    $h .= '</section>';
    ads_render('Máy ở nhà', $h, [['Quét dự án', '/ads']], '<p class="sub">Quét tiếp khi máy chủ bị Google giới hạn.</p>');
}

function do_ads_agent_create(): void
{
    $user = ads_require_admin();
    $_SESSION['ads_agent_key'] = ads_agent_create((string) ($_POST['name'] ?? ''), (int) $user['id']);
    flash('Đã tạo khóa máy ở nhà. Sao chép khóa ngay, tool không hiện lại.');
    redirect('/ads/agents');
}

function do_ads_agent_revoke(int $id): void
{
    ads_require_admin();
    q('UPDATE ads_agents SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL', [now(), $id]);
    // lần quét đang chạy trên máy này: trả lại hàng đợi cho máy khác
    q("UPDATE ads_jobs SET status = 'queued', agent_id = NULL, rstate = NULL, runner = CASE WHEN parent_id IS NULL THEN 'server' ELSE runner END WHERE runner = 'pc' AND status = 'running' AND agent_id = ?", [$id]);
    flash('Đã thu hồi khóa.');
    redirect('/ads/agents');
}

function do_ads_agent_zip(): void
{
    ads_require_admin();
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        exit('Máy chủ thiếu ZipArchive.');
    }
    $tmp = tempnam(sys_get_temp_dir(), 'bza');
    $z   = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);
    $dir = APP_ROOT . '/agent';
    foreach (['bz-agent.mjs', 'cai-dat.cmd', 'go-cai-dat.cmd', 'chay-an.vbs', 'HUONG-DAN.txt'] as $f) {
        $src = (string) file_get_contents($dir . '/' . $f);
        if ($f === 'bz-agent.mjs') {
            $src = str_replace('__TOOL_ORIGIN__', base_url(), $src);
        }
        $z->addFromString('BacklinkAZ-Agent/' . $f, $src);
    }
    $z->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="backlinkaz-agent-v' . ADS_AGENT_VERSION . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}
