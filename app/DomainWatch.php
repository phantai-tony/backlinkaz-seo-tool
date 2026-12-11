<?php
/**
 * Domain theo dõi: các tên miền đã chọn (từ lô Check tên miền, lô Check ref domain hoặc dán tay) được xếp vào từng lô theo dõi
 * (ví dụ "Sport", "Finance"), kèm ghi chú. Cron tự tra lại theo lịch tùy tình trạng để biết tên nào sắp hết hạn, đã hết hạn,
 * đang chờ xóa hoặc đã đăng ký được; mỗi lần đổi kết luận ghi vào lịch sử.
 *
 * Bảng (APP_SCHEMA 13): dw_lists (lô theo dõi), dw_items (tên miền + kết quả mới nhất), dw_events (lịch sử thay đổi).
 * Tra cứu dùng chung dc_check() của app/DomainCheck.php (RDAP → WHOIS → DNS, cùng nhịp hỏi chậm).
 */
declare(strict_types=1);

const DW_MAX_ITEMS = 5000; // số tên tối đa mỗi lô theo dõi

/** Nhóm kết luận hiện trên trang theo dõi: khóa => [nhãn, các kết luận, màu]. */
const DW_GROUPS = [
    'free'    => ['Đăng ký được', ['available', 'ask_reg', 'maybe_free', 'premium'], 'good'],
    'drop'    => ['Sắp bị xóa · chờ chuộc', ['pending_del', 'redemption'], 'serious'],
    'expired' => ['Đã hết hạn', ['expired'], 'warning'],
    'soon'    => ['Sắp hết hạn', ['expiring'], 'warning'],
    'active'  => ['Còn hạn', ['active', 'registered'], 'muted'],
    'other'   => ['Chưa có kết quả', ['pending', 'error', 'invalid'], 'muted'],
];

function dw_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS dw_lists (
            id $pk, user_id BIGINT NOT NULL, name VARCHAR(150) NOT NULL, note VARCHAR(300) NULL, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS dw_items (
            id $pk, list_id BIGINT NOT NULL, user_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, tld VARCHAR(63) NOT NULL DEFAULT '',
            note VARCHAR(500) NULL, origin VARCHAR(190) NULL, cc_rd INT NULL, cc_score SMALLINT NULL, ah_dr DOUBLE NULL, ah_rd INT NULL,
            verdict VARCHAR(16) NOT NULL DEFAULT 'pending', info VARCHAR(500) NULL, source VARCHAR(8) NULL, registrar VARCHAR(190) NULL,
            created_on DATETIME NULL, expires_on DATETIME NULL, statuses VARCHAR(500) NULL, nameservers VARCHAR(500) NULL,
            changed_at DATETIME NULL, change_text VARCHAR(190) NULL, added_at DATETIME NOT NULL, checked_at DATETIME NULL,
            next_check_at DATETIME NULL, tries INT NOT NULL DEFAULT 0, lock_token VARCHAR(32) NULL, locked_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS dw_events (
            id $pk, item_id BIGINT NOT NULL, at DATETIME NOT NULL, verdict_from VARCHAR(16) NULL, verdict_to VARCHAR(16) NOT NULL, expires_on DATETIME NULL)$tail",
    ];
}

function dw_indexes(): array
{
    return [
        'dw_lists_user' => 'CREATE INDEX dw_lists_user ON dw_lists (user_id, id)',
        'dw_items_key'  => 'CREATE UNIQUE INDEX dw_items_key ON dw_items (list_id, domain)',
        'dw_items_user' => 'CREATE INDEX dw_items_user ON dw_items (user_id, domain)',
        'dw_items_due'  => 'CREATE INDEX dw_items_due ON dw_items (next_check_at)',
        'dw_events_item'=> 'CREATE INDEX dw_events_item ON dw_events (item_id, id)',
    ];
}

/** Nhóm (khóa DW_GROUPS) của một kết luận. */
function dw_group(string $verdict): string
{
    foreach (DW_GROUPS as $k => [, $vs]) {
        if (in_array($verdict, $vs, true)) {
            return $k;
        }
    }
    return 'other';
}

