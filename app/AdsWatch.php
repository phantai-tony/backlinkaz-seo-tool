<?php
declare(strict_types=1);

/*
 * Google ADS → Theo dõi tài khoản (v0.40.0).
 * Mỗi tài khoản quảng cáo (mã AR…) được quét lại hằng ngày (ban đêm, giờ Việt Nam) bằng cùng bộ thu thập với Quét dự án, ở chế độ
 * tài khoản: liệt kê hết mẫu trên trang tài khoản tới trang cuối, rồi số mẫu thật ở từng nước (bộ lọc vùng). Mỗi lần quét lưu một dòng
 * tổng (ads_watch_scans) và số mẫu theo nước (ads_watch_geo). Từng mẫu được giữ một dòng (ads_watch_cr) với lần quét đầu tiên thấy,
 * lần quét gần nhất thấy, và lần quét phát hiện mẫu ngừng chạy, nên so được mẫu mới, mẫu ngừng, mẫu biến mất giữa hai lần quét.
 * Lần quét theo dõi là một dòng ads_jobs kind = 'watch' (một tài khoản mỗi lần), dùng chung hàng đợi, máy chủ và máy ở nhà.
 */

const ADS_WATCH_MAX   = 50;  // mỗi người theo dõi tối đa 50 tài khoản
const ADS_WATCH_HOUR  = 1;   // quét hằng ngày từ 1 giờ sáng giờ Việt Nam
const ADS_WATCH_TZOFF = 7 * 3600;

function ads_watch_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS ads_watch (id $pk, user_id BIGINT NOT NULL, adv_id VARCHAR(40) NOT NULL, name VARCHAR(255) NOT NULL DEFAULT '',
            legal VARCHAR(255) NOT NULL DEFAULT '', country VARCHAR(8) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, active TINYINT NOT NULL DEFAULT 1,
            last_scan_id BIGINT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS ads_watch_scans (id $pk, watch_id BIGINT NOT NULL, job_id BIGINT NULL, scanned_at DATETIME NOT NULL, who VARCHAR(30) NOT NULL DEFAULT '',
            total INT NOT NULL DEFAULT 0, active7 INT NOT NULL DEFAULT 0, bound_lo VARCHAR(20) NOT NULL DEFAULT '', bound_hi VARCHAR(20) NOT NULL DEFAULT '',
            list_end TINYINT NOT NULL DEFAULT 0, geo_end TINYINT NOT NULL DEFAULT 0, n_new INT NOT NULL DEFAULT 0, n_stopped INT NOT NULL DEFAULT 0,
            n_gone INT NOT NULL DEFAULT 0, n_countries INT NOT NULL DEFAULT 0, fmt_text INT NOT NULL DEFAULT 0, fmt_image INT NOT NULL DEFAULT 0, fmt_video INT NOT NULL DEFAULT 0)$tail",
        "CREATE TABLE IF NOT EXISTS ads_watch_geo (id $pk, scan_id BIGINT NOT NULL, country CHAR(2) NOT NULL, n INT NOT NULL DEFAULT 0,
            bound_lo VARCHAR(20) NOT NULL DEFAULT '', bound_hi VARCHAR(20) NOT NULL DEFAULT '', list_end TINYINT NOT NULL DEFAULT 0)$tail",
        "CREATE TABLE IF NOT EXISTS ads_watch_cr (id $pk, watch_id BIGINT NOT NULL, cr VARCHAR(40) NOT NULL, fmt TINYINT NOT NULL DEFAULT 0,
            first_ts BIGINT NOT NULL DEFAULT 0, last_ts BIGINT NOT NULL DEFAULT 0, days INT NOT NULL DEFAULT 0,
            first_scan_id BIGINT NOT NULL, last_scan_id BIGINT NOT NULL, stopped_scan_id BIGINT NULL)$tail",
    ];
}

