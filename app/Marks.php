<?php
/**
 * What the team decided about each audit finding: still open, being worked on, fixed, or left as it is,
 * with a note saying why. A mark can cover a whole issue type on a site (url_id 0) or one page.
 * Marks live apart from the findings, which are rebuilt by every scan.
 */
declare(strict_types=1);

final class Marks
{
    public const LABELS = ['open' => 'Chưa xử lý', 'doing' => 'Đang xử lý', 'done' => 'Đã xử lý', 'redo' => 'Vẫn còn sau khi quét lại', 'skip' => 'Không xử lý'];

    /** All marks of a site: [code][urlId] => row. */
    public static function forSite(int $siteId): array
    {
        $out = [];
        foreach (rows('SELECT * FROM marks WHERE site_id = ?', [$siteId]) as $m) {
            $out[$m['code']][(int) $m['url_id']] = $m;
        }
        return $out;
    }

    /** Save a mark. "open" with no note means nothing was decided, so the row is removed. */
    public static function set(int $siteId, string $code, int $urlId, string $status, string $note, int $userId): void
    {
        q('DELETE FROM marks WHERE site_id = ? AND code = ? AND url_id = ?', [$siteId, $code, $urlId]);
        $note = short(trim($note), 480);
        if (!isset(self::LABELS[$status]) || $status === 'redo' || ($status === 'open' && $note === '' && $urlId === 0)) {
            return;
        }
        q('INSERT INTO marks (site_id, code, url_id, status, note, user_id, updated_at) VALUES (?,?,?,?,?,?,?)', [$siteId, $code, $urlId, $status, $note, $userId, now()]);
    }

    /**
     * The status that applies to one finding: the page's own mark, else the mark of its issue type, else open.
     * "done" turns into "redo" when the page was read again after the mark was set and the finding is still there.
     */
    public static function effective(array $marks, string $code, int $urlId, ?string $crawledAt): array
    {
        $m = $marks[$code][$urlId] ?? $marks[$code][0] ?? null;
        if (!$m) {
            return ['status' => 'open', 'note' => '', 'at' => null, 'own' => false];
        }
        $status = $m['status'];
        if ($status === 'done' && $crawledAt !== null && $crawledAt > $m['updated_at']) {
            $status = 'redo';
        }
        return ['status' => $status, 'note' => (string) $m['note'], 'at' => $m['updated_at'], 'own' => isset($marks[$code][$urlId]) && $urlId !== 0];
    }

    /** Every finding of a site (or of one issue type) with its page and the status that applies to it. */
    public static function issues(int $siteId, ?string $code = null): array
    {
        $marks = self::forSite($siteId);
        $list  = rows('SELECT i.code, i.severity, i.detail, i.url_id, u.url, u.title, u.crawled_at FROM issues i JOIN urls u ON u.id = i.url_id WHERE i.site_id = ?' . ($code !== null ? ' AND i.code = ?' : '') . ' ORDER BY i.severity DESC, i.code, u.url', $code !== null ? [$siteId, $code] : [$siteId]);
        foreach ($list as &$i) {
            $i += self::effective($marks, $i['code'], (int) $i['url_id'], $i['crawled_at']);
        }
        return $list;
    }

    /**
     * Findings grouped the way the audit lists them (issue type and severity), counted by status.
     * "todo" is what still needs someone: open, in progress, or marked fixed but found again.
     */
    public static function groups(int $siteId): array
    {
        $marks = self::forSite($siteId);
        $out   = [];
        foreach (self::issues($siteId) as $i) {
            $key = $i['code'] . '|' . $i['severity'];
            $out[$key] ??= ['code' => $i['code'], 'severity' => (int) $i['severity'], 'c' => 0, 'open' => 0, 'doing' => 0, 'done' => 0, 'redo' => 0, 'skip' => 0, 'mark' => $marks[$i['code']][0] ?? null];
            $out[$key]['c']++;
            $out[$key][$i['status']]++;
        }
        foreach ($out as &$g) {
            $g['todo'] = $g['open'] + $g['doing'] + $g['redo'];
        }
        unset($g);
        usort($out, fn($a, $b) => [$b['severity'], $b['todo'], $b['c']] <=> [$a['severity'], $a['todo'], $a['c']]);
        return $out;
    }

    /** Issue types marked fixed that the latest scan no longer finds anywhere: the fix is confirmed. */
    public static function confirmed(int $siteId): array
    {
        $out = [];
        foreach (rows("SELECT m.* FROM marks m WHERE m.site_id = ? AND m.status = 'done' AND m.url_id = 0 AND NOT EXISTS (SELECT 1 FROM issues i WHERE i.site_id = m.site_id AND i.code = m.code) ORDER BY m.updated_at DESC", [$siteId]) as $m) {
            $out[] = $m;
        }
        return $out;
    }
}
