<?php
/**
 * Dự án SEO (v0.30.0): mỗi dự án gắn một website đã thêm vào tool, gom việc cần làm, danh sách content,
 * từ khóa theo dõi và chỉ số của website (lấy từ số liệu Search Console tool đã có).
 *
 * Thứ hạng từ khóa lấy miễn phí từ Search Console API (vị trí trung bình theo ngày của đúng câu truy vấn),
 * nên chỉ có cho website đã nối Search Console, và chỉ cho từ khóa website đã hiển thị trên Google.
 *
 * Bảng (APP_SCHEMA 31): pj_projects, pj_tasks, pj_content, pj_keywords, pj_rank. Giao diện ở app/views_projects.php.
 */
declare(strict_types=1);

const PJ_STATUS = [
    'active' => ['Đang chạy', 'good'],
    'paused' => ['Tạm dừng', 'warning'],
    'done'   => ['Đã kết thúc', 'muted'],
];
const PJ_TASK_STATUS = ['todo' => 'Cần làm', 'doing' => 'Đang làm', 'done' => 'Đã xong'];
const PJ_PRIO        = [1 => 'Cao', 2 => 'Vừa', 3 => 'Thấp'];
const PJ_RECUR       = ['' => 'Không lặp', 'daily' => 'Hằng ngày', 'weekly' => 'Hằng tuần', 'monthly' => 'Hằng tháng'];
const PJ_TASK_CATS   = ['tech' => 'Kỹ thuật', 'onpage' => 'Onpage', 'content' => 'Content', 'backlink' => 'Backlink & entity', 'report' => 'Báo cáo', 'other' => 'Khác'];
const PJ_CONTENT     = [
    'idea'      => ['Ý tưởng', 'muted'],
    'brief'     => ['Dàn ý', 'info'],
    'writing'   => ['Đang viết', 'info'],
    'review'    => ['Chờ duyệt', 'warning'],
    'published' => ['Đã đăng', 'good'],
    'refresh'   => ['Cần tối ưu lại', 'critical'],
];
const PJ_MAX_KEYWORDS = 500;  // từ khóa theo dõi tối đa mỗi dự án
const PJ_RANK_BACKFILL = 180; // số ngày lấy lần đầu cho từ khóa mới
const PJ_RANK_REFRESH  = 12;  // số ngày lấy lại mỗi ngày (Google chốt số liệu sau 2–3 ngày)
const PJ_REGEX_CHARS   = 3500; // độ dài tối đa của biểu thức lọc gửi Google trong một lần hỏi