/**
 * Lần tra tiếp theo tùy tình trạng: tên đăng ký được / đang chờ xóa tra mỗi 12–24 giờ (có thể bị người khác lấy, hoặc sắp được thả),
 * tên sắp hết hạn mỗi ngày, còn hạn 31–60 ngày mỗi 3 ngày, còn lâu mỗi 7 ngày.
 */
function dw_next(string $verdict, ?string $expires): string
{
    $h = match ($verdict) {
        'pending_del', 'redemption', 'expired' => 12,
        'available', 'ask_reg', 'maybe_free', 'premium', 'expiring' => 24,
        'active' => ($d = dc_days_left($expires)) !== null && $d <= 60 ? 72 : 168,
        default => 168,
    };
    return gmdate('Y-m-d H:i:s', time() + $h * 3600);
}

function dw_list(int $id, int $userId): ?array
{
    return row('SELECT * FROM dw_lists WHERE id = ? AND user_id = ?', [$id, $userId]);
}

function dw_lists(int $userId): array
{
    return rows('SELECT id, name FROM dw_lists WHERE user_id = ? ORDER BY name', [$userId]);
}

function dw_list_create(int $userId, string $name, string $note = ''): int
{
    $name = mb_substr(trim($name), 0, 150) ?: 'Theo dõi ' . lc_dt(now(), 'd/m/Y');
    $have = val('SELECT id FROM dw_lists WHERE user_id = ? AND name = ?', [$userId, $name]);
    if ($have) {
        return (int) $have;
    }
    q('INSERT INTO dw_lists (user_id, name, note, created_at) VALUES (?,?,?,?)', [$userId, $name, mb_substr(trim($note), 0, 300) ?: null, now()]);
    return (int) db()->lastInsertId();
}

/**
 * Thêm tên vào lô theo dõi. Mỗi phần tử: ['domain' =>, 'tld' =>, tùy chọn: 'origin', 'cc_rd', 'cc_score', 'ah_dr', 'ah_rd',
 * và kết quả đã có ('verdict', 'source', 'registrar', 'created_on', 'expires_on', 'statuses', 'nameservers', 'note' -> info, 'checked_at')].
 * Tên đã có trong lô: cập nhật chỉ số / ghi chú nếu có. Trả về [số tên mới, số tên đã có].
 */
function dw_add(int $listId, int $userId, array $entries, string $note = ''): array
{
    $have  = array_column(rows('SELECT id, domain FROM dw_items WHERE list_id = ?', [$listId]), 'id', 'domain');
    $room  = DW_MAX_ITEMS - count($have);
    $note  = mb_substr(trim($note), 0, 500);
    $new   = 0;
    $dup   = 0;
    foreach ($entries as $e) {
        $d = (string) $e['domain'];
        $m = [$e['cc_rd'] ?? null, $e['cc_score'] ?? null, $e['ah_dr'] ?? null, $e['ah_rd'] ?? null];
        if (isset($have[$d])) {
            $dup++;
            q('UPDATE dw_items SET cc_rd = COALESCE(?, cc_rd), cc_score = COALESCE(?, cc_score), ah_dr = COALESCE(?, ah_dr), ah_rd = COALESCE(?, ah_rd)' . ($note !== '' ? ', note = ?' : '') . ' WHERE id = ?',
                array_merge($m, $note !== '' ? [$note] : [], [$have[$d]]));
            continue;
        }
        if ($new >= $room) {
            break;
        }
        $v       = (string) ($e['verdict'] ?? 'pending');
        $checked = $e['checked_at'] ?? null;
        $fresh   = $checked && !in_array($v, ['pending', 'error'], true) && strtotime($checked . ' UTC') > time() - 86400;
        q('INSERT INTO dw_items (list_id, user_id, domain, tld, note, origin, cc_rd, cc_score, ah_dr, ah_rd, verdict, info, source, registrar, created_on, expires_on, statuses, nameservers, added_at, checked_at, next_check_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', array_merge([$listId, $userId, $d, (string) $e['tld'], $note !== '' ? $note : null, isset($e['origin']) ? mb_substr((string) $e['origin'], 0, 190) : null], $m, [
            $fresh ? $v : 'pending', $fresh ? ($e['note'] ?? null) : null, $fresh ? ($e['source'] ?? null) : null, $fresh ? ($e['registrar'] ?? null) : null,
            $fresh ? ($e['created_on'] ?? null) : null, $fresh ? ($e['expires_on'] ?? null) : null, $fresh ? ($e['statuses'] ?? null) : null, $fresh ? ($e['nameservers'] ?? null) : null,
            now(), $fresh ? $checked : null, $fresh ? dw_next($v, $e['expires_on'] ?? null) : now(),
        ]));
        $have[$d] = (int) db()->lastInsertId();
        $new++;
    }
    return [$new, $dup];
}

