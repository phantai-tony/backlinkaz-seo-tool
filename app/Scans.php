<?php
/**
 * History of full-site scans. Every scan leaves a row with its numbers and a snapshot of what was found,
 * so a later scan can be compared with it (what was fixed, what is new) and each scan can be exported.
 */
declare(strict_types=1);

final class Scans
{
    private const KEEP_SNAPSHOTS = 30;

    /**
     * A site scanned before scan history existed gets its current results recorded as the first entry,
     * dated at that last crawl, so the next scan has something to be compared with.
     */
    public static function baseline(int $siteId): void
    {
        if (val('SELECT id FROM scans WHERE site_id = ? LIMIT 1', [$siteId])) {
            return;
        }
        $when = (string) val('SELECT last_crawl_at FROM sites WHERE id = ?', [$siteId]);
        // Only a complete crawl is worth recording: every page read, none waiting.
        if ($when === '' || !val('SELECT id FROM urls WHERE site_id = ? LIMIT 1', [$siteId]) || val('SELECT id FROM urls WHERE site_id = ? AND crawled_at IS NULL LIMIT 1', [$siteId])) {
            return;
        }
        q("INSERT INTO scans (site_id, status, started_at) VALUES (?, 'running', ?)", [$siteId, $when]);
        $id = (int) db()->lastInsertId();
        self::write($id, $siteId, true);
        q('UPDATE scans SET finished_at = ? WHERE id = ?', [$when, $id]);
    }

    /** A new scan begins. One left unfinished (a restart in the middle) is closed as stopped. */
    public static function start(int $siteId, int $partial = 0): void
    {
        q("UPDATE scans SET status = 'stopped', finished_at = ? WHERE site_id = ? AND status = 'running'", [now(), $siteId]);
        q("INSERT INTO scans (site_id, status, started_at, counts) VALUES (?, 'running', ?, ?)", [$siteId, now(), $partial > 0 ? json_encode(['partial' => $partial]) : null]);
    }

    /**
     * v0.25.0: lượt đang chạy là quét lại một nhóm URL (Jobs::recrawl)? Trả thời điểm bắt đầu của lượt đó, hoặc null
     * khi đang quét toàn bộ hoặc không quét.
     */
    public static function partialSince(int $siteId): ?string
    {
        $r = row("SELECT started_at, counts FROM scans WHERE site_id = ? AND status = 'running' ORDER BY id DESC LIMIT 1", [$siteId]);
        return $r && (int) (((array) json_decode((string) $r['counts'], true))['partial'] ?? 0) > 0 ? (string) $r['started_at'] : null;
    }

    /** The crawl is complete: record the numbers and the snapshot. */
    public static function finish(int $siteId): void
    {
        $scan = row("SELECT id FROM scans WHERE site_id = ? AND status = 'running' ORDER BY id DESC LIMIT 1", [$siteId]);
        if (!$scan) {
            // A crawl that was already under way when the tool was upgraded has no row yet.
            q("INSERT INTO scans (site_id, status, started_at) VALUES (?, 'running', ?)", [$siteId, now()]);
            $scan = ['id' => (int) db()->lastInsertId()];
        }
        self::write((int) $scan['id'], $siteId, true);
        // Old snapshots are dropped; the numbers of every scan are kept.
        $old = rows("SELECT id FROM scans WHERE site_id = ? AND status = 'done' AND snapshot IS NOT NULL ORDER BY id DESC LIMIT 1000 OFFSET " . self::KEEP_SNAPSHOTS, [$siteId]);
        foreach ($old as $o) {
            q('UPDATE scans SET snapshot = NULL WHERE id = ?', [$o['id']]);
        }
    }

    /** Google's answers arrive after the crawl; the latest finished scan is brought up to date with them. */
    public static function refresh(int $siteId): void
    {
        $scan = self::latest($siteId);
        if (!$scan || val("SELECT id FROM scans WHERE site_id = ? AND status = 'running'", [$siteId])) {
            return;
        }
        $n = self::numbers($siteId);
        if ((int) $scan['gsc_checked'] !== $n['gsc_checked'] || (int) $scan['gsc_indexed'] !== $n['gsc_indexed']) {
            self::write((int) $scan['id'], $siteId, false);
        }
    }

