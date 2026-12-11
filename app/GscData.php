<?php
/**
 * Số liệu Search Console cho phần audit: hiệu suất từng trang (28 ngày, 28 ngày trước đó, 90 ngày, 90 ngày trước đó),
 * Discover / Google News / tìm kiếm hình ảnh, từ khóa × trang, quốc gia, thiết bị, số liệu theo ngày (toàn site 16 tháng,
 * từng trang 180 ngày). Lấy bằng Search Analytics API mỗi ngày một lần (việc nền "gscdata", chia nhiều lượt).
 *
 * Bảng (APP_SCHEMA 15): gsc_pages, gsc_days, gsc_page_days, gsc_dims; url_links (link nội bộ giữa các trang đã quét),
 * url_changes (lịch sử thay đổi title / H1 / mô tả / nội dung giữa các lần quét). Cột mới ở urls: body_fold (nội dung chính
 * đã bỏ dấu, chữ thường, tối đa 20.000 ký tự), content_hash, first_seen, gsc_rich, gsc_rich_verdict.
 */
declare(strict_types=1);

const GSC_LAG_DAYS   = 3;      // Google chốt số liệu sau khoảng 2–3 ngày
const GSC_QUERY_CAP  = 50000;  // số dòng từ khóa × trang tối đa mỗi lần lấy
const GSC_DIMS_CAP   = 50000;  // số dòng trang × quốc gia tối đa
const GSC_PDAYS_CAP  = 300000; // số dòng trang × ngày tối đa (180 ngày)
const GSC_TEXT_CHARS = 20000;  // số ký tự nội dung lưu cho mỗi trang

function gd_schema(string $pk, string $tail): array
{
    $big = str_contains($tail, 'InnoDB') ? 'MEDIUMTEXT' : 'TEXT';
    return [
        "CREATE TABLE IF NOT EXISTS gsc_pages (
            id $pk, site_id BIGINT NOT NULL, page_hash CHAR(40) NOT NULL, page VARCHAR(700) NOT NULL,
            clicks INT NOT NULL DEFAULT 0, impressions INT NOT NULL DEFAULT 0, ctr DOUBLE NOT NULL DEFAULT 0, position DOUBLE NULL,
            clicks_prev INT NOT NULL DEFAULT 0, impr_prev INT NOT NULL DEFAULT 0, pos_prev DOUBLE NULL,
            clicks_90 INT NOT NULL DEFAULT 0, impr_90 INT NOT NULL DEFAULT 0, clicks_90p INT NOT NULL DEFAULT 0, impr_90p INT NOT NULL DEFAULT 0,
            disc_clicks INT NOT NULL DEFAULT 0, disc_impr INT NOT NULL DEFAULT 0, news_clicks INT NOT NULL DEFAULT 0, news_impr INT NOT NULL DEFAULT 0,
            img_clicks INT NOT NULL DEFAULT 0, img_impr INT NOT NULL DEFAULT 0, first_day DATE NULL, first_click_day DATE NULL)$tail",
        "CREATE TABLE IF NOT EXISTS gsc_days (
            site_id BIGINT NOT NULL, day DATE NOT NULL, clicks INT NOT NULL DEFAULT 0, impressions INT NOT NULL DEFAULT 0, ctr DOUBLE NOT NULL DEFAULT 0, position DOUBLE NULL)$tail",
        "CREATE TABLE IF NOT EXISTS gsc_page_days (
            site_id BIGINT NOT NULL, page_hash CHAR(40) NOT NULL, day DATE NOT NULL, clicks INT NOT NULL DEFAULT 0, impressions INT NOT NULL DEFAULT 0, position DOUBLE NULL)$tail",
        "CREATE TABLE IF NOT EXISTS gsc_dims (
            site_id BIGINT NOT NULL, page_hash CHAR(40) NOT NULL DEFAULT '', dim VARCHAR(8) NOT NULL, val VARCHAR(40) NOT NULL,
            clicks INT NOT NULL DEFAULT 0, impressions INT NOT NULL DEFAULT 0, position DOUBLE NULL)$tail",
        "CREATE TABLE IF NOT EXISTS url_links (site_id BIGINT NOT NULL, from_id BIGINT NOT NULL, to_id BIGINT NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS url_changes (
            id $pk, site_id BIGINT NOT NULL, url_id BIGINT NOT NULL, changed_at DATETIME NOT NULL, what VARCHAR(12) NOT NULL,
            old_val VARCHAR(250) NOT NULL DEFAULT '', new_val VARCHAR(250) NOT NULL DEFAULT '')$tail",
    ];
}

