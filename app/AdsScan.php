<?php
/**
 * Quét quảng cáo đối thủ (v0.36.0).
 *
 * Phần quét chạy trong Chrome của người dùng (extension trong thư mục extension/): extension mở Google Ads Transparency
 * Center, chỉ nghe phản hồi mà chính trang tải về (SearchCreatives, GetAdvertiserById, GetCreativeById), rồi gửi kết quả
 * về POST /api/ads/scans kèm khóa extension của người dùng. Máy chủ không gọi Transparency Center.
 *
 * Dữ liệu gửi lên là các dòng như atc-collector.js (phân cách bằng |):
 *   T|thời điểm quét (unix)
 *   G|tên miền|mã TK|tên TK|số mẫu|văn bản|hình ảnh|video|còn chạy 7 ngày|bắt đầu|gần nhất|số ngày hiển thị lớn nhất
 *   O|tên miền|mã mẫu|mã TK|định dạng|bắt đầu|gần nhất|số ngày hiển thị        (mẫu đã mở)
 *   A|mã TK|tên TK|tên pháp nhân|đã xác minh(0/1)|nước đăng ký(ISO-2)|tổng QC từ|tổng QC đến
 *   D|mã mẫu|mã TK|mã vùng Google (2000 + mã số ISO, cách nhau dấu phẩy)|bên trả tiền
 *   B|tên miền|Google báo từ|đến                                          (thêm ở extension: số mẫu Google báo)
 * Báo cáo Excel giữ đúng mẫu 4 trang của tao-bao-cao.py.
 */
declare(strict_types=1);

const ADS_ATC          = 'https://adstransparency.google.com';
const ADS_ACTIVE_DAYS  = 7;
const ADS_FMT          = [1 => 'Văn bản', 2 => 'Hình ảnh', 3 => 'Video'];
const ADS_MAX_BYTES    = 8000000;
const ADS_MAX_LINES    = 200000;
const ADS_MAX_DOMAINS  = 30;
const ADS_EXT_VERSION  = '1.0.0';
const ADS_TYPE_OWN     = 'Chính sàn (đã xác nhận)';
const ADS_TYPE_MAYBE   = 'Có thể là chính sàn';
const ADS_TYPE_THIRD   = 'Bên thứ ba';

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
        // kind: own = đã xác nhận là chính sàn, third = đã xác nhận là bên thứ ba. user_id 0 = danh sách chung (chỉ quản trị viên sửa).
        "CREATE TABLE IF NOT EXISTS ads_own (id $pk, user_id BIGINT NOT NULL DEFAULT 0, domain VARCHAR(190) NOT NULL, adv_id VARCHAR(40) NOT NULL,
            kind VARCHAR(8) NOT NULL DEFAULT 'own', note VARCHAR(300) NOT NULL DEFAULT '', created_at DATETIME NOT NULL)$tail",
        // Khóa cho extension: chỉ lưu bản băm SHA-256; khóa thật chỉ hiện một lần lúc tạo.
        "CREATE TABLE IF NOT EXISTS api_keys (id $pk, user_id BIGINT NOT NULL, name VARCHAR(100) NOT NULL DEFAULT '', prefix VARCHAR(16) NOT NULL DEFAULT '',
            key_hash CHAR(64) NOT NULL, scope VARCHAR(20) NOT NULL DEFAULT 'ads', created_at DATETIME NOT NULL, last_used_at DATETIME NULL, revoked_at DATETIME NULL)$tail",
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
        'api_keys_hash' => 'CREATE UNIQUE INDEX api_keys_hash ON api_keys (key_hash)',
        'api_keys_user' => 'CREATE INDEX api_keys_user ON api_keys (user_id)',
    ];
}

/** Danh sách chính sàn dùng chung có sẵn (chinh-san.csv). Chạy một lần khi nâng cấp. */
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

/* ---------------- khóa extension ---------------- */

/** Tạo khóa mới cho người dùng; trả về khóa thật (chỉ hiện lần này). */
function api_key_create(int $userId, string $name): string
{
    $key = 'bzk_' . bin2hex(random_bytes(20));
    q('INSERT INTO api_keys (user_id, name, prefix, key_hash, scope, created_at) VALUES (?,?,?,?,?,?)', [$userId, short($name !== '' ? $name : 'Extension', 100), substr($key, 0, 10), hash('sha256', $key), 'ads', now()]);
    return $key;
}