    private static function write(int $scanId, int $siteId, bool $close): void
    {
        $st     = self::numbers($siteId);
        $issues = Marks::issues($siteId);
        $sev    = [1 => 0, 2 => 0, 3 => 0];
        $counts = [];
        foreach ($issues as $i) {
            if ($i['status'] === 'skip') {
                continue;
            }
            $sev[(int) $i['severity']]++;
            $counts[$i['code'] . '|' . $i['severity']] = ($counts[$i['code'] . '|' . $i['severity']] ?? 0) + 1;
        }
        $snap = [
            'urls'   => array_map(fn($u) => [(int) $u['id'], $u['url'], (int) $u['http_status'], $u['crawled_at'] === null ? null : (int) $u['indexable'], $u['index_reason'], (int) $u['in_sitemap'], (string) $u['title'], (string) $u['description'], (int) $u['words'], (int) $u['inlinks'], $u['gsc_checked_at'] ? $u['gsc_verdict'] : '', (string) $u['gsc_coverage']],
                rows('SELECT id, url, http_status, indexable, index_reason, in_sitemap, title, description, words, inlinks, gsc_verdict, gsc_coverage, gsc_checked_at, crawled_at FROM urls WHERE site_id = ? ORDER BY id', [$siteId])),
            'issues' => array_map(fn($i) => [(int) $i['url_id'], $i['code'], (int) $i['severity'], $i['detail'], $i['status'], $i['note']], $issues),
        ];
        $json = (string) json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $blob = function_exists('gzcompress') ? 'z:' . base64_encode((string) gzcompress($json, 6)) : 'j:' . $json;
        // How this scan differs from the one before is worked out once, here, so lists of scans stay cheap to show.
        $row  = row('SELECT * FROM scans WHERE id = ?', [$scanId]);
        $diff = array_intersect_key((array) json_decode((string) ($row['counts'] ?? ''), true), ['fixed' => 1, 'new' => 1, 'gained' => 1, 'lost' => 1, 'new_high' => 1, 'new_high_list' => 1, 'partial' => 1]);
        if ($close && $row) {
            $prev  = self::previous($row);
            $pdata = $prev ? self::data($prev) : null;
            $cdata = self::data(['snapshot' => $blob]);
            if ($pdata && $cdata) {
                $c    = self::compare($pdata, $cdata);
                $diff = ['fixed' => count($c['fixed']), 'new' => count($c['new']), 'gained' => count($c['gained']), 'lost' => count($c['lost'])] + array_intersect_key($diff, ['partial' => 1]);
                // v0.23.0: lỗi mức Cao mới phát sinh (không tính lỗi đã chọn Không xử lý), để báo ở Tổng quan và danh sách website
                $high = array_values(array_filter($c['new'], fn($i) => (int) $i['severity'] === 3 && $i['status'] !== 'skip'));
                $diff['new_high']      = count($high);
                $diff['new_high_list'] = array_map(fn($i) => [short((string) (parse_url((string) $i['url'], PHP_URL_PATH) ?: '/'), 120), $i['code']], array_slice($high, 0, 10));
            }
        }
        $counts = ['groups' => $counts] + $diff;
        q(
            'UPDATE scans SET urls_total = ?, crawled = ?, indexable = ?, blocked = ?, score = ?, high = ?, med = ?, low = ?, gsc_checked = ?, gsc_indexed = ?, counts = ?, snapshot = ?' . ($close ? ", status = 'done', finished_at = ?" : '') . ' WHERE id = ?',
            array_merge([$st['total'], $st['crawled'], $st['indexable'], $st['blocked'], Checks::score($siteId), $sev[3], $sev[2], $sev[1], $st['gsc_checked'], $st['gsc_indexed'], json_encode($counts), $blob], $close ? [now()] : [], [$scanId])
        );
    }

