<?php
/**
 * Check link & index hàng loạt cho backlink (Entity, Textlink báo, Báo PR…). Từ v0.29.0 là một mục; trước đó là hai mục Check index và Check link.
 * Chuyển từ CRM quantri.backlinkaz.com (bản 1.74) sang tool, chạy độc lập: bảng, cấu hình và API key Serper riêng.
 *
 * - Công cụ KHÔNG gửi truy vấn nào tới Google: mỗi link hỏi Serper.dev (SERP API) bằng truy vấn "site:tên-miền/đường-dẫn",
 *   nên VPS không bị Google chặn. Tốn 1 truy vấn / link, thêm 1 truy vấn xác nhận nếu lần đầu chưa thấy.
 * - Trước khi hỏi Google, công cụ luôn mở thử link: mã trạng thái thật, chuỗi chuyển hướng, thẻ noindex, link trỏ về website khách.
 *   Nhờ vậy báo cáo tách được "chưa index" khỏi "link chết / chuyển hướng / không cho index".
 * - Mỗi lô có một kiểu check (index_mode, xem LC_INDEX_MODES): hỏi Google link còn sống (bỏ link chết và link chuyển hướng), mọi link, hoặc không hỏi.
 *   Cột lc_batches.kind và check_live còn giữ cho dữ liệu cũ nhưng không còn quyết định gì: mọi lô là kind = link, check_live = 1
 *   (db_migrate chuyển lô Check index cũ ở APP_SCHEMA 30; loại gốc lưu ở cột origin: index, index:0 nếu lô từng tắt mở thử link, link).
 * - Hàng đợi: lc_links.next_check_at <= bây giờ là tới lượt. Trang lô tự chạy từng nhóm nhỏ khi đang mở;
 *   bin/cron.php (mỗi phút) chạy phần còn lại và các lần check lại theo lịch.
 * - Cấu hình lưu ở bảng meta (khóa lc:cfg, API key mã hóa bằng app_key), trạng thái chạy ở khóa lc:state.
 * - Giờ lưu trong CSDL là UTC như phần còn lại của tool; hiển thị theo giờ Việt Nam (lc_dt).
 *
 * Bảng (tạo trong db_migrate, APP_SCHEMA 3): lc_batches (lô), lc_links (link + kết quả mới nhất), lc_checks (lịch sử từng lần check).
 */
declare(strict_types=1);

const LC_SERPER_URL = 'https://google.serper.dev/search';
const LC_SERPER_ACCOUNT_URL = 'https://google.serper.dev/account'; // số credit còn lại (không tốn credit)
const LC_MAX_LINKS = 2000;      // số link tối đa của một lô
const LC_WEB_CHUNK = 8;         // số link mỗi lượt khi chạy từ trang lô (giữ mỗi request ngắn)
// Trình duyệt thông thường: nhiều trang chặn (403) công cụ tự xưng là bot, làm sai mã trạng thái thật mà người dùng thấy
const LC_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
const LC_BODY_CAP = 1500000;    // chỉ đọc tối đa ~1,5 MB mỗi trang khi kiểm tra link sống

/** Kết luận hiển thị của một link: nhãn + màu nhãn (class .badge). */
const LC_VERDICTS = [
    'indexed' => ['Đã index', 'good'],
    'not_indexed' => ['Chưa index', 'warning'],
    'dead' => ['Link chết', 'critical'],
    'redirect' => ['Chuyển hướng', 'info'],
    'noindex' => ['Không cho index', 'serious'],
    'unchecked' => ['Không check index', 'muted'],
    'error' => ['Lỗi kiểm tra', 'muted'],
    'pending' => ['Đang chờ', 'muted'],
];
/** Tên miền đã đổi hẳn sang tên mới: hỏi thêm ở tên mới khi tên cũ không có kết quả. */
const LC_HOST_ALIASES = ['twitter.com' => 'x.com'];
/** Tham số chỉ đổi ngôn ngữ / cách hiển thị: Google index "trang?locale=vi_VN" thì vẫn là chính trang đó. */
const LC_VIEW_PARAMS = ['locale', 'hl', 'lang', 'language', 'gl', 'ref', 'amp', 'm', 'mibextid', 'igshid', 'igsh', 'si', 'feature', '_rdr'];
/** Tên miền phụ chỉ ngôn ngữ / quốc gia / thiết bị: cùng một trang với bản không có tên miền phụ (vi.gravatar.com ~ gravatar.com). */
const LC_LOCALE_SUBS = ['www', 'm', 'mobile', 'amp', 'web', 'vi', 'vn', 'en', 'us', 'uk', 'fr', 'de', 'es', 'it', 'pt', 'br', 'ru', 'jp', 'ja', 'kr', 'ko',
    'cn', 'zh', 'tw', 'hk', 'id', 'th', 'in', 'au', 'ca', 'nl', 'pl', 'tr', 'my', 'sg', 'ph'];

/** Câu lệnh tạo bảng, gọi từ db_migrate() trong bootstrap.php. $pk / $tail theo MySQL hoặc SQLite. */
function lc_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS lc_batches (
            id $pk, user_id BIGINT NOT NULL, kind VARCHAR(8) NOT NULL DEFAULT 'index', index_mode VARCHAR(8) NOT NULL DEFAULT 'all',
            name VARCHAR(190) NOT NULL, client VARCHAR(120) NOT NULL DEFAULT '', target_domain VARCHAR(190) NULL,
            check_live TINYINT NOT NULL DEFAULT 1, auto_recheck TINYINT NOT NULL DEFAULT 1, share_token VARCHAR(64) NULL, note VARCHAR(300) NULL,
            created_at DATETIME NOT NULL, updated_at DATETIME NULL, origin VARCHAR(8) NULL)$tail",
        "CREATE TABLE IF NOT EXISTS lc_links (
            id $pk, batch_id BIGINT NOT NULL, sort INT NOT NULL DEFAULT 0, url TEXT NOT NULL, url_hash CHAR(40) NOT NULL,
            verdict VARCHAR(16) NOT NULL DEFAULT 'pending', index_status VARCHAR(16) NULL, matched_url TEXT NULL,
            live_status VARCHAR(16) NULL, http_code SMALLINT NULL, final_url TEXT NULL, noindex TINYINT NULL, link_found TINYINT NULL, link_rel VARCHAR(60) NULL,
            chain TEXT NULL, first_code SMALLINT NULL,
            note VARCHAR(500) NULL, queries INT NOT NULL DEFAULT 0, check_count INT NOT NULL DEFAULT 0, err_count INT NOT NULL DEFAULT 0,
            manual TINYINT NOT NULL DEFAULT 0, auto_verdict VARCHAR(16) NULL, manual_by BIGINT NULL, manual_at DATETIME NULL,
            first_indexed_at DATETIME NULL, last_checked_at DATETIME NULL, next_check_at DATETIME NULL,
            lock_token VARCHAR(32) NULL, locked_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS lc_checks (
            id $pk, link_id BIGINT NOT NULL, checked_at DATETIME NOT NULL, verdict VARCHAR(16) NOT NULL, index_status VARCHAR(16) NULL,
            live_status VARCHAR(16) NULL, http_code SMALLINT NULL, matched_url TEXT NULL, queries INT NOT NULL DEFAULT 0, note VARCHAR(500) NULL)$tail",
    ];
}

/** Chỉ mục của 3 bảng (tên => câu lệnh), tạo cùng lúc với các chỉ mục khác của tool. */
function lc_indexes(): array
{
    return [
        'lc_batches_user' => 'CREATE INDEX lc_batches_user ON lc_batches (user_id, kind, id)',
        'lc_batches_share' => 'CREATE UNIQUE INDEX lc_batches_share ON lc_batches (share_token)',
        'lc_links_key' => 'CREATE UNIQUE INDEX lc_links_key ON lc_links (batch_id, url_hash)',
        'lc_links_due' => 'CREATE INDEX lc_links_due ON lc_links (next_check_at)',
        'lc_links_verdict' => 'CREATE INDEX lc_links_verdict ON lc_links (batch_id, verdict)',
        'lc_links_lock' => 'CREATE INDEX lc_links_lock ON lc_links (lock_token)',
        'lc_checks_link' => 'CREATE INDEX lc_checks_link ON lc_checks (link_id)',
        'lc_checks_at' => 'CREATE INDEX lc_checks_at ON lc_checks (checked_at)',
    ];
}

/* ---------- Giờ Việt Nam, số ---------- */

/** Giờ UTC trong CSDL -> chuỗi giờ Việt Nam. $fmt theo date(): 'd/m/Y H:i' hoặc 'd/m/Y'. */
function lc_dt(?string $utc, string $fmt = 'd/m/Y H:i'): string
{
    if (!$utc) {
        return '';
    }
    $t = strtotime($utc . ' UTC');
    return $t ? gmdate($fmt, $t + 7 * 3600) : '';
}

/** Số có dấu chấm ngăn hàng nghìn: 1.234. */
function lc_n(int|float|null $n): string
{
    return number_format((float) ($n ?? 0), 0, ',', '.');
}

/** Ai được dùng Check link & index (tốn credit Serper của hệ thống): quản trị viên, hoặc mọi tài khoản nếu đã bật ở Cài đặt Serper. */
function lc_allowed(?array $user): bool
{
    return $user && ((int) $user['is_admin'] === 1 || setting('lc_all_users') === '1');
}

/** Ý nghĩa mã trạng thái HTTP: [nhãn, màu badge]. Mã 0 = không kết nối được (kèm lý do). */
function lc_status_label(?int $code, string $err = ''): array
{
    $names = [
        200 => 'OK – hoạt động bình thường', 201 => 'Created', 202 => 'Accepted – máy chủ nhận yêu cầu, chưa trả nội dung', 203 => 'Non-Authoritative Information',
        204 => 'No Content – trang trống', 206 => 'Partial Content',
        300 => 'Multiple Choices', 301 => 'Chuyển hướng vĩnh viễn', 302 => 'Chuyển hướng tạm thời', 303 => 'See Other – chuyển hướng', 304 => 'Not Modified',
        307 => 'Chuyển hướng tạm thời (307)', 308 => 'Chuyển hướng vĩnh viễn (308)',
        400 => 'Bad Request – yêu cầu không hợp lệ', 401 => 'Unauthorized – cần đăng nhập', 402 => 'Payment Required', 403 => 'Forbidden – bị chặn / cấm truy cập',
        404 => 'Not Found – không tìm thấy trang', 405 => 'Method Not Allowed', 406 => 'Not Acceptable – bị từ chối', 408 => 'Request Timeout',
        409 => 'Conflict', 410 => 'Gone – trang đã bị xóa vĩnh viễn', 418 => "I'm a teapot – trang chặn công cụ", 429 => 'Too Many Requests – bị giới hạn truy cập',
        451 => 'Bị chặn vì lý do pháp lý',
        500 => 'Internal Server Error – lỗi máy chủ', 501 => 'Not Implemented', 502 => 'Bad Gateway', 503 => 'Service Unavailable – máy chủ tạm ngưng / quá tải',
        504 => 'Gateway Timeout', 508 => 'Loop Detected', 520 => 'Cloudflare: lỗi không xác định từ máy chủ gốc', 521 => 'Cloudflare: máy chủ gốc không hoạt động',
        522 => 'Cloudflare: máy chủ gốc không phản hồi', 523 => 'Cloudflare: không tới được máy chủ gốc', 524 => 'Cloudflare: máy chủ gốc xử lý quá lâu',
        525 => 'Cloudflare: lỗi bắt tay SSL', 526 => 'Cloudflare: chứng chỉ SSL không hợp lệ', 530 => 'Cloudflare: lỗi tên miền / máy chủ gốc',
    ];
    if (!$code) return [$err !== '' ? $err : 'Không kết nối được', 'critical'];
    $cls = $code >= 500 ? 'critical' : ($code >= 400 ? ($code === 403 || $code === 429 || $code === 401 ? 'serious' : 'critical') : ($code >= 300 ? 'info' : 'good'));
    return [$names[$code] ?? ($code >= 500 ? 'Lỗi máy chủ' : ($code >= 400 ? 'Lỗi phía yêu cầu' : ($code >= 300 ? 'Chuyển hướng' : 'Thành công'))), $cls];
}

