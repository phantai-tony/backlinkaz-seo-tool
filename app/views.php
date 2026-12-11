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
        'refresh'  => '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 5v6h-6"/>',
        'link'     => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'criteria' => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6l1 1 2-2M4 12l1 1 2-2M4 18l1 1 2-2"/>',
        'indexcheck' => '<circle cx="10.5" cy="10.5" r="6"/><path d="M15 15l5 5"/><path d="M8 10.5l1.8 1.8 3.2-3.4"/>',
        'linkcheck' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/**
 * Page frame. Signed-in pages get the app shell: grouped tool menu (from app/catalog.php), top bar with search,
 * "Tạo mới", language switch and account menu. Sign-in pages and client reports get a plain frame.
 * $opts: public (bool); nav (menu key: home, tools, sites, indexing, gsc, indexcheck, linkcheck, keywords, reports, settings,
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
        echo '<body class="app"><a class="skip" href="#main">Tới nội dung</a><div class="shell">' . app_sidebar($user, $nav) . '<div class="appmain">' . app_topbar($user);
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

/** Menu bên trái: Tổng quan, Tất cả công cụ, rồi từng nhóm công cụ của danh mục; công cụ chưa ra mắt dẫn tới thẻ của nó ở trang Tất cả công cụ. */
function app_sidebar(array $user, string $nav): string
{
    $link = function (string $key, string $label, string $path, string $extra = '', bool $soon = false) use ($nav): string {
        $on = $key === $nav;
        return '<a href="' . e(url($path)) . '" class="' . ($on ? 'on' : '') . ($soon ? ' soon' : '') . '"' . ($on ? ' aria-current="page"' : '') . '>' . svg_icon($key) . '<span>' . e($label) . '</span>' . $extra . '</a>';
    };
    $h = '<aside class="side" id="side"><a class="brand" href="' . e(url('/')) . '">' . brand_mark() . '<span>BacklinkAZ<small>SEO Tool</small></span></a><nav class="mainnav" aria-label="Menu chính">';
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
function app_topbar(array $user): string
{
    $q   = (string) ($_GET['q'] ?? '');
    $new = '<a href="' . e(url('/sites', ['add' => 1])) . '#add">' . svg_icon('sites') . 'Thêm website để audit</a>';
    if (lc_allowed($user)) {
        $new .= '<a href="' . e(url('/index-check')) . '#new">' . svg_icon('indexcheck') . 'Lô check index</a><a href="' . e(url('/link-check')) . '#new">' . svg_icon('linkcheck') . 'Lô check link</a>';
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
    $h = '<nav class="tabs" aria-label="Mục của website">';
    foreach (['' => 'Tổng quan', '/issues' => 'Audit', '/urls' => 'Index', '/indexing' => 'Nạp index', '/scans' => 'Lịch sử quét', '/keywords' => 'Từ khóa'] as $path => $label) {
        $h .= '<a href="' . e(url('/sites/' . $site['id'] . $path)) . '"' . ($active === $path ? ' class="on" aria-current="page"' : '') . '>' . $label . '</a>';
    }
    return $h . '</nav>';
}

function site_frame(array $site, string $active, string $body, string $actions = ''): void
{
    $sub  = '<p class="sub">' . ($site['label'] !== '' ? e($site['label']) . ', ' : '') . 'quét gần nhất ' . fmt_date($site['last_crawl_at']) . '</p>';
    $tool = ['/indexing' => 'indexing', '/keywords' => 'keywords'][$active] ?? 'sites';
    render($site['domain'], site_tabs($site, $active) . $body, ['nav' => $tool, 'tool' => $tool, 'site' => $site['id'], 'sub' => $sub, 'actions' => $actions,
        'crumbs' => [['Website & audit', '/sites']]]);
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
        $h .= '<div class="sitelist">';
        foreach ($sites as $s) {
            $st   = site_stats((int) $s['id']);
            $high = array_sum(array_map(fn($i) => (int) $i['severity'] === 3 ? (int) $i['c'] : 0, $st['issues']));
            $to   = url('/sites/' . $s['id'] . ($go !== '' ? '/' . $go : ''), $go === 'keywords' ? ['src' => 'planner'] : []);
            $h   .= '<a class="siterow" href="' . e($to) . '"><div class="sr-name"><b>' . e($s['domain']) . '</b><span>' . ($s['label'] !== '' ? e($s['label']) : 'Quét ' . fmt_date($s['last_crawl_at'])) . '</span></div><div class="sr-cov">' . coverage_bar($st, null, false) . '<span>' . ($st['busy'] ? 'Đang quét ' . $st['crawled'] . '/' . $st['total'] . ' URL' : $st['indexable'] . '/' . $st['total'] . ' URL index được') . '</span></div><div class="sr-num"><b>' . ($st['score'] === null ? '–' : $st['score']) . '</b><span>điểm audit</span></div><div class="sr-num' . ($high ? ' alert' : '') . '"><b>' . $high . '</b><span>lỗi mức cao</span></div><div class="sr-gsc">' . ($s['gsc_property'] !== '' ? '<span class="chip ok">' . icon('check') . 'Search Console</span>' : '<span class="chip">Chưa nối Search Console</span>') . '</div></a>';
        }
        $h .= '</div>';
    }
    $tool = $go !== '' ? $go : 'sites';
    render($go === 'indexing' ? 'Nạp index' : ($go === 'keywords' ? 'Kế hoạch từ khóa' : 'Website & audit'), $h, ['nav' => $tool, 'tool' => $tool, 'crumbs' => $go !== '' ? [[$go === 'keywords' ? 'Từ khóa' : 'Website & audit', null]] : [],
        'sub' => '<p class="sub">' . count($sites) . ' website. Mỗi website được quét lại hằng tuần.</p>']);
}

function page_site(int $id): void
{
    $site = own_site($id);
    $st   = site_stats($id);
    $cat  = Checks::catalog();
    $h    = '';
    $h   .= scan_panel($id, $st);
    $h .= '<section class="panel"><div class="panelhead"><h2>Khả năng index của ' . (int) $st['total'] . ' URL</h2><a href="' . e(url('/sites/' . $id . '/urls')) . '">Xem từng URL</a></div>' . coverage_bar($st, $id) . '<p class="hint">“Index được” nghĩa là trang đủ điều kiện để Google lập chỉ mục. Trang đã thực sự được index hay chưa do Search Console trả lời' . ($st['gsc_checked'] ? ': Google đã index <b>' . $st['gsc_indexed'] . '</b> trên ' . $st['gsc_checked'] . ' URL đã kiểm tra.' : '.') . '</p></section>';

    $h .= '<div class="cols"><section class="panel"><div class="panelhead"><h2>Việc cần làm trước</h2><a href="' . e(url('/sites/' . $id . '/issues')) . '">Toàn bộ audit</a></div>';
    if ($st['issues']) {
        $h .= '<ul class="todo">';
        foreach (array_slice($st['issues'], 0, 7) as $i) {
            $c  = $cat[$i['code']] ?? [1, 'practice', $i['code'], ''];
            $h .= '<li class="s' . (int) $i['severity'] . '"><a href="' . e(url('/sites/' . $id . '/issues', ['code' => $i['code']])) . '"><span class="t">' . e(issue_title($i['code'], (int) $i['severity'])) . ($i['redo'] ? ' ' . status_chip('redo') : ($i['doing'] ? ' ' . status_chip('doing') : '')) . '</span><span class="d">' . e($c[3]) . '</span></a><b>' . (int) $i['c'] . '<small>trang</small></b></li>';
        }
        $h .= '</ul>';
    } else {
        $h .= '<p class="muted">' . ($st['crawled'] ? ($st['groups'] ? 'Không còn lỗi nào cần xử lý.' : 'Không phát hiện lỗi nào trong các mục kiểm tra.') : 'Chưa có dữ liệu. Kết quả hiện ra khi lượt quét đầu tiên xong.') . '</p>';
    }
    if ($st['waiting'] || $st['accepted']) {
        $h .= '<p class="hint decided">' . ($st['waiting'] ? '<a href="' . e(url('/sites/' . $id . '/issues', ['f' => 'done'])) . '">' . $st['waiting'] . ' lỗi đã xử lý</a>, chờ quét lại để xác nhận. ' : '') . ($st['accepted'] ? '<a href="' . e(url('/sites/' . $id . '/issues', ['f' => 'skip'])) . '">' . $st['accepted'] . ' lỗi không xử lý</a>, có ghi lý do.' : '') . '</p>';
    }
    $last  = Scans::latest($id);
    $delta = $last ? scan_delta($last) : '';
    $h    .= '</section><div class="stack"><section class="panel scorebox"><h2>Điểm audit</h2><p class="score"><b>' . ($st['score'] === null ? '–' : $st['score']) . '</b><span>/100</span></p><p class="hint">Tỷ lệ trang đã quét không có lỗi mức cao hoặc trung bình. Lỗi đã chọn Không xử lý không tính.</p>' . ($delta !== '' ? '<p class="hint">Lần quét gần nhất so với lần trước: ' . $delta . '. <a href="' . e(url('/sites/' . $id . '/scans/' . $last['id'])) . '">Chi tiết</a></p>' : '') . '</section>';

    $h .= '<section class="panel"><h2>Search Console</h2>';
    if ($site['gsc_property'] !== '') {
        $h .= '<p><span class="chip ok">' . icon('check') . 'Đã kết nối</span></p><p class="hint">' . e($site['gsc_property']) . '<br>Lấy dữ liệu gần nhất: ' . fmt_date($site['last_gsc_at']) . '</p><p><a href="' . e(url('/google')) . '">Đổi hoặc gỡ kết nối</a></p>';
    } else {
        $h .= '<p>Kết nối để có trạng thái index thật của từng URL và từ khóa website đang hiển thị.</p><p><a class="btn quiet" href="' . e(url('/google')) . '">' . icon('google') . 'Kết nối Search Console</a></p>';
    }
    $h .= '</section><section class="panel"><h2>Báo cáo cho khách</h2><p class="hint">Link chỉ xem, không cần đăng nhập.</p><div class="copyrow"><input readonly id="report-link" value="' . e(url('/r/' . $site['report_token'])) . '" aria-label="Link báo cáo"><button type="button" class="btn quiet" data-copy="report-link">Chép</button></div><p><a href="' . e(url('/r/' . $site['report_token'])) . '" target="_blank" rel="noopener">Mở báo cáo</a></p><form method="post" action="' . e(url('/sites/' . $id . '/token')) . '" data-confirm="Tạo link mới? Link cũ sẽ không mở được nữa.">' . csrf_field() . '<button class="textbtn">Thu hồi link này và tạo link mới</button></form></section></div></div>';

    $full  = (int) $st['total'] >= (int) $site['max_urls'];
    $limit = current_user()['is_admin']
        ? '<form method="post" action="' . e(url('/sites/' . $id . '/limit')) . '" class="limitform">' . csrf_field() . '<label for="max-urls">Giới hạn URL mỗi lần quét</label><input id="max-urls" type="number" name="max_urls" min="50" max="' . (int) cfg('max_urls_limit', 5000) . '" step="50" value="' . (int) $site['max_urls'] . '"><button class="btn quiet">Lưu</button></form>'
        : '<span class="hint">Giới hạn ' . (int) $site['max_urls'] . ' URL mỗi lần quét.</span>';
    $h    .= '<section class="panel foot"><div><span class="hint">Sitemap đọc lúc ' . fmt_date($site['last_sitemap_at']) . '.' . ($full ? ' <b>Website đã chạm giới hạn ' . (int) $site['max_urls'] . ' URL</b>, nên có trang chưa được quét; tăng giới hạn rồi quét lại để quét hết.' : '') . '</span>' . $limit . '</div><form method="post" action="' . e(url('/sites/' . $id . '/delete')) . '" data-confirm="Xoá website này và toàn bộ dữ liệu của nó?">' . csrf_field() . '<button class="textbtn danger">Xoá website</button></form></section>';
    site_frame($site, '', $h, rescan_form($id));
}

function page_urls(int $id): void
{
    $site   = own_site($id);
    $where  = 'site_id = ?';
    $params = [$id];
    $f      = (string) ($_GET['f'] ?? '');
    $search = trim((string) ($_GET['s'] ?? ''));
    if (isset($_GET['reason'])) {
        $where   .= ' AND indexable = 0 AND index_reason = ?';
        $params[] = (string) $_GET['reason'];
    } elseif ($f === 'ok') {
        $where .= ' AND indexable = 1';
    } elseif ($f === 'no') {
        $where .= ' AND indexable = 0';
    } elseif ($f === 'gno') {
        $where .= " AND gsc_checked_at IS NOT NULL AND gsc_verdict <> 'PASS'";
    } elseif ($f === 'nomap') {
        $where .= ' AND indexable = 1 AND in_sitemap = 0';
    }
    if ($search !== '') {
        $where   .= ' AND (url LIKE ? OR title LIKE ?)';
        $like     = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
        $params[] = $like;
        $params[] = $like;
    }
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $total = (int) val("SELECT COUNT(*) FROM urls WHERE $where", $params);
    $list  = rows("SELECT * FROM urls WHERE $where ORDER BY indexable, in_sitemap DESC, id LIMIT 100 OFFSET " . (($page - 1) * 100), $params);
    $h     = '<div class="toolbar"><div class="seg-control">';
    foreach (['' => 'Tất cả', 'ok' => 'Index được', 'no' => 'Không index được', 'nomap' => 'Ngoài sitemap', 'gno' => 'Google chưa index'] as $k => $label) {
        $h .= '<a href="' . e(url('/sites/' . $id . '/urls', $k ? ['f' => $k] : [])) . '"' . ($f === $k && !isset($_GET['reason']) ? ' class="on"' : '') . '>' . $label . '</a>';
    }
    $h .= '</div><form method="get" class="search"><input type="search" name="s" value="' . e($search) . '" placeholder="Tìm theo URL hoặc title" aria-label="Tìm URL">' . ($f !== '' ? '<input type="hidden" name="f" value="' . e($f) . '">' : '') . '</form></div>';
    if (isset($_GET['reason'])) {
        $h .= '<p class="filternote">Đang lọc: ' . e(reason_label((string) $_GET['reason'])) . '. <a href="' . e(url('/sites/' . $id . '/urls')) . '">Bỏ lọc</a></p>';
    }
    $h .= '<section class="panel flush"><table><thead><tr><th>URL</th><th>HTTP</th><th>Khả năng index</th><th>Sitemap</th><th class="num">Link tới</th><th>Google</th></tr></thead><tbody>';
    foreach ($list as $u) {
        $g  = $u['gsc_checked_at'] ? ($u['gsc_verdict'] === 'PASS' ? '<span class="st ok">Đã index</span>' : '<span class="st bad">' . e($u['gsc_coverage'] ?: 'Chưa index') . '</span>') : '<span class="muted">–</span>';
        $h .= '<tr><td class="urlcell"><a href="' . e(url('/sites/' . $id . '/url/' . $u['id'])) . '">' . e(url_label($u['url'], 70)) . '</a><span>' . e(short((string) $u['title'], 90)) . '</span></td><td>' . ($u['crawled_at'] ? (int) $u['http_status'] : '…') . '</td><td>' . ($u['crawled_at'] ? ($u['indexable'] ? '<span class="st ok">Index được</span>' : '<span class="st bad">' . e(reason_label($u['index_reason'])) . '</span>') : '<span class="muted">Chờ quét</span>') . '</td><td>' . ($u['in_sitemap'] ? 'Có' : '<span class="muted">Không</span>') . '</td><td class="num">' . (int) $u['inlinks'] . '</td><td>' . $g . '</td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="6" class="muted">Không có URL nào khớp bộ lọc.</td></tr>';
    }
    $h .= '</tbody></table></section>' . pager($total, $page, url('/sites/' . $id . '/urls', array_filter(['f' => $f, 's' => $search, 'reason' => $_GET['reason'] ?? null], fn($v) => $v !== null && $v !== '')));
    site_frame($site, '/urls', $h);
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

/** One page in detail: what the check found and what to do about each point. */
function page_url(int $id, int $urlId): void
{
    $site = own_site($id);
    $u    = row('SELECT * FROM urls WHERE id = ? AND site_id = ?', [$urlId, $id]);
    if (!$u) {
        not_found();
    }
    $cat    = Checks::catalog();
    $issues = rows('SELECT * FROM issues WHERE url_id = ? ORDER BY severity DESC', [$urlId]);
    $marks  = Marks::forSite($id);
    $h      = '<p class="crumb"><a href="' . e(url('/sites/' . $id . '/urls')) . '">Index</a> / chi tiết URL</p><section class="panel"><h2 class="urltitle"><a href="' . e($u['url']) . '" target="_blank" rel="noopener noreferrer">' . e($u['url']) . '</a></h2><p>' . ($u['crawled_at'] ? ($u['indexable'] ? '<span class="st ok">Index được</span>' : '<span class="st bad">' . e(reason_label($u['index_reason'])) . '</span>') : '<span class="muted">Chờ quét</span>') . ($u['gsc_checked_at'] ? ' <span class="st ' . ($u['gsc_verdict'] === 'PASS' ? 'ok' : 'bad') . '">Google: ' . e($u['gsc_coverage'] ?: $u['gsc_verdict']) . '</span>' : '') . '</p></section>';
    $h     .= '<div class="cols"><section class="panel"><h2>Việc cần làm cho trang này</h2>';
    if ($issues) {
        $h .= '<ul class="todo detail">';
        foreach ($issues as $i) {
            $c  = $cat[$i['code']] ?? [1, 'practice', $i['code'], ''];
            $h .= '<li class="s' . (int) $i['severity'] . '"><div><span class="t">' . e(issue_title($i['code'], (int) $i['severity'])) . ($i['detail'] !== '' ? ' <em>' . e($i['detail']) . '</em>' : '') . '</span><span class="d">' . e($c[3]) . '</span><div class="issue-meta">' . src_tag($c[1], $i['code']) . (($m = Marks::effective($marks, $i['code'], $urlId, $u['crawled_at']))['status'] !== 'open' ? status_chip($m['status'], $m['note']) : '') . '</div></div>' . sev_badge((int) $i['severity']) . '</li>';
        }
        $h .= '</ul>';
    } else {
        $h .= '<p class="muted">' . ($u['crawled_at'] ? 'Không phát hiện lỗi nào trong các mục kiểm tra.' : 'Trang chưa được quét.') . '</p>';
    }
    $h   .= '</section><section class="panel"><h2>Dữ liệu đọc được</h2><dl class="facts">';
    $rows = [
        'HTTP' => $u['http_status'] . ($u['final_url'] && !Checks::same($u['final_url'], $u['url']) ? ' → ' . $u['final_url'] : ''),
        'Title, ' . mb_strlen((string) $u['title']) . ' ký tự' => $u['title'], 'Meta description, ' . mb_strlen((string) $u['description']) . ' ký tự' => $u['description'],
        'H1, ' . (int) $u['h1_count'] . ' thẻ' => $u['h1'], 'Canonical' => $u['canonical'], 'Robots' => $u['robots_meta'], 'Ngôn ngữ, số hreflang' => trim($u['lang'] . ', ' . (int) $u['hreflang_count'], ', '),
        'Số từ nội dung chính' => $u['words'], 'Ảnh, trong đó thiếu alt' => $u['images'] . ', ' . $u['images_no_alt'], 'Link nội bộ, ra ngoài, trỏ tới' => $u['links_internal'] . ', ' . $u['links_external'] . ', ' . $u['inlinks'],
        'Dữ liệu có cấu trúc' => $u['schema_types'], 'Trong sitemap' => $u['in_sitemap'] ? 'Có' : 'Không', 'Thời gian tải HTML' => $u['ms'] . ' ms', 'Quét lúc' => fmt_date($u['crawled_at']),
    ];
    if ($u['gsc_checked_at']) {
        $rows += ['Google nói' => $u['gsc_coverage'], 'Google thu thập lần cuối' => fmt_date($u['gsc_last_crawl']), 'Canonical Google chọn' => $u['gsc_canonical'], 'Google hỏi lúc' => fmt_date($u['gsc_checked_at'])];
    }
    foreach ($rows as $k => $v) {
        $h .= '<dt>' . e($k) . '</dt><dd>' . ((string) $v === '' ? '<span class="muted">–</span>' : e($v)) . '</dd>';
    }
    site_frame($site, '/urls', $h . '</dl></section></div>');
}

function page_keywords(int $id): void
{
    $site = own_site($id);
    $src  = ($_GET['src'] ?? 'gsc') === 'planner' ? 'planner' : 'gsc';
    $h    = '<div class="toolbar"><div class="seg-control"><a href="' . e(url('/sites/' . $id . '/keywords')) . '"' . ($src === 'gsc' ? ' class="on"' : '') . '>Đang có trên Google</a><a href="' . e(url('/sites/' . $id . '/keywords', ['src' => 'planner'])) . '"' . ($src === 'planner' ? ' class="on"' : '') . '>Kế hoạch từ khóa</a></div></div>';
    if ($src === 'gsc') {
        $list = rows("SELECT * FROM keywords WHERE site_id = ? AND source = 'gsc' ORDER BY impressions DESC LIMIT 500", [$id]);
        if ($list) {
            $h .= '<section class="panel flush"><table><thead><tr><th>Từ khóa, 28 ngày gần nhất</th><th>Trang</th><th class="num">Hiển thị</th><th class="num">Nhấp</th><th class="num">Vị trí TB</th></tr></thead><tbody>';
            foreach ($list as $k) {
                $h .= '<tr><td>' . e($k['keyword']) . '</td><td class="muted">' . e(short((string) parse_url($k['page'], PHP_URL_PATH), 50)) . '</td><td class="num">' . (int) $k['impressions'] . '</td><td class="num">' . (int) $k['clicks'] . '</td><td class="num">' . e($k['position']) . '</td></tr>';
            }
            $h .= '</tbody></table></section>';
        } else {
            $h .= '<section class="panel empty"><h2>' . ($site['gsc_property'] === '' ? 'Cần kết nối Search Console' : 'Chưa có dữ liệu') . '</h2><p>' . ($site['gsc_property'] === '' ? 'Danh sách từ khóa website đang hiển thị, kèm vị trí và lượt nhấp, lấy từ Google Search Console.' : 'Dữ liệu sẽ có sau lượt lấy tiếp theo từ Search Console.') . '</p>' . ($site['gsc_property'] === '' ? '<p><a class="btn" href="' . e(url('/google')) . '">' . icon('google') . 'Kết nối Search Console</a></p>' : '') . '</section>';
        }
    } else {
        $list = rows("SELECT * FROM keywords WHERE site_id = ? AND source = 'planner' ORDER BY (page = '') DESC, volume DESC LIMIT 1000", [$id]);
        $gap  = count(array_filter($list, fn($k) => $k['page'] === ''));
        $h   .= '<section class="panel"><h2>Nhập file từ Google Ads Keyword Planner</h2><form method="post" enctype="multipart/form-data" action="' . e(url('/sites/' . $id . '/keywords')) . '" class="uploadrow">' . csrf_field() . '<input type="file" name="file" accept=".csv,.tsv,.txt" required aria-label="File từ khóa"><button class="btn">Nhập file</button></form><p class="hint">File cần cột Keyword và Avg. monthly searches. Mỗi từ khóa được đối chiếu với title và H1 của các trang index được để tìm từ khóa chưa có trang.</p></section>';
        if ($list) {
            $h .= '<section class="panel flush"><div class="panelhead pad"><h2>' . count($list) . ' từ khóa, ' . $gap . ' chưa có trang</h2></div><table><thead><tr><th>Từ khóa</th><th class="num">Lượt tìm/tháng</th><th>Trang đang phủ</th></tr></thead><tbody>';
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
    $b2 .= $on ? '<p>' . ($accs ? 'Thêm tài khoản khác nếu website nằm ở tài khoản Google khác.' : 'Đăng nhập bằng tài khoản Google có quyền xem Search Console của website. Công cụ chỉ xin quyền đọc.') . '</p><p><a class="btn' . ($accs ? ' quiet' : '') . '" href="' . e(url('/google/connect')) . '">' . icon('link') . 'Kết nối tài khoản Google</a></p><p class="hint">Website của khách: chủ site thêm email Google của bạn làm người dùng “Restricted” trong Search Console, không cần xác minh lại.</p>' : '<p class="muted">Làm được sau khi xong bước 1.</p>';

    $b3 = '';
    if (!$accs) {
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
            $b3 .= '<tr><td><b>' . e($s['domain']) . '</b></td><td>' . ($opts === '' ? '<span class="muted">Các tài khoản Google đã kết nối không có quyền xem website này.</span>' : '<form method="post" action="' . e(url('/sites/' . $s['id'] . '/gsc')) . '" class="propform">' . csrf_field() . '<input type="hidden" name="back" value="google"><select name="pick" aria-label="Property cho ' . e($s['domain']) . '"><option value="">Không kết nối</option>' . $opts . '</select><button class="btn quiet">Lưu</button></form>') . '</td><td class="nowrap">' . ($s['gsc_property'] !== '' ? '<span class="chip ok">' . icon('check') . 'Đã nối</span>'
                . '<form method="post" action="' . e(url('/sites/' . $s['id'] . '/gsc')) . '" class="inline" data-confirm="Gỡ Search Console khỏi ' . e($s['domain']) . '? Dữ liệu đã lấy về vẫn giữ.">' . csrf_field() . '<input type="hidden" name="back" value="google"><input type="hidden" name="pick" value=""><button class="textbtn danger">Gỡ</button></form>' : '') . '</td></tr>';
        }
        $b3 .= '</tbody></table>';
    }
    $linked = (bool) array_filter($sites, fn($s) => $s['gsc_property'] !== '');
    $h      = '<ol class="steps">' . $step(1, $on, 'Bật kết nối Google cho hệ thống', $b1) . $step(2, (bool) $accs, 'Kết nối tài khoản Google của bạn', $b2) . $step(3, $linked, 'Chọn property cho từng website', $b3) . '</ol>';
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
    $h         = cron_note() . '<form method="post" action="' . e(url('/settings')) . '">' . csrf_field() . '<section class="panel"><h2>Kết nối Google</h2><p>Tạo khoá trong Google Cloud Console theo các bước sau, rồi dán vào hai ô bên dưới.</p><ol class="howto"><li>Tạo một dự án, vào “APIs &amp; Services → Library”, bật <b>Google Search Console API</b>.</li><li>Vào “Google Auth Platform → Branding”, bấm Get started: điền tên ứng dụng, email, chọn External.</li><li>Ở “Data Access”, thêm quyền <code>https://www.googleapis.com/auth/webmasters.readonly</code>. Nếu muốn gửi sitemap từ công cụ, thêm cả <code>https://www.googleapis.com/auth/webmasters</code>.</li><li>Ở “Audience”, bấm <b>Publish app</b> để chuyển sang In production; nếu để Testing, quyền truy cập hết hạn sau 7 ngày.</li><li>Ở “Clients”, tạo client loại <b>Web application</b>, dán địa chỉ dưới đây vào “Authorized redirect URIs”. Client secret chỉ hiện một lần lúc tạo.</li></ol>';
    $h        .= '<label>Authorized redirect URI<div class="copyrow"><input readonly id="redir" value="' . e(Gsc::redirectUri()) . '"><button type="button" class="btn quiet" data-copy="redir">Chép</button></div></label>';
    $h        .= '<label>Client ID<input name="google_client_id" value="' . e(setting('google_client_id')) . '" placeholder="…apps.googleusercontent.com" autocomplete="off" spellcheck="false"></label>';
    $h        .= '<label>Client secret<input type="password" name="google_client_secret" placeholder="' . ($hasSecret ? 'Đã lưu. Để trống nếu không đổi' : 'Dán client secret') . '" autocomplete="new-password"><span class="hint">Được mã hoá khi lưu và không hiển thị lại.</span></label>';
    $h        .= ($hasSecret ? '<label class="chk"><input type="checkbox" name="clear_secret" value="1"> Xoá client secret đã lưu</label>' : '') . '<p><span class="chip' . (Gsc::enabled() ? ' ok">' . icon('check') . 'Kết nối Google đang bật' : '">Kết nối Google chưa bật') . '</span></p></section>';
    $h        .= '<section class="panel"><h2>Check index / Check link</h2><p>API key Serper, cách check và ai được dùng hai chức năng này nằm ở trang riêng.</p><p><a class="btn quiet" href="' . e(url('/settings/serper')) . '">' . icon('indexcheck') . 'Mở Cài đặt Serper</a></p></section><section class="panel"><h2>Dữ liệu ref domain (Common Crawl)</h2><p>Tải dữ liệu mở của Common Crawl về máy chủ để tính ref domain và điểm uy tín miễn phí; xem dung lượng, cập nhật bản mới hoặc xóa.</p><p><a class="btn quiet" href="' . e(url('/settings/refdomains')) . '">' . svg_icon('refdomain', 18) . 'Mở Cài đặt dữ liệu ref domain</a></p></section><section class="panel"><h2>Dữ liệu traffic (Chrome UX Report, Tranco)</h2><p>Tải bảng xếp hạng traffic toàn cầu hằng tháng cho công cụ Ước tính traffic; nhập token Cloudflare Radar (tùy chọn).</p><p><a class="btn quiet" href="' . e(url('/settings/traffic')) . '">' . svg_icon('traffic', 18) . 'Mở Cài đặt dữ liệu traffic</a></p></section><section class="panel"><h2>Tài khoản</h2><label class="chk"><input type="checkbox" name="allow_register" value="1"' . (registration_open() ? ' checked' : '') . '> Cho phép người mới tự tạo tài khoản</label><p class="hint">Hiện có ' . (int) val('SELECT COUNT(*) FROM users') . ' tài khoản và ' . (int) val('SELECT COUNT(*) FROM sites') . ' website. Tắt mục này nếu chỉ dùng nội bộ.</p></section><p><button class="btn">Lưu cài đặt</button></p></form>';
    render('Cài đặt', $h, ['nav' => 'settings']);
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
    $h .= '<div class="critread"><h2>Cách đọc</h2><ul class="plain"><li><b>Theo tài liệu Google</b>: quy tắc có trong tài liệu chính thức của Google Search Central. <b>Thực hành ngành</b>: quy ước phổ biến của người làm SEO hoặc của công cụ; Google không xác nhận, nên chỉ để tham khảo.</li><li><b>Mức độ</b>: Cao là trang không thể lên Google hoặc gửi tín hiệu mâu thuẫn; Trung bình là Google khuyến nghị sửa; Thấp là nên xem lại. Một số mục hạ mức khi URL không có trong sitemap, vì khi đó việc chặn index thường là cố ý.</li><li><b>Điểm audit</b> = số URL đã quét không có lỗi mức Cao hoặc Trung bình, chia cho tổng số URL đã quét, nhân 100. Lỗi mức Thấp không làm giảm điểm. Lỗi được đánh dấu <b>Không xử lý</b> (phải ghi lý do) cũng không tính, và hiện ở mục riêng trong báo cáo.</li><li><b>Trạng thái xử lý</b>: mỗi lỗi có thể đặt Đang xử lý, Đã xử lý hoặc Không xử lý. Lỗi “Đã xử lý” được kiểm tra lại ở lần quét sau: hết thì biến mất, còn thì báo “Vẫn còn sau khi quét lại”.</li><li><b>Khả năng index</b> được xét theo thứ tự: robots.txt chặn, không tải được, mã 4xx/5xx, chuyển hướng, không phải HTML, noindex, canonical trỏ sang trang khác. Gặp điều kiện đầu tiên thì dừng. Đây là “đủ điều kiện index”, còn trang đã thật sự được index hay chưa thì chỉ Search Console trả lời.</li></ul><p class="hint">Nguồn được đối chiếu ngày 23/11/2026. Phần “Nguồn nói gì” là diễn giải tiếng Việt; bấm “Đọc nguồn” để xem bản gốc.</p></div></section>';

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
    $h .= '<section class="panel"><h2>Công cụ chưa kiểm tra</h2><ul class="plain"><li>Core Web Vitals (LCP, INP, CLS) và trải nghiệm trên điện thoại: dùng PageSpeed Insights hoặc báo cáo Core Web Vitals trong Search Console.</li><li>Nội dung do JavaScript tạo sau khi tải trang: công cụ chỉ đọc HTML máy chủ trả về, Google thì có chạy JavaScript.</li><li>Chất lượng và độ hữu ích của nội dung, E-E-A-T: cần người đọc đánh giá.</li><li>Trang Google đã thật sự index: cần kết nối Search Console.</li></ul></section>';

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