    /** Counts of a site's pages as they stand now. Pages waiting for a rescan still hold their old result, so only pages read in this scan count as indexable or blocked. */
    public static function numbers(int $siteId): array
    {
        $s = row("SELECT COUNT(*) AS total, SUM(CASE WHEN crawled_at IS NOT NULL THEN 1 ELSE 0 END) AS crawled, SUM(CASE WHEN crawled_at IS NOT NULL AND indexable = 1 THEN 1 ELSE 0 END) AS indexable, SUM(CASE WHEN crawled_at IS NOT NULL AND indexable = 0 THEN 1 ELSE 0 END) AS blocked, SUM(in_sitemap) AS in_sitemap, SUM(CASE WHEN indexable = 1 AND gsc_checked_at IS NOT NULL THEN 1 ELSE 0 END) AS gsc_checked, SUM(CASE WHEN indexable = 1 AND gsc_checked_at IS NOT NULL AND gsc_verdict = 'PASS' THEN 1 ELSE 0 END) AS gsc_indexed FROM urls WHERE site_id = ?", [$siteId]) ?? [];
        return array_map('intval', $s);
    }

    /**
     * Lỗi mức Cao mới ở lần quét gần nhất mà người dùng chưa bấm "Đã xem": ['scan' => …, 'n' => …, 'list' => [[đường dẫn, mã lỗi]…]], hoặc null.
     */
    public static function newHigh(int $siteId): ?array
    {
        $scan = self::latest($siteId);
        if (!$scan) {
            return null;
        }
        $c = (array) json_decode((string) $scan['counts'], true);
        if ((int) ($c['new_high'] ?? 0) <= 0 || (string) val('SELECT v FROM meta WHERE k = ?', ['seenhigh:' . $siteId]) === (string) $scan['id']) {
            return null;
        }
        return ['scan' => $scan, 'n' => (int) $c['new_high'], 'list' => (array) ($c['new_high_list'] ?? [])];
    }

    /** Người dùng đã xem cảnh báo lỗi mức Cao mới của lần quét gần nhất. */
    public static function seenHigh(int $siteId): void
    {
        $scan = self::latest($siteId);
        if ($scan) {
            q('DELETE FROM meta WHERE k = ?', ['seenhigh:' . $siteId]);
            q('INSERT INTO meta (k, v) VALUES (?, ?)', ['seenhigh:' . $siteId, (string) $scan['id']]);
        }
    }

    public static function latest(int $siteId): ?array
    {
        return row("SELECT * FROM scans WHERE site_id = ? AND status = 'done' ORDER BY id DESC LIMIT 1", [$siteId]);
    }

    /** Lỗi (URL + mã) đã có ở lần quét trước lần quét mới nhất: để đánh dấu lỗi mới phát sinh. null khi chưa có gì để so. */
    public static function previousKeys(int $siteId): ?array
    {
        static $cache = [];
        if (array_key_exists($siteId, $cache)) {
            return $cache[$siteId];
        }
        $last = self::latest($siteId);
        $prev = $last ? self::previous($last) : null;
        $data = $prev ? self::data($prev) : null;
        if (!$data) {
            return $cache[$siteId] = null;
        }
        $keys = [];
        foreach ($data['issues'] as $i) {
            $keys[$i['url'] . "\t" . $i['code']] = true;
        }
        return $cache[$siteId] = $keys;
    }

    /** The finished scan before this one. */
    public static function previous(array $scan): ?array
    {
        return row("SELECT * FROM scans WHERE site_id = ? AND status = 'done' AND id < ? ORDER BY id DESC LIMIT 1", [$scan['site_id'], $scan['id']]);
    }

    /** Finished scans, newest first, without the heavy snapshot column. */
    public static function history(int $siteId, int $limit = 60): array
    {
        return rows("SELECT id, site_id, status, started_at, finished_at, urls_total, crawled, indexable, blocked, score, high, med, low, gsc_checked, gsc_indexed, counts, (snapshot IS NOT NULL) AS has_snapshot FROM scans WHERE site_id = ? AND status = 'done' ORDER BY id DESC LIMIT " . $limit, [$siteId]);
    }

