<?php
/**
 * BacklinkAZ SEO Tool: start-up, configuration, database, small helpers.
 * Plain PHP 8.1+, no framework and no Composer packages, so it runs on any PHP hosting panel.
 */
declare(strict_types=1);

const APP_VERSION = '0.47.0';
const APP_SCHEMA  = 45;
define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit("Chua co config.php. Hay sao chep config.sample.php thanh config.php va dien thong tin.\n");
}
$GLOBALS['cfg'] = require $configFile;

function cfg(string $key, mixed $default = null): mixed
{
    return $GLOBALS['cfg'][$key] ?? $default;
}

foreach (['Http', 'Crawler', 'Checks', 'Marks', 'Scans', 'Xlsx', 'Gsc', 'Jobs', 'LinkCheck', 'DomainCheck', 'DomainHarvest', 'EmailFinder', 'RefDomains', 'WaybackRestore', 'DomainWatch', 'GscData', 'Insights', 'ExtLinks', 'Schema', 'PageSpeed', 'Analytics', 'Content', 'Spell', 'Scope', 'Extract', 'Render', 'Maps', 'SeRanking', 'Projects', 'Telegram', 'Ai', 'AdsScan', 'AdsWatch', 'catalog'] as $f) {
    require_once __DIR__ . '/' . $f . '.php';
}

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

/* ---------- database ---------- */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO((string) cfg('db_dsn'), (string) cfg('db_user', ''), (string) cfg('db_pass', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if (db_driver($pdo) === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $pdo->exec("SET NAMES utf8mb4");
        }
        db_migrate($pdo);
    }
    return $pdo;
}

function db_driver(?PDO $pdo = null): string
{
    return (string) ($pdo ?? db())->getAttribute(PDO::ATTR_DRIVER_NAME);
}

