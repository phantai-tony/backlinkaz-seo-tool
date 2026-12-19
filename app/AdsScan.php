<?php
/**
 * Quét quảng cáo đối thủ (v0.36.0).
 *
 * Từ v0.37.1 quét chỉ chạy trên máy chủ: bin/ads-worker.php mở Google Ads Transparency Center bằng Chrome không giao diện
 * và nạp app/ads-collector.js vào trang. Bộ thu thập chỉ nghe phản hồi mà chính trang tải về (SearchCreatives,
 * GetAdvertiserById, GetCreativeById). Extension Chrome và API nhận kết quả (v0.36.0 đến v0.37.0) đã gỡ.
 *
 * Dữ liệu gửi lên là các dòng như atc-collector.js (phân cách bằng |):
 *   T|thời điểm quét (unix)
 *   G|tên miền|mã TK|tên TK|số mẫu|văn bản|hình ảnh|video|còn chạy 7 ngày|bắt đầu|gần nhất|số ngày hiển thị lớn nhất
 *   O|tên miền|mã mẫu|mã TK|định dạng|bắt đầu|gần nhất|số ngày hiển thị        (mẫu đã mở)
 *   A|mã TK|tên TK|tên pháp nhân|đã xác minh(0/1)|nước đăng ký(ISO-2)|tổng QC từ|tổng QC đến
 *   D|mã mẫu|mã TK|mã vùng Google (2000 + mã số ISO, cách nhau dấu phẩy)|bên trả tiền
 *   B|tên miền|Google báo từ|đến                                          (thêm ở tool: số mẫu Google báo)
 * Báo cáo Excel giữ đúng mẫu 4 trang của tao-bao-cao.py.
 */
declare(strict_types=1);

const ADS_ATC          = 'https://adstransparency.google.com';
const ADS_ACTIVE_DAYS  = 7;
const ADS_FMT          = [1 => 'Văn bản', 2 => 'Hình ảnh', 3 => 'Video'];
const ADS_MAX_BYTES    = 8000000;
const ADS_MAX_LINES    = 200000;
const ADS_MAX_DOMAINS  = 30;
const ADS_COLLECTOR_VERSION = '2.4.0'; // bản bộ thu thập app/ads-collector.js, ghi vào cột ext_version của lần quét
const ADS_TYPE_OWN     = 'Chủ dự án (đã xác nhận)';
const ADS_TYPE_MAYBE   = 'Có thể là chủ dự án';
const ADS_TYPE_THIRD   = 'Đối thủ';

/** v0.45.0: nhóm dự án (giao diện ở app/views_adscompare.php). */
function ads_group_schema(string $pk, string $tail): array
{
    return ["CREATE TABLE IF NOT EXISTS ads_groups (id $pk, user_id BIGINT NOT NULL, name VARCHAR(120) NOT NULL, domains TEXT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$tail"];
}

function ads_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS ads_scans (id $pk, user_id BIGINT NOT NULL, created_at DATETIME NOT NULL, scanned_at DATETIME NOT NULL,
            per_adv INT NOT NULL DEFAULT 3, domains VARCHAR(2000) NOT NULL DEFAULT '', status VARCHAR(12) NOT NULL DEFAULT 'finished',
            err429 INT NOT NULL DEFAULT 0, ext_version VARCHAR(20) NOT NULL DEFAULT '', n_accounts INT NOT NULL DEFAULT 0,
            n_creatives INT NOT NULL DEFAULT 0, n_opened INT NOT NULL DEFAULT 0)$tail",
        "CREATE TABLE IF NOT EXISTS ads_domains (id $pk, scan_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, creatives INT NOT NULL DEFAULT 0,
            accounts INT NOT NULL DEFAULT 0, bound_lo VARCHAR(20) NOT NULL DEFAULT '', bound_hi VARCHAR(20) NOT NULL DEFAULT '')$tail",
        "CREATE TABLE IF NOT EXISTS ads_accounts (id $pk, scan_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, adv_id VARCHAR(40) NOT NULL,
            name VARCHAR(300) NOT NULL DEFAULT '', n INT NOT NULL DEFAULT 0, f_text INT NOT NULL DEFAULT 0, f_img INT NOT NULL DEFAULT 0,
            f_vid INT NOT NULL DEFAULT 0, active INT NOT NULL DEFAULT 0, first_ts BIGINT NOT NULL DEFAULT 0, last_ts BIGINT NOT NULL DEFAULT 0,
            max_days INT NOT NULL DEFAULT 0)$tail",
        "CREATE TABLE IF NOT EXISTS ads_advertisers (id $pk, scan_id BIGINT NOT NULL, adv_id VARCHAR(40) NOT NULL, name VARCHAR(300) NOT NULL DEFAULT '',
            legal VARCHAR(300) NOT NULL DEFAULT '', verified TINYINT NOT NULL DEFAULT 0, country VARCHAR(4) NOT NULL DEFAULT '',
            total_lo VARCHAR(20) NOT NULL DEFAULT '', total_hi VARCHAR(20) NOT NULL DEFAULT '')$tail",
        "CREATE TABLE IF NOT EXISTS ads_creatives (id $pk, scan_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, cr_id VARCHAR(40) NOT NULL,
            adv_id VARCHAR(40) NOT NULL, fmt TINYINT NOT NULL DEFAULT 0, first_ts BIGINT NOT NULL DEFAULT 0, last_ts BIGINT NOT NULL DEFAULT 0,
            days INT NOT NULL DEFAULT 0, geo VARCHAR(3000) NOT NULL DEFAULT '', funded VARCHAR(300) NOT NULL DEFAULT '')$tail",
        // kind: own = đã xác nhận là chủ dự án, third = đã xác nhận là đối thủ, hide = đã loại khỏi dự án (v0.47.0). user_id 0 = danh sách chung (chỉ quản trị viên sửa).
        "CREATE TABLE IF NOT EXISTS ads_own (id $pk, user_id BIGINT NOT NULL DEFAULT 0, domain VARCHAR(190) NOT NULL, adv_id VARCHAR(40) NOT NULL,
            kind VARCHAR(8) NOT NULL DEFAULT 'own', note VARCHAR(300) NOT NULL DEFAULT '', created_at DATETIME NOT NULL)$tail",
        // v0.38.0: quốc gia chạy theo bộ lọc vùng của Transparency Center. ads_countries: một dòng mỗi (tên miền, nước có mẫu hoặc
        // chưa liệt kê đủ); ads_geo: số mẫu của từng tài khoản ở từng nước. country là mã ISO 2 chữ.
        "CREATE TABLE IF NOT EXISTS ads_countries (id $pk, scan_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, country CHAR(2) NOT NULL,
            n INT NOT NULL DEFAULT 0, bound_lo VARCHAR(20) NOT NULL DEFAULT '', bound_hi VARCHAR(20) NOT NULL DEFAULT '', list_end TINYINT NOT NULL DEFAULT 0)$tail",
        "CREATE TABLE IF NOT EXISTS ads_geo (id $pk, scan_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, country CHAR(2) NOT NULL,
            adv_id VARCHAR(40) NOT NULL, n INT NOT NULL DEFAULT 0)$tail",
        // v0.39.0: máy ở nhà nhận phần quét khi máy chủ bị Google giới hạn. Khóa chỉ lưu bản băm SHA-256; khóa thật hiện một lần lúc tạo.
        "CREATE TABLE IF NOT EXISTS ads_agents (id $pk, name VARCHAR(100) NOT NULL DEFAULT '', prefix VARCHAR(16) NOT NULL DEFAULT '', key_hash CHAR(64) NOT NULL,
            created_by BIGINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, last_seen_at DATETIME NULL, last_ip VARCHAR(64) NOT NULL DEFAULT '',
            version VARCHAR(20) NOT NULL DEFAULT '', host VARCHAR(100) NOT NULL DEFAULT '', revoked_at DATETIME NULL)$tail",
        // v0.37.0: hàng đợi quét trên máy chủ (Chrome không giao diện). status: queued | running | done | stopped | blocked | error
        "CREATE TABLE IF NOT EXISTS ads_jobs (id $pk, user_id BIGINT NOT NULL, domains VARCHAR(2000) NOT NULL, per_adv INT NOT NULL DEFAULT 3,
            status VARCHAR(12) NOT NULL DEFAULT 'queued', stop_req TINYINT NOT NULL DEFAULT 0, progress TEXT NULL, msg VARCHAR(500) NOT NULL DEFAULT '',
            scan_id BIGINT NULL, created_at DATETIME NOT NULL, started_at DATETIME NULL, finished_at DATETIME NULL, beat_at DATETIME NULL)$tail",
    ];
}

function ads_indexes(): array
{
    return [
        'ads_scans_user' => 'CREATE INDEX ads_scans_user ON ads_scans (user_id)',
        'ads_domains_scan' => 'CREATE INDEX ads_domains_scan ON ads_domains (scan_id)',
        'ads_domains_dom' => 'CREATE INDEX ads_domains_dom ON ads_domains (domain)',
        'ads_accounts_scan' => 'CREATE INDEX ads_accounts_scan ON ads_accounts (scan_id, domain)',
        'ads_adv_scan' => 'CREATE INDEX ads_adv_scan ON ads_advertisers (scan_id, adv_id)',
        'ads_cr_scan' => 'CREATE INDEX ads_cr_scan ON ads_creatives (scan_id, adv_id)',
        'ads_own_key' => 'CREATE UNIQUE INDEX ads_own_key ON ads_own (user_id, domain, adv_id)',
        'ads_countries_scan' => 'CREATE INDEX ads_countries_scan ON ads_countries (scan_id, domain)',
        'ads_geo_scan' => 'CREATE INDEX ads_geo_scan ON ads_geo (scan_id, domain, adv_id)',
        'ads_agents_hash' => 'CREATE UNIQUE INDEX ads_agents_hash ON ads_agents (key_hash)',
        'ads_jobs_status' => 'CREATE INDEX ads_jobs_status ON ads_jobs (status, id)',
        'ads_jobs_user' => 'CREATE INDEX ads_jobs_user ON ads_jobs (user_id, id)',
    ];
}

/** Danh sách chủ dự án dùng chung có sẵn (chinh-san.csv). Chạy một lần khi nâng cấp. */
function ads_seed(PDO $pdo): void
{
    $rows = [['foreximf.com', 'AR08228066219874320385', 'PT Quickpro Berjangka Indonesia là pháp nhân của ForexIMF (theo lần quét thử 18/12/2026)']];
    foreach ($rows as [$dom, $adv, $note]) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM ads_own WHERE user_id = 0 AND domain = ? AND adv_id = ?');
        $st->execute([$dom, $adv]);
        if (!(int) $st->fetchColumn()) {
            $pdo->prepare("INSERT INTO ads_own (user_id, domain, adv_id, kind, note, created_at) VALUES (0, ?, ?, 'own', ?, ?)")->execute([$dom, $adv, $note, gmdate('Y-m-d H:i:s')]);
        }
    }
}

/** Gốc của Transparency Center; chỉ đổi được trong config.php để chạy thử với trang giả lập. */
function ads_atc_origin(): string
{
    $o = rtrim((string) cfg('ads_atc_origin', ADS_ATC), '/');
    return preg_match('#^https?://[A-Za-z0-9.\-]+(:\d+)?$#', $o) ? $o : ADS_ATC;
}

/* ---------------- quyền ---------------- */

