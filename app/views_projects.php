<?php
/** Dự án SEO: danh sách dự án, tổng quan, việc cần làm, content, từ khóa theo dõi, cài đặt dự án. Phần xử lý dữ liệu ở app/Projects.php. */
declare(strict_types=1);

/* ---------- Khung trang ---------- */

function pj_url(int $id = 0, string $sub = '', array $query = []): string
{
    return url('/projects' . ($id ? '/' . $id : '') . ($sub !== '' ? '/' . $sub : ''), $query);
}

/** Trang của một dự án: thanh tab ở đầu nội dung. */
function pj_render(string $title, string $body, ?array $p = null, string $tab = '', array $opts = []): void
{
    $crumbs = [['Dự án SEO', '/projects']];
    if ($p && $tab !== 'overview') {
        $crumbs[] = [$p['name'], '/projects/' . $p['id']];
    }
    $c = PJ_TAB_COLORS[$tab] ?? PJ_TAB_COLORS['overview'];
    render($title, '<div class="pj-page" style="--c:' . $c . '">' . ($p ? pj_tabs($p, $tab) : '') . $body . '</div>', $opts + ['nav' => 'projects', 'tool' => 'projects', 'crumbs' => $crumbs]);
}

/** Màu riêng của từng tab dự án (chữ trắng trên nền màu đạt tương phản 4.5:1); tab nhỏ trong trang dùng màu của tab lớn. */
const PJ_TAB_COLORS = [
    'overview' => '#1e40af', 'phases' => '#6d28d9', 'tasks' => '#b45309', 'content' => '#0f766e', 'keywords' => '#0369a1',
    'comps' => '#be123c', 'links' => '#4338ca', 'costs' => '#15803d', 'ai' => '#a21caf', 'edit' => '#475569',
];

function pj_tabs(array $p, string $tab): string
{
    $id    = (int) $p['id'];
    $open  = (int) val("SELECT COUNT(*) FROM pj_tasks WHERE project_id = ? AND status <> 'done'", [$id]);
    $cont  = (int) val('SELECT COUNT(*) FROM pj_content WHERE project_id = ?', [$id]);
    $kw    = (int) val('SELECT COUNT(*) FROM pj_keywords WHERE project_id = ?', [$id]);
    $links = (int) val('SELECT COUNT(*) FROM pj_links WHERE project_id = ?', [$id]);
    $items = [
        'overview' => ['Tổng quan', pj_url($id), ''],
        'phases'   => ['Giai đoạn', pj_url($id, 'phases'), ''],
        'tasks'    => ['Việc', pj_url($id, 'tasks'), $open],
        'content'  => ['Content', pj_url($id, 'content'), $cont],
        'keywords' => ['Từ khóa', pj_url($id, 'keywords'), $kw],
        'comps'    => ['Đối thủ', pj_url($id, 'competitors'), (int) val('SELECT COUNT(*) FROM pj_comps WHERE project_id = ?', [$id])],
        'links'    => ['Backlink', pj_url($id, 'links'), $links],
        'costs'    => ['Chi phí', pj_url($id, 'costs'), ''],
        'ai'       => ['AI', pj_url($id, 'ai'), ''],
        'edit'     => ['Thông tin', pj_url($id, 'edit'), ''],
    ];
    $h = '<nav class="tabs site-tabs pj-tabs" aria-label="Mục của dự án">';
    foreach ($items as $k => [$label, $href, $n]) {
        $h .= '<a href="' . e($href) . '" style="--t:' . (PJ_TAB_COLORS[$k] ?? '#1e40af') . '"' . ($k === $tab ? ' class="on" aria-current="page"' : '') . '><i class="pj-dot" aria-hidden="true"></i>' . e($label) . ($n !== '' ? ' <span class="pj-tabn">' . lc_n((int) $n) . '</span>' : '') . '</a>';
    }
    return $h . '</nav>';
}

/** Địa chỉ quay lại sau một thao tác (chỉ nhận đường dẫn trong mục Dự án SEO). */
function pj_back(string $fallback): string
{
    $b = (string) ($_POST['back'] ?? '');
    return preg_match('#^/projects(/[0-9a-z/_-]*)?(\?[0-9a-zA-Z=&%_.\-]*)?$#', $b) ? $b : $fallback;
}

function pj_redirect(string $path): never
{
    $parts = explode('?', $path, 2);
    parse_str($parts[1] ?? '', $query);
    redirect($parts[0], $query);
}

/** Đường dẫn hiện tại (để form quay lại đúng trang, đúng bộ lọc). */
function pj_here(): string
{
    $path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    $base = (string) parse_url(base_url(), PHP_URL_PATH);
    if ($base !== '' && $base !== '/' && str_starts_with($path, $base)) {
        $path = '/' . ltrim(substr($path, strlen($base)), '/');
    }
    $qs = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
    return $path . ($qs !== '' ? '?' . $qs : '');
}

/* ---------- Mảnh giao diện dùng chung ---------- */

function pj_pos_txt(?float $p): string
{
    return $p === null ? '<span class="muted">–</span>' : number_format($p, 1, ',', '.');
}

/** Thay đổi vị trí: dương là lên hạng (số vị trí nhỏ đi). */
function pj_pos_change(?float $now, ?float $before): string
{
    if ($now === null || $before === null) {
        return '<span class="gd gd-na">–</span>';
    }
    $d = round($before - $now, 1);
    if (abs($d) < 0.5) {
        return '<span class="gd gd-eq">= 0</span>';
    }
    return '<span class="gd ' . ($d > 0 ? 'gd-up' : 'gd-down') . '" title="' . ($d > 0 ? 'Lên ' : 'Xuống ') . e(number_format(abs($d), 1, ',', '.')) . ' bậc so với 7 ngày trước đó">' . ($d > 0 ? '▲ ' : '▼ ') . number_format(abs($d), 1, ',', '.') . '</span>';
}

function pj_status_badge(string $s): string
{
    [$label, $kind] = PJ_STATUS[$s] ?? [$s, 'muted'];
    return lc_badge($label, $kind);
}

function pj_content_badge(string $s): string
{
    [$label, $kind] = PJ_CONTENT[$s] ?? [$s, 'muted'];
    return lc_badge($label, $kind);
}

/** Hạn của một việc: quá hạn tô đỏ, hôm nay tô cam. */
function pj_due_html(?string $due, bool $done = false): string
{
    if (!$due) {
        return '<span class="muted">Không hạn</span>';
    }
    $today = pj_today();
    $txt   = pj_d($due, 'd/m') . ($due < $today || substr($due, 0, 4) !== substr($today, 0, 4) ? '/' . pj_d($due, 'y') : '');
    if ($done) {
        return '<span class="muted">' . e($txt) . '</span>';
    }
    if ($due < $today) {
        return '<b class="pj-late">' . e($txt) . ' · quá ' . pj_days_between($due, $today) . ' ngày</b>';
    }
    if ($due === $today) {
        return '<b class="pj-today">Hôm nay</b>';
    }
    $left = pj_days_between($today, $due);
    return e($txt) . ($left <= 7 ? ' <span class="muted">(' . ($left === 1 ? 'ngày mai' : 'còn ' . $left . ' ngày') . ')</span>' : '');
}

/** Đường xu hướng vị trí nhỏ (vị trí 1 ở trên). $pts: [ngày => vị trí]. */
function pj_spark(array $pts, int $w = 120, int $h = 28): string
{
    if (count($pts) < 2) {
        return '<span class="muted">–</span>';
    }
    $vals = array_values($pts);
    $lo   = min($vals);
    $hi   = max($vals);
    $span = max(1.0, $hi - $lo);
    $n    = count($vals);
    $line = '';
    foreach ($vals as $i => $v) {
        $line .= round(2 + ($w - 4) * $i / ($n - 1), 1) . ',' . round(3 + ($h - 6) * ($v - $lo) / $span, 1) . ' ';
    }
    $up = end($vals) < reset($vals);
    return '<svg class="pj-spark ' . ($up ? 'up' : 'down') . '" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" role="img" aria-label="Vị trí từ ' . e(number_format(reset($vals), 1, ',', '.')) . ' tới ' . e(number_format(end($vals), 1, ',', '.')) . '"><polyline points="' . trim($line) . '"/></svg>';
}

/** Biểu đồ vị trí theo ngày (trục đảo: vị trí 1 ở trên). $pts: [[ngày, vị trí, lượt hiển thị, lượt nhấp], …]. */
function pj_pos_chart(array $pts, ?float $target = null): string
{
    if (count($pts) < 2) {
        return '<p class="muted">Chưa đủ số liệu để vẽ biểu đồ (cần ít nhất 2 ngày có lượt hiển thị).</p>';
    }
    $W = 820;
    $H = 240;
    $L = 40;
    $R = 16;
    $T = 14;
    $B = 28;
    $first = (int) strtotime($pts[0][0] . ' UTC');
    $lastT = (int) strtotime($pts[count($pts) - 1][0] . ' UTC');
    $spanT = max(86400, $lastT - $first);
    $maxP  = max(10, (int) ceil(max(array_column($pts, 1)) / 5) * 5);
    $x     = fn(string $d) => $L + ($W - $L - $R) * (((int) strtotime($d . ' UTC')) - $first) / $spanT;
    $y     = fn(float $p) => $T + ($H - $T - $B) * (($p - 1) / max(1, $maxP - 1));
    $svg   = '<svg class="gchart pj-poschart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Vị trí trung bình theo ngày">';
    $ticks = array_unique([1, 3, 10, (int) round($maxP / 2), $maxP]);
    sort($ticks);
    foreach ($ticks as $t) {
        if ($t > $maxP) {
            continue;
        }
        $yy   = round($y((float) $t), 1);
        $svg .= '<line class="gg' . ($t === 10 ? ' pj-top10' : '') . '" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $yy . '" y2="' . $yy . '"/><text class="gl" x="' . ($L - 6) . '" y="' . ($yy + 4) . '" text-anchor="end">' . $t . '</text>';
    }
    $n    = count($pts);
    $step = max(1, (int) ceil($n / 8));
    foreach ($pts as $i => $pt) {
        if ($i % $step === 0 || $i === $n - 1) {
            $svg .= '<text class="gl" x="' . round($x($pt[0]), 1) . '" y="' . ($H - 8) . '" text-anchor="middle">' . e(pj_d($pt[0], 'd/m')) . '</text>';
        }
    }
    // Ngày không có lượt hiển thị thì ngắt đường (không nối qua khoảng trống quá 3 ngày)
    $paths = [];
    $cur   = '';
    $prevT = null;
    foreach ($pts as $pt) {
        $t = (int) strtotime($pt[0] . ' UTC');
        if ($prevT !== null && $t - $prevT > 3 * 86400 && $cur !== '') {
            $paths[] = $cur;
            $cur     = '';
        }
        $cur  .= round($x($pt[0]), 1) . ',' . round($y((float) $pt[1]), 1) . ' ';
        $prevT = $t;
    }
    $paths[] = $cur;
    foreach ($paths as $pl) {
        $svg .= count(explode(' ', trim($pl))) > 1 ? '<polyline class="glc" points="' . trim($pl) . '"/>' : '';
    }
    foreach ($pts as $pt) {
        $svg .= '<circle class="pj-dot" cx="' . round($x($pt[0]), 1) . '" cy="' . round($y((float) $pt[1]), 1) . '" r="2.6"><title>' . e(pj_d($pt[0]) . ': vị trí ' . number_format((float) $pt[1], 1, ',', '.') . ', ' . lc_n((int) $pt[2]) . ' hiển thị, ' . lc_n((int) $pt[3]) . ' nhấp') . '</title></circle>';
    }
    return $svg . '</svg><p class="glegend"><span class="lc"></span>Vị trí trung bình mỗi ngày (số càng nhỏ càng tốt; đường ngắt là những ngày không có lượt hiển thị). Vạch đậm: vị trí 10.</p>';
}