/** Run a statement with parameters and return it. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function val(string $sql, array $params = []): mixed
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Tables are created on first run and upgraded when APP_SCHEMA grows. */
function db_migrate(PDO $pdo): void
{
    $mysql = db_driver($pdo) === 'mysql';
    $pk    = $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $tail  = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(64) NOT NULL PRIMARY KEY, v TEXT)$tail");
    $have = (int) ($pdo->query("SELECT v FROM meta WHERE k = 'schema'")->fetchColumn() ?: 0);
    if ($have >= APP_SCHEMA) {
        return;
    }
    $tables = [
        "CREATE TABLE IF NOT EXISTS users (
            id $pk, email VARCHAR(190) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL DEFAULT '',
            pass_hash VARCHAR(255) NOT NULL DEFAULT '', google_sub VARCHAR(64) NOT NULL DEFAULT '',
            is_admin TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, last_login DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS google_accounts (
            id $pk, user_id BIGINT NOT NULL, email VARCHAR(190) NOT NULL, refresh_token TEXT NOT NULL,
            access_token TEXT, expires_at DATETIME NULL, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS sites (
            id $pk, user_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, home_url VARCHAR(255) NOT NULL,
            label VARCHAR(120) NOT NULL DEFAULT '', google_account_id BIGINT NULL, gsc_property VARCHAR(255) NOT NULL DEFAULT '',
            report_token VARCHAR(64) NOT NULL DEFAULT '', max_urls INT NOT NULL DEFAULT 500,
            last_sitemap_at DATETIME NULL, last_crawl_at DATETIME NULL, last_gsc_at DATETIME NULL, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS urls (
            id $pk, site_id BIGINT NOT NULL, url VARCHAR(700) NOT NULL, url_hash CHAR(40) NOT NULL,
            in_sitemap TINYINT NOT NULL DEFAULT 0, depth INT NOT NULL DEFAULT 0,
            http_status INT NULL, final_url VARCHAR(700) NOT NULL DEFAULT '', content_type VARCHAR(80) NOT NULL DEFAULT '',
            indexable TINYINT NULL, index_reason VARCHAR(40) NOT NULL DEFAULT '',
            title TEXT, description TEXT, h1 TEXT, h1_count INT NOT NULL DEFAULT 0, canonical VARCHAR(700) NOT NULL DEFAULT '',
            robots_meta VARCHAR(190) NOT NULL DEFAULT '', lang VARCHAR(20) NOT NULL DEFAULT '', hreflang_count INT NOT NULL DEFAULT 0,
            words INT NOT NULL DEFAULT 0, images INT NOT NULL DEFAULT 0, images_no_alt INT NOT NULL DEFAULT 0,
            links_internal INT NOT NULL DEFAULT 0, links_external INT NOT NULL DEFAULT 0, inlinks INT NOT NULL DEFAULT 0,
            schema_types VARCHAR(255) NOT NULL DEFAULT '', bytes INT NOT NULL DEFAULT 0, ms INT NOT NULL DEFAULT 0,
            crawled_at DATETIME NULL,
            gsc_verdict VARCHAR(20) NOT NULL DEFAULT '', gsc_coverage VARCHAR(190) NOT NULL DEFAULT '',
            gsc_last_crawl DATETIME NULL, gsc_canonical VARCHAR(700) NOT NULL DEFAULT '', gsc_checked_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS issues (
            id $pk, site_id BIGINT NOT NULL, url_id BIGINT NOT NULL, code VARCHAR(40) NOT NULL,
            severity TINYINT NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '')$tail",
        "CREATE TABLE IF NOT EXISTS keywords (
            id $pk, site_id BIGINT NOT NULL, keyword VARCHAR(255) NOT NULL, kw_hash CHAR(40) NOT NULL, source VARCHAR(20) NOT NULL,
            volume INT NULL, clicks INT NULL, impressions INT NULL, position DECIMAL(6,2) NULL, ctr DECIMAL(6,4) NULL,
            page VARCHAR(700) NOT NULL DEFAULT '', updated_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS jobs (
            id $pk, site_id BIGINT NOT NULL, type VARCHAR(30) NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'queued',
            run_after DATETIME NOT NULL, attempts INT NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL, finished_at DATETIME NULL)$tail",
        // Schema 2: decisions about findings, and the history of scans.
        "CREATE TABLE IF NOT EXISTS marks (
            id $pk, site_id BIGINT NOT NULL, code VARCHAR(40) NOT NULL, url_id BIGINT NOT NULL DEFAULT 0,
            status VARCHAR(10) NOT NULL, note VARCHAR(500) NOT NULL DEFAULT '', user_id BIGINT NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS scans (
            id $pk, site_id BIGINT NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'running', started_at DATETIME NOT NULL, finished_at DATETIME NULL,
            urls_total INT NOT NULL DEFAULT 0, crawled INT NOT NULL DEFAULT 0, indexable INT NOT NULL DEFAULT 0, blocked INT NOT NULL DEFAULT 0,
            score INT NULL, high INT NOT NULL DEFAULT 0, med INT NOT NULL DEFAULT 0, low INT NOT NULL DEFAULT 0,
            gsc_checked INT NOT NULL DEFAULT 0, gsc_indexed INT NOT NULL DEFAULT 0, counts TEXT, snapshot " . ($mysql ? 'MEDIUMTEXT' : 'TEXT') . ")$tail",
    ];
    // Schema 3: Check link & index (app/LinkCheck.php; trước v0.29.0 là hai mục Check index và Check link).
    $tables = array_merge($tables, lc_schema($pk, $tail));
    // Schema 4: Check tên miền (app/DomainCheck.php).
    $tables = array_merge($tables, dc_schema($pk, $tail));
    // Schema 5: quét tên miền từ website / Wayback, nhập file backlink (app/DomainHarvest.php).
    $tables = array_merge($tables, dh_schema($pk, $tail));
    // Schema 6: Tìm email website (app/EmailFinder.php).
    $tables = array_merge($tables, em_schema($pk, $tail));
    // Schema 9: ref domain từ Common Crawl (app/RefDomains.php).
    $tables = array_merge($tables, cc_schema($pk, $tail));
    // Schema 11: khôi phục website từ Wayback (app/WaybackRestore.php).
    $tables = array_merge($tables, wr_schema($pk, $tail));
    // Schema 13: Domain theo dõi (app/DomainWatch.php).
    $tables = array_merge($tables, dw_schema($pk, $tail));
    // Schema 15: số liệu Search Console cho audit, link nội bộ, lịch sử thay đổi trang (app/GscData.php).
    $tables = array_merge($tables, gd_schema($pk, $tail));
    // Schema 26: Quét Google Maps (app/Maps.php)
    $tables = array_merge($tables, gm_schema($pk, $tail, $mysql));
    // Schema 29: Phân tích tên miền bằng Data API của SE Ranking (app/SeRanking.php).
    $tables = array_merge($tables, sr_schema($pk, $tail));
    // Schema 31: Dự án SEO (app/Projects.php)
    $tables = array_merge($tables, pj_schema($pk, $tail));
    // Schema 33: Dự án SEO giai đoạn 2 (giai đoạn, chi phí, backlink, tài sản, kho site đặt link)
    $tables = array_merge($tables, pj2_schema($pk, $tail));
    // Schema 34: đối thủ của dự án
    $tables = array_merge($tables, pj3_schema($pk, $tail));
    // Schema 36: thứ hạng thật qua Serper
    $tables = array_merge($tables, pj4_schema($pk, $tail));
    // Schema 37: Trợ lý AI
    $tables = array_merge($tables, ai_schema($pk, $tail));
    // Schema 38 (v0.36.0): Quét quảng cáo đối thủ (app/AdsScan.php); schema 39: hàng đợi quét trên máy chủ
    $tables = array_merge($tables, ads_schema($pk, $tail), ads_watch_schema($pk, $tail), ads_group_schema($pk, $tail)); // schema 45: nhóm đối thủ
    // Schema 25: kết quả dựng trang bằng Chrome (app/Render.php)
    $tables = array_merge($tables, Render::schema($pk, $tail, $mysql));
    // Schema 24: Tìm & trích dữ liệu (app/Extract.php), kiểm tra tệp CSS / JavaScript hỏng (Jobs::brokenResources)
    $tables   = array_merge($tables, cx_schema($pk, $tail));
    $tables[] = "CREATE TABLE IF NOT EXISTS res_checks (site_id BIGINT NOT NULL, res_hash CHAR(40) NOT NULL, url VARCHAR(700) NOT NULL, status INT NULL, at DATETIME NULL)$tail";
    // Schema 22: Tối ưu content (app/Content.php)
    $tables = array_merge($tables, co_schema($pk, $tail, $mysql));
    // Schema 21: Google Analytics 4 (app/Analytics.php)
    $tables = array_merge($tables, ga_schema($pk, $tail));
    // Schema 20: PageSpeed Insights (app/PageSpeed.php)
    $tables = array_merge($tables, ps_schema($pk, $tail));
    // Schema 19: hreflang của từng trang (thẻ đáp lại)
    $tables[] = "CREATE TABLE IF NOT EXISTS url_hreflang (site_id BIGINT NOT NULL, url_id BIGINT NOT NULL, lang VARCHAR(20) NOT NULL, href_hash CHAR(40) NOT NULL)$tail";
    // Schema 18: link ra ngoài (app/ExtLinks.php)
    $tables = array_merge($tables, el_schema($pk, $tail));
    // Schema 17: dung lượng ảnh đo trong lần quét (Jobs::heavyImages)
    $tables[] = "CREATE TABLE IF NOT EXISTS img_sizes (site_id BIGINT NOT NULL, img_hash CHAR(40) NOT NULL, url VARCHAR(700) NOT NULL, bytes INT NULL)$tail";
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }
    // Columns added after the first release. On a database that already has one, the statement fails and is skipped.
    $columns = [
        // Schema 44 (v0.43.0): chia nước cho hai máy, kết quả tạm
        'ALTER TABLE ads_jobs ADD COLUMN isos TEXT NULL',
        'ALTER TABLE ads_jobs ADD COLUMN payload MEDIUMTEXT NULL',
        'ALTER TABLE ads_jobs ADD COLUMN geo_try INT NOT NULL DEFAULT 0',
        // Schema 43 (v0.40.0): Theo dõi tài khoản quảng cáo
        "ALTER TABLE ads_jobs ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'domain'",
        'ALTER TABLE ads_jobs ADD COLUMN watch_id BIGINT NULL',
        // Schema 42 (v0.39.0): quét quảng cáo trên máy ở nhà khi máy chủ bị Google giới hạn
        "ALTER TABLE ads_jobs ADD COLUMN runner VARCHAR(10) NOT NULL DEFAULT 'server'",
        'ALTER TABLE ads_jobs ADD COLUMN agent_id BIGINT NULL',
        'ALTER TABLE ads_jobs ADD COLUMN parent_id BIGINT NULL',
        'ALTER TABLE ads_jobs ADD COLUMN rstate TEXT NULL',
        // Schema 41 (v0.38.0): quét quảng cáo liệt kê đủ mẫu và quốc gia theo từng nước
        'ALTER TABLE ads_scans ADD COLUMN geo_mode TINYINT NOT NULL DEFAULT 0',
        'ALTER TABLE ads_domains ADD COLUMN list_end TINYINT NULL',
        'ALTER TABLE ads_domains ADD COLUMN geo_end TINYINT NULL',
        "ALTER TABLE google_accounts ADD COLUMN scope VARCHAR(500) NOT NULL DEFAULT ''",
        "ALTER TABLE urls ADD COLUMN gsc_link VARCHAR(700) NOT NULL DEFAULT ''",
        "ALTER TABLE urls ADD COLUMN gsc_fetch VARCHAR(40) NOT NULL DEFAULT ''",
        "ALTER TABLE urls ADD COLUMN gsc_indexing VARCHAR(40) NOT NULL DEFAULT ''",
        "ALTER TABLE urls ADD COLUMN gsc_robots VARCHAR(40) NOT NULL DEFAULT ''",
        'ALTER TABLE urls ADD COLUMN idx_requested_at DATETIME NULL',
        'ALTER TABLE sites ADD COLUMN sitemaps TEXT',
        'ALTER TABLE sites ADD COLUMN gsc_sitemap_at DATETIME NULL',
        ...dh_columns(),
        ...em_columns(),
        ...cc_columns(),
        ...ah_columns(),
        ...gd_columns($mysql),
        // v0.17.0: số lần bấm từ trang chủ
        'ALTER TABLE urls ADD COLUMN click_depth INT NULL',
        'ALTER TABLE urls ADD COLUMN body_hash CHAR(40) NULL',
        // v0.19.0: gần trùng nội dung, sức mạnh link nội bộ
        'ALTER TABLE urls ADD COLUMN simhash CHAR(16) NULL',
        'ALTER TABLE urls ADD COLUMN link_score INT NULL',
        // v0.20.0: lượt đo PageSpeed gần nhất của website
        'ALTER TABLE sites ADD COLUMN psi_at DATETIME NULL',
        // v0.21.0: Google Analytics 4
        'ALTER TABLE sites ADD COLUMN ga_account_id BIGINT NULL',
        "ALTER TABLE sites ADD COLUMN ga_property VARCHAR(40) NOT NULL DEFAULT ''",
        "ALTER TABLE sites ADD COLUMN ga_name VARCHAR(190) NOT NULL DEFAULT ''",
        'ALTER TABLE sites ADD COLUMN ga_at DATETIME NULL',
        'ALTER TABLE sites ADD COLUMN ga_error VARCHAR(250) NULL',
        // v0.23.0: định dạng ảnh máy chủ trả khi trình duyệt nhận được WebP/AVIF
        "ALTER TABLE img_sizes ADD COLUMN ctype VARCHAR(40) NOT NULL DEFAULT ''",
        // v0.25.0: ảnh hỏng (mã HTTP, lúc đo); phạm vi quét của từng website
        'ALTER TABLE img_sizes ADD COLUMN status INT NULL',
        'ALTER TABLE img_sizes ADD COLUMN at DATETIME NULL',
        'ALTER TABLE sites ADD COLUMN scope_include TEXT',
        'ALTER TABLE sites ADD COLUMN scope_exclude TEXT',
        'ALTER TABLE sites ADD COLUMN max_depth INT NULL',
        // v0.26.0: số thứ tự trang trong chuỗi phân trang; số trang dựng bằng Chrome mỗi lần quét; robots.txt và sitemap đọc được ở lần quét gần nhất
        'ALTER TABLE urls ADD COLUMN paged INT NULL',
        'ALTER TABLE sites ADD COLUMN render_max INT NOT NULL DEFAULT 0',
        'ALTER TABLE sites ADD COLUMN crawl_files ' . ($mysql ? 'MEDIUMTEXT' : 'TEXT') . ' NULL',
        // v0.27.1: link dữ liệu của trang Google Maps cho từng ô (app/Maps.php)
        ...gm_columns(),
        // v0.29.0: loại gốc của lô trước khi Check index và Check link gộp làm một (index | index:0 | link; lô tạo sau khi gộp để trống)
        'ALTER TABLE lc_batches ADD COLUMN origin VARCHAR(8) NULL',
        // v0.30.1: email Google dùng để nối Search Console cho website (gợi ý sẵn khi kết nối lại)
        "ALTER TABLE sites ADD COLUMN gsc_email VARCHAR(190) NOT NULL DEFAULT ''",
        // v0.31.0: Dự án SEO giai đoạn 2
        ...pj2_columns(),
        ...pj3_columns(),
        // v0.33.0: cảnh báo Telegram của dự án
        ...tg_columns(),
        // v0.34.0: thứ hạng thật qua Serper
        ...pj4_columns($mysql),
    ];
    foreach ($columns as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            // The column is already there.
        }
    }
    // Schema 30 (v0.29.0): Check index và Check link gộp thành một mục. Chạy một lần khi nâng từ bản trước:
    // ghi lại loại gốc vào origin ('index', 'link'; 'index:0' là lô Check index đã tắt "Mở thử từng link"),
    // rồi đưa lô Check index cũ về lô chung với kiểu "index tất cả link" (đúng cách chúng vẫn chạy).
    // Mọi lô đều mở thử link. Không sửa link, kết quả hay link báo cáo. Lần chạy lại không ghi đè origin đã có.
    if ($have < 30) {
        $pdo->exec("UPDATE lc_batches SET origin = kind WHERE origin IS NULL AND (check_live = 1 OR kind <> 'index')");
        $pdo->exec("UPDATE lc_batches SET origin = 'index:0' WHERE origin IS NULL");
        $pdo->exec("UPDATE lc_batches SET kind = 'link', index_mode = 'all' WHERE kind <> 'link'");
        $pdo->exec('UPDATE lc_batches SET check_live = 1 WHERE check_live <> 1');
    }
    $indexes = [
        'urls_site_hash' => 'CREATE UNIQUE INDEX urls_site_hash ON urls (site_id, url_hash)',
        'urls_site_crawl' => 'CREATE INDEX urls_site_crawl ON urls (site_id, crawled_at)',
        'issues_site' => 'CREATE INDEX issues_site ON issues (site_id, code)',
        'issues_url' => 'CREATE INDEX issues_url ON issues (url_id)',
        'kw_site_hash' => 'CREATE UNIQUE INDEX kw_site_hash ON keywords (site_id, kw_hash, source)',
        'jobs_status' => 'CREATE INDEX jobs_status ON jobs (status, run_after)',
        'sites_user' => 'CREATE INDEX sites_user ON sites (user_id)',
        'marks_key' => 'CREATE UNIQUE INDEX marks_key ON marks (site_id, code, url_id)',
        'scans_site' => 'CREATE INDEX scans_site ON scans (site_id, id)',
        'img_sizes_key' => 'CREATE UNIQUE INDEX img_sizes_key ON img_sizes (site_id, img_hash)',
        'url_hreflang_url' => 'CREATE INDEX url_hreflang_url ON url_hreflang (site_id, url_id)',
        'psi_site_url' => 'CREATE INDEX psi_site_url ON psi (site_id, url_id, strategy)',
        'ga_pages_key' => 'CREATE INDEX ga_pages_key ON ga_pages (site_id, page_hash)',
        'co_runs_user' => 'CREATE INDEX co_runs_user ON co_runs (user_id, id)',
        'res_checks_key' => 'CREATE UNIQUE INDEX res_checks_key ON res_checks (site_id, res_hash)',
        'ads_groups_user' => 'CREATE INDEX ads_groups_user ON ads_groups (user_id)',
    ] + ads_indexes() + ads_watch_indexes() + pj_indexes() + pj2_indexes() + pj3_indexes() + pj4_indexes() + ai_indexes() + gm_indexes() + sr_indexes() + Render::indexes() + cx_indexes() + lc_indexes() + dc_indexes() + dh_indexes() + em_indexes() + cc_indexes() + wr_indexes() + dw_indexes() + gd_indexes() + el_indexes();
    foreach ($indexes as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            // The index is already there.
        }
    }
    // Schema 38 (v0.36.0): danh sách chính sàn dùng chung có sẵn (chinh-san.csv)
    if ($have < 38) {
        ads_seed($pdo);
    }
    // Schema 40 (v0.37.1): gỡ extension Chrome. Bảng khóa của extension (chỉ chứa bản băm khóa) không còn dùng, xóa luôn
    // để các khóa cũ, kể cả khóa từng lộ, không thể dùng lại nếu sau này có API mới.
    if ($have < 40) {
        $pdo->exec('DROP TABLE IF EXISTS api_keys');
    }
    $pdo->prepare('DELETE FROM meta WHERE k = ?')->execute(['schema']);
    $pdo->prepare('INSERT INTO meta (k, v) VALUES (?, ?)')->execute(['schema', (string) APP_SCHEMA]);
}