    /** The snapshot of a scan as ['urls' => [id => row], 'issues' => [...]], or null when it was dropped. */
    public static function data(array $scan): ?array
    {
        $blob = (string) ($scan['snapshot'] ?? '');
        if ($blob === '') {
            return null;
        }
        $json = str_starts_with($blob, 'z:') ? @gzuncompress((string) base64_decode(substr($blob, 2))) : substr($blob, 2);
        $snap = json_decode((string) $json, true);
        if (!is_array($snap)) {
            return null;
        }
        $urls = [];
        foreach ($snap['urls'] ?? [] as $u) {
            $urls[$u[0]] = ['url' => $u[1], 'http' => $u[2], 'indexable' => $u[3], 'reason' => $u[4], 'in_sitemap' => $u[5], 'title' => $u[6], 'description' => $u[7], 'words' => $u[8], 'inlinks' => $u[9], 'gsc' => $u[10], 'gsc_coverage' => $u[11]];
        }
        $issues = [];
        foreach ($snap['issues'] ?? [] as $i) {
            $issues[] = ['url' => $urls[$i[0]]['url'] ?? '', 'code' => $i[1], 'severity' => $i[2], 'detail' => $i[3], 'status' => $i[4], 'note' => $i[5]];
        }
        return ['urls' => $urls, 'issues' => $issues];
    }

    /**
     * What changed between two scans. A finding is the pair (page, issue type):
     * fixed = found before and not now, new = found now and not before, kept = found both times.
     * Also lists pages that became eligible for indexing or stopped being eligible.
     */
    public static function compare(array $prev, array $cur): array
    {
        $key  = fn(array $i): string => $i['url'] . "\t" . $i['code'];
        $a    = [];
        $b    = [];
        foreach ($prev['issues'] as $i) {
            $a[$key($i)] = $i;
        }
        foreach ($cur['issues'] as $i) {
            $b[$key($i)] = $i;
        }
        $out = ['fixed' => array_values(array_diff_key($a, $b)), 'new' => array_values(array_diff_key($b, $a)), 'kept' => count(array_intersect_key($a, $b)), 'byCode' => [], 'gained' => [], 'lost' => []];
        foreach (['fixed', 'new'] as $kind) {
            foreach ($out[$kind] as $i) {
                $out['byCode'][$i['code']] ??= ['fixed' => 0, 'new' => 0];
                $out['byCode'][$i['code']][$kind]++;
            }
        }
        // v0.19.0: trang mới / mất, title và mô tả đổi giữa hai lần quét
        $old = [];
        foreach ($prev['urls'] as $u) {
            $old[$u['url']] = $u;
        }
        $now = [];
        foreach ($cur['urls'] as $u) {
            $now[$u['url']] = $u;
        }
        $out['added']   = array_keys(array_diff_key($now, $old));
        $out['removed'] = array_keys(array_diff_key($old, $now));
        $out['retitled'] = [];
        $out['redesc']   = [];
        foreach (array_intersect_key($now, $old) as $url => $u) {
            $o = $old[$url];
            if ($u['indexable'] && (string) $u['title'] !== '' && (string) $o['title'] !== '' && $u['title'] !== $o['title']) {
                $out['retitled'][] = [$url, (string) $o['title'], (string) $u['title']];
            }
            if ($u['indexable'] && (string) $u['description'] !== '' && (string) $o['description'] !== '' && $u['description'] !== $o['description']) {
                $out['redesc'][] = [$url, (string) $o['description'], (string) $u['description']];
            }
        }
        $was = [];
        foreach ($prev['urls'] as $u) {
            $was[$u['url']] = $u['indexable'];
        }
        foreach ($cur['urls'] as $u) {
            if (isset($was[$u['url']]) && $was[$u['url']] !== null && $u['indexable'] !== null && $was[$u['url']] !== $u['indexable']) {
                $out[$u['indexable'] ? 'gained' : 'lost'][] = $u['url'];
            }
        }
        return $out;
    }
}