/** Lần quét người này được xem (của mình; quản trị viên xem mọi lần quét), hoặc 404. */
function ads_scan_for(int $id, array $user): array
{
    $s = row('SELECT * FROM ads_scans WHERE id = ?', [$id]);
    if (!$s || ((int) $s['user_id'] !== (int) $user['id'] && empty($user['is_admin']))) {
        http_response_code(404);
        exit('Không tìm thấy lần quét này trong tài khoản của bạn.');
    }
    return $s;
}

function ads_can_delete(array $scan, array $user): bool
{
    return (int) $scan['user_id'] === (int) $user['id'] || !empty($user['is_admin']);
}

/* ---------------- tên nước ---------------- */

function ads_ct(): array
{
    static $ct = null;
    if ($ct === null) {
        $ct = json_decode((string) file_get_contents(__DIR__ . '/data/ads-quoc-gia.json'), true) ?: ['countries' => [], 'geo' => []];
    }
    return $ct;
}

function ads_country(?string $iso2): string
{
    $iso = strtoupper(trim((string) $iso2));
    $c   = ads_ct()['countries'][$iso] ?? null;
    return $c ? (string) $c['vi'] : $iso;
}

/** Mã vùng Google (2000 + mã số ISO 3166) → tên nước tiếng Việt. */
function ads_geo(string $gid): string
{
    $iso = ads_ct()['geo'][$gid] ?? null;
    return $iso ? ads_country($iso) : 'Mã vùng ' . $gid;
}

/** Các nước bộ thu thập xét lần lượt: [[mã ISO, mã vùng Google], ...] theo mã ISO. */
function ads_geo_list(): array
{
    $out = [];
    foreach (ads_ct()['geo'] as $gid => $iso) {
        if (preg_match('/^[A-Z]{2}$/', (string) $iso) && isset(ads_ct()['countries'][$iso])) {
            $out[$iso] = [(string) $iso, (int) $gid];
        }
    }
    ksort($out);
    return array_values($out);
}

/* ---------------- nhận dữ liệu từ bộ thu thập ---------------- */

function ads_norm_domain(string $d): string
{
    $d = strtolower(trim($d));
    $d = (string) preg_replace('#^https?://#', '', $d);
    $d = (string) preg_replace('#^www\.#', '', $d);
    $d = (string) preg_replace('#[/?\#].*$#', '', $d);
    return preg_match('/^[a-z0-9]([a-z0-9-]{0,62}\.)+[a-z0-9-]{2,63}$/', $d) ? $d : '';
}

/**
 * Đọc các dòng T/G/A/B/Q/R (và O/D của bản trước v0.38.0). Dòng hỏng bị bỏ qua; mọi ô được cắt độ dài.
 * Dữ liệu: ['T' => int, 'G' => [...], 'O' => [...], 'A' => [adv => ...], 'D' => [cr => ...], 'B' => [dom => [lo, hi, đủ|null]],
 *   'Q' => [dom => [nước => [lo, hi, đủ]]], 'Qall' => [dom => true], 'R' => [dom => [nước => [adv => n]]], 'order' => [...]].
 */
function ads_parse(array $lines): array
{
    $out = ['T' => 0, 'G' => [], 'O' => [], 'A' => [], 'D' => [], 'B' => [], 'Q' => [], 'Qall' => [], 'R' => [], 'order' => []];
    $iso = fn(string $s): string => preg_match('/^[A-Z]{2}$/', $s) && isset(ads_ct()['countries'][$s]) ? $s : '';
    $adv = fn(string $s): string => preg_match('/^AR\d{5,30}$/', $s) ? $s : '';
    $cr  = fn(string $s): string => preg_match('/^CR\d{5,30}$/', $s) ? $s : '';
    $int = fn(string $s): int => preg_match('/^\d{1,12}$/', $s) ? (int) $s : 0;
    $txt = fn(string $s, int $n = 300): string => short(trim(str_replace(["\r", "\n", "\t"], ' ', $s)), $n);
    $big = fn(string $s): string => preg_match('/^[0-9KMB.,+ ]{0,18}$/u', $s) ? $s : '';
    foreach ($lines as $line) {
        if (!is_string($line) || strlen($line) > 20000) {
            continue;
        }
        $p = explode('|', $line);
        switch ($p[0]) {
            case 'T':
                $out['T'] = $int($p[1] ?? '');
                break;
            case 'G':
                if (count($p) < 12) {
                    break;
                }
                $dom = ads_norm_domain($p[1]);
                $a   = $adv($p[2]);
                if ($dom === '' || $a === '') {
                    break;
                }
                $out['G'][] = ['domain' => $dom, 'adv' => $a, 'name' => $txt($p[3]), 'n' => $int($p[4]), 'fmts' => [1 => $int($p[5]), 2 => $int($p[6]), 3 => $int($p[7])],
                    'act' => $int($p[8]), 'first' => $int($p[9]), 'last' => $int($p[10]), 'days' => $int($p[11])];
                if (!in_array($dom, $out['order'], true)) {
                    $out['order'][] = $dom;
                }
                break;
            case 'O':
                if (count($p) < 8) {
                    break;
                }
                $dom = ads_norm_domain($p[1]);
                $c   = $cr($p[2]);
                $a   = $adv($p[3]);
                if ($dom !== '' && $c !== '' && $a !== '') {
                    $out['O'][] = ['domain' => $dom, 'cr' => $c, 'adv' => $a, 'fmt' => $int($p[4]), 'first' => $int($p[5]), 'last' => $int($p[6]), 'days' => $int($p[7])];
                }
                break;
            case 'A':
                if (count($p) < 8 || ($a = $adv($p[1])) === '') {
                    break;
                }
                $out['A'][$a] = ['name' => $txt($p[2]), 'legal' => $txt($p[3]), 'verified' => $p[4] === '1', 'country' => preg_match('/^[A-Za-z]{2}$/', $p[5]) ? strtoupper($p[5]) : '',
                    'lo' => $big($p[6]), 'hi' => $big($p[7])];
                break;
            case 'D':
                if (count($p) < 5 || ($c = $cr($p[1])) === '') {
                    break;
                }
                $geo          = array_values(array_filter(explode(',', $p[3]), fn($g) => preg_match('/^\d{1,6}$/', $g)));
                $out['D'][$c] = ['adv' => $adv($p[2]), 'geo' => array_slice($geo, 0, 300), 'funded' => $txt($p[4])];
                break;
            case 'B':
                if (count($p) >= 4 && ($dom = ads_norm_domain($p[1])) !== '') {
                    $out['B'][$dom] = [$big($p[2]), $big($p[3]), isset($p[4]) && in_array($p[4], ['0', '1'], true) ? (int) $p[4] : null];
                }
                break;
            case 'Q':
                if (count($p) < 6 || ($dom = ads_norm_domain($p[1])) === '') {
                    break;
                }
                if ($p[2] === '*') { // một phần nước đã xét xong (khi chia nước cho hai máy, mỗi phần gửi một dòng)
                    $out['Qall'][$dom] = ($out['Qall'][$dom] ?? 0) + ($p[5] === '1' ? 1 : 0);
                } elseif (($c = $iso($p[2])) !== '') {
                    $out['Q'][$dom][$c] = [$big($p[3]), $big($p[4]), $p[5] === '1' ? 1 : 0];
                }
                break;
            case 'R':
                if (count($p) >= 5 && ($dom = ads_norm_domain($p[1])) !== '' && ($c = $iso($p[2])) !== '' && ($a = $adv($p[3])) !== '' && ($n = $int($p[4])) > 0) {
                    $out['R'][$dom][$c][$a] = min($n, 1000000);
                }
                break;
        }
    }
    return $out;
}

/**
 * Lưu một lần quét. $payload: ['lines' => [...], 'domains' => [...], 'per_adv' => int, 'status' => 'finished'|'partial',
 * 'err429' => int, 'ext_version' => string]. Trả về [scan id, null] hoặc [0, câu báo lỗi].
 */