/** Một dòng việc cần làm. $pname: tên dự án (hiện ở danh sách việc của mọi dự án). */
function pj_task_row(array $t, string $back, ?string $pname = null, bool $edit = true, array $phases = []): string
{
    $pid  = (int) $t['project_id'];
    $done = $t['status'] === 'done';
    $act  = pj_url($pid, 'tasks');
    $form = fn(string $inner, string $cls = '') => '<form method="post" action="' . e($act) . '" class="pj-inline ' . $cls . '">' . csrf_field() . '<input type="hidden" name="back" value="' . e($back) . '"><input type="hidden" name="id" value="' . (int) $t['id'] . '">' . $inner . '</form>';
    $btns = '';
    if (!$done) {
        $btns .= $form('<input type="hidden" name="act" value="status"><input type="hidden" name="status" value="done"><button class="pj-check" title="Đánh dấu xong" aria-label="Đánh dấu xong: ' . e($t['title']) . '">' . svg_icon('check', 14, 2.4) . '</button>');
    } else {
        $btns .= $form('<input type="hidden" name="act" value="status"><input type="hidden" name="status" value="todo"><button class="pj-check on" title="Mở lại việc này" aria-label="Mở lại: ' . e($t['title']) . '">' . svg_icon('check', 14, 2.4) . '</button>');
    }
    $meta = [lc_badge(PJ_TASK_CATS[$t['cat']] ?? 'Khác', 'muted')];
    if ((int) $t['prio'] === 1 && !$done) {
        $meta[] = lc_badge('Ưu tiên cao', 'critical');
    }
    if ($t['status'] === 'doing') {
        $meta[] = lc_badge('Đang làm', 'info');
    }
    if ($t['recur'] !== '') {
        $meta[] = '<span class="pj-recur" title="Khi xong, tool tự tạo lần kế tiếp">↻ ' . e(PJ_RECUR[$t['recur']] ?? '') . '</span>';
    }
    $h = '<li class="pj-task' . ($done ? ' done' : '') . '">' . $btns . '<div class="pj-task-main"><span class="pj-task-title">' . e($t['title']) . '</span>'
        . ($pname !== null ? '<a class="pj-task-proj" href="' . e(pj_url($pid, 'tasks')) . '">' . e($pname) . '</a>' : '')
        . '<span class="pj-task-meta">' . implode(' ', $meta) . '</span>'
        . ((string) $t['note'] !== '' ? '<span class="pj-task-note">' . nl2br(e(short((string) $t['note'], 400))) . '</span>' : '') . '</div>'
        . '<div class="pj-task-due">' . pj_due_html($t['due_on'], $done) . ($done && $t['done_at'] ? '<small class="muted">Xong ' . e(lc_dt($t['done_at'], 'd/m')) . '</small>' : '') . '</div>';
    if ($edit) {
        $h .= '<details class="pj-edit"><summary title="Sửa việc này">Sửa</summary>' . $form(
            '<input type="hidden" name="act" value="edit">' . pj_task_fields($t, $phases)
            . '<p class="lc-actions"><button class="btn">Lưu</button> ' . ($t['status'] === 'todo' ? '<button class="btn quiet" name="act" value="start">Chuyển sang Đang làm</button> ' : '') . '<button class="textbtn danger" name="act" value="delete" formnovalidate>Xóa việc</button></p>', 'pj-editform') . '</details>';
    }
    return $h . '</li>';
}