/** Nhận các tên tới lượt tra (khóa để không tra trùng). */
function dw_claim(int $limit, ?int $listId = null): array
{
    $token = bin2hex(random_bytes(8));
    $stale = gmdate('Y-m-d H:i:s', time() - 300);
    $w     = 'next_check_at IS NOT NULL AND next_check_at <= ? AND (locked_at IS NULL OR locked_at < ?)';
    $p     = [now(), $stale];
    if ($listId) {
        $w  .= ' AND list_id = ?';
        $p[] = $listId;
    }
    $ids = array_column(rows("SELECT id FROM dw_items WHERE $w ORDER BY next_check_at, id LIMIT " . max(1, $limit), $p), 'id');
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_map('intval', $ids));
    q("UPDATE dw_items SET lock_token = ?, locked_at = ? WHERE id IN ($in) AND (locked_at IS NULL OR locked_at < ?)", [$token, now(), $stale]);
    return rows('SELECT * FROM dw_items WHERE lock_token = ? ORDER BY id', [$token]);
}

/** Tra các tên đã nhận trong khoảng $seconds giây; ghi lịch sử khi kết luận hoặc ngày hết hạn đổi. Trả về số tên đã tra xong. */
function dw_run(array $items, int $seconds = 15): int
{
    $end  = microtime(true) + $seconds;
    $done = 0;
    foreach ($items as $i => $it) {
        if ($i > 0 && microtime(true) > $end) {
            break;
        }
        $r = dc_check((string) $it['domain'], (string) $it['tld']);
        $v = $r['verdict'];
        if ($v === 'error') {
            $tries = (int) $it['tries'] + 1;
            $next  = gmdate('Y-m-d H:i:s', time() + ([1 => 120, 2 => 300, 3 => 900][$tries] ?? 86400));
            q('UPDATE dw_items SET verdict = ?, info = ?, tries = ?, next_check_at = ?, lock_token = NULL, locked_at = NULL WHERE id = ?', [
                $it['checked_at'] ? $it['verdict'] : 'error', short($r['note'] . '. Tự thử lại sau', 480), $tries > 3 ? 0 : $tries, $next, $it['id'],
            ]);
            $done++;
            continue;
        }
        $old     = (string) $it['verdict'];
        $oldExp  = $it['expires_on'] ? substr((string) $it['expires_on'], 0, 10) : null;
        $newExp  = $r['expires'] ? substr((string) $r['expires'], 0, 10) : null;
        $change  = null;
        if ($old !== 'pending' && $old !== 'error' && $old !== $v) {
            $change = (DC_VERDICTS[$old][0] ?? $old) . ' → ' . (DC_VERDICTS[$v][0] ?? $v);
        } elseif ($oldExp && $newExp && $newExp > $oldExp && in_array($v, ['active', 'expiring'], true)) {
            $change = 'Đã gia hạn tới ' . lc_dt($r['expires'], 'd/m/Y');
        }
        if ($change !== null || $old === 'pending') {
            q('INSERT INTO dw_events (item_id, at, verdict_from, verdict_to, expires_on) VALUES (?,?,?,?,?)', [$it['id'], now(), in_array($old, ['pending', 'error'], true) ? null : $old, $v, $r['expires']]);
        }
        q('UPDATE dw_items SET verdict = ?, info = ?, source = ?, registrar = ?, created_on = ?, expires_on = ?, statuses = ?, nameservers = ?, tries = 0, checked_at = ?, next_check_at = ?, lock_token = NULL, locked_at = NULL'
            . ($change !== null ? ', changed_at = ?, change_text = ?' : '') . ' WHERE id = ?', array_merge([
            $v, $r['note'] !== '' ? short($r['note'], 480) : null, $r['source'], $r['registrar'] ? short($r['registrar'], 180) : null, $r['created'], $r['expires'],
            $r['statuses'] ? short(implode(', ', $r['statuses']), 480) : null, $r['ns'] ? short(implode(', ', array_slice($r['ns'], 0, 6)), 480) : null,
            now(), dw_next($v, $r['expires']),
        ], $change !== null ? [now(), short($change, 180)] : [], [$it['id']]));
        $done++;
    }
    $left = array_slice($items, $done);
    if ($left) {
        q('UPDATE dw_items SET lock_token = NULL, locked_at = NULL WHERE id IN (' . implode(',', array_map(fn($x) => (int) $x['id'], $left)) . ')');
    }
    return $done;
}