function ads_store(int $userId, array $payload, ?int $replaceId = null): array
{
    $lines = $payload['lines'] ?? null;
    if (!is_array($lines) || !$lines) {
        return [0, 'Không có dữ liệu quét.'];
    }
    if (count($lines) > ADS_MAX_LINES) {
        return [0, 'Dữ liệu quá lớn (quá ' . ADS_MAX_LINES . ' dòng).'];
    }
    $d   = ads_parse($lines);
    $req = [];
    foreach ((array) ($payload['domains'] ?? []) as $x) {
        if (is_string($x) && ($n = ads_norm_domain($x)) !== '' && !in_array($n, $req, true)) {
            $req[] = $n;
        }
    }
    $doms = $d['order'];
    foreach ($req as $x) {
        if (!in_array($x, $doms, true)) {
            $doms[] = $x;
        }
    }
    foreach (array_keys($d['B']) as $x) {
        if (!in_array($x, $doms, true)) {
            $doms[] = $x;
        }
    }
    if (!$doms) {
        return [0, 'Không có tên miền nào trong dữ liệu.'];
    }
    if (count($doms) > ADS_MAX_DOMAINS) {
        return [0, 'Một lần gửi tối đa ' . ADS_MAX_DOMAINS . ' tên miền.'];
    }
    $T      = $d['T'] > 946684800 && $d['T'] < time() + 86400 ? $d['T'] : time();
    $status = in_array($payload['status'] ?? '', ['partial', 'running'], true) ? $payload['status'] : 'finished';
    $opened = array_values(array_filter($d['O'], fn($o) => isset($d['D'][$o['cr']])));
    $geo    = $d['Q'] || $d['Qall'] || $d['R'] || !empty($payload['geo_mode']) ? 1 : 0;
    $parts  = max(1, (int) ($payload['geo_parts'] ?? 1)); // số phần nước phải xong (chia cho hai máy: 2)
    $pdo    = db();
    $pdo->beginTransaction();
    try {
        $vals = [gmdate('Y-m-d H:i:s', $T), $geo ? 0 : max(1, min(20, (int) ($payload['per_adv'] ?? 3))), short(implode(', ', $doms), 2000), $status,
            max(0, min(100000, (int) ($payload['err429'] ?? 0))), short((string) ($payload['ext_version'] ?? ''), 20), count($d['G']), array_sum(array_column($d['G'], 'n')), count($opened), $geo];
        if ($replaceId && val('SELECT id FROM ads_scans WHERE id = ?', [$replaceId])) { // v0.43.0: ghi đè lần quét tạm, giữ nguyên số lần quét
            $sid = $replaceId;
            foreach (['ads_geo', 'ads_countries', 'ads_creatives', 'ads_advertisers', 'ads_accounts', 'ads_domains'] as $t) {
                q("DELETE FROM $t WHERE scan_id = ?", [$sid]);
            }
            q('UPDATE ads_scans SET scanned_at = ?, per_adv = ?, domains = ?, status = ?, err429 = ?, ext_version = ?, n_accounts = ?, n_creatives = ?, n_opened = ?, geo_mode = ? WHERE id = ?', [...$vals, $sid]);
        } else {
            q('INSERT INTO ads_scans (user_id, created_at, scanned_at, per_adv, domains, status, err429, ext_version, n_accounts, n_creatives, n_opened, geo_mode) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [$userId, now(), ...$vals]);
            $sid = (int) $pdo->lastInsertId();
        }
        $ins = $pdo->prepare('INSERT INTO ads_domains (scan_id, domain, creatives, accounts, bound_lo, bound_hi, list_end, geo_end) VALUES (?,?,?,?,?,?,?,?)');
        foreach ($doms as $dom) {
            $gs = array_filter($d['G'], fn($g) => $g['domain'] === $dom);
            // đã xét đủ mọi nước: có dòng "Q|tên miền|*" và mọi nước có mẫu đều liệt kê đủ
            $ge = $geo ? (int) (($d['Qall'][$dom] ?? 0) >= $parts && !in_array(0, array_column($d['Q'][$dom] ?? [], 2), true)) : null;
            $ins->execute([$sid, $dom, array_sum(array_column($gs, 'n')), count($gs), $d['B'][$dom][0] ?? '', $d['B'][$dom][1] ?? '', $d['B'][$dom][2] ?? null, $ge]);
        }
        $insC = $pdo->prepare('INSERT INTO ads_countries (scan_id, domain, country, n, bound_lo, bound_hi, list_end) VALUES (?,?,?,?,?,?,?)');
        $insG = $pdo->prepare('INSERT INTO ads_geo (scan_id, domain, country, adv_id, n) VALUES (?,?,?,?,?)');
        foreach ($doms as $dom) {
            foreach ($d['Q'][$dom] ?? [] as $c => [$lo, $hi, $end]) {
                $per = $d['R'][$dom][$c] ?? [];
                $insC->execute([$sid, $dom, $c, array_sum($per), $lo, $hi, $end]);
                foreach ($per as $a => $n) {
                    $insG->execute([$sid, $dom, $c, $a, $n]);
                }
            }
        }
        $ins = $pdo->prepare('INSERT INTO ads_accounts (scan_id, domain, adv_id, name, n, f_text, f_img, f_vid, active, first_ts, last_ts, max_days) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($d['G'] as $g) {
            $ins->execute([$sid, $g['domain'], $g['adv'], $g['name'], $g['n'], $g['fmts'][1], $g['fmts'][2], $g['fmts'][3], $g['act'], $g['first'], $g['last'], $g['days']]);
        }
        $ins  = $pdo->prepare('INSERT INTO ads_advertisers (scan_id, adv_id, name, legal, verified, country, total_lo, total_hi) VALUES (?,?,?,?,?,?,?,?)');
        $used = array_flip(array_column($d['G'], 'adv'));
        foreach ($d['A'] as $adv => $a) {
            if (isset($used[$adv])) {
                $ins->execute([$sid, $adv, $a['name'], $a['legal'], $a['verified'] ? 1 : 0, $a['country'], $a['lo'], $a['hi']]);
            }
        }
        $ins = $pdo->prepare('INSERT INTO ads_creatives (scan_id, domain, cr_id, adv_id, fmt, first_ts, last_ts, days, geo, funded) VALUES (?,?,?,?,?,?,?,?,?,?)');
        foreach ($opened as $o) {
            $x = $d['D'][$o['cr']];
            $ins->execute([$sid, $o['domain'], $o['cr'], $o['adv'], $o['fmt'], $o['first'], $o['last'], $o['days'], short(implode(',', $x['geo']), 3000), $x['funded']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return [$sid, null];
}

/** Xóa một lần quét cùng mọi dữ liệu của nó. */
function ads_delete(int $scanId): void
{
    $pdo = db();
    $pdo->beginTransaction();
    foreach (['ads_geo', 'ads_countries', 'ads_creatives', 'ads_advertisers', 'ads_accounts', 'ads_domains'] as $t) {
        q("DELETE FROM $t WHERE scan_id = ?", [$scanId]);
    }
    q('DELETE FROM ads_scans WHERE id = ?', [$scanId]);
    $pdo->commit();
}

/**
 * v0.47.0: xóa một dự án (tên miền) khỏi các lần quét người dùng được xóa (của mình; quản trị viên: mọi lần quét).
 * Lần quét chỉ có dự án này thì xóa cả lần quét; lần quét nhiều dự án thì bỏ dữ liệu của dự án này và tính lại số tổng.
 * Tên miền cũng được bỏ khỏi các nhóm dự án của người dùng. Trả về [số lần quét đã sửa, số lần quét đã xóa hẳn].
 */
function ads_project_delete(string $dom, array $user): array
{
    $admin = !empty($user['is_admin']);
    $scans = rows('SELECT s.* FROM ads_scans s JOIN ads_domains d ON d.scan_id = s.id WHERE d.domain = ?' . ($admin ? '' : ' AND s.user_id = ' . (int) $user['id']), [$dom]);
    $edited = $removed = 0;
    foreach ($scans as $sc) {
        $sid  = (int) $sc['id'];
        $left = array_column(rows('SELECT domain FROM ads_domains WHERE scan_id = ? AND domain <> ? ORDER BY id', [$sid, $dom]), 'domain');
        if (!$left) {
            ads_delete($sid);
            $removed++;
            continue;
        }
        $pdo = db();
        $pdo->beginTransaction();
        foreach (['ads_geo', 'ads_countries', 'ads_creatives', 'ads_accounts', 'ads_domains'] as $t) {
            q("DELETE FROM $t WHERE scan_id = ? AND domain = ?", [$sid, $dom]);
        }
        q('UPDATE ads_scans SET domains = ?, n_accounts = (SELECT COUNT(DISTINCT adv_id) FROM ads_accounts WHERE scan_id = ?),'
            . ' n_creatives = (SELECT COALESCE(SUM(creatives), 0) FROM ads_domains WHERE scan_id = ?), n_opened = (SELECT COUNT(*) FROM ads_creatives WHERE scan_id = ?) WHERE id = ?',
            [implode(', ', $left), $sid, $sid, $sid, $sid]);
        $pdo->commit();
        $edited++;
    }
    foreach (rows('SELECT * FROM ads_groups WHERE user_id = ?', [(int) $user['id']]) as $g) {
        $doms = array_values(array_filter(array_map('trim', explode(',', (string) $g['domains'])), fn($d) => $d !== '' && $d !== $dom));
        if (count($doms) !== count(array_filter(array_map('trim', explode(',', (string) $g['domains']))))) {
            q('UPDATE ads_groups SET domains = ?, updated_at = ? WHERE id = ?', [implode(',', $doms), now(), $g['id']]);
        }
    }
    return [$edited, $removed];
}

/* ---------------- phân loại chủ dự án / đối thủ ---------------- */

/** Danh sách đã xác nhận của một người (gồm danh sách chung): ["domain|adv" => ['kind' => own|third, 'shared' => bool]]. */
function ads_marks(int $userId): array
{
    static $cache = [];
    if (!isset($cache[$userId])) {
        $m = [];
        foreach (rows('SELECT user_id, domain, adv_id, kind FROM ads_own WHERE user_id IN (0, ?) ORDER BY user_id', [$userId]) as $r) {
            $m[$r['domain'] . '|' . $r['adv_id']] = ['kind' => $r['kind'], 'shared' => (int) $r['user_id'] === 0]; // của người dùng ghi đè danh sách chung
        }
        $cache[$userId] = $m;
    }
    return $cache[$userId];
}

function ads_brand(string $domain): string
{
    $parts = explode('.', strtolower($domain));
    $n     = count($parts);
    $core  = $n >= 3 && in_array($parts[$n - 2], ['co', 'com', 'net', 'org'], true) ? $parts[$n - 3] : ($n >= 2 ? $parts[$n - 2] : $parts[0]);
    return (string) preg_replace('/[^a-z0-9]/', '', $core);
}

function ads_norm(string $s): string
{
    return (string) preg_replace('/[^a-z0-9]/', '', strtolower($s));
}

/** Loại tài khoản như tao-bao-cao.py; danh sách đã xác nhận được ưu tiên. */
function ads_type(string $domain, string $adv, string $name, string $legal, array $marks): string
{
    $m = $marks[$domain . '|' . $adv] ?? null;
    if ($m) {
        return $m['kind'] === 'third' ? ADS_TYPE_THIRD : ADS_TYPE_OWN;
    }
    $b = ads_brand($domain);
    $n = ads_norm($name) . '|' . ads_norm($legal);
    if (strlen($b) >= 4 && str_contains($n, $b)) {
        return ADS_TYPE_MAYBE;
    }
    if (strlen($b) >= 6 && str_contains($n, substr($b, 0, 5))) {
        return ADS_TYPE_MAYBE;
    }
    return ADS_TYPE_THIRD;
}

/* ---------------- gom số liệu ---------------- */

function ads_day(int $ts): ?DateTimeImmutable
{
    return $ts > 0 ? new DateTimeImmutable('@' . ($ts - $ts % 86400)) : null;
}

/** Đếm và xếp như Counter.most_common(): nhiều trước, bằng nhau giữ thứ tự gặp trước. */
function ads_most_common(array $items): array
{
    $c = [];
    foreach ($items as $x) {
        $c[$x] = ($c[$x] ?? 0) + 1;
    }
    $keys = array_keys($c);
    $pos  = array_flip($keys);
    usort($keys, fn($a, $b) => ($c[$b] <=> $c[$a]) ?: ($pos[$a] <=> $pos[$b]));
    $out = [];
    foreach ($keys as $k) {
        $out[(string) $k] = $c[$k];
    }
    return $out;
}

function ads_count_text(array $mc): string
{
    $o = [];
    foreach ($mc as $k => $v) {
        $o[] = $k . ' (' . $v . ')';
    }
    return implode(', ', $o);
}

/**
 * Dữ liệu đầy đủ của một số (lần quét, tên miền): tài khoản đã tính sẵn mọi cột và các mẫu đã mở.
 * $pairs: [[scan row, domain], ...]. Thứ tự tên miền giữ theo $pairs.
 * Trả về list các phần tử: ['scan' => row, 'domain' => d, 'accounts' => [...], 'opened' => [...]]; mỗi tài khoản có 'creatives' (mẫu đã mở).
 */
function ads_collect(array $pairs): array
{
    $out   = [];
    $advBy = [];
    foreach ($pairs as [$scan, $dom]) {
        $sid = (int) $scan['id'];
        if (!isset($advBy[$sid])) {
            $advBy[$sid] = [];
            foreach (rows('SELECT * FROM ads_advertisers WHERE scan_id = ?', [$sid]) as $a) {
                $advBy[$sid][$a['adv_id']] = $a;
            }
        }
        $marks = ads_marks((int) $scan['user_id']);
        // v0.47.0: tài khoản đã loại khỏi dự án (kind hide): bỏ khỏi bảng, số liệu, quốc gia và Excel
        $hide  = [];
        foreach ($marks as $mk => $mv) {
            if ($mv['kind'] === 'hide' && str_starts_with($mk, $dom . '|')) {
                $hide[substr($mk, strlen($dom) + 1)] = $mv;
            }
        }
        $hidden = [];
        $ref   = strtotime($scan['scanned_at'] . ' UTC');
        $crs   = rows('SELECT * FROM ads_creatives WHERE scan_id = ? AND domain = ? ORDER BY id', [$sid, $dom]);
        $gmode = !empty($scan['geo_mode']);
        $dr    = row('SELECT * FROM ads_domains WHERE scan_id = ? AND domain = ?', [$sid, $dom]) ?: [];
        // v0.38.0: số mẫu thật ở từng nước (bộ lọc vùng của Transparency Center), của tên miền và của từng tài khoản
        $geoAdv = $countries = [];
        if ($gmode) {
            foreach (rows('SELECT country, adv_id, n FROM ads_geo WHERE scan_id = ? AND domain = ?', [$sid, $dom]) as $r) {
                $geoAdv[$r['adv_id']][$r['country']] = (int) $r['n'];
            }
            $nAcc = $minus = [];
            foreach ($geoAdv as $adv => $byC) {
                foreach ($byC as $c => $n) {
                    if (isset($hide[$adv])) {
                        $minus[$c] = ($minus[$c] ?? 0) + $n;
                        continue;
                    }
                    $nAcc[$c] = ($nAcc[$c] ?? 0) + 1;
                }
            }
            foreach (rows('SELECT * FROM ads_countries WHERE scan_id = ? AND domain = ?', [$sid, $dom]) as $r) {
                $countries[] = ['iso' => $r['country'], 'name' => ads_country($r['country']), 'n' => max(0, (int) $r['n'] - ($minus[$r['country']] ?? 0)), 'accs' => $nAcc[$r['country']] ?? 0,
                    'bound' => $r['bound_lo'] !== '' && $r['bound_hi'] !== '' && $r['bound_lo'] !== $r['bound_hi'] ? $r['bound_lo'] . '–' . $r['bound_hi'] : $r['bound_lo'], 'end' => (bool) (int) $r['list_end'],
                    'link' => ADS_ATC . '/?region=' . $r['country'] . '&domain=' . $dom];
            }
            usort($countries, fn($a, $b) => ($b['n'] <=> $a['n']) ?: strcmp($a['name'], $b['name']));
        }
        $accs  = [];
        foreach (rows('SELECT * FROM ads_accounts WHERE scan_id = ? AND domain = ? ORDER BY id', [$sid, $dom]) as $g) {
            $adv    = $g['adv_id'];
            $a      = $advBy[$sid][$adv] ?? null;
            $name   = $a && $a['name'] !== '' ? $a['name'] : $g['name'];
            $legal  = $a['legal'] ?? '';
            if (isset($hide[$adv])) {
                $hidden[] = ['adv' => $adv, 'name' => $name, 'legal' => $legal, 'n' => (int) $g['n'], 'shared' => $hide[$adv]['shared'], 'domain' => $dom, 'scan_id' => $sid];
                continue;
            }
            $typ    = ads_type($dom, $adv, $name, $legal, $marks);
            $opened = array_values(array_filter($crs, fn($c) => $c['adv_id'] === $adv));
            if ($gmode) {
                $geoMc = [];
                $byC   = $geoAdv[$adv] ?? [];
                uksort($byC, fn($a, $b) => ($byC[$b] <=> $byC[$a]) ?: strcmp(ads_country($a), ads_country($b)));
                foreach ($byC as $c => $n) {
                    $geoMc[ads_country($c)] = $n;
                }
            } else {
                $geos = [];
                foreach ($opened as $c) {
                    foreach (array_filter(explode(',', $c['geo'])) as $gid) {
                        $geos[] = ads_geo($gid);
                    }
                }
                $geoMc = ads_most_common($geos);
            }
            $lo     = $a['total_lo'] ?? '';
            $hi     = $a['total_hi'] ?? '';
            $first  = (int) $g['first_ts'];
            $last   = (int) $g['last_ts'];
            $fmts   = [];
            foreach ([1 => (int) $g['f_text'], 2 => (int) $g['f_img'], 3 => (int) $g['f_vid']] as $k => $v) {
                if ($v) {
                    $fmts[] = ADS_FMT[$k] . ' ' . $v;
                }
            }
            $creatives = [];
            foreach ($opened as $c) {
                $cf = (int) $c['first_ts'];
                $cl = (int) $c['last_ts'];
                $creatives[] = [
                    'cr' => $c['cr_id'], 'fmt' => ADS_FMT[(int) $c['fmt']] ?? 'Khác', 'first' => ads_day($cf), 'last' => ads_day($cl), 'last_ts' => $cl,
                    'span' => $cf && $cl ? intdiv($cl - $cl % 86400 - ($cf - $cf % 86400), 86400) + 1 : null, 'days' => (int) $c['days'],
                    'active' => $cl && ($ref - $cl) < ADS_ACTIVE_DAYS * 86400,
                    'geo' => implode(', ', array_map('ads_geo', array_values(array_filter(explode(',', $c['geo']))))), 'funded' => $c['funded'],
                    'link' => ADS_ATC . '/advertiser/' . $adv . '/creative/' . $c['cr_id'] . '?region=anywhere',
                ];
            }
            $accs[] = [
                'adv' => $adv, 'name' => $name, 'legal' => $legal, 'verified' => $a ? ((int) $a['verified'] ? 'Có' : 'Không') : '', 'has_a' => (bool) $a,
                'country_iso' => $a['country'] ?? '', 'country' => ads_country($a['country'] ?? ''), 'type' => $typ, 'n' => (int) $g['n'], 'formats' => implode(', ', $fmts),
                'act' => (int) $g['active'], 'first' => ads_day($first), 'last' => ads_day($last), 'first_ts' => $first, 'last_ts' => $last,
                'span' => $first && $last ? intdiv($last - $last % 86400 - ($first - $first % 86400), 86400) + 1 : null, 'max_days' => (int) $g['max_days'],
                'geo' => $gmode ? ads_count_text($geoMc) : implode(', ', array_keys($geoMc)), 'geo_list' => array_map('strval', array_keys($geoMc)), 'geo_mc' => $geoMc,
                'n_opened' => count($opened), 'geo_mode' => $gmode,
                'total' => $lo !== '' && $hi !== '' && $lo !== $hi ? $lo . ' đến ' . $hi : $lo,
                'link' => ADS_ATC . '/advertiser/' . $adv . '?region=anywhere', 'creatives' => $creatives,
                'mark' => $marks[$dom . '|' . $adv] ?? null, 'scan_id' => (int) $scan['id'], 'domain' => $dom, 'scanned_at' => $scan['scanned_at'],
            ];
        }
        $out[] = ['scan' => $scan, 'domain' => $dom, 'accounts' => $accs, 'geo_mode' => $gmode, 'countries' => $countries, 'hidden' => $hidden,
            'list_end' => isset($dr['list_end']) ? (int) $dr['list_end'] : null, 'geo_end' => isset($dr['geo_end']) ? (int) $dr['geo_end'] : null];
    }
    return $out;
}

/* ---------------- Excel ---------------- */

/** Câu "đủ chưa" của một tên miền: liệt kê đủ mẫu và đủ nước (lần quét từ v0.38.0). */
function ads_complete_text(array $sl): string
{
    if (!$sl['geo_mode']) {
        return 'Bản quét cũ: quốc gia chỉ theo các mẫu đã mở';
    }
    $miss = [];
    if ($sl['list_end'] !== 1) {
        $miss[] = 'danh sách mẫu chưa chắc đủ';
    }
    if ($sl['geo_end'] !== 1) {
        $bad    = array_column(array_filter($sl['countries'], fn($c) => !$c['end']), 'name');
        $miss[] = $bad ? 'chưa liệt kê đủ ở ' . implode(', ', array_slice($bad, 0, 8)) . (count($bad) > 8 ? '…' : '') : 'chưa xét hết các nước';
    }
    return $miss ? 'Chưa: ' . implode('; ', $miss) : 'Có';
}

/** $slices: kết quả ads_collect (có thể đã lọc tài khoản). Trả về [bytes, tên file]. */
function ads_excel(array $slices): array
{
    $rank = [ADS_TYPE_OWN => 0, ADS_TYPE_MAYBE => 1, ADS_TYPE_THIRD => 2];
    $over = $accRows = $crRows = $geoRows = [];
    $dates = [];
    $order = [];
    $anyOld = false;
    foreach ($slices as $sl) {
        $accs = $sl['accounts'];
        if (!$accs) {
            continue; // như tao-bao-cao.py: tên miền không có tài khoản nào thì không có dòng
        }
        $dom      = $sl['domain'];
        $order[]  = $dom;
        $dates[]  = substr($sl['scan']['scanned_at'], 0, 10);
        $anyOld   = $anyOld || !$sl['geo_mode'];
        foreach ($accs as $x) { // mẫu đã mở (bản quét cũ): theo thứ tự tài khoản của dữ liệu, mẫu gần nhất trước
            $crs = $x['creatives'];
            usort($crs, fn($a, $b) => $b['last_ts'] <=> $a['last_ts']);
            foreach ($crs as $c) {
                $crRows[] = [$dom, $x['name'], $x['country'], $c['fmt'], $c['first'], $c['last'], $c['span'], $c['days'], $c['active'] ? 'Có' : 'Không',
                    $c['geo'] !== '' ? $c['geo'] : null, $c['funded'] !== '' ? $c['funded'] : null, $c['cr'], ['link' => $c['link']]];
            }
        }
        $sorted = $accs;
        usort($sorted, fn($a, $b) => ($rank[$a['type']] <=> $rank[$b['type']]) ?: ($b['n'] <=> $a['n']));
        foreach ($sorted as $x) {
            $accRows[] = [$dom, $x['name'], $x['legal'], $x['verified'], $x['country'], $x['type'], $x['n'], $x['formats'], $x['act'], $x['first'], $x['last'], $x['span'],
                $x['max_days'], $x['geo'] !== '' ? $x['geo'] : null, count($x['geo_list']), $x['total'], $x['adv'], ['link' => $x['link']]];
        }
        $reg = [];
        foreach ($accs as $x) {
            $reg[] = $x['country'] !== '' ? $x['country'] : 'Chưa rõ';
        }
        if ($sl['geo_mode']) {
            $geoMc = [];
            foreach ($sl['countries'] as $c) {
                if ($c['n'] > 0) {
                    $geoMc[$c['name']] = $c['n'];
                }
                $geoRows[] = [$dom, $c['name'], $c['iso'], $c['n'], $c['accs'], $c['bound'] !== '' ? $c['bound'] : null, $c['end'] ? 'Có' : 'Chưa', ['link' => $c['link']]];
            }
        } else {
            $geoDom = [];
            foreach ($accs as $x) {
                foreach ($x['creatives'] as $c) {
                    foreach ($c['geo'] !== '' ? explode(', ', $c['geo']) : [] as $g) {
                        $geoDom[] = $g;
                    }
                }
            }
            $geoMc = ads_most_common($geoDom);
        }
        $ownN   = count(array_filter($accs, fn($x) => $x['type'] !== ADS_TYPE_THIRD));
        $firsts = array_filter(array_column($accs, 'first_ts'));
        $over[] = [$dom, array_sum(array_column($accs, 'n')), count($accs), $ownN, count($accs) - $ownN, count(array_filter($accs, fn($x) => $x['act'] > 0)),
            ads_count_text(ads_most_common($reg)), count($geoMc), ($t = ads_count_text($geoMc)) !== '' ? $t : null,
            $firsts ? ads_day(min($firsts)) : null, ads_day(max(array_column($accs, 'last_ts'))), ads_complete_text($sl), ['link' => ADS_ATC . '/?region=anywhere&domain=' . $dom]];
    }
    $scanDate = $dates ? max($dates) : gmdate('Y-m-d');
    $sheets   = [
        'Tổng quan' => ['header' => true, 'freeze' => 'B2', 'filter' => true, 'widths' => [18, 12, 14, 14, 12, 16, 60, 10, 80, 14, 14, 24, 12], 'rows' => array_merge([[
            'Tên miền', 'Số mẫu quảng cáo', 'Số tài khoản nhà quảng cáo', 'Tài khoản có thể là chủ dự án', 'Tài khoản đối thủ', 'Tài khoản còn chạy (' . ADS_ACTIVE_DAYS . ' ngày gần đây)',
            'Nước đăng ký của các tài khoản', 'Số quốc gia chạy', 'Quốc gia chạy (số trong ngoặc là số mẫu hiển thị ở nước đó)', 'Mẫu chạy sớm nhất bắt đầu', 'Ngày hiển thị gần nhất',
            'Đã liệt kê đủ mẫu và đủ nước', 'Xem trên Transparency Center',
        ]], $over)],
        'Tài khoản nhà quảng cáo' => ['header' => true, 'freeze' => 'B2', 'filter' => true, 'widths' => [14, 34, 34, 9, 14, 18, 10, 22, 12, 13, 13, 12, 12, 60, 10, 16, 24, 10], 'rows' => array_merge([[
            'Tên miền', 'Tên tài khoản nhà quảng cáo', 'Tên pháp nhân đã xác minh', 'Đã xác minh', 'Nước đăng ký', 'Loại (tool đoán theo tên)', 'Số mẫu trên tên miền này', 'Định dạng',
            'Số mẫu còn chạy (' . ADS_ACTIVE_DAYS . ' ngày gần đây)', 'Ngày bắt đầu sớm nhất', 'Ngày hiển thị gần nhất', 'Thời gian chạy (ngày, từ đầu đến gần nhất)', 'Mẫu chạy lâu nhất (số ngày có hiển thị)',
            'Quốc gia chạy (số trong ngoặc là số mẫu của tài khoản ở nước đó)', 'Số quốc gia chạy', 'Tổng số quảng cáo của tài khoản (mọi tên miền)', 'Mã tài khoản', 'Xem mọi quảng cáo của tài khoản',
        ]], $accRows)],
    ];
    if ($geoRows) {
        $sheets['Quốc gia chạy'] = ['header' => true, 'freeze' => 'B2', 'filter' => true, 'widths' => [18, 26, 8, 14, 14, 14, 12, 12], 'rows' => array_merge([[
            'Tên miền', 'Quốc gia', 'Mã nước', 'Số mẫu hiển thị ở nước này', 'Số tài khoản chạy ở nước này', 'Google báo (ước lượng)', 'Đã liệt kê đủ', 'Xem trên Transparency Center',
        ]], $geoRows)];
    }
    if ($crRows) {
        $sheets['Mẫu quảng cáo đã mở'] = ['header' => true, 'freeze' => 'B2', 'filter' => true, 'widths' => [14, 34, 14, 10, 13, 13, 10, 10, 10, 60, 30, 26, 10], 'rows' => array_merge([[
            'Tên miền', 'Tài khoản nhà quảng cáo', 'Nước đăng ký', 'Định dạng', 'Ngày bắt đầu chạy', 'Ngày hiển thị gần nhất', 'Thời gian chạy (ngày)', 'Số ngày có hiển thị',
            'Còn chạy (' . ADS_ACTIVE_DAYS . ' ngày gần đây)', 'Quốc gia chạy', 'Bên trả tiền quảng cáo', 'Mã mẫu', 'Xem mẫu quảng cáo',
        ]], $crRows)];
    }
    $sheets['Ghi chú'] = ['boldFirstCol' => true, 'widths' => [32, 120], 'rows' => array_values(array_filter([
        ['Nguồn', 'Google Ads Transparency Center, mọi thời gian. Quét ngày ' . date('d/m/Y', (int) strtotime($scanDate)) . (count(array_unique($dates)) > 1 ? ' (mỗi tên miền lấy lần quét mới nhất)' : '') . '. Tạo bằng tool.backlinkaz.com, mục Google ADS → Quét dự án'],
        ['Số mẫu quảng cáo', 'Số mẫu (creative) Transparency Center còn lưu cho tên miền ở vùng "Anywhere". Tool cuộn hết danh sách tới trang cuối (trang không còn trang sau), nên đây là số đếm thật, không phải số ước lượng "~2K" Google hiện ở đầu trang'],
        ['Tài khoản nhà quảng cáo', 'Mỗi dòng là một tài khoản Google Ads có quảng cáo trỏ về tên miền'],
        ['Tên pháp nhân, nước đăng ký', 'Lấy từ trang Advertiser Details: Legal name và Based in'],
        ['Loại', 'Tên tài khoản hoặc pháp nhân chứa thương hiệu dự án thì ghi "Có thể là chủ dự án", còn lại là "Đối thủ". Tài khoản bạn đã xác nhận trên tool (nút Chủ dự án / Đối thủ) được ưu tiên: chủ dự án ghi "Chủ dự án (đã xác nhận)"'],
        ['Ngày bắt đầu, ngày gần nhất', 'Ngày hiển thị đầu tiên và gần nhất của mẫu mà Transparency Center ghi nhận. Dữ liệu chỉ lùi về tới thời điểm Google còn lưu'],
        ['Còn chạy', 'Có ngày hiển thị gần nhất trong ' . ADS_ACTIVE_DAYS . ' ngày trước ngày quét'],
        ['Số ngày có hiển thị', 'Trường số đi kèm mỗi mẫu trong dữ liệu Transparency Center. Tool hiểu là số ngày mẫu thực sự được hiển thị; Google không công bố định nghĩa'],
        ['Quốc gia chạy', 'Tool liệt kê lại danh sách mẫu của tên miền với bộ lọc vùng của Transparency Center cho từng nước (' . count(ads_geo_list()) . ' nước và vùng lãnh thổ), tới trang cuối. Số trong ngoặc là số mẫu thật hiển thị ở nước đó; một mẫu chạy ở nhiều nước được đếm ở mỗi nước. Không cần mở từng mẫu'],
        ['Đã liệt kê đủ', '"Có" khi danh sách mẫu và mọi nước đều được cuộn tới trang cuối. "Chưa" khi Google giới hạn giữa chừng hoặc trang không tải hết: số liệu của tên miền đó có thể thiếu, nên quét lại'],
        $anyOld ? ['Bản quét cũ', 'Lần quét trước v0.38.0 (có trang "Mẫu quảng cáo đã mở"): danh sách mẫu có thể chưa đủ và quốc gia chỉ lấy từ vài mẫu đã mở mỗi tài khoản, số trong ngoặc là số mẫu đã mở. Nên quét lại'] : null,
        ['Tổng số quảng cáo của tài khoản', 'Khoảng số quảng cáo của tài khoản trên mọi tên miền (số ước lượng của Google). Số lớn và nhiều tên miền khác nhau thường là agency hoặc affiliate'],
    ]))];
    $name = 'bao-cao-ads-' . $scanDate . '-' . ($order[0] ?? 'trong') . (count($order) > 1 ? '-va-' . (count($order) - 1) . '-mien-khac' : '') . '.xlsx';
    return [Xlsx::buildRich($sheets), $name];
}

/* ---------------- dữ liệu cho dashboard ---------------- */

/**
 * Mỗi tên miền lấy lần quét mới nhất trong phạm vi người dùng (quản trị viên: mọi người, hoặc một người qua $onlyUser).
 * Trả về các cặp [scan row, domain] theo tên miền A-Z.
 */
function ads_latest_pairs(array $user, ?int $onlyUser = null): array
{
    $where = 'WHERE 1 = 1';
    $args  = [];
    if (empty($user['is_admin'])) {
        $where .= ' AND s.user_id = ?';
        $args[] = (int) $user['id'];
    } elseif ($onlyUser) {
        $where .= ' AND s.user_id = ?';
        $args[] = $onlyUser;
    }
    $best = [];
    foreach (rows("SELECT s.*, d.domain AS d_domain FROM ads_domains d JOIN ads_scans s ON s.id = d.scan_id $where ORDER BY s.scanned_at, s.id", $args) as $r) {
        $best[$r['d_domain']] = $r; // về sau ghi đè: lần quét mới nhất thắng
    }
    ksort($best);
    $out = [];
    foreach ($best as $dom => $r) {
        unset($r['d_domain']);
        $out[] = [$r, $dom];
    }
    return $out;
}

/** Dòng phẳng cho bảng và bộ lọc dashboard (như tao-du-lieu-dashboard.py). */
function ads_flat(array $slices): array
{
    $out = [];
    foreach ($slices as $sl) {
        foreach ($sl['accounts'] as $x) {
            $out[] = $x + [
                'loai' => str_contains(mb_strtolower($x['type']), 'chủ dự án') ? 'Chủ dự án' : 'Đối thủ',
                'con_chay' => $x['act'] > 0 ? 'Còn chạy' : 'Đã ngừng',
                'nuoc_dk' => $x['country'] !== '' ? $x['country'] : 'Chưa rõ',
            ];
        }
    }
    return $out;
}


/* ---------------- quét trên máy chủ (v0.37.0) ----------------
 * Tiến trình nền bin/ads-worker.php mở Chrome không giao diện (lớp Chrome trong app/Render.php,
 * điều khiển qua đường ống, chạy dưới tài khoản không có quyền khi cron là root), nạp app/ads-collector.js vào trang
 * Transparency Center, giao tên miền rồi đọc tiến độ và kết quả. Cách lấy dữ liệu: chỉ nghe phản hồi
 * trang tự tải về, không đọc token, không tự gửi RPC; mở trang cách nhau ít nhất 2 giây; Google giới hạn liên tục thì dừng.
 * Chrome giữ nguyên dấu hiệu "HeadlessChrome", không giả làm trình duyệt người dùng. Mỗi lúc chỉ một lần quét.
 */
const ADS_JOB_ACTIVE   = ['queued', 'running'];
const ADS_JOB_MAX_HRS  = 6;    // một lần quét tối đa 6 giờ
const ADS_JOB_IDLE_MIN = 15;   // 15 phút không có tiến triển nào thì dừng
const ADS_JOB_PER_USER = 5;    // mỗi người tối đa 5 lần quét đang chờ / đang chạy

/** Máy chủ quét được chưa: [được, lý do]. Đọc kết quả cron đã thử mở Chrome (Render::probe), không mở Chrome trong yêu cầu web. */
function ads_server_ready(): array
{
    $st = Render::state();
    if (!$st) {
        return [false, 'Cron chưa kiểm tra Chrome trên máy chủ (đợi 1 phút sau khi cài).'];
    }
    return !empty($st['ok']) ? [true, 'Chrome ' . ($st['ver'] ?? '')] : [false, (string) ($st['why'] ?? 'Chrome chưa chạy được trên máy chủ')];
}

function ads_job_create(int $userId, array $domains): array
{
    $doms = [];
    foreach ($domains as $d) {
        if (($n = ads_norm_domain((string) $d)) !== '' && !in_array($n, $doms, true)) {
            $doms[] = $n;
        }
    }
    if (!$doms) {
        return [0, 'Chưa có tên miền hợp lệ.'];
    }
    if (count($doms) > ADS_MAX_DOMAINS) {
        return [0, 'Một lần quét tối đa ' . ADS_MAX_DOMAINS . ' tên miền.'];
    }
    if ((int) val("SELECT COUNT(*) FROM ads_jobs WHERE user_id = ? AND kind = 'domain' AND status IN ('queued','running')", [$userId]) >= ADS_JOB_PER_USER) {
        return [0, 'Bạn đang có ' . ADS_JOB_PER_USER . ' lần quét chờ hoặc đang chạy. Đợi xong bớt rồi thêm.'];
    }
    q('INSERT INTO ads_jobs (user_id, domains, per_adv, status, created_at) VALUES (?,?,?,?,?)', [$userId, implode(', ', $doms), 0, 'queued', now()]); // per_adv: bỏ từ v0.38.0 (không mở mẫu)
    return [(int) db()->lastInsertId(), null];
}

/** Câu tiến độ dễ đọc từ trạng thái collector đã lưu. */
function ads_job_line(array $job): string
{
    $p = (array) json_decode((string) $job['progress'], true);
    if ($job['status'] === 'queued') {
        // lần quét tên miền đi trước lần quét theo dõi; lần quét đang chạy luôn tính
        $ahead = ($job['kind'] ?? 'domain') === 'watch'
            ? (int) val("SELECT COUNT(*) FROM ads_jobs WHERE status IN ('queued','running') AND (kind = 'domain' OR id < ? OR status = 'running')", [$job['id']])
            : (int) val("SELECT COUNT(*) FROM ads_jobs WHERE status IN ('queued','running') AND ((kind = 'domain' AND id < ?) OR status = 'running')", [$job['id']]);
        return $ahead ? 'Đang chờ, trước còn ' . $ahead . ' lần quét' : ($job['msg'] !== '' ? $job['msg'] : 'Đang chờ máy chủ bắt đầu (tối đa 1 phút)');
    }
    if ($job['status'] !== 'running') {
        return $job['msg'];
    }
    if (!$p) {
        return 'Đang mở Chrome trên máy chủ…';
    }
    $cur  = (string) ($p['cur'] ?? '');
    $n    = (int) (($p['mau'] ?? [])[$cur] ?? 0);
    $b    = (array) (($p['bound'] ?? [])[$cur] ?? []);
    $gb   = !empty($b[0]) ? ', Google báo ' . ($b[0] === ($b[1] ?? '') || empty($b[1]) ? $b[0] : $b[0] . '–' . $b[1]) : '';
    $done = count((array) ($p['done'] ?? []));
    $tot  = count((array) ($p['req'] ?? [])) ?: 1;
    $line = ($job['kind'] ?? 'domain') === 'watch' ? 'Tài khoản' : 'Tên miền ' . min($tot, $done + 1) . '/' . $tot;
    $pr = (array) ($p['prog'] ?? []);
    if (($p['phase'] ?? '') === 'list') {
        $line .= ': đang liệt kê mẫu của ' . $cur . ' (' . $n . ' mẫu' . $gb . ')';
    } elseif (($p['phase'] ?? '') === 'adv') {
        $line .= ': ' . $cur . ' có ' . $n . ' mẫu; đang đọc trang tài khoản ' . (int) ($pr['i'] ?? 0) . '/' . (int) ($pr['n'] ?? 0);
    } elseif (($p['phase'] ?? '') === 'geo') {
        $left  = max(0, (int) ($pr['n'] ?? 0) - (int) ($pr['i'] ?? 0));
        $line .= ': ' . $cur . ' có ' . $n . ' mẫu; đang xét quốc gia ' . (int) ($pr['i'] ?? 0) . '/' . (int) ($pr['n'] ?? 0)
            . (!empty($pr['iso']) ? ' (' . ads_country((string) $pr['iso']) . ')' : '') . ', đã thấy ' . (int) ($pr['found'] ?? 0) . ' nước có quảng cáo'
            . ($left ? ', còn khoảng ' . max(1, (int) ceil($left / 60)) . ' phút cho tên miền này' : '');
    } else {
        $line .= ': ' . (string) ($p['phase'] ?? '');
    }
    return $line . (!empty($p['loi429']) ? '. Google đã báo 429: ' . (int) $p['loi429'] . ' lần' : '') . (!empty($p['msg']) ? '. ' . $p['msg'] : '');
}

/** Cron gọi mỗi phút: có lần quét đang chờ mà chưa có tiến trình nền thì bật tiến trình (chạy tách khỏi cron). */
function ads_worker_kick(): void
{
    ads_watch_daily();
    // lần quét "đang chạy" mà tiến trình đã chết (máy chủ khởi động lại…) thì trả về hàng đợi một lần, lần sau báo lỗi
    foreach (rows("SELECT * FROM ads_jobs WHERE status = 'running' AND beat_at < ?", [gmdate('Y-m-d H:i:s', time() - 300)]) as $j) {
        if (($j['runner'] ?? 'server') === 'pc' || !ads_worker_alive()) { // máy ở nhà: 5 phút không báo gì là đã ngắt
            $again = !str_contains((string) $j['msg'], 'chạy lại');
            q('UPDATE ads_jobs SET status = ?, msg = ?, finished_at = ?, runner = CASE WHEN parent_id IS NULL THEN \'server\' ELSE runner END WHERE id = ?', $again ? ['queued', 'Tiến trình quét bị ngắt, chạy lại từ đầu', null, $j['id']] : ['error', 'Tiến trình quét bị ngắt hai lần, đã dừng', now(), $j['id']]);
        }
    }
    if (!val("SELECT id FROM ads_jobs WHERE status = 'queued' AND runner = 'server' LIMIT 1") || ads_worker_alive() || !Chrome::canSpawn()) {
        return;
    }
    $php = PHP_BINARY !== '' && !str_contains(PHP_BINARY, 'fpm') ? PHP_BINARY : 'php';
    $cmd = 'nohup ' . escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/ads-worker.php') . ' >> ' . escapeshellarg(APP_ROOT . '/storage/ads-worker.log') . ' 2>&1 &';
    $p   = @proc_open(['/bin/sh', '-c', $cmd], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (is_resource($p)) {
        proc_close($p); // sh thoát ngay sau khi đưa tiến trình nền ra chạy
    }
}

function ads_worker_alive(): bool
{
    $f = @fopen(APP_ROOT . '/storage/ads-worker.lock', 'c');
    if (!$f) {
        return false;
    }
    $free = flock($f, LOCK_EX | LOCK_NB);
    if ($free) {
        flock($f, LOCK_UN);
    }
    fclose($f);
    return !$free;
}

/** Tiến trình nền: chạy lần lượt các lần quét đang chờ. Gọi từ bin/ads-worker.php. */
function ads_worker_run(): void
{
    $lock = fopen(APP_ROOT . '/storage/ads-worker.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return;
    }
    Chrome::sweep();
    while ($job = row("SELECT * FROM ads_jobs WHERE status = 'queued' AND runner = 'server' ORDER BY CASE kind WHEN 'geo' THEN 0 WHEN 'domain' THEN 1 ELSE 2 END, id LIMIT 1")) {
        $free = Render::freeMb();
        if ($free !== null && $free < (int) cfg('ads_min_free_mb', 600)) {
            q('UPDATE ads_jobs SET msg = ? WHERE id = ?', ['Đang chờ máy chủ còn đủ RAM (còn ' . $free . ' MB)', $job['id']]);
            break; // cron thử lại phút sau
        }
        // v0.42.0: máy ở nhà cũng nhận lần quét trong hàng đợi chung, nên nhận việc bằng một câu UPDATE (ai nhận trước thì được)
        if (q("UPDATE ads_jobs SET status = 'running', started_at = ?, beat_at = ? WHERE id = ? AND status = 'queued' AND runner = 'server'", [now(), now(), $job['id']])->rowCount() !== 1) {
            continue;
        }
        $job = ads_job_split($job, 'server');
        ads_job_run($job);
    }
    flock($lock, LOCK_UN);
}

/** Đánh giá một biểu thức trong trang, trả giá trị (JSON-được) hoặc null. */
function ads_eval(Chrome $c, string $sid, string $expr, float $timeout = 20)
{
    $r = $c->call('Runtime.evaluate', ['expression' => $expr, 'returnByValue' => true, 'awaitPromise' => true], $sid, $timeout);
    return $r && !isset($r['exceptionDetails']) ? ($r['result']['value'] ?? null) : null;
}

/** Mã chạy trong trang: nhận tin của collector (trạng thái, kết quả) cho tiến trình nền đọc, rồi chính collector.js. Chỉ ở khung trên cùng. */
function ads_page_script(): string
{
    $atc   = ads_atc_origin();
    $speed = $atc === ADS_ATC ? 1 : max(1, min(50, (int) cfg('ads_test_speed', 1)));
    $src   = strtr((string) file_get_contents(__DIR__ . '/ads-collector.js'), ['__COLLECTOR_VERSION__' => ADS_COLLECTOR_VERSION, '__SPEED__' => (string) $speed,
        '__GEO_LIST__' => json_encode(ads_geo_list()), '__GEO_MAP__' => json_encode(array_filter(ads_ct()['geo'], fn($iso) => isset(ads_ct()['countries'][$iso])), JSON_FORCE_OBJECT)]);
    // Tab mới (chưa có dấu trong sessionStorage) thì xóa trạng thái bộ thu thập còn lại trong localStorage từ lần quét trước:
    // hồ sơ Chrome của máy ở nhà được giữ giữa các lần quét, nên không được để bộ thu thập quét tiếp hay gửi lại kết quả cũ.
    // Trang tải lại trong cùng tab vẫn giữ trạng thái để quét tiếp.
    return "if (window.top === window) {\ntry { if (!sessionStorage.getItem('bzTab')) { localStorage.removeItem('bzAtcScanV2'); sessionStorage.setItem('bzTab', '1'); } } catch (e) {}\n"
        . "(function () { window.__bzSrv = { status: null, result: null }; window.addEventListener('message', function (ev) {"
        . " if (ev.source !== window || !ev.data || ev.data.__bz !== 'evt') return; if (ev.data.kind === 'status') window.__bzSrv.status = ev.data.status;"
        . " else if (ev.data.kind === 'result') window.__bzSrv.result = ev.data.payload; else if (ev.data.kind === 'interim') window.__bzSrv.interim = ev.data.payload; }); })();\n" . $src . "\n}";
}

function ads_job_set(int $id, array $f): void
{
    $f['beat_at'] = now();
    q('UPDATE ads_jobs SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?', [...array_values($f), $id]);
}

/**
 * Kết thúc một lần quét. v0.39.0: lần quét trên máy chủ bị Google giới hạn ($handoff) mà đã có máy ở nhà
 * thì các tên miền chưa quét xong thành một lần quét mới, xếp hàng cho máy ở nhà.
 */
function ads_job_end(array $job, string $status, string $msg, ?int $scan = null, array $doneDoms = [], bool $handoff = false): void
{
    // Bị Google giới hạn: phần còn lại chuyển sang máy kia (máy chủ → máy ở nhà nếu đã cài; máy ở nhà → máy chủ), chỉ chuyển một lần
    $kind = $job['kind'] ?? 'domain';
    $toPc = ($job['runner'] ?? 'server') === 'server';
    if ($handoff && $kind !== 'geo' && empty($job['parent_id']) && (!$toPc || ads_agent_count() > 0)) {
        $left = array_values(array_diff(array_filter(array_map('trim', explode(',', (string) $job['domains']))), $doneDoms));
        if ($left) {
            q('INSERT INTO ads_jobs (user_id, domains, per_adv, status, created_at, runner, parent_id, msg, kind, watch_id) VALUES (?,?,?,?,?,?,?,?,?,?)', [
                (int) $job['user_id'], implode(', ', $left), 0, 'queued', now(), $toPc ? 'pc' : 'server', (int) $job['id'],
                $toPc ? 'Chuyển từ máy chủ vì Google giới hạn; chờ máy ở nhà nhận' : 'Chuyển từ máy ở nhà vì Google giới hạn; chờ máy chủ nhận',
                $job['kind'] ?? 'domain', $job['watch_id'] ?? null,
            ]);
            $msg .= ' Phần còn lại (' . implode(', ', $left) . ') đã chuyển sang ' . ($toPc ? 'máy ở nhà' : 'máy chủ') . '.';
        }
    }
    ads_job_set((int) $job['id'], ['status' => $status, 'msg' => short($msg, 500), 'scan_id' => $scan ?? val('SELECT scan_id FROM ads_jobs WHERE id = ?', [$job['id']]), 'finished_at' => now(), 'rstate' => null]);
    $parentSt = !empty($job['parent_id']) ? (string) val('SELECT status FROM ads_jobs WHERE id = ?', [$job['parent_id']]) : '';
    if ($kind === 'geo' && $status !== 'done' && !empty($job['parent_id']) && in_array($parentSt, ['queued', 'running', 'done'], true)) {
        // phần nước của máy kia không xong: giao lại cho máy còn lại một lần, rồi thôi (lần quét ghi "chưa đủ" ở các nước đó)
        if (!(int) ($job['geo_try'] ?? 0)) {
            q('INSERT INTO ads_jobs (user_id, domains, per_adv, status, created_at, runner, parent_id, msg, kind, isos, geo_try) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
                (int) $job['user_id'], $job['domains'], 0, 'queued', now(), $toPc ? 'pc' : 'server', (int) $job['parent_id'], 'Xét nốt phần nước máy kia chưa xong', 'geo', $job['isos'], 1,
            ]);
        } else {
            ads_job_rebuild((int) $job['parent_id']);
        }
    }
    if ($kind === 'domain' && $status !== 'done') {
        // lần quét chính dừng hoặc lỗi: dừng luôn phần nước giao cho máy kia. Riêng khi bị Google giới hạn thì để phần nước
        // chạy nốt nếu đã có tên miền quét xong, để các tên miền đó vẫn đủ quốc gia (tên miền chuyển đi được quét lại đủ ở lần quét mới)
        if (!$handoff || !$doneDoms) {
            q("UPDATE ads_jobs SET status = 'stopped', msg = 'Lần quét chính đã dừng', finished_at = ? WHERE parent_id = ? AND kind = 'geo' AND status = 'queued'", [now(), (int) $job['id']]);
            q("UPDATE ads_jobs SET stop_req = 1 WHERE parent_id = ? AND kind = 'geo' AND status = 'running'", [(int) $job['id']]);
        }
        if ($scan === null && val('SELECT payload FROM ads_jobs WHERE id = ?', [$job['id']])) {
            ads_job_rebuild((int) $job['id']); // kết quả tạm đã có: ghi lại thành lần quét dở dang
        }
    }
}

/**
 * v0.43.0: dựng (hoặc ghi đè) lần quét của một lần quét tên miền từ dữ liệu của nó và các phần nước máy kia đã xong.
 * $status: 'running' (kết quả tạm), 'finished', 'partial'; null thì suy từ tình trạng lần quét chính.
 */
function ads_job_rebuild(int $mainId, ?string $status = null): array
{
    $main = row('SELECT * FROM ads_jobs WHERE id = ?', [$mainId]);
    $p    = $main ? json_decode((string) ($main['payload'] ?? ''), true) : null;
    if (!is_array($p) || empty($p['lines'])) {
        return [null, 'Chưa có dữ liệu'];
    }
    $status ??= in_array($main['status'], ADS_JOB_ACTIVE, true) ? 'running' : ($main['status'] === 'done' ? 'finished' : 'partial');
    $lines   = (array) $p['lines'];
    $mine    = array_flip(array_map('strval', (array) ($p['domains'] ?? [])));
    $sets    = [];
    $pending = false;
    foreach (rows("SELECT * FROM ads_jobs WHERE parent_id = ? AND kind = 'geo' ORDER BY id", [$mainId]) as $k) {
        $sets[(string) $k['isos']] = true;
        if (in_array($k['status'], ADS_JOB_ACTIVE, true)) {
            $pending = true;
        } elseif ($k['status'] === 'done') {
            $kp = json_decode((string) ($k['payload'] ?? ''), true);
            foreach ((array) ($kp['lines'] ?? []) as $ln) {
                if (is_string($ln) && preg_match('/^[QR]\|([^|]+)\|/', $ln, $m) && isset($mine[$m[1]])) {
                    $lines[] = $ln;
                }
            }
        }
    }
    if ($status === 'finished' && $pending) {
        $status = 'running';
    }
    $p = array_merge($p, ['lines' => $lines, 'geo_parts' => 1 + count($sets), 'geo_mode' => 1, 'status' => $status]);
    [$sid, $err] = ads_store((int) $main['user_id'], $p, $main['scan_id'] ? (int) $main['scan_id'] : null);
    if ($sid) {
        q('UPDATE ads_jobs SET scan_id = ? WHERE id = ?', [$sid, $mainId]);
    }
    return [$sid, $err];
}

/**
 * v0.43.0: nhận một lần quét tên miền thì, nếu máy kia đang rảnh, chia nước: máy nhận xét nửa số nước (thứ tự chẵn),
 * máy kia nhận một phần "geo" xét nửa còn lại cùng lúc. Trả về dòng lần quét đã cập nhật.
 */
function ads_job_split(array $job, string $claimer): array
{
    if (($job['kind'] ?? 'domain') !== 'domain' || trim((string) ($job['isos'] ?? '')) !== '') {
        return $job;
    }
    if ($claimer === 'server') {
        if (!ads_agent_online() || val("SELECT id FROM ads_jobs WHERE status = 'running' AND runner = 'pc' LIMIT 1")) {
            return $job;
        }
    } elseif (!Chrome::canSpawn() || !ads_server_ready()[0] || val("SELECT id FROM ads_jobs WHERE status = 'running' AND runner = 'server' LIMIT 1") || ads_worker_alive()) {
        return $job;
    }
    $all = array_column(ads_geo_list(), 0);
    $a   = $b = [];
    foreach ($all as $i => $iso) {
        if ($i % 2) {
            $b[] = $iso;
        } else {
            $a[] = $iso;
        }
    }
    q('UPDATE ads_jobs SET isos = ? WHERE id = ?', [implode(',', $a), $job['id']]);
    q('INSERT INTO ads_jobs (user_id, domains, per_adv, status, created_at, runner, parent_id, msg, kind, isos) VALUES (?,?,?,?,?,?,?,?,?,?)', [
        (int) $job['user_id'], $job['domains'], 0, 'queued', now(), $claimer === 'server' ? 'pc' : 'server', (int) $job['id'], 'Phần nước của lần quét #' . $job['id'], 'geo', implode(',', $b),
    ]);
    return row('SELECT * FROM ads_jobs WHERE id = ?', [$job['id']]) ?: $job;
}

/** Tài khoản đã biết trong 30 ngày (từ mọi lần quét): bộ thu thập không mở lại trang của các tài khoản này. */
function ads_known_advertisers(): array
{
    $out = [];
    foreach (rows("SELECT a.adv_id, a.name, a.legal, a.verified, a.country, a.total_lo, a.total_hi FROM ads_advertisers a JOIN ads_scans s ON s.id = a.scan_id
            WHERE s.scanned_at > ? AND a.name <> '' ORDER BY s.scanned_at DESC, a.id DESC LIMIT 20000", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]) as $r) {
        if (!isset($out[$r['adv_id']]) && count($out) < 5000) {
            $out[$r['adv_id']] = ['name' => $r['name'], 'legal' => $r['legal'], 'verified' => (int) $r['verified'], 'country' => $r['country'], 'lo' => $r['total_lo'], 'hi' => $r['total_hi']];
        }
    }
    return $out;
}

/**
 * Một nhịp theo dõi lần quét, dùng chung cho máy chủ (ads_job_run) và máy ở nhà (API /api/agent/jobs/{id}/tick).
 * $srv: window.__bzSrv của trang quét ({status, result}) hoặc null nếu không đọc được. $st: trạng thái giữ giữa các nhịp.
 * Trả về ['cmd' => lệnh gửi cho bộ thu thập hoặc null, 'end' => true khi lần quét đã kết thúc].
 */
function ads_job_tick(array $job, array &$st, ?array $srv, string $who): array
{
    $id  = (int) $job['id'];
    $st += ['t0' => time(), 'sig' => '', 'at' => time(), 'askedP' => false, 'stopped' => false];
    $cur = (array) ($srv['status'] ?? []);
    if ($cur) {
        unset($cur['log']);
        ads_job_set($id, ['progress' => json_encode($cur, JSON_UNESCAPED_UNICODE)]);
    } else {
        ads_job_set($id, []);
    }
    $kind = $job['kind'] ?? 'domain';
    // v0.43.0: kết quả tạm sau khi liệt kê xong mỗi tên miền: hiện ngay số mẫu, tài khoản, còn chạy; quốc gia điền sau
    if ($kind === 'domain' && !empty($srv['interim']) && is_array($srv['interim']) && (int) ($srv['interim']['seq'] ?? 0) > (int) ($st['iseq'] ?? 0) && empty($srv['result'])) {
        $st['iseq'] = (int) $srv['interim']['seq'];
        q('UPDATE ads_jobs SET payload = ? WHERE id = ?', [json_encode(array_merge($srv['interim'], ['ext_version' => $who . ' ' . ADS_COLLECTOR_VERSION]), JSON_UNESCAPED_UNICODE), $id]);
        ads_job_rebuild($id, 'running');
    }
    if (!empty($srv['result']) && is_array($srv['result'])) {
        $res   = array_merge($srv['result'], ['ext_version' => $who . ' ' . ADS_COLLECTOR_VERSION]);
        $phase = (string) ($cur['phase'] ?? '');
        $done  = (array) ($res['domains'] ?? []);
        if ($kind === 'geo') { // phần nước của máy này: lưu vào lần quét chính
            q('UPDATE ads_jobs SET payload = ? WHERE id = ?', [json_encode($res, JSON_UNESCAPED_UNICODE), $id]);
            if (($res['status'] ?? '') === 'partial') {
                ads_job_end($job, $phase === 'blocked' ? 'blocked' : 'stopped', 'Phần nước chưa xong');
            } else {
                ads_job_end($job, 'done', 'Xong phần nước');
                ads_job_rebuild((int) $job['parent_id']);
            }
            return ['cmd' => 'sent', 'end' => true];
        }
        if ($kind === 'domain') {
            q('UPDATE ads_jobs SET payload = ? WHERE id = ?', [json_encode($res, JSON_UNESCAPED_UNICODE), $id]);
            [$scan, $err] = ads_job_rebuild($id, ($res['status'] ?? '') === 'partial' ? 'partial' : 'finished');
        } else {
            [$scan, $err] = ads_watch_store($job, $res, $who);
        }
        $wait = $kind === 'domain' && val("SELECT id FROM ads_jobs WHERE parent_id = ? AND kind = 'geo' AND status IN ('queued','running') LIMIT 1", [$id]);
        if (!$scan) {
            ads_job_end($job, 'error', 'Không lưu được kết quả: ' . $err);
        } elseif (($res['status'] ?? '') === 'partial' && $kind !== 'watch') {
            ads_job_end($job, $phase === 'blocked' ? 'blocked' : 'stopped', ($phase === 'blocked' ? 'Google giới hạn giữa chừng; đã lưu các tên miền quét xong: ' : 'Đã dừng; đã lưu các tên miền quét xong: ') . implode(', ', $done), $scan, $done, $phase === 'blocked');
        } else {
            ads_job_end($job, 'done', $wait ? 'Xong phần máy này; máy kia đang xét nốt một nửa số nước, kết quả tự cập nhật' : 'Xong', $scan);
        }
        return ['cmd' => 'sent', 'end' => true];
    }
    $phase = (string) ($cur['phase'] ?? '');
    if (!$st['stopped'] && (int) val('SELECT stop_req FROM ads_jobs WHERE id = ?', [$id])) {
        $st['stopped'] = true;
        return ['cmd' => 'stop', 'end' => false];
    }
    if (in_array($phase, ['stopped', 'blocked', 'error'], true) && !($cur['chay'] ?? false)) {
        if (!empty($cur['done']) && !$st['askedP']) {
            $st['askedP'] = true;
            return ['cmd' => 'partial', 'end' => false];
        }
        if (!$st['askedP']) {
            ads_job_end($job, $phase === 'stopped' ? 'stopped' : $phase, $phase === 'stopped' ? 'Đã dừng trước khi quét xong tên miền nào.' : (string) ($cur['msg'] ?? 'Có lỗi.'), null, [], $phase === 'blocked');
            return ['cmd' => null, 'end' => true];
        }
    }
    $sig = json_encode([$cur['phase'] ?? '', $cur['cur'] ?? '', $cur['mau'] ?? [], $cur['done'] ?? [], $cur['prog'] ?? null, $cur['loi429'] ?? 0, $cur['tk'] ?? 0]);
    if ($sig !== $st['sig']) {
        $st['sig'] = $sig;
        $st['at']  = time();
    }
    if (time() - $st['at'] > ADS_JOB_IDLE_MIN * 60 || time() - $st['t0'] > ADS_JOB_MAX_HRS * 3600) {
        if (!empty($cur['done']) && !$st['stopped']) { // dừng bộ thu thập; nhịp sau xin phần đã quét xong
            $st['stopped'] = true;
            $st['at']      = time();
            return ['cmd' => 'stop', 'end' => false];
        }
        ads_job_end($job, 'error', time() - $st['t0'] > ADS_JOB_MAX_HRS * 3600 ? 'Quét quá ' . ADS_JOB_MAX_HRS . ' giờ, đã dừng.' : 'Không có tiến triển trong ' . ADS_JOB_IDLE_MIN . ' phút, đã dừng.');
        return ['cmd' => null, 'end' => true];
    }
    return ['cmd' => null, 'end' => false];
}

/** Lệnh bắt đầu quét (JavaScript, trả về true khi bộ thu thập đã nạp): tên miền, hoặc một tài khoản khi theo dõi. */
function ads_start_js(array $job): string
{
    $list = array_values(array_filter(array_map('trim', explode(',', (string) $job['domains']))));
    $kind = $job['kind'] ?? 'domain';
    $arg  = $kind === 'watch' ? 'domains: [], advs: ' . json_encode($list) : 'domains: ' . json_encode($list);
    $isos = trim((string) ($job['isos'] ?? '')) !== '' ? array_values(array_filter(explode(',', (string) $job['isos']))) : [];
    if ($isos) {
        $arg .= ', isos: ' . json_encode($isos);
    }
    if ($kind === 'geo') {
        $arg .= ', geoOnly: true';
    } elseif ($kind === 'domain') {
        $arg .= ', known: ' . json_encode((object) ads_known_advertisers(), JSON_UNESCAPED_UNICODE);
    }
    return 'window.postMessage({__bz: "cmd", cmd: "start", ' . $arg . '}, location.origin), !!window.__bzAtc';
}

/** Lệnh gửi cho bộ thu thập trong trang (JavaScript). */
function ads_cmd_js(string $cmd): string
{
    return 'window.postMessage({__bz: "cmd", cmd: ' . json_encode($cmd) . '}, location.origin), true';
}

function ads_job_run(array $job): void
{
    $id = (int) $job['id'];
    ads_job_set($id, ['status' => 'running', 'started_at' => now(), 'msg' => (string) $job['msg'], 'progress' => null]);
    $c = Chrome::launch(ADS_JOB_MAX_HRS * 3600 + 600);
    if (!$c) {
        ads_job_end($job, 'error', 'Không mở được Chrome trên máy chủ: ' . Chrome::$lastError);
        return;
    }
    try {
        $tid = (string) (($c->call('Target.createTarget', ['url' => 'about:blank']) ?? [])['targetId'] ?? '');
        $sid = $tid !== '' ? (string) (($c->call('Target.attachToTarget', ['targetId' => $tid, 'flatten' => true]) ?? [])['sessionId'] ?? '') : '';
        if ($sid === '') {
            ads_job_end($job, 'error', 'Không mở được tab trong Chrome');
            return;
        }
        $c->call('Page.enable', [], $sid);
        $c->call('Page.addScriptToEvaluateOnNewDocument', ['source' => ads_page_script()], $sid);
        $c->call('Page.navigate', ['url' => ads_atc_origin() . '/?region=anywhere'], $sid, 30);
        for ($i = 0; $i < 30 && ads_eval($c, $sid, 'document.readyState') !== 'complete'; $i++) {
            usleep(500000);
        }
        usleep(2000000);
        $ok   = ads_eval($c, $sid, ads_start_js($job));
        if ($ok !== true) {
            ads_job_end($job, 'blocked', 'Trang Transparency Center không tải được trên máy chủ (có thể Google chặn địa chỉ IP của máy chủ).', null, [], true);
            return;
        }
        $st = [];
        while (true) {
            usleep(5000000);
            $c->touchDir();
            $raw = ads_eval($c, $sid, 'JSON.stringify(window.__bzSrv || null)');
            if (!is_string($raw)) {
                ads_job_end($job, 'error', 'Chrome trên máy chủ không còn trả lời.');
                return;
            }
            $r = ads_job_tick($job, $st, (array) json_decode($raw, true), 'máy chủ');
            if ($r['cmd'] !== null) {
                ads_eval($c, $sid, ads_cmd_js($r['cmd']));
            }
            if ($r['end']) {
                return;
            }
        }
    } finally {
        $c->close();
    }
}

/* ---------------- máy ở nhà (v0.39.0) ---------------- */

const ADS_AGENT_VERSION = '1.0.2';
const ADS_AGENT_ONLINE  = 180; // máy ở nhà hỏi việc mỗi 30 giây; 3 phút không thấy là coi như tắt

function ads_agent_count(): int
{
    return (int) val('SELECT COUNT(*) FROM ads_agents WHERE revoked_at IS NULL');
}

/** Tạo khóa cho một máy ở nhà. Trả về khóa thật (chỉ hiện một lần). */
function ads_agent_create(string $name, int $by): string
{
    $key = 'bza_' . bin2hex(random_bytes(20));
    q('INSERT INTO ads_agents (name, prefix, key_hash, created_by, created_at) VALUES (?,?,?,?,?)', [short(trim($name) !== '' ? trim($name) : 'Máy ở nhà', 100), substr($key, 0, 10), hash('sha256', $key), $by, now()]);
    return $key;
}

/** Máy ở nhà theo khóa trong tiêu đề Authorization; ghi lần cuối thấy. */
function ads_agent_auth(): ?array
{
    $h = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer\s+(bza_[0-9a-f]{40})$/', trim($h), $m)) {
        return null;
    }
    $a = row('SELECT * FROM ads_agents WHERE key_hash = ? AND revoked_at IS NULL', [hash('sha256', $m[1])]);
    if ($a) {
        q('UPDATE ads_agents SET last_seen_at = ?, last_ip = ? WHERE id = ?', [now(), short((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 64), $a['id']]);
    }
    return $a ?: null;
}

/** Máy ở nhà còn hỏi việc gần đây không (để báo trên giao diện). */
function ads_agent_online(): ?array
{
    return row('SELECT * FROM ads_agents WHERE revoked_at IS NULL AND last_seen_at > ? ORDER BY last_seen_at DESC LIMIT 1', [gmdate('Y-m-d H:i:s', time() - ADS_AGENT_ONLINE)]) ?: null;
}

/** API cho máy ở nhà: POST /api/agent/ping | /api/agent/next | /api/agent/jobs/{id}/tick. Trả JSON, không mở phiên đăng nhập. */
function ads_agent_api(string $path): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    $out = function (int $code, array $data): void {
        http_response_code($code);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        $out(405, ['ok' => false, 'error' => 'Chỉ nhận POST']);
    }
    $agent = ads_agent_auth();
    if (!$agent) {
        $out(401, ['ok' => false, 'error' => 'Khóa máy ở nhà sai hoặc đã thu hồi. Tạo khóa mới ở Google ADS → Máy ở nhà.']);
    }
    $raw = (string) file_get_contents('php://input', false, null, 0, 20 * 1024 * 1024);
    $in  = json_decode($raw, true);
    $in  = is_array($in) ? $in : [];
    q('UPDATE ads_agents SET version = ?, host = ? WHERE id = ?', [short((string) ($in['version'] ?? ''), 20), short((string) ($in['host'] ?? ''), 100), $agent['id']]);
    if ($path === '/api/agent/ping') {
        $out(200, ['ok' => true, 'name' => $agent['name'], 'version' => ADS_AGENT_VERSION]);
    }
    if ($path === '/api/agent/next') {
        // việc đang chạy dở của chính máy này (máy khởi động lại giữa chừng) thì trả lại hàng đợi trước
        q("UPDATE ads_jobs SET status = 'queued', rstate = NULL, runner = CASE WHEN parent_id IS NULL THEN 'server' ELSE runner END WHERE runner = 'pc' AND status = 'running' AND agent_id = ?", [$agent['id']]);
        // v0.42.0: chia việc với máy chủ. Trước hết lần quét chuyển sang vì máy chủ bị giới hạn, rồi tới mọi lần quét đang chờ
        // trong hàng đợi chung (tên miền trước, theo dõi sau); ai nhận trước thì được.
        foreach (rows("SELECT * FROM ads_jobs WHERE status = 'queued' AND (runner = 'pc' OR (runner = 'server' AND kind <> 'geo')) ORDER BY CASE WHEN runner = 'pc' THEN 0 ELSE 1 END, CASE kind WHEN 'geo' THEN 0 WHEN 'domain' THEN 1 ELSE 2 END, id LIMIT 5") as $j) {
            $st = q("UPDATE ads_jobs SET status = 'running', runner = 'pc', agent_id = ?, started_at = ?, beat_at = ?, msg = ?, progress = NULL, rstate = NULL WHERE id = ? AND status = 'queued'",
                [$agent['id'], now(), now(), 'Máy ở nhà đang quét', $j['id']]);
            if ($st->rowCount() === 1) {
                $j    = ads_job_split(row('SELECT * FROM ads_jobs WHERE id = ?', [$j['id']]), 'pc');
                $doms = array_values(array_filter(array_map('trim', explode(',', (string) $j['domains']))));
                $out(200, ['ok' => true, 'job' => ['id' => (int) $j['id'], 'domains' => $doms, 'atc' => ads_atc_origin(), 'script' => ads_page_script(), 'start' => ads_start_js($j)], 'poll' => 30]);
            }
        }
        $out(200, ['ok' => true, 'job' => null, 'poll' => 30, 'agent_version' => ADS_AGENT_VERSION]);
    }
    if (preg_match('#^/api/agent/jobs/(\d+)/tick$#', $path, $m)) {
        $job = row("SELECT * FROM ads_jobs WHERE id = ? AND runner = 'pc' AND agent_id = ?", [(int) $m[1], $agent['id']]);
        if (!$job || $job['status'] !== 'running') {
            $out(200, ['ok' => true, 'cmd' => 'stop', 'end' => true]); // việc đã kết thúc hoặc đã giao lại: máy ở nhà đóng Chrome
        }
        if (!empty($in['error'])) {
            ads_job_end($job, 'error', 'Máy ở nhà: ' . short((string) $in['error'], 300));
            $out(200, ['ok' => true, 'cmd' => null, 'end' => true]);
        }
        $st = (array) json_decode((string) ($job['rstate'] ?? ''), true);
        $r  = ads_job_tick($job, $st, isset($in['srv']) && is_array($in['srv']) ? $in['srv'] : null, 'máy ở nhà');
        if (!$r['end']) {
            q('UPDATE ads_jobs SET rstate = ? WHERE id = ?', [json_encode($st), $job['id']]);
        }
        $out(200, ['ok' => true] + $r);
    }
    $out(404, ['ok' => false, 'error' => 'Không có đường dẫn này']);
}
