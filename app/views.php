<?php
/** Pages. Every value that comes from a website or a user goes through e(). */
declare(strict_types=1);

function icon(string $name): string
{
    $paths = [
        'sites'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 4v5"/>',
        'google'   => '<path d="M4 19V5M4 19h16M8 16v-5M12 16V8M16 16v-3"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1"/>',
        'check'    => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'domainmetrics' => '<path d="M4 20V11M10 20V4M16 20v-7M21 20H3"/>',
        'refresh'  => '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 5v6h-6"/>',
        'link'     => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'alert'    => '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17v.5"/>',
        'criteria' => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6l1 1 2-2M4 12l1 1 2-2M4 18l1 1 2-2"/>',
        'indexcheck' => '<circle cx="10.5" cy="10.5" r="6"/><path d="M15 15l5 5"/><path d="M8 10.5l1.8 1.8 3.2-3.4"/>',
        'linkcheck' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/**
 * Page frame. Signed-in pages get the app shell: grouped tool menu (from app/catalog.php), top bar with search,
 * "Tạo mới", language switch and account menu. Sign-in pages and client reports get a plain frame.
 * $opts: public (bool); nav (menu key: home, tools, sites, indexing, gsc, linkcheck, keywords, reports, settings,
 *        criteria, search; 'google' is read as gsc); tool (catalog key: icon beside the title); crumbs ([[label, path|null], …]);
 *        actions (HTML beside the title); sub (HTML under the title); js (one more script in /assets, e.g. 'links.js').
 */
function render(string $title, string $body, array|bool $opts = []): void
{
    $opts   = is_bool($opts) ? ['public' => $opts] : $opts;
    $public = !empty($opts['public']);
    $user   = $public ? null : current_user();
    $flash  = $public ? null : flash();
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    echo '<!doctype html><html lang="' . lang() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">';
    echo '<title>' . e($title) . ' | BacklinkAZ SEO Tool</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap"><link rel="stylesheet" href="' . e(url('/assets/app.css')) . '?v=' . APP_VERSION . '"></head>';
    $flashHtml = $flash ? '<div class="flash ' . e($flash['type']) . '" role="status">' . e($flash['msg']) . '</div>' : '';
    if (!$user) {
        echo '<body class="plain"><header class="plainbar"><a class="brand" href="' . e(url('/')) . '">' . brand_mark() . '<span>BacklinkAZ <small>SEO Tool</small></span></a>' . '<nav><a href="' . e(url('/criteria')) . '">Tiêu chí audit</a>' . ($public ? '' : '<a href="' . e(url('/login')) . '">Đăng nhập</a>') . '</nav>' . '</header><main class="plainmain">' . $flashHtml . $body . '</main><footer class="plainfoot">BacklinkAZ SEO Tool · phiên bản ' . e(APP_VERSION) . '</footer>';
    } else {
        $nav = (string) ($opts['nav'] ?? 'home');
        $nav = $nav === 'google' ? 'gsc' : $nav;
        echo '<body class="app' . (side_mini() ? ' sidemini' : '') . '"><a class="skip" href="#main">Tới nội dung</a><div class="shell">' . app_sidebar($user, $nav) . '<div class="appmain">' . app_topbar($user);
        $crumbs = '';
        if (!empty($opts['crumbs'])) {
            $crumbs = '<nav class="crumbs" aria-label="Vị trí">';
            foreach ($opts['crumbs'] as [$label, $path]) {
                $crumbs .= ($path !== null ? '<a href="' . e(url($path)) . '">' . e($label) . '</a>' : '<span>' . e($label) . '</span>') . '<span aria-hidden="true">/</span>';
            }
            $crumbs .= '<span aria-current="page">' . e($title) . '</span></nav>';
        }
        $tool = (string) ($opts['tool'] ?? '');
        $chip = $tool !== '' && isset(Catalog::tools()[$tool]) ? Catalog::chip($tool, Catalog::tools()[$tool]['group'], 44) : '';
        echo '<main id="main" class="main">' . $crumbs . '<div class="pagehead"><div class="pagetitle">' . $chip . '<div><h1>' . e($title) . '</h1>' . ($opts['sub'] ?? '') . '</div></div><div class="actions">' . ($opts['actions'] ?? '') . '</div></div>' . $flashHtml . $body
            . '<footer class="appfoot"><span>BacklinkAZ SEO Tool · Phiên bản <b>' . e(APP_VERSION) . '</b></span><a href="' . e(url('/changelog')) . '">Nhật ký phiên bản</a></footer></main></div></div>';
    }
    echo '<script src="' . e(url('/assets/app.js')) . '?v=' . APP_VERSION . '" defer></script>';
    if (!empty($opts['js']) && preg_match('/^[a-z0-9_-]+\.js$/', (string) $opts['js'])) {
        echo '<script src="' . e(url('/assets/' . $opts['js'])) . '?v=' . APP_VERSION . '" defer></script>';
    }
    echo '</body></html>';
}

function brand_mark(): string
{
    return '<span class="logo" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 17l5-5 4 4 7-8"/><path d="M15 8h5v5"/></svg></span>';
}

/** Menu bên trái đang thu gọn (cookie side=mini, đặt bởi nút Thu gọn menu). */
function side_mini(): bool
{
    return ($_COOKIE['side'] ?? '') === 'mini';
}

/** Menu bên trái: Tổng quan, Tất cả công cụ, rồi từng nhóm công cụ của danh mục; công cụ chưa ra mắt dẫn tới thẻ của nó ở trang Tất cả công cụ. */
function app_sidebar(array $user, string $nav): string
{
    $link = function (string $key, string $label, string $path, string $extra = '', bool $soon = false) use ($nav): string {
        $on = $key === $nav;
        return '<a href="' . e(url($path)) . '" class="' . ($on ? 'on' : '') . ($soon ? ' soon' : '') . '"' . ($on ? ' aria-current="page"' : '') . ' title="' . e($label) . '">' . svg_icon($key) . '<span>' . e($label) . '</span>' . $extra . '</a>';
    };
    // v0.41.0: nút thu gọn menu còn cột biểu tượng để màn hình rộng hơn; nhớ bằng cookie "side" (máy tính, không áp dụng trên điện thoại)
    $mini = side_mini();
    $h    = '<aside class="side" id="side"><a class="brand" href="' . e(url('/')) . '">' . brand_mark() . '<span>BacklinkAZ<small>SEO Tool</small></span></a>'
        . '<button type="button" class="sidetoggle" aria-controls="side" aria-expanded="' . ($mini ? 'false' : 'true') . '" title="' . ($mini ? 'Mở rộng menu' : 'Thu gọn menu') . '">'
        . svg_icon('sidefold') . '<span>' . ($mini ? 'Mở rộng menu' : 'Thu gọn menu') . '</span></button><nav class="mainnav" aria-label="Menu chính">';
    $h .= $link('home', 'Tổng quan', '/') . $link('tools', 'Tất cả công cụ', '/tools');
    $tools = Catalog::visible($user);
    foreach (Catalog::groups() as $g => $group) {
        $items = array_filter($tools, fn($t) => $t['group'] === $g);
        if (!$items) {
            continue;
        }
        $h .= '<p class="navhead">' . e(t($group['name'])) . '</p>';
        foreach ($items as $key => $t) {
            $soon = $t['status'] === 'soon';
            $h   .= $link($key, t($t['name']), $soon ? '/tools#tool-' . $key : $t['path'], $soon ? '<span class="soonpill">Sắp có</span>' : '', $soon);
        }
    }
    $h .= '</nav><div class="sidefoot">';
    if (lc_allowed($user)) {
        $month = (int) val('SELECT COUNT(*) FROM lc_checks c JOIN lc_links l ON l.id = c.link_id JOIN lc_batches b ON b.id = l.batch_id WHERE b.user_id = ? AND c.checked_at >= ?', [$user['id'], gmdate('Y-m-01 00:00:00', time() + 7 * 3600)]);
        $h .= '<div class="planbox"><div class="planhead"><b>Gói Nội bộ</b><span>Không giới hạn</span></div><p>Lượt check link tháng này</p><div class="planbar" aria-hidden="true"><span style="width:' . min(100, (int) round($month / 50)) . '%"></span></div><p class="plannum">' . lc_n($month) . ' lượt</p></div>';
    }
    if ($user['is_admin']) {
        $h .= $link('settings', 'Cài đặt', '/settings');
    }
    $h .= $link('criteria', 'Hướng dẫn & tiêu chí', '/criteria');
    return $h . '</div></aside>';
}

/** Thanh trên cùng: nút mở menu (điện thoại), tìm kiếm, Tạo mới, ngôn ngữ, tài khoản. */
/**
 * Nút sắp xếp ở tiêu đề cột của bảng: nhãn + biểu tượng hai mũi tên (CSS .sr-sort). Dùng ở Phân tích tên miền và Check link & index.
 * $dir: '' khi bảng chưa xếp theo cột này; 'asc' hoặc 'desc' khi đang xếp theo cột này. $say: câu cho chú thích và trình đọc màn hình.
 */
function sort_button(string $label, string $href, string $dir, string $say, string $title = ''): string
{
    return '<a class="sr-sort' . ($dir !== '' ? ' on ' . $dir : '') . '" href="' . e($href) . '" title="' . e(($title !== '' ? $title . '. ' : '') . $say) . '" aria-label="' . e($say) . '">'
        . '<span class="sr-lab">' . e($label) . '</span><svg class="sr-ico" viewBox="0 0 8 14" width="8" height="14" aria-hidden="true"><path class="up" d="M4 1l3.5 4.5h-7z"/><path class="dn" d="M4 13L.5 8.5h7z"/></svg></a>';
}

/** Câu chú thích của một nút sắp xếp: đang xếp thế nào, lần bấm kế tiếp xếp ra sao. */
function sort_say(string $name, bool $on, string $dir, string $next): string
{
    return ($on ? 'Đang xếp theo ' . $name . ($dir === 'asc' ? ', tăng dần' : ', giảm dần') . '. Bấm để xếp ' : 'Bấm để xếp theo ' . $name . ', ') . ($next === 'asc' ? 'tăng dần' : 'giảm dần');
}

function app_topbar(array $user): string
{
    $q   = (string) ($_GET['q'] ?? '');
    $new = '<a href="' . e(url('/projects')) . '#new">' . svg_icon('projects') . 'Dự án SEO</a><a href="' . e(url('/sites', ['add' => 1])) . '#add">' . svg_icon('sites') . 'Thêm website để audit</a>';
    if (lc_allowed($user)) {
        $new .= '<a href="' . e(url('/link-check')) . '#new">' . svg_icon('linkcheck') . 'Lô check link &amp; index</a>';
    }
    if (gm_allowed($user)) {
        $new .= '<a href="' . e(url('/maps')) . '#new">' . svg_icon('mapscan') . 'Lượt quét Google Maps</a>';
    }
    if (sr_enabled()) {
        $new .= '<a href="' . e(url('/domain-metrics')) . '#new">' . svg_icon('domainmetrics') . 'Lô phân tích tên miền</a>';
    }
    return '<header class="topbar"><button type="button" class="menubtn" aria-controls="side" aria-expanded="false" aria-label="Mở menu">' . svg_icon('menu', 20) . '</button>'
        . '<form class="topsearch" role="search" method="get" action="' . e(url('/search')) . '">' . svg_icon('search') . '<label for="topq" class="sr-only">Tìm kiếm</label><input id="topq" type="search" name="q" value="' . e($q) . '" placeholder="Tìm công cụ, website, lô check…" autocomplete="off"><kbd>Ctrl K</kbd></form>'
        . '<div class="topacts"><details class="dropdown"><summary class="btn">' . svg_icon('plus', 16, 2.2) . 'Tạo mới</summary><div class="menu">' . $new . '</div></details>'
        . '<div class="langsw" role="group" aria-label="Ngôn ngữ"><span aria-current="true">VI</span><span class="off" title="Bản tiếng Anh sắp có">EN</span></div>'
        . '<details class="dropdown usermenu"><summary aria-label="Tài khoản"><span class="avatar" aria-hidden="true">' . e(mb_strtoupper(mb_substr($user['email'], 0, 1))) . '</span><span class="who">' . e(short($user['email'], 28)) . '</span></summary><div class="menu right"><p class="menuhint">' . e($user['email']) . ($user['is_admin'] ? '<br>Quản trị viên' : '') . '</p>'
        . ($user['is_admin'] ? '<a href="' . e(url('/settings')) . '">' . svg_icon('settings') . 'Cài đặt</a>' : '')
        . '<form method="post" action="' . e(url('/logout')) . '">' . csrf_field() . '<button class="menuitem">Đăng xuất</button></form></div></details></div></header>';
}

function reason_label(string $r): string
{
    return [
        '' => 'Index được', 'blocked_robots' => 'Bị robots.txt chặn', 'fetch_error' => 'Không tải được', 'http_error' => 'Lỗi 4xx/5xx',
        'redirect' => 'Chuyển hướng', 'not_html' => 'Không phải trang HTML', 'noindex' => 'Có thẻ noindex', 'canonical_other' => 'Canonical sang trang khác',
    ][$r] ?? $r;
}

/** A page's address as lists show it: the path, and the query string when there is one (/compare/?ids=12 is not /compare/). */
function url_label(string $url, int $n = 80): string
{
    $path  = (string) parse_url($url, PHP_URL_PATH);
    $query = (string) parse_url($url, PHP_URL_QUERY);
    return short(($path === '' ? '/' : $path) . ($query !== '' ? '?' . $query : ''), $n);
}

function sev_badge(int $s): string
{
    return '<span class="sev s' . $s . '">' . ['', 'Thấp', 'Trung bình', 'Cao'][$s] . '</span>';
}

/** Where a rule comes from. With a code, it links to that criterion's entry on the criteria page. */
function src_tag(string $src, string $code = ''): string
{
    $label = $src === 'google' ? 'Theo tài liệu Google' : 'Thực hành ngành';
    return $code === '' ? '<span class="src">' . $label . '</span>' : '<a class="src" href="' . e(url('/criteria') . '#' . $code) . '">' . $label . ', xem cách kiểm tra</a>';
}

/** Some checks are less severe when the URL is not in the sitemap (likely on purpose); the title says which case it is. */
function issue_title(string $code, int $sev): string
{
    $c = Checks::catalog()[$code] ?? [1, 'practice', $code, ''];
    if (in_array($code, ['blocked_robots', 'noindex', 'canonical_other'], true) && $sev < $c[0]) {
        return $c[2] . ', ngoài sitemap';
    }
    if ($code === 'http_error' && $sev < $c[0]) {
        return 'Link nội bộ trỏ tới trang lỗi 4xx/5xx';
    }
    return $c[2];
}

/**
 * The site's pages as one bar: each segment is a share of the URLs found.
 * Green can be indexed, amber points somewhere else, red is blocked or broken, grey has not been read yet.
 */
function coverage_bar(array $st, ?int $siteId = null, bool $legend = true): string
{
    $total = max(1, (int) $st['total']);
    $segs  = [['ok', 'Index được', (int) $st['indexable'], $siteId ? url('/sites/' . $siteId . '/urls', ['f' => 'ok']) : '']];
    foreach ($st['reasons'] as $r) {
        $kind   = in_array($r['reason'], ['redirect', 'canonical_other', 'not_html'], true) ? 'warn' : 'bad';
        $segs[] = [$kind, reason_label($r['reason']), (int) $r['c'], $siteId ? url('/sites/' . $siteId . '/urls', ['reason' => $r['reason']]) : ''];
    }
    $wait = (int) $st['total'] - (int) $st['crawled'];
    if ($wait > 0) {
        $segs[] = ['wait', 'Chờ quét', $wait, ''];
    }
    $bar = '<div class="cov" role="img" aria-label="Tỷ lệ trang theo khả năng index">';
    $leg = '<ul class="covlegend">';
    foreach ($segs as [$kind, $label, $n, $link]) {
        if ($n < 1) {
            continue;
        }
        $bar .= '<span class="seg ' . $kind . '" style="flex-grow:' . $n . '" title="' . e($label . ': ' . $n) . '"></span>';
        $leg .= '<li><span class="dot ' . $kind . '"></span>' . ($link ? '<a href="' . e($link) . '">' . e($label) . '</a>' : e($label)) . ' <b>' . $n . '</b></li>';
    }
    if ((int) $st['total'] === 0) {
        $bar .= '<span class="seg wait" style="flex-grow:1"></span>';
    }
    return $bar . '</div>' . ($legend ? $leg . '</ul>' : '');
}

function site_tabs(array $site, string $active): string
{
    // v0.22.1: thanh tab dạng nút có biểu tượng, tab đang mở tô màu chính, xuống dòng thay vì cuộn ngang
    $tabs = [
        ''          => ['Tổng quan', '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>'],
        '/todo'     => ['Việc nên làm', '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6l1 1 2-2M4 12l1 1 2-2M4 18l1 1 2-2"/>'],
        '/insights' => ['Cơ hội từ Google', '<path d="M4 19V5M4 19h16M8 16v-5M12 16V8M16 16v-3"/>'],
        '/issues'   => ['Audit kỹ thuật', '<path d="M12 3l8 3v6c0 4.4-3.4 8.2-8 9-4.6-.8-8-4.6-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>'],
        '/urls'     => ['Trang', '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>'],
        '/indexing' => ['Nạp index', '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>'],
        '/keywords' => ['Từ khóa', '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M15 8l2 2"/>'],
        '/scans'    => ['Lịch sử quét', '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>'],
    ];
    $h = '<nav class="tabs site-tabs" aria-label="Mục của website">';
    foreach ($tabs as $path => [$label, $svg]) {
        $h .= '<a href="' . e(url('/sites/' . $site['id'] . $path)) . '"' . ($active === $path ? ' class="on" aria-current="page"' : '') . '><svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg . '</svg>' . $label . '</a>';
    }
    return $h . '</nav>';
}

function site_frame(array $site, string $active, string $body, string $actions = ''): void
{
    $sub  = '<p class="sub">' . ($site['label'] !== '' ? e($site['label']) . ', ' : '') . 'quét gần nhất ' . fmt_date($site['last_crawl_at']) . '</p>';
    $tool = ['/indexing' => 'indexing', '/keywords' => 'keywords'][$active] ?? 'sites';
    render($site['domain'], site_tabs($site, $active) . $body, ['nav' => $tool, 'tool' => $tool, 'site' => $site['id'], 'sub' => $sub, 'actions' => $actions,
        'crumbs' => [['Website & audit', '/sites']], 'js' => 'domains.js']);
}

/**
 * A warning for the admin when the background worker has not run lately. Without it, a site is only scanned
 * while its page is open, and the weekly rescan and the daily questions to Google never happen.
 */
function cron_note(): string
{
    $user = current_user();
    if (!$user || !$user['is_admin'] || (int) setting('cron_at', '0') > time() - 900) {
        return '';
    }
    return '<div class="flash warn" role="status"><b>Tác vụ nền (cron) ' . (setting('cron_at') === '' ? 'chưa từng chạy' : 'đã ngừng từ ' . fmt_date(gmdate('Y-m-d H:i:s', (int) setting('cron_at')))) . '.</b> Khi cron không chạy, website chỉ được quét trong lúc bạn mở trang của nó, và không có quét lại hằng tuần hay hỏi lại Google hằng ngày. Trong aaPanel, vào Cron, thêm tác vụ Shell Script chạy mỗi 1 phút với lệnh: <code>php ' . e(APP_ROOT) . '/bin/cron.php</code></div>';
}

/* ---------- signed-out pages ---------- */

function page_home(): void
{
    $demo = ['total' => 120, 'crawled' => 112, 'indexable' => 96, 'reasons' => [['reason' => 'noindex', 'c' => 7], ['reason' => 'canonical_other', 'c' => 5], ['reason' => 'http_error', 'c' => 4]]];
    render('Kiểm tra index và audit website', '<section class="hero"><h1>Biết ngay trang nào của website không thể lên Google, và vì sao</h1><p class="lead">Nhập tên miền. Công cụ đọc sitemap, mở từng trang như Google, rồi chỉ ra trang bị chặn index, lỗi on-page và việc cần làm. Kết nối Search Console để xem trạng thái index thật.</p><p>' . (registration_open() || (int) val('SELECT COUNT(*) FROM users') === 0 ? '<a class="btn" href="' . e(url('/register')) . '">Tạo tài khoản</a> <a class="btn quiet" href="' . e(url('/login')) . '">Đăng nhập</a>' : '<a class="btn" href="' . e(url('/login')) . '">Đăng nhập</a>') . '</p><div class="panel demo"><p class="paneltitle">Ví dụ: 120 URL của một website</p>' . coverage_bar($demo) . '</div></section>');
}

function page_auth(string $mode): void
{
    $reg  = $mode === 'register';
    $open = registration_open() || (int) val('SELECT COUNT(*) FROM users') === 0;
    if ($reg && !$open) {
        render('Tạo tài khoản', '<div class="panel auth"><h1>Chưa mở đăng ký</h1><p>Hệ thống hiện chỉ dùng nội bộ. Hãy liên hệ BacklinkAZ để được cấp tài khoản.</p><p><a class="btn quiet" href="' . e(url('/login')) . '">Đăng nhập</a></p></div>');
        return;
    }
    $h   = '<div class="panel auth"><h1>' . ($reg ? 'Tạo tài khoản' : 'Đăng nhập') . '</h1><form method="post" action="' . e(url('/' . $mode)) . '">' . csrf_field();
    if ($reg) {
        $h .= '<label>Tên<input name="name" maxlength="100" autocomplete="name"></label>';
    }
    $h .= '<label>Email<input type="email" name="email" required autocomplete="email"></label><label>Mật khẩu<input type="password" name="password" required' . ($reg ? ' minlength="10" autocomplete="new-password"' : ' autocomplete="current-password"') . '>' . ($reg ? '<span class="hint">Ít nhất 10 ký tự.</span>' : '') . '</label>';
    $h .= '<button class="btn wide">' . ($reg ? 'Tạo tài khoản' : 'Đăng nhập') . '</button></form><p class="muted">' . ($reg ? 'Đã có tài khoản? <a href="' . e(url('/login')) . '">Đăng nhập</a>' : ($open ? 'Chưa có tài khoản? <a href="' . e(url('/register')) . '">Tạo tài khoản</a>' : 'Hệ thống hiện không mở đăng ký mới.')) . '</p></div>';
    render($reg ? 'Tạo tài khoản' : 'Đăng nhập', $h);
}

/* ---------- websites ---------- */

/**
 * Website & audit: danh sách website và ô thêm website. ?go=indexing|keywords: người dùng mở Nạp index hoặc Kế hoạch từ khóa
 * từ menu, nên mỗi dòng dẫn thẳng tới mục đó của website (chỉ có một website thì chuyển luôn).
 */
function page_dashboard(): void
{
    $user  = require_login();
    $sites = rows('SELECT * FROM sites WHERE user_id = ? ORDER BY domain', [$user['id']]);
    $go    = in_array($_GET['go'] ?? '', ['indexing', 'keywords'], true) ? (string) $_GET['go'] : '';
    if ($go !== '' && count($sites) === 1) {
        redirect('/sites/' . $sites[0]['id'] . '/' . $go, $go === 'keywords' ? ['src' => 'planner'] : []);
    }
    $form  = '<form method="post" action="' . e(url('/sites/add')) . '" class="addsite" id="add">' . csrf_field() . '<input name="domain" placeholder="tenmien.com" required aria-label="Tên miền"' . (!empty($_GET['add']) ? ' autofocus' : '') . '><input name="label" placeholder="Ghi chú: tên khách, dự án" maxlength="100" aria-label="Ghi chú">' . (cfg('allow_private_hosts', false) ? '<label class="chk"><input type="checkbox" name="http" value="1"> http</label>' : '') . '<button class="btn">' . icon('plus') . 'Thêm website</button></form>';
    $h     = cron_note();
    if ($go !== '') {
        $h .= '<div class="flash warn" role="status">Chọn website để mở <b>' . ($go === 'indexing' ? 'Nạp index' : 'Kế hoạch từ khóa') . '</b>.</div>';
    }
    $h .= '<div class="panel">' . $form . '</div>';
    if (!$sites) {
        $h .= '<div class="panel empty"><h2>Chưa có website nào</h2><p>Nhập tên miền ở trên. Công cụ sẽ đọc sitemap và quét từng trang; một website vài trăm trang mất khoảng vài phút.</p></div>';
    } else {
        // Sắp xếp danh sách website
        $sorts = ['domain' => 'Tên miền A → Z', 'clicks' => 'Lượt nhấp 28 ngày nhiều nhất', 'score' => 'Điểm audit thấp nhất', 'score_hi' => 'Điểm audit cao nhất', 'high' => 'Nhiều lỗi mức cao nhất', 'urls' => 'Nhiều URL nhất', 'scan' => 'Quét gần đây nhất'];
        $sort  = isset($sorts[$_GET['sort'] ?? '']) ? (string) $_GET['sort'] : 'domain';
        $data  = [];
        foreach ($sites as $s) {
            $st     = site_stats((int) $s['id']);
            $high   = array_sum(array_map(fn($i) => (int) $i['severity'] === 3 ? (int) $i['c'] : 0, $st['issues']));
            $k      = $s['gsc_property'] !== '' ? gi_site_kpis((int) $s['id']) : null;
            $data[] = [$s, $st, $high, $k ? (int) $k['cur']['clicks'] : null];
        }
        usort($data, fn($a, $b) => match ($sort) {
            'clicks'   => [$b[3] ?? -1, $a[0]['domain']] <=> [$a[3] ?? -1, $b[0]['domain']],
            'score'    => [$a[1]['score'] ?? 101, $a[0]['domain']] <=> [$b[1]['score'] ?? 101, $b[0]['domain']],
            'score_hi' => [$b[1]['score'] ?? -1, $a[0]['domain']] <=> [$a[1]['score'] ?? -1, $b[0]['domain']],
            'high'     => [$b[2], $a[0]['domain']] <=> [$a[2], $b[0]['domain']],
            'urls'     => [(int) $b[1]['total'], $a[0]['domain']] <=> [(int) $a[1]['total'], $b[0]['domain']],
            'scan'     => [(string) $b[0]['last_crawl_at'], $a[0]['domain']] <=> [(string) $a[0]['last_crawl_at'], $b[0]['domain']],
            default    => strcmp($a[0]['domain'], $b[0]['domain']),
        });
        $opts = '';
        foreach ($sorts as $k => $label) {
            $opts .= '<option value="' . e(url('/sites', array_filter(['sort' => $k, 'go' => $go ?: null]))) . '"' . ($k === $sort ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        $h .= '<div class="toolbar gx-sitesort"><span class="hint">' . count($sites) . ' website</span><label class="dc-sort">Xếp theo <select data-dc-go aria-label="Sắp xếp website">' . $opts . '</select></label></div>';
        $h .= '<div class="sitelist">';
        foreach ($data as [$s, $st, $high, $clicks]) {
            $to   = url('/sites/' . $s['id'] . ($go !== '' ? '/' . $go : ''), $go === 'keywords' ? ['src' => 'planner'] : []);
            $h   .= '<a class="siterow" href="' . e($to) . '"><div class="sr-name"><b>' . e($s['domain']) . '</b><span>' . ($s['label'] !== '' ? e($s['label']) : 'Quét ' . fmt_date($s['last_crawl_at'])) . '</span></div><div class="sr-cov">' . coverage_bar($st, null, false) . '<span>' . ($st['busy'] ? 'Đang quét ' . $st['crawled'] . '/' . $st['total'] . ' URL' : $st['indexable'] . '/' . $st['total'] . ' URL index được') . '</span></div><div class="sr-num"><b>' . ($st['score'] === null ? '–' : $st['score']) . '</b><span>điểm audit</span></div><div class="sr-num' . ($high ? ' alert' : '') . '"><b>' . $high . (($nh = Scans::newHigh((int) $s['id'])) ? ' <i class="sr-new" title="Lỗi mức Cao mới ở lần quét gần nhất">+' . $nh['n'] . ' mới</i>' : '') . '</b><span>lỗi mức cao</span></div><div class="sr-num"><b>' . ($clicks !== null ? gx_n($clicks) : '–') . '</b><span>nhấp 28 ngày</span></div><div class="sr-gsc">' . ($s['gsc_property'] !== '' ? '<span class="chip ok">' . icon('check') . 'Search Console</span>' : '<span class="chip">Chưa nối Search Console</span>') . '</div></a>';
        }
        $h .= '</div>';
    }
    $tool = $go !== '' ? $go : 'sites';
    render($go === 'indexing' ? 'Nạp index' : ($go === 'keywords' ? 'Kế hoạch từ khóa' : 'Website & audit'), $h, ['nav' => $tool, 'tool' => $tool, 'js' => 'domains.js', 'crumbs' => $go !== '' ? [[$go === 'keywords' ? 'Từ khóa' : 'Website & audit', null]] : [],
        'sub' => '<p class="sub">' . count($sites) . ' website. Mỗi website được quét lại hằng tuần.</p>']);
}

function pager(int $total, int $page, string $base): string
{
    $pages = (int) ceil($total / 100);
    $sep   = str_contains($base, '?') ? '&' : '?';
    $h     = '<p class="pager"><span>' . $total . ' kết quả</span>';
    if ($pages > 1) {
        $h .= ($page > 1 ? '<a href="' . e($base . $sep . 'p=' . ($page - 1)) . '">Trang trước</a>' : '') . '<span>Trang ' . $page . '/' . $pages . '</span>' . ($page < $pages ? '<a href="' . e($base . $sep . 'p=' . ($page + 1)) . '">Trang sau</a>' : '');
    }
    return $h . '</p>';
}

function page_keywords(int $id): void
{
    $site = own_site($id);
    $src  = ($_GET['src'] ?? 'gsc') === 'planner' ? 'planner' : 'gsc';
    $h    = '<div class="toolbar"><div class="seg-control"><a href="' . e(url('/sites/' . $id . '/keywords')) . '"' . ($src === 'gsc' ? ' class="on"' : '') . '>Đang có trên Google</a><a href="' . e(url('/sites/' . $id . '/keywords', ['src' => 'planner'])) . '"' . ($src === 'planner' ? ' class="on"' : '') . '>Kế hoạch từ khóa</a></div></div>';
    if ($src === 'gsc') {
        // Sắp xếp và chia trang phía máy chủ (tối đa 50.000 cặp từ khóa × trang)
        $sorts = ['kw' => ['keyword', 'asc'], 'page' => ['page', 'asc'], 'impr' => ['impressions', 'desc'], 'clicks' => ['clicks', 'desc'], 'ctr' => ['ctr', 'desc'], 'pos' => ['COALESCE(position, 999)', 'asc']];
        $sort  = isset($sorts[$_GET['sort'] ?? '']) ? (string) $_GET['sort'] : 'impr';
        $dir   = gx_dir($sorts[$sort][1]);
        $q     = trim((string) ($_GET['q'] ?? ''));
        $w     = "site_id = ? AND source = 'gsc'" . ($q !== '' ? ' AND (keyword LIKE ? OR page LIKE ?)' : '');
        $par   = $q !== '' ? [$id, '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'] : [$id];
        $page  = max(1, (int) ($_GET['p'] ?? 1));
        $total = (int) val("SELECT COUNT(*) FROM keywords WHERE $w", $par);
        $list  = rows("SELECT * FROM keywords WHERE $w ORDER BY " . $sorts[$sort][0] . ' ' . strtoupper($dir) . ', id LIMIT 100 OFFSET ' . (($page - 1) * 100), $par);
        if ($list || $q !== '') {
            $base = array_filter(['q' => $q]);
            $sh   = fn(string $k, string $l, string $cls = 'num') => gx_sort_th('/sites/' . $id . '/keywords', $base, $k, $l, $sort, $dir, $sorts[$k][1], $cls);
            $h   .= '<form method="get" class="search gx-kwsearch"><input type="search" name="q" value="' . e($q) . '" placeholder="Tìm từ khóa hoặc URL" aria-label="Tìm từ khóa"><input type="hidden" name="sort" value="' . e($sort) . '"><input type="hidden" name="dir" value="' . e($dir) . '"></form>';
            $h   .= '<section class="panel flush"><table class="gi-table"><thead><tr>' . $sh('kw', 'Từ khóa, 28 ngày gần nhất', '') . $sh('page', 'Trang', '') . $sh('impr', 'Hiển thị') . $sh('clicks', 'Nhấp') . $sh('ctr', 'CTR') . $sh('pos', 'Vị trí TB') . '</tr></thead><tbody>';
            foreach ($list as $k) {
                $h .= '<tr><td>' . e($k['keyword']) . '</td><td class="muted">' . e(short((string) parse_url((string) $k['page'], PHP_URL_PATH), 50)) . '</td><td class="num">' . gx_n((int) $k['impressions']) . '</td><td class="num">' . gx_n((int) $k['clicks']) . '</td><td class="num">' . gx_pct((float) $k['ctr']) . '</td><td class="num">' . gx_pos($k['position'] === null ? null : (float) $k['position']) . '</td></tr>';
            }
            if (!$list) {
                $h .= '<tr><td colspan="6" class="muted">Không có từ khóa nào khớp.</td></tr>';
            }
            $h .= '</tbody></table></section>' . pager($total, $page, url('/sites/' . $id . '/keywords', array_filter(['q' => $q, 'sort' => $sort, 'dir' => $dir])));
        } else {
            $h .= '<section class="panel empty"><h2>' . ($site['gsc_property'] === '' ? 'Cần kết nối Search Console' : 'Chưa có dữ liệu') . '</h2><p>' . ($site['gsc_property'] === '' ? 'Danh sách từ khóa website đang hiển thị, kèm vị trí và lượt nhấp, lấy từ Google Search Console.' : 'Dữ liệu sẽ có sau lượt lấy tiếp theo từ Search Console.') . '</p>' . ($site['gsc_property'] === '' ? '<p><a class="btn" href="' . e(url('/google')) . '">' . icon('google') . 'Kết nối Search Console</a></p>' : '') . '</section>';
        }
    } else {
        $list = rows("SELECT * FROM keywords WHERE site_id = ? AND source = 'planner' ORDER BY (page = '') DESC, volume DESC LIMIT 1000", [$id]);
        $gap  = count(array_filter($list, fn($k) => $k['page'] === ''));
        $h   .= '<section class="panel"><h2>Nhập file từ Google Ads Keyword Planner</h2><form method="post" enctype="multipart/form-data" action="' . e(url('/sites/' . $id . '/keywords')) . '" class="uploadrow">' . csrf_field() . '<input type="file" name="file" accept=".csv,.tsv,.txt" required aria-label="File từ khóa"><button class="btn">Nhập file</button></form><p class="hint">File cần cột Keyword và Avg. monthly searches. Mỗi từ khóa được đối chiếu với title và H1 của các trang index được để tìm từ khóa chưa có trang.</p></section>';
        if ($list) {
            $h .= '<section class="panel flush"><div class="panelhead pad"><h2>' . count($list) . ' từ khóa, ' . $gap . ' chưa có trang</h2></div><table data-sort-table><thead><tr><th>Từ khóa</th><th class="num">Lượt tìm/tháng</th><th>Trang đang phủ</th></tr></thead><tbody>';
            foreach ($list as $k) {
                $h .= '<tr><td>' . e($k['keyword']) . '</td><td class="num">' . ($k['volume'] === null ? '–' : number_format((int) $k['volume'], 0, ',', '.')) . '</td><td>' . ($k['page'] === '' ? '<span class="st bad">Chưa có trang</span>' : e(short((string) parse_url($k['page'], PHP_URL_PATH), 60))) . '</td></tr>';
            }
            $h .= '</tbody></table></section>';
        }
    }
    site_frame($site, '/keywords', $h);
}

/* ---------- Search Console and settings ---------- */

/** Connecting Search Console is three steps in a fixed order, so the screen shows them as a sequence. */
/**
 * Nút kết nối Search Console cho một website (v0.30.1): mở cửa sổ đăng nhập Google nhỏ, luôn hiện bảng chọn tài khoản
 * (mỗi website có thể nằm ở một email khác); xong thì tool tự chọn property của website và trang gốc tải lại.
 * $ret: trang quay lại khi trình duyệt chặn cửa sổ nhỏ.
 */
function gsc_connect_button(array $site, string $ret, string $label = '', string $cls = 'btn quiet'): string
{
    if (!Gsc::enabled()) {
        return '';
    }
    $href = url('/google/connect', ['for' => (int) $site['id'], 'ret' => $ret]);
    return '<a class="' . e($cls) . '" href="' . e($href) . '" data-gpopup>' . ($cls === 'textbtn' ? '' : icon('link')) . e($label !== '' ? $label : 'Kết nối Google cho ' . $site['domain']) . '</a>';
}

function page_google(): void
{
    $user  = require_login();
    $on    = Gsc::enabled();
    $accs  = rows('SELECT id, email, created_at FROM google_accounts WHERE user_id = ?', [$user['id']]);
    $sites = rows('SELECT * FROM sites WHERE user_id = ? ORDER BY domain', [$user['id']]);
    $step  = fn(int $n, bool $done, string $title, string $body): string => '<li class="step' . ($done ? ' done' : '') . '"><span class="n">' . ($done ? icon('check') : $n) . '</span><div><h2>' . $title . '</h2>' . $body . '</div></li>';

    $b1 = $on ? '<p class="hint">Hệ thống đã có khoá kết nối Google.</p>' : ($user['is_admin']
        ? '<p>Công cụ cần một khoá OAuth từ Google Cloud để xin quyền đọc Search Console. Việc này làm một lần cho cả hệ thống.</p><p><a class="btn" href="' . e(url('/settings')) . '">Nhập khoá Google</a></p>'
        : '<p>Quản trị viên của hệ thống chưa bật kết nối Google. Các chức năng quét, kiểm tra khả năng index và audit vẫn dùng được.</p>');

    $b2 = '';
    foreach ($accs as $a) {
        $used = array_filter($sites, fn($s) => (int) $s['google_account_id'] === (int) $a['id']);
        $b2  .= '<div class="gacc"><span class="chip ok">' . icon('check') . e($a['email']) . '</span><span class="hint">' . ($used ? 'Đang dùng cho ' . count($used) . ' website' : 'Chưa gắn website nào') . ' · kết nối ' . e(lc_dt($a['created_at'], 'd/m/Y')) . '</span>'
            . '<form method="post" action="' . e(url('/google/' . $a['id'] . '/disconnect')) . '" data-confirm="Ngắt kết nối ' . e($a['email']) . '?' . ($used ? ' ' . count($used) . ' website đang dùng tài khoản này sẽ bị gỡ Search Console.' : '') . ' Dữ liệu đã lấy về vẫn giữ.">' . csrf_field() . '<button class="textbtn danger">Ngắt kết nối</button></form></div>';
    }
    $b2 .= $on ? '<p>' . ($accs ? 'Thêm tài khoản khác nếu website nằm ở tài khoản Google khác.' : 'Đăng nhập bằng tài khoản Google có quyền xem Search Console của website. Công cụ chỉ xin quyền đọc.') . '</p><p><a class="btn' . ($accs ? ' quiet' : '') . '" href="' . e(url('/google/connect')) . '">' . icon('link') . 'Kết nối tài khoản Google</a></p><p class="hint">Mỗi website nằm ở một email Google khác: không cần kết nối ở đây, bấm “Đăng nhập email quản lý website này” ở từng website trong bước 3. Cửa sổ đăng nhập Google hiện danh sách tài khoản đang đăng nhập trong Chrome để chọn, tool tự chọn property của đúng website đó.</p><p class="hint">Website của khách: chủ site thêm email Google của bạn làm người dùng “Restricted” trong Search Console, không cần xác minh lại.</p>' : '<p class="muted">Làm được sau khi xong bước 1.</p>';

    $b3 = '';
    if (!$accs && $on && $sites) {
        $b3 = '<table class="proptable"><tbody>';
        foreach ($sites as $s) {
            $b3 .= '<tr><td><b>' . e($s['domain']) . '</b></td><td>' . gsc_connect_button($s, '/google', 'Đăng nhập email quản lý website này', 'btn quiet gsc-one') . '</td><td></td></tr>';
        }
        $b3 .= '</tbody></table>';
    } elseif (!$accs) {
        $b3 = '<p class="muted">Làm được sau khi xong bước 2.</p>';
    } elseif (!$sites) {
        $b3 = '<p class="muted">Bạn chưa thêm website nào. <a href="' . e(url('/sites')) . '">Thêm website</a></p>';
    } else {
        $props = [];
        foreach ($accs as $a) {
            // Asking Google takes about half a second per account, so the list is kept for five minutes.
            $props[(int) $a['id']] = cache_get('pr:' . $a['id'], 300) ?? Gsc::properties((int) $a['id']);
            cache_set('pr:' . $a['id'], $props[(int) $a['id']] ?: null);
        }
        $b3 .= '<table class="proptable"><tbody>';
        foreach ($sites as $s) {
            $opts = '';
            foreach ($accs as $a) {
                $match = Gsc::matchProperty($props[(int) $a['id']], $s['domain']);
                foreach (array_unique(array_filter([$match, $s['gsc_property']])) as $p) {
                    if (isset($props[(int) $a['id']][$p])) {
                        $opts .= '<option value="' . e($a['id'] . '|' . $p) . '"' . ($s['gsc_property'] === $p && (int) $s['google_account_id'] === (int) $a['id'] ? ' selected' : '') . '>' . e($p . ' (' . $a['email'] . ')') . '</option>';
                    }
                }
            }
            $b3 .= '<tr><td><b>' . e($s['domain']) . '</b>' . ($s['gsc_property'] !== '' && ($s['gsc_email'] ?? '') !== '' ? '<small class="cellnote">' . e($s['gsc_email']) . '</small>' : '') . '</td><td>' . ($opts === '' ? '<span class="muted">Các tài khoản Google đã kết nối chưa có quyền xem website này.</span> ' . gsc_connect_button($s, '/google', 'Đăng nhập email quản lý website này', 'btn quiet gsc-one') : '<form method="post" action="' . e(url('/sites/' . $s['id'] . '/gsc')) . '" class="propform">' . csrf_field() . '<input type="hidden" name="back" value="google"><select name="pick" aria-label="Property cho ' . e($s['domain']) . '"><option value="">Không kết nối</option>' . $opts . '</select><button class="btn quiet">Lưu</button></form>') . '</td><td class="nowrap">' . ($s['gsc_property'] !== '' ? '<span class="chip ok">' . icon('check') . 'Đã nối</span>'
                . '<form method="post" action="' . e(url('/sites/' . $s['id'] . '/gsc')) . '" class="inline" data-confirm="Gỡ Search Console khỏi ' . e($s['domain']) . '? Dữ liệu đã lấy về vẫn giữ.">' . csrf_field() . '<input type="hidden" name="back" value="google"><input type="hidden" name="pick" value=""><button class="textbtn danger">Gỡ</button></form>' : '') . ($opts !== '' ? '<small class="cellnote">' . gsc_connect_button($s, '/google', 'Dùng email khác', 'textbtn') . '</small>' : '') . '</td></tr>';
        }
        $b3 .= '</tbody></table>';
    }
    $linked = (bool) array_filter($sites, fn($s) => $s['gsc_property'] !== '');
    $h      = '<ol class="steps">' . $step(1, $on, 'Bật kết nối Google cho hệ thống', $b1) . $step(2, (bool) $accs, 'Kết nối tài khoản Google của bạn', $b2) . $step(3, $linked, 'Nối Search Console cho từng website', $b3) . '</ol>';
    $h     .= '<section class="panel"><h2>Kết nối xong thì có thêm gì</h2><ul class="plain"><li>Trạng thái index thật của từng URL do Google trả lời, tối đa 2.000 URL mỗi ngày cho mỗi website.</li><li>Từ khóa website đang hiển thị trong 28 ngày: lượt hiển thị, lượt nhấp, vị trí trung bình.</li><li>Hai mục này tự xuất hiện trong báo cáo gửi khách.</li></ul></section>';
    render('Search Console', $h, ['nav' => 'gsc', 'tool' => 'gsc', 'crumbs' => [['Website & audit', '/tools']], 'sub' => '<p class="sub">Ba bước, làm theo thứ tự. Quyền truy cập chỉ đọc.</p>']);
}

function page_settings(): void
{
    $user = require_login();
    if (!$user['is_admin']) {
        render('Cài đặt', '<section class="panel empty"><h2>Chỉ quản trị viên xem được trang này</h2></section>', ['nav' => 'settings']);
        return;
    }
    $hasSecret = google_client_secret() !== '';
    $h         = cron_note() . '<form method="post" action="' . e(url('/settings')) . '">' . csrf_field() . '<section class="panel"><h2>Kết nối Google</h2><p>Tạo khoá trong Google Cloud Console theo các bước sau, rồi dán vào hai ô bên dưới.</p><ol class="howto"><li>Tạo một dự án, vào “APIs &amp; Services → Library”, bật <b>Google Search Console API</b>.</li><li>Vào “Google Auth Platform → Branding”, bấm Get started: điền tên ứng dụng, email, chọn External.</li><li>Ở “Data Access”, thêm quyền <code>https://www.googleapis.com/auth/webmasters.readonly</code>. Nếu muốn gửi sitemap từ công cụ, thêm cả <code>https://www.googleapis.com/auth/webmasters</code>. Để đọc Google Analytics 4, thêm <code>https://www.googleapis.com/auth/analytics.readonly</code> và bật <b>Google Analytics Admin API</b>, <b>Google Analytics Data API</b> ở Library.</li><li>Ở “Audience”, bấm <b>Publish app</b> để chuyển sang In production; nếu để Testing, quyền truy cập hết hạn sau 7 ngày.</li><li>Ở “Clients”, tạo client loại <b>Web application</b>, dán địa chỉ dưới đây vào “Authorized redirect URIs”. Client secret chỉ hiện một lần lúc tạo.</li></ol>';
    $h        .= '<label>Authorized redirect URI<div class="copyrow"><input readonly id="redir" value="' . e(Gsc::redirectUri()) . '"><button type="button" class="btn quiet" data-copy="redir">Chép</button></div></label>';
    $h        .= '<label>Client ID<input name="google_client_id" value="' . e(setting('google_client_id')) . '" placeholder="…apps.googleusercontent.com" autocomplete="off" spellcheck="false"></label>';
    $h        .= '<label>Client secret<input type="password" name="google_client_secret" placeholder="' . ($hasSecret ? 'Đã lưu. Để trống nếu không đổi' : 'Dán client secret') . '" autocomplete="new-password"><span class="hint">Được mã hoá khi lưu và không hiển thị lại.</span></label>';
    $h        .= ($hasSecret ? '<label class="chk"><input type="checkbox" name="clear_secret" value="1"> Xoá client secret đã lưu</label>' : '') . '<p><span class="chip' . (Gsc::enabled() ? ' ok">' . icon('check') . 'Kết nối Google đang bật' : '">Kết nối Google chưa bật') . '</span></p></section>';
    $h        .= '<section class="panel"><h2>Trợ lý AI (Dự án SEO)</h2><p>Claude viết nhận xét giai đoạn, gợi ý việc nên làm, lập dàn ý bài từ số liệu của dự án.</p><p><a class="btn quiet" href="' . e(url('/settings/ai')) . '">Mở Cài đặt AI</a> <span class="chip' . (ai_enabled() ? ' ok">' . icon('check') . 'Đã có API key' : '">Chưa có API key') . '</span></p></section>';
    $h        .= '<section class="panel"><h2>Cảnh báo Telegram (Dự án SEO)</h2><p>Bot riêng của công cụ gửi bản tóm tắt mỗi sáng: việc quá hạn, từ khóa tụt hạng, bài chưa index, backlink hỏng, lượt nhấp giảm, bài mới của đối thủ.</p><p><a class="btn quiet" href="' . e(url('/settings/telegram')) . '">Mở Cài đặt Telegram</a> <span class="chip' . (tg_enabled() ? ' ok">' . icon('check') . 'Đã có bot' : '">Chưa có bot') . '</span></p></section>';
    $h        .= '<section class="panel"><h2>Phân tích tên miền (SE Ranking)</h2><p>API key của SE Ranking và mức dùng credit nằm ở trang riêng.</p><p><a class="btn quiet" href="' . e(url('/settings/seranking')) . '">' . icon('domainmetrics') . 'Mở Cài đặt SE Ranking</a> <span class="chip' . (sr_enabled() ? ' ok">' . icon('check') . 'Đã có API key' : '">Chưa có API key') . '</span></p></section>';
    $h        .= '<section class="panel"><h2>Check link &amp; index</h2><p>API key Serper, cách check và ai được dùng chức năng này nằm ở trang riêng.</p><p><a class="btn quiet" href="' . e(url('/settings/serper')) . '">' . icon('indexcheck') . 'Mở Cài đặt Serper</a></p></section><section class="panel"><h2>Dữ liệu ref domain (Common Crawl)</h2><p>Tải dữ liệu mở của Common Crawl về máy chủ để tính ref domain và điểm uy tín miễn phí; xem dung lượng, cập nhật bản mới hoặc xóa.</p><p><a class="btn quiet" href="' . e(url('/settings/refdomains')) . '">' . svg_icon('refdomain', 18) . 'Mở Cài đặt dữ liệu ref domain</a></p></section><section class="panel"><h2>PageSpeed Insights (tốc độ, Core Web Vitals)</h2><p>Google đo tốc độ trên máy chủ của Google; công cụ chỉ gửi yêu cầu. Cần một API key miễn phí:</p><ol class="howto"><li>Trong cùng dự án Google Cloud ở trên, vào “APIs &amp; Services → Library”, bật <b>PageSpeed Insights API</b>.</li><li>Vào “APIs &amp; Services → Credentials”, bấm <b>Create credentials → API key</b>. Nên bấm “Restrict key”, chọn chỉ dùng cho PageSpeed Insights API.</li><li>Dán key vào ô dưới đây. Giới hạn miễn phí của Google: 25.000 lượt đo mỗi ngày.</li></ol>'
        . '<label>API key<input type="password" name="psi_key" placeholder="' . (ps_enabled() ? 'Đã lưu. Để trống nếu không đổi' : 'Dán API key (AIza…)') . '" autocomplete="new-password"><span class="hint">Được mã hoá khi lưu và không hiển thị lại.</span></label>'
        . (ps_enabled() ? '<label class="chk"><input type="checkbox" name="clear_psi" value="1"> Xoá API key đã lưu (tắt đo tốc độ)</label>' : '')
        . '<div class="lc-grid"><label>Số trang đo mỗi website<input type="number" name="psi_pages" min="5" max="200" value="' . ps_pages() . '"><span class="hint">Các trang nhiều lượt nhấp nhất. Mỗi trang 10–40 giây.</span></label><label>Đo lại sau (ngày)<input type="number" name="psi_days" min="1" max="60" value="' . ps_days() . '"></label></div>'
        . '<p><span class="chip' . (ps_enabled() ? ' ok">' . icon('check') . 'Đo tốc độ đang bật' : '">Đo tốc độ chưa bật') . '</span></p></section>' . settings_spell_panel() . settings_render_panel() . '<section class="panel"><h2>Tài khoản</h2><label class="chk"><input type="checkbox" name="allow_register" value="1"' . (registration_open() ? ' checked' : '') . '> Cho phép người mới tự tạo tài khoản</label><p class="hint">Hiện có ' . (int) val('SELECT COUNT(*) FROM users') . ' tài khoản và ' . (int) val('SELECT COUNT(*) FROM sites') . ' website. Tắt mục này nếu chỉ dùng nội bộ.</p></section><p><button class="btn">Lưu cài đặt</button></p></form>';
    render('Cài đặt', $h, ['nav' => 'settings']);
}

/** v0.26.0: máy chủ có Chrome để dựng trang (render JavaScript) hay chưa, theo ghi nhận của cron dòng lệnh. */
function settings_render_panel(): string
{
    $s    = Render::state();
    $on   = (int) val('SELECT COUNT(*) FROM sites WHERE render_max > 0');
    $sum  = (int) val('SELECT COALESCE(SUM(render_max), 0) FROM sites WHERE render_max > 0');
    $chip = !empty($s['ok'])
        ? '<span class="chip ok">' . icon('check') . 'Chrome ' . (int) $s['ver'] . ' sẵn sàng</span>'
        : '<span class="chip">Chưa dựng trang được' . (($s['why'] ?? '') !== '' ? ': ' . e((string) $s['why']) : ($s ? '' : ': cron chưa kiểm tra máy chủ')) . '</span>';
    $root = e(APP_ROOT);
    return '<section class="panel" id="render"><h2>Dựng trang bằng Chrome (render JavaScript)</h2><p>Audit có thể mở từng trang bằng Chrome không giao diện ngay trên máy chủ, rồi so HTML gốc với trang sau khi JavaScript chạy. Mặc định tắt; bật cho từng website ở Tổng quan → Phạm vi quét.</p><p>' . $chip . '</p>'
        . '<ul class="plain"><li>Đang bật cho ' . $on . ' website, tổng cộng tối đa ' . lc_n($sum) . ' trang mỗi lượt quét của các website đó.</li><li>Chỉ cron (dòng lệnh) mở Chrome; mỗi lúc một trình duyệt, một tab; không tải ảnh, video, font, khung nhúng.</li><li>Trong lúc dựng, Chrome dùng khoảng 300–500 MB RAM và một nhân CPU; xong lượt thì tắt hẳn. Công cụ không mở Chrome khi RAM trống dưới ' . (int) cfg('render_min_free_mb', RENDER_MIN_FREE) . ' MB hoặc máy chủ đang tải nặng; chờ quá 10 phút thì bỏ phần dựng trang của lần quét đó.</li>' . (!empty($s['ok']) ? '<li>Phiên bản ' . e((string) $s['ver']) . (($s['user'] ?? '') !== '' ? ', chạy dưới tài khoản không có quyền quản trị <code>' . e((string) $s['user']) . '</code>' : '') . '.</li>' : '') . (!empty($s['at']) ? '<li>Cron kiểm tra máy chủ lần cuối: ' . fmt_date(gmdate('Y-m-d H:i:s', (int) $s['at'])) . '.</li>' : '') . '</ul>'
        . (empty($s['ok']) ? '<p class="hint">Cài Chrome (chạy trên VPS của công cụ, cần quyền root; khoảng 400 MB ổ đĩa, không chạy nền):<br><code>wget -O /tmp/chrome.deb https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb &amp;&amp; apt install -y /tmp/chrome.deb &amp;&amp; rm /tmp/chrome.deb</code><br>Rồi kiểm tra: <code>php ' . $root . '/bin/render-check.php</code>. Lệnh này in ra phiên bản Chrome, thời gian và bộ nhớ dùng để dựng thử một trang.</p>' : '<p class="hint">Kiểm tra lại bất kỳ lúc nào trên VPS của công cụ: <code>php ' . $root . '/bin/render-check.php https://ten-mien/</code></p>')
        . '</section>';
}

/** v0.24.0: từ điển chính tả đang có trên máy chủ và danh sách từ bỏ qua. */
function settings_spell_panel(): string
{
    $have  = Spell::available();
    $names = ['en' => 'Tiếng Anh', 'es' => 'Tiếng Tây Ban Nha'];
    $list  = '';
    foreach ($names as $k => $n) {
        $list .= '<li>' . $n . ': ' . (isset($have[$k]) ? '<span class="chip ok">' . icon('check') . e(implode(', ', $have[$k])) . '</span>' : '<span class="chip">Chưa có từ điển</span>') . '</li>';
    }
    return '<section class="panel"><h2>Kiểm tra chính tả</h2><p>Audit kiểm tra chính tả title, meta description và H1 theo ngôn ngữ của trang, bằng từ điển Hunspell có sẵn trên máy chủ. Không kiểm tra tiếng Việt.</p><ul class="plain">' . $list . '</ul>'
        . (count($have) < 2 || count($have['en'] ?? []) < 2 ? '<p class="hint">Cài thêm từ điển (chạy trên VPS của công cụ, cần quyền root): <code>apt install -y hunspell-en-us hunspell-en-gb hunspell-es</code>. Chỉ là file từ điển, không chạy nền, khoảng 10 MB.</p>' : '')
        . (count($have) < 2 && ($bl = Spell::blocked()) ? '<p class="hint">PHP của website đang bật <b>open_basedir</b> nên không đọc được ' . e(implode(', ', $bl)) . '. Sau khi cài, chép từ điển vào thư mục của công cụ (chạy trên VPS của công cụ, quyền root):<br><code>mkdir -p ' . e(Spell::ownDir()) . ' &amp;&amp; cp -L /usr/share/hunspell/*.aff /usr/share/hunspell/*.dic ' . e(Spell::ownDir()) . '/ &amp;&amp; chown -R www:www ' . e(Spell::ownDir()) . '</code></p>' : '')
        . '<label>Từ bỏ qua<textarea name="spell_ignore" rows="4" placeholder="Mỗi dòng một từ: tên thương hiệu, thuật ngữ…" spellcheck="false">' . e(implode("\n", spell_ignore())) . '</textarea><span class="hint">Dùng chung cho mọi website. Từ xuất hiện ở từ 2 trang trở lên của một website (tên sàn, thương hiệu) đã được bỏ qua tự động.</span></label></section>';
}

/* ---------- audit criteria ---------- */

/**
 * Every check the audit runs, written out so the owner and clients can judge whether it is right:
 * exactly when the tool reports it, what the cited source says, how severe it is and what it cannot see.
 */
function page_criteria(): void
{
    $cat    = Checks::catalog();
    $user   = current_user();
    $google = count(array_filter($cat, fn($c) => $c[1] === 'google'));
    $sevTxt = [3 => 'Cao', 2 => 'Trung bình', 1 => 'Thấp'];

    $h  = '<section class="panel critintro"><div class="critfacts"><div><b>' . count($cat) . '</b><span>mục kiểm tra</span></div><div><b>' . $google . '</b><span>theo tài liệu Google</span></div><div><b>' . (count($cat) - $google) . '</b><span>theo thực hành ngành</span></div></div>';
    $h .= '<div class="critread"><h2>Cách đọc</h2><ul class="plain"><li><b>Theo tài liệu Google</b>: quy tắc có trong tài liệu chính thức của Google Search Central. <b>Thực hành ngành</b>: quy ước phổ biến của người làm SEO hoặc của công cụ; Google không xác nhận, nên chỉ để tham khảo.</li><li><b>Mức độ</b>: Cao là trang không thể lên Google hoặc gửi tín hiệu mâu thuẫn; Trung bình là Google khuyến nghị sửa; Thấp là nên xem lại. Một số mục hạ mức khi URL không có trong sitemap, vì khi đó việc chặn index thường là cố ý.</li><li><b>Điểm audit</b> = số URL đã quét không có lỗi mức Cao hoặc Trung bình, chia cho tổng số URL đã quét, nhân 100. Lỗi mức Thấp không làm giảm điểm. Lỗi được đánh dấu <b>Không xử lý</b> (phải ghi lý do) cũng không tính, và hiện ở mục riêng trong báo cáo.</li><li><b>Trạng thái xử lý</b>: mỗi lỗi có thể đặt Đang xử lý, Đã xử lý hoặc Không xử lý. Lỗi “Đã xử lý” được kiểm tra lại ở lần quét sau: hết thì biến mất, còn thì báo “Vẫn còn sau khi quét lại”.</li><li><b>Khả năng index</b> được xét theo thứ tự: robots.txt chặn, không tải được, mã 4xx/5xx, chuyển hướng, không phải HTML, noindex, canonical trỏ sang trang khác. Gặp điều kiện đầu tiên thì dừng. Đây là “đủ điều kiện index”, còn trang đã thật sự được index hay chưa thì chỉ Search Console trả lời.</li></ul><p class="hint">Nguồn được đối chiếu ngày 23/11/2026 (các mục thêm ở v0.17.0: ngày 11/12/2026). Phần “Nguồn nói gì” là diễn giải tiếng Việt; bấm “Đọc nguồn” để xem bản gốc.</p></div></section>';

    $h .= '<nav class="critnav" aria-label="Nhóm tiêu chí">';
    foreach (Checks::groups() as $key => $label) {
        $n  = count(array_filter($cat, fn($c) => ($c['group'] ?? '') === $key));
        $h .= '<a href="#g-' . $key . '">' . e($label) . ' <span>' . $n . '</span></a>';
    }
    $h .= '</nav>';

    foreach (Checks::groups() as $key => $label) {
        $h .= '<section class="critgroup" id="g-' . $key . '"><h2>' . e($label) . '</h2>';
        foreach ($cat as $code => $c) {
            if (($c['group'] ?? '') !== $key) {
                continue;
            }
            $h .= '<article class="crit s' . $c[0] . '" id="' . e($code) . '"><header><h3>' . e($c[2]) . '</h3><div class="crittags">' . sev_badge($c[0]) . '<span class="srcpill ' . $c[1] . '">' . ($c[1] === 'google' ? 'Theo tài liệu Google' : 'Thực hành ngành') . '</span></div></header><dl>';
            $h .= '<dt>Công cụ báo khi</dt><dd>' . e($c['rule'] ?? '') . '</dd>';
            $h .= '<dt>Nguồn nói gì</dt><dd>' . e($c['says'] ?? '') . (!empty($c['url']) ? ' <a href="' . e($c['url']) . '" target="_blank" rel="noopener noreferrer">Đọc nguồn</a>' : '') . '</dd>';
            $h .= '<dt>Cách xử lý</dt><dd>' . e($c[3]) . '</dd>';
            if (!empty($c['limit'])) {
                $h .= '<dt>Công cụ chưa thấy được</dt><dd class="muted">' . e($c['limit']) . '</dd>';
            }
            $h .= '<dt>Mã</dt><dd><code>' . e($code) . '</code>, mức mặc định ' . $sevTxt[$c[0]] . '</dd></dl></article>';
        }
        $h .= '</section>';
    }
    $h .= '<section class="panel"><h2>Công cụ chưa kiểm tra</h2><ul class="plain"><li>Core Web Vitals chỉ đo ở các trang nhiều lượt nhấp nhất (qua PageSpeed Insights); các trang còn lại xem báo cáo Core Web Vitals trong Search Console.</li><li>Nội dung do JavaScript tạo: chỉ được xét khi website bật “Dựng trang bằng Chrome”, và chỉ ở các trang được dựng. Các mục kiểm tra khác vẫn tính theo HTML máy chủ trả về. Độ tương phản màu chưa được kiểm tra.</li><li>Chất lượng và độ hữu ích của nội dung, E-E-A-T: cần người đọc đánh giá.</li><li>Trang Google đã thật sự index: cần kết nối Search Console.</li></ul></section>';

    $sub = '<p class="sub">Công cụ kiểm tra những gì, theo quy tắc nào, và quy tắc đó lấy từ đâu.</p>';
    render('Tiêu chí audit', $h, $user ? ['nav' => 'criteria', 'sub' => $sub] : ['public' => true]);
}

/* ---------- Nhật ký phiên bản ---------- */

/** Markdown đơn giản của CHANGELOG.md: tiêu đề ##, gạch đầu dòng, **đậm**, `mã`. */
function md_inline(string $t): string
{
    $t = e($t);
    $t = preg_replace('/\*\*(.+?)\*\*/', '<b>$1</b>', $t);
    return preg_replace('/`([^`]+)`/', '<code>$1</code>', $t);
}

function page_changelog(): void
{
    require_login();
    $file = APP_ROOT . '/CHANGELOG.md';
    $md   = is_file($file) ? (string) file_get_contents($file) : '';
    $h    = '<p class="hint">Phiên bản đang chạy: <b>' . e(APP_VERSION) . '</b>. Mỗi phiên bản được lưu thành một commit có tag trên GitHub.</p>';
    if ($md === '') {
        $h .= '<section class="panel empty"><h2>Chưa có file CHANGELOG.md</h2><p>File nằm ở thư mục gốc của tool, có từ gói cập nhật 0.8.2.</p></section>';
    } else {
        $open = false;
        foreach (preg_split('/\R/', $md) as $line) {
            if (preg_match('/^##\s+(.+)$/', $line, $m)) {
                $h   .= ($open ? '</ul></section>' : '') . '<section class="panel changelog' . (str_starts_with($m[1], 'v' . APP_VERSION . ' ') ? ' current' : '') . '"><h2>' . md_inline($m[1]) . (str_starts_with($m[1], 'v' . APP_VERSION . ' ') ? ' <span class="chip ok">Đang chạy</span>' : '') . '</h2><ul>';
                $open = true;
            } elseif ($open && preg_match('/^-\s+(.+)$/', $line, $m)) {
                $h .= '<li>' . md_inline($m[1]) . '</li>';
            }
        }
        $h .= $open ? '</ul></section>' : '';
    }
    render('Nhật ký phiên bản', $h, ['nav' => 'changelog', 'sub' => '<p class="sub">Các thay đổi của BacklinkAZ SEO Tool qua từng phiên bản, mới nhất ở trên.</p>']);
}
