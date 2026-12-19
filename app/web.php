<?php
/** Routes and request handlers. Pages are rendered by app/views.php. */
declare(strict_types=1);

require_once __DIR__ . '/views.php';
require_once __DIR__ . '/views_audit.php';
require_once __DIR__ . '/views_links.php';
require_once __DIR__ . '/views_home.php';
require_once __DIR__ . '/views_domains.php';
require_once __DIR__ . '/views_emails.php';
require_once __DIR__ . '/views_refdomains.php';
require_once __DIR__ . '/views_wayback.php';
require_once __DIR__ . '/views_watch.php';
require_once __DIR__ . '/views_insights.php';
require_once __DIR__ . '/views_speed.php';
require_once __DIR__ . '/views_content.php';
require_once __DIR__ . '/views_extract.php';
require_once __DIR__ . '/views_maps.php';
require_once __DIR__ . '/views_seranking.php';
require_once __DIR__ . '/views_projects.php';
require_once __DIR__ . '/views_projects2.php';
require_once __DIR__ . '/views_projects3.php';
require_once __DIR__ . '/views_ads.php';
require_once __DIR__ . '/views_adswatch.php';
require_once __DIR__ . '/views_adscompare.php';

function route(): void
{
    $path   = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    $base   = (string) parse_url(base_url(), PHP_URL_PATH);
    if ($base !== '' && $base !== '/' && str_starts_with($path, $base)) {
        $path = '/' . ltrim(substr($path, strlen($base)), '/');
    }
    // API cho extension Chrome (v0.36.0 đến v0.37.0) đã gỡ ở v0.37.1: mọi /api/... trả 410, không mở phiên, không đọc khóa
    if (str_starts_with($path, '/api/agent/')) { // v0.39.0: máy quét ở nhà, xác thực bằng khóa máy
        ads_agent_api($path);
        return;
    }
    if (str_starts_with($path, '/api/')) {
        api_route($path);
        return;
    }
    session_boot();
    $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    if ($post) {
        csrf_check();
    } elseif (!str_starts_with($path, '/google/')) {
        // Viewing a page changes nothing in the session, so the session is released at once. Otherwise a slow
        // page, or the progress call running a scan batch, would hold up every other click of the same person.
        csrf_token();
        if (!str_starts_with($path, '/r/') && !str_starts_with($path, '/lr/') && !str_starts_with($path, '/pr/')) { // báo cáo khách không lấy mất thông báo của người đang đăng nhập
            $GLOBALS['flash_taken'] = flash();
        }
        session_release();
    }
    $m = [];
    match (true) {
        $path === '/' => current_user() ? page_overview() : page_home(),
        $path === '/sites' => page_dashboard(),
        $path === '/tools' => page_tools(),
        $path === '/tools/notify' && $post => do_tool_notify(),
        $path === '/search' => page_search(),
        $path === '/reports' => page_reports(),
        $path === '/projects' => $post ? do_pj_create() : page_projects(),
        $path === '/projects/vendors' => $post ? do_pj_vendors() : page_pj_vendors(),
        (bool) preg_match('#^/pr/([a-f0-9]{32})$#', $path, $m) => page_pj_report($m[1]),
        (bool) preg_match('#^/projects/(\d+)/phases$#', $path, $m) => $post ? do_pj_phases((int) $m[1]) : page_pj_phases((int) $m[1]),
        (bool) preg_match('#^/projects/(\d+)/competitors$#', $path, $m) => $post ? do_pj_comps((int) $m[1]) : page_pj_comps((int) $m[1]),
        (bool) preg_match('#^/projects/(\d+)/costs$#', $path, $m) => $post ? do_pj_costs((int) $m[1]) : page_pj_costs((int) $m[1]),
        (bool) preg_match('#^/projects/(\d+)/links$#', $path, $m) => $post ? do_pj_links((int) $m[1]) : page_pj_links((int) $m[1]),
        (bool) preg_match('#^/projects/(\d+)$#', $path, $m) => page_project((int) $m[1]),
        (bool) preg_match('#^/projects/(\d+)/tasks$#', $path, $m) => $post ? do_pj_tasks((int) $m[1]) : page_pj_tasks((int) $m[1]),
        (bool) preg_match('#^/projects/(\d+)/content$#', $path, $m) => $post ? do_pj_content((int) $m[1]) : page_pj_content((int) $m[1]),
        (bool) preg_match('#^/projects/(\d+)/keywords$#', $path, $m) => $post ? do_pj_keywords((int) $m[1]) : page_pj_keywords((int) $m[1]),
        (bool) preg_match('#^/projects/(\d+)/keywords/(\d+)$#', $path, $m) => $post ? do_pj_keyword((int) $m[1], (int) $m[2]) : page_pj_keyword((int) $m[1], (int) $m[2]),
        (bool) preg_match('#^/projects/(\d+)/edit$#', $path, $m) => $post ? do_pj_edit((int) $m[1]) : page_pj_edit((int) $m[1]),
        $path === '/ads' => page_ads(),
        $path === '/ads/export' => do_ads_export(),
        $path === '/ads/scans' => page_ads_scans(),
        $path === '/ads/site/delete' && $post => do_ads_project_delete(),
        $path === '/ads/site' => page_ads_site((string) ($_GET['d'] ?? '')),
        $path === '/ads/groups' && $post => do_ads_group_save(null),
        $path === '/ads/groups' => page_ads_groups(),
        (bool) preg_match('#^/ads/groups/(\d+)$#', $path, $m) && $post => do_ads_group_save((int) $m[1]),
        (bool) preg_match('#^/ads/groups/(\d+)/delete$#', $path, $m) && $post => do_ads_group_delete((int) $m[1]),
        $path === '/ads/mark' && $post => do_ads_mark(),
        $path === '/ads/jobs' && $post => do_ads_job_create(),
        $path === '/ads/watch/delete' && $post => do_ads_watch_delete_many(),
        $path === '/ads/watch' && $post => do_ads_watch_add(),
        $path === '/ads/watch' => page_ads_watch(),
        (bool) preg_match('#^/ads/watch/(\d+)$#', $path, $m) => page_ads_watch_one((int) $m[1]),
        (bool) preg_match('#^/ads/watch/(\d+)/scan$#', $path, $m) && $post => do_ads_watch_scan((int) $m[1]),
        (bool) preg_match('#^/ads/watch/(\d+)/delete$#', $path, $m) && $post => do_ads_watch_delete((int) $m[1]),
        $path === '/ads/agents' && $post => do_ads_agent_create(),
        $path === '/ads/agents' => page_ads_agents(),
        $path === '/ads/agents/download' => do_ads_agent_zip(),
        (bool) preg_match('#^/ads/agents/(\d+)/revoke$#', $path, $m) && $post => do_ads_agent_revoke((int) $m[1]),
        (bool) preg_match('#^/ads/jobs/(\d+)/stop$#', $path, $m) && $post => do_ads_job_stop((int) $m[1]),
        $path === '/ads/extension' || str_starts_with($path, '/ads/extension/') || $path === '/ads/extension.zip' => page_ads_extension_gone(),
        (bool) preg_match('#^/ads/scans/(\d+)$#', $path, $m) => page_ads_scan((int) $m[1]),
        (bool) preg_match('#^/ads/scans/(\d+)/export$#', $path, $m) => do_ads_scan_export((int) $m[1]),
        (bool) preg_match('#^/ads/scans/(\d+)/delete$#', $path, $m) && $post => do_ads_scan_delete((int) $m[1]),
        $path === '/domain-check/delete' && $post => do_dc_delete_many(),
        $path === '/domain-check' => $post ? do_dc_create() : page_dc_list(),
        (bool) preg_match('#^/domains/(\d+)$#', $path, $m) => page_dc_batch((int) $m[1]),
        (bool) preg_match('#^/domains/(\d+)/export$#', $path, $m) => do_dc_export((int) $m[1]),
        (bool) preg_match('#^/domains/(\d+)/(tick|recheck|remove|add|update|delete|stop|wayback|rewayback|continue|ahrefs)$#', $path, $m) && $post => ('do_dc_' . $m[2])((int) $m[1]),
        $path === '/refdomains' => page_rd(),
        $path === '/domain-watch/add' && $post => do_dw_from(),
        $path === '/domain-watch' => page_dw(),
        (bool) preg_match('#^/domain-watch/(\d+)$#', $path, $m) => $post ? do_dw_list((int) $m[1]) : page_dw_list((int) $m[1]),
        $path === '/wayback-restore' => $post ? do_wr_create() : page_wr(),
        (bool) preg_match('#^/wayback-restore/(\d+)$#', $path, $m) => $post ? do_wr_job((int) $m[1]) : page_wr_job((int) $m[1]),
        (bool) preg_match('#^/wayback-restore/(\d+)/download$#', $path, $m) => do_wr_download((int) $m[1]),
        (bool) preg_match('#^/refdomains/history/(\d+)$#', $path, $m) => $post ? do_rd_lot((int) $m[1]) : page_rd_lot((int) $m[1]),
        $path === '/refdomains/lists' => $post ? do_rd_list_create() : page_rd_lists(),
        (bool) preg_match('#^/refdomains/lists/(\d+)$#', $path, $m) => page_rd_list((int) $m[1]),
        $path === '/settings/refdomains' => $post ? do_rd_settings() : page_rd_settings(),
        $path === '/email-finder' => $post ? do_em_create() : page_em_list(),
        (bool) preg_match('#^/emails/(\d+)$#', $path, $m) => page_em_batch((int) $m[1]),
        (bool) preg_match('#^/emails/(\d+)/export$#', $path, $m) => do_em_export((int) $m[1]),
        (bool) preg_match('#^/emails/(\d+)/(tick|recheck|remove|add|update|delete)$#', $path, $m) && $post => ('do_em_' . $m[2])((int) $m[1]),
        $path === '/domain-metrics/delete' && $post => do_sr_delete_many(),
        $path === '/domain-metrics' => $post ? do_sr_create() : page_sr_list(),
        (bool) preg_match('#^/domain-metrics/(\d+)$#', $path, $m) => page_sr_batch((int) $m[1]),
        (bool) preg_match('#^/domain-metrics/(\d+)/export$#', $path, $m) => do_sr_export((int) $m[1]),
        (bool) preg_match('#^/domain-metrics/(\d+)/(tick|add|retry|delete)$#', $path, $m) && $post => ('do_sr_' . $m[2])((int) $m[1]),
        $path === '/settings/ai' => $post ? do_ai_settings() : page_ai_settings(),
        (bool) preg_match('#^/projects/(\d+)/ai$#', $path, $m) => $post ? do_pj_ai((int) $m[1]) : page_pj_ai((int) $m[1]),
        $path === '/settings/telegram' => $post ? do_tg_settings() : page_tg_settings(),
        $path === '/settings/seranking' => $post ? do_sr_settings() : page_sr_settings(),
        $path === '/maps' => $post ? do_gm_lookup() : page_gm_list(),
        $path === '/maps/new' => $post ? do_gm_create() : page_gm_pick(),
        $path === '/maps/admin' && $post => do_gm_admin(),
        (bool) preg_match('#^/maps/(\d+)$#', $path, $m) => page_gm_scan((int) $m[1]),
        (bool) preg_match('#^/maps/(\d+)/export$#', $path, $m) => do_gm_export((int) $m[1]),
        (bool) preg_match('#^/maps/(\d+)/(tick|pause|resume|retry|update|delete|emails)$#', $path, $m) && $post => ('do_gm_' . $m[2])((int) $m[1]),
        $path === '/login' => $post ? do_login() : page_auth('login'),
        $path === '/register' => $post ? do_register() : page_auth('register'),
        $path === '/logout' && $post => do_logout(),
        $path === '/google' => page_google(),
        $path === '/criteria' => page_criteria(),
        $path === '/changelog' => page_changelog(),
        $path === '/settings' => $post ? do_settings() : page_settings(),
        $path === '/google/connect' => do_google_connect(),
        $path === '/google/callback' => do_google_callback(),
        (bool) preg_match('#^/google/(\d+)/disconnect$#', $path, $m) && $post => do_google_disconnect((int) $m[1]),
        $path === '/sites/add' && $post => do_site_add(),
        $path === '/cron' => do_web_cron(),
        // Check index và Check link là một mục từ v0.29.0: địa chỉ cũ chuyển về mục chung
        $path === '/index-check' => $post ? do_lc_create() : redirect('/link-check'),
        $path === '/link-check' => $post ? do_lc_create() : page_lc_list(),
        $path === '/link-check/delete' && $post => do_lc_bulk_delete(),
        $path === '/settings/serper' => $post ? do_lc_settings() : page_lc_settings(),
        (bool) preg_match('#^/lr/([a-f0-9]{48})$#', $path, $m) => page_lc_report($m[1]),
        (bool) preg_match('#^/batches/(\d+)$#', $path, $m) => page_lc_batch((int) $m[1]),
        (bool) preg_match('#^/batches/(\d+)/export$#', $path, $m) => do_lc_export((int) $m[1]),
        (bool) preg_match('#^/batches/(\d+)/(tick|recheck|verdict|remove|add|update|share|delete)$#', $path, $m) && $post => ('do_lc_' . $m[2])((int) $m[1]),
        (bool) preg_match('#^/r/([a-f0-9]{32})$#', $path, $m) => page_report($m[1]),
        (bool) preg_match('#^/r/([a-f0-9]{32})/s/(\d+)$#', $path, $m) => page_report($m[1], (int) $m[2]),
        (bool) preg_match('#^/sites/(\d+)/scans$#', $path, $m) => page_scans((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/scans/(\d+)$#', $path, $m) => page_scan((int) $m[1], (int) $m[2]),
        (bool) preg_match('#^/sites/(\d+)/scans/(\d+)/export$#', $path, $m) => do_scan_export((int) $m[1], (int) $m[2]),
        (bool) preg_match('#^/sites/(\d+)/indexing$#', $path, $m) => $post ? do_indexing((int) $m[1]) : page_indexing((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)$#', $path, $m) => page_site((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/urls$#', $path, $m) => page_urls((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/url/(\d+)$#', $path, $m) => page_url((int) $m[1], (int) $m[2]),
        (bool) preg_match('#^/sites/(\d+)/issues$#', $path, $m) => page_issues((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/insights$#', $path, $m) => page_insights((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/todo$#', $path, $m) => page_todo((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/outlinks$#', $path, $m) => page_outlinks((int) $m[1]),
        $path === '/content' => $post ? do_content_create() : page_content(),
        (bool) preg_match('#^/content/(\d+)$#', $path, $m) => page_content_run((int) $m[1]),
        (bool) preg_match('#^/content/(\d+)/step$#', $path, $m) && $post => do_content_step((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/speed$#', $path, $m) => page_speed((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/ga$#', $path, $m) && $post => do_site_ga((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/seen-high$#', $path, $m) && $post => do_seen_high((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/speed/run$#', $path, $m) && $post => do_speed_run((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/structure$#', $path, $m) => page_structure((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/structure\.json$#', $path, $m) => do_structure_json((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/outlinks/domains$#', $path, $m) && $post => do_outlinks_domains((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/keywords$#', $path, $m) => $post ? do_keywords_import((int) $m[1]) : page_keywords((int) $m[1]),
        (bool) preg_match('#^/sites/(\d+)/(scan|run|gsc|token|delete|mark|limit|scope|recrawl)$#', $path, $m) && $post => do_site_action((int) $m[1], $m[2]),
        (bool) preg_match('#^/sites/(\d+)/extract$#', $path, $m) => $post ? do_extract((int) $m[1]) : page_extract((int) $m[1]),
        default => not_found(),
    };
}

function not_found(): never
{
    http_response_code(404);
    render('Không tìm thấy trang', '<section class="panel empty"><h2>Địa chỉ này không có trang nào</h2><p>Có thể website đã bị xoá hoặc đường dẫn gõ sai.</p><p><a class="btn quiet" href="' . e(url('/')) . '">Về danh sách website</a></p></section>');
    exit;
}

/* ---------- accounts ---------- */

function do_login(): never
{
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $user  = row('SELECT * FROM users WHERE email = ?', [$email]);
    if (!$user || $user['pass_hash'] === '' || !password_verify((string) ($_POST['password'] ?? ''), $user['pass_hash'])) {
        sleep(1);
        flash('Email hoặc mật khẩu không đúng.', 'err');
        redirect('/login');
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    q('UPDATE users SET last_login = ? WHERE id = ?', [now(), $user['id']]);
    redirect('/');
}

function do_register(): never
{
    if (!registration_open() && (int) val('SELECT COUNT(*) FROM users') > 0) {
        flash('Hiện chưa mở đăng ký.', 'err');
        redirect('/login');
    }
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $pass  = (string) ($_POST['password'] ?? '');
    $name  = trim((string) ($_POST['name'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 10) {
        flash('Cần email hợp lệ và mật khẩu từ 10 ký tự.', 'err');
        redirect('/register');
    }
    if (val('SELECT id FROM users WHERE email = ?', [$email])) {
        flash('Email này đã có tài khoản.', 'err');
        redirect('/login');
    }
    $first = (int) val('SELECT COUNT(*) FROM users') === 0;
    q('INSERT INTO users (email, name, pass_hash, is_admin, created_at) VALUES (?,?,?,?,?)', [$email, short($name, 110), password_hash($pass, PASSWORD_DEFAULT), $first ? 1 : 0, now()]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) db()->lastInsertId();
    redirect('/');
}

function do_logout(): never
{
    $_SESSION = [];
    session_destroy();
    redirect('/');
}

/* ---------- Google ---------- */

function do_google_connect(): never
{
    require_login();
    if (!Gsc::enabled()) {
        flash('Hệ thống chưa bật kết nối Google. Quản trị viên cần nhập khoá ở trang Cài đặt.', 'err');
        redirect('/google');
    }
    $_SESSION['g_state'] = bin2hex(random_bytes(16));
    // "write" adds the one permission that is not read-only: submitting a sitemap. "site" is where to return to.
    $_SESSION['g_back']  = (int) ($_GET['site'] ?? 0);
    // v0.30.1: "for" = kết nối Search Console cho đúng một website (mỗi website một email Google); "popup" = mở trong cửa sổ nhỏ
    $for                 = (int) ($_GET['for'] ?? 0);
    $_SESSION['g_for']   = $for && val('SELECT id FROM sites WHERE id = ? AND user_id = ?', [$for, $_SESSION['uid'] ?? 0]) ? $for : 0;
    $_SESSION['g_popup'] = !empty($_GET['popup']);
    $_SESSION['g_ret']   = preg_match('#^/(projects|sites|google)(/[0-9a-z/_-]*)?$#', (string) ($_GET['ret'] ?? '')) ? (string) $_GET['ret'] : '';
    header('Location: ' . Gsc::authUrl($_SESSION['g_state'], !empty($_GET['write']), !empty($_GET['ga']), $_SESSION['g_for'] > 0, $_SESSION['g_for'] ? google_hint((int) $_SESSION['g_for']) : ''));
    exit;
}

function do_google_callback(): never
{
    $user  = require_login();
    $for   = (int) ($_SESSION['g_for'] ?? 0);
    $popup = !empty($_SESSION['g_popup']);
    $ret   = (string) ($_SESSION['g_ret'] ?? '');
    unset($_SESSION['g_for'], $_SESSION['g_popup'], $_SESSION['g_ret']);
    if (!hash_equals((string) ($_SESSION['g_state'] ?? ''), (string) ($_GET['state'] ?? '')) || empty($_GET['code'])) {
        flash('Kết nối Google bị huỷ hoặc không hợp lệ.', 'err');
        google_done($popup, $ret !== '' ? $ret : '/google');
    }
    unset($_SESSION['g_state']);
    $err  = Gsc::connect((int) $user['id'], (string) $_GET['code']);
    foreach (rows('SELECT id FROM google_accounts WHERE user_id = ?', [$user['id']]) as $a) {
        cache_set('pr:' . $a['id'], null);
    }
    $back = (int) ($_SESSION['g_back'] ?? 0);
    unset($_SESSION['g_back']);
    // v0.30.1: kết nối cho một website: tự chọn property của website đó trong tài khoản vừa đăng nhập
    if ($for && !$err && Gsc::$lastId) {
        $site  = row('SELECT * FROM sites WHERE id = ? AND user_id = ?', [$for, $user['id']]);
        $acc   = row('SELECT email FROM google_accounts WHERE id = ?', [Gsc::$lastId]);
        $props = Gsc::properties(Gsc::$lastId);
        $match = $site ? Gsc::matchProperty($props, (string) $site['domain']) : '';
        if ($site && $match !== '') {
            if ($match !== $site['gsc_property']) {
                gd_clear($for);
            }
            q('UPDATE sites SET google_account_id = ?, gsc_property = ?, gsc_email = ? WHERE id = ?', [Gsc::$lastId, short($match, 250), short((string) $acc['email'], 190), $for]);
            Jobs::enqueue($for, 'gscdata');
            Jobs::enqueue($for, 'gsc');
            q('UPDATE pj_projects SET rank_at = NULL, rank_error = NULL WHERE site_id = ?', [$for]); // dự án của website lấy lại thứ hạng ngay ở lượt cron tới
            flash('Đã nối Search Console cho ' . $site['domain'] . ' bằng ' . $acc['email'] . ' (property ' . $match . '). Tool đang lấy số liệu, vài phút sau sẽ có.');
        } elseif ($site) {
            // Email vừa thêm mới mà không xem được website nào: không giữ lại để danh sách tài khoản khỏi rối
            $kept = !Gsc::$lastNew || $props;
            if (!$kept) {
                q('DELETE FROM google_accounts WHERE id = ? AND user_id = ?', [Gsc::$lastId, $user['id']]);
            }
            flash('Tài khoản ' . ($acc['email'] ?? '') . ' không có quyền xem Search Console của ' . $site['domain'] . '. Hãy kết nối lại và chọn đúng email quản lý website này, hoặc nhờ chủ website thêm email đó làm người dùng trong Search Console.' . ($kept ? '' : ' Tool không lưu email này.'), 'err');
        }
        google_done($popup, $ret !== '' ? $ret : '/google');
    }
    if ($back && !$err && val('SELECT id FROM sites WHERE id = ? AND user_id = ?', [$back, $user['id']])) {
        flash('Đã cập nhật quyền của tài khoản Google.');
        google_done($popup, '/sites/' . $back . '/indexing');
    }
    flash($err ?? 'Đã kết nối tài khoản Google. Chọn property cho từng website ở bước 3.', $err ? 'err' : 'ok');
    google_done($popup, $ret !== '' ? $ret : '/google');
}

/** Email Google gợi ý khi kết nối Search Console cho một website: email lần trước dùng cho website đó. */
function google_hint(int $siteId): string
{
    $e = (string) val('SELECT gsc_email FROM sites WHERE id = ?', [$siteId]);
    return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
}

/**
 * Xong việc kết nối Google. Mở trong cửa sổ nhỏ (popup) thì báo trang gốc tải lại rồi đóng cửa sổ;
 * không thì chuyển về trang $path như cũ. Thông báo kết quả nằm trong phiên, trang gốc hiện ra khi tải lại.
 */
function google_done(bool $popup, string $path): never
{
    if (!$popup) {
        redirect($path);
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Kết nối Google</title></head><body style="font:15px/1.5 system-ui,sans-serif;padding:32px;color:#0f1e3d">'
        . '<p>Đã xong. Cửa sổ này tự đóng; nếu không, bạn đóng nó và tải lại trang công cụ.</p><p><a href="' . e(url($path)) . '">Mở lại trang công cụ</a></p>'
        . '<script>try{new BroadcastChannel("bazseo-google").postMessage("done")}catch(e){}try{localStorage.setItem("bazseo-google",String(Date.now()))}catch(e){}setTimeout(function(){window.close()},150);</script></body></html>';
    exit;
}

/** Ngắt một tài khoản Google đã kết nối. */
function do_google_disconnect(int $accountId): never
{
    $user = require_login();
    $acc  = row('SELECT email FROM google_accounts WHERE id = ? AND user_id = ?', [$accountId, $user['id']]);
    $res  = $acc ? Gsc::disconnect((int) $user['id'], $accountId) : null;
    if (!$res) {
        flash('Không tìm thấy tài khoản Google này.', 'err');
        redirect('/google');
    }
    [$sites, $revoked] = $res;
    flash('Đã ngắt kết nối ' . $acc['email'] . ($sites ? ', gỡ khỏi ' . $sites . ' website' : '') . '. '
        . ($revoked ? 'Google đã thu hồi quyền của công cụ.' : 'Google không nhận lệnh thu hồi (quyền có thể đã hết hạn); nếu muốn chắc chắn, vào myaccount.google.com/permissions gỡ ứng dụng.')
        . ' Dữ liệu index và từ khoá đã lấy trước đó vẫn giữ.');
    redirect('/google');
}

/** Admin only: the Google OAuth client and whether new people may register. */
function do_settings(): never
{
    $user = require_login();
    if (!$user['is_admin']) {
        http_response_code(403);
        exit('Chỉ quản trị viên được đổi cài đặt.');
    }
    setting_save('allow_register', empty($_POST['allow_register']) ? '0' : '1');
    $id = trim((string) ($_POST['google_client_id'] ?? ''));
    if ($id !== '' && !preg_match('/^[A-Za-z0-9._-]{20,200}$/', $id)) {
        flash('Client ID không đúng định dạng. Hãy chép nguyên chuỗi kết thúc bằng .apps.googleusercontent.com.', 'err');
        redirect('/settings');
    }
    setting_save('google_client_id', $id);
    $secret = trim((string) ($_POST['google_client_secret'] ?? ''));
    if ($secret !== '') {
        setting_save('google_client_secret', secret_box($secret));
    } elseif (!empty($_POST['clear_secret']) || $id === '') {
        setting_save('google_client_secret', '');
    }
    // v0.20.0: PageSpeed Insights
    $psi = trim((string) ($_POST['psi_key'] ?? ''));
    if ($psi !== '') {
        if (!preg_match('/^[A-Za-z0-9_-]{30,60}$/', $psi)) {
            flash('API key PageSpeed không đúng định dạng (chuỗi khoảng 39 ký tự, bắt đầu bằng AIza).', 'err');
            redirect('/settings');
        }
        setting_save('psi_key', secret_box($psi));
    } elseif (!empty($_POST['clear_psi'])) {
        setting_save('psi_key', '');
    }
    setting_save('psi_pages', (string) max(5, min(200, (int) ($_POST['psi_pages'] ?? 30))));
    setting_save('psi_days', (string) max(1, min(60, (int) ($_POST['psi_days'] ?? 7))));
    if (isset($_POST['spell_ignore'])) {
        $words = array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/u', mb_substr((string) $_POST['spell_ignore'], 0, 20000)))));
        setting_save('spell_ignore', implode("\n", array_slice($words, 0, 2000)));
    }
    flash('Đã lưu cài đặt.');
    redirect('/settings');
}

/* ---------- sites ---------- */

function do_site_add(): never
{
    $user   = require_login();
    $domain = norm_domain((string) ($_POST['domain'] ?? ''));
    if ($domain === '') {
        flash('Tên miền không hợp lệ.', 'err');
        redirect('/sites');
    }
    if (!$user['is_admin'] && (int) val('SELECT COUNT(*) FROM sites WHERE user_id = ?', [$user['id']]) >= (int) cfg('max_sites_per_user', 20)) {
        flash('Tài khoản đã đạt số website tối đa.', 'err');
        redirect('/sites');
    }
    if ($id = val('SELECT id FROM sites WHERE user_id = ? AND domain = ?', [$user['id'], $domain])) {
        redirect('/sites/' . $id);
    }
    $scheme = cfg('allow_private_hosts', false) && !empty($_POST['http']) ? 'http' : 'https';
    $port   = (int) parse_url('x://' . trim((string) $_POST['domain']), PHP_URL_PORT);
    $home   = $scheme . '://' . $domain . ($port && cfg('allow_private_hosts', false) ? ':' . $port : '') . '/';
    if (!Http::allowed($home)) {
        flash('Không kết nối được tới tên miền này.', 'err');
        redirect('/sites');
    }
    q('INSERT INTO sites (user_id, domain, home_url, label, report_token, max_urls, created_at) VALUES (?,?,?,?,?,?,?)', [$user['id'], $domain, $home, short(trim((string) ($_POST['label'] ?? '')), 110), bin2hex(random_bytes(16)), (int) cfg('max_urls_per_site', 500), now()]);
    $id = (int) db()->lastInsertId();
    Jobs::enqueue($id, 'sitemap');
    flash('Đã thêm website. Hệ thống đang đọc sitemap và thu thập trang.');
    redirect('/sites/' . $id);
}

function do_site_action(int $id, string $action): never
{
    $site = own_site($id);
    if ($action === 'scan') {
        // Only queued here: the page that opens next drives the scan and shows its progress.
        Jobs::enqueue($id, 'sitemap');
        flash('Đã bắt đầu quét lại toàn bộ website. Khi xong, mục Lịch sử quét cho biết lỗi nào đã hết so với lần trước.');
    } elseif ($action === 'run') {
        session_release(); // a batch takes seconds; other clicks must not wait for it
        Jobs::run(isset($_POST['ajax']) ? 6 : 20, $id);
        if (isset($_POST['ajax'])) {
            $st = site_stats($id);
            header('Content-Type: application/json');
            echo json_encode(['busy' => $st['busy'], 'crawled' => $st['crawled'], 'total' => $st['total'], 'note' => $st['job']['note'] ?? '', 'gsc_busy' => $st['gsc_busy'], 'gsc_checked' => $st['gsc_fresh'], 'gsc_total' => $st['indexable']]);
            exit;
        }
    } elseif ($action === 'mark') {
        // One decision for a whole issue type (no pages ticked) or for the ticked pages.
        $code   = (string) ($_POST['code'] ?? '');
        $status = (string) ($_POST['status'] ?? '');
        $note   = (string) ($_POST['note'] ?? '');
        $ids    = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        if (!isset(Checks::catalog()[$code]) || !in_array($status, ['open', 'doing', 'done', 'skip', 'inherit'], true)) {
            flash('Chưa chọn trạng thái.', 'err');
        } elseif ($status === 'skip' && trim($note) === '') {
            flash('Hãy ghi lý do khi chọn “Không xử lý”, để người đọc báo cáo hiểu vì sao.', 'err');
        } elseif (($_POST['scope'] ?? '') === 'urls') {
            if (!$ids) {
                flash('Chưa tích URL nào.', 'err');
            } else {
                $mine = array_map('intval', array_column(rows('SELECT id FROM urls WHERE site_id = ? AND id IN (' . implode(',', $ids) . ')', [$id]), 'id'));
                foreach ($mine as $urlId) {
                    Marks::set($id, $code, $urlId, $status === 'inherit' ? '' : $status, $note, (int) $site['user_id']);
                }
                flash('Đã cập nhật ' . count($mine) . ' URL.');
            }
        } else {
            Marks::set($id, $code, 0, $status === 'inherit' ? 'open' : $status, $note, (int) $site['user_id']);
            flash('Đã cập nhật trạng thái.');
        }
        redirect('/sites/' . $id . '/issues', array_filter(['code' => ($_POST['back'] ?? '') === 'code' ? $code : null, 'f' => (string) ($_POST['f'] ?? '') ?: null]));
    } elseif ($action === 'limit') {
        $user = current_user();
        $max  = max(50, min((int) cfg('max_urls_limit', 5000), (int) ($_POST['max_urls'] ?? 0)));
        if (!$user['is_admin']) {
            flash('Chỉ quản trị viên đổi được giới hạn URL.', 'err');
        } else {
            q('UPDATE sites SET max_urls = ? WHERE id = ?', [$max, $id]);
            flash('Giới hạn mới là ' . $max . ' URL, áp dụng từ lần quét tới.');
        }
    } elseif ($action === 'scope') {
        do_site_scope($site);
    } elseif ($action === 'recrawl') {
        do_site_recrawl($site);
    } elseif ($action === 'token') {
        q('UPDATE sites SET report_token = ? WHERE id = ?', [bin2hex(random_bytes(16)), $id]);
        flash('Đã tạo link báo cáo mới. Link cũ không còn dùng được.');
    } elseif ($action === 'gsc') {
        // The select sends "accountId|property" in one value.
        [$acc, $prop] = array_pad(explode('|', (string) ($_POST['pick'] ?? ''), 2), 2, '');
        $acc          = (int) $acc;
        $mine = $acc ? row('SELECT id FROM google_accounts WHERE id = ? AND user_id = ?', [$acc, $site['user_id']]) : null;
        if ($mine && $prop !== '' && isset(Gsc::properties($acc)[$prop])) {
            if ($prop !== $site['gsc_property']) {
                gd_clear($id);
            }
            q('UPDATE sites SET google_account_id = ?, gsc_property = ?, gsc_email = ? WHERE id = ?', [$acc, short($prop, 250), short((string) val('SELECT email FROM google_accounts WHERE id = ?', [$acc]), 190), $id]);
            Jobs::enqueue($id, 'gscdata');
            Jobs::enqueue($id, 'gsc');
            flash('Đã gắn Search Console cho website này.');
        } else {
            q("UPDATE sites SET google_account_id = NULL, gsc_property = '' WHERE id = ?", [$id]);
            gd_clear($id);
            flash('Đã gỡ kết nối Search Console của website này.');
        }
    } elseif ($action === 'delete') {
        foreach (['issues', 'keywords', 'jobs', 'urls', 'marks', 'scans', 'url_links', 'url_changes', 'img_sizes', 'ext_links', 'ext_refs', 'url_hreflang', 'psi', 'ga_pages', 'res_checks', 'cx_rules', 'cx_hits', 'renders'] as $t) {
            q("DELETE FROM $t WHERE site_id = ?", [$id]);
        }
        gd_clear($id);
        q('DELETE FROM sites WHERE id = ?', [$id]);
        flash('Đã xoá website và toàn bộ dữ liệu của nó.');
        redirect('/sites');
    }
    redirect(match ((string) ($_POST['back'] ?? '')) {
        'google' => '/google',
        'issues' => '/sites/' . $id . '/issues',
        'scans'  => '/sites/' . $id . '/scans',
        default  => '/sites/' . $id,
    });
}

/** v0.23.0: tắt cảnh báo lỗi mức Cao mới của lần quét gần nhất. */
function do_seen_high(int $id): never
{
    own_site($id);
    Scans::seenHigh($id);
    redirect('/sites/' . $id);
}

/* ---------- indexing: pages Google has not indexed ---------- */

function do_indexing(int $id): never
{
    $site   = own_site($id);
    $action = (string) ($_POST['action'] ?? '');
    $ids    = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
    $in     = $ids ? implode(',', $ids) : '0';
    $acc    = (int) $site['google_account_id'];
    if ($action === 'sitemap') {
        $roots = json_decode((string) $site['sitemaps'], true) ?: [];
        if (!$acc || $site['gsc_property'] === '') {
            flash('Website chưa gắn Search Console.', 'err');
        } elseif (!Gsc::canWrite($acc)) {
            flash('Tài khoản Google chưa cấp quyền gửi sitemap.', 'err');
        } elseif (!$roots) {
            flash('Công cụ chưa tìm thấy sitemap của website. Hãy quét lại trước.', 'err');
        } else {
            session_release();
            $ok = $fail = [];
            foreach (array_slice($roots, 0, 5) as $sm) {
                [$done, $status] = Gsc::submitSitemap($acc, $site['gsc_property'], $sm);
                $done ? $ok[] = $sm : $fail[] = $sm . ' (HTTP ' . $status . ')';
            }
            if ($ok) {
                q('UPDATE sites SET gsc_sitemap_at = ? WHERE id = ?', [now(), $id]);
                cache_set('sm:' . $id, null);
            }
            flash(($ok ? 'Đã gửi lại ' . count($ok) . ' sitemap cho Google. ' : '') . ($fail ? 'Không gửi được: ' . implode(', ', $fail) . '. Mã 403 nghĩa là tài khoản Google chưa có quyền Owner hoặc Full với property này.' : ''), $fail && !$ok ? 'err' : 'ok');
        }
    } elseif ($action === 'requested' || $action === 'clear') {
        if (!$ids) {
            flash('Chưa tích URL nào.', 'err');
        } else {
            q('UPDATE urls SET idx_requested_at = ? WHERE site_id = ? AND id IN (' . $in . ')', [$action === 'requested' ? now() : null, $id]);
            flash($action === 'requested' ? 'Đã ghi nhận ' . count($ids) . ' URL đã yêu cầu index. Công cụ sẽ hỏi lại Google mỗi ngày cho tới khi các URL này được index.' : 'Đã bỏ đánh dấu.');
        }
    } elseif ($action === 'recheck') {
        if (!$acc || $site['gsc_property'] === '' || !$ids) {
            flash($ids ? 'Website chưa gắn Search Console.' : 'Chưa tích URL nào.', 'err');
        } else {
            session_release();
            set_time_limit(180);
            $n = $indexed = 0;
            foreach (rows('SELECT id, url FROM urls WHERE site_id = ? AND id IN (' . $in . ') LIMIT 10', [$id]) as $u) {
                $r = Gsc::inspect($acc, $site['gsc_property'], $u['url']);
                if ($r === null) {
                    break;
                }
                Gsc::saveInspection((int) $u['id'], $r);
                $n++;
                $indexed += $r['verdict'] === 'PASS' ? 1 : 0;
            }
            flash($n ? 'Đã hỏi lại Google về ' . $n . ' URL: ' . $indexed . ' đã index.' . (count($ids) > 10 ? ' Mỗi lần kiểm tra tối đa 10 URL.' : '') : 'Google không trả lời (hết hạn mức hoặc mất quyền truy cập).', $n ? 'ok' : 'err');
        }
    }
    redirect('/sites/' . $id . '/indexing' . (($_POST['f'] ?? '') === 'stale' ? '?f=stale' : ''));
}

/* ---------- export of one scan ---------- */

/** Rows of a scan for a spreadsheet: summary, findings, pages, and the changes since the scan before. */
function scan_sheets(array $site, array $scan, array $data, ?array $diff): array
{
    $cat   = Checks::catalog();
    $sev   = [1 => 'Thấp', 2 => 'Trung bình', 3 => 'Cao'];
    $src   = ['google' => 'Theo tài liệu Google', 'practice' => 'Thực hành ngành'];
    $title = fn(array $i): string => issue_title($i['code'], (int) $i['severity']);
    $sum   = [['Mục', 'Giá trị'], ['Website', $site['domain']], ['Thời gian quét (giờ Việt Nam)', fmt_date($scan['finished_at'])], ['URL đã quét', (int) $scan['crawled']], ['Index được', (int) $scan['indexable']], ['Không index được', (int) $scan['blocked']], ['Điểm audit', $scan['score'] === null ? '' : (int) $scan['score']], ['Lỗi mức cao', (int) $scan['high']], ['Lỗi mức trung bình', (int) $scan['med']], ['Lỗi mức thấp', (int) $scan['low']]];
    if ((int) $scan['gsc_checked'] > 0) {
        $sum[] = ['Google đã index / đã kiểm tra', (int) $scan['gsc_indexed'] . '/' . (int) $scan['gsc_checked']];
    }
    if ($diff) {
        $sum[] = ['Lỗi đã hết so với lần trước', count($diff['fixed'])];
        $sum[] = ['Lỗi mới so với lần trước', count($diff['new'])];
    }
    $byCode = [];
    foreach ($data['issues'] as $i) {
        $k = $i['code'] . '|' . $i['severity'] . '|' . $i['status'];
        $byCode[$k] ??= [$title($i), $sev[(int) $i['severity']], Marks::LABELS[$i['status']] ?? '', 0, $src[$cat[$i['code']][1] ?? 'practice'], $cat[$i['code']][3] ?? ''];
        $byCode[$k][3]++;
    }
    $groups = array_merge([['Vấn đề', 'Mức độ', 'Trạng thái xử lý', 'Số trang', 'Nguồn quy tắc', 'Cách xử lý']], array_values($byCode));
    $issues = [['URL', 'Vấn đề', 'Mức độ', 'Chi tiết', 'Trạng thái xử lý', 'Ghi chú', 'Nguồn quy tắc', 'Cách xử lý']];
    foreach ($data['issues'] as $i) {
        $issues[] = [$i['url'], $title($i), $sev[(int) $i['severity']], $i['detail'], Marks::LABELS[$i['status']] ?? '', $i['note'], $src[$cat[$i['code']][1] ?? 'practice'], $cat[$i['code']][3] ?? ''];
    }
    $urls = [['URL', 'HTTP', 'Khả năng index', 'Trong sitemap', 'Title', 'Độ dài title', 'Meta description', 'Độ dài description', 'Số từ', 'Link nội bộ trỏ tới', 'Google', 'Google nói']];
    foreach ($data['urls'] as $u) {
        $urls[] = [$u['url'], $u['http'] ?: '', $u['indexable'] === null ? 'Chưa quét' : ($u['indexable'] ? 'Index được' : reason_label((string) $u['reason'])), $u['in_sitemap'] ? 'Có' : 'Không', $u['title'], mb_strlen($u['title']), $u['description'], mb_strlen($u['description']), (int) $u['words'], (int) $u['inlinks'], $u['gsc'] === '' ? 'Chưa kiểm tra' : ($u['gsc'] === 'PASS' ? 'Đã index' : 'Chưa index'), $u['gsc_coverage']];
    }
    $sheets = ['Tổng quan' => [$sum, [34, 40]], 'Nhóm lỗi' => [$groups, [48, 14, 22, 10, 22, 80]], 'Lỗi theo URL' => [$issues, [60, 44, 12, 30, 20, 40, 22, 80]], 'URL' => [$urls, [60, 8, 22, 12, 50, 10, 60, 10, 8, 10, 14, 34]]];
    if ($diff) {
        $chg = [['Thay đổi', 'URL', 'Vấn đề', 'Mức độ']];
        foreach (['fixed' => 'Đã hết', 'new' => 'Mới'] as $kind => $label) {
            foreach ($diff[$kind] as $i) {
                $chg[] = [$label, $i['url'], $title($i), $sev[(int) $i['severity']]];
            }
        }
        foreach (['gained' => 'Thành index được', 'lost' => 'Không còn index được'] as $kind => $label) {
            foreach ($diff[$kind] as $u) {
                $chg[] = [$label, $u, '', ''];
            }
        }
        $sheets['So với lần trước'] = [$chg, [22, 60, 44, 12]];
    }
    return $sheets;
}

function do_scan_export(int $id, int $scanId): never
{
    $site = own_site($id);
    $scan = row("SELECT * FROM scans WHERE id = ? AND site_id = ? AND status = 'done'", [$scanId, $id]);
    $data = $scan ? Scans::data($scan) : null;
    if (!$data) {
        flash('Lần quét này không còn dữ liệu chi tiết để xuất.', 'err');
        redirect('/sites/' . $id . '/scans');
    }
    $prev   = Scans::previous($scan);
    $pdata  = $prev ? Scans::data($prev) : null;
    $sheets = scan_sheets($site, $scan, $data, $pdata ? Scans::compare($pdata, $data) : null);
    $name   = 'audit-' . preg_replace('/[^a-z0-9.-]/', '-', $site['domain']) . '-' . gmdate('Ymd-Hi', strtotime($scan['finished_at'] . ' UTC') + 7 * 3600);
    if (($_GET['fmt'] ?? '') !== 'csv' && Xlsx::available()) {
        $bytes = Xlsx::build($sheets);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $name . '.xlsx"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }
    // Without the zip extension: the findings as CSV, with a byte-order mark so Excel reads the Vietnamese text.
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($sheets['Lỗi theo URL'][0] as $r) {
        // A cell starting with = + - @ would be run as a formula by a spreadsheet; a leading quote keeps it text.
        fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r), ',', '"', '');
    }
    exit;
}

/** For hosting without a command-line cron: call /cron?key=… every few minutes. */
function do_web_cron(): never
{
    if (!hash_equals((string) cfg('cron_key', ''), (string) ($_GET['key'] ?? '')) || cfg('cron_key', '') === '') {
        http_response_code(403);
        exit('forbidden');
    }
    header('Content-Type: text/plain; charset=utf-8');
    setting_save('cron_at', (string) time());
    echo 'batches: ' . Jobs::run(25) . "\n";
    exit;
}

/* ---------- keywords ---------- */

/** Import a Keyword Planner export (UTF-16 tab-separated or plain CSV) and match each keyword to a page. */
function do_keywords_import(int $id): never
{
    $site = own_site($id);
    $file = $_FILES['file'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5_000_000) {
        flash('Không đọc được file (tối đa 5 MB).', 'err');
        redirect('/sites/' . $id . '/keywords');
    }
    session_release();
    $raw = (string) file_get_contents($file['tmp_name']);
    if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
        $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
    }
    $raw   = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    $lines = preg_split('/\R/', $raw, -1, PREG_SPLIT_NO_EMPTY);
    $kwCol = $volCol = -1;
    $delim = ',';
    $count = 0;
    $pages = rows('SELECT url, title, h1 FROM urls WHERE site_id = ? AND indexable = 1', [$id]);
    foreach ($lines as $line) {
        if ($kwCol < 0) {
            $delim = substr_count($line, "\t") > substr_count($line, ',') ? "\t" : ',';
            $head  = array_map(fn($c) => mb_strtolower(trim($c)), str_getcsv($line, $delim, '"', ''));
            foreach ($head as $i => $c) {
                if ($kwCol < 0 && in_array($c, ['keyword', 'từ khóa', 'từ khoá', 'search term'], true)) {
                    $kwCol = $i;
                }
                if ($volCol < 0 && preg_match('/avg\. monthly searches|volume|lượt tìm kiếm/u', $c)) {
                    $volCol = $i;
                }
            }
            continue;
        }
        $cells = str_getcsv($line, $delim, '"', '');
        $kw    = mb_strtolower(trim((string) ($cells[$kwCol] ?? '')));
        if ($kw === '' || mb_strlen($kw) > 250) {
            continue;
        }
        $vol  = $volCol >= 0 ? (int) preg_replace('/[^\d]/', '', (string) ($cells[$volCol] ?? '')) : null;
        $page = keyword_page($kw, $pages);
        $hash = sha1($kw);
        q("DELETE FROM keywords WHERE site_id = ? AND kw_hash = ? AND source = 'planner'", [$id, $hash]);
        q("INSERT INTO keywords (site_id, keyword, kw_hash, source, volume, page, updated_at) VALUES (?,?,?,'planner',?,?,?)", [$id, $kw, $hash, $vol, $page, now()]);
        if (++$count >= 5000) {
            break;
        }
    }
    flash($kwCol < 0 ? 'Không tìm thấy cột “Keyword” trong file.' : 'Đã nhập ' . $count . ' từ khóa.', $kwCol < 0 ? 'err' : 'ok');
    redirect('/sites/' . $id . '/keywords', ['src' => 'planner']);
}

/** The page whose title or H1 contains every word of the keyword; empty when the site has none. */
function keyword_page(string $kw, array $pages): string
{
    $words = array_filter(preg_split('/\s+/u', $kw), fn($w) => mb_strlen($w) > 1);
    if (!$words) {
        return '';
    }
    foreach ($pages as $p) {
        $hay = mb_strtolower($p['title'] . ' ' . $p['h1']);
        foreach ($words as $w) {
            if (!str_contains($hay, $w)) {
                continue 2;
            }
        }
        return $p['url'];
    }
    return '';
}

/* ---------- numbers shared by the site page and the report ---------- */

function site_stats(int $id): array
{
    $s            = Scans::numbers($id);
    // Pages waiting for a rescan still hold their old result, so only pages read in this scan are counted.
    $s['reasons'] = rows("SELECT index_reason AS reason, COUNT(*) AS c FROM urls WHERE site_id = ? AND crawled_at IS NOT NULL AND indexable = 0 GROUP BY index_reason ORDER BY c DESC", [$id]);
    $s['groups']  = Marks::groups($id);
    // "issues" is what still needs someone: findings left as they are or fixed-and-waiting are not in it.
    $s['issues']   = array_values(array_filter(array_map(fn($g) => ['code' => $g['code'], 'severity' => $g['severity'], 'c' => $g['todo'], 'doing' => $g['doing'], 'redo' => $g['redo']], $s['groups']), fn($g) => $g['c'] > 0));
    $s['accepted'] = array_sum(array_column($s['groups'], 'skip'));
    $s['waiting']  = array_sum(array_column($s['groups'], 'done'));
    $s['score']    = Checks::score($id);
    $s['job']      = row("SELECT type, status, note FROM jobs WHERE site_id = ? AND type IN ('sitemap','crawl','render','extlinks') ORDER BY id DESC LIMIT 1", [$id]);
    $s['busy']     = (bool) val("SELECT id FROM jobs WHERE site_id = ? AND type IN ('sitemap','crawl','render','extlinks') AND status IN ('queued','running')", [$id]);
    // Pages whose index status Google confirmed since the latest scan began.
    $since          = (string) val("SELECT started_at FROM scans WHERE site_id = ? AND status = 'done' ORDER BY id DESC LIMIT 1", [$id]);
    $s['gsc_fresh'] = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ? AND indexable = 1 AND gsc_checked_at IS NOT NULL AND gsc_checked_at >= ?', [$id, $since === '' ? '1970-01-01' : $since]);
    // The Google job is queued every minute by cron; it only counts as work in progress while pages are left to ask about.
    $s['gsc_busy']  = $s['gsc_fresh'] < $s['indexable'] && (bool) val("SELECT id FROM jobs WHERE site_id = ? AND type = 'gsc' AND status IN ('queued','running')", [$id]);
    return $s;
}