/* ---------- settings the admin edits in the tool (kept in the meta table) ---------- */

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null || $key === '__reset') {
        $cache = [];
        foreach (rows("SELECT k, v FROM meta WHERE k LIKE 'set:%'") as $r) {
            $cache[substr($r['k'], 4)] = (string) $r['v'];
        }
    }
    return $cache[$key] ?? $default;
}

function setting_save(string $key, string $value): void
{
    q('DELETE FROM meta WHERE k = ?', ['set:' . $key]);
    q('INSERT INTO meta (k, v) VALUES (?, ?)', ['set:' . $key, $value]);
    setting('__reset');
}

/** Google OAuth client: the values saved in Settings win over config.php. */
function google_client_id(): string
{
    return setting('google_client_id') !== '' ? setting('google_client_id') : (string) cfg('google_client_id', '');
}

function google_client_secret(): string
{
    $saved = setting('google_client_secret');
    return $saved !== '' ? secret_open($saved) : (string) cfg('google_client_secret', '');
}

function registration_open(): bool
{
    return setting('allow_register', cfg('allow_register', true) ? '1' : '0') === '1';
}

/**
 * Short-lived store for answers from Google that are slow to fetch and change rarely (the list of
 * sitemaps, the list of properties). Kept in the meta table; null when missing or older than $ttl seconds.
 */