/** Nhóm mã trạng thái: 2xx, 3xx, 4xx, 5xx, err (không kết nối được). */
function lc_status_class(?int $code): string
{
    if ($code === null) return '';
    if ($code <= 0) return 'err';
    return intdiv($code, 100) . 'xx';
}

/** Chuỗi chuyển hướng dạng chữ: "301 → https://b.com/ → 200". */
function lc_chain_text(?string $json): string
{
    $chain = json_decode((string)$json, true) ?: [];
    if (count($chain) < 2) return '';
    $parts = [];
    foreach ($chain as $i => $h) $parts[] = ($i ? $h[1] . ' ' : '') . ((int)$h[0] ?: 'lỗi');
    return implode(' → ', $parts);
}

/** Kết quả chọn được khi sửa tay. */
const LC_MANUAL_VERDICTS = ['indexed', 'not_indexed', 'redirect', 'noindex', 'dead'];

/**
 * Đặt tay kết quả cho các link của một lô. $verdict = 'auto' để bỏ sửa tay, quay về kết quả công cụ check.
 * Trả về số link đã đổi.
 */
function lc_set_manual(int $batchId, array $ids, string $verdict): int
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids || ($verdict !== 'auto' && !in_array($verdict, LC_MANUAL_VERDICTS, true))) return 0;
    $now = now();
    $uid = (int)(current_user()['id'] ?? 0);
    $n = 0;
    foreach (rows('SELECT id, verdict, manual, auto_verdict, first_indexed_at FROM lc_links WHERE batch_id = ? AND id IN (' . implode(',', $ids) . ')', [$batchId]) as $l) {
        if ($verdict === 'auto') {
            if (!(int)$l['manual']) continue;
            q('UPDATE lc_links SET verdict = ?, manual = 0, auto_verdict = NULL, manual_by = NULL, manual_at = NULL WHERE id = ?',
                [(string)($l['auto_verdict'] ?: $l['verdict']), (int)$l['id']]);
        } else {
            $auto = (int)$l['manual'] ? (string)($l['auto_verdict'] ?: '') : (string)$l['verdict'];
            if ($auto === $verdict) {
                // Chọn đúng kết quả công cụ đã báo: không còn là sửa tay
                q('UPDATE lc_links SET verdict = ?, manual = 0, auto_verdict = NULL, manual_by = NULL, manual_at = NULL WHERE id = ?', [$verdict, (int)$l['id']]);
            } else {
                q('UPDATE lc_links SET verdict = ?, manual = 1, auto_verdict = ?, manual_by = ?, manual_at = ?, first_indexed_at = ? WHERE id = ?',
                    [$verdict, $auto !== '' ? $auto : null, $uid ?: null, $now, $l['first_indexed_at'] ?: ($verdict === 'indexed' ? $now : null), (int)$l['id']]);
            }
        }
        q('INSERT INTO lc_checks (link_id, checked_at, verdict, queries, note) VALUES (?,?,?,?,?)',
            [(int)$l['id'], $now, $verdict === 'auto' ? (string)($l['auto_verdict'] ?: $l['verdict']) : $verdict, 0,
             $verdict === 'auto' ? 'Bỏ sửa tay, dùng lại kết quả công cụ' : 'Sửa tay bởi ' . (current_user()['email'] ?? '')]);
        $n++;
    }
    return $n;
}

/* ---------- Cấu hình ---------- */

function lc_meta_get(string $k): array
{
    $raw = val('SELECT v FROM meta WHERE k = ?', ['lc:' . $k]);
    return $raw ? (json_decode((string)$raw, true) ?: []) : [];
}

function lc_meta_set(string $k, array $v): void
{
    $json = json_encode($v, JSON_UNESCAPED_UNICODE);
    if (val('SELECT COUNT(*) FROM meta WHERE k = ?', ['lc:' . $k])) q('UPDATE meta SET v = ? WHERE k = ?', [$json, 'lc:' . $k]);
    else q('INSERT INTO meta (k, v) VALUES (?, ?)', ['lc:' . $k, $json]);
}

/**
 * Cấu hình check index. Nhiều tài khoản Serper: $c['keys'] = [{id, label, plain (key đã giải mã), on, balance, rate, checked_at, status, err}],
 * $c['current'] = id key đang dùng, $c['api_key'] = key đang dùng (để các phần khác dùng như trước).
 * status: '' chưa kiểm tra · ok · empty (hết credit) · invalid (key sai / bị khóa) · error (không kiểm tra được).
 */
function lc_cfg(): array
{
    $c = lc_meta_get('cfg');
    $c += ['api_key' => '', 'keys' => [], 'current' => '', 'auto_switch' => 1, 'gl' => 'vn', 'hl' => 'vi', 'second_query' => 1, 'schedule' => '3,7,14,30', 'cron_chunk' => 16];
    // Bản cũ chỉ có một key: chuyển thành tài khoản đầu tiên
    if (!$c['keys'] && $c['api_key']) {
        $c['keys'][] = ['id' => 'k1', 'label' => 'Tài khoản 1', 'key' => $c['api_key'], 'on' => 1];
        $c['current'] = 'k1';
    }
    $keys = [];
    foreach ((array)$c['keys'] as $k) {
        if (!is_array($k) || empty($k['id'])) continue;
        $k += ['label' => '', 'key' => '', 'on' => 1, 'balance' => null, 'rate' => null, 'checked_at' => '', 'status' => '', 'err' => ''];
        $k['plain'] = $k['key'] ? secret_open((string)$k['key']) : '';
        unset($k['key']);
        $keys[] = $k;
    }
    $c['keys'] = $keys;
    $cur = lc_key_find($c, (string)$c['current']);
    if (!$cur || !$cur['on'] || $cur['plain'] === '') {
        // Key đang dùng bị tắt / xóa: lấy key bật đầu tiên còn dùng được
        $cur = null;
        foreach ($keys as $k) { if ($k['on'] && $k['plain'] !== '' && !in_array($k['status'], ['empty', 'invalid'], true)) { $cur = $k; break; } }
        if (!$cur) foreach ($keys as $k) { if ($k['on'] && $k['plain'] !== '') { $cur = $k; break; } }
        $c['current'] = $cur['id'] ?? '';
    }
    $c['api_key'] = $cur['plain'] ?? '';
    return $c;
}

function lc_cfg_save(array $c): void
{
    $store = [];
    foreach ($c['keys'] ?? [] as $k) {
        $plain = (string)($k['plain'] ?? '');
        unset($k['plain']);
        $k['key'] = $plain !== '' ? secret_box($plain) : '';
        $store[] = $k;
    }
    $c['keys'] = $store;
    unset($c['api_key']);
    lc_meta_set('cfg', $c);
}

function lc_key_find(array $c, string $id): ?array
{
    foreach ($c['keys'] ?? [] as $k) if ((string)$k['id'] === $id) return $k;
    return null;
}

/** Key rút gọn để hiển thị: ••••1a2b. */
function lc_key_mask(string $key): string
{
    return $key === '' ? '' : '••••' . substr($key, -4);
}

/**
 * Hỏi Serper số credit còn lại của một key (GET /account, không tốn credit tìm kiếm).
 * Trả về ['ok', 'balance', 'rate', 'status', 'err'].
 */
function lc_key_balance(string $key): array
{
    if ($key === '') return ['ok' => false, 'balance' => null, 'rate' => null, 'status' => 'invalid', 'err' => 'Chưa có key'];
    if (!function_exists('curl_init')) return ['ok' => false, 'balance' => null, 'rate' => null, 'status' => 'error', 'err' => 'PHP chưa bật cURL'];
    $mock = (string)cfg('serper_mock_base', '');
    $ch = curl_init($mock !== '' ? rtrim($mock, '/') . '/serper/account' : LC_SERPER_ACCOUNT_URL);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['X-API-KEY: ' . $key], CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 10]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cerr = curl_error($ch);
    $j = json_decode($body, true);
    if ($code === 200 && is_array($j) && isset($j['balance'])) {
        $bal = (int)$j['balance'];
        return ['ok' => true, 'balance' => $bal, 'rate' => isset($j['rateLimit']) ? (int)$j['rateLimit'] : null, 'status' => $bal > 0 ? 'ok' : 'empty', 'err' => ''];
    }
    $msg = is_array($j) ? (string)($j['message'] ?? '') : '';
    if (in_array($code, [401, 403], true)) return ['ok' => false, 'balance' => null, 'rate' => null, 'status' => 'invalid', 'err' => 'Serper từ chối key (HTTP ' . $code . ($msg !== '' ? ': ' . $msg : '') . ')'];
    return ['ok' => false, 'balance' => null, 'rate' => null, 'status' => 'error',
            'err' => $code === 0 ? 'Không kết nối được Serper' . ($cerr ? ' (' . $cerr . ')' : '') : 'Serper trả HTTP ' . $code . ($msg !== '' ? ': ' . $msg : '')];
}

/** Kiểm tra credit một key trong cấu hình (ghi lại kết quả vào $c, chưa lưu). */
function lc_key_refresh(array &$c, string $id): array
{
    foreach ($c['keys'] as &$k) {
        if ((string)$k['id'] !== $id) continue;
        $r = lc_key_balance((string)$k['plain']);
        $k['checked_at'] = now();
        $k['status'] = $r['status'];
        $k['err'] = $r['err'];
        if ($r['ok']) { $k['balance'] = $r['balance']; $k['rate'] = $r['rate']; }
        return $r;
    }
    return ['ok' => false, 'status' => 'error', 'err' => 'Không tìm thấy key'];
}

/** Trừ số truy vấn vừa dùng vào số credit đã biết của key đang dùng (để số credit trên màn hình gần đúng mà không phải hỏi Serper). */
function lc_key_spend(int $queries): void
{
    if ($queries <= 0) return;
    $c = lc_cfg();
    foreach ($c['keys'] as &$k) {
        if ((string)$k['id'] === (string)$c['current'] && $k['balance'] !== null) { $k['balance'] = max(0, (int)$k['balance'] - $queries); break; }
    }
    unset($k);
    lc_cfg_save($c);
}