function ads_watch_indexes(): array
{
    return [
        'ads_watch_user'     => 'CREATE UNIQUE INDEX ads_watch_user ON ads_watch (user_id, adv_id)',
        'ads_watch_scans_w'  => 'CREATE INDEX ads_watch_scans_w ON ads_watch_scans (watch_id, scanned_at)',
        'ads_watch_geo_scan' => 'CREATE INDEX ads_watch_geo_scan ON ads_watch_geo (scan_id)',
        'ads_watch_cr_w'     => 'CREATE UNIQUE INDEX ads_watch_cr_w ON ads_watch_cr (watch_id, cr)',
        'ads_watch_cr_first' => 'CREATE INDEX ads_watch_cr_first ON ads_watch_cr (watch_id, first_scan_id)',
        'ads_watch_cr_stop'  => 'CREATE INDEX ads_watch_cr_stop ON ads_watch_cr (watch_id, stopped_scan_id)',
    ];
}

/** Mã tài khoản từ chuỗi người dùng dán: mã AR… hoặc link trang tài khoản. */
function ads_watch_parse_adv(string $s): string
{
    return preg_match('/\b(AR\d{10,30})\b/', $s, $m) ? $m[1] : '';
}

/** Thêm các tài khoản vào danh sách theo dõi của người dùng. Trả về [số thêm mới, số đã có, số sai]. */
function ads_watch_add(int $userId, array $inputs, array $names = []): array
{
    $add = $had = $bad = 0;
    foreach ($inputs as $in) {
        $in = trim((string) $in);
        if ($in === '') {
            continue;
        }
        $adv = ads_watch_parse_adv($in);
        if ($adv === '') {
            $bad++;
            continue;
        }
        $w = row('SELECT * FROM ads_watch WHERE user_id = ? AND adv_id = ?', [$userId, $adv]);
        if ($w) {
            if (!(int) $w['active']) {
                q('UPDATE ads_watch SET active = 1 WHERE id = ?', [$w['id']]);
                $add++;
            } else {
                $had++;
            }
            continue;
        }
        if ((int) val('SELECT COUNT(*) FROM ads_watch WHERE user_id = ? AND active = 1', [$userId]) >= ADS_WATCH_MAX) {
            $bad++;
            continue;
        }
        q('INSERT INTO ads_watch (user_id, adv_id, name, created_at) VALUES (?,?,?,?)', [$userId, $adv, short((string) ($names[$adv] ?? ''), 255), now()]);
        $add++;
        ads_watch_queue((int) db()->lastInsertId()); // quét lần đầu ngay
    }
    return [$add, $had, $bad];
}

/** Xếp một lần quét cho tài khoản đang theo dõi (bỏ qua nếu đã có lần quét chờ hoặc đang chạy). */
function ads_watch_queue(int $watchId): bool
{
    $w = row('SELECT * FROM ads_watch WHERE id = ?', [$watchId]);
    if (!$w || !(int) $w['active'] || val("SELECT id FROM ads_jobs WHERE kind = 'watch' AND watch_id = ? AND status IN ('queued','running') LIMIT 1", [$watchId])) {
        return false;
    }
    q("INSERT INTO ads_jobs (user_id, domains, per_adv, status, created_at, kind, watch_id) VALUES (?,?,?,?,?,?,?)", [(int) $w['user_id'], $w['adv_id'], 0, 'queued', now(), 'watch', $watchId]);
    return true;
}

/** Gọi từ cron mỗi phút: từ 1 giờ sáng giờ Việt Nam, xếp mỗi tài khoản đang theo dõi một lần quét mỗi ngày. */
function ads_watch_daily(): void
{
    $local = time() + ADS_WATCH_TZOFF;
    $day   = gmdate('Y-m-d', $local);
    if ((int) gmdate('G', $local) < ADS_WATCH_HOUR || val("SELECT v FROM meta WHERE k = 'ads_watch_day'") === $day) {
        return;
    }
    q("DELETE FROM meta WHERE k = 'ads_watch_day'");
    q("INSERT INTO meta (k, v) VALUES ('ads_watch_day', ?)", [$day]);
    $since = gmdate('Y-m-d H:i:s', time() - 12 * 3600);
    foreach (rows('SELECT id FROM ads_watch WHERE active = 1 ORDER BY id') as $w) {
        if (!val('SELECT id FROM ads_watch_scans WHERE watch_id = ? AND scanned_at > ? LIMIT 1', [$w['id'], $since])) { // vừa quét trong 12 giờ thì thôi
            ads_watch_queue((int) $w['id']);
        }
    }
}