function pj_schema(string $pk, string $tail): array
{
    // MySQL: so khớp từ khóa phân biệt dấu ("hút bể phốt" khác "hut be phot"); collation mặc định coi hai từ này là một
    $bin = str_contains($tail, 'InnoDB') ? ' COLLATE utf8mb4_bin' : '';
    return [
        "CREATE TABLE IF NOT EXISTS pj_projects (
            id $pk, user_id BIGINT NOT NULL, name VARCHAR(160) NOT NULL, site_id BIGINT NULL, customer VARCHAR(160) NOT NULL DEFAULT '',
            status VARCHAR(10) NOT NULL DEFAULT 'active', start_on DATE NULL, end_on DATE NULL, goal TEXT, note TEXT,
            rank_at DATETIME NULL, rank_error VARCHAR(250) NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS pj_tasks (
            id $pk, project_id BIGINT NOT NULL, title VARCHAR(250) NOT NULL, note TEXT, cat VARCHAR(12) NOT NULL DEFAULT 'other',
            status VARCHAR(8) NOT NULL DEFAULT 'todo', prio TINYINT NOT NULL DEFAULT 2, due_on DATE NULL, recur VARCHAR(8) NOT NULL DEFAULT '',
            done_at DATETIME NULL, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS pj_content (
            id $pk, project_id BIGINT NOT NULL, title VARCHAR(250) NOT NULL, keyword VARCHAR(250) NOT NULL DEFAULT '',
            url VARCHAR(700) NOT NULL DEFAULT '', status VARCHAR(10) NOT NULL DEFAULT 'idea', owner VARCHAR(80) NOT NULL DEFAULT '',
            due_on DATE NULL, published_on DATE NULL, note TEXT, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS pj_keywords (
            id $pk, project_id BIGINT NOT NULL, keyword VARCHAR(250) NOT NULL, kw_key VARCHAR(250)$bin NOT NULL, grp VARCHAR(80) NOT NULL DEFAULT '',
            target_url VARCHAR(700) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, synced_at DATETIME NULL,
            pos DOUBLE NULL, pos_prev DOUBLE NULL, best DOUBLE NULL, clicks28 INT NOT NULL DEFAULT 0, impr28 INT NOT NULL DEFAULT 0, seen_on DATE NULL)$tail",
        "CREATE TABLE IF NOT EXISTS pj_rank (
            kw_id BIGINT NOT NULL, day DATE NOT NULL, position DOUBLE NULL, clicks INT NOT NULL DEFAULT 0, impressions INT NOT NULL DEFAULT 0)$tail",
    ];
}

function pj_indexes(): array
{
    return [
        'pj_projects_user' => 'CREATE INDEX pj_projects_user ON pj_projects (user_id)',
        'pj_tasks_proj'    => 'CREATE INDEX pj_tasks_proj ON pj_tasks (project_id, status)',
        'pj_content_proj'  => 'CREATE INDEX pj_content_proj ON pj_content (project_id, status)',
        'pj_keywords_key'  => 'CREATE UNIQUE INDEX pj_keywords_key ON pj_keywords (project_id, kw_key)',
        'pj_rank_key'      => 'CREATE UNIQUE INDEX pj_rank_key ON pj_rank (kw_id, day)',
    ];
}

/* ---------- Ngày giờ (giờ Việt Nam) ---------- */

function pj_today(): string
{
    return gmdate('Y-m-d', time() + 7 * 3600);
}

/** Ngày dạng Y-m-d cộng / trừ $days ngày. */
function pj_day_add(string $day, int $days): string
{
    return gmdate('Y-m-d', (int) strtotime($day . ' UTC') + $days * 86400);
}

/** Số ngày từ $a tới $b (b - a). */
function pj_days_between(string $a, string $b): int
{
    return (int) round(((int) strtotime($b . ' UTC') - (int) strtotime($a . ' UTC')) / 86400);
}

/** Ngày nhập từ form (Y-m-d) hoặc null. */
function pj_date_in(mixed $v): ?string
{
    $v = trim((string) $v);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
}

function pj_d(?string $day, string $fmt = 'd/m/Y'): string
{
    return $day ? gmdate($fmt, (int) strtotime(substr($day, 0, 10) . ' UTC')) : '';
}

/* ---------- Dự án ---------- */

/** Dự án của người đang đăng nhập, hoặc 404. */
function own_project(int $id): array
{
    $u = require_login();
    $p = row('SELECT * FROM pj_projects WHERE id = ? AND user_id = ?', [$id, $u['id']]);
    if (!$p) {
        http_response_code(404);
        exit('Không tìm thấy dự án này trong tài khoản của bạn.');
    }
    return $p;
}

/** Website gắn với dự án (null khi chưa gắn hoặc website đã bị xóa). */
function pj_site(array $p): ?array
{
    return $p['site_id'] ? row('SELECT * FROM sites WHERE id = ? AND user_id = ?', [$p['site_id'], $p['user_id']]) : null;
}

function pj_has_gsc(?array $site): bool
{
    return $site && $site['google_account_id'] && $site['gsc_property'] !== '';
}

/** Xóa dự án và mọi dữ liệu của nó (không đụng website). */
function pj_delete(int $id): void
{
    $kw = array_map('intval', array_column(rows('SELECT id FROM pj_keywords WHERE project_id = ?', [$id]), 'id'));
    foreach (array_chunk($kw, 500) as $chunk) {
        q('DELETE FROM pj_rank WHERE kw_id IN (' . implode(',', $chunk) . ')');
    }
    foreach (rows('SELECT id FROM pj_comps WHERE project_id = ?', [$id]) as $c) {
        q('DELETE FROM pj_comp_pages WHERE comp_id = ?', [$c['id']]);
    }
    foreach (['pj_keywords', 'pj_tasks', 'pj_content', 'pj_phases', 'pj_costs', 'pj_links', 'pj_assets', 'pj_comps', 'pj_comp_snaps', 'pj_ai'] as $t) {
        q("DELETE FROM $t WHERE project_id = ?", [$id]);
    }
    q('DELETE FROM pj_projects WHERE id = ?', [$id]);
}

/* ---------- Chỉ số website (từ bảng gsc_days do việc nền gscdata lấy mỗi ngày) ---------- */

/**
 * Tổng 28 ngày gần nhất có số liệu và 28 ngày trước đó: clicks, impressions, ctr, position (bình quân theo lượt hiển thị).
 * Trả về ['cur' => [...], 'prev' => [...], 'last' => ngày cuối] hoặc null khi chưa có số liệu.
 */
function pj_gsc_totals(int $siteId, int $days = 28): ?array
{
    $last = (string) val('SELECT MAX(day) FROM gsc_days WHERE site_id = ?', [$siteId]);
    if ($last === '') {
        return null;
    }
    $sum = function (string $from, string $to) use ($siteId): array {
        $r  = row('SELECT SUM(clicks) c, SUM(impressions) i, SUM(position * impressions) pw, COUNT(*) n FROM gsc_days WHERE site_id = ? AND day BETWEEN ? AND ?', [$siteId, $from, $to]) ?? [];
        $c  = (int) ($r['c'] ?? 0);
        $i  = (int) ($r['i'] ?? 0);
        return ['clicks' => $c, 'impressions' => $i, 'ctr' => $i ? $c / $i : 0.0, 'position' => $i ? (float) $r['pw'] / $i : null, 'days' => (int) ($r['n'] ?? 0)];
    };
    $from = pj_day_add($last, -($days - 1));
    return ['cur' => $sum($from, $last), 'prev' => $sum(pj_day_add($from, -$days), pj_day_add($from, -1)), 'last' => $last];
}

/* ---------- Việc cần làm ---------- */

/** Ngày hạn kế tiếp của việc lặp lại: tính từ hạn cũ (hoặc hôm nay), luôn sau hôm nay. */
function pj_next_due(?string $due, string $recur): ?string
{
    if ($recur === '') {
        return null;
    }
    $today = pj_today();
    $d     = $due ?: $today;
    $step  = fn(string $x) => match ($recur) {
        'daily'   => pj_day_add($x, 1),
        'weekly'  => pj_day_add($x, 7),
        // Hằng tháng: cùng ngày tháng sau; tháng sau ngắn hơn thì lấy ngày cuối tháng (31/01 → 28/02)
        default   => (function (string $x): string {
            [$y, $m, $d] = array_map('intval', explode('-', $x));
            [$y, $m]     = $m === 12 ? [$y + 1, 1] : [$y, $m + 1];
            return sprintf('%04d-%02d-%02d', $y, $m, min($d, (int) gmdate('t', gmmktime(0, 0, 0, $m, 1, $y))));
        })($x),
    };
    $d = $step($d);
    while ($d <= $today) {
        $d = $step($d);
    }
    return $d;
}

/** Đổi trạng thái một việc. Việc lặp lại khi xong thì tạo việc kế tiếp. Trả về câu báo. */
function pj_task_set(array $task, string $status): string
{
    if (!isset(PJ_TASK_STATUS[$status]) || $task['status'] === $status) {
        return '';
    }
    q('UPDATE pj_tasks SET status = ?, done_at = ? WHERE id = ?', [$status, $status === 'done' ? now() : null, $task['id']]);
    if ($status === 'done' && $task['recur'] !== '') {
        $next = pj_next_due($task['due_on'], (string) $task['recur']);
        q('INSERT INTO pj_tasks (project_id, title, note, cat, status, prio, due_on, recur, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$task['project_id'], $task['title'], $task['note'], $task['cat'], 'todo', $task['prio'], $next, $task['recur'], now()]);
        return 'Đã xong. Việc lặp lại: đã tạo lần kế tiếp, hạn ' . pj_d($next) . '.';
    }
    return $status === 'done' ? 'Đã đánh dấu xong.' : 'Đã đổi trạng thái.';
}

/**
 * Bộ việc mẫu. Mỗi việc: [tên, nhóm, ưu tiên, hạn sau bao nhiêu ngày, lặp lại].
 * Gợi ý theo cách làm SEO thông thường; sửa, xóa từng việc sau khi thêm.
 */
function pj_templates(): array
{
    return [
        'start' => ['Khởi động dự án (2 tuần đầu)', [
            ['Nối Search Console và Google Analytics 4 cho website trong tool', 'tech', 1, 1, ''],
            ['Chạy audit toàn site, đánh dấu các lỗi mức cao cần sửa', 'tech', 1, 2, ''],
            ['Nghiên cứu từ khóa, chia cụm chủ đề và ý định tìm kiếm', 'content', 1, 4, ''],
            ['Chọn từ khóa chính và đưa vào theo dõi ở tab Từ khóa', 'content', 1, 5, ''],
            ['Phân tích 3–5 đối thủ đang đứng top 10 các từ khóa chính', 'other', 2, 7, ''],
            ['Chọn trang đích cho từng cụm từ khóa (tránh nhiều trang tranh một từ khóa)', 'onpage', 2, 8, ''],
            ['Lập danh sách content tháng đầu ở tab Content', 'content', 2, 10, ''],
            ['Chốt mục tiêu và mốc báo cáo với khách', 'report', 2, 14, ''],
        ]],
        'onpage' => ['Tối ưu onpage', [
            ['Sửa title, meta description, H1 của các trang đích chính', 'onpage', 1, 3, ''],
            ['Xử lý trang lỗi 4xx, chuỗi chuyển hướng, link nội bộ hỏng', 'tech', 1, 5, ''],
            ['Đo PageSpeed trang chủ và trang dịch vụ chính, sửa Core Web Vitals kém', 'tech', 2, 7, ''],
            ['Thêm schema phù hợp (Organization / LocalBusiness, Article, FAQ nếu hợp)', 'onpage', 2, 9, ''],
            ['Tăng link nội bộ trỏ về trang đích chính', 'onpage', 2, 10, ''],
            ['Gửi lại sitemap, theo dõi trang chưa index ở mục Nạp index', 'tech', 2, 12, ''],
        ]],
        'offpage' => ['Entity & backlink', [
            ['Tạo bộ social entity cho thương hiệu (fanpage, X, YouTube, Pinterest…)', 'backlink', 2, 7, ''],
            ['Lên danh sách bài PR / guest post, chốt anchor và trang đích', 'backlink', 2, 10, ''],
            ['Check index các link đã đặt bằng Check link & index', 'backlink', 2, 21, ''],
        ]],
        'recurring' => ['Việc định kỳ', [
            ['Xem thứ hạng từ khóa và lượt nhấp, ghi nhận biến động', 'report', 2, 7, 'weekly'],
            ['Check index backlink đã đặt trong tuần', 'backlink', 2, 7, 'weekly'],
            ['Cập nhật bài đang giảm traffic (xem tab Content, mục Cần chú ý)', 'content', 2, 30, 'monthly'],
            ['Báo cáo tháng cho khách', 'report', 1, 30, 'monthly'],
        ]],
    ];
}

/** Thêm một bộ việc mẫu vào dự án. Trả về số việc đã thêm. */
function pj_apply_template(int $projectId, string $key): int
{
    $tpl = pj_templates()[$key] ?? null;
    if (!$tpl) {
        return 0;
    }
    $today = pj_today();
    foreach ($tpl[1] as [$title, $cat, $prio, $after, $recur]) {
        q('INSERT INTO pj_tasks (project_id, title, note, cat, status, prio, due_on, recur, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$projectId, $title, '', $cat, 'todo', $prio, pj_day_add($today, $after), $recur, now()]);
    }
    return count($tpl[1]);
}

/* ---------- Content ---------- */

/** Số liệu Search Console và tình trạng index của các URL trong danh sách content: [hash => [...]]. */
function pj_content_metrics(?array $site, array $items): array
{
    if (!$site) {
        return [];
    }
    $hashes = [];
    foreach ($items as $c) {
        if ($c['url'] !== '') {
            $hashes[gd_hash((string) $c['url'])] = 1;
        }
    }
    if (!$hashes) {
        return [];
    }
    $out = [];
    foreach (array_chunk(array_keys($hashes), 400) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        foreach (rows("SELECT page_hash, clicks, impressions, position, clicks_prev, impr_prev FROM gsc_pages WHERE site_id = ? AND page_hash IN ($in)", array_merge([$site['id']], $chunk)) as $r) {
            $out[$r['page_hash']]['gsc'] = $r;
        }
        foreach (rows("SELECT url_hash, gsc_verdict, gsc_checked_at, indexable, crawled_at FROM urls WHERE site_id = ? AND url_hash IN ($in)", array_merge([$site['id']], $chunk)) as $r) {
            $out[$r['url_hash']]['url'] = $r;
        }
    }
    return $out;
}

/** Bài đã đăng đang giảm lượt nhấp: 28 ngày gần nhất thấp hơn 28 ngày trước ít nhất 30% (khi trước đó có từ 10 lượt nhấp). */
function pj_decay(?array $m): ?int
{
    $g = $m['gsc'] ?? null;
    if (!$g || (int) $g['clicks_prev'] < 10) {
        return null;
    }
    $drop = (int) round(100 * (1 - (int) $g['clicks'] / (int) $g['clicks_prev']));
    return $drop >= 30 ? $drop : null;
}

/* ---------- Từ khóa theo dõi ---------- */

/** Khóa so khớp với câu truy vấn của Search Console: chữ thường, gộp khoảng trắng. */
function pj_kw_key(string $kw): string
{
    $kw = mb_strtolower(trim($kw));
    if (class_exists('Normalizer')) {
        $kw = (string) Normalizer::normalize($kw, Normalizer::FORM_C);
    }
    return (string) preg_replace('/\s+/u', ' ', $kw);
}

/**
 * Thêm từ khóa từ các dòng "từ khóa | nhóm | URL mục tiêu" (nhóm và URL không bắt buộc).
 * Trả về [số đã thêm, số đã có, số bỏ vì vượt giới hạn].
 */
function pj_kw_add(int $projectId, array $lines, string $grp = '', string $target = ''): array
{
    $have  = array_flip(array_column(rows('SELECT kw_key FROM pj_keywords WHERE project_id = ?', [$projectId]), 'kw_key'));
    $room  = PJ_MAX_KEYWORDS - count($have);
    $added = $dup = $over = 0;
    foreach ($lines as $line) {
        $parts = array_map('trim', explode('|', (string) $line));
        $kw    = (string) preg_replace('/\s+/u', ' ', $parts[0] ?? '');
        if ($kw === '' || mb_strlen($kw) > 200) {
            continue;
        }
        $key = pj_kw_key($kw);
        if (isset($have[$key])) {
            $dup++;
            continue;
        }
        if ($room <= 0) {
            $over++;
            continue;
        }
        $g = short(($parts[1] ?? '') !== '' ? $parts[1] : $grp, 78);
        $t = ($parts[2] ?? '') !== '' ? $parts[2] : $target;
        $t = preg_match('#^https?://#i', $t) ? short($t, 690) : '';
        try {
            q('INSERT INTO pj_keywords (project_id, keyword, kw_key, grp, target_url, created_at) VALUES (?,?,?,?,?,?)', [$projectId, short($kw, 200), short($key, 200), $g, $t, now()]);
        } catch (PDOException $e) {
            $dup++; // đã có (khóa trùng ở cơ sở dữ liệu)
            continue;
        }
        $have[$key] = 1;
        $room--;
        $added++;
    }
    return [$added, $dup, $over];
}

function pj_kw_delete(int $projectId, array $ids): int
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) {
        return 0;
    }
    $own = array_map('intval', array_column(rows('SELECT id FROM pj_keywords WHERE project_id = ? AND id IN (' . implode(',', $ids) . ')', [$projectId]), 'id'));
    if ($own) {
        q('DELETE FROM pj_rank WHERE kw_id IN (' . implode(',', $own) . ')');
        q('DELETE FROM pj_keywords WHERE id IN (' . implode(',', $own) . ')');
    }
    return count($own);
}

/** Thoát ký tự đặc biệt cho biểu thức RE2 của Search Console. */
function pj_re_quote(string $s): string
{
    return (string) preg_replace('/[.\\\\+*?\[\]^$(){}=!<>|:\-#\/]/u', '\\\\$0', $s);
}

/** Chia từ khóa thành các nhóm sao cho biểu thức lọc của mỗi nhóm không quá PJ_REGEX_CHARS ký tự. [[khóa, …], …] */
function pj_kw_chunks(array $keys): array
{
    $out = [];
    $cur = [];
    $len = 12;
    foreach ($keys as $k) {
        $q = pj_re_quote($k);
        if ($cur && $len + strlen($q) + 1 > PJ_REGEX_CHARS) {
            $out[] = $cur;
            $cur   = [];
            $len   = 12;
        }
        $cur[] = $k;
        $len  += strlen($q) + 1;
    }
    if ($cur) {
        $out[] = $cur;
    }
    return $out;
}

/** Dự án cần lấy thứ hạng: có từ khóa, website đã nối Search Console, lần lấy trước đã quá 20 giờ (lỗi: 3 giờ). */
function pj_rank_due(array $p): bool
{
    if ($p['status'] === 'done' || !$p['site_id']) {
        return false;
    }
    if (!$p['rank_at']) {
        return true;
    }
    $age = time() - (int) strtotime($p['rank_at'] . ' UTC');
    return $age > ($p['rank_error'] ? 3 * 3600 : 20 * 3600) || (bool) val('SELECT id FROM pj_keywords WHERE project_id = ? AND synced_at IS NULL LIMIT 1', [$p['id']]);
}

/**
 * Lấy vị trí theo ngày của các từ khóa theo dõi từ Search Console (miễn phí). Từ khóa mới lấy PJ_RANK_BACKFILL ngày,
 * từ khóa đã có lấy lại PJ_RANK_REFRESH ngày gần nhất. Trả về [true|false, câu báo].
 */
function pj_rank_sync(array $p, int $seconds = 20): array
{
    $site = pj_site($p);
    if (!pj_has_gsc($site)) {
        q('UPDATE pj_projects SET rank_at = ?, rank_error = ? WHERE id = ?', [now(), 'Website chưa nối Search Console', $p['id']]);
        return [false, 'Website của dự án chưa nối Search Console, nên chưa lấy được thứ hạng.'];
    }
    $kws = rows('SELECT id, kw_key, synced_at FROM pj_keywords WHERE project_id = ?', [$p['id']]);
    if (!$kws) {
        q('UPDATE pj_projects SET rank_at = ?, rank_error = NULL WHERE id = ?', [now(), $p['id']]);
        return [true, 'Dự án chưa có từ khóa theo dõi.'];
    }
    $to    = pj_day_add(pj_today(), -1);
    $end   = microtime(true) + $seconds;
    $calls = 0;
    // Lần lượt: từ khóa chưa lấy lần nào (lấy dài), rồi từ khóa đã có (lấy ngắn)
    $groups = [
        [array_values(array_filter($kws, fn($k) => !$k['synced_at'])), PJ_RANK_BACKFILL],
        [array_values(array_filter($kws, fn($k) => (bool) $k['synced_at'])), PJ_RANK_REFRESH],
    ];
    foreach ($groups as [$list, $days]) {
        if (!$list) {
            continue;
        }
        $byKey = [];
        foreach ($list as $k) {
            $byKey[(string) $k['kw_key']] = (int) $k['id'];
        }
        $from = pj_day_add($to, -($days - 1));
        foreach (pj_kw_chunks(array_keys($byKey)) as $chunk) {
            if (microtime(true) > $end && $calls > 0) {
                return [true, 'Đã lấy một phần thứ hạng, phần còn lại lấy ở lượt sau.'];
            }
            $re   = '(?i)^(' . implode('|', array_map('pj_re_quote', $chunk)) . ')$';
            $rows = [];
            $row  = 0;
            do {
                [$got, $status] = Gsc::analytics((int) $site['google_account_id'], (string) $site['gsc_property'], [
                    'startDate' => $from, 'endDate' => $to, 'dimensions' => ['date', 'query'], 'type' => 'web', 'startRow' => $row,
                    'dimensionFilterGroups' => [['filters' => [['dimension' => 'query', 'operator' => 'includingRegex', 'expression' => $re]]]],
                ]);
                $calls++;
                if ($status !== 200) {
                    $msg = $status === 429 ? 'Google báo hết hạn mức tạm thời (429), thử lại sau.' : ($status === 401 || $status === 403 ? 'Google từ chối quyền đọc Search Console (' . $status . '). Kiểm tra lại kết nối Google của website.' : 'Google trả lỗi ' . $status . '.');
                    q('UPDATE pj_projects SET rank_at = ?, rank_error = ? WHERE id = ?', [now(), $msg, $p['id']]);
                    return [false, $msg];
                }
                $rows = array_merge($rows, $got);
                $row += 25000;
            } while (count($got) >= 25000 && $row < 200000);
            pj_rank_store($chunk, $byKey, $rows, $from, $to);
        }
    }
    pj_rank_cache((int) $p['id']);
    q('UPDATE pj_projects SET rank_at = ?, rank_error = NULL WHERE id = ?', [now(), $p['id']]);
    return [true, 'Đã cập nhật thứ hạng từ Search Console.'];
}

/** Ghi số liệu theo ngày của một nhóm từ khóa (thay số liệu cũ trong khoảng ngày đã hỏi). */
function pj_rank_store(array $chunk, array $byKey, array $rows, string $from, string $to): void
{
    $ids = array_map(fn($k) => $byKey[$k], $chunk);
    $agg = [];
    foreach ($rows as $r) {
        $day = (string) ($r['keys'][0] ?? '');
        $key = pj_kw_key((string) ($r['keys'][1] ?? ''));
        if (!isset($byKey[$key]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            continue;
        }
        $id = $byKey[$key];
        // Hai câu truy vấn chỉ khác chữ hoa / khoảng trắng: cộng lại, vị trí bình quân theo lượt hiển thị
        $a  = $agg[$id][$day] ?? [0, 0, 0.0];
        $im = (int) round((float) ($r['impressions'] ?? 0));
        $agg[$id][$day] = [$a[0] + (int) round((float) ($r['clicks'] ?? 0)), $a[1] + $im, $a[2] + (float) ($r['position'] ?? 0) * max(1, $im)];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('DELETE FROM pj_rank WHERE kw_id IN (' . implode(',', $ids) . ') AND day BETWEEN ? AND ?', [$from, $to]);
        foreach ($agg as $id => $days) {
            foreach ($days as $day => [$c, $i, $pw]) {
                q('INSERT INTO pj_rank (kw_id, day, position, clicks, impressions) VALUES (?,?,?,?,?)', [$id, $day, round($pw / max(1, $i), 2), $c, $i]);
            }
        }
        q('UPDATE pj_keywords SET synced_at = ? WHERE id IN (' . implode(',', $ids) . ')', [now()]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Tính lại số liệu tóm tắt của từng từ khóa từ pj_rank, theo ngày cuối có số liệu của cả dự án:
 * pos = vị trí bình quân 7 ngày cuối, pos_prev = 7 ngày trước đó, best = vị trí tốt nhất 90 ngày,
 * clicks28 / impr28 = tổng 28 ngày, seen_on = ngày cuối có lượt hiển thị.
 */
function pj_rank_cache(int $projectId): void
{
    $ids = array_map('intval', array_column(rows('SELECT id FROM pj_keywords WHERE project_id = ?', [$projectId]), 'id'));
    if (!$ids) {
        return;
    }
    $last = '';
    foreach (array_chunk($ids, 500) as $chunk) {
        $last = max($last, (string) val('SELECT MAX(day) FROM pj_rank WHERE kw_id IN (' . implode(',', $chunk) . ')'));
    }
    $sum = [];
    if ($last !== '') {
        $d7  = pj_day_add($last, -6);
        $d14 = pj_day_add($last, -13);
        $d28 = pj_day_add($last, -27);
        $d90 = pj_day_add($last, -89);
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', $chunk);
            foreach (rows("SELECT kw_id,
                    SUM(CASE WHEN day >= ? THEN position * impressions ELSE 0 END) pw7, SUM(CASE WHEN day >= ? THEN impressions ELSE 0 END) i7,
                    SUM(CASE WHEN day >= ? AND day < ? THEN position * impressions ELSE 0 END) pwp, SUM(CASE WHEN day >= ? AND day < ? THEN impressions ELSE 0 END) ip,
                    MIN(CASE WHEN day >= ? THEN position END) best,
                    SUM(CASE WHEN day >= ? THEN clicks ELSE 0 END) c28, SUM(CASE WHEN day >= ? THEN impressions ELSE 0 END) i28,
                    MAX(CASE WHEN impressions > 0 THEN day END) seen
                    FROM pj_rank WHERE kw_id IN ($in) GROUP BY kw_id", [$d7, $d7, $d14, $d7, $d14, $d7, $d90, $d28, $d28]) as $r) {
                $sum[(int) $r['kw_id']] = $r;
            }
        }
    }
    foreach ($ids as $id) {
        $r = $sum[$id] ?? null;
        q('UPDATE pj_keywords SET pos = ?, pos_prev = ?, best = ?, clicks28 = ?, impr28 = ?, seen_on = ? WHERE id = ?', [
            $r && (int) $r['i7'] > 0 ? round((float) $r['pw7'] / (int) $r['i7'], 1) : null,
            $r && (int) $r['ip'] > 0 ? round((float) $r['pwp'] / (int) $r['ip'], 1) : null,
            $r && $r['best'] !== null ? round((float) $r['best'], 1) : null,
            $r ? (int) $r['c28'] : 0, $r ? (int) $r['i28'] : 0, $r['seen'] ?? null, $id,
        ]);
    }
}

/** Cron: lấy thứ hạng cho các dự án tới lượt, trong khoảng $seconds giây. Trả về số dự án đã chạy. */
function pj_rank_run(int $seconds): int
{
    if ($seconds < 3) {
        return 0;
    }
    $end = time() + $seconds;
    $n   = 0;
    foreach (rows("SELECT * FROM pj_projects WHERE status <> 'done' AND site_id IS NOT NULL ORDER BY rank_at IS NOT NULL, rank_at") as $p) {
        if (time() >= $end) {
            break;
        }
        if (!pj_rank_due($p) || !val('SELECT id FROM pj_keywords WHERE project_id = ? LIMIT 1', [$p['id']])) {
            continue;
        }
        pj_rank_sync($p, max(3, $end - time()));
        $n++;
    }
    return $n;
}

/** Trang Google đang cho lên với từng từ khóa (28 ngày, bảng keywords của Search Console): [kw_key => [[page, impressions, position, clicks], …]]. */
function pj_kw_pages(int $siteId, array $keys): array
{
    $out = [];
    foreach (array_chunk(array_values(array_unique($keys)), 400) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        foreach (rows("SELECT keyword, page, impressions, position, clicks FROM keywords WHERE site_id = ? AND source = 'gsc' AND keyword IN ($in) ORDER BY impressions DESC", array_merge([$siteId], $chunk)) as $r) {
            $out[pj_kw_key((string) $r['keyword'])][] = $r;
        }
    }
    return $out;
}

/** Nhóm vị trí của một từ khóa: top3, top10, top30, far, none. */
function pj_pos_band(?float $pos): string
{
    return match (true) {
        $pos === null => 'none',
        $pos <= 3.5   => 'top3',
        $pos <= 10.5  => 'top10',
        $pos <= 30.5  => 'top30',
        default       => 'far',
    };
}

/* =====================================================================================================
 * v0.31.0: giai đoạn & KPI, chi phí, backlink & tài sản của dự án, kho site đặt link, báo cáo gửi khách.
 * Bảng (APP_SCHEMA 33): pj_phases, pj_costs, pj_links, pj_assets, pj_vendors; cột pj_tasks.phase_id, pj_projects.fee, pj_projects.report_token.
 * ===================================================================================================== */

const PJ_COST_CATS = [
    'backlink' => 'Backlink, guest post',
    'pr'       => 'Báo PR',
    'textlink' => 'Textlink báo',
    'entity'   => 'Entity, social',
    'content'  => 'Viết content',
    'tool'     => 'Công cụ, API',
    'labor'    => 'Nhân công',
    'other'    => 'Khác',
];
/** Loại backlink => [tên, hạng mục chi phí]. */
const PJ_LINK_KINDS = [
    'pr'       => ['Báo PR', 'pr'],
    'textlink' => ['Textlink báo', 'textlink'],
    'guest'    => ['Guest post', 'backlink'],
    'entity'   => ['Entity, social', 'entity'],
    'forum'    => ['Diễn đàn, hồ sơ', 'backlink'],
    'other'    => ['Khác', 'other'],
];
const PJ_ASSET_KINDS = ['social' => 'Tài khoản social / entity', 'domain' => 'Tên miền', 'hosting' => 'Hosting, VPS', 'tool' => 'Công cụ', 'doc' => 'Tài liệu', 'other' => 'Khác'];
const PJ_MAX_LINKS = 3000; // backlink tối đa mỗi dự án

function pj2_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS pj_phases (
            id $pk, project_id BIGINT NOT NULL, name VARCHAR(160) NOT NULL, start_on DATE NOT NULL, end_on DATE NOT NULL, budget BIGINT NULL,
            t_clicks INT NULL, t_top10 INT NULL, t_indexed INT NULL, t_content INT NULL, t_links INT NULL, note TEXT, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS pj_costs (
            id $pk, project_id BIGINT NOT NULL, spent_on DATE NOT NULL, cat VARCHAR(10) NOT NULL DEFAULT 'other', amount BIGINT NOT NULL DEFAULT 0,
            note VARCHAR(250) NOT NULL DEFAULT '', created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS pj_links (
            id $pk, project_id BIGINT NOT NULL, url VARCHAR(700) NOT NULL, url_hash CHAR(40) NOT NULL, source VARCHAR(190) NOT NULL DEFAULT '',
            kind VARCHAR(10) NOT NULL DEFAULT 'other', anchor VARCHAR(250) NOT NULL DEFAULT '', target_url VARCHAR(700) NOT NULL DEFAULT '',
            cost BIGINT NOT NULL DEFAULT 0, placed_on DATE NULL, note VARCHAR(250) NOT NULL DEFAULT '', created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS pj_assets (
            id $pk, project_id BIGINT NOT NULL, kind VARCHAR(10) NOT NULL DEFAULT 'other', name VARCHAR(190) NOT NULL, url VARCHAR(700) NOT NULL DEFAULT '',
            note VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS pj_vendors (
            id $pk, user_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, kind VARCHAR(10) NOT NULL DEFAULT 'other', price BIGINT NULL,
            contact VARCHAR(190) NOT NULL DEFAULT '', metrics VARCHAR(190) NOT NULL DEFAULT '', note VARCHAR(500) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$tail",
    ];
}

function pj2_columns(): array
{
    return [
        'ALTER TABLE pj_tasks ADD COLUMN phase_id BIGINT NULL',
        'ALTER TABLE pj_projects ADD COLUMN fee BIGINT NULL',
        'ALTER TABLE pj_projects ADD COLUMN report_token VARCHAR(32) NULL',
    ];
}

function pj2_indexes(): array
{
    return [
        'pj_phases_proj'  => 'CREATE INDEX pj_phases_proj ON pj_phases (project_id, start_on)',
        'pj_costs_proj'   => 'CREATE INDEX pj_costs_proj ON pj_costs (project_id, spent_on)',
        'pj_links_proj'   => 'CREATE UNIQUE INDEX pj_links_proj ON pj_links (project_id, url_hash)',
        'pj_links_source' => 'CREATE INDEX pj_links_source ON pj_links (source)',
        'pj_assets_proj'  => 'CREATE INDEX pj_assets_proj ON pj_assets (project_id)',
        'pj_vendors_key'  => 'CREATE UNIQUE INDEX pj_vendors_key ON pj_vendors (user_id, domain)',
        'pj_projects_rep' => 'CREATE UNIQUE INDEX pj_projects_rep ON pj_projects (report_token)',
    ];
}

/* ---------- Tiền ---------- */

/** Số tiền nhập tay: "1.500.000", "1500000", "1,5tr", "800k", "2 triệu". Trả về null khi trống hoặc không đọc được. */
function pj_money_in(mixed $v): ?int
{
    $s = mb_strtolower(trim((string) $v));
    if ($s === '') {
        return null;
    }
    $mult = 1;
    if (preg_match('/(tr|triệu|trieu|m)\s*$/u', $s)) {
        $mult = 1000000;
    } elseif (preg_match('/(k|nghìn|nghin|ngàn)\s*$/u', $s)) {
        $mult = 1000;
    }
    if ($mult > 1) {
        // "1,5tr", "1.5 triệu", "800k": một số thập phân rồi nhân
        return preg_match('/\d+(?:[.,]\d+)?/', $s, $m) ? (int) round((float) str_replace(',', '.', $m[0]) * $mult) : null;
    }
    $digits = (string) preg_replace('/\D/', '', $s); // "1.500.000" hoặc "1,500,000"
    return $digits === '' ? null : (int) $digits;
}

function pj_money(int|float|null $n, bool $unit = true): string
{
    return $n === null ? '–' : number_format((float) $n, 0, ',', '.') . ($unit ? ' đ' : '');
}

/** Số tiền gọn: 1,5 tr · 850 k. */
function pj_money_short(int|float|null $n): string
{
    if ($n === null) {
        return '–';
    }
    $a = abs((float) $n);
    return $a >= 1000000 ? rtrim(rtrim(number_format($n / 1000000, 1, ',', '.'), '0'), ',') . ' tr' : ($a >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1, ',', '.'), '0'), ',') . ' k' : number_format((float) $n, 0, ',', '.') . ' đ');
}

/* ---------- Giai đoạn ---------- */

function pj_phases(int $projectId): array
{
    return rows('SELECT * FROM pj_phases WHERE project_id = ? ORDER BY start_on, id', [$projectId]);
}

/** Giai đoạn đang chạy hôm nay (hoặc null). */
function pj_phase_now(array $phases): ?array
{
    $t = pj_today();
    foreach ($phases as $ph) {
        if ($ph['start_on'] <= $t && $ph['end_on'] >= $t) {
            return $ph;
        }
    }
    return null;
}

function pj_phase_state(array $ph): string
{
    $t = pj_today();
    return $ph['start_on'] > $t ? 'next' : ($ph['end_on'] < $t ? 'done' : 'now');
}

/** Vị trí bình quân (theo lượt hiển thị) của các từ khóa trong khoảng ngày: [kw_id => vị trí]. */
function pj_kw_pos_window(array $kwIds, string $from, string $to): array
{
    $out = [];
    foreach (array_chunk(array_map('intval', $kwIds), 500) as $chunk) {
        foreach (rows('SELECT kw_id, SUM(position * impressions) pw, SUM(impressions) i FROM pj_rank WHERE kw_id IN (' . implode(',', $chunk) . ') AND day BETWEEN ? AND ? GROUP BY kw_id', [$from, $to]) as $r) {
            if ((int) $r['i'] > 0) {
                $out[(int) $r['kw_id']] = (float) $r['pw'] / (int) $r['i'];
            }
        }
    }
    return $out;
}

/** Số trang Google đã index theo lần quét gần nhất trước một ngày (từ lịch sử quét của mục Website & audit). */
function pj_indexed_at(int $siteId, string $day): ?int
{
    $v = val("SELECT gsc_indexed FROM scans WHERE site_id = ? AND status = 'done' AND gsc_checked > 0 AND started_at <= ? ORDER BY started_at DESC LIMIT 1", [$siteId, $day . ' 23:59:59']);
    return $v === null ? null : (int) $v;
}

/** Tổng chi của dự án trong khoảng ngày: [tổng, [hạng mục => số tiền]] (gồm chi phí nhập tay và giá của backlink). */
function pj_spend(int $projectId, ?string $from = null, ?string $to = null): array
{
    $by  = [];
    $cw  = ($from ? ' AND spent_on >= ?' : '') . ($to ? ' AND spent_on <= ?' : '');
    $lw  = ($from ? ' AND COALESCE(placed_on, created_at) >= ?' : '') . ($to ? ' AND COALESCE(placed_on, created_at) <= ?' : '');
    $arg = array_values(array_filter([$from, $to]));
    foreach (rows("SELECT cat, SUM(amount) s FROM pj_costs WHERE project_id = ?$cw GROUP BY cat", array_merge([$projectId], $arg)) as $r) {
        $by[$r['cat']] = ($by[$r['cat']] ?? 0) + (int) $r['s'];
    }
    $larg = $to ? [$from, $to . ' 23:59:59'] : [$from];
    foreach (rows("SELECT kind, SUM(cost) s FROM pj_links WHERE project_id = ? AND cost > 0$lw GROUP BY kind", array_merge([$projectId], array_values(array_filter($larg)))) as $r) {
        $cat      = PJ_LINK_KINDS[$r['kind']][1] ?? 'other';
        $by[$cat] = ($by[$cat] ?? 0) + (int) $r['s'];
    }
    arsort($by);
    return [array_sum($by), $by];
}

/**
 * Kết quả một giai đoạn: mỗi chỉ số [nhãn, đầu kỳ, cuối kỳ (hoặc hiện tại), mục tiêu, kiểu].
 * Kiểu: 'up' (càng cao càng tốt), 'down' (vị trí: càng thấp càng tốt), 'count' (đếm trong kỳ, so với mục tiêu), 'money' (chi so với ngân sách).
 * Đầu kỳ: số liệu 28 ngày (vị trí từ khóa: 7 ngày) ngay trước ngày bắt đầu; cuối kỳ: tới ngày kết thúc, hoặc ngày có số liệu gần nhất khi giai đoạn chưa xong.
 */
function pj_phase_metrics(array $p, ?array $site, array $ph): array
{
    $S     = (string) $ph['start_on'];
    $Efull = (string) $ph['end_on'];
    $today = pj_today();
    $E     = min($Efull, pj_day_add($today, -1));
    $out   = [];
    $state = pj_phase_state($ph);
    if ($site && pj_has_gsc($site)) {
        $last = (string) val('SELECT MAX(day) FROM gsc_days WHERE site_id = ?', [$site['id']]);
        $Eg   = $last !== '' ? min($E, $last) : $E;
        $win  = function (string $from, string $to) use ($site): array {
            $r = row('SELECT SUM(clicks) c, SUM(impressions) i, SUM(position * impressions) pw, COUNT(*) n FROM gsc_days WHERE site_id = ? AND day BETWEEN ? AND ?', [$site['id'], $from, $to]) ?? [];
            return (int) ($r['n'] ?? 0) === 0 ? [null, null, null] : [(int) $r['c'], (int) $r['i'], (int) $r['i'] ? (float) $r['pw'] / (int) $r['i'] : null];
        };
        $a = $win(pj_day_add($S, -28), pj_day_add($S, -1));
        $b = $state === 'next' ? [null, null, null] : $win(pj_day_add($Eg, -27), $Eg);
        $out['clicks'] = ['Lượt nhấp / 28 ngày', $a[0], $b[0], $ph['t_clicks'] === null ? null : (int) $ph['t_clicks'], 'up'];
        $out['impr']   = ['Lượt hiển thị / 28 ngày', $a[1], $b[1], null, 'up'];
        $out['pos']    = ['Vị trí trung bình website', $a[2], $b[2], null, 'down'];
    }
    $kw = array_map('intval', array_column(rows('SELECT id FROM pj_keywords WHERE project_id = ?', [$p['id']]), 'id'));
    if ($kw) {
        $pa  = pj_kw_pos_window($kw, pj_day_add($S, -7), pj_day_add($S, -1));
        $pb  = $state === 'next' ? null : pj_kw_pos_window($kw, pj_day_add($E, -6), $E);
        $cnt = fn(?array $m, float $lim) => $m === null ? null : count(array_filter($m, fn($v) => $v <= $lim));
        $out['top10'] = ['Từ khóa top 10', $cnt($pa, 10.5), $cnt($pb, 10.5), $ph['t_top10'] === null ? null : (int) $ph['t_top10'], 'up'];
        $out['top3']  = ['Từ khóa top 3', $cnt($pa, 3.5), $cnt($pb, 3.5), null, 'up'];
    }
    if ($site) {
        $out['indexed'] = ['Trang đã index (theo lần quét)', pj_indexed_at((int) $site['id'], pj_day_add($S, -1)), $state === 'next' ? null : pj_indexed_at((int) $site['id'], $Efull), $ph['t_indexed'] === null ? null : (int) $ph['t_indexed'], 'up'];
    }
    $pub = (int) val('SELECT COUNT(*) FROM pj_content WHERE project_id = ? AND published_on BETWEEN ? AND ?', [$p['id'], $S, $Efull]);
    $out['content'] = ['Bài đăng trong kỳ', null, $pub, $ph['t_content'] === null ? null : (int) $ph['t_content'], 'count'];
    $lnk = (int) val('SELECT COUNT(*) FROM pj_links WHERE project_id = ? AND COALESCE(placed_on, created_at) BETWEEN ? AND ?', [$p['id'], $S, $Efull . ' 23:59:59']);
    $out['links'] = ['Backlink đặt trong kỳ', null, $lnk, $ph['t_links'] === null ? null : (int) $ph['t_links'], 'count'];
    $tk = row("SELECT COUNT(*) n, SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) d FROM pj_tasks WHERE project_id = ? AND phase_id = ?", [$p['id'], $ph['id']]) ?? [];
    $out['tasks'] = ['Việc của giai đoạn đã xong', null, (int) ($tk['d'] ?? 0), (int) ($tk['n'] ?? 0) ?: null, 'count'];
    [$spent] = pj_spend((int) $p['id'], $S, $Efull);
    $out['spend'] = ['Chi phí trong kỳ', null, $spent, $ph['budget'] === null ? null : (int) $ph['budget'], 'money'];
    return $out;
}

/** Mức đạt mục tiêu (0–100+), hoặc null khi không có mục tiêu. */
function pj_goal_pct(array $m): ?int
{
    [, $a, $b, $t, $kind] = $m;
    if ($t === null || $b === null || $kind === 'down') {
        return null;
    }
    if ($kind === 'money' || $kind === 'count') {
        return $t > 0 ? (int) round(100 * $b / $t) : null;
    }
    // Chỉ số tăng: tính theo phần tăng thêm khi đầu kỳ thấp hơn mục tiêu
    if ($a !== null && $t > $a) {
        return (int) round(100 * max(0, $b - $a) / ($t - $a));
    }
    return $t > 0 ? (int) round(100 * $b / $t) : null;
}

/* ---------- Backlink ---------- */

/** Tên miền nguồn của một link (bỏ www). */
function pj_source(string $url): string
{
    $h = strtolower((string) parse_url($url, PHP_URL_HOST));
    return (string) preg_replace('/^www\./', '', $h);
}

/** Kết quả check link & index gần nhất của các URL (trong mọi lô của người dùng): [mã link (như pj_links.url_hash) => lc_links row]. */
function pj_link_checks(int $userId, array $urls): array
{
    $hash = [];
    foreach ($urls as $u) {
        $n = lc_norm((string) $u);
        if ($n) {
            $hash[$n['hash']] = $n['hash'];
        }
    }
    if (!$hash) {
        return [];
    }
    $out = [];
    foreach (array_chunk(array_keys($hash), 400) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        foreach (rows("SELECT l.url_hash, l.verdict, l.last_checked_at, l.batch_id, l.link_found, l.link_rel FROM lc_links l JOIN lc_batches b ON b.id = l.batch_id WHERE b.user_id = ? AND l.url_hash IN ($in) ORDER BY l.last_checked_at", array_merge([$userId], $chunk)) as $r) {
            $out[$hash[$r['url_hash']]] = $r; // lần check sau ghi đè lần trước
        }
    }
    return $out;
}

/* =====================================================================================================
 * v0.32.0: đối thủ của dự án. Theo dõi sitemap (bài mới, bài bị gỡ) mỗi tuần, khoảng trống nội dung,
 * số liệu SE Ranking mỗi tháng (ref domain, backlink, điểm uy tín, traffic) của website và đối thủ.
 * Bảng (APP_SCHEMA 34): pj_comps, pj_comp_pages, pj_comp_snaps; cột pj_projects.comp_month, pj_projects.comp_batch.
 * ===================================================================================================== */

const PJ_MAX_COMPS      = 10;    // đối thủ tối đa mỗi dự án
const PJ_COMP_PAGES     = 5000;  // URL tối đa đọc từ sitemap của một đối thủ
const PJ_COMP_DAYS      = 7;     // đọc lại sitemap sau số ngày này
const PJ_TITLE_BASELINE = 400;   // số trang cũ tối đa mỗi đối thủ được mở để lấy tiêu đề (trang mới luôn được mở)
const PJ_SR_WANT        = 7;     // SR_LINKS | SR_TRAFFIC | SR_AUTH

function pj3_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS pj_comps (
            id $pk, project_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, note VARCHAR(250) NOT NULL DEFAULT '',
            sm_at DATETIME NULL, sm_error VARCHAR(250) NULL, sm_pages INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS pj_comp_pages (
            id $pk, comp_id BIGINT NOT NULL, url VARCHAR(700) NOT NULL, url_hash CHAR(40) NOT NULL, topic VARCHAR(300) NOT NULL DEFAULT '',
            title VARCHAR(300) NULL, title_at DATETIME NULL, first_seen DATETIME NOT NULL, last_seen DATETIME NOT NULL,
            baseline TINYINT NOT NULL DEFAULT 0, gone TINYINT NOT NULL DEFAULT 0, picked TINYINT NOT NULL DEFAULT 0)$tail",
        "CREATE TABLE IF NOT EXISTS pj_comp_snaps (
            id $pk, project_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, month CHAR(7) NOT NULL,
            refdomains BIGINT NULL, backlinks BIGINT NULL, da INT NULL, traffic BIGINT NULL, keywords BIGINT NULL, taken_at DATETIME NOT NULL)$tail",
    ];
}

function pj3_columns(): array
{
    return [
        'ALTER TABLE pj_projects ADD COLUMN comp_month CHAR(7) NULL',
        'ALTER TABLE pj_projects ADD COLUMN comp_batch BIGINT NULL',
    ];
}

function pj3_indexes(): array
{
    return [
        'pj_comps_proj'      => 'CREATE UNIQUE INDEX pj_comps_proj ON pj_comps (project_id, domain)',
        'pj_comp_pages_key'  => 'CREATE UNIQUE INDEX pj_comp_pages_key ON pj_comp_pages (comp_id, url_hash)',
        'pj_comp_pages_new'  => 'CREATE INDEX pj_comp_pages_new ON pj_comp_pages (comp_id, first_seen)',
        'pj_comp_snaps_key'  => 'CREATE UNIQUE INDEX pj_comp_snaps_key ON pj_comp_snaps (project_id, domain, month)',
    ];
}

/* ---------- Chủ đề của một trang ---------- */

const PJ_STOP = ['va', 'cua', 'cho', 'la', 'cac', 'nhung', 'voi', 'tai', 'o', 'de', 'khi', 'co', 'khong', 'the', 'nao', 'gi', 'bao', 'nhieu', 'mot', 'nhu', 'trong', 've', 'tu', 'den', 'duoc',
    'nay', 'do', 'thi', 'se', 'da', 'dang', 'rat', 'hay', 'hoac', 'cung', 'chi', 'nen', 'neu', 'vi', 'sao', 'lam', 'tren', 'duoi', 'sau', 'truoc', 'cach', 'top', 'tot', 'nhat', 'moi', 'nam',
    'bi', 'uy', 'tin', 're', 'nhanh', 'chong', 'chuyen', 'nghiep', 'chat', 'luong', 'dich', 'vu', 'html', 'htm', 'php', 'amp', 'www', 'com', 'vn', 'and', 'the', 'for', 'with', 'how', 'what', 'why', 'best', 'your', 'you', 'are', 'from', 'that', 'this', 'to', 'of', 'in', 'on', 'a', 'an', 'is', 'by', 'or'];

/** Các từ có nghĩa của một chuỗi (bỏ dấu, chữ thường, bỏ từ nối và số). */
function pj_tokens(string $s): array
{
    static $stop = null;
    $stop ??= array_flip(PJ_STOP);
    $out = [];
    foreach (explode(' ', gd_fold($s)) as $w) {
        if (strlen($w) >= 2 && !isset($stop[$w]) && !ctype_digit($w)) {
            $out[$w] = true;
        }
    }
    return array_keys($out);
}

/** Chủ đề đọc từ đường dẫn: đoạn cuối của đường dẫn, gạch nối thành khoảng trắng. */
function pj_slug_topic(string $url): string
{
    $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
    $last = $path === '' ? '' : (string) preg_replace('/\.(html?|php|aspx?)$/i', '', basename($path));
    $last = rawurldecode($last);
    $last = (string) preg_replace('/[-_+]+/', ' ', $last);
    $last = (string) preg_replace('/\b\d{4,}\b|\bp?\d+$/', ' ', $last); // mã số cuối đường dẫn (bai-viet-12345)
    return trim((string) preg_replace('/\s+/', ' ', $last));
}

/** Tiêu đề trang bỏ phần tên website ở cuối ("Bài viết | Tên web", "Bài viết - Tên web"). */
function pj_clean_title(string $t): string
{
    $t = trim(html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $p = preg_split('/\s+[|–—-]\s+/u', $t) ?: [$t];
    return trim(count($p) > 1 && mb_strlen($p[0]) >= 12 ? $p[0] : $t);
}

/** Đường dẫn không phải bài viết (chuyên mục, thẻ, trang phân trang, tác giả, tệp). */
function pj_skip_url(string $url): bool
{
    return (bool) preg_match('#/(tag|tags|category|categories|chuyen-muc|danh-muc|author|tac-gia|page|wp-content|feed|search|cart|checkout|my-account|lien-he|contact|gioi-thieu|about)(/|$)|\?|\.(jpe?g|png|gif|webp|pdf|zip)$#i', $url)
        || trim((string) parse_url($url, PHP_URL_PATH), '/') === '';
}

/* ---------- Đọc sitemap của đối thủ ---------- */

/** Đọc sitemap của một đối thủ: thêm URL mới, đánh dấu URL đã gỡ. Trả về [số URL mới, lỗi]. */
function pj_comp_scan(array $c): array
{
    $scheme = (string) cfg('pj_comp_scheme', 'https'); // chỉ đổi khi chạy thử với website giả lập
    $home   = $scheme . '://' . $c['domain'] . '/';
    $robots = Crawler::robots($home);
    $urls   = Crawler::sitemapUrls($home, $robots, PJ_COMP_PAGES);
    if (!$urls) {
        // Thử bản có www (một số website chỉ trả sitemap ở www.)
        $home2  = $scheme . '://www.' . $c['domain'] . '/';
        $robots = Crawler::robots($home2);
        $urls   = Crawler::sitemapUrls($home2, $robots, PJ_COMP_PAGES);
    }
    if (!$urls) {
        q('UPDATE pj_comps SET sm_at = ?, sm_error = ? WHERE id = ?', [now(), 'Không đọc được sitemap (đã thử robots.txt, /sitemap.xml, /sitemap_index.xml, /wp-sitemap.xml)', $c['id']]);
        return [0, 'nosm'];
    }
    $first = !$c['sm_at'] || !val('SELECT id FROM pj_comp_pages WHERE comp_id = ? LIMIT 1', [$c['id']]);
    $have  = [];
    foreach (rows('SELECT id, url_hash, gone FROM pj_comp_pages WHERE comp_id = ?', [$c['id']]) as $r) {
        $have[$r['url_hash']] = $r;
    }
    $seen = [];
    $new  = 0;
    $now  = now();
    db()->beginTransaction();
    foreach ($urls as $u) {
        if (pj_skip_url($u)) {
            continue;
        }
        $h        = sha1($u);
        $seen[$h] = true;
        if (isset($have[$h])) {
            if ((int) $have[$h]['gone']) {
                q('UPDATE pj_comp_pages SET gone = 0, last_seen = ? WHERE id = ?', [$now, $have[$h]['id']]);
            }
            continue;
        }
        q('INSERT INTO pj_comp_pages (comp_id, url, url_hash, topic, first_seen, last_seen, baseline) VALUES (?,?,?,?,?,?,?)', [$c['id'], short($u, 690), $h, short(pj_slug_topic($u), 290), $now, $now, $first ? 1 : 0]);
        $new++;
    }
    // URL không còn trong sitemap
    $gone = array_diff_key($have, $seen);
    foreach (array_chunk(array_map(fn($r) => (int) $r['id'], array_filter($gone, fn($r) => !(int) $r['gone'])), 500) as $chunk) {
        q('UPDATE pj_comp_pages SET gone = 1 WHERE id IN (' . implode(',', $chunk) . ')');
    }
    q('UPDATE pj_comp_pages SET last_seen = ? WHERE comp_id = ? AND gone = 0', [$now, $c['id']]);
    q('UPDATE pj_comps SET sm_at = ?, sm_error = NULL, sm_pages = ? WHERE id = ?', [$now, count($seen), $c['id']]);
    db()->commit();
    return [$first ? 0 : $new, ''];
}

/** Mở một trang của đối thủ để lấy tiêu đề (một trang mỗi lần gọi). */
function pj_comp_title(array $pg): void
{
    $res   = Http::get((string) $pg['url'], 400_000, 12);
    $title = '';
    if ($res['status'] === 200 && preg_match('#<title[^>]*>(.*?)</title>#is', (string) $res['body'], $m)) {
        $title = pj_clean_title(strip_tags($m[1]));
    }
    q('UPDATE pj_comp_pages SET title = ?, title_at = ? WHERE id = ?', [short($title, 290), now(), $pg['id']]);
}

/**
 * Cron: đọc sitemap đối thủ tới lượt (mỗi tuần), mở trang để lấy tiêu đề (trang mới trước, rồi tới trang cũ, tối đa
 * PJ_TITLE_BASELINE trang cũ mỗi đối thủ; mỗi trang cách nhau 1 giây), và tạo lô SE Ranking hằng tháng. Trả về số việc đã làm.
 */
function pj_comp_run(int $seconds): int
{
    if ($seconds < 3) {
        return 0;
    }
    $end = time() + $seconds;
    $n   = 0;
    $old = gmdate('Y-m-d H:i:s', time() - PJ_COMP_DAYS * 86400);
    foreach (rows("SELECT c.* FROM pj_comps c JOIN pj_projects p ON p.id = c.project_id WHERE p.status <> 'done' AND (c.sm_at IS NULL OR c.sm_at < ?) ORDER BY c.sm_at IS NOT NULL, c.sm_at LIMIT 3", [$old]) as $c) {
        if (time() >= $end - 2) {
            break;
        }
        pj_comp_scan($c);
        $n++;
    }
    while (time() < $end - 2) {
        $pg = row('SELECT g.id, g.url FROM pj_comp_pages g JOIN pj_comps c ON c.id = g.comp_id JOIN pj_projects p ON p.id = c.project_id
            WHERE p.status <> \'done\' AND g.title_at IS NULL AND g.gone = 0 AND (g.baseline = 0 OR (SELECT COUNT(*) FROM pj_comp_pages x WHERE x.comp_id = g.comp_id AND x.title_at IS NOT NULL) < ?)
            ORDER BY g.baseline, g.id DESC LIMIT 1', [PJ_TITLE_BASELINE]);
        if (!$pg) {
            break;
        }
        pj_comp_title($pg);
        $n++;
        usleep(1_000_000);
    }
    foreach (rows("SELECT * FROM pj_projects WHERE status <> 'done' AND id IN (SELECT project_id FROM pj_comps)") as $p) {
        pj_comp_month($p);
    }
    return $n;
}

/* ---------- Số liệu SE Ranking hằng tháng ---------- */

/** Tên miền đưa vào lô SE Ranking của dự án: website của dự án rồi các đối thủ. */
function pj_comp_domains(array $p): array
{
    $site = pj_site($p);
    $list = $site ? [(string) $site['domain']] : [];
    foreach (rows('SELECT domain FROM pj_comps WHERE project_id = ? ORDER BY id', [$p['id']]) as $c) {
        $list[] = (string) $c['domain'];
    }
    return array_values(array_unique($list));
}

/**
 * Mỗi tháng một lô SE Ranking cho website và đối thủ (dùng lại kết quả trong 30 ngày, không tốn credit lần nữa);
 * khi lô đã lấy xong thì chép số liệu vào pj_comp_snaps của tháng. $force: tạo ngay cả khi tháng này đã có lô.
 * Trả về câu báo lỗi, hoặc chuỗi rỗng.
 */
function pj_comp_month(array $p, bool $force = false, bool $create = true): string
{
    $month = substr(pj_today(), 0, 7);
    // Lô của tháng đã lấy xong: chép số liệu
    if ($p['comp_batch']) {
        $left = (int) val('SELECT COUNT(*) FROM sr_items WHERE batch_id = ? AND todo <> 0 AND error IS NULL', [$p['comp_batch']]);
        if ($left === 0) {
            $bm = (string) $p['comp_month'];
            foreach (rows('SELECT * FROM sr_items WHERE batch_id = ?', [$p['comp_batch']]) as $it) {
                if ($it['refdomains'] === null && $it['traffic'] === null && $it['da'] === null) {
                    continue;
                }
                q('DELETE FROM pj_comp_snaps WHERE project_id = ? AND domain = ? AND month = ?', [$p['id'], $it['domain'], $bm]);
                q('INSERT INTO pj_comp_snaps (project_id, domain, month, refdomains, backlinks, da, traffic, keywords, taken_at) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$p['id'], $it['domain'], $bm, $it['refdomains'], $it['backlinks'], $it['da'], $it['traffic'], $it['keywords'], now()]);
            }
        }
    }
    if (!$create || (!$force && $p['comp_month'] === $month) || !sr_enabled()) {
        return sr_enabled() ? '' : 'Chưa có tài khoản SE Ranking (Cài đặt SE Ranking).';
    }
    $domains = pj_comp_domains($p);
    if (!$domains) {
        return 'Dự án chưa có đối thủ.';
    }
    // Kiểm tra credit như khi tạo lô bằng tay (hàm này cũng chạy trong cron, nơi không nạp giao diện)
    $cost = 0;
    foreach ($domains as $d) {
        $cost += sr_cost(PJ_SR_WANT & ~sr_cached($d)[0]);
    }
    $left = sr_credits_left();
    $err  = $cost > sr_max_credits() ? 'Cần khoảng ' . lc_n($cost) . ' credit, vượt mức ' . lc_n(sr_max_credits()) . ' credit cho một lô (Cài đặt SE Ranking).'
        : ($left !== null && $cost > $left ? 'Cần khoảng ' . lc_n($cost) . ' credit nhưng các tài khoản SE Ranking chỉ còn ' . lc_n($left) . ' credit.' : '');
    if ($err !== '') {
        q('UPDATE pj_projects SET comp_month = ? WHERE id = ?', [$month, $p['id']]); // không thử lại cả tháng; bấm "Lấy số liệu ngay" sau khi xử lý
        return $err;
    }
    db()->beginTransaction();
    q('INSERT INTO sr_batches (user_id, name, note, want, created_at) VALUES (?,?,?,?,?)', [$p['user_id'], short('Đối thủ: ' . $p['name'] . ' · ' . pj_d($month . '-01', 'm/Y'), 150), 'Tạo tự động từ Dự án SEO', PJ_SR_WANT, now()]);
    $bid = (int) db()->lastInsertId();
    sr_add($bid, $domains, PJ_SR_WANT);
    q('UPDATE pj_projects SET comp_month = ?, comp_batch = ? WHERE id = ?', [$month, $bid, $p['id']]);
    db()->commit();
    return '';
}

/* ---------- Khoảng trống nội dung ---------- */

/**
 * Chủ đề đối thủ có mà website chưa có. So từ có nghĩa của tiêu đề (hoặc đường dẫn) từng trang đối thủ với tiêu đề,
 * đường dẫn các trang của website, danh sách content và từ khóa của dự án: một chủ đề coi là đã có khi có từ 60% số từ
 * của nó nằm trong một mục của website và thiếu không quá 1 từ. Chủ đề gần giống nhau ở nhiều đối thủ được gom lại.
 * Trả về [[chủ đề, số đối thủ, [trang…], ngày thấy đầu tiên], …], nhiều đối thủ trước.
 */
function pj_content_gap(array $p, int $limit = 150): array
{
    $site = pj_site($p);
    $ours = [];
    if ($site) {
        foreach (rows('SELECT url, title FROM urls WHERE site_id = ? LIMIT 20000', [$site['id']]) as $u) {
            $ours[] = pj_tokens((string) ($u['title'] ?? '') . ' ' . pj_slug_topic((string) $u['url']));
        }
    }
    foreach (rows('SELECT title, keyword FROM pj_content WHERE project_id = ?', [$p['id']]) as $c) {
        $ours[] = pj_tokens($c['title'] . ' ' . $c['keyword']);
    }
    foreach (rows('SELECT keyword FROM pj_keywords WHERE project_id = ?', [$p['id']]) as $k) {
        $ours[] = pj_tokens((string) $k['keyword']);
    }
    $index = [];
    foreach ($ours as $i => $toks) {
        foreach ($toks as $t) {
            $index[$t][] = $i;
        }
    }
    $groups = [];
    $comps  = array_column(rows('SELECT id, domain FROM pj_comps WHERE project_id = ?', [$p['id']]), 'domain', 'id');
    if (!$comps) {
        return [];
    }
    foreach (rows('SELECT * FROM pj_comp_pages WHERE comp_id IN (' . implode(',', array_map('intval', array_keys($comps))) . ') AND gone = 0 AND picked = 0', []) as $pg) {
        $text = (string) ($pg['title'] ?: $pg['topic']);
        $toks = pj_tokens($text);
        if (count($toks) < 2) {
            continue;
        }
        // Mục của website có nhiều từ chung nhất
        $hit = [];
        foreach ($toks as $t) {
            foreach ($index[$t] ?? [] as $i) {
                $hit[$i] = ($hit[$i] ?? 0) + 1;
            }
        }
        // Đã có khi một mục của website chứa từ 60% số từ của chủ đề và thiếu không quá 1 từ
        // (thiếu 2 từ trở lên thường là một địa danh, một loại dịch vụ khác: "hút bể phốt Hưng Nguyên")
        if ($hit && max($hit) / count($toks) >= 0.6 && count($toks) - max($hit) <= 1) {
            continue;
        }
        sort($toks);
        $gk = implode(' ', array_slice($toks, 0, 5));
        $groups[$gk] ??= ['topic' => $text, 'comps' => [], 'pages' => [], 'first' => $pg['first_seen']];
        $groups[$gk]['comps'][$comps[$pg['comp_id']]] = true;
        if (count($groups[$gk]['pages']) < 5) {
            $groups[$gk]['pages'][] = $pg;
        }
        $groups[$gk]['first'] = max($groups[$gk]['first'], $pg['first_seen']);
    }
    uasort($groups, fn($a, $b) => [count($b['comps']), $b['first']] <=> [count($a['comps']), $a['first']]);
    return array_slice(array_values($groups), 0, $limit);
}

/* =====================================================================================================
 * v0.34.0: thứ hạng thật từ Google qua Serper (dùng chung API key ở Cài đặt Serper của Check link & index).
 * Chỉ check từ khóa đánh dấu "quan trọng", mỗi tuần một lần, có trần credit mỗi tháng cho từng dự án.
 * Một lượt check trang 1 (10 kết quả) tốn 1 credit; độ sâu 20 hỏi thêm trang 2 khi không thấy website ở trang 1.
 * Bảng (APP_SCHEMA 36): pj_serp; cột pj_keywords.important, serp_pos, serp_prev, serp_url, serp_at, serp_top;
 * pj_projects.serp_on, serp_depth, serp_cap.
 * ===================================================================================================== */

const PJ_SERP_DAYS = 7; // check lại sau số ngày này

function pj4_schema(string $pk, string $tail): array
{
    return ["CREATE TABLE IF NOT EXISTS pj_serp (kw_id BIGINT NOT NULL, day DATE NOT NULL, pos INT NULL, url VARCHAR(700) NOT NULL DEFAULT '')$tail"];
}

function pj4_columns(bool $mysql): array
{
    return [
        'ALTER TABLE pj_keywords ADD COLUMN important TINYINT NOT NULL DEFAULT 0',
        'ALTER TABLE pj_keywords ADD COLUMN serp_pos INT NULL',
        'ALTER TABLE pj_keywords ADD COLUMN serp_prev INT NULL',
        "ALTER TABLE pj_keywords ADD COLUMN serp_url VARCHAR(700) NOT NULL DEFAULT ''",
        'ALTER TABLE pj_keywords ADD COLUMN serp_at DATETIME NULL',
        'ALTER TABLE pj_keywords ADD COLUMN serp_top ' . ($mysql ? 'MEDIUMTEXT' : 'TEXT') . ' NULL',
        'ALTER TABLE pj_projects ADD COLUMN serp_on TINYINT NOT NULL DEFAULT 0',
        'ALTER TABLE pj_projects ADD COLUMN serp_depth TINYINT NOT NULL DEFAULT 10',
        'ALTER TABLE pj_projects ADD COLUMN serp_cap INT NOT NULL DEFAULT 400',
    ];
}

function pj4_indexes(): array
{
    return ['pj_serp_key' => 'CREATE UNIQUE INDEX pj_serp_key ON pj_serp (kw_id, day)'];
}

/** Credit Serper dự án đã dùng trong tháng (giờ Việt Nam). */
function pj_serp_used(int $projectId): int
{
    return (int) gm_meta('serp:' . $projectId . ':' . substr(pj_today(), 0, 7));
}

function pj_serp_spend(int $projectId, int $credits): void
{
    $k = 'serp:' . $projectId . ':' . substr(pj_today(), 0, 7);
    gm_meta_set($k, (string) ((int) gm_meta($k) + $credits));
    lc_key_spend($credits);
}

/** Tên miền gốc gọn của một link (bỏ www). */
function pj_dom(string $url): string
{
    return (string) preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
}

/** Link thuộc website (cùng tên miền hoặc tên miền con của nó). */
function pj_is_site(string $url, string $domain): bool
{
    $h = pj_dom($url);
    return $h === $domain || str_ends_with($h, '.' . $domain);
}

/** Một trang kết quả Google qua Serper. Trả về [kết quả [[vị trí, link, tiêu đề], …], credit, lỗi, lỗi tài khoản]. */
function pj_serp_query(string $q, int $page): array
{
    $c = lc_cfg();
    if ($c['api_key'] === '') {
        return [[], 0, 'Chưa có API key Serper (Cài đặt Serper).', true];
    }
    $mock = (string) cfg('serper_mock_base', '');
    $ch   = curl_init($mock !== '' ? rtrim($mock, '/') . '/serper/search' : LC_SERPER_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER     => ['X-API-KEY: ' . $c['api_key'], 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode(['q' => $q, 'gl' => $c['gl'], 'hl' => $c['hl'], 'num' => 10, 'page' => $page], JSON_UNESCAPED_UNICODE),
    ]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $j = json_decode($body, true);
    if ($code !== 200 || !is_array($j) || isset($j['error'])) {
        $msg   = is_array($j) ? (string) ($j['message'] ?? (is_string($j['error'] ?? null) ? $j['error'] : '')) : '';
        $err   = $code ? 'Serper trả HTTP ' . $code . ($msg !== '' ? ': ' . $msg : '') : 'Không kết nối được Serper';
        $fatal = in_array($code, [401, 402, 403], true) || ($code === 400 && stripos($msg, 'credit') !== false);
        return [[], 0, short($err, 200), $fatal];
    }
    $out = [];
    foreach ((array) ($j['organic'] ?? []) as $i => $o) {
        if (is_array($o) && !empty($o['link'])) {
            $out[] = [($page - 1) * 10 + count($out) + 1, (string) $o['link'], short((string) ($o['title'] ?? ''), 200)]; // thứ tự trong trang kết quả
        }
    }
    return [$out, max(1, (int) ($j['credits'] ?? 1)), '', false];
}

/**
 * Check thứ hạng thật của một từ khóa: trang 1, và trang 2 khi độ sâu là 20 mà chưa thấy website.
 * Ghi vị trí (null = không có trong độ sâu đã check), URL, top 10 và lịch sử. Trả về [credit, lỗi, lỗi tài khoản].
 */
function pj_serp_check(array $p, array $k, string $domain): array
{
    $credits = 0;
    $pos     = null;
    $url     = '';
    $top     = [];
    for ($page = 1; $page <= ((int) $p['serp_depth'] >= 20 ? 2 : 1); $page++) {
        [$res, $cr, $err, $fatal] = pj_serp_query((string) $k['keyword'], $page);
        $credits += $cr;
        if ($err !== '') {
            if ($fatal && lc_key_failover($err) !== '') {
                [$res, $cr, $err, $fatal] = pj_serp_query((string) $k['keyword'], $page); // khóa Serper kế tiếp
                $credits += $cr;
            }
            if ($err !== '') {
                return [$credits, $err, $fatal];
            }
        }
        foreach ($res as [$rp, $link, $title]) {
            if ($page === 1) {
                $top[] = [$rp, pj_dom($link), $title, $link];
            }
            if ($pos === null && pj_is_site($link, $domain)) {
                [$pos, $url] = [$rp, $link];
            }
        }
        if ($pos !== null) {
            break;
        }
    }
    q('UPDATE pj_keywords SET serp_prev = serp_pos, serp_pos = ?, serp_url = ?, serp_at = ?, serp_top = ? WHERE id = ?', [$pos, short($url, 690), now(), json_encode(array_slice($top, 0, 10), JSON_UNESCAPED_UNICODE), $k['id']]);
    q('DELETE FROM pj_serp WHERE kw_id = ? AND day = ?', [$k['id'], pj_today()]);
    q('INSERT INTO pj_serp (kw_id, day, pos, url) VALUES (?,?,?,?)', [$k['id'], pj_today(), $pos, short($url, 690)]);
    return [$credits, '', false];
}

/** Check các từ khóa quan trọng tới lượt của một dự án, trong trần credit của tháng. Trả về [số từ khóa, credit, lỗi]. */
function pj_serp_project(array $p, int $seconds, bool $all = false): array
{
    $site = pj_site($p);
    if (!$site) {
        return [0, 0, 'Dự án chưa gắn website.'];
    }
    $old  = gmdate('Y-m-d H:i:s', time() - PJ_SERP_DAYS * 86400 + 3600);
    // $all (bấm "Check ngay"): mọi từ khóa quan trọng chưa check trong 1 giờ qua; cron: từ khóa quá PJ_SERP_DAYS ngày
    $kws  = rows('SELECT * FROM pj_keywords WHERE project_id = ? AND important = 1 AND (serp_at IS NULL OR serp_at < ?) ORDER BY serp_at IS NOT NULL, serp_at, id', [$p['id'], $all ? gmdate('Y-m-d H:i:s', time() - 3600) : $old]);
    $end  = time() + $seconds;
    $n    = $spent = 0;
    $per  = (int) $p['serp_depth'] >= 20 ? 2 : 1;
    foreach ($kws as $k) {
        if (time() >= $end) {
            break;
        }
        if (pj_serp_used((int) $p['id']) + $per > (int) $p['serp_cap']) {
            return [$n, $spent, 'Đã tới trần ' . lc_n((int) $p['serp_cap']) . ' credit Serper của tháng cho dự án này.'];
        }
        [$cr, $err, $fatal] = pj_serp_check($p, $k, (string) $site['domain']);
        if ($cr) {
            pj_serp_spend((int) $p['id'], $cr);
            $spent += $cr;
        }
        if ($err !== '') {
            return [$n, $spent, $err];
        }
        $n++;
    }
    return [$n, $spent, ''];
}

/** Cron: thứ hạng thật cho các dự án đã bật, trong khoảng $seconds giây. */
function pj_serp_run(int $seconds): int
{
    if ($seconds < 3 || lc_cfg()['api_key'] === '') {
        return 0;
    }
    $end = time() + $seconds;
    $n   = 0;
    foreach (rows("SELECT * FROM pj_projects WHERE status = 'active' AND serp_on = 1") as $p) {
        if (time() >= $end) {
            break;
        }
        [$done] = pj_serp_project($p, max(1, $end - time()));
        $n     += $done;
    }
    return $n;
}

/** Tên miền hay xuất hiện ở top 10 các từ khóa quan trọng: [tên miền => [số lần, vị trí trung bình, [từ khóa…]]]. */
function pj_serp_rivals(array $p): array
{
    $site = pj_site($p);
    $out  = [];
    foreach (rows('SELECT keyword, serp_top FROM pj_keywords WHERE project_id = ? AND important = 1 AND serp_top IS NOT NULL', [$p['id']]) as $k) {
        foreach ((array) json_decode((string) $k['serp_top'], true) as $r) {
            $d = (string) ($r[1] ?? '');
            // Bỏ website của dự án và các nền tảng lớn (mạng xã hội, sàn, bách khoa) không phải đối thủ trực tiếp
            if ($d === '' || ($site && pj_is_site('https://' . $d . '/', (string) $site['domain'])) || preg_match('/(^|\.)(facebook|youtube|tiktok|instagram|linkedin|pinterest|twitter|x|zalo|google|wikipedia|shopee|lazada|tiki|reddit|quora)\.(com|org|vn|me|com\.vn)$/', $d)) {
                continue;
            }
            $out[$d] ??= [0, 0, []];
            $out[$d][0]++;
            $out[$d][1] += (int) $r[0];
            $out[$d][2][] = (string) $k['keyword'];
        }
    }
    foreach ($out as &$v) {
        $v[1] = $v[1] / max(1, $v[0]);
    }
    unset($v);
    uasort($out, fn($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);
    return $out;
}