/** Các ô của form việc cần làm (thêm và sửa dùng chung). */
function pj_task_fields(?array $t = null, array $phases = []): string
{
    $ph = '';
    if ($phases) {
        $cur = $t ? (int) ($t['phase_id'] ?? 0) : (int) (pj_phase_now($phases)['id'] ?? 0);
        $ph  = '<option value="">Không gắn giai đoạn</option>';
        foreach ($phases as $x) {
            $ph .= '<option value="' . (int) $x['id'] . '"' . ((int) $x['id'] === $cur ? ' selected' : '') . '>' . e($x['name']) . '</option>';
        }
        $ph = '<label>Giai đoạn<select name="phase_id">' . $ph . '</select></label>';
    }
    $cat  = '';
    foreach (PJ_TASK_CATS as $k => $label) {
        $cat .= '<option value="' . $k . '"' . (($t['cat'] ?? 'other') === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $prio = '';
    foreach (PJ_PRIO as $k => $label) {
        $prio .= '<option value="' . $k . '"' . ((int) ($t['prio'] ?? 2) === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $rec = '';
    foreach (PJ_RECUR as $k => $label) {
        $rec .= '<option value="' . $k . '"' . (($t['recur'] ?? '') === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return '<label>Việc cần làm<input name="title" required maxlength="240" value="' . e($t['title'] ?? '') . '" placeholder="Ví dụ: Viết lại title trang dịch vụ chính"></label>'
        . '<div class="pj-grid4"><label>Nhóm<select name="cat">' . $cat . '</select></label><label>Ưu tiên<select name="prio">' . $prio . '</select></label>'
        . '<label>Hạn<input type="date" name="due_on" value="' . e($t['due_on'] ?? '') . '"></label><label>Lặp lại<select name="recur">' . $rec . '</select></label></div>'
        . $ph . '<label>Ghi chú (không bắt buộc)<textarea name="note" rows="2" maxlength="2000">' . e($t['note'] ?? '') . '</textarea></label>';
}

/* ---------- Danh sách dự án ---------- */

function page_projects(): void
{
    $user     = require_login();
    $uid      = (int) $user['id'];
    $today    = pj_today();
    $projects = rows('SELECT * FROM pj_projects WHERE user_id = ? ORDER BY CASE status WHEN \'active\' THEN 0 WHEN \'paused\' THEN 1 ELSE 2 END, name', [$uid]);
    $sites    = array_column(rows('SELECT * FROM sites WHERE user_id = ? ORDER BY domain', [$uid]), null, 'id');
    $ids      = array_map(fn($p) => (int) $p['id'], $projects);
    $tk = $kw = $ct = [];
    if ($ids) {
        $in = implode(',', $ids);
        foreach (rows("SELECT project_id, SUM(CASE WHEN status <> 'done' THEN 1 ELSE 0 END) open, SUM(CASE WHEN status <> 'done' AND due_on < ? THEN 1 ELSE 0 END) late, SUM(CASE WHEN status <> 'done' AND due_on = ? THEN 1 ELSE 0 END) today FROM pj_tasks WHERE project_id IN ($in) GROUP BY project_id", [$today, $today]) as $r) {
            $tk[(int) $r['project_id']] = $r;
        }
        foreach (rows("SELECT project_id, COUNT(*) n, SUM(CASE WHEN pos IS NOT NULL AND pos <= 10.5 THEN 1 ELSE 0 END) top10, SUM(CASE WHEN pos IS NOT NULL AND pos <= 3.5 THEN 1 ELSE 0 END) top3 FROM pj_keywords WHERE project_id IN ($in) GROUP BY project_id") as $r) {
            $kw[(int) $r['project_id']] = $r;
        }
        foreach (rows("SELECT project_id, SUM(CASE WHEN status IN ('brief','writing','review') THEN 1 ELSE 0 END) doing, SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) pub FROM pj_content WHERE project_id IN ($in) GROUP BY project_id") as $r) {
            $ct[(int) $r['project_id']] = $r;
        }
    }
    $late  = array_sum(array_map(fn($r) => (int) $r['late'], $tk));
    $tday  = array_sum(array_map(fn($r) => (int) $r['today'], $tk));
    $kwAll = array_sum(array_map(fn($r) => (int) $r['n'], $kw));
    $top10 = array_sum(array_map(fn($r) => (int) $r['top10'], $kw));

    $h = '<p class="hint lc-intro">Mỗi dự án gắn một website đã thêm vào tool, gom việc cần làm, danh sách content và từ khóa theo dõi. Chỉ số lượt nhấp, hiển thị, vị trí lấy miễn phí từ Search Console của website (tool lấy mỗi ngày một lần), nên website cần được nối Search Console ở mục <a href="' . e(url('/google')) . '">Search Console</a>.</p>';
    $h .= '<div class="kpis kpis-big"><div><span>Dự án đang chạy</span><b>' . lc_n(count(array_filter($projects, fn($p) => $p['status'] === 'active'))) . '</b><small>trên ' . lc_n(count($projects)) . ' dự án</small></div>'
        . '<div><span>Việc quá hạn</span><b' . ($late ? ' class="badnum"' : '') . '>' . lc_n($late) . '</b><small>ở mọi dự án</small></div>'
        . '<div><span>Việc hạn hôm nay</span><b>' . lc_n($tday) . '</b><small>' . e(pj_d($today)) . '</small></div>'
        . '<div><span>Từ khóa theo dõi</span><b>' . lc_n($kwAll) . '</b><small>' . lc_n($top10) . ' từ khóa đang ở top 10</small></div></div>';

    // Việc hôm nay và quá hạn của mọi dự án
    if ($ids) {
        $names = array_column($projects, 'name', 'id');
        $due   = rows("SELECT t.* FROM pj_tasks t JOIN pj_projects p ON p.id = t.project_id WHERE p.user_id = ? AND t.status <> 'done' AND ((t.due_on IS NOT NULL AND t.due_on <= ?) OR t.status = 'doing') ORDER BY CASE WHEN t.due_on IS NULL THEN 1 ELSE 0 END, t.due_on, t.prio, t.id LIMIT 40", [$uid, pj_day_add($today, 1)]);
        $h    .= '<section class="panel"><div class="panelhead"><h2>Việc cần làm hôm nay</h2><span class="hint">Quá hạn, hạn hôm nay, ngày mai và việc đang làm của mọi dự án</span></div>';
        if ($due) {
            $h .= '<ul class="pj-tasks">';
            foreach ($due as $t) {
                $h .= pj_task_row($t, '/projects', (string) ($names[$t['project_id']] ?? ''), false);
            }
            $h .= '</ul>';
        } else {
            $h .= '<p class="muted">Không có việc nào tới hạn. Thêm việc ở tab Việc cần làm của từng dự án.</p>';
        }
        $h .= '</section>';
    }

    // Bảng dự án
    if ($projects) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Dự án</h2><a href="#new">+ Dự án mới</a></div><table class="pj-table"><thead><tr><th>Dự án</th><th>Website</th><th class="num">Lượt nhấp 28 ngày</th><th class="num">Vị trí TB</th><th class="num">Từ khóa top 10</th><th class="num">Việc còn lại</th><th class="num">Content đang làm</th></tr></thead><tbody>';
        foreach ($projects as $p) {
            $id   = (int) $p['id'];
            $site = $p['site_id'] ? ($sites[$p['site_id']] ?? null) : null;
            $g    = $site ? pj_gsc_totals((int) $site['id']) : null;
            $t    = $tk[$id] ?? ['open' => 0, 'late' => 0];
            $k    = $kw[$id] ?? ['n' => 0, 'top10' => 0];
            $c    = $ct[$id] ?? ['doing' => 0, 'pub' => 0];
            $h   .= '<tr><td><a class="pj-name" href="' . e(pj_url($id)) . '">' . e($p['name']) . '</a> ' . pj_status_badge((string) $p['status'])
                . ($p['customer'] !== '' ? '<small class="cellnote">Khách: ' . e($p['customer']) . '</small>' : '')
                . ($p['end_on'] ? '<small class="cellnote">' . e(pj_d($p['start_on']) . ($p['start_on'] ? ' – ' : 'Tới ') . pj_d($p['end_on'])) . '</small>' : '') . '</td>'
                . '<td>' . ($site ? '<a href="' . e(url('/sites/' . $site['id'])) . '">' . e($site['domain']) . '</a>' . (pj_has_gsc($site) ? '' : '<small class="cellnote">Chưa nối Search Console</small>') : '<span class="muted">Chưa gắn</span>') . '</td>'
                . '<td class="num">' . ($g ? lc_n($g['cur']['clicks']) . '<small class="cellnote">' . gx_delta($g['cur']['clicks'], $g['prev']['clicks']) . '</small>' : '<span class="muted">–</span>') . '</td>'
                . '<td class="num">' . ($g ? gx_pos($g['cur']['position']) . '<small class="cellnote">' . gx_delta($g['cur']['position'], $g['prev']['position'], true, true) . '</small>' : '<span class="muted">–</span>') . '</td>'
                . '<td class="num">' . ((int) $k['n'] ? lc_n((int) $k['top10']) . ' <span class="muted">/ ' . lc_n((int) $k['n']) . '</span>' : '<span class="muted">–</span>') . '</td>'
                . '<td class="num">' . lc_n((int) $t['open']) . ((int) $t['late'] ? '<small class="cellnote pj-late">' . lc_n((int) $t['late']) . ' quá hạn</small>' : '') . '</td>'
                . '<td class="num">' . lc_n((int) $c['doing']) . '<small class="cellnote">' . lc_n((int) $c['pub']) . ' đã đăng</small></td></tr>';
        }
        $h .= '</tbody></table></section>';
    }

    $h .= pj_new_form($uid, $sites, !$projects);
    render('Dự án SEO', $h, ['nav' => 'projects', 'tool' => 'projects', 'actions' => '<a class="btn quiet" href="' . e(pj_url(0, 'vendors')) . '">Kho site đặt link</a> <a class="btn" href="#new">' . svg_icon('plus', 16, 2.2) . 'Dự án mới</a>']);
}

/** Form tạo dự án. */
function pj_new_form(int $uid, array $sites, bool $open): string
{
    $opts = '<option value="">Chọn website…</option>';
    foreach ($sites as $s) {
        $opts .= '<option value="' . (int) $s['id'] . '">' . e($s['domain']) . (pj_has_gsc($s) ? '' : ' (chưa nối Search Console)') . '</option>';
    }
    $tpl = '';
    foreach (pj_templates() as $k => [$name, $items]) {
        $tpl .= '<label class="chk"><input type="checkbox" name="tpl[]" value="' . e($k) . '"' . ($k === 'start' ? ' checked' : '') . '> ' . e($name) . ' <span class="muted">(' . count($items) . ' việc)</span></label>';
    }
    return '<details class="panel lc-add" id="new"' . ($open ? ' open' : '') . '><summary><b>Tạo dự án mới</b></summary><form method="post" action="' . e(pj_url()) . '">' . csrf_field()
        . '<label>Tên dự án<input name="name" required maxlength="150" placeholder="Ví dụ: SEO hutbephotnghean.com 2027"></label>'
        . '<div class="pj-grid2"><label>Website có sẵn trong tool<select name="site_id">' . $opts . '</select></label>'
        . '<label>Hoặc tên miền mới<input name="domain" maxlength="190" placeholder="tenmien.com" spellcheck="false"><span class="hint">Tool thêm website này vào mục Website &amp; audit và bắt đầu quét.</span></label></div>'
        . '<div class="pj-grid3"><label>Khách hàng (không bắt buộc)<input name="customer" maxlength="150" placeholder="Để trống nếu là website của bạn"></label>'
        . '<label>Bắt đầu<input type="date" name="start_on" value="' . e(pj_today()) . '"></label><label>Kết thúc (không bắt buộc)<input type="date" name="end_on"></label></div>'
        . '<label>Mục tiêu (không bắt buộc)<textarea name="goal" rows="2" maxlength="2000" placeholder="Ví dụ: 20 từ khóa chính vào top 10, 3.000 lượt nhấp / tháng sau 6 tháng"></textarea></label>'
        . '<fieldset class="radios pj-tpl"><legend>Tạo sẵn việc theo mẫu (sửa, xóa được sau)</legend>' . $tpl . '</fieldset>'
        . '<p class="lc-actions"><button class="btn">Tạo dự án</button></p></form></details>';
}

/** Website cho dự án: chọn trong danh sách, hoặc thêm tên miền mới (giống nút Thêm website). Trả về [site id|null, lỗi]. */
function pj_pick_site(array $user): array
{
    $sid = (int) ($_POST['site_id'] ?? 0);
    if ($sid && val('SELECT id FROM sites WHERE id = ? AND user_id = ?', [$sid, $user['id']])) {
        return [$sid, ''];
    }
    $raw = trim((string) ($_POST['domain'] ?? ''));
    if ($raw === '') {
        return [null, ''];
    }
    $domain = norm_domain($raw);
    if ($domain === '') {
        return [null, 'Tên miền không hợp lệ.'];
    }
    if ($id = val('SELECT id FROM sites WHERE user_id = ? AND domain = ?', [$user['id'], $domain])) {
        return [(int) $id, ''];
    }
    if (!$user['is_admin'] && (int) val('SELECT COUNT(*) FROM sites WHERE user_id = ?', [$user['id']]) >= (int) cfg('max_sites_per_user', 20)) {
        return [null, 'Tài khoản đã đạt số website tối đa.'];
    }
    $home = 'https://' . $domain . '/';
    if (!Http::allowed($home)) {
        return [null, 'Không kết nối được tới tên miền này.'];
    }
    q('INSERT INTO sites (user_id, domain, home_url, label, report_token, max_urls, created_at) VALUES (?,?,?,?,?,?,?)', [$user['id'], $domain, $home, '', bin2hex(random_bytes(16)), (int) cfg('max_urls_per_site', 500), now()]);
    $id = (int) db()->lastInsertId();
    Jobs::enqueue($id, 'sitemap');
    return [$id, ''];
}

function do_pj_create(): never
{
    $user = require_login();
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '') {
        flash('Cần tên dự án.', 'err');
        redirect('/projects');
    }
    [$siteId, $err] = pj_pick_site($user);
    if ($err !== '') {
        flash($err, 'err');
        redirect('/projects');
    }
    q('INSERT INTO pj_projects (user_id, name, site_id, customer, status, start_on, end_on, goal, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
        $user['id'], short($name, 150), $siteId, short(trim((string) ($_POST['customer'] ?? '')), 150), 'active',
        pj_date_in($_POST['start_on'] ?? '') ?? pj_today(), pj_date_in($_POST['end_on'] ?? ''), mb_substr(trim((string) ($_POST['goal'] ?? '')), 0, 2000), '', now(), now(),
    ]);
    $id = (int) db()->lastInsertId();
    $n  = 0;
    foreach ((array) ($_POST['tpl'] ?? []) as $k) {
        $n += pj_apply_template($id, (string) $k);
    }
    flash('Đã tạo dự án' . ($n ? ', kèm ' . $n . ' việc theo mẫu' : '') . '. Bước tiếp theo: thêm từ khóa cần theo dõi ở tab Từ khóa.');
    redirect('/projects/' . $id);
}

/* ---------- Tổng quan một dự án ---------- */

function page_project(int $id): void
{
    $p     = own_project($id);
    $site  = pj_site($p);
    $today = pj_today();
    $h     = '';

    if (!$site) {
        $h .= '<div class="flash err" role="status">Dự án chưa gắn website, nên chưa có chỉ số. Chọn website ở tab <a href="' . e(pj_url($id, 'edit')) . '">Thông tin dự án</a>.</div>';
    } elseif (!pj_has_gsc($site)) {
        $h .= '<div class="flash err pj-gsc" role="status"><span>Website ' . e($site['domain']) . ' chưa nối Search Console, nên chưa có lượt nhấp, hiển thị và thứ hạng từ khóa.</span> ' . gsc_connect_button($site, '/projects/' . $id, 'Đăng nhập email quản lý ' . $site['domain']) . '</div>';
    }

    // KPI
    $g    = $site ? pj_gsc_totals((int) $site['id']) : null;
    $kws  = rows('SELECT * FROM pj_keywords WHERE project_id = ?', [$id]);
    $band = ['top3' => 0, 'top10' => 0, 'top30' => 0, 'far' => 0, 'none' => 0];
    $t10  = $t10p = 0;
    foreach ($kws as $k) {
        $band[pj_pos_band($k['pos'] === null ? null : (float) $k['pos'])]++;
        $t10  += $k['pos'] !== null && (float) $k['pos'] <= 10.5 ? 1 : 0;
        $t10p += $k['pos_prev'] !== null && (float) $k['pos_prev'] <= 10.5 ? 1 : 0;
    }
    $tasks = row("SELECT SUM(CASE WHEN status <> 'done' THEN 1 ELSE 0 END) open, SUM(CASE WHEN status <> 'done' AND due_on < ? THEN 1 ELSE 0 END) late, SUM(CASE WHEN status = 'done' AND done_at >= ? THEN 1 ELSE 0 END) done7 FROM pj_tasks WHERE project_id = ?", [$today, gmdate('Y-m-d H:i:s', time() - 7 * 86400), $id]) ?? [];
    $st    = $site ? site_stats((int) $site['id']) : null;
    $h    .= '<div class="kpis kpis-big pj-kpis">';
    if ($g) {
        $h .= '<div><span>Lượt nhấp 28 ngày</span><b>' . lc_n($g['cur']['clicks']) . '</b><small>' . gx_delta($g['cur']['clicks'], $g['prev']['clicks']) . ' so với 28 ngày trước</small></div>'
            . '<div><span>Lượt hiển thị 28 ngày</span><b>' . gx_short((float) $g['cur']['impressions']) . '</b><small>' . gx_delta($g['cur']['impressions'], $g['prev']['impressions']) . ' · CTR ' . gx_pct($g['cur']['ctr']) . '</small></div>'
            . '<div><span>Vị trí trung bình</span><b>' . gx_pos($g['cur']['position']) . '</b><small>' . gx_delta($g['cur']['position'], $g['prev']['position'], true, true) . ' · số nhỏ là tốt</small></div>';
    } else {
        $h .= '<div><span>Lượt nhấp 28 ngày</span><b class="muted">–</b><small>' . ($site && pj_has_gsc($site) ? 'Đang chờ lấy số liệu Search Console' : 'Cần nối Search Console') . '</small></div>';
    }
    $h .= '<div><span>Từ khóa top 10</span><b>' . lc_n($t10) . '<small class="pj-of"> / ' . lc_n(count($kws)) . '</small></b><small>' . ($kws ? ($t10 - $t10p === 0 ? 'không đổi' : ($t10 > $t10p ? '▲ ' : '▼ ') . abs($t10 - $t10p)) . ' so với 7 ngày trước' : '<a href="' . e(pj_url($id, 'keywords')) . '">Thêm từ khóa</a>') . '</small></div>'
        . '<div><span>Việc còn lại</span><b' . ((int) ($tasks['late'] ?? 0) ? ' class="badnum"' : '') . '>' . lc_n((int) ($tasks['open'] ?? 0)) . '</b><small>' . ((int) ($tasks['late'] ?? 0) ? lc_n((int) $tasks['late']) . ' quá hạn · ' : '') . lc_n((int) ($tasks['done7'] ?? 0)) . ' việc xong trong 7 ngày</small></div>';
    if ($st) {
        $h .= (int) $st['total'] > 0
            ? '<div><span>Điểm audit</span><b>' . ($st['score'] === null ? '–' : (int) $st['score']) . '</b><small>' . lc_n((int) $st['indexable']) . '/' . lc_n((int) $st['total']) . ' URL index được · <a href="' . e(url('/sites/' . $site['id'])) . '">mở audit</a></small></div>'
            : '<div><span>Điểm audit</span><b class="muted">–</b><small>Website chưa được quét · <a href="' . e(url('/sites/' . $site['id'])) . '">mở audit</a></small></div>';
    }
    $h .= '</div>';

    $h .= pj_phase_panel($p, $site);

    // Biểu đồ lượt nhấp / hiển thị
    if ($site && $g) {
        $range = (string) ($_GET['range'] ?? '90');
        $range = in_array($range, ['28', '90', '16m'], true) ? $range : '90';
        $from  = $range === '16m' ? '0000-00-00' : pj_day_add($g['last'], -((int) $range - 1));
        $days  = rows('SELECT day, clicks, impressions FROM gsc_days WHERE site_id = ? AND day >= ? ORDER BY day', [$site['id'], $from]);
        $pts   = $range === '16m' ? gx_weekly($days) : array_map(fn($r) => [(string) $r['day'], (int) $r['clicks'], (int) $r['impressions']], $days);
        // Vạch dọc: ngày đăng bài trong danh sách content
        $marks = [];
        foreach (rows("SELECT title, published_on FROM pj_content WHERE project_id = ? AND published_on IS NOT NULL AND published_on >= ?", [$id, $from]) as $c) {
            $d = (string) $c['published_on'];
            if ($range === '16m') {
                $t = (int) strtotime($d . ' UTC');
                $d = gmdate('Y-m-d', $t - ((int) gmdate('N', $t) - 1) * 86400);
            }
            $marks[$d] = isset($marks[$d]) ? $marks[$d] . '; ' . $c['title'] : 'Đăng bài: ' . $c['title'];
        }
        $seg = '';
        foreach (['28' => '28 ngày', '90' => '90 ngày', '16m' => '16 tháng (theo tuần)'] as $k => $label) {
            $seg .= '<a href="' . e(pj_url($id, '', ['range' => $k])) . '"' . ($k === $range ? ' class="on"' : '') . '>' . e($label) . '</a>';
        }
        $h .= '<section class="panel"><div class="panelhead pj-wrap"><h2>Lượt nhấp và hiển thị từ Google</h2><div class="seg-control">' . $seg . '</div></div>'
            . pj_chart($pts, $marks, 'Lượt nhấp và lượt hiển thị của ' . $site['domain'], 'Ngày đăng bài')
            . '<p class="hint">Số liệu Search Console tới ngày ' . e(pj_d($g['last'])) . ' (Google chốt số liệu sau 2–3 ngày). Vạch cam là ngày đăng bài trong tab Content.</p></section>';
    }

    $h .= '<div class="cols2">';
    // Việc sắp tới
    $up = rows("SELECT * FROM pj_tasks WHERE project_id = ? AND status <> 'done' ORDER BY CASE WHEN status = 'doing' THEN 0 ELSE 1 END, CASE WHEN due_on IS NULL THEN 1 ELSE 0 END, due_on, prio, id LIMIT 8", [$id]);
    $h .= '<section class="panel grow3"><div class="panelhead"><h2>Việc sắp tới</h2><a href="' . e(pj_url($id, 'tasks')) . '">Tất cả việc →</a></div>';
    if ($up) {
        $h .= '<ul class="pj-tasks">';
        foreach ($up as $t) {
            $h .= pj_task_row($t, '/projects/' . $id, null, false);
        }
        $h .= '</ul>';
    } else {
        $h .= '<p class="muted">Không còn việc nào. <a href="' . e(pj_url($id, 'tasks')) . '#new">Thêm việc</a>.</p>';
    }
    $h .= '</section>';

    // Thông tin dự án
    $left = $p['end_on'] ? pj_days_between($today, (string) $p['end_on']) : null;
    $h   .= '<section class="panel grow2"><div class="panelhead"><h2>Thông tin dự án</h2><a href="' . e(pj_url($id, 'edit')) . '">Sửa</a></div><dl class="facts">'
        . '<dt>Trạng thái</dt><dd>' . pj_status_badge((string) $p['status']) . '</dd>'
        . '<dt>Website</dt><dd>' . ($site ? '<a href="' . e(url('/sites/' . $site['id'])) . '">' . e($site['domain']) . '</a>' : '<span class="muted">Chưa gắn</span>') . '</dd>'
        . ($p['customer'] !== '' ? '<dt>Khách hàng</dt><dd>' . e($p['customer']) . '</dd>' : '')
        . '<dt>Thời gian</dt><dd>' . ($p['start_on'] ? e(pj_d($p['start_on'])) : '–') . ' → ' . ($p['end_on'] ? e(pj_d($p['end_on'])) . ($left !== null ? ' <span class="muted">(' . ($left >= 0 ? 'còn ' . $left . ' ngày' : 'đã qua ' . -$left . ' ngày') . ')</span>' : '') : 'chưa đặt') . '</dd>'
        . ((string) $p['goal'] !== '' ? '<dt>Mục tiêu</dt><dd>' . nl2br(e((string) $p['goal'])) . '</dd>' : '')
        . '<dt>Thứ hạng cập nhật</dt><dd>' . ($p['rank_at'] ? e(lc_dt($p['rank_at'])) : '<span class="muted">Chưa lấy</span>') . ($p['rank_error'] ? '<small class="cellnote pj-late">' . e($p['rank_error']) . '</small>' : '') . '</dd>'
        . '</dl></section></div>';

    // Từ khóa: phân bố vị trí và biến động
    $h .= '<div class="cols2"><section class="panel grow2"><div class="panelhead"><h2>Từ khóa theo vị trí</h2><a href="' . e(pj_url($id, 'keywords')) . '">Chi tiết →</a></div>';
    if ($kws) {
        $labels = ['top3' => 'Top 3', 'top10' => 'Vị trí 4–10', 'top30' => 'Vị trí 11–30', 'far' => 'Sau 30', 'none' => 'Chưa có hiển thị'];
        $h     .= '<table class="gbars"><tbody>';
        foreach ($labels as $k => $label) {
            $h .= '<tr><td><a class="gbar-l" href="' . e(pj_url($id, 'keywords', ['f' => $k])) . '">' . e($label) . '</a><span class="gbar"><i class="pj-b-' . $k . '" style="width:' . max(1, (int) round(100 * $band[$k] / max(1, count($kws)))) . '%"></i></span></td><td class="num">' . lc_n($band[$k]) . '</td></tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<p class="muted">Chưa theo dõi từ khóa nào. <a href="' . e(pj_url($id, 'keywords')) . '#new">Thêm từ khóa</a> hoặc chọn từ khóa website đang có hiển thị.</p>';
    }
    $h .= '</section><section class="panel grow3"><div class="panelhead"><h2>Biến động 7 ngày</h2></div>';
    $mv = array_filter($kws, fn($k) => $k['pos'] !== null && $k['pos_prev'] !== null && abs((float) $k['pos_prev'] - (float) $k['pos']) >= 1);
    if ($mv) {
        usort($mv, fn($a, $b) => ((float) $b['pos_prev'] - (float) $b['pos']) <=> ((float) $a['pos_prev'] - (float) $a['pos']));
        $ups   = array_slice(array_filter($mv, fn($k) => (float) $k['pos'] < (float) $k['pos_prev']), 0, 5);
        $downs = array_slice(array_reverse(array_filter($mv, fn($k) => (float) $k['pos'] > (float) $k['pos_prev'])), 0, 5);
        $list  = function (array $items, string $title) use ($id): string {
            if (!$items) {
                return '';
            }
            $o = '<p class="paneltitle">' . e($title) . '</p><table class="pj-mini"><tbody>';
            foreach ($items as $k) {
                $o .= '<tr><td><a href="' . e(pj_url($id, 'keywords/' . $k['id'])) . '">' . e($k['keyword']) . '</a></td><td class="num">' . pj_pos_txt((float) $k['pos_prev']) . ' → <b>' . pj_pos_txt((float) $k['pos']) . '</b></td><td class="num">' . pj_pos_change((float) $k['pos'], (float) $k['pos_prev']) . '</td></tr>';
            }
            return $o . '</tbody></table>';
        };
        $h .= $list($ups, 'Lên hạng nhiều nhất') . $list($downs, 'Xuống hạng nhiều nhất');
    } else {
        $h .= '<p class="muted">' . ($kws ? 'Chưa có từ khóa nào đổi từ 1 bậc trở lên so với 7 ngày trước đó.' : 'Có số liệu sau khi thêm từ khóa và tool lấy thứ hạng từ Search Console.') . '</p>';
    }
    $h .= '</section></div>';

    // Content
    $cs = [];
    foreach (rows('SELECT status, COUNT(*) n FROM pj_content WHERE project_id = ? GROUP BY status', [$id]) as $r) {
        $cs[$r['status']] = (int) $r['n'];
    }
    $h .= '<section class="panel"><div class="panelhead"><h2>Content</h2><a href="' . e(pj_url($id, 'content')) . '">Danh sách content →</a></div>';
    if ($cs) {
        $h .= '<div class="pj-pipe">';
        foreach (PJ_CONTENT as $k => [$label, $kind]) {
            $h .= '<a href="' . e(pj_url($id, 'content', ['s' => $k])) . '"><b>' . lc_n($cs[$k] ?? 0) . '</b><span>' . e($label) . '</span></a>';
        }
        $h .= '</div>';
        $items = rows("SELECT * FROM pj_content WHERE project_id = ? AND status IN ('published','refresh') AND url <> ''", [$id]);
        $m     = pj_content_metrics($site, $items);
        $decay = [];
        foreach ($items as $c) {
            $dr = pj_decay($m[gd_hash((string) $c['url'])] ?? null);
            if ($dr !== null) {
                $decay[] = [$c, $dr];
            }
        }
        if ($decay) {
            usort($decay, fn($a, $b) => $b[1] <=> $a[1]);
            $h .= '<p class="paneltitle pj-gap">Bài đang giảm lượt nhấp (28 ngày so với 28 ngày trước)</p><ul class="pj-plain">';
            foreach (array_slice($decay, 0, 5) as [$c, $dr]) {
                $h .= '<li><a href="' . e($c['url']) . '" target="_blank" rel="noopener noreferrer">' . e($c['title']) . ' ↗</a> <span class="gd gd-down">▼ ' . $dr . '%</span></li>';
            }
            $h .= '</ul>';
        }
    } else {
        $h .= '<p class="muted">Chưa có content. <a href="' . e(pj_url($id, 'content')) . '#new">Thêm bài</a> để theo dõi từ ý tưởng tới khi đăng và lên Google.</p>';
    }
    $h .= '</section>';

    pj_render($p['name'], $h, $p, 'overview', ['sub' => '<p class="hint">' . ($site ? e($site['domain']) : 'Chưa gắn website') . ($p['customer'] !== '' ? ' · Khách: ' . e($p['customer']) : '') . '</p>']);
}

/* ---------- Việc cần làm ---------- */

function page_pj_tasks(int $id): void
{
    $p     = own_project($id);
    $today = pj_today();
    $f     = (string) ($_GET['f'] ?? 'open');
    $cat   = (string) ($_GET['cat'] ?? '');
    $where = match ($f) {
        'late'  => "status <> 'done' AND due_on < '" . $today . "'",
        'week'  => "status <> 'done' AND due_on <= '" . pj_day_add($today, 7) . "'",
        'doing' => "status = 'doing'",
        'done'  => "status = 'done'",
        'all'   => '1 = 1',
        default => "status <> 'done'",
    };
    $f      = in_array($f, ['late', 'week', 'doing', 'done', 'all'], true) ? $f : 'open';
    $params = [$id];
    if (isset(PJ_TASK_CATS[$cat])) {
        $where   .= ' AND cat = ?';
        $params[] = $cat;
    } else {
        $cat = '';
    }
    $order = $f === 'done' ? 'done_at DESC, id DESC' : "CASE WHEN status = 'done' THEN 1 ELSE 0 END, CASE WHEN due_on IS NULL THEN 1 ELSE 0 END, due_on, prio, id";
    $tasks = rows("SELECT * FROM pj_tasks WHERE project_id = ? AND $where ORDER BY $order LIMIT 500", $params);
    $cnt   = row("SELECT SUM(CASE WHEN status <> 'done' THEN 1 ELSE 0 END) open, SUM(CASE WHEN status <> 'done' AND due_on < ? THEN 1 ELSE 0 END) late, SUM(CASE WHEN status <> 'done' AND due_on <= ? THEN 1 ELSE 0 END) week, SUM(CASE WHEN status = 'doing' THEN 1 ELSE 0 END) doing, SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) done, COUNT(*) total FROM pj_tasks WHERE project_id = ?", [$today, pj_day_add($today, 7), $id]) ?? [];
    $here  = pj_here();
    $phs   = pj_phases($id);

    $seg = '';
    foreach (['open' => ['Chưa xong', $cnt['open'] ?? 0], 'late' => ['Quá hạn', $cnt['late'] ?? 0], 'week' => ['Hạn trong 7 ngày', $cnt['week'] ?? 0], 'doing' => ['Đang làm', $cnt['doing'] ?? 0], 'done' => ['Đã xong', $cnt['done'] ?? 0], 'all' => ['Tất cả', $cnt['total'] ?? 0]] as $k => [$label, $n]) {
        $seg .= '<a href="' . e(pj_url($id, 'tasks', array_filter(['f' => $k, 'cat' => $cat]))) . '" class="pj-seg-' . $k . ((int) $n > 0 ? ' pj-has' : '') . ($k === $f ? ' on' : '') . '">' . e($label) . ' <span>' . lc_n((int) $n) . '</span></a>';
    }
    $cats = '<option value="">Mọi nhóm việc</option>';
    foreach (PJ_TASK_CATS as $k => $label) {
        $cats .= '<option value="' . $k . '"' . ($k === $cat ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $h = '<div class="toolbar"><div class="seg-control">' . $seg . '</div><form method="get" action="' . e(pj_url($id, 'tasks')) . '" class="pj-filter"><input type="hidden" name="f" value="' . e($f) . '"><select name="cat" data-autosubmit aria-label="Lọc theo nhóm việc">' . $cats . '</select><button class="btn quiet pj-save">Lọc</button></form></div>';

    $h .= '<section class="panel">';
    if ($tasks) {
        $h .= '<ul class="pj-tasks">';
        foreach ($tasks as $t) {
            $h .= pj_task_row($t, $here, null, true, $phs);
        }
        $h .= '</ul>';
    } else {
        $h .= '<p class="muted">Không có việc nào trong mục này.</p>';
    }
    $h .= '</section>';

    $h .= '<div class="cols2"><details class="panel lc-add grow3" id="new"' . ((int) ($cnt['total'] ?? 0) === 0 ? ' open' : '') . '><summary><b>Thêm việc</b></summary><form method="post" action="' . e(pj_url($id, 'tasks')) . '">' . csrf_field()
        . '<input type="hidden" name="act" value="add"><input type="hidden" name="back" value="' . e($here) . '">' . pj_task_fields(null, $phs)
        . '<p class="lc-actions"><button class="btn">Thêm việc</button></p></form></details>';
    $tpl = '';
    foreach (pj_templates() as $k => [$name, $items]) {
        $tpl .= '<label class="chk"><input type="radio" name="tpl" value="' . e($k) . '"' . ($k === 'start' ? ' checked' : '') . '> <span><b>' . e($name) . '</b> <span class="muted">(' . count($items) . ' việc)</span></span></label>'
            . '<ul class="pj-tplitems">' . implode('', array_map(fn($it) => '<li>' . e($it[0]) . ($it[4] !== '' ? ' <span class="pj-recur">↻ ' . e(PJ_RECUR[$it[4]]) . '</span>' : '') . '</li>', $items)) . '</ul>';
    }
    $h .= '<details class="panel lc-add grow2"><summary><b>Thêm việc theo mẫu</b></summary><form method="post" action="' . e(pj_url($id, 'tasks')) . '">' . csrf_field()
        . '<input type="hidden" name="act" value="template"><input type="hidden" name="back" value="' . e($here) . '"><p class="hint">Hạn của từng việc tính từ hôm nay. Sửa hoặc xóa từng việc sau khi thêm.</p><fieldset class="radios pj-tpl">' . $tpl . '</fieldset>'
        . '<p class="lc-actions"><button class="btn quiet">Thêm bộ việc này</button></p></form></details></div>';

    pj_render('Việc cần làm', $h, $p, 'tasks');
}

function do_pj_tasks(int $id): never
{
    $p    = own_project($id);
    $act  = (string) ($_POST['act'] ?? '');
    $back = pj_back('/projects/' . $id . '/tasks');
    $tid  = (int) ($_POST['id'] ?? 0);
    $task = $tid ? row('SELECT * FROM pj_tasks WHERE id = ? AND project_id = ?', [$tid, $id]) : null;
    $vals = function (): array {
        $cat   = (string) ($_POST['cat'] ?? 'other');
        $recur = (string) ($_POST['recur'] ?? '');
        $prio  = (int) ($_POST['prio'] ?? 2);
        return [
            short(trim((string) ($_POST['title'] ?? '')), 240), mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 2000),
            isset(PJ_TASK_CATS[$cat]) ? $cat : 'other', isset(PJ_PRIO[$prio]) ? $prio : 2, pj_date_in($_POST['due_on'] ?? ''), isset(PJ_RECUR[$recur]) ? $recur : '',
        ];
    };
    $phaseIn = function () use ($id): ?int {
        $v = (int) ($_POST['phase_id'] ?? 0);
        return $v && val('SELECT id FROM pj_phases WHERE id = ? AND project_id = ?', [$v, $id]) ? $v : null;
    };
    switch ($act) {
        case 'add':
            [$title, $note, $cat, $prio, $due, $recur] = $vals();
            if ($title === '') {
                flash('Cần tên việc.', 'err');
                break;
            }
            if ($recur !== '' && !$due) {
                $due = pj_today();
            }
            q('INSERT INTO pj_tasks (project_id, title, note, cat, status, prio, due_on, recur, phase_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)', [$id, $title, $note, $cat, 'todo', $prio, $due, $recur, $phaseIn(), now()]);
            flash('Đã thêm việc.');
            break;
        case 'edit':
            if ($task) {
                [$title, $note, $cat, $prio, $due, $recur] = $vals();
                if ($title !== '') {
                    q('UPDATE pj_tasks SET title = ?, note = ?, cat = ?, prio = ?, due_on = ?, recur = ?' . (isset($_POST['phase_id']) ? ', phase_id = ' . ($phaseIn() ?? 'NULL') : '') . ' WHERE id = ?', [$title, $note, $cat, $prio, $due, $recur, $tid]);
                    flash('Đã lưu việc.');
                }
            }
            break;
        case 'start':
            if ($task) {
                pj_task_set($task, 'doing');
                flash('Đã chuyển sang Đang làm.');
            }
            break;
        case 'status':
            if ($task) {
                $msg = pj_task_set($task, (string) ($_POST['status'] ?? ''));
                if ($msg !== '') {
                    flash($msg);
                }
            }
            break;
        case 'delete':
            if ($task) {
                q('DELETE FROM pj_tasks WHERE id = ?', [$tid]);
                flash('Đã xóa việc.');
            }
            break;
        case 'template':
            $n = pj_apply_template($id, (string) ($_POST['tpl'] ?? ''));
            flash($n ? 'Đã thêm ' . $n . ' việc theo mẫu.' : 'Chưa chọn mẫu.', $n ? 'ok' : 'err');
            break;
    }
    q('UPDATE pj_projects SET updated_at = ? WHERE id = ?', [now(), $p['id']]);
    pj_redirect($back);
}

/* ---------- Content ---------- */

function pj_content_fields(?array $c = null): string
{
    $st = '';
    foreach (PJ_CONTENT as $k => [$label]) {
        $st .= '<option value="' . $k . '"' . (($c['status'] ?? 'idea') === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return '<label>Tiêu đề bài<input name="title" required maxlength="240" value="' . e($c['title'] ?? '') . '" placeholder="Ví dụ: Giá hút bể phốt tại Vinh năm 2027"></label>'
        . '<div class="pj-grid2"><label>Từ khóa chính<input name="keyword" maxlength="240" value="' . e($c['keyword'] ?? '') . '"></label>'
        . '<label>URL bài (khi đã đăng)<input name="url" maxlength="690" value="' . e($c['url'] ?? '') . '" placeholder="https://…" spellcheck="false"></label></div>'
        . '<div class="pj-grid4"><label>Trạng thái<select name="status">' . $st . '</select></label><label>Người viết<input name="owner" maxlength="78" value="' . e($c['owner'] ?? '') . '"></label>'
        . '<label>Hạn<input type="date" name="due_on" value="' . e($c['due_on'] ?? '') . '"></label><label>Ngày đăng<input type="date" name="published_on" value="' . e($c['published_on'] ?? '') . '"></label></div>'
        . '<label>Ghi chú (không bắt buộc)<textarea name="note" rows="2" maxlength="2000">' . e($c['note'] ?? '') . '</textarea></label>';
}

function page_pj_content(int $id): void
{
    $p     = own_project($id);
    $site  = pj_site($p);
    $s     = (string) ($_GET['s'] ?? '');
    $all   = rows('SELECT * FROM pj_content WHERE project_id = ? ORDER BY CASE status WHEN \'refresh\' THEN 0 WHEN \'review\' THEN 1 WHEN \'writing\' THEN 2 WHEN \'brief\' THEN 3 WHEN \'idea\' THEN 4 ELSE 5 END, CASE WHEN due_on IS NULL THEN 1 ELSE 0 END, due_on, published_on DESC, id DESC', [$id]);
    $m     = pj_content_metrics($site, $all);
    $count = array_count_values(array_column($all, 'status'));
    $watch = array_filter($all, fn($c) => $c['status'] === 'refresh' || ($c['status'] === 'published' && $c['url'] !== '' && pj_decay($m[gd_hash((string) $c['url'])] ?? null) !== null));
    $items = match (true) {
        $s === 'watch'           => $watch,
        isset(PJ_CONTENT[$s])    => array_filter($all, fn($c) => $c['status'] === $s),
        default                  => $all,
    };
    $s    = $s === 'watch' || isset(PJ_CONTENT[$s]) ? $s : '';
    $here = pj_here();
    $back = '/projects/' . $id . '/content' . ($s !== '' ? '?s=' . $s : '');

    $seg = '<a href="' . e(pj_url($id, 'content')) . '"' . ($s === '' ? ' class="on"' : '') . '>Tất cả <span>' . lc_n(count($all)) . '</span></a>';
    foreach (PJ_CONTENT as $k => [$label]) {
        $seg .= '<a href="' . e(pj_url($id, 'content', ['s' => $k])) . '"' . ($s === $k ? ' class="on"' : '') . '>' . e($label) . ' <span>' . lc_n($count[$k] ?? 0) . '</span></a>';
    }
    $seg .= '<a href="' . e(pj_url($id, 'content', ['s' => 'watch'])) . '"' . ($s === 'watch' ? ' class="on"' : '') . ' title="Bài cần tối ưu lại và bài đã đăng đang giảm lượt nhấp từ 30%">Cần chú ý <span>' . lc_n(count($watch)) . '</span></a>';
    $h    = '<div class="toolbar"><div class="seg-control">' . $seg . '</div></div>';

    $h .= '<section class="panel flush">';
    if ($items) {
        $h .= '<table class="pj-table pj-ctable"><thead><tr><th>Bài</th><th>Trạng thái</th><th class="num">Nhấp 28 ngày</th><th class="num">Vị trí TB</th><th>Hạn / ngày đăng</th><th><span class="sr-only">Sửa</span></th></tr></thead><tbody>';
        foreach ($items as $c) {
            $mm  = $c['url'] !== '' ? ($m[gd_hash((string) $c['url'])] ?? null) : null;
            $gs  = $mm['gsc'] ?? null;
            $u   = $mm['url'] ?? null;
            $idx = '';
            if ($c['url'] !== '') {
                $idx = $u && $u['gsc_checked_at'] ? ($u['gsc_verdict'] === 'PASS' ? '<span class="st ok">Đã index</span>' : '<span class="st bad">Chưa index</span>') : ($gs ? '<span class="st ok">Có trên Google</span>' : '<span class="st">Chưa rõ index</span>');
            }
            $dr     = pj_decay($mm);
            $stForm = '<form method="post" action="' . e(pj_url($id, 'content')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="act" value="status"><input type="hidden" name="id" value="' . (int) $c['id'] . '"><input type="hidden" name="back" value="' . e($back) . '"><select name="status" data-autosubmit aria-label="Trạng thái của ' . e($c['title']) . '">';
            foreach (PJ_CONTENT as $k => [$label]) {
                $stForm .= '<option value="' . $k . '"' . ($c['status'] === $k ? ' selected' : '') . '>' . e($label) . '</option>';
            }
            $stForm .= '</select><button class="btn quiet pj-save">Lưu</button></form>';
            $h      .= '<tr><td class="pj-ctitle"><b>' . e($c['title']) . '</b>'
                . ($c['keyword'] !== '' ? '<small class="cellnote">Từ khóa: ' . e($c['keyword']) . '</small>' : '')
                . ($c['url'] !== '' ? '<small class="cellnote"><a href="' . e($c['url']) . '" target="_blank" rel="noopener noreferrer">' . e(url_label((string) $c['url'], 60)) . ' ↗</a> ' . $idx . '</small>' : '')
                . ($c['owner'] !== '' ? '<small class="cellnote">Người viết: ' . e($c['owner']) . '</small>' : '')
                . ((string) $c['note'] !== '' ? '<small class="cellnote">' . e(short((string) $c['note'], 160)) . '</small>' : '') . '</td>'
                . '<td>' . $stForm . ($dr !== null ? '<small class="cellnote"><span class="gd gd-down">▼ ' . $dr . '% lượt nhấp</span></small>' : '') . '</td>'
                . '<td class="num">' . ($gs ? lc_n((int) $gs['clicks']) . '<small class="cellnote">' . gx_delta((int) $gs['clicks'], (int) $gs['clicks_prev']) . '</small>' : '<span class="muted">–</span>') . '</td>'
                . '<td class="num">' . ($gs ? gx_pos($gs['position'] === null ? null : (float) $gs['position']) . '<small class="cellnote">' . lc_n((int) $gs['impressions']) . ' hiển thị</small>' : '<span class="muted">–</span>') . '</td>'
                . '<td class="nowrap">' . ($c['status'] === 'published' || $c['status'] === 'refresh' ? ($c['published_on'] ? 'Đăng ' . e(pj_d($c['published_on'])) : '<span class="muted">–</span>') : pj_due_html($c['due_on'])) . '</td>'
                . '<td class="pj-acts"><a class="textbtn" href="' . e(pj_url($id, 'content', array_filter(['s' => $s, 'edit' => (int) $c['id']]))) . '#ce-' . (int) $c['id'] . '" data-pj-toggle="ce-' . (int) $c['id'] . '">Sửa</a>'
                . (ai_enabled() && in_array($c['status'], ['idea', 'brief', 'writing', 'refresh'], true) ? '<small class="cellnote"><a href="' . e(pj_url($id, 'ai', ['outline' => (int) $c['id']])) . '#outline">Dàn ý AI</a></small>' : '') . '</td></tr>'
                . '<tr class="pj-editrow" id="ce-' . (int) $c['id'] . '"' . ((int) ($_GET['edit'] ?? 0) === (int) $c['id'] ? '' : ' hidden') . '><td colspan="6"><form method="post" action="' . e(pj_url($id, 'content')) . '">' . csrf_field()
                . '<input type="hidden" name="act" value="edit"><input type="hidden" name="id" value="' . (int) $c['id'] . '"><input type="hidden" name="back" value="' . e($back) . '">' . pj_content_fields($c)
                . '<p class="lc-actions"><button class="btn">Lưu</button> <button class="textbtn danger" name="act" value="delete" formnovalidate data-pj-confirm="Xóa bài “' . e($c['title']) . '” khỏi danh sách?">Xóa bài khỏi danh sách</button></p></form></td></tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<p class="emptyline">' . ($all ? 'Không có bài nào trong mục này.' : 'Chưa có bài nào. Thêm từng bài hoặc dán cả danh sách ở dưới.') . '</p>';
    }
    $h .= '</section>';
    if ($site && $all) {
        $h .= '<p class="hint lc-intro">Số liệu lượt nhấp, vị trí lấy từ Search Console của ' . e($site['domain']) . ' (28 ngày, so với 28 ngày trước). Tình trạng index lấy từ lần hỏi Google gần nhất của mục Website &amp; audit khi URL nằm trong các trang tool đã quét.</p>';
    }

    $h .= '<div class="cols2"><details class="panel lc-add grow3" id="new"' . ($all ? '' : ' open') . '><summary><b>Thêm bài</b></summary><form method="post" action="' . e(pj_url($id, 'content')) . '">' . csrf_field()
        . '<input type="hidden" name="act" value="add"><input type="hidden" name="back" value="' . e($here) . '">' . pj_content_fields() . '<p class="lc-actions"><button class="btn">Thêm bài</button></p></form></details>'
        . '<details class="panel lc-add grow2"><summary><b>Dán nhiều bài</b></summary><form method="post" action="' . e(pj_url($id, 'content')) . '">' . csrf_field()
        . '<input type="hidden" name="act" value="import"><input type="hidden" name="back" value="' . e($here) . '">'
        . '<label>Mỗi dòng một bài: <code>tiêu đề | từ khóa chính | URL</code> (từ khóa và URL không bắt buộc)<textarea name="lines" rows="6" required spellcheck="false" placeholder="Giá hút bể phốt tại Vinh | giá hút bể phốt vinh&#10;Thông tắc cống Hà Tĩnh | thông tắc cống hà tĩnh | https://…"></textarea></label>'
        . '<p class="hint">Bài có URL được ghi là Đã đăng, bài chưa có URL là Ý tưởng. Dán thẳng được từ Google Sheets (cột cách nhau bằng tab).</p><p class="lc-actions"><button class="btn quiet">Thêm các bài này</button></p></form></details></div>';

    pj_render('Content', $h, $p, 'content', ['js' => '']);
}

function do_pj_content(int $id): never
{
    own_project($id);
    $act  = (string) ($_POST['act'] ?? '');
    $back = pj_back('/projects/' . $id . '/content');
    $cid  = (int) ($_POST['id'] ?? 0);
    $item = $cid ? row('SELECT * FROM pj_content WHERE id = ? AND project_id = ?', [$cid, $id]) : null;
    $vals = function (): array {
        $st  = (string) ($_POST['status'] ?? 'idea');
        $st  = isset(PJ_CONTENT[$st]) ? $st : 'idea';
        $url = trim((string) ($_POST['url'] ?? ''));
        $url = preg_match('#^https?://#i', $url) ? short($url, 690) : '';
        $pub = pj_date_in($_POST['published_on'] ?? '');
        if ($st === 'published' && !$pub) {
            $pub = pj_today();
        }
        return [short(trim((string) ($_POST['title'] ?? '')), 240), short(trim((string) ($_POST['keyword'] ?? '')), 240), $url, $st, short(trim((string) ($_POST['owner'] ?? '')), 78),
            pj_date_in($_POST['due_on'] ?? ''), $pub, mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 2000)];
    };
    switch ($act) {
        case 'add':
            [$title, $kw, $url, $st, $owner, $due, $pub, $note] = $vals();
            if ($title === '') {
                flash('Cần tiêu đề bài.', 'err');
                break;
            }
            q('INSERT INTO pj_content (project_id, title, keyword, url, status, owner, due_on, published_on, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$id, $title, $kw, $url, $st, $owner, $due, $pub, $note, now(), now()]);
            flash('Đã thêm bài.');
            break;
        case 'edit':
            if ($item) {
                [$title, $kw, $url, $st, $owner, $due, $pub, $note] = $vals();
                if ($title !== '') {
                    q('UPDATE pj_content SET title = ?, keyword = ?, url = ?, status = ?, owner = ?, due_on = ?, published_on = ?, note = ?, updated_at = ? WHERE id = ?', [$title, $kw, $url, $st, $owner, $due, $pub, $note, now(), $cid]);
                    flash('Đã lưu bài.');
                }
            }
            break;
        case 'status':
            $st = (string) ($_POST['status'] ?? '');
            if ($item && isset(PJ_CONTENT[$st])) {
                $pub = $item['published_on'] ?: ($st === 'published' ? pj_today() : null);
                q('UPDATE pj_content SET status = ?, published_on = ?, updated_at = ? WHERE id = ?', [$st, $pub, now(), $cid]);
                flash('Đã đổi trạng thái: ' . PJ_CONTENT[$st][0] . '.' . ($st === 'published' && $item['url'] === '' ? ' Nhớ điền URL bài (nút Sửa) để tool theo dõi lượt nhấp và index.' : ''));
            }
            break;
        case 'delete':
            if ($item) {
                q('DELETE FROM pj_content WHERE id = ?', [$cid]);
                flash('Đã xóa bài khỏi danh sách.');
            }
            break;
        case 'import':
            $n = 0;
            foreach (preg_split('/\R/u', (string) ($_POST['lines'] ?? '')) ?: [] as $line) {
                $parts = array_map('trim', preg_split('/\s*[|\t]\s*/u', (string) $line) ?: []);
                $title = short($parts[0] ?? '', 240);
                if ($title === '' || $n >= 500) {
                    continue;
                }
                $url = preg_match('#^https?://#i', $parts[2] ?? '') ? short((string) $parts[2], 690) : (preg_match('#^https?://#i', $parts[1] ?? '') ? short((string) $parts[1], 690) : '');
                $kw  = preg_match('#^https?://#i', $parts[1] ?? '') ? '' : short($parts[1] ?? '', 240);
                q('INSERT INTO pj_content (project_id, title, keyword, url, status, owner, due_on, published_on, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$id, $title, $kw, $url, $url !== '' ? 'published' : 'idea', '', null, null, '', now(), now()]);
                $n++;
            }
            flash($n ? 'Đã thêm ' . $n . ' bài.' : 'Không đọc được dòng nào.', $n ? 'ok' : 'err');
            break;
    }
    pj_redirect($back);
}

/* ---------- Từ khóa theo dõi ---------- */

function page_pj_keywords(int $id): void
{
    $p    = own_project($id);
    $site = pj_site($p);
    $gsc  = pj_has_gsc($site);
    $f    = (string) ($_GET['f'] ?? '');
    $grp  = (string) ($_GET['g'] ?? '');
    $sort = (string) ($_GET['sort'] ?? 'pos');
    $all  = rows('SELECT * FROM pj_keywords WHERE project_id = ?', [$id]);
    $here = pj_here();

    // Lọc và sắp xếp
    $band  = fn(array $k) => pj_pos_band($k['pos'] === null ? null : (float) $k['pos']);
    $chg   = fn(array $k) => $k['pos'] !== null && $k['pos_prev'] !== null ? (float) $k['pos_prev'] - (float) $k['pos'] : null;
    $items = array_filter($all, fn($k) => match ($f) {
        'top3', 'top10', 'top30', 'far', 'none' => $band($k) === $f,
        'up'    => ($chg($k) ?? 0) >= 1,
        'imp'   => (int) $k['important'] === 1,
        'down'  => ($chg($k) ?? 0) <= -1,
        default => true,
    });
    if ($grp !== '') {
        $items = array_filter($items, fn($k) => $k['grp'] === $grp);
    }
    $sort = in_array($sort, ['pos', 'kw', 'chg', 'clicks', 'impr', 'grp'], true) ? $sort : 'pos';
    usort($items, fn($a, $b) => match ($sort) {
        'kw'     => strcmp(fold((string) $a['keyword']), fold((string) $b['keyword'])),
        'grp'    => [fold((string) $a['grp']), fold((string) $a['keyword'])] <=> [fold((string) $b['grp']), fold((string) $b['keyword'])],
        'chg'    => [($chg($b) ?? -999), $a['keyword']] <=> [($chg($a) ?? -999), $b['keyword']],
        'clicks' => [(int) $b['clicks28'], (int) $b['impr28']] <=> [(int) $a['clicks28'], (int) $a['impr28']],
        'impr'   => (int) $b['impr28'] <=> (int) $a['impr28'],
        default  => [$a['pos'] === null ? 1 : 0, (float) $a['pos'], $a['keyword']] <=> [$b['pos'] === null ? 1 : 0, (float) $b['pos'], $b['keyword']],
    });

    if (!$site) {
        $h = '<div class="flash err" role="status">Dự án chưa gắn website. Chọn website ở tab <a href="' . e(pj_url($id, 'edit')) . '">Thông tin dự án</a> để lấy thứ hạng.</div>';
    } elseif (!$gsc) {
        $h = '<div class="flash err pj-gsc" role="status"><span>Website ' . e($site['domain']) . ' chưa nối Search Console, nên chưa lấy được thứ hạng.</span> ' . gsc_connect_button($site, '/projects/' . $id . '/keywords', 'Đăng nhập email quản lý ' . $site['domain']) . '</div>';
    } else {
        $h = '';
    }
    $h .= '<p class="hint lc-intro">Vị trí lấy miễn phí từ Search Console: là vị trí trung bình của website khi có người tìm <b>đúng</b> từ khóa đó (không tính cách gõ khác), theo ngày. Từ khóa website chưa từng hiển thị trên Google sẽ ở mục “Chưa có hiển thị”. Tool tự cập nhật mỗi ngày; số liệu trễ 2–3 ngày như Search Console.'
        . ($p['rank_at'] ? ' Cập nhật lần cuối: ' . e(lc_dt($p['rank_at'])) . '.' : '') . '</p>';
    if ($p['rank_error']) {
        $h .= '<div class="flash err" role="status">Lần lấy thứ hạng gần nhất không được: ' . e($p['rank_error']) . '</div>';
    }

    if ($all) {
        $cnt = ['' => count($all), 'imp' => count(array_filter($all, fn($k) => (int) $k['important'] === 1)), 'top3' => 0, 'top10' => 0, 'top30' => 0, 'far' => 0, 'none' => 0, 'up' => 0, 'down' => 0];
        foreach ($all as $k) {
            $cnt[$band($k)]++;
            $c = $chg($k);
            $cnt['up']   += $c !== null && $c >= 1 ? 1 : 0;
            $cnt['down'] += $c !== null && $c <= -1 ? 1 : 0;
        }
        $seg = '';
        foreach (['' => 'Tất cả', 'imp' => '★ Quan trọng', 'top3' => 'Top 3', 'top10' => '4–10', 'top30' => '11–30', 'far' => 'Sau 30', 'none' => 'Chưa có hiển thị', 'up' => 'Lên hạng', 'down' => 'Xuống hạng'] as $k => $label) {
            $seg .= '<a href="' . e(pj_url($id, 'keywords', array_filter(['f' => $k, 'g' => $grp, 'sort' => $sort === 'pos' ? '' : $sort]))) . '"' . ($k === $f ? ' class="on"' : '') . '>' . e($label) . ' <span>' . lc_n($cnt[$k]) . '</span></a>';
        }
        $groups = array_values(array_unique(array_filter(array_column($all, 'grp'))));
        sort($groups);
        $gsel = '';
        if ($groups) {
            $gsel = '<form method="get" action="' . e(pj_url($id, 'keywords')) . '" class="pj-filter">' . ($f !== '' ? '<input type="hidden" name="f" value="' . e($f) . '">' : '') . '<select name="g" data-autosubmit aria-label="Lọc theo nhóm từ khóa"><option value="">Mọi nhóm</option>';
            foreach ($groups as $g) {
                $gsel .= '<option value="' . e($g) . '"' . ($g === $grp ? ' selected' : '') . '>' . e($g) . '</option>';
            }
            $gsel .= '</select><button class="btn quiet pj-save">Lọc</button></form>';
        }
        $h .= '<div class="toolbar"><div class="seg-control">' . $seg . '</div>' . $gsel . '</div>';

        // Số liệu theo ngày 90 ngày cho đường xu hướng; trang đang lên của từng từ khóa
        $spark = [];
        $ids   = array_map(fn($k) => (int) $k['id'], $items);
        foreach (array_chunk($ids, 500) as $chunk) {
            // Bình quân theo tuần (vị trí theo lượt hiển thị) để đường xu hướng không bị răng cưa theo ngày
            $wk = [];
            foreach (rows('SELECT kw_id, day, position, impressions FROM pj_rank WHERE kw_id IN (' . implode(',', $chunk) . ') AND day >= ? ORDER BY day', [pj_day_add(pj_today(), -94)]) as $r) {
                $t = (int) strtotime($r['day'] . ' UTC');
                $w = gmdate('Y-m-d', $t - ((int) gmdate('N', $t) - 1) * 86400);
                $i = max(1, (int) $r['impressions']);
                $wk[(int) $r['kw_id']][$w][0] = ($wk[(int) $r['kw_id']][$w][0] ?? 0) + (float) $r['position'] * $i;
                $wk[(int) $r['kw_id']][$w][1] = ($wk[(int) $r['kw_id']][$w][1] ?? 0) + $i;
            }
            foreach ($wk as $kid => $weeks) {
                foreach ($weeks as $w => [$pw, $n]) {
                    $spark[$kid][$w] = $pw / $n;
                }
            }
        }
        $pages = $site ? pj_kw_pages((int) $site['id'], array_column($items, 'kw_key')) : [];
        $sortLink = function (string $key, string $label) use ($id, $f, $grp, $sort): string {
            return '<a class="sortlink' . ($sort === $key ? ' on' : '') . '" href="' . e(pj_url($id, 'keywords', array_filter(['f' => $f, 'g' => $grp, 'sort' => $key === 'pos' ? '' : $key]))) . '">' . e($label) . ($sort === $key ? ' ▾' : '') . '</a>';
        };
        $h .= '<form method="post" action="' . e(pj_url($id, 'keywords')) . '" id="kwbulk">' . csrf_field() . '<input type="hidden" name="back" value="' . e($here) . '">'
            . '<div class="bulkbar"><span class="muted">Từ khóa đã chọn:</span><input name="grp" maxlength="78" placeholder="Tên nhóm mới (để trống = bỏ nhóm)" aria-label="Tên nhóm"><button class="btn quiet" name="act" value="group">Đổi nhóm</button>'
            . '<button class="btn quiet" name="act" value="imp_on" title="Từ khóa quan trọng được check thứ hạng thật trên Google qua Serper mỗi tuần (khi đã bật)">★ Quan trọng</button><button class="btn quiet" name="act" value="imp_off">Bỏ ★</button>'
            . '<button class="btn quiet" name="act" value="delete" data-pj-confirm="Bỏ theo dõi các từ khóa đã chọn? Lịch sử thứ hạng của chúng cũng bị xóa.">Bỏ theo dõi</button>'
            . ($gsc ? '<button class="btn quiet pj-right" name="act" value="sync" formnovalidate title="Hỏi Search Console ngay (bình thường tool tự lấy mỗi ngày)">' . svg_icon('refresh', 16) . 'Cập nhật thứ hạng ngay</button>' : '') . '</div>'
            . '<section class="panel flush"><table class="pj-table pj-ktable"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả"></th>'
            . '<th>' . $sortLink('kw', 'Từ khóa') . '</th><th class="num">' . $sortLink('pos', 'Vị trí') . '<small class="cellnote pj-thsub">7 ngày</small></th><th class="num" title="Thứ hạng thật trên Google, check qua Serper cho từ khóa ★">Google<small class="cellnote pj-thsub">★ Serper</small></th><th class="num">' . $sortLink('chg', 'Đổi') . '</th><th class="num">Tốt nhất<small class="cellnote pj-thsub">90 ngày</small></th>'
            . '<th class="num">' . $sortLink('clicks', 'Nhấp') . ' / ' . $sortLink('impr', 'hiển thị') . '<small class="cellnote pj-thsub">28 ngày</small></th><th title="Vị trí bình quân từng tuần, 13 tuần gần nhất; đường xanh: tuần cuối tốt hơn tuần đầu">Xu hướng<small class="cellnote pj-thsub">13 tuần</small></th><th>Trang Google đang chọn</th></tr></thead><tbody>';
        foreach ($items as $k) {
            $kid  = (int) $k['id'];
            $pg   = $pages[$k['kw_key']] ?? [];
            $page = '';
            if ($pg) {
                $top  = $pg[0];
                $page = '<a href="' . e($top['page']) . '" target="_blank" rel="noopener noreferrer">' . e(url_label((string) $top['page'], 46)) . ' ↗</a>';
                $tot  = array_sum(array_map(fn($r) => (int) $r['impressions'], $pg));
                $many = count(array_filter($pg, fn($r) => (int) $r['impressions'] >= 0.2 * $tot)) > 1;
                if ($k['target_url'] !== '' && Http::clean((string) $k['target_url']) !== Http::clean((string) $top['page'])) {
                    $page .= '<small class="cellnote pj-late" title="URL mục tiêu: ' . e($k['target_url']) . '">Khác trang mục tiêu</small>';
                }
                if ($many) {
                    $page .= '<small class="cellnote warn-text" title="Từ 2 trang trở lên cùng nhận từ 20% lượt hiển thị của từ khóa này">' . count($pg) . ' trang cùng lên (dễ tranh nhau)</small>';
                }
            } elseif ($k['target_url'] !== '') {
                $page = '<span class="muted" title="URL mục tiêu">' . e(url_label((string) $k['target_url'], 46)) . '</span>';
            } else {
                $page = '<span class="muted">–</span>';
            }
            $h .= '<tr><td class="tick"><input type="checkbox" name="ids[]" value="' . $kid . '" aria-label="Chọn ' . e($k['keyword']) . '"></td>'
                . '<td>' . ((int) $k['important'] ? '<span class="pj-star" title="Từ khóa quan trọng">★</span> ' : '') . '<a class="pj-kw" href="' . e(pj_url($id, 'keywords/' . $kid)) . '">' . e($k['keyword']) . '</a>' . ($k['grp'] !== '' ? '<small class="cellnote">' . e($k['grp']) . '</small>' : '') . '</td>'
                . '<td class="num pj-pos">' . ($k['pos'] !== null ? '<b>' . pj_pos_txt((float) $k['pos']) . '</b>' : ($k['synced_at'] ? '<span class="muted" title="' . ($k['seen_on'] ? 'Lần cuối có hiển thị: ' . e(pj_d($k['seen_on'])) : 'Chưa có lượt hiển thị nào') . '">' . ($k['seen_on'] ? 'Mất hiển thị' : 'Chưa có') . '</span>' : '<span class="muted">Chờ lấy</span>')) . '</td>'
                . pj_serp_cell($k, (int) $p['serp_depth'])
                . '<td class="num">' . pj_pos_change($k['pos'] === null ? null : (float) $k['pos'], $k['pos_prev'] === null ? null : (float) $k['pos_prev']) . '</td>'
                . '<td class="num">' . pj_pos_txt($k['best'] === null ? null : (float) $k['best']) . '</td>'
                . '<td class="num">' . lc_n((int) $k['clicks28']) . '<small class="cellnote">' . lc_n((int) $k['impr28']) . ' hiển thị</small></td>'
                . '<td>' . pj_spark($spark[$kid] ?? [], 100) . '</td><td class="urlcell">' . $page . '</td></tr>';
        }
        if (!$items) {
            $h .= '<tr><td colspan="9" class="muted">Không có từ khóa nào trong mục này.</td></tr>';
        }
        $h .= '</tbody></table></section></form>';
    }

    $h .= pj_serp_panel($p);

    // Thêm từ khóa
    $h .= '<div class="cols2"><details class="panel lc-add grow2" id="new"' . ($all ? '' : ' open') . '><summary><b>Thêm từ khóa theo dõi</b></summary><form method="post" action="' . e(pj_url($id, 'keywords')) . '">' . csrf_field()
        . '<input type="hidden" name="act" value="add"><input type="hidden" name="back" value="' . e($here) . '">'
        . '<label>Mỗi dòng một từ khóa, có thể thêm <code>| nhóm | URL mục tiêu</code><textarea name="lines" rows="7" required spellcheck="false" placeholder="hút bể phốt nghệ an | Dịch vụ chính | https://…&#10;hút bể phốt vinh | Dịch vụ chính&#10;giá hút bể phốt"></textarea></label>'
        . '<div class="pj-grid2"><label>Nhóm chung (cho dòng không ghi nhóm)<input name="grp" maxlength="78" placeholder="Ví dụ: Dịch vụ chính"></label><label>URL mục tiêu chung<input name="target" maxlength="690" placeholder="https://…" spellcheck="false"></label></div>'
        . '<p class="hint">Tối đa ' . lc_n(PJ_MAX_KEYWORDS) . ' từ khóa mỗi dự án. Từ khóa mới được lấy lịch sử ' . PJ_RANK_BACKFILL . ' ngày ngay khi thêm.</p><p class="lc-actions"><button class="btn">Thêm và lấy thứ hạng</button></p></form></details>';

    // Gợi ý từ Search Console
    $h .= '<section class="panel grow3"><div class="panelhead pj-sughead"><h2>Gợi ý từ Search Console</h2>';
    if ($site && $gsc) {
        $mode = (string) ($_GET['sg'] ?? 'impr');
        $mode = in_array($mode, ['impr', 'near', 'clicks'], true) ? $mode : 'impr';
        $have = array_flip(array_column($all, 'kw_key'));
        $cond = match ($mode) {
            'near'  => 'HAVING SUM(impressions) >= 10 AND SUM(position * impressions) / SUM(impressions) BETWEEN 8 AND 20 ORDER BY SUM(impressions) DESC',
            'clicks'=> 'ORDER BY SUM(clicks) DESC, SUM(impressions) DESC',
            default => 'ORDER BY SUM(impressions) DESC',
        };
        $sug = [];
        foreach (rows("SELECT keyword, SUM(clicks) c, SUM(impressions) i, SUM(position * impressions) / SUM(impressions) pos FROM keywords WHERE site_id = ? AND source = 'gsc' GROUP BY keyword $cond LIMIT 300", [$site['id']]) as $r) {
            if (!isset($have[pj_kw_key((string) $r['keyword'])])) {
                $sug[] = $r;
            }
            if (count($sug) >= 40) {
                break;
            }
        }
        $sg = '';
        foreach (['impr' => 'Nhiều hiển thị', 'clicks' => 'Nhiều lượt nhấp', 'near' => 'Gần top 10 (vị trí 8–20)'] as $k => $label) {
            $sg .= '<a href="' . e(pj_url($id, 'keywords', array_filter(['f' => $f, 'g' => $grp, 'sg' => $k === 'impr' ? '' : $k]))) . '#sg"' . ($k === $mode ? ' class="on"' : '') . '>' . e($label) . '</a>';
        }
        $h .= '<div class="seg-control" id="sg">' . $sg . '</div></div>';
        if ($sug) {
            $h .= '<form method="post" action="' . e(pj_url($id, 'keywords')) . '">' . csrf_field() . '<input type="hidden" name="act" value="pick"><input type="hidden" name="back" value="' . e($here) . '">'
                . '<p class="hint">Câu truy vấn website đã có hiển thị trong 28 ngày, chưa nằm trong danh sách theo dõi. Tích để thêm.</p><div class="pj-sugwrap"><table class="pj-mini"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả gợi ý"></th><th>Từ khóa</th><th class="num">Vị trí</th><th class="num">Nhấp</th><th class="num">Hiển thị</th></tr></thead><tbody>';
            foreach ($sug as $r) {
                $h .= '<tr><td class="tick"><input type="checkbox" name="kws[]" value="' . e($r['keyword']) . '" aria-label="Chọn ' . e($r['keyword']) . '"></td><td>' . e($r['keyword']) . '</td><td class="num">' . gx_pos((float) $r['pos']) . '</td><td class="num">' . lc_n((int) $r['c']) . '</td><td class="num">' . lc_n((int) $r['i']) . '</td></tr>';
            }
            $h .= '</tbody></table></div><div class="pj-grid2"><label>Nhóm cho các từ khóa này (không bắt buộc)<input name="grp" maxlength="78"></label></div><p class="lc-actions"><button class="btn quiet">Theo dõi các từ khóa đã chọn</button></p></form>';
        } else {
            $h .= '<p class="muted">' . (val("SELECT id FROM keywords WHERE site_id = ? AND source = 'gsc' LIMIT 1", [$site['id']]) ? 'Không còn gợi ý nào trong mục này.' : 'Chưa có số liệu từ khóa của website. Tool lấy số liệu Search Console mỗi ngày một lần, sau khi nối property.') . '</p>';
        }
    } else {
        $h .= '</div><p class="muted">Có gợi ý sau khi website của dự án được nối Search Console.</p>';
    }
    $h .= '</section></div>';

    pj_render('Từ khóa theo dõi', $h, $p, 'keywords');
}

function do_pj_keywords(int $id): never
{
    $p    = own_project($id);
    $act  = (string) ($_POST['act'] ?? '');
    $back = pj_back('/projects/' . $id . '/keywords');
    switch ($act) {
        case 'add':
        case 'pick':
            $lines = $act === 'add' ? (preg_split('/\R/u', (string) ($_POST['lines'] ?? '')) ?: []) : array_map('strval', (array) ($_POST['kws'] ?? []));
            if ($act === 'pick') {
                $lines = array_map(fn($k) => str_replace('|', ' ', $k), $lines); // câu truy vấn có dấu | không bị hiểu nhầm là cột
            }
            $target = trim((string) ($_POST['target'] ?? ''));
            [$added, $dup, $over] = pj_kw_add($id, $lines, trim((string) ($_POST['grp'] ?? '')), $target);
            $msg = $added ? 'Đã thêm ' . $added . ' từ khóa.' : 'Không thêm từ khóa nào.';
            $msg .= $dup ? ' ' . $dup . ' từ khóa đã có.' : '';
            $msg .= $over ? ' ' . $over . ' từ khóa bị bỏ vì vượt giới hạn ' . PJ_MAX_KEYWORDS . ' từ khóa.' : '';
            if ($added && pj_has_gsc(pj_site($p))) {
                session_release();
                [$ok, $note] = pj_rank_sync(own_project($id), 20);
                $msg        .= ' ' . $note;
            }
            flash($msg, $added ? 'ok' : 'err');
            break;
        case 'delete':
            $n = pj_kw_delete($id, (array) ($_POST['ids'] ?? []));
            flash($n ? 'Đã bỏ theo dõi ' . $n . ' từ khóa.' : 'Chưa chọn từ khóa nào.', $n ? 'ok' : 'err');
            break;
        case 'group':
            $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
            if ($ids) {
                q('UPDATE pj_keywords SET grp = ? WHERE project_id = ? AND id IN (' . implode(',', $ids) . ')', [short(trim((string) ($_POST['grp'] ?? '')), 78), $id]);
                flash('Đã đổi nhóm của ' . count($ids) . ' từ khóa.');
            } else {
                flash('Chưa chọn từ khóa nào.', 'err');
            }
            break;
        case 'sync':
            session_release();
            [$ok, $note] = pj_rank_sync($p, 25);
            flash($note, $ok ? 'ok' : 'err');
            break;
        case 'imp_on':
        case 'imp_off':
            $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
            if ($ids) {
                q('UPDATE pj_keywords SET important = ? WHERE project_id = ? AND id IN (' . implode(',', $ids) . ')', [$act === 'imp_on' ? 1 : 0, $id]);
                flash(($act === 'imp_on' ? 'Đã đánh dấu ★ ' : 'Đã bỏ ★ ') . count($ids) . ' từ khóa.');
            } else {
                flash('Chưa chọn từ khóa nào.', 'err');
            }
            break;
        case 'serp_save':
            $depth = (int) ($_POST['serp_depth'] ?? 10) === 20 ? 20 : 10;
            q('UPDATE pj_projects SET serp_on = ?, serp_depth = ?, serp_cap = ? WHERE id = ?', [!empty($_POST['serp_on']) ? 1 : 0, $depth, max(0, min(100000, (int) ($_POST['serp_cap'] ?? 400))), $id]);
            flash('Đã lưu cài đặt thứ hạng thật.');
            break;
        case 'serp_now':
            session_release();
            [$n, $cr, $err] = pj_serp_project(own_project($id), 40, true);
            flash(!$n && $err === '' ? 'Các từ khóa ★ vừa được check trong 1 giờ qua; chưa check lại để đỡ tốn credit.' : 'Đã check ' . $n . ' từ khóa ★, tốn ' . $cr . ' credit Serper.' . ($err !== '' ? ' Dừng lại: ' . $err : ''), $err !== '' && !$n ? 'err' : 'ok');
            break;
    }
    pj_redirect($back);
}

/** Trang một từ khóa: biểu đồ vị trí, các trang đang lên, sửa nhóm / URL mục tiêu. */
function page_pj_keyword(int $id, int $kid): void
{
    $p    = own_project($id);
    $site = pj_site($p);
    $k    = row('SELECT * FROM pj_keywords WHERE id = ? AND project_id = ?', [$kid, $id]);
    if (!$k) {
        not_found();
    }
    $range = (string) ($_GET['range'] ?? '90');
    $range = in_array($range, ['28', '90', '180'], true) ? $range : '90';
    $pts   = array_map(fn($r) => [(string) $r['day'], (float) $r['position'], (int) $r['impressions'], (int) $r['clicks']],
        rows('SELECT day, position, impressions, clicks FROM pj_rank WHERE kw_id = ? AND day >= ? ORDER BY day', [$kid, pj_day_add(pj_today(), -((int) $range + 2))]));

    $h = '<p class="pj-back"><a href="' . e(pj_url($id, 'keywords')) . '">← Danh sách từ khóa</a></p>';
    $h .= '<div class="kpis kpis-big"><div><span>Vị trí 7 ngày</span><b>' . pj_pos_txt($k['pos'] === null ? null : (float) $k['pos']) . '</b><small>' . pj_pos_change($k['pos'] === null ? null : (float) $k['pos'], $k['pos_prev'] === null ? null : (float) $k['pos_prev']) . ' so với 7 ngày trước đó</small></div>'
        . '<div><span>Tốt nhất 90 ngày</span><b>' . pj_pos_txt($k['best'] === null ? null : (float) $k['best']) . '</b><small>vị trí trung bình tốt nhất trong một ngày</small></div>'
        . '<div><span>Lượt nhấp 28 ngày</span><b>' . lc_n((int) $k['clicks28']) . '</b><small>' . lc_n((int) $k['impr28']) . ' lượt hiển thị</small></div>'
        . '<div><span>Lần cuối có hiển thị</span><b class="pj-small">' . ($k['seen_on'] ? e(pj_d($k['seen_on'])) : '–') . '</b><small>' . ($k['synced_at'] ? 'lấy lúc ' . e(lc_dt($k['synced_at'])) : 'chưa lấy số liệu') . '</small></div></div>';
    $seg = '';
    foreach (['28' => '28 ngày', '90' => '90 ngày', '180' => '180 ngày'] as $r => $label) {
        $seg .= '<a href="' . e(pj_url($id, 'keywords/' . $kid, ['range' => $r])) . '"' . ($r === $range ? ' class="on"' : '') . '>' . e($label) . '</a>';
    }
    $h .= '<section class="panel"><div class="panelhead pj-wrap"><h2>Vị trí theo ngày</h2><div class="seg-control">' . $seg . '</div></div>' . pj_pos_chart($pts) . '</section>';

    $h .= '<div class="cols2"><section class="panel grow3"><div class="panelhead"><h2>Các trang Google cho lên với từ khóa này (28 ngày)</h2></div>';
    $pg = $site ? (pj_kw_pages((int) $site['id'], [(string) $k['kw_key']])[$k['kw_key']] ?? []) : [];
    if ($pg) {
        $h .= '<table class="pj-mini"><thead><tr><th>Trang</th><th class="num">Vị trí</th><th class="num">Nhấp</th><th class="num">Hiển thị</th></tr></thead><tbody>';
        foreach ($pg as $r) {
            $h .= '<tr><td class="urlcell"><a href="' . e($r['page']) . '" target="_blank" rel="noopener noreferrer">' . e(url_label((string) $r['page'], 70)) . ' ↗</a>' . ($k['target_url'] !== '' && Http::clean((string) $k['target_url']) === Http::clean((string) $r['page']) ? ' ' . lc_badge('Trang mục tiêu', 'good') : '') . '</td>'
                . '<td class="num">' . gx_pos($r['position'] === null ? null : (float) $r['position']) . '</td><td class="num">' . lc_n((int) $r['clicks']) . '</td><td class="num">' . lc_n((int) $r['impressions']) . '</td></tr>';
        }
        $h .= '</tbody></table>' . (count($pg) > 1 ? '<p class="hint">Khi nhiều trang cùng lên một từ khóa, Google có thể đổi qua lại giữa các trang và cả hai đều khó lên cao. Cân nhắc gộp nội dung hoặc trỏ link nội bộ về một trang mục tiêu.</p>' : '');
    } else {
        $h .= '<p class="muted">Chưa có trang nào hiển thị với đúng từ khóa này trong 28 ngày qua.</p>';
    }
    $h .= '</section><section class="panel grow2"><h2>Sửa từ khóa</h2><form method="post" action="' . e(pj_url($id, 'keywords/' . $kid)) . '">' . csrf_field()
        . '<label>Nhóm<input name="grp" maxlength="78" value="' . e($k['grp']) . '"></label><label>URL mục tiêu<input name="target_url" maxlength="690" value="' . e($k['target_url']) . '" placeholder="https://…" spellcheck="false"><span class="hint">Trang bạn muốn lên với từ khóa này; tool báo khi Google chọn trang khác.</span></label>'
        . '<p class="lc-actions"><button class="btn" name="act" value="save">Lưu</button> <button class="textbtn danger" name="act" value="delete" data-pj-confirm="Bỏ theo dõi từ khóa này? Lịch sử thứ hạng của nó cũng bị xóa.">Bỏ theo dõi</button></p></form></section></div>';

    $h .= pj_serp_detail($p, $k);
    pj_render($k['keyword'], $h, $p, 'keywords');
}

function do_pj_keyword(int $id, int $kid): never
{
    own_project($id);
    $k = row('SELECT * FROM pj_keywords WHERE id = ? AND project_id = ?', [$kid, $id]);
    if (!$k) {
        not_found();
    }
    if (($_POST['act'] ?? '') === 'delete') {
        pj_kw_delete($id, [$kid]);
        flash('Đã bỏ theo dõi “' . $k['keyword'] . '”.');
        redirect('/projects/' . $id . '/keywords');
    }
    $t = trim((string) ($_POST['target_url'] ?? ''));
    q('UPDATE pj_keywords SET grp = ?, target_url = ? WHERE id = ?', [short(trim((string) ($_POST['grp'] ?? '')), 78), preg_match('#^https?://#i', $t) ? short($t, 690) : '', $kid]);
    flash('Đã lưu.');
    redirect('/projects/' . $id . '/keywords/' . $kid);
}

/* ---------- Thông tin dự án ---------- */

function page_pj_edit(int $id): void
{
    $p     = own_project($id);
    $sites = rows('SELECT * FROM sites WHERE user_id = ? ORDER BY domain', [$p['user_id']]);
    $opts  = '<option value="">Chưa gắn website</option>';
    foreach ($sites as $s) {
        $opts .= '<option value="' . (int) $s['id'] . '"' . ((int) $p['site_id'] === (int) $s['id'] ? ' selected' : '') . '>' . e($s['domain']) . (pj_has_gsc($s) ? '' : ' (chưa nối Search Console)') . '</option>';
    }
    $st = '';
    foreach (PJ_STATUS as $k => [$label]) {
        $st .= '<option value="' . $k . '"' . ($p['status'] === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $h = '<section class="panel"><form method="post" action="' . e(pj_url($id, 'edit')) . '">' . csrf_field() . '<input type="hidden" name="act" value="save">'
        . '<div class="pj-grid2"><label>Tên dự án<input name="name" required maxlength="150" value="' . e($p['name']) . '"></label><label>Trạng thái<select name="status">' . $st . '</select><span class="hint">Dự án đã kết thúc không còn tự lấy thứ hạng.</span></label></div>'
        . '<div class="pj-grid2"><label>Website<select name="site_id">' . $opts . '</select></label><label>Hoặc tên miền mới<input name="domain" maxlength="190" placeholder="tenmien.com" spellcheck="false"></label></div>'
        . '<div class="pj-grid3"><label>Khách hàng<input name="customer" maxlength="150" value="' . e($p['customer']) . '"></label><label>Bắt đầu<input type="date" name="start_on" value="' . e((string) $p['start_on']) . '"></label><label>Kết thúc<input type="date" name="end_on" value="' . e((string) $p['end_on']) . '"></label></div>'
        . '<div class="pj-grid3"><label>Phí dự án khách trả (không bắt buộc)<input name="fee" inputmode="numeric" value="' . e($p['fee'] === null ? '' : pj_money((int) $p['fee'], false)) . '" placeholder="Ví dụ: 60tr"><span class="hint">Để tab Chi phí tính phần còn lại sau chi phí.</span></label></div>'
        . '<label>Mục tiêu<textarea name="goal" rows="3" maxlength="2000">' . e((string) $p['goal']) . '</textarea></label>'
        . '<label>Ghi chú<textarea name="note" rows="3" maxlength="4000" placeholder="Thông tin truy cập không ghi ở đây: mật khẩu, khóa API.">' . e((string) $p['note']) . '</textarea></label>'
        . '<p class="lc-actions"><button class="btn">Lưu</button></p></form></section>';
    $h .= pj_report_panel($p) . pj_tg_panel($p);
    $h .= '<section class="panel"><h2>Xóa dự án</h2><p class="hint">Xóa dự án cùng việc cần làm, danh sách content, từ khóa và lịch sử thứ hạng của nó. Website và số liệu audit, Search Console của website vẫn giữ nguyên. Không khôi phục được.</p>'
        . '<form method="post" action="' . e(pj_url($id, 'edit')) . '" data-confirm="Xóa dự án “' . e($p['name']) . '”? Không khôi phục được.">' . csrf_field() . '<input type="hidden" name="act" value="delete"><p class="lc-actions"><button class="btn quiet pj-danger">Xóa dự án</button></p></form></section>';
    pj_render('Thông tin dự án', $h, $p, 'edit');
}

function do_pj_edit(int $id): never
{
    $p    = own_project($id);
    $user = require_login();
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'tg_save' || $act === 'tg_send') {
        do_pj_tg($p, $act);
    }
    if ($act === 'report_new' || $act === 'report_off') {
        q('UPDATE pj_projects SET report_token = ? WHERE id = ?', [$act === 'report_new' ? bin2hex(random_bytes(16)) : null, $id]);
        flash($act === 'report_new' ? 'Đã tạo link báo cáo mới. Link cũ (nếu có) không mở được nữa.' : 'Đã tắt link báo cáo.');
        redirect('/projects/' . $id . '/edit');
    }
    if ($act === 'delete') {
        pj_delete($id);
        flash('Đã xóa dự án “' . $p['name'] . '”.');
        redirect('/projects');
    }
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '') {
        flash('Cần tên dự án.', 'err');
        redirect('/projects/' . $id . '/edit');
    }
    if (trim((string) ($_POST['domain'] ?? '')) !== '') {
        $_POST['site_id'] = 0;
    }
    [$siteId, $err] = pj_pick_site($user);
    if ($err !== '') {
        flash($err, 'err');
        redirect('/projects/' . $id . '/edit');
    }
    $status = (string) ($_POST['status'] ?? 'active');
    $status = isset(PJ_STATUS[$status]) ? $status : 'active';
    q('UPDATE pj_projects SET fee = ' . (($fee = pj_money_in($_POST['fee'] ?? '')) === null ? 'NULL' : (int) $fee) . ', name = ?, status = ?, site_id = ?, customer = ?, start_on = ?, end_on = ?, goal = ?, note = ?, updated_at = ?' . ((int) $siteId !== (int) $p['site_id'] ? ', rank_at = NULL, rank_error = NULL' : '') . ' WHERE id = ?', [
        short($name, 150), $status, $siteId, short(trim((string) ($_POST['customer'] ?? '')), 150), pj_date_in($_POST['start_on'] ?? ''), pj_date_in($_POST['end_on'] ?? ''),
        mb_substr(trim((string) ($_POST['goal'] ?? '')), 0, 2000), mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 4000), now(), $id,
    ]);
    if ((int) $siteId !== (int) $p['site_id']) {
        // Đổi website: thứ hạng cũ là của website khác, lấy lại từ đầu
        $kw = array_map('intval', array_column(rows('SELECT id FROM pj_keywords WHERE project_id = ?', [$id]), 'id'));
        foreach (array_chunk($kw, 500) as $chunk) {
            q('DELETE FROM pj_rank WHERE kw_id IN (' . implode(',', $chunk) . ')');
        }
        q('UPDATE pj_keywords SET synced_at = NULL, pos = NULL, pos_prev = NULL, best = NULL, clicks28 = 0, impr28 = 0, seen_on = NULL WHERE project_id = ?', [$id]);
    }
    flash('Đã lưu thông tin dự án.');
    redirect('/projects/' . $id);
}
