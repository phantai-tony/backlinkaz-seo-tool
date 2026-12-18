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
    foreach (['pj_keywords', 'pj_tasks', 'pj_content'] as $t) {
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