/** Người dùng của một khóa còn hiệu lực, hoặc null. */
function api_key_user(string $key): ?array
{
    if (!preg_match('/^bzk_[a-f0-9]{40}$/', $key)) {
        return null;
    }
    $k = row('SELECT * FROM api_keys WHERE key_hash = ? AND revoked_at IS NULL', [hash('sha256', $key)]);
    if (!$k) {
        return null;
    }
    $u = row('SELECT * FROM users WHERE id = ?', [(int) $k['user_id']]);
    if ($u) {
        q('UPDATE api_keys SET last_used_at = ? WHERE id = ?', [now(), $k['id']]);
    }
    return $u ?: null;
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

/* ---------------- nhận dữ liệu từ extension ---------------- */

function ads_norm_domain(string $d): string
{
    $d = strtolower(trim($d));
    $d = (string) preg_replace('#^https?://#', '', $d);
    $d = (string) preg_replace('#^www\.#', '', $d);
    $d = (string) preg_replace('#[/?\#].*$#', '', $d);
    return preg_match('/^[a-z0-9]([a-z0-9-]{0,62}\.)+[a-z0-9-]{2,63}$/', $d) ? $d : '';
}

/**
 * Đọc các dòng G/O/A/D/B/T. Trả về [dữ liệu, lỗi]. Dòng hỏng bị bỏ qua; mọi ô được cắt độ dài.
 * Dữ liệu: ['T' => int, 'G' => [...], 'O' => [...], 'A' => [adv => ...], 'D' => [cr => ...], 'B' => [dom => [lo, hi]], 'order' => [...]].
 */
function ads_parse(array $lines): array
{
    $out = ['T' => 0, 'G' => [], 'O' => [], 'A' => [], 'D' => [], 'B' => [], 'order' => []];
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
                    $out['B'][$dom] = [$big($p[2]), $big($p[3])];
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
function ads_store(int $userId, array $payload): array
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
    $status = ($payload['status'] ?? '') === 'partial' ? 'partial' : 'finished';
    $opened = array_values(array_filter($d['O'], fn($o) => isset($d['D'][$o['cr']])));
    $pdo    = db();
    $pdo->beginTransaction();
    try {
        q('INSERT INTO ads_scans (user_id, created_at, scanned_at, per_adv, domains, status, err429, ext_version, n_accounts, n_creatives, n_opened) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
            $userId, now(), gmdate('Y-m-d H:i:s', $T), max(1, min(20, (int) ($payload['per_adv'] ?? 3))), short(implode(', ', $doms), 2000), $status,
            max(0, min(100000, (int) ($payload['err429'] ?? 0))), short((string) ($payload['ext_version'] ?? ''), 20), count($d['G']), array_sum(array_column($d['G'], 'n')), count($opened),
        ]);
        $sid = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO ads_domains (scan_id, domain, creatives, accounts, bound_lo, bound_hi) VALUES (?,?,?,?,?,?)');
        foreach ($doms as $dom) {
            $gs = array_filter($d['G'], fn($g) => $g['domain'] === $dom);
            $ins->execute([$sid, $dom, array_sum(array_column($gs, 'n')), count($gs), $d['B'][$dom][0] ?? '', $d['B'][$dom][1] ?? '']);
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
    foreach (['ads_creatives', 'ads_advertisers', 'ads_accounts', 'ads_domains'] as $t) {
        q("DELETE FROM $t WHERE scan_id = ?", [$scanId]);
    }
    q('DELETE FROM ads_scans WHERE id = ?', [$scanId]);
    $pdo->commit();
}

/* ---------------- phân loại chính sàn / bên thứ ba ---------------- */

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
        $ref   = strtotime($scan['scanned_at'] . ' UTC');
        $crs   = rows('SELECT * FROM ads_creatives WHERE scan_id = ? AND domain = ? ORDER BY id', [$sid, $dom]);
        $accs  = [];
        foreach (rows('SELECT * FROM ads_accounts WHERE scan_id = ? AND domain = ? ORDER BY id', [$sid, $dom]) as $g) {
            $adv    = $g['adv_id'];
            $a      = $advBy[$sid][$adv] ?? null;
            $name   = $a && $a['name'] !== '' ? $a['name'] : $g['name'];
            $legal  = $a['legal'] ?? '';
            $typ    = ads_type($dom, $adv, $name, $legal, $marks);
            $opened = array_values(array_filter($crs, fn($c) => $c['adv_id'] === $adv));
            $geos   = [];
            foreach ($opened as $c) {
                foreach (array_filter(explode(',', $c['geo'])) as $gid) {
                    $geos[] = ads_geo($gid);
                }
            }
            $geoMc  = ads_most_common($geos);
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
                'geo' => implode(', ', array_keys($geoMc)), 'geo_list' => array_keys($geoMc), 'n_opened' => count($opened),
                'total' => $lo !== '' && $hi !== '' && $lo !== $hi ? $lo . ' đến ' . $hi : $lo,
                'link' => ADS_ATC . '/advertiser/' . $adv . '?region=anywhere', 'creatives' => $creatives,
                'mark' => $marks[$dom . '|' . $adv] ?? null, 'scan_id' => (int) $scan['id'], 'domain' => $dom, 'scanned_at' => $scan['scanned_at'],
            ];
        }
        $out[] = ['scan' => $scan, 'domain' => $dom, 'accounts' => $accs];
    }
    return $out;
}