/** Cron: tra các tên theo dõi tới lượt trong khoảng $seconds giây. */
function dw_run_queue(int $seconds = 10): int
{
    $end = microtime(true) + $seconds;
    $n   = 0;
    while (microtime(true) < $end && ($items = dw_claim(10))) {
        $n += dw_run($items, (int) max(1, $end - microtime(true)));
    }
    return $n;
}

/** Số tên theo nhóm của một lô (hoặc mọi lô của người dùng khi $listId = 0), kèm số tên đổi trong 7 ngày. */
function dw_stats(int $userId, int $listId = 0): array
{
    $w = $listId ? 'list_id = ?' : 'user_id = ?';
    $s = array_fill_keys(array_keys(DW_GROUPS), 0);
    foreach (rows("SELECT verdict, COUNT(*) n FROM dw_items WHERE $w GROUP BY verdict", [$listId ?: $userId]) as $r) {
        $s[dw_group((string) $r['verdict'])] += (int) $r['n'];
    }
    $s['total']   = array_sum($s);
    $s['changed'] = (int) val("SELECT COUNT(*) FROM dw_items WHERE $w AND changed_at >= ?", [$listId ?: $userId, gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
    $s['queue']   = (int) val("SELECT COUNT(*) FROM dw_items WHERE $w AND next_check_at <= ? AND verdict = 'pending'", [$listId ?: $userId, now()]);
    return $s;
}

/** Các tên (đã chuẩn hóa) của người dùng đang được theo dõi: [tên => [id lô => tên lô, …]]. */
function dw_watched(int $userId, array $domains): array
{
    if (!$domains) {
        return [];
    }
    $out = [];
    foreach (array_chunk(array_values(array_unique($domains)), 500) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        foreach (rows("SELECT i.domain, l.id, l.name FROM dw_items i JOIN dw_lists l ON l.id = i.list_id WHERE i.user_id = ? AND i.domain IN ($in)", array_merge([$userId], $chunk)) as $r) {
            $out[$r['domain']][(int) $r['id']] = $r['name'];
        }
    }
    return $out;
}

/** Bảng xuất file. */
function dw_export_rows(array $items, array $lists): array
{
    $out = [['STT', 'Tên miền', 'Lô theo dõi', 'Kết quả', 'Ngày đăng ký', 'Ngày hết hạn', 'Còn (ngày)', 'Nhà đăng ký', 'Ghi chú', 'Thay đổi gần nhất', 'Ngày thay đổi',
        'RD chất lượng ước tính (Common Crawl)', 'Điểm CC', 'DR Ahrefs', 'RD Ahrefs', 'Nguồn', 'Ngày thêm', 'Ngày tra gần nhất', 'Thông tin tra cứu']];
    foreach (array_values($items) as $i => $it) {
        $left  = dc_days_left($it['expires_on']);
        $out[] = [$i + 1, $it['domain'], $lists[$it['list_id']] ?? '', DC_VERDICTS[$it['verdict']][0] ?? $it['verdict'], lc_dt($it['created_on'], 'd/m/Y'), lc_dt($it['expires_on'], 'd/m/Y'),
            $left === null ? '' : $left, (string) $it['registrar'], (string) $it['note'], (string) $it['change_text'], lc_dt($it['changed_at']),
            $it['cc_rd'] !== null ? (int) $it['cc_rd'] : '', $it['cc_score'] !== null ? (int) $it['cc_score'] : '', $it['ah_dr'] !== null ? (float) $it['ah_dr'] : '', $it['ah_rd'] !== null ? (int) $it['ah_rd'] : '',
            (string) $it['origin'], lc_dt($it['added_at']), lc_dt($it['checked_at']), (string) $it['info']];
    }
    return $out;
}