function gd_columns(bool $mysql): array
{
    return [
        'ALTER TABLE urls ADD COLUMN body_fold ' . ($mysql ? 'MEDIUMTEXT' : 'TEXT') . ' NULL',
        'ALTER TABLE urls ADD COLUMN content_hash CHAR(32) NULL',
        'ALTER TABLE urls ADD COLUMN first_seen DATETIME NULL',
        'ALTER TABLE urls ADD COLUMN gsc_rich TEXT NULL',
        'ALTER TABLE urls ADD COLUMN gsc_rich_verdict VARCHAR(20) NULL',
        'ALTER TABLE sites ADD COLUMN gsc_sync TEXT NULL',
        'ALTER TABLE sites ADD COLUMN gsc_data_at DATETIME NULL',
    ];
}

function gd_indexes(): array
{
    return [
        'gsc_pages_key'     => 'CREATE UNIQUE INDEX gsc_pages_key ON gsc_pages (site_id, page_hash)',
        'gsc_days_key'      => 'CREATE UNIQUE INDEX gsc_days_key ON gsc_days (site_id, day)',
        'gsc_page_days_key' => 'CREATE INDEX gsc_page_days_key ON gsc_page_days (site_id, page_hash, day)',
        'gsc_dims_key'      => 'CREATE INDEX gsc_dims_key ON gsc_dims (site_id, dim, page_hash)',
        'url_links_to'      => 'CREATE INDEX url_links_to ON url_links (site_id, to_id)',
        'url_links_from'    => 'CREATE INDEX url_links_from ON url_links (site_id, from_id)',
        'url_changes_url'   => 'CREATE INDEX url_changes_url ON url_changes (site_id, url_id, id)',
    ];
}

/* ---------- Chữ: bỏ dấu tiếng Việt, chữ thường ---------- */

/** "Hút Bể Phốt Nghệ An" -> "hut be phot nghe an": để so từ khóa (người tìm hay gõ không dấu) với nội dung. */
function gd_fold(string $s): string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        $groups = [
            'a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ', 'o' => 'òóọỏõôồốộổỗơờớợởỡ',
            'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ', 'd' => 'đ',
        ];
        foreach ($groups as $to => $chars) {
            foreach (mb_str_split($chars) as $c) {
                $map[$c] = $to;
            }
        }
    }
    $s = mb_strtolower($s, 'UTF-8');
    if (class_exists('Normalizer')) {
        $s = (string) Normalizer::normalize($s, Normalizer::FORM_C);
    }
    $s = strtr($s, $map);
    $s = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
    return trim((string) preg_replace('/\s+/', ' ', $s));
}

/* ---------- Khoảng ngày ---------- */

/** Ngày cuối có số liệu đầy đủ và các khoảng: [tên => [từ, đến]]. */
function gd_ranges(): array
{
    $end = time() - GSC_LAG_DAYS * 86400;
    $d   = fn(int $daysBack) => gmdate('Y-m-d', $end - $daysBack * 86400);
    return [
        'cur'  => [$d(27), $d(0)],
        'prev' => [$d(55), $d(28)],
        'q90'  => [$d(89), $d(0)],
        'q90p' => [$d(179), $d(90)],
        'd180' => [$d(179), $d(0)],
        'm16'  => [$d(485), $d(0)],
    ];
}

/* ---------- Đồng bộ (việc nền gscdata) ---------- */

/**
 * Các bước lấy số liệu, theo thứ tự. Mỗi bước: [khoảng ngày, chiều, loại tìm kiếm, số dòng tối đa].
 * Bước có nhiều trang kết quả (25.000 dòng / lần) được hỏi tiếp ở lượt sau.
 */
function gd_steps(): array
{
    return [
        'days'  => ['m16', ['date'], 'web', 1000],
        'cur'   => ['cur', ['page'], 'web', 100000],
        'prev'  => ['prev', ['page'], 'web', 100000],
        'q90'   => ['q90', ['page'], 'web', 100000],
        'q90p'  => ['q90p', ['page'], 'web', 100000],
        'disc'  => ['cur', ['page'], 'discover', 25000],
        'news'  => ['cur', ['page'], 'googleNews', 25000],
        'img'   => ['cur', ['page'], 'image', 25000],
        'query' => ['cur', ['query', 'page'], 'web', GSC_QUERY_CAP],
        'sdev'  => ['cur', ['device'], 'web', 10],
        'sctry' => ['cur', ['country'], 'web', 300],
        'pdev'  => ['cur', ['page', 'device'], 'web', GSC_DIMS_CAP],
        'pctry' => ['cur', ['page', 'country'], 'web', GSC_DIMS_CAP],
        'pdays' => ['d180', ['page', 'date'], 'web', GSC_PDAYS_CAP],
    ];
}