function cache_get(string $key, int $ttl): mixed
{
    $raw = val('SELECT v FROM meta WHERE k = ?', ['c:' . $key]);
    $box = $raw ? json_decode((string) $raw, true) : null;
    return is_array($box) && ($box['t'] ?? 0) > time() - $ttl ? $box['v'] : null;
}

function cache_set(string $key, mixed $value): void
{
    q('DELETE FROM meta WHERE k = ?', ['c:' . $key]);
    if ($value !== null) {
        q('INSERT INTO meta (k, v) VALUES (?, ?)', ['c:' . $key, json_encode(['t' => time(), 'v' => $value])]);
    }
}

/* ---------- output, URLs, session ---------- */

function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url(): string
{
    return rtrim((string) cfg('base_url', ''), '/');
}

function url(string $path = '/', array $query = []): string
{
    return base_url() . '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query), true, 302);
    exit;
}

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('bazseo');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => str_starts_with(base_url(), 'https://'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * PHP lets only one request at a time use a person's session. A request that keeps the session open while
 * it works (a scan batch takes several seconds) makes every other click of that person wait for it. So a
 * request takes what it needs from the session and lets go before doing anything slow. What was read stays
 * readable in $_SESSION; flash() opens the session again when it has something to store.
 */
function session_release(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(20));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals((string) ($_SESSION['csrf'] ?? ''), (string) ($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        exit('Phiên làm việc đã hết hạn. Hãy tải lại trang và thử lại.');
    }
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        session_boot(); // the session may have been released already
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    // A page request takes the message out when it starts (see route()), before releasing the session.
    if (array_key_exists('flash_taken', $GLOBALS)) {
        $f                      = $GLOBALS['flash_taken'];
        $GLOBALS['flash_taken'] = null;
        return $f;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $id   = (int) ($_SESSION['uid'] ?? 0);
        $user = $id ? row('SELECT * FROM users WHERE id = ?', [$id]) : null;
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('/login');
    }
    return $u;
}

/** A site the signed-in user owns, or a 404. Every site screen goes through this. */
function own_site(int $id): array
{
    $u    = require_login();
    $site = row('SELECT * FROM sites WHERE id = ? AND user_id = ?', [$id, $u['id']]);
    if (!$site) {
        http_response_code(404);
        exit('Không tìm thấy website này trong tài khoản của bạn.');
    }
    return $site;
}

/* ---------- secrets ---------- */

/** Secrets (Google tokens, the OAuth client secret) are stored encrypted with the app key from config.php. */
function secret_box(string $plain): string
{
    $key = hash('sha256', (string) cfg('app_key'), true);
    if (function_exists('sodium_crypto_secretbox')) {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 's1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
    }
    $iv  = random_bytes(12);
    $tag = '';
    $ct  = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return 'o1:' . base64_encode($iv . $tag . $ct);
}

function secret_open(string $boxed): string
{
    $key  = hash('sha256', (string) cfg('app_key'), true);
    $kind = substr($boxed, 0, 3);
    $raw  = base64_decode(in_array($kind, ['s1:', 'o1:'], true) ? substr($boxed, 3) : $boxed, true);
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }
    if ($kind === 'o1:') {
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }
    if (!function_exists('sodium_crypto_secretbox_open')) {
        return '';
    }
    $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
    return $plain === false ? '' : $plain;
}

/* ---------- small text helpers ---------- */

function norm_domain(string $input): string
{
    $input = strtolower(trim($input));
    $host  = parse_url(str_contains($input, '://') ? $input : 'https://' . $input, PHP_URL_HOST);
    $host  = is_string($host) ? preg_replace('/^www\./', '', $host) : '';
    return (is_string($host) && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$|^localhost$/', $host)) ? $host : '';
}

function short(string $s, int $n = 80): string
{
    return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1) . '…' : $s;
}

function fmt_date(?string $utc): string
{
    if (!$utc) {
        return '—';
    }
    $t = strtotime($utc . ' UTC');
    return $t ? gmdate('d/m/Y H:i', $t + 7 * 3600) : '—';
}