/**
 * Key đang dùng hết credit / bị từ chối: đánh dấu rồi chuyển sang key bật khác còn credit (kiểm tra credit trước khi chuyển).
 * Trả về tên tài khoản mới, hoặc '' nếu không còn key nào dùng được.
 */
function lc_key_failover(string $err): string
{
    $c = lc_cfg();
    $cur = (string)$c['current'];
    foreach ($c['keys'] as &$k) {
        if ((string)$k['id'] !== $cur) continue;
        $k['status'] = stripos($err, 'credit') !== false ? 'empty' : (preg_match('/HTTP (401|403)/', $err) ? 'invalid' : 'error');
        $k['err'] = mb_substr($err, 0, 200);
        if ($k['status'] === 'empty') $k['balance'] = 0;
        $k['checked_at'] = now();
    }
    unset($k);
    $next = '';
    if (!empty($c['auto_switch'])) {
        foreach ($c['keys'] as $k) {
            if ((string)$k['id'] === $cur || !$k['on'] || $k['plain'] === '') continue;
            $r = lc_key_refresh($c, (string)$k['id']);
            if ($r['ok'] && (int)$r['balance'] > 0) { $next = (string)$k['id']; break; }
        }
    }
    if ($next !== '') {
        $c['current'] = $next;
        lc_cfg_save($c);
        $label = (string)(lc_key_find($c, $next)['label'] ?? $next);
        lc_state_set(['last_error' => '', 'last_error_at' => '', 'paused_until' => '', 'last_switch' => 'Tự chuyển sang "' . $label . '" lúc ' . lc_dt(now()) . ' vì tài khoản trước ' . (stripos($err, 'credit') !== false ? 'hết credit' : 'bị Serper từ chối (' . mb_substr($err, 0, 80) . ')') . '.']);
        return $label;
    }
    lc_cfg_save($c);
    return '';
}

/** Trạng thái chạy: lần cron gần nhất, lỗi API gần nhất, tạm dừng tới khi nào. */
function lc_state(): array
{
    return lc_meta_get('state') + ['last_cron_at' => '', 'last_error' => '', 'last_error_at' => '', 'paused_until' => ''];
}

function lc_state_set(array $patch): void
{
    lc_meta_set('state', $patch + lc_state());
}

/** Các mốc ngày check lại (tính từ ngày tạo lô), tăng dần. */
function lc_schedule(array $c): array
{
    $days = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$c['schedule'])), fn($d) => $d >= 1 && $d <= 365)));
    sort($days);
    return array_slice($days, 0, 8);
}

/* ---------- Chuẩn hóa và so khớp URL ---------- */

/**
 * Chuẩn hóa một link. Trả về null nếu không phải link http/https hợp lệ.
 *   host : tên miền viết thường, bỏ www.          rpath: đường dẫn như người dùng nhập (bỏ / cuối)
 *   key  : khóa so khớp = host + đường dẫn (đã giải mã %xx, bỏ / cuối, bỏ #…, bỏ utm_*) + ?query, viết thường
 */