function gd_state(array $site): array
{
    $s = json_decode((string) ($site['gsc_sync'] ?? ''), true);
    return is_array($s) ? $s + ['step' => '', 'row' => 0, 'ranges' => [], 'error' => ''] : ['step' => '', 'row' => 0, 'ranges' => [], 'error' => ''];
}

function gd_state_save(int $siteId, array $s): void
{
    q('UPDATE sites SET gsc_sync = ? WHERE id = ?', [json_encode($s), $siteId]);
}

/** Đang cần lấy lại (chưa có, hoặc số liệu cũ hơn 1 ngày)? */
function gd_due(array $site): bool
{
    return $site['google_account_id'] && $site['gsc_property'] !== '' && (!$site['gsc_data_at'] || strtotime($site['gsc_data_at'] . ' UTC') < time() - 86400 || gd_state($site)['step'] !== '');
}

function gd_hash(string $page): string
{
    return sha1(Http::clean($page));
}

/**
 * Một lượt đồng bộ: chạy các bước trong khoảng $seconds giây. Trả về ['again'|'done', ghi chú].
 * Lần đầu (step rỗng) bắt đầu từ bước "days" với các khoảng ngày cố định cho cả lượt.
 */
function gd_sync(array $site, int $seconds = 8): array
{
    $siteId = (int) $site['id'];
    $acc    = (int) $site['google_account_id'];
    $prop   = (string) $site['gsc_property'];
    $st     = gd_state($site);
    $steps  = gd_steps();
    $names  = array_keys($steps);
    if ($st['step'] === '' || !isset($steps[$st['step']])) {
        $st = ['step' => $names[0], 'row' => 0, 'ranges' => gd_ranges(), 'error' => '', 'started' => now()];
    }
    $end = microtime(true) + $seconds;
    while (microtime(true) < $end) {
        [$range, $dims, $type, $cap] = $steps[$st['step']];
        [$from, $to] = $st['ranges'][$range];
        $body = ['startDate' => $from, 'endDate' => $to, 'dimensions' => $dims, 'type' => $type, 'startRow' => (int) $st['row']];
        [$rows, $status] = Gsc::analytics($acc, $prop, $body);
        if ($status !== 200) {
            if ($type !== 'web' && in_array($status, [400, 403], true)) {
                $rows = []; // property không có loại tìm kiếm này (ví dụ Discover): bỏ qua bước
            } else {
                $st['error'] = 'Google trả lỗi ' . $status . ' ở bước ' . $st['step'];
                gd_state_save($siteId, $st);
                return ['again', $st['error'], $status === 429 ? 600 : 1800];
            }
        }
        gd_store($siteId, $st['step'], $rows, (int) $st['row'] === 0);
        $more = count($rows) >= 25000 && (int) $st['row'] + 25000 < $cap;
        if ($more) {
            $st['row'] = (int) $st['row'] + 25000;
        } else {
            gd_finish_step($siteId, $st['step']);
            $i = array_search($st['step'], $names, true);
            if ($i === count($names) - 1) {
                gd_state_save($siteId, ['step' => '', 'row' => 0, 'ranges' => [], 'error' => '']);
                q('UPDATE sites SET gsc_data_at = ?, last_gsc_at = ? WHERE id = ?', [now(), now(), $siteId]);
                return ['done', 'Đã lấy số liệu Search Console'];
            }
            $st['step'] = $names[$i + 1];
            $st['row']  = 0;
        }
        gd_state_save($siteId, $st);
    }
    return ['again', 'Đang lấy số liệu Search Console: ' . $st['step'], 0];
}