/**
 * Lưu một lần quét theo dõi. $payload như ads_store (lines…). Trả về [scan_id|null, lỗi].
 */
function ads_watch_store(array $job, array $payload, string $who): array
{
    $w = row('SELECT * FROM ads_watch WHERE id = ?', [(int) $job['watch_id']]);
    if (!$w) {
        return [null, 'Tài khoản đã bỏ theo dõi'];
    }
    $T = 0;
    $V = null;
    $W = $X = [];
    $xAll = false;
    $int = fn($s) => ctype_digit((string) $s) ? (int) $s : 0;
    $big = fn($s) => short(preg_replace('/[^0-9KMB.,+]/i', '', (string) $s), 20);
    foreach ((array) ($payload['lines'] ?? []) as $ln) {
        $p = explode('|', (string) $ln);
        switch ($p[0]) {
            case 'T':
                $T = $int($p[1] ?? 0);
                break;
            case 'V':
                if (($p[1] ?? '') === $w['adv_id'] && count($p) >= 9) {
                    $V = ['name' => short($p[2], 255), 'legal' => short($p[3], 255), 'country' => short(preg_replace('/[^A-Z]/', '', $p[5]), 8), 'lo' => $big($p[6]), 'hi' => $big($p[7]), 'end' => $p[8] === '1' ? 1 : 0];
                }
                break;
            case 'W':
                if (count($p) >= 6 && preg_match('/^CR\d{6,30}$/', $p[1])) {
                    $W[$p[1]] = [min(3, $int($p[2])), $int($p[3]), $int($p[4]), $int($p[5])];
                }
                break;
            case 'X':
                if (($p[1] ?? '') === '*') {
                    $xAll = ($p[5] ?? '') === '1';
                } elseif (count($p) >= 6 && preg_match('/^[A-Z]{2}$/', $p[1]) && isset(ads_ct()['countries'][$p[1]])) {
                    $X[$p[1]] = [$int($p[2]), $big($p[3]), $big($p[4]), $p[5] === '1' ? 1 : 0];
                }
                break;
        }
    }
    if (!$V) {
        return [null, 'Thiếu dữ liệu tài khoản'];
    }
    if (!$W && !$V['end']) {
        return [null, 'Không liệt kê được mẫu nào'];
    }
    if (!$W) {
        // v0.47.2: danh sách rỗng không được tính là "đủ" (Google có lúc trả rỗng dù tài khoản có quảng cáo); không đếm mẫu biến mất
        $V['end'] = 0;
    }
    $T    = $T ?: time();
    $prev = row('SELECT * FROM ads_watch_scans WHERE watch_id = ? ORDER BY id DESC LIMIT 1', [$w['id']]);
    $prevT = $prev ? (int) strtotime($prev['scanned_at'] . ' UTC') : 0;
    $act  = fn(int $last, int $at): bool => $last > 0 && $at - $last < ADS_ACTIVE_DAYS * 86400;
    $fmt  = [1 => 0, 2 => 0, 3 => 0];
    $active7 = 0;
    foreach ($W as [$f, , $last]) {
        if (isset($fmt[$f])) {
            $fmt[$f]++;
        }
        $active7 += $act($last, $T) ? 1 : 0;
    }
    $geoEnd = $xAll && !in_array(0, array_column($X, 3), true) ? 1 : 0;
    $pdo    = db();
    $pdo->beginTransaction();
    try {
        q('INSERT INTO ads_watch_scans (watch_id, job_id, scanned_at, who, total, active7, bound_lo, bound_hi, list_end, geo_end, n_countries, fmt_text, fmt_image, fmt_video) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $w['id'], (int) $job['id'], gmdate('Y-m-d H:i:s', $T), short($who, 30), count($W), $active7, $V['lo'], $V['hi'], $V['end'], $geoEnd,
            count(array_filter($X, fn($c) => $c[0] > 0)), $fmt[1], $fmt[2], $fmt[3],
        ]);
        $sid = (int) $pdo->lastInsertId();
        $old = [];
        foreach (rows('SELECT id, cr, last_ts, last_scan_id, stopped_scan_id FROM ads_watch_cr WHERE watch_id = ?', [$w['id']]) as $r) {
            $old[$r['cr']] = $r;
        }
        $ins  = $pdo->prepare('INSERT INTO ads_watch_cr (watch_id, cr, fmt, first_ts, last_ts, days, first_scan_id, last_scan_id) VALUES (?,?,?,?,?,?,?,?)');
        $upd  = $pdo->prepare('UPDATE ads_watch_cr SET fmt = ?, first_ts = ?, last_ts = ?, days = ?, last_scan_id = ?, stopped_scan_id = ? WHERE id = ?');
        $nNew = $nStop = 0;
        foreach ($W as $cr => [$f, $first, $last, $days]) {
            $o = $old[$cr] ?? null;
            if (!$o) {
                $ins->execute([$w['id'], $cr, $f, $first, $last, $days, $sid, $sid]);
                $nNew += $prev ? 1 : 0;
                continue;
            }
            // ngừng chạy: lần trước còn chạy (theo ngày quét trước), lần này không; chạy lại thì xóa dấu ngừng
            $stop = $o['stopped_scan_id'];
            if ($act($last, $T)) {
                $stop = null;
            } elseif ($prev && $stop === null && $act((int) $o['last_ts'], $prevT)) {
                $stop = $sid;
                $nStop++;
            }
            $upd->execute([$f, $first, $last, $days, $sid, $stop, $o['id']]);
        }
        // biến mất: lần trước có, lần này không thấy (chỉ đếm khi lần này liệt kê đủ)
        $nGone = 0;
        if ($prev && $V['end']) {
            foreach ($old as $cr => $o) {
                if (!isset($W[$cr]) && (int) $o['last_scan_id'] === (int) $prev['id']) {
                    $nGone++;
                }
            }
        }
        q('UPDATE ads_watch_scans SET n_new = ?, n_stopped = ?, n_gone = ? WHERE id = ?', [$nNew, $nStop, $nGone, $sid]);
        $insG = $pdo->prepare('INSERT INTO ads_watch_geo (scan_id, country, n, bound_lo, bound_hi, list_end) VALUES (?,?,?,?,?,?)');
        foreach ($X as $c => [$n, $lo, $hi, $end]) {
            $insG->execute([$sid, $c, $n, $lo, $hi, $end]);
        }
        q('UPDATE ads_watch SET name = ?, legal = ?, country = ?, last_scan_id = ? WHERE id = ?', [$V['name'] !== '' ? $V['name'] : $w['name'], $V['legal'], $V['country'], $sid, $w['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return [null, 'Lỗi lưu: ' . $e->getMessage()];
    }
    return [$sid, ''];
}

/** Xóa hẳn một tài khoản theo dõi và mọi lần quét của nó. */
function ads_watch_delete(int $id): void
{
    $scans = array_column(rows('SELECT id FROM ads_watch_scans WHERE watch_id = ?', [$id]), 'id');
    foreach (array_chunk($scans, 500) as $ch) {
        q('DELETE FROM ads_watch_geo WHERE scan_id IN (' . implode(',', array_map('intval', $ch)) . ')');
    }
    q('DELETE FROM ads_watch_scans WHERE watch_id = ?', [$id]);
    q('DELETE FROM ads_watch_cr WHERE watch_id = ?', [$id]);
    q("UPDATE ads_jobs SET status = 'stopped', msg = 'Đã bỏ theo dõi', finished_at = ? WHERE kind = 'watch' AND watch_id = ? AND status = 'queued'", [now(), $id]);
    q("UPDATE ads_jobs SET stop_req = 1 WHERE kind = 'watch' AND watch_id = ? AND status = 'running'", [$id]);
    q('DELETE FROM ads_watch WHERE id = ?', [$id]);
}