function lc_norm(string $raw): ?array
{
    $u = trim($raw, " \t\n\r\0\x0B\"'<>,;");
    if ($u === '' || strlen($u) > 2000 || preg_match('/\s/u', $u)) return null;
    if (!preg_match('#^[a-z][a-z0-9+.\-]*://#i', $u)) $u = 'http://' . $u;
    $p = parse_url($u);
    if (!$p || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return null; // không nhận dạng user:pass@host (mailto:, link có tài khoản)
    $scheme = strtolower((string)($p['scheme'] ?? 'http'));
    if ($scheme !== 'http' && $scheme !== 'https') return null;
    $host = strtolower(rtrim((string)$p['host'], '.'));
    if (preg_match('/[^\x21-\x7e]/', $host) && function_exists('idn_to_ascii')) {
        $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        if ($ascii) $host = strtolower($ascii);
    }
    if (!str_contains($host, '.') || !preg_match('/^[a-z0-9.\-]+$/', $host)) return null;
    $path = (string)($p['path'] ?? '');
    $query = (string)($p['query'] ?? '');
    if ($query !== '') {
        $query = implode('&', array_filter(explode('&', $query), fn($kv) => $kv !== '' && !preg_match('/^(utm_[a-z_]+|fbclid|gclid)=/i', $kv)));
    }
    $port = isset($p['port']) && !in_array((int)$p['port'], [80, 443], true) ? ':' . (int)$p['port'] : '';
    $h = preg_replace('/^www\./', '', $host);
    $rpath = rtrim($path, '/');
    $key = mb_strtolower($h . $port . rtrim(rawurldecode($path), '/') . ($query !== '' ? '?' . rawurldecode($query) : ''));
    return [
        'url' => $scheme . '://' . $host . $port . ($path === '' ? '/' : $path) . ($query !== '' ? '?' . $query : ''),
        'host' => $h, 'port' => $port, 'rpath' => $rpath, 'query' => $query,
        'pkey' => mb_strtolower(rtrim(rawurldecode($path), '/') . ($query !== '' ? '?' . rawurldecode($query) : '')),
        'key' => $key, 'hash' => sha1($key),
    ];
}

/** Số nhãn của "tên miền gốc": 3 với dạng abc.com.vn, còn lại 2. */
function lc_base_labels(array $labels): int
{
    $n = count($labels);
    return ($n >= 3 && strlen($labels[$n - 1]) === 2
        && in_array($labels[$n - 2], ['com', 'net', 'org', 'edu', 'gov', 'co', 'ac', 'or', 'ne', 'go', 'info', 'biz', 'name', 'pro', 'health', 'int', 'mil'], true)) ? 3 : 2;
}

/** Bỏ một tên miền phụ kiểu ngôn ngữ / thiết bị ở đầu (vi., en., vn., m.…): vi.gravatar.com -> gravatar.com. */
function lc_host_core(string $h): string
{
    $labels = explode('.', $h);
    if (count($labels) > lc_base_labels($labels) && in_array($labels[0], LC_LOCALE_SUBS, true)) array_shift($labels);
    return implode('.', $labels);
}

/** Hai tên miền là biến thể của cùng một site (khác tên miền phụ ngôn ngữ / thiết bị, hoặc tên miền đã đổi tên). */
function lc_host_related(string $a, string $b): bool
{
    if ($a === $b) return true;
    $ca = lc_host_core($a);
    $cb = lc_host_core($b);
    if ($ca === $cb || $ca === $b || $a === $cb) return true;
    foreach (LC_HOST_ALIASES as $old => $new) {
        if (in_array($ca, [$old, $new], true) && in_array($cb, [$old, $new], true)) return true;
    }
    return false;
}

/** Truy vấn Google cho một link: site:tên-miền/đường-dẫn (không kèm http, www, #…). */
function lc_query_site(array $n, ?string $host = null): string
{
    return 'site:' . ($host ?? $n['host']) . $n['port'] . $n['rpath'];
}

/** Địa chỉ mở Google với đúng truy vấn site: mà CRM dùng cho link này (để tự kiểm tra bằng tay). Null nếu link không hợp lệ. */
function lc_google_url(string $url): ?string
{
    $n = lc_norm($url);
    return $n ? 'https://www.google.com/search?q=' . rawurlencode(lc_query_site($n)) : null;
}

/**
 * So kết quả Google với link cần check. Trả về [index_status, URL khớp, ghi chú]:
 *   indexed     : có đúng URL này (không phân biệt http/https, www, / cuối, hoa thường)
 *   variant     : cùng đường dẫn nhưng ở tên miền biến thể (vd. vn.pinterest.com thay cho www.pinterest.com)
 *   not_indexed : không thấy
 */
function lc_match(array $n, array $links): array
{
    $children = 0;
    $variant = null;
    foreach ($links as $l) {
        $r = is_string($l) ? lc_norm($l) : null;
        if (!$r) continue;
        if ($r['key'] === $n['key']) return ['indexed', $l, ''];
        if (!$variant && $r['port'] === $n['port'] && lc_host_related($r['host'], $n['host'])
            && ($r['pkey'] === $n['pkey'] || lc_same_page_params($r, $n))) { $variant = $l; continue; }
        if (str_starts_with($r['key'], $n['key'] . '/') || str_starts_with($r['key'], $n['key'] . '?')) $children++;
    }
    if ($variant) return ['variant', $variant, ''];
    return ['not_indexed', null, $children ? "Google có $children trang con, chưa thấy đúng link này" : ''];
}

/** Kết quả là chính trang cần check kèm tham số hiển thị (vd. ?locale=vi_VN, ?hl=en); không áp dụng cho trang chủ. */
function lc_same_page_params(array $r, array $n): bool
{
    if ($n['query'] !== '' || $r['query'] === '' || $n['rpath'] === '' || mb_strtolower(rtrim(rawurldecode($r['rpath']), '/')) !== $n['pkey']) return false;
    foreach (explode('&', $r['query']) as $kv) {
        if (!in_array(strtolower(explode('=', $kv, 2)[0]), LC_VIEW_PARAMS, true)) return false;
    }
    return true;
}

/**
 * Địa chỉ chuẩn (canonical) trang tự khai báo, nếu khác link đang check và vẫn thuộc cùng site.
 * Google index trang theo địa chỉ này (vd. youtube.com/channel/ID -> youtube.com/@ten). Bỏ qua canonical trỏ về trang chủ.
 */
function lc_canonical(string $html, string $pageUrl, array $n): ?string
{
    if ($html === '' || !preg_match_all('/<link\b[^>]*>/i', substr($html, 0, 300000), $m)) return null;
    foreach ($m[0] as $tag) {
        if (!preg_match('/\brel\s*=\s*["\']?\s*canonical\b/i', $tag) || !preg_match('/\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $h)) continue;
        $abs = lc_abs_url($pageUrl, html_entity_decode($h[1] !== '' ? $h[1] : (($h[2] ?? '') !== '' ? $h[2] : ($h[3] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $c = $abs !== null ? lc_norm($abs) : null;
        if (!$c || $c['key'] === $n['key'] || !lc_host_related($c['host'], $n['host']) || ($c['pkey'] === '' && $n['pkey'] !== '')) return null;
        return $c['url'];
    }
    return null;
}

/** Truy vấn xác nhận lần 2 khi lần đầu không thấy. Trả về [truy vấn, loại] hoặc null. */
function lc_second_query(array $n, ?array $live): ?array
{
    // Link chuyển hướng: hỏi URL đích
    if ($live && $live['status'] === 'redirect' && $live['final'] && ($f = lc_norm((string)$live['final'])) && $f['key'] !== $n['key']) {
        return [lc_query_site($f), 'final'];
    }
    // Trang khai báo địa chỉ chuẩn khác: hỏi địa chỉ chuẩn
    if ($live && !empty($live['canonical']) && ($cn = lc_norm((string)$live['canonical']))) return [lc_query_site($cn), 'canonical'];
    if (isset(LC_HOST_ALIASES[$n['host']])) return [lc_query_site($n, LC_HOST_ALIASES[$n['host']]), 'core'];
    $core = lc_host_core($n['host']);
    if ($core !== $n['host']) return [lc_query_site($n, $core), 'core'];
    // Tìm chính địa chỉ link (trong ngoặc kép)
    return ['"' . $n['host'] . $n['port'] . $n['rpath'] . ($n['query'] !== '' ? '?' . $n['query'] : '') . '"', 'quoted'];
}

/* ---------- Gọi Serper ---------- */

/**
 * Chạy nhiều truy vấn song song. $queries: [khóa => chuỗi truy vấn].
 * Trả về [khóa => ['ok' => bool, 'links' => [...], 'credits' => int, 'err' => string, 'fatal' => bool]].
 * fatal = lỗi của tài khoản (sai API key, hết credit): dừng cả lượt, không ghi kết quả cho link.
 * $retry = false (chạy từ trang web): không thử lại lỗi tạm thời để mỗi request luôn xong trong dưới 1 phút.
 */
function lc_serper_search(array $queries, array $c, bool $retry = true): array
{
    $out = [];
    if (!$queries) return $out;
    if (!function_exists('curl_multi_init')) {
        foreach ($queries as $k => $_) $out[$k] = ['ok' => false, 'links' => [], 'credits' => 0, 'err' => 'PHP chưa bật extension cURL', 'fatal' => true];
        return $out;
    }
    $mock = (string)cfg('serper_mock_base', ''); // chỉ dùng khi kiểm thử
    $endpoint = $mock !== '' ? rtrim($mock, '/') . '/serper/search' : LC_SERPER_URL;
    $todo = $queries;
    for ($attempt = 0; $attempt < ($retry ? 2 : 1) && $todo; $attempt++) {
        if ($attempt) usleep(1200000); // lỗi tạm thời (429, 5xx, mất mạng): thử lại một lần
        $again = [];
        foreach (array_chunk($todo, 10, true) as $group) {
            $mh = curl_multi_init();
            $hs = [];
            foreach ($group as $k => $qtext) {
                $ch = curl_init($endpoint);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                    CURLOPT_HTTPHEADER => ['X-API-KEY: ' . $c['api_key'], 'Content-Type: application/json'],
                    CURLOPT_POSTFIELDS => json_encode(['q' => $qtext, 'gl' => $c['gl'], 'hl' => $c['hl']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 15,
                ]);
                curl_multi_add_handle($mh, $ch);
                $hs[$k] = $ch;
            }
            do {
                curl_multi_exec($mh, $running);
                if ($running) curl_multi_select($mh, 1.0);
            } while ($running);
            $errno = [];
            while ($info = curl_multi_info_read($mh)) $errno[spl_object_id($info['handle'])] = (int)$info['result'];
            foreach ($hs as $k => $ch) {
                $body = (string)curl_multi_getcontent($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                $cerr = !empty($errno[spl_object_id($ch)]) ? curl_strerror($errno[spl_object_id($ch)]) : curl_error($ch);
                curl_multi_remove_handle($mh, $ch);
                $j = json_decode($body, true);
                if ($code === 200 && is_array($j) && !isset($j['error']) && (isset($j['organic']) || isset($j['searchParameters']))) {
                    $links = [];
                    foreach ((array)($j['organic'] ?? []) as $o) { if (is_array($o) && !empty($o['link']) && is_string($o['link'])) $links[] = $o['link']; }
                    $out[$k] = ['ok' => true, 'links' => $links, 'credits' => max(1, (int)($j['credits'] ?? 1)), 'err' => '', 'fatal' => false];
                    continue;
                }
                $msg = is_array($j) ? ($j['message'] ?? ($j['error']['message'] ?? (is_string($j['error'] ?? null) ? $j['error'] : ''))) : '';
                $msg = is_string($msg) ? $msg : '';
                if ($code === 0) $err = 'Không kết nối được Serper' . ($cerr ? ' (' . $cerr . ')' : '');
                else $err = 'Serper trả HTTP ' . $code . ($msg !== '' ? ': ' . $msg : '');
                $fatal = in_array($code, [401, 402, 403], true) || ($code === 400 && stripos($msg, 'credit') !== false);
                $out[$k] = ['ok' => false, 'links' => [], 'credits' => 0, 'err' => mb_substr($err, 0, 300), 'fatal' => $fatal];
                if (!$fatal && ($code === 0 || $code === 429 || $code >= 500)) $again[$k] = $group[$k];
            }
            unset($hs, $mh);
        }
        $todo = $again;
    }
    return $out;
}

/** Giải thích lỗi tài khoản Serper cho người dùng. */
function lc_fatal_text(string $err): string
{
    if (stripos($err, 'credit') !== false) return 'Tài khoản Serper đã hết credit (' . $err . '). Nạp thêm credit tại serper.dev rồi bấm chạy tiếp.';
    if (preg_match('/HTTP (401|403)/', $err)) return 'Serper từ chối API key (' . $err . '). Kiểm tra lại key ở phần Cài đặt.';
    return $err;
}

/* ---------- Kiểm tra link sống ---------- */

/** IP công khai (không phải mạng nội bộ, localhost, dải dành riêng). */
function lc_public_ip(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    $n = ip2long($ip);
    foreach ([['100.64.0.0', 10], ['192.0.0.0', 24], ['198.18.0.0', 15], ['224.0.0.0', 4]] as [$net, $bits]) {
        $mask = -1 << (32 - $bits);
        if (($n & $mask) === (ip2long($net) & $mask)) return false;
    }
    return true;
}

/**
 * Chỉ mở link http/https cổng 80/443 có tên miền phân giải ra IP công khai (chặn dò mạng nội bộ của VPS).
 * Trả về [true, "host:port:ip" để ghim IP cho cURL] hoặc [false, 'dns' | 'skipped'].
 */
function lc_safe_target(string $url): array
{
    $p = parse_url($url);
    $scheme = strtolower((string)($p['scheme'] ?? ''));
    $host = strtolower((string)($p['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') return [false, 'skipped'];
    $port = (int)($p['port'] ?? ($scheme === 'https' ? 443 : 80));
    if (!in_array($port, [80, 443], true)) return [false, 'skipped'];
    if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) || !str_contains($host, '.')) return [false, 'skipped'];
    $ips = @gethostbynamel($host);
    if (!$ips) return [false, @dns_get_record($host, DNS_AAAA) ? 'skipped' : 'dns']; // tên miền chỉ có IPv6: không kiểm tra, không coi là chết
    foreach ($ips as $ip) { if (!lc_public_ip($ip)) return [false, 'skipped']; }
    return [true, $host . ':' . $port . ':' . $ips[0]];
}

/** Lỗi mạng của cURL -> câu tiếng Việt dễ hiểu. */
function lc_net_error_text(string $err): string
{
    $e = strtolower($err);
    return match (true) {
        str_contains($e, 'timeout') || str_contains($e, 'timed out') => 'Quá thời gian chờ (trang không phản hồi)',
        str_contains($e, 'resolve') => 'Tên miền không tồn tại (DNS)',
        str_contains($e, 'ssl') || str_contains($e, 'certificate') => 'Lỗi chứng chỉ SSL / HTTPS',
        str_contains($e, 'connect') || str_contains($e, 'refused') => 'Không kết nối được máy chủ',
        str_contains($e, 'reset') || str_contains($e, 'empty reply') => 'Máy chủ ngắt kết nối',
        default => 'Lỗi kết nối: ' . $err,
    };
}

/** Ghép URL chuyển hướng (Location) với URL hiện tại. */
function lc_abs_url(string $base, string $loc): ?string
{
    $loc = trim($loc);
    if ($loc === '') return null;
    if (preg_match('#^https?://#i', $loc)) return $loc;
    if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $loc)) return null; // giao thức khác (javascript:, ftp:…)
    $b = parse_url($base);
    if (!$b || empty($b['host'])) return null;
    $origin = ($b['scheme'] ?? 'http') . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
    if (str_starts_with($loc, '//')) return ($b['scheme'] ?? 'http') . ':' . $loc;
    if (str_starts_with($loc, '/')) return $origin . $loc;
    if (str_starts_with($loc, '?')) return $origin . ($b['path'] ?? '/') . $loc;
    $dir = preg_replace('#/[^/]*$#', '/', (string)($b['path'] ?? '/'));
    return $origin . ($dir === '' ? '/' : $dir) . $loc;
}

/**
 * Mở nhiều link song song, tự đi theo chuyển hướng (tối đa 5 bước, mỗi bước đều qua lc_safe_target).
 * $urls: [khóa => url]. Trả về [khóa => ['code', 'final', 'hops', 'kind' (ok|dns|skipped|error), 'err', 'robots', 'body']].
 * Cả nhóm không chạy quá $maxSeconds giây.
 */
function lc_fetch_many(array $urls, int $maxSeconds = 28): array
{
    $out = [];
    if (!$urls) return $out;
    $mock = (string)cfg('serper_mock_base', ''); // chỉ dùng khi kiểm thử
    $mh = curl_multi_init();
    $state = [];
    $add = function ($key, string $url, int $hops, array $chain = []) use (&$state, &$out, $mh, $mock): void {
        $target = $url;
        $resolve = null;
        if ($mock !== '') {
            $target = rtrim($mock, '/') . '/fetch?u=' . rawurlencode($url);
        } else {
            [$ok, $info] = lc_safe_target($url);
            if (!$ok) {
                $out[$key] = ['code' => 0, 'final' => $url, 'hops' => $hops, 'kind' => $info, 'err' => '', 'robots' => '', 'body' => '',
                              'chain' => array_merge($chain, [[0, $url, $info === 'dns' ? 'Tên miền không tồn tại (DNS)' : 'Không kiểm tra (địa chỉ nội bộ / cổng lạ)']])];
                return;
            }
            $resolve = $info;
        }
        $ch = curl_init($target);
        $id = spl_object_id($ch);
        $state[$id] = ['ch' => $ch, 'key' => $key, 'url' => $url, 'hops' => $hops, 'body' => '', 'loc' => '', 'robots' => '', 'full' => false, 'chain' => $chain];
        $opts = [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 12,
            CURLOPT_ENCODING => '', CURLOPT_USERAGENT => LC_UA,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.5', 'Accept-Language: vi,en;q=0.8'],
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$state, $id) {
                if (preg_match('/^HTTP\//i', $line)) { $state[$id]['loc'] = ''; $state[$id]['robots'] = ''; }
                elseif (($p = strpos($line, ':')) !== false) {
                    $name = strtolower(trim(substr($line, 0, $p)));
                    $v = trim(substr($line, $p + 1));
                    if ($name === 'location') $state[$id]['loc'] = $v;
                    elseif ($name === 'x-robots-tag') $state[$id]['robots'] .= ' ' . strtolower($v);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$state, $id) {
                $state[$id]['body'] .= $chunk;
                if (strlen($state[$id]['body']) >= LC_BODY_CAP) { $state[$id]['full'] = true; return 0; } // đủ để phân tích: dừng tải
                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_PROTOCOLS')) { $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS; }
        if ($resolve !== null) $opts[CURLOPT_RESOLVE] = [$resolve];
        curl_setopt_array($ch, $opts);
        curl_multi_add_handle($mh, $ch);
    };
    foreach ($urls as $k => $u) $add($k, (string)$u, 0);
    $deadline = microtime(true) + $maxSeconds;
    while ($state && microtime(true) < $deadline) {
        curl_multi_exec($mh, $running);
        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            $id = spl_object_id($ch);
            $st = $state[$id];
            unset($state[$id]);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $errno = (int)$info['result'];
            $err = ($errno && !($st['full'] && $code)) ? curl_strerror($errno) : '';
            curl_multi_remove_handle($mh, $ch);
            unset($ch, $info);
            if ($err === '' && in_array($code, [301, 302, 303, 307, 308], true) && $st['loc'] !== '' && $st['hops'] < 5
                && ($next = lc_abs_url($st['url'], $st['loc'])) !== null) {
                $chain = array_merge($st['chain'], [[$code, $st['url']]]);
                $add($st['key'], $next, $st['hops'] + 1, $chain);
                if (isset($out[$st['key']])) { // bước kế tiếp bị chặn (IP nội bộ, cổng lạ…): coi như dừng ở chuyển hướng
                    $out[$st['key']] = ['code' => $code, 'final' => $next, 'hops' => $st['hops'] + 1, 'kind' => 'ok', 'err' => '', 'robots' => '', 'body' => '',
                                        'chain' => array_merge($chain, [[0, $next, 'Không kiểm tra tiếp']])];
                }
                continue;
            }
            $out[$st['key']] = ['code' => $err === '' ? $code : 0, 'final' => $st['url'], 'hops' => $st['hops'], 'kind' => $err === '' ? 'ok' : 'error',
                'err' => $err, 'robots' => $st['robots'], 'body' => $st['body'],
                'chain' => array_merge($st['chain'], [$err === '' ? [$code, $st['url']] : [0, $st['url'], lc_net_error_text($err)]])];
        }
        if ($state) curl_multi_select($mh, 0.5);
    }
    foreach ($state as $st) { // quá thời gian
        curl_multi_remove_handle($mh, $st['ch']);
        $out[$st['key']] = ['code' => 0, 'final' => $st['url'], 'hops' => $st['hops'], 'kind' => 'error', 'err' => 'Quá thời gian chờ', 'robots' => '', 'body' => '',
                            'chain' => array_merge($st['chain'], [[0, $st['url'], 'Quá thời gian chờ (trang không phản hồi)']])];
    }
    $state = [];
    unset($mh);
    return $out;
}

/** Tìm thẻ noindex và link trỏ về website khách trong HTML. Trả về [noindex 0|1, link_found null|0|1, rel]. */
function lc_parse_page(string $html, string $robotsHeader, ?string $targetDomain): array
{
    $noindex = (bool)preg_match('/\b(noindex|none)\b/', $robotsHeader);
    if (!$noindex && preg_match_all('/<meta\b[^>]*>/i', $html, $m)) {
        foreach ($m[0] as $tag) {
            if (preg_match('/\bname\s*=\s*["\']?\s*(robots|googlebot)\b/i', $tag)
                && preg_match('/\bcontent\s*=\s*["\']([^"\']*)["\']/i', $tag, $cm) && preg_match('/\b(noindex|none)\b/i', $cm[1])) { $noindex = true; break; }
        }
    }
    $found = null;
    $rel = '';
    $td = $targetDomain ? preg_replace('/^www\./', '', strtolower(trim($targetDomain))) : '';
    if ($td !== '' && $html !== '') {
        $found = 0;
        if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))[^>]*>/i', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $a) {
                $href = html_entity_decode($a[1] !== '' ? $a[1] : (($a[2] ?? '') !== '' ? $a[2] : ($a[3] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!preg_match('#^(https?:)?//#i', $href)) continue;
                $h = strtolower((string)parse_url(str_starts_with($href, '//') ? 'http:' . $href : $href, PHP_URL_HOST));
                $h = preg_replace('/^www\./', '', $h);
                if ($h !== $td && !str_ends_with($h, '.' . $td)) continue;
                $found = 1;
                $r = preg_match('/\brel\s*=\s*["\']?([^"\'>]*)/i', $a[0], $rm) ? strtolower($rm[1]) : '';
                $flags = array_values(array_intersect(['nofollow', 'sponsored', 'ugc'], preg_split('/\s+/', trim($r)) ?: []));
                $rel = $flags ? implode(' ', $flags) : 'dofollow';
                if ($rel === 'dofollow') break; // ưu tiên ghi nhận link dofollow nếu trang có nhiều link
            }
        }
    }
    return [$noindex ? 1 : 0, $found, $rel];
}

/** Diễn giải kết quả mở link. Trả về ['status' => live|redirect|dead|blocked|skipped, 'code', 'final', 'note', 'noindex', 'found', 'rel']. */
function lc_live_result(array $res, array $n, ?string $targetDomain): array
{
    $r = ['status' => 'blocked', 'code' => $res['code'] ?: null, 'final' => null, 'note' => '', 'noindex' => null, 'found' => null, 'rel' => '', 'canonical' => null];
    if ($res['kind'] === 'skipped') { $r['status'] = 'skipped'; $r['code'] = null; return $r; }
    if ($res['kind'] === 'dns') { $r['status'] = 'dead'; $r['code'] = null; $r['note'] = 'Tên miền không còn phân giải được'; return $r; }
    if ($res['kind'] === 'error') { $r['note'] = 'Không mở được trang: ' . $res['err']; $r['code'] = null; return $r; }
    $code = (int)$res['code'];
    $f = $res['hops'] > 0 ? lc_norm((string)$res['final']) : null;
    $moved = $f && $f['key'] !== $n['key'];
    if ($moved) $r['final'] = $res['final'];
    if ($code >= 200 && $code < 300) {
        $r['status'] = $moved ? 'redirect' : 'live';
        if (!$moved) {
            [$r['noindex'], $r['found'], $r['rel']] = lc_parse_page($res['body'], $res['robots'], $targetDomain);
            $r['canonical'] = lc_canonical($res['body'], (string)$res['final'], $n);
        }
    } elseif ($code === 404 || $code === 410) {
        $r['status'] = 'dead';
        $r['note'] = $moved ? 'Chuyển hướng tới trang lỗi ' . $code : 'Trang trả lỗi ' . $code . ' (không còn tồn tại)';
    } elseif ($code >= 300 && $code < 400) {
        $r['status'] = 'redirect';
    } else {
        $r['note'] = 'Trang chặn công cụ kiểm tra (HTTP ' . $code . ')';
    }
    return $r;
}

/* ---------- Kết luận và lịch check lại ---------- */

/** Các kiểu check của một lô. Kiểu nào cũng mở thử link để lấy mã trạng thái; khác nhau ở chỗ link nào được hỏi Google. */
const LC_INDEX_MODES = [
    'ok' => ['Tình trạng link + index link còn sống', 'Link chết (404, 410, tên miền mất) và link chuyển hướng sang trang khác không hỏi Google, đỡ tốn credit Serper'],
    'all' => ['Tình trạng link + index tất cả link', 'Mọi link đều hỏi Google, kể cả link chết và link chuyển hướng'],
    'none' => ['Chỉ check tình trạng link', 'Không hỏi Google, không tốn credit Serper'],
];

/** Kiểu check của một lô. Không còn phụ thuộc lc_batches.kind: lô nào cũng theo index_mode. */
function lc_index_mode(array $b): string
{
    $m = (string)($b['index_mode'] ?? 'all');
    return isset(LC_INDEX_MODES[$m]) ? $m : 'all';
}

/** Kết luận hiển thị từ trạng thái index + trạng thái trang. $index = 'skipped': kiểu check của lô không hỏi Google link này. */
function lc_verdict(?string $index, ?string $live, ?int $noindex): string
{
    if ($live === 'dead') return 'dead';
    if ($index === 'skipped') return $live === 'redirect' ? 'redirect' : ($noindex ? 'noindex' : 'unchecked');
    if ($index === 'indexed' || $index === 'variant') return 'indexed';
    if ($index === 'error') return 'error';
    if ($live === 'redirect') return 'redirect';
    if ($noindex) return 'noindex';
    return 'not_indexed';
}

/** Lần check tự động kế tiếp theo các mốc ngày tính từ ngày tạo lô. Link đã index chỉ xác nhận lại ở mốc cuối. */
function lc_next_check(bool $auto, string $batchCreated, string $verdict, array $days): ?string
{
    if (!$auto || !$days) return null;
    $base = strtotime($batchCreated . ' UTC') ?: time();
    $now = time();
    foreach ($verdict === 'indexed' ? [max($days)] : $days as $d) {
        $t = $base + $d * 86400;
        if ($t > $now + 3600) return gmdate('Y-m-d H:i:s', $t);
    }
    return null;
}

/* ---------- Hàng đợi ---------- */

/** Nhận tối đa $limit link tới lượt (khóa lại để cron và trang web không check trùng). */
function lc_claim(int $limit, ?int $batchId = null, bool $statusOnly = false): array
{
    $token = bin2hex(random_bytes(8));
    $now = now();
    $stale = gmdate('Y-m-d H:i:s', time() - 300); // khóa quá 5 phút coi như lượt trước đã chết
    $w = 'next_check_at IS NOT NULL AND next_check_at <= :now AND (locked_at IS NULL OR locked_at < :stale)';
    $p = ['now' => $now, 'stale' => $stale];
    if ($batchId) { $w .= ' AND batch_id = :b'; $p['b'] = $batchId; }
    // Chưa có API key Serper: chỉ chạy được các lô Check link "chỉ check tình trạng"
    if ($statusOnly) $w .= " AND batch_id IN (SELECT id FROM lc_batches WHERE index_mode = 'none')";
    $ids = array_column(rows("SELECT id FROM lc_links WHERE $w ORDER BY next_check_at, id LIMIT " . max(1, $limit), $p), 'id');
    if (!$ids) return [];
    $in = implode(',', array_map('intval', $ids));
    q("UPDATE lc_links SET lock_token = ?, locked_at = ? WHERE id IN ($in) AND (locked_at IS NULL OR locked_at < ?)", [$token, $now, $stale]);
    return rows('SELECT l.*, b.check_live, b.kind batch_kind, b.index_mode, b.target_domain, b.auto_recheck, b.created_at batch_created
                 FROM lc_links l JOIN lc_batches b ON b.id = l.batch_id WHERE l.lock_token = ? ORDER BY l.id', [$token]);
}

function lc_release(array $links): void
{
    if (!$links) return;
    q('UPDATE lc_links SET lock_token = NULL, locked_at = NULL WHERE id IN (' . implode(',', array_map(fn($l) => (int)$l['id'], $links)) . ')');
}

/**
 * Check một nhóm link đã nhận. Trả về ['done' => số link đã ghi kết quả, 'queries' => số truy vấn, 'fatal' => lỗi tài khoản hoặc ''].
 * Link nào gặp lỗi tài khoản (sai key, hết credit) thì trả về hàng đợi nguyên trạng; link đã có kết quả vẫn được ghi.
 * $fast = true khi gọi từ trang web: rút ngắn thời gian chờ, không thử lại (link lỗi tạm thời để cron thử lại sau 10 phút).
 */
function lc_run(array $links, array $c, bool $fast = false): array
{
    if (!$links) return ['done' => 0, 'queries' => 0, 'fatal' => ''];
    $norm = [];
    foreach ($links as $l) $norm[(int)$l['id']] = lc_norm((string)$l['url']);

    // 1. Mở thử link (mọi lô, từ v0.29.0 không còn tùy chọn tắt)
    $live = [];
    $chains = []; // chuỗi mã trạng thái thật của từng link
    $netDown = false;
    $fetch = [];
    foreach ($links as $l) { if ($norm[(int)$l['id']]) $fetch[(int)$l['id']] = $norm[(int)$l['id']]['url']; }
    if ($fetch) {
        $res = lc_fetch_many($fetch, $fast ? 20 : 28);
        // Phần lớn link cùng lỗi mạng / DNS: lỗi ở phía VPS, không kết luận link chết
        $bad = count(array_filter($res, fn($r) => in_array($r['kind'], ['dns', 'error'], true)));
        $netDown = count($res) >= 4 && $bad >= 0.75 * count($res);
        foreach ($links as $l) {
            $id = (int)$l['id'];
            if (!isset($res[$id])) continue;
            if (!$netDown) $chains[$id] = $res[$id]['chain'] ?? null;
            if ($netDown && in_array($res[$id]['kind'], ['dns', 'error'], true)) {
                $live[$id] = ['status' => 'blocked', 'code' => null, 'final' => null, 'note' => 'Công cụ không mở được trang (lỗi mạng)', 'noindex' => null, 'found' => null, 'rel' => '', 'canonical' => null];
            } else {
                $live[$id] = lc_live_result($res[$id], $norm[$id], $l['target_domain'] ?: null);
            }
        }
    }

    // 2. Hỏi Google qua Serper: site:link (bỏ qua link theo kiểu check của lô, xem LC_INDEX_MODES)
    $skipIdx = [];
    foreach ($links as $l) {
        $id = (int)$l['id'];
        $mode = lc_index_mode(['index_mode' => $l['index_mode'] ?? 'all']);
        if ($mode === 'all' || !$norm[$id]) continue;
        if (($live[$id]['status'] ?? '') === 'blocked' && $netDown) { $skipIdx[$id] = 'net'; continue; } // lỗi mạng phía VPS: chưa biết mã, thử lại sau
        // Kiểu 'ok' chỉ bỏ qua link chắc chắn không index được như đã nhập: link chết (404, 410, tên miền mất) và link chuyển hướng sang trang khác.
        // Link bị trang chặn công cụ (403, 429, 5xx, quá thời gian chờ) hoặc chỉ đổi http → https / thêm bớt www thì vẫn hỏi Google:
        // trang có thể vẫn mở bình thường với người dùng và Google (nhiều trang Entity, mạng xã hội chặn công cụ tự động).
        if ($mode === 'none' || in_array((string)($live[$id]['status'] ?? ''), ['dead', 'redirect'], true)) $skipIdx[$id] = 'skip';
    }
    $q1 = [];
    foreach ($links as $l) { $id = (int)$l['id']; if ($norm[$id] && !isset($skipIdx[$id])) $q1[$id] = lc_query_site($norm[$id]); }
    $r1 = lc_serper_search($q1, $c, !$fast);
    $fatal = '';
    $back = []; // link trả về hàng đợi vì lỗi tài khoản
    $match = [];
    $used = [];
    $q2 = [];
    $q2kind = [];
    foreach ($links as $l) {
        $id = (int)$l['id'];
        $used[$id] = 0;
        if (!$norm[$id]) { $match[$id] = ['error', null, 'Link không hợp lệ']; continue; }
        if (($skipIdx[$id] ?? '') === 'net') { $match[$id] = ['error', null, 'Công cụ không mở được trang (lỗi mạng)']; continue; }
        if (isset($skipIdx[$id])) { $match[$id] = ['skipped', null, '']; continue; }
        $r = $r1[$id] ?? ['ok' => false, 'fatal' => false, 'err' => 'Không có phản hồi', 'credits' => 0, 'links' => []];
        if ($r['fatal']) { $fatal = $fatal !== '' ? $fatal : $r['err']; $back[$id] = $l; continue; }
        if (!$r['ok']) { $match[$id] = ['error', null, $r['err']]; continue; }
        $used[$id] += $r['credits'];
        $match[$id] = lc_match($norm[$id], $r['links']);
        $lv = $live[$id] ?? null;
        $pointless = $lv && ($lv['status'] === 'dead' || $lv['noindex']); // link chết / trang noindex: kết luận đã rõ, không tốn thêm truy vấn
        if ($match[$id][0] === 'not_indexed' && !empty($c['second_query']) && !$pointless && ($sq = lc_second_query($norm[$id], $lv))) {
            $q2[$id] = $sq[0];
            $q2kind[$id] = $sq[1];
        }
    }

    // 3. Truy vấn xác nhận lần 2 cho link chưa thấy
    $r2 = lc_serper_search($q2, $c, !$fast);
    foreach ($q2 as $id => $_) {
        $r = $r2[$id] ?? null;
        if ($r && $r['fatal'] && $fatal === '') $fatal = $r['err']; // hết credit giữa chừng: vẫn ghi kết quả lần 1, báo dừng sau lượt này
        if (!$r || !$r['ok']) continue; // lần 2 lỗi: giữ kết luận của lần 1
        $used[$id] += $r['credits'];
        if ($q2kind[$id] === 'final') {
            $f = lc_norm((string)$live[$id]['final']);
            $m = $f ? lc_match($f, $r['links']) : ['not_indexed', null, ''];
            if ($m[0] !== 'not_indexed' && $f['pkey'] === $norm[$id]['pkey'] && lc_host_related($f['host'], $norm[$id]['host'])) {
                // Cùng trang, chỉ đổi tên miền (twitter.com -> x.com, pinterest.com -> vn.pinterest.com): tính là đã index
                $match[$id] = ['variant', $m[1], ''];
                continue;
            }
            $live[$id]['note'] = $m[0] !== 'not_indexed' ? 'URL đích đã được Google index' : 'URL đích chưa được Google index';
            continue; // link gốc vẫn là "chưa index": kết luận hiển thị là Chuyển hướng
        }
        if ($q2kind[$id] === 'canonical') {
            $cn = lc_norm((string)$live[$id]['canonical']);
            $m = $cn ? lc_match($cn, $r['links']) : ['not_indexed', null, ''];
            if ($m[0] !== 'not_indexed') $match[$id] = ['variant', $m[1], '']; // Google index trang này theo địa chỉ chuẩn
            continue;
        }
        $m = lc_match($norm[$id], $r['links']);
        if ($m[0] !== 'not_indexed') $match[$id] = $m;
        elseif ($match[$id][2] === '' && $m[2] !== '') $match[$id][2] = $m[2];
    }

    // 4. Ghi kết quả + lịch sử (một giao dịch cho cả nhóm)
    $days = lc_schedule($c);
    $now = now();
    $done = 0;
    db()->beginTransaction();
    try {
        foreach ($links as $l) {
            $id = (int)$l['id'];
            if (isset($back[$id])) continue;
            if (!empty($chains[$id])) {
                $first = $chains[$id][0];
                q('UPDATE lc_links SET chain = ?, first_code = ? WHERE id = ?', [json_encode($chains[$id], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int)$first[0], $id]);
            }
            [$idx, $matched, $mnote] = $match[$id];
            $lv = $live[$id] ?? null;
            if ($idx === 'error') {
                // Lỗi tạm thời: giữ kết quả cũ (nếu có), thử lại sau 10 phút, tối đa 3 lần liên tiếp
                $errs = (int)$l['err_count'] + 1;
                $retry = ($errs < 3 && $norm[$id]) ? gmdate('Y-m-d H:i:s', time() + 600) : null;
                $checked = (int)$l['check_count'] > 0;
                q('UPDATE lc_links SET verdict = ?, note = ?, err_count = ?, next_check_at = ?, lock_token = NULL, locked_at = NULL WHERE id = ?',
                    [$checked ? (string)$l['verdict'] : 'error', $checked ? $l['note'] : mb_substr('Lỗi kiểm tra: ' . $mnote . ($retry ? '. Tự thử lại sau 10 phút' : ''), 0, 480), $errs, $retry, $id]);
                q('INSERT INTO lc_checks (link_id, checked_at, verdict, index_status, queries, note) VALUES (?,?,?,?,?,?)', [$id, $now, 'error', 'error', 0, mb_substr($mnote, 0, 480)]);
                $done++;
                continue;
            }
            $noindex = $lv ? $lv['noindex'] : null;
            $verdict = lc_verdict($idx, $lv['status'] ?? null, $noindex === null ? null : (int)$noindex);
            // Link đã sửa tay: công cụ ra cùng kết quả hoặc đã index thì bỏ sửa tay; khác thì giữ kết quả sửa tay, ghi lại kết quả công cụ
            $autoVerdict = $verdict;
            $keepManual = (int)($l['manual'] ?? 0) === 1 && $verdict !== 'indexed' && $verdict !== (string)$l['verdict'];
            if ($keepManual) $verdict = (string)$l['verdict'];
            $liveNote = (string)($lv['note'] ?? '');
            if ($verdict === 'indexed' && ($lv['status'] ?? '') === 'blocked') $liveNote = ''; // đã index thì không cần nhắc chuyện công cụ không mở được trang
            $notes = array_values(array_filter([$liveNote, $verdict === 'dead' ? '' : $mnote]));
            if ($verdict === 'dead' && !in_array($idx, ['not_indexed', 'skipped'], true)) $notes[] = 'Google còn lưu trang này trong kết quả tìm kiếm';
            if ($verdict === 'noindex') $notes[] = 'Trang đặt thẻ noindex nên Google không index';
            if ($keepManual) $notes = ['Lần check ' . lc_dt($now) . ' công cụ báo ' . mb_strtolower(LC_VERDICTS[$autoVerdict][0] ?? $autoVerdict) . ', giữ kết quả đã sửa tay'];
            $note = mb_substr(implode('. ', $notes), 0, 480);
            $firstIdx = $l['first_indexed_at'] ?: ($verdict === 'indexed' ? $now : null);
            q('UPDATE lc_links SET verdict = ?, index_status = ?, matched_url = ?, live_status = ?, http_code = ?, final_url = ?, noindex = ?, link_found = ?, link_rel = ?,
                      note = ?, queries = queries + ?, check_count = check_count + 1, err_count = 0, first_indexed_at = ?, last_checked_at = ?, next_check_at = ?,
                      manual = ?, auto_verdict = ?, manual_by = CASE WHEN ? = 1 THEN manual_by ELSE NULL END, manual_at = CASE WHEN ? = 1 THEN manual_at ELSE NULL END,
                      lock_token = NULL, locked_at = NULL WHERE id = ?',
                [$verdict, $idx, $matched && $idx === 'variant' ? mb_substr($matched, 0, 1000) : null, $lv['status'] ?? null, $lv['code'] ?? null,
                 isset($lv['final']) ? mb_substr((string)$lv['final'], 0, 1000) : null, $noindex === null ? null : (int)$noindex,
                 ($lv['found'] ?? null) === null ? null : (int)$lv['found'], ($lv['rel'] ?? '') !== '' ? $lv['rel'] : null,
                 $note !== '' ? $note : null, $used[$id], $firstIdx, $now,
                 lc_next_check((bool)$l['auto_recheck'], (string)$l['batch_created'], $verdict, $days),
                 $keepManual ? 1 : 0, $keepManual ? $autoVerdict : null, $keepManual ? 1 : 0, $keepManual ? 1 : 0, $id]);
            q('INSERT INTO lc_checks (link_id, checked_at, verdict, index_status, live_status, http_code, matched_url, queries, note) VALUES (?,?,?,?,?,?,?,?,?)',
                [$id, $now, $autoVerdict, $idx, $lv['status'] ?? null, $lv['code'] ?? null, $matched ? mb_substr($matched, 0, 1000) : null, $used[$id], $note !== '' ? $note : null]);
            $done++;
        }
        db()->commit();
        lc_release(array_values($back));
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        lc_release($links); // không ghi được (vd. CSDL đang bận): trả link về hàng đợi
        throw $e;
    }
    return ['done' => $done, 'queries' => array_sum($used), 'fatal' => $fatal];
}

/** Chạy hàng đợi trong $budget giây (cron). Trả về [số link, số truy vấn, lỗi tài khoản]. */
function lc_run_queue(int $budget = 50, bool $statusOnly = false): array
{
    $c = lc_cfg();
    $statusOnly = $statusOnly || $c['api_key'] === ''; // chưa có key: vẫn chạy các lô chỉ check tình trạng link
    $end = time() + $budget;
    $n = 0;
    $qn = 0;
    $chunk = max(4, min(40, (int)$c['cron_chunk']));
    while (time() < $end) {
        $links = lc_claim($chunk, null, $statusOnly);
        if (!$links) break;
        $r = lc_run($links, $c);
        $n += $r['done'];
        $qn += $r['queries'];
        lc_key_spend($r['queries']);
        if ($r['fatal'] !== '' && lc_key_failover($r['fatal']) !== '') { $c = lc_cfg(); continue; } // hết credit: tự chuyển sang tài khoản khác
        if ($r['fatal'] !== '') {
            lc_state_set(['last_error' => $r['fatal'], 'last_error_at' => now(), 'paused_until' => gmdate('Y-m-d H:i:s', time() + 900)]);
            return [$n, $qn, $r['fatal']];
        }
    }
    if ($n && !$statusOnly) lc_state_set(['last_error' => '', 'last_error_at' => '', 'paused_until' => '']);
    return [$n, $qn, ''];
}

/* ---------- Lô và link ---------- */

/** Tách văn bản dán vào thành danh sách link hợp lệ (bỏ trùng). Trả về [[url gốc, hash], …], số dòng bị bỏ. */
function lc_parse_links(string $text): array
{
    $ok = [];
    $bad = 0;
    foreach (preg_split('/[\s,;]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $raw) {
        $raw = trim($raw, " \t\"'<>");
        if ($raw === '') continue;
        $n = lc_norm($raw);
        if (!$n) { $bad++; continue; }
        $ok[$n['hash']] ??= [mb_substr($raw, 0, 2000), $n['hash']];
    }
    return [array_values($ok), $bad];
}

/** Thêm link vào lô (bỏ link đã có trong lô). Trả về số link mới. */
function lc_add_links(int $batchId, array $parsed): int
{
    $have = array_flip(array_column(rows('SELECT url_hash FROM lc_links WHERE batch_id = ?', [$batchId]), 'url_hash'));
    $sort = (int)val('SELECT COALESCE(MAX(sort), 0) FROM lc_links WHERE batch_id = ?', [$batchId]);
    $room = LC_MAX_LINKS - count($have);
    $now = now();
    $n = 0;
    foreach ($parsed as [$url, $hash]) {
        if (isset($have[$hash]) || $n >= $room) continue;
        q('INSERT INTO lc_links (batch_id, sort, url, url_hash, verdict, next_check_at) VALUES (?,?,?,?,?,?)', [$batchId, ++$sort, $url, $hash, 'pending', $now]);
        $have[$hash] = 1;
        $n++;
    }
    return $n;
}

/** Số liệu tổng hợp của một lô. */
function lc_stats(int $batchId): array
{
    $s = array_fill_keys(array_keys(LC_VERDICTS), 0);
    foreach (rows('SELECT verdict, COUNT(*) n FROM lc_links WHERE batch_id = ? GROUP BY verdict', [$batchId]) as $r) $s[$r['verdict']] = (int)$r['n'];
    $s['total'] = array_sum($s);
    $s['queue'] = (int)val('SELECT COUNT(*) FROM lc_links WHERE batch_id = ? AND next_check_at IS NOT NULL AND next_check_at <= ?', [$batchId, now()]);
    // Tỷ lệ index tính trên link đã kiểm tra và còn sống
    $s['alive'] = $s['indexed'] + $s['not_indexed'] + $s['redirect'] + $s['noindex'];
    $s['rate'] = $s['alive'] ? round(100 * $s['indexed'] / $s['alive'], 1) : null;
    $s['queries'] = (int)val('SELECT COALESCE(SUM(queries), 0) FROM lc_links WHERE batch_id = ?', [$batchId]);
    $s['last'] = (string)val('SELECT MAX(last_checked_at) FROM lc_links WHERE batch_id = ?', [$batchId]);
    // Check link: số link theo nhóm mã trạng thái
    $s['sc'] = array_fill_keys(array_keys(LC_STATUS_CLASSES), 0);
    foreach (rows('SELECT ' . LC_SC_SQL . ' sc, COUNT(*) n FROM lc_links WHERE batch_id = ? AND first_code IS NOT NULL GROUP BY 1', [$batchId]) as $r) {
        if (isset($s['sc'][$r['sc']])) $s['sc'][$r['sc']] = (int)$r['n'];
    }
    return $s;
}

/** Nhóm mã trạng thái (Check link): khóa => [nhãn, màu]. */
/**
 * Các cột xếp được ở trang lô: khóa trên URL => [biểu thức ORDER BY, chiều mặc định khi bấm lần đầu, điều kiện "chưa có số liệu" (xếp cuối) hoặc ''].
 * - code: lỗi không kết nối được (mã 0) coi như nặng nhất, nên xếp giảm dần là lỗi kết nối, 5xx, 4xx, 3xx rồi 2xx.
 * - index: theo ý nghĩa kết quả, từ tốt tới xấu: đã index, chưa index, noindex, chuyển hướng, link chết, không check, lỗi kiểm tra, đang chờ.
 * - link: theo chữ hiển thị (bỏ http://, https://), không phân biệt hoa thường.
 */
const LC_SORTS = [
    'link'    => ["LOWER(REPLACE(REPLACE(url, 'https://', ''), 'http://', ''))", 'asc', ''],
    'code'    => ['CASE WHEN first_code < 100 THEN 999 ELSE first_code END', 'desc', 'first_code IS NULL'],
    'index'   => ["CASE verdict WHEN 'indexed' THEN 1 WHEN 'not_indexed' THEN 2 WHEN 'noindex' THEN 3 WHEN 'redirect' THEN 4 WHEN 'dead' THEN 5 WHEN 'unchecked' THEN 6 WHEN 'error' THEN 7 ELSE 8 END", 'asc', ''],
    'site'    => ['link_found', 'desc', 'link_found IS NULL'],
    'checked' => ['last_checked_at', 'desc', 'last_checked_at IS NULL'],
];

/** [khóa cột, chiều] hợp lệ từ tham số URL. Khóa rỗng là thứ tự nhập. Thiếu chiều thì lấy chiều mặc định của cột. */
function lc_sort_from(mixed $sort, mixed $dir): array
{
    $sort = is_string($sort) && isset(LC_SORTS[$sort]) ? $sort : '';
    $dir  = in_array($dir, ['asc', 'desc'], true) ? (string)$dir : ($sort !== '' ? LC_SORTS[$sort][1] : 'asc');
    return [$sort, $dir];
}

/**
 * Mệnh đề ORDER BY cho bảng link của một lô và tệp xuất. Dòng chưa có số liệu ở cột đang xếp luôn nằm cuối, dù xếp tăng hay giảm;
 * hai dòng bằng nhau giữ thứ tự nhập. Chỉ ghép biểu thức lấy từ LC_SORTS, không ghép chữ từ URL.
 */
function lc_order(string $sort, string $dir = ''): string
{
    [$sort, $dir] = lc_sort_from($sort, $dir);
    if ($sort === '') return $dir === 'desc' ? 'sort DESC, id DESC' : 'sort, id';
    [$expr, , $empty] = LC_SORTS[$sort];
    return ($empty !== '' ? "($empty), " : '') . $expr . ($dir === 'asc' ? ' ASC' : ' DESC') . ($sort === 'site' ? ', link_rel' : '') . ', sort, id';
}

const LC_STATUS_CLASSES = ['2xx' => ['2xx · Hoạt động', 'good'], '3xx' => ['3xx · Chuyển hướng', 'info'], '4xx' => ['4xx · Lỗi / bị chặn', 'serious'],
    '5xx' => ['5xx · Lỗi máy chủ', 'critical'], 'err' => ['Không kết nối được', 'critical']];
const LC_SC_SQL = "CASE WHEN first_code IS NULL THEN '' WHEN first_code < 100 THEN 'err' WHEN first_code < 300 THEN '2xx' WHEN first_code < 400 THEN '3xx' WHEN first_code < 500 THEN '4xx' ELSE '5xx' END";

/** Lô của người đang đăng nhập, hoặc 404. Mọi trang của một lô đều đi qua đây (giống own_site của website). */
function lc_batch(int $id): array
{
    $u = require_login();
    $b = row('SELECT * FROM lc_batches WHERE id = ? AND user_id = ?', [$id, $u['id']]);
    if (!$b) {
        http_response_code(404);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && function_exists('render')) {
            render('Không tìm thấy lô', '<section class="panel empty"><h2>Không tìm thấy lô này trong tài khoản của bạn</h2><p>Lô có thể đã bị xóa, hoặc thuộc tài khoản khác. Mỗi tài khoản chỉ xem được lô của mình.</p><p><a class="btn quiet" href="' . e(url('/link-check')) . '">Về Check link &amp; index</a></p></section>');
            exit;
        }
        exit('Không tìm thấy lô này trong tài khoản của bạn.');
    }
    return $b;
}

/** Tên miền (không www) từ một ô nhập website / link; rỗng nếu không hợp lệ. */
function lc_domain(?string $s): string
{
    $n = lc_norm(trim((string)$s));
    return $n ? $n['host'] : '';
}

/* ---------- Xuất file ---------- */

/** Các cột của báo cáo. $internal = true: thêm cột nội bộ (HTTP, ghi chú kỹ thuật). */
function lc_report_rows(array $b, array $links, bool $internal): array
{
    $hasTarget = (string)$b['target_domain'] !== '';
    $head = ['STT', 'Link', 'Mã trạng thái', 'Ý nghĩa', 'Chuỗi chuyển hướng', 'Index', 'Ngày kiểm tra'];
    if ($hasTarget) $head[] = 'Link về ' . $b['target_domain'];
    if ($internal) $head[] = 'HTTP';
    $head[] = 'Ghi chú';
    $out = [];
    $i = 0;
    foreach ($links as $l) {
        $chain = json_decode((string)($l['chain'] ?? ''), true) ?: [];
        $last = $chain ? end($chain) : null;
        $row = [++$i, $l['url'], $l['first_code'] === null ? '' : ((int)$l['first_code'] ?: 'Lỗi'),
                $l['first_code'] === null ? '' : lc_status_label((int)$l['first_code'], (string)($chain[0][2] ?? ''))[0],
                lc_chain_text($l['chain'] ?? null), LC_VERDICTS[$l['verdict']][0] ?? $l['verdict'], lc_dt($l['last_checked_at'])];
        if ($hasTarget) $row[] = $l['link_found'] === null ? '' : ((int)$l['link_found'] ? 'Có' . ($l['link_rel'] ? ' (' . $l['link_rel'] . ')' : '') : 'Không thấy trong HTML');
        if ($internal) $row[] = $last ? ((int)$last[0] ?: '') : ($l['http_code'] ?: ''); // lô cũ chưa có chuỗi mã thì lấy mã HTTP đã lưu
        $row[] = lc_link_note($l);
        $out[] = ['cells' => $row, 'verdict' => $l['verdict']];
    }
    return [$head, $out];
}

/** Ghi chú hiển thị: rút gọn câu ghi chú dài của các lần check bằng bản v1.39. */
function lc_note_text(?string $note): string
{
    return (string)preg_replace('/Trang trả HTTP (\d+) cho công cụ kiểm tra, chưa xác định được trang còn hoạt động hay không/u',
        'Trang chặn công cụ kiểm tra (HTTP $1)', (string)$note);
}

/** Ghi chú một dòng: URL Google đang index / URL đích + ghi chú kiểm tra. */
function lc_link_note(array $l, bool $withFinal = true): string
{
    // $withFinal = false: nơi hiển thị đã có cột Mã trạng thái với từng bước chuyển hướng, không nhắc lại trang đích
    $parts = [];
    if (!empty($l['manual'])) $parts[] = 'Đã kiểm tra thủ công trên Google' . (!empty($l['manual_at']) ? ' ngày ' . lc_dt($l['manual_at'], 'd/m/Y') : '');
    if ($l['matched_url']) $parts[] = 'Google index tại ' . $l['matched_url'];
    if ($withFinal && $l['final_url'] && $l['final_url'] !== $l['matched_url']) $parts[] = 'Chuyển tới ' . $l['final_url'];
    if ($l['note']) $parts[] = lc_note_text($l['note']);
    return implode('. ', $parts);
}

/** Chặn công thức Excel trong ô chữ (CSV injection). */
function lc_cell_safe($v)
{
    return is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && !is_numeric($v) ? "'" . $v : $v;
}

function lc_export_csv(array $b, array $links, bool $internal, string $filename): never
{
    [$head, $rowsOut] = lc_report_rows($b, $links, $internal);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $head, ',', '"', '');
    foreach ($rowsOut as $r) fputcsv($out, array_map('lc_cell_safe', $r['cells']), ',', '"', '');
    exit;
}

/** Xuất Excel (.xlsx) gồm 2 sheet: Tổng quan và Chi tiết. Máy chủ chưa có ZipArchive thì xuất CSV. */
function lc_export_xlsx(array $b, array $links, array $stats, bool $internal, string $filename): never
{
    if (!class_exists('ZipArchive')) lc_export_csv($b, $links, $internal, $filename);
    [$head, $rowsOut] = lc_report_rows($b, $links, $internal);
    $x = fn($s) => htmlspecialchars(preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $col = function (int $i): string { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; };
    $cell = function (string $ref, $v, int $style = 0) use ($x): string {
        if (is_int($v) || is_float($v)) return '<c r="' . $ref . '" s="' . $style . '"><v>' . $v . '</v></c>';
        if ($v === '' || $v === null) return '<c r="' . $ref . '" s="' . $style . '"/>';
        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
    };
    // Kiểu ô: 0 thường, 1 tiêu đề cột, 2 tiêu đề lớn, 3 tốt, 4 cảnh báo, 5 lỗi, 6 mờ, 7 link, 8 xuống dòng
    $vstyle = ['indexed' => 3, 'not_indexed' => 4, 'noindex' => 4, 'redirect' => 6, 'dead' => 5, 'error' => 6, 'pending' => 6];
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="15"/><name val="Calibri"/></font><font><u/><sz val="11"/><color rgb="FF1D4ED8"/><name val="Calibri"/></font></fonts>'
        . '<fills count="7"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1A2740"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE3F4EC"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFDF0D5"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFBE7E5"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF1F6"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="9"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="0" xfId="0" applyFill="1" applyAlignment="1"><alignment vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="4" borderId="0" xfId="0" applyFill="1" applyAlignment="1"><alignment vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="5" borderId="0" xfId="0" applyFill="1" applyAlignment="1"><alignment vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="6" borderId="0" xfId="0" applyFill="1" applyAlignment="1"><alignment vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

    // Sheet 1: Tổng quan
    $sum = [
        ['Báo cáo check link & index', null, 2], [$b['name'], null, 0], ['', null, 0],
        ['Website', (string)$b['target_domain'], 0],
        ...((string)$b['client'] !== '' ? [['Khách hàng', (string)$b['client'], 0]] : []),
        ['Ngày kiểm tra gần nhất (giờ Việt Nam)', lc_dt($stats['last']), 0],
        ['', null, 0], ['Tổng số link', $stats['total'], 0], ['Đã index', $stats['indexed'], 3], ['Chưa index', $stats['not_indexed'], 4],
        ['Link chết', $stats['dead'], 5], ['Chuyển hướng', $stats['redirect'], 6], ['Không cho index (noindex)', $stats['noindex'], 4],
        ['Lỗi kiểm tra / đang chờ', $stats['error'] + $stats['pending'], 6],
        ['Tỷ lệ index trên link còn sống', $stats['rate'] === null ? '' : str_replace('.', ',', (string)$stats['rate']) . '%', 0],
        ['', null, 0], ['Mã trạng thái', null, 2],
        ...array_map(fn($k) => [LC_STATUS_CLASSES[$k][0], $stats['sc'][$k] ?? 0, ['2xx' => 3, '3xx' => 6, '4xx' => 4, '5xx' => 5, 'err' => 5][$k]], array_keys(LC_STATUS_CLASSES)),
        ['', null, 0], ['Cách kiểm tra: mở từng link để lấy mã trạng thái, rồi tìm đúng địa chỉ link trên Google (toán tử site:).', null, 0],
        ['Kết quả đúng tại thời điểm kiểm tra ghi ở trên.', null, 0],
    ];
    $s1 = '';
    foreach ($sum as $i => [$k, $v, $st]) {
        $r = $i + 1;
        $s1 .= '<row r="' . $r . '">' . $cell('A' . $r, $k, $st === 2 ? 2 : 0) . ($v !== null ? $cell('B' . $r, $v, $st === 2 ? 0 : $st) : '') . '</row>';
    }
    $sheet1 = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<cols><col min="1" max="1" width="34" customWidth="1"/><col min="2" max="2" width="30" customWidth="1"/></cols><sheetData>' . $s1 . '</sheetData></worksheet>';

    // Sheet 2: Chi tiết
    $widths = ['STT' => 6, 'Link' => 62, 'Kết quả' => 18, 'Index' => 16, 'Mã trạng thái' => 13, 'Ý nghĩa' => 34, 'Chuỗi chuyển hướng' => 50, 'Ngày kiểm tra' => 17, 'HTTP' => 7, 'Ghi chú' => 60];
    $cols = '';
    foreach ($head as $i => $h) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . ($widths[$h] ?? 24) . '" customWidth="1"/>';
    $s2 = '<row r="1">';
    foreach ($head as $i => $h) $s2 .= $cell($col($i) . '1', $h, 1);
    $s2 .= '</row>';
    foreach ($rowsOut as $ri => $r) {
        $rn = $ri + 2;
        $s2 .= '<row r="' . $rn . '">';
        foreach ($r['cells'] as $ci => $v) {
            $ref = $col($ci) . $rn;
            $h = $head[$ci];
            if ($h === 'Link' && is_string($v) && preg_match('#^https?://#i', $v) && strlen($v) <= 250 && !str_contains($v, '"')) {
                // Ô link bấm được (hàm HYPERLINK), kèm giá trị hiển thị sẵn
                $s2 .= '<c r="' . $ref . '" s="7" t="str"><f>HYPERLINK("' . $x($v) . '")</f><v>' . $x($v) . '</v></c>';
            } elseif ($h === 'Kết quả' || $h === 'Index') {
                $s2 .= $cell($ref, $v, $vstyle[$r['verdict']] ?? 0);
            } else {
                $s2 .= $cell($ref, $v, $h === 'Ghi chú' ? 8 : 0);
            }
        }
        $s2 .= '</row>';
    }
    $last = $col(count($head) - 1) . (count($rowsOut) + 1);
    $sheet2 = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols>' . $cols . '</cols><sheetData>' . $s2 . '</sheetData><autoFilter ref="A1:' . $last . '"/></worksheet>';

    // File tạm: thư mục tạm của hệ thống; PHP không ghi được vào đó (open_basedir) thì dùng storage/ của CRM. Xóa ngay sau khi gửi.
    $tmp = @tempnam(sys_get_temp_dir(), 'icx');
    if ($tmp === false || !is_writable($tmp)) $tmp = APP_ROOT . '/storage/icx-' . bin2hex(random_bytes(6)) . '.tmp';
    $z = new ZipArchive();
    if ($z->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) lc_export_csv($b, $links, $internal, $filename);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Tổng quan" sheetId="1" r:id="rId1"/><sheet name="Chi tiết" sheetId="2" r:id="rId2"/></sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $z->addFromString('xl/styles.xml', $styles);
    $z->addFromString('xl/worksheets/sheet1.xml', $sheet1);
    $z->addFromString('xl/worksheets/sheet2.xml', $sheet2);
    $z->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}

/** Tên file xuất: bỏ dấu tiếng Việt và ký tự lạ. */
function lc_filename(array $b): string
{
    $s = (string)$b['name'];
    if (class_exists('Transliterator') && ($t = Transliterator::create('Any-Latin; Latin-ASCII'))) $s = (string)$t->transliterate($s);
    $s = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-');
    return 'bao-cao-check-link-index-' . ($s !== '' ? strtolower(substr($s, 0, 50)) . '-' : '') . gmdate('Ymd', time() + 7 * 3600);
}