/** Ghi các dòng của một bước. $first: lần hỏi đầu của bước (xóa số liệu cũ của bước đó trước). */
function gd_store(int $siteId, string $step, array $rows, bool $first): void
{
    $num = fn(array $r, string $k) => (int) round((float) ($r[$k] ?? 0));
    $pos = fn(array $r) => isset($r['position']) ? round((float) $r['position'], 2) : null;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        switch ($step) {
            case 'days':
                q('DELETE FROM gsc_days WHERE site_id = ?', [$siteId]);
                foreach ($rows as $r) {
                    q('INSERT INTO gsc_days (site_id, day, clicks, impressions, ctr, position) VALUES (?,?,?,?,?,?)', [$siteId, $r['keys'][0], $num($r, 'clicks'), $num($r, 'impressions'), round((float) ($r['ctr'] ?? 0), 5), $pos($r)]);
                }
                break;
            case 'cur':
                if ($first) {
                    q('DELETE FROM gsc_pages WHERE site_id = ?', [$siteId]);
                }
                foreach ($rows as $r) {
                    $page = (string) $r['keys'][0];
                    q('INSERT INTO gsc_pages (site_id, page_hash, page, clicks, impressions, ctr, position) VALUES (?,?,?,?,?,?,?)',
                        [$siteId, gd_hash($page), short($page, 690), $num($r, 'clicks'), $num($r, 'impressions'), round((float) ($r['ctr'] ?? 0), 5), $pos($r)]);
                }
                break;
            case 'prev': case 'q90': case 'q90p': case 'disc': case 'news': case 'img':
                $cols = ['prev' => ['clicks_prev', 'impr_prev', 'pos_prev'], 'q90' => ['clicks_90', 'impr_90', null], 'q90p' => ['clicks_90p', 'impr_90p', null],
                    'disc' => ['disc_clicks', 'disc_impr', null], 'news' => ['news_clicks', 'news_impr', null], 'img' => ['img_clicks', 'img_impr', null]][$step];
                $have = array_flip(array_column(rows('SELECT page_hash FROM gsc_pages WHERE site_id = ?', [$siteId]), 'page_hash'));
                foreach ($rows as $r) {
                    $page = (string) $r['keys'][0];
                    $h    = gd_hash($page);
                    if (!isset($have[$h])) {
                        q('INSERT INTO gsc_pages (site_id, page_hash, page) VALUES (?,?,?)', [$siteId, $h, short($page, 690)]);
                        $have[$h] = 1;
                    }
                    q('UPDATE gsc_pages SET ' . $cols[0] . ' = ?, ' . $cols[1] . ' = ?' . ($cols[2] ? ', ' . $cols[2] . ' = ' . ($pos($r) === null ? 'NULL' : (float) $pos($r)) : '') . ' WHERE site_id = ? AND page_hash = ?',
                        [$num($r, 'clicks'), $num($r, 'impressions'), $siteId, $h]);
                }
                break;
            case 'query':
                if ($first) {
                    q("DELETE FROM keywords WHERE site_id = ? AND source = 'gsc'", [$siteId]);
                }
                foreach ($rows as $r) {
                    [$kw, $page] = [(string) ($r['keys'][0] ?? ''), (string) ($r['keys'][1] ?? '')];
                    if ($kw === '') {
                        continue;
                    }
                    q("INSERT INTO keywords (site_id, keyword, kw_hash, source, clicks, impressions, position, ctr, page, updated_at) VALUES (?,?,?,'gsc',?,?,?,?,?,?)",
                        [$siteId, short($kw, 250), sha1(mb_strtolower($kw) . '|' . $page), $num($r, 'clicks'), $num($r, 'impressions'), $pos($r), round((float) ($r['ctr'] ?? 0), 4), short($page, 690), now()]);
                }
                break;
            case 'sdev': case 'sctry': case 'pdev': case 'pctry':
                $dim  = in_array($step, ['sdev', 'pdev'], true) ? 'device' : 'country';
                $site = $step[0] === 's';
                if ($first) {
                    q('DELETE FROM gsc_dims WHERE site_id = ? AND dim = ? AND ' . ($site ? "page_hash = ''" : "page_hash <> ''"), [$siteId, $dim]);
                }
                foreach ($rows as $r) {
                    $page = $site ? '' : gd_hash((string) $r['keys'][0]);
                    $val  = strtolower((string) ($site ? $r['keys'][0] : $r['keys'][1]));
                    q('INSERT INTO gsc_dims (site_id, page_hash, dim, val, clicks, impressions, position) VALUES (?,?,?,?,?,?,?)', [$siteId, $page, $dim, substr($val, 0, 40), $num($r, 'clicks'), $num($r, 'impressions'), $pos($r)]);
                }
                break;
            case 'pdays':
                if ($first) {
                    q('DELETE FROM gsc_page_days WHERE site_id = ?', [$siteId]);
                }
                foreach ($rows as $r) {
                    q('INSERT INTO gsc_page_days (site_id, page_hash, day, clicks, impressions, position) VALUES (?,?,?,?,?,?)', [$siteId, gd_hash((string) $r['keys'][0]), $r['keys'][1], $num($r, 'clicks'), $num($r, 'impressions'), $pos($r)]);
                }
                break;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Việc sau khi xong một bước: ngày có lượt hiển thị / lượt nhấp đầu tiên của từng trang (trong 180 ngày). */
function gd_finish_step(int $siteId, string $step): void
{
    if ($step !== 'pdays') {
        return;
    }
    $first = [];
    foreach (rows('SELECT page_hash, MIN(day) d, MIN(CASE WHEN clicks > 0 THEN day END) c FROM gsc_page_days WHERE site_id = ? GROUP BY page_hash', [$siteId]) as $r) {
        $first[$r['page_hash']] = [$r['d'], $r['c']];
    }
    $start = (string) val('SELECT MIN(day) FROM gsc_page_days WHERE site_id = ?', [$siteId]);
    foreach ($first as $h => [$d, $c]) {
        // Trang có số liệu ngay từ ngày đầu của khoảng 180 ngày đã có traffic từ trước: không biết ngày đầu tiên
        q('UPDATE gsc_pages SET first_day = ?, first_click_day = ? WHERE site_id = ? AND page_hash = ?', [$d === $start ? null : $d, $d === $start ? null : $c, $siteId, $h]);
    }
}

/* ---------- Nội dung, link nội bộ, lịch sử thay đổi (gọi khi quét trang) ---------- */

/**
 * Ghi lại những gì đổi so với lần quét trước (title, H1, mô tả, nội dung) trước khi ghi đè. $old: dòng urls cũ, $p: kết quả Crawler::page.
 * Trả về content_hash mới.
 */
function gd_track_changes(int $siteId, array $old, array $p): ?string
{
    $fold = $p['text'] ?? '';
    $hash = $fold !== '' ? md5((string) preg_replace('/\d+/', '', $fold)) : null;
    if (($old['title'] ?? null) === null || ($old['title'] === '' && ($old['content_hash'] ?? null) === null)) {
        return $hash; // trang mới, chưa có gì để so
    }
    $add = function (string $what, string $a, string $b) use ($siteId, $old) {
        q('INSERT INTO url_changes (site_id, url_id, changed_at, what, old_val, new_val) VALUES (?,?,?,?,?,?)', [$siteId, $old['id'], now(), $what, short($a, 240), short($b, 240)]);
    };
    foreach (['title' => 'title', 'h1' => 'h1', 'description' => 'desc'] as $k => $what) {
        if ((string) $p[$k] !== '' && trim((string) $old[$k]) !== trim((string) $p[$k])) {
            $add($what, (string) $old[$k], (string) $p[$k]);
        }
    }
    if ($hash !== null && ($old['content_hash'] ?? null) !== null && $old['content_hash'] !== $hash) {
        $d = (int) $p['words'] - (int) $old['words'];
        $add('content', (string) (int) $old['words'] . ' từ', (int) $p['words'] . ' từ (' . ($d >= 0 ? '+' : '') . $d . ')');
    }
    return $hash;
}

/** Link nội bộ của một trang: thay danh sách cũ. */
function gd_save_links(int $siteId, int $fromId, array $toIds): void
{
    q('DELETE FROM url_links WHERE site_id = ? AND from_id = ?', [$siteId, $fromId]);
    foreach (array_unique($toIds) as $to) {
        q('INSERT INTO url_links (site_id, from_id, to_id) VALUES (?,?,?)', [$siteId, $fromId, $to]);
    }
}

/** Xóa toàn bộ số liệu Search Console của một website (gỡ kết nối / xóa website). */
function gd_clear(int $siteId): void
{
    foreach (['gsc_pages', 'gsc_days', 'gsc_page_days', 'gsc_dims'] as $t) {
        q("DELETE FROM $t WHERE site_id = ?", [$siteId]);
    }
    q("UPDATE sites SET gsc_sync = NULL, gsc_data_at = NULL WHERE id = ?", [$siteId]);
}