/* ---------------- Excel đúng mẫu 4 trang ---------------- */

/** $slices: kết quả ads_collect (có thể đã lọc tài khoản). Trả về [bytes, tên file]. */
function ads_excel(array $slices): array
{
    $rank = [ADS_TYPE_OWN => 0, ADS_TYPE_MAYBE => 1, ADS_TYPE_THIRD => 2];
    $over = $accRows = $crRows = [];
    $dates = [];
    $order = [];
    foreach ($slices as $sl) {
        $accs = $sl['accounts'];
        if (!$accs) {
            continue; // như tao-bao-cao.py: tên miền không có tài khoản nào thì không có dòng
        }
        $dom      = $sl['domain'];
        $order[]  = $dom;
        $dates[]  = substr($sl['scan']['scanned_at'], 0, 10);
        foreach ($accs as $x) { // mẫu đã mở: theo thứ tự tài khoản của dữ liệu, mẫu gần nhất trước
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
                $x['max_days'], $x['geo'] !== '' ? $x['geo'] : null, $x['n_opened'], $x['total'], $x['adv'], ['link' => $x['link']]];
        }
        $geoDom = $reg = [];
        foreach ($accs as $x) {
            foreach ($x['creatives'] as $c) {
                foreach ($c['geo'] !== '' ? explode(', ', $c['geo']) : [] as $g) {
                    $geoDom[] = $g;
                }
            }
            $reg[] = $x['country'] !== '' ? $x['country'] : 'Chưa rõ';
        }
        $ownN   = count(array_filter($accs, fn($x) => $x['type'] !== ADS_TYPE_THIRD));
        $firsts = array_filter(array_column($accs, 'first_ts'));
        $over[] = [$dom, array_sum(array_column($accs, 'n')), count($accs), $ownN, count($accs) - $ownN, count(array_filter($accs, fn($x) => $x['act'] > 0)),
            ads_count_text(ads_most_common($reg)), ($t = ads_count_text(ads_most_common($geoDom))) !== '' ? $t : null,
            $firsts ? ads_day(min($firsts)) : null, ads_day(max(array_column($accs, 'last_ts'))), ['link' => ADS_ATC . '/?region=anywhere&domain=' . $dom]];
    }
    $scanDate = $dates ? max($dates) : gmdate('Y-m-d');
    $nOpen    = count($crRows);
    $sheets   = [
        'Tổng quan' => ['header' => true, 'freeze' => 'B2', 'filter' => true, 'widths' => [18, 12, 14, 14, 12, 16, 60, 80, 14, 14, 12], 'rows' => array_merge([[
            'Tên miền', 'Số mẫu quảng cáo', 'Số tài khoản nhà quảng cáo', 'Tài khoản có thể là chính sàn', 'Tài khoản bên thứ ba', 'Tài khoản còn chạy (' . ADS_ACTIVE_DAYS . ' ngày gần đây)',
            'Nước đăng ký của các tài khoản', 'Quốc gia chạy (số trong ngoặc là số mẫu đã mở có hiển thị ở nước đó)', 'Mẫu chạy sớm nhất bắt đầu', 'Ngày hiển thị gần nhất', 'Xem trên Transparency Center',
        ]], $over)],
        'Tài khoản nhà quảng cáo' => ['header' => true, 'freeze' => 'B2', 'filter' => true, 'widths' => [14, 34, 34, 9, 14, 18, 10, 22, 12, 13, 13, 12, 12, 50, 10, 16, 24, 10], 'rows' => array_merge([[
            'Tên miền', 'Tên tài khoản nhà quảng cáo', 'Tên pháp nhân đã xác minh', 'Đã xác minh', 'Nước đăng ký', 'Loại (Claude suy đoán theo tên)', 'Số mẫu trên tên miền này', 'Định dạng',
            'Số mẫu còn chạy (' . ADS_ACTIVE_DAYS . ' ngày gần đây)', 'Ngày bắt đầu sớm nhất', 'Ngày hiển thị gần nhất', 'Thời gian chạy (ngày, từ đầu đến gần nhất)', 'Mẫu chạy lâu nhất (số ngày có hiển thị)',
            'Quốc gia chạy (theo các mẫu đã mở)', 'Số mẫu đã mở để lấy quốc gia', 'Tổng số quảng cáo của tài khoản (mọi tên miền)', 'Mã tài khoản', 'Xem mọi quảng cáo của tài khoản',
        ]], $accRows)],
        'Mẫu quảng cáo đã mở' => ['header' => true, 'freeze' => 'B2', 'filter' => true, 'widths' => [14, 34, 14, 10, 13, 13, 10, 10, 10, 60, 30, 26, 10], 'rows' => array_merge([[
            'Tên miền', 'Tài khoản nhà quảng cáo', 'Nước đăng ký', 'Định dạng', 'Ngày bắt đầu chạy', 'Ngày hiển thị gần nhất', 'Thời gian chạy (ngày)', 'Số ngày có hiển thị',
            'Còn chạy (' . ADS_ACTIVE_DAYS . ' ngày gần đây)', 'Quốc gia chạy', 'Bên trả tiền quảng cáo', 'Mã mẫu', 'Xem mẫu quảng cáo',
        ]], $crRows)],
        'Ghi chú' => ['boldFirstCol' => true, 'widths' => [32, 120], 'rows' => [
            ['Nguồn', 'Google Ads Transparency Center, vùng "Anywhere", mọi thời gian. Quét ngày ' . date('d/m/Y', (int) strtotime($scanDate)) . (count(array_unique($dates)) > 1 ? ' (mỗi tên miền lấy lần quét mới nhất)' : '') . '. Tạo bằng tool.backlinkaz.com, mục Quét quảng cáo đối thủ'],
            ['Số mẫu quảng cáo', 'Số mẫu (creative) Transparency Center còn lưu cho tên miền. Một mẫu có thể có nhiều biến thể'],
            ['Tài khoản nhà quảng cáo', 'Mỗi dòng là một tài khoản Google Ads có quảng cáo trỏ về tên miền'],
            ['Tên pháp nhân, nước đăng ký', 'Lấy từ trang Advertiser Details: Legal name và Based in'],
            ['Loại', 'Tên tài khoản hoặc pháp nhân chứa thương hiệu sàn thì ghi "Có thể là chính sàn", còn lại là "Bên thứ ba". Tài khoản bạn đã xác nhận trên tool (nút Chính sàn / Bên thứ ba) được ưu tiên: chính sàn ghi "Chính sàn (đã xác nhận)"'],
            ['Ngày bắt đầu, ngày gần nhất', 'Ngày hiển thị đầu tiên và gần nhất của mẫu mà Transparency Center ghi nhận. Dữ liệu chỉ lùi về tới thời điểm Google còn lưu'],
            ['Còn chạy', 'Có ngày hiển thị gần nhất trong ' . ADS_ACTIVE_DAYS . ' ngày trước ngày quét'],
            ['Số ngày có hiển thị', 'Trường số đi kèm mỗi mẫu trong dữ liệu Transparency Center. Tool hiểu là số ngày mẫu thực sự được hiển thị; Google không công bố định nghĩa'],
            ['Quốc gia chạy', 'Lấy từ danh sách vùng của từng mẫu đã mở. Lần quét này mở ' . $nOpen . ' mẫu: với mỗi tài khoản, mẫu mới nhất, rồi mẫu đang chạy và mẫu chạy lâu nhất (số mẫu mỗi tài khoản đặt khi quét). Mẫu chưa mở thì chưa biết nước, nên danh sách quốc gia có thể thiếu'],
            ['Giới hạn tốc độ', 'Transparency Center trả lỗi 429 (quá nhiều yêu cầu) khi mở mẫu quá nhanh, nên extension mở khoảng 1 mẫu mỗi 7 đến 10 giây và nghỉ 30 giây khi gặp lỗi'],
            ['Nội dung mẫu quảng cáo', 'Transparency Center hiển thị mẫu dưới dạng ảnh, không có chữ để chép ra bảng. Bấm "Mở" ở cột cuối để xem từng mẫu'],
            ['Tổng số quảng cáo của tài khoản', 'Khoảng số quảng cáo của tài khoản trên mọi tên miền. Số lớn và nhiều tên miền khác nhau thường là agency hoặc affiliate'],
        ]],
    ];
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
                'loai' => str_contains(mb_strtolower($x['type']), 'chính sàn') ? 'Chính sàn' : 'Bên thứ ba',
                'con_chay' => $x['act'] > 0 ? 'Còn chạy' : 'Đã ngừng',
                'nuoc_dk' => $x['country'] !== '' ? $x['country'] : 'Chưa rõ',
            ];
        }
    }
    return $out;
}
