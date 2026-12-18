<?php
/**
 * Phân tích tên miền (v0.28.0): số ref domain, backlink, điểm uy tín và traffic tự nhiên ước tính của một danh sách
 * tên miền, lấy từ Data API của SE Ranking (https://seranking.com/api/data/). Cần API key do quản trị viên dán vào Cài đặt.
 *
 * Giá theo bảng credit của SE Ranking, đọc ngày 17/12/2026 (chỉ câu trả lời 2xx mới bị trừ):
 *   /v1/backlinks/metrics            10 credit mỗi tên miền, tối đa 100 tên miền một yêu cầu: refdomains, backlinks, dofollow_backlinks
 *   /v1/backlinks/authority/domain    5 credit mỗi tên miền, tối đa 100 tên miền một yêu cầu: domain_inlink_rank
 *   /v1/domain/overview/worldwide   100 credit mỗi yêu cầu, một tên miền: traffic_sum, keywords_count, price_sum, có chia theo nước
 * Tài khoản dùng thử: 100.000 credit, tối đa 1 yêu cầu mỗi giây. Dữ liệu của SE Ranking làm mới mỗi tháng,
 * nên kết quả đã lấy trong 30 ngày được dùng lại, không gọi và không tốn credit lần nữa.
 * Điều khoản API của SE Ranking (bản 03/03/2026) cho lưu kết quả để dùng nội bộ và làm báo cáo cho khách;
 * không bán lại, không phát tán hàng loạt, không dựng dịch vụ cạnh tranh từ dữ liệu này.
 */
declare(strict_types=1);

const SR_LINKS       = 1;
const SR_TRAFFIC     = 2;
const SR_AUTH        = 4;
const SR_COST        = [SR_LINKS => 10, SR_TRAFFIC => 100, SR_AUTH => 5];
const SR_MAX_DOMAINS = 2000;   // số tên miền tối đa của một lô
const SR_FRESH_DAYS  = 30;     // dùng lại kết quả đã lấy trong số ngày này
const SR_GAP         = 1.2;    // giây giữa hai yêu cầu (giới hạn của tài khoản dùng thử: 1 yêu cầu mỗi giây)
const SR_BATCH       = 100;    // số tên miền một yêu cầu của hai endpoint backlink

function sr_schema(string $pk, string $tail): array
{
    $m = 'refdomains BIGINT NULL, backlinks BIGINT NULL, dofollow BIGINT NULL, da INT NULL, traffic BIGINT NULL, keywords BIGINT NULL, price DOUBLE NULL, traffic_vn BIGINT NULL, top_country VARCHAR(60) NULL, top_traffic BIGINT NULL';
    return [
        "CREATE TABLE IF NOT EXISTS sr_batches (id $pk, user_id BIGINT NOT NULL, name VARCHAR(160) NOT NULL, note VARCHAR(300) NULL, want INT NOT NULL DEFAULT 7, credits INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS sr_items (id $pk, batch_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, sort INT NOT NULL DEFAULT 0, todo INT NOT NULL DEFAULT 0, reused INT NOT NULL DEFAULT 0,
            tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, $m, error VARCHAR(200) NULL, fetched_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS sr_domains (id $pk, domain VARCHAR(190) NOT NULL, $m, links_at DATETIME NULL, da_at DATETIME NULL, traffic_at DATETIME NULL)$tail",
    ];
}

function sr_indexes(): array
{
    return [
        'sr_batches_user' => 'CREATE INDEX sr_batches_user ON sr_batches (user_id, id)',
        'sr_items_batch'  => 'CREATE INDEX sr_items_batch ON sr_items (batch_id, sort)',
        'sr_items_todo'   => 'CREATE INDEX sr_items_todo ON sr_items (todo, id)',
        'sr_domains_key'  => 'CREATE UNIQUE INDEX sr_domains_key ON sr_domains (domain)',
    ];
}

/* ---------- Khóa API, tình trạng chung ---------- */

function sr_base(): string
{
    return rtrim((string) cfg('seranking_base', 'https://api.seranking.com'), '/');
}

/* ---------- Nhiều tài khoản (v0.32.0) ----------
 * Danh sách khóa lưu ở cài đặt 'sr_keys' (JSON), mỗi khóa: id, label, box (khóa đã mã hóa), dead ('' | 'funds' | 'key' | 'access'),
 * dead_msg, dead_at, spent (credit công cụ đã dùng bằng khóa này), added_at. Công cụ dùng khóa đầu tiên còn dùng được;
 * khóa nào hết credit, sai khóa hay không có quyền Data API thì được đánh dấu và công cụ tự chuyển sang khóa kế tiếp.
 * Số dư của từng khóa lưu ở meta 'sr:account:<id>'.
 */

function sr_keys(): array
{
    $j    = json_decode(setting('sr_keys'), true);
    $keys = is_array($j) ? $j : [];
    if (!$keys && setting('sr_key') !== '') {
        // Khóa đơn của bản trước v0.32.0 thành tài khoản đầu tiên của danh sách
        $id   = 'k' . bin2hex(random_bytes(4));
        $keys = [['id' => $id, 'label' => 'Tài khoản 1', 'box' => setting('sr_key'), 'dead' => '', 'dead_msg' => '', 'dead_at' => null, 'spent' => (int) gm_meta('sr:spent'), 'added_at' => now()]];
        $st   = json_decode((string) gm_meta('sr:state'), true);
        if (is_array($st) && in_array($st['why'] ?? '', ['key', 'funds', 'access'], true)) {
            $keys[0]['dead']     = (string) $st['why'];
            $keys[0]['dead_msg'] = (string) ($st['msg'] ?? '');
            $keys[0]['dead_at']  = (string) ($st['at'] ?? now());
            gm_meta_set('sr:state', null);
        }
        if (gm_meta('sr:account') !== null) {
            gm_meta_set('sr:account:' . $id, gm_meta('sr:account'));
        }
        sr_keys_save($keys);
        setting_save('sr_key', '');
    }
    return $keys;
}

function sr_keys_save(array $keys): void
{
    setting_save('sr_keys', json_encode(array_values($keys), JSON_UNESCAPED_UNICODE));
}

/** Khóa đang dùng: khóa được chỉ định tạm (kiểm tra một khóa), hoặc khóa đầu tiên còn dùng được. */
function sr_active(): ?array
{
    $force = $GLOBALS['sr_force'] ?? null;
    foreach (sr_keys() as $k) {
        if ($force !== null ? $k['id'] === $force : (string) ($k['dead'] ?? '') === '') {
            return $k;
        }
    }
    return null;
}

function sr_key(): string
{
    $k = sr_active();
    return $k ? secret_open((string) $k['box']) : '';
}

function sr_max_credits(): int
{
    return max(100, min(5_000_000, (int) setting('sr_max_credits', '30000')));
}

function sr_enabled(): bool
{
    return (bool) sr_keys();
}

/** Đổi một khóa trong danh sách. */
function sr_key_update(string $id, array $patch): void
{
    $keys = sr_keys();
    foreach ($keys as &$k) {
        if ($k['id'] === $id) {
            $k = $patch + $k;
        }
    }
    unset($k);
    sr_keys_save($keys);
}

/** Khóa còn dùng được. */
function sr_keys_alive(): array
{
    return array_values(array_filter(sr_keys(), fn($k) => (string) ($k['dead'] ?? '') === ''));
}

/** Gọi $fn với một khóa cụ thể (kiểm tra số dư của khóa đó), rồi trả lại khóa đang dùng. */
function sr_with_key(string $id, callable $fn): mixed
{
    $old               = $GLOBALS['sr_force'] ?? null;
    $GLOBALS['sr_force'] = $id;
    try {
        return $fn();
    } finally {
        $GLOBALS['sr_force'] = $old;
    }
}

function sr_key_mask(array $k): string
{
    $p = secret_open((string) $k['box']);
    return $p === '' ? '(không giải mã được)' : '••••' . substr($p, -4);
}

/** Tình trạng chung: ['why' => 'key'|'funds'|'access'|'rate'|'down', 'msg' => chữ, 'at' => giờ UTC, 'until' => giây] hoặc mảng rỗng. */
function sr_state(): array
{
    $j = json_decode((string) gm_meta('sr:state'), true);
    return is_array($j) ? $j : [];
}

function sr_state_set(?string $why, string $msg = '', int $until = 0): void
{
    gm_meta_set('sr:state', $why === null ? null : json_encode(['why' => $why, 'msg' => $msg, 'at' => now(), 'until' => $until], JSON_UNESCAPED_UNICODE));
}

/** Lý do chưa gọi tiếp được: 'nokey', 'key', 'funds', 'access', 'rate', 'down', hoặc chuỗi rỗng. 'rate' và 'down' tự hết khi tới giờ hẹn. */
function sr_hold(): string
{
    if (!sr_enabled()) {
        return 'nokey';
    }
    if (!sr_keys_alive()) {
        // Mọi tài khoản đều không dùng được: lý do của khóa hỏng gần nhất
        $keys = sr_keys();
        usort($keys, fn($a, $b) => strcmp((string) ($b['dead_at'] ?? ''), (string) ($a['dead_at'] ?? '')));
        return (string) ($keys[0]['dead'] ?: 'key');
    }
    $st = sr_state();
    if (!$st) {
        return '';
    }
    if (in_array($st['why'], ['rate', 'down'], true)) {
        return (int) $st['until'] > time() ? (string) $st['why'] : '';
    }
    return (string) $st['why'];
}

function sr_lock(): ?string
{
    if (gm_meta('sr:lock') === null) {
        try {
            q('INSERT INTO meta (k, v) VALUES (?, ?)', ['sr:lock', '0000000000:']);
        } catch (PDOException $e) {
            // Tiến trình khác vừa tạo.
        }
    }
    $mine = sprintf('%010d:%s', time() + 90, bin2hex(random_bytes(6)));
    return q("UPDATE meta SET v = ? WHERE k = 'sr:lock' AND v < ?", [$mine, sprintf('%010d', time())])->rowCount() === 1 ? $mine : null;
}

function sr_unlock(string $mine): void
{
    q("UPDATE meta SET v = '0000000000:' WHERE k = 'sr:lock' AND v = ?", [$mine]);
}

/**
 * Giữ chỗ cho yêu cầu kế tiếp rồi chờ tới giờ của chỗ đó. Mọi tiến trình (cron, trang đang mở, nút kiểm tra số dư,
 * lệnh kiểm tra) đều xếp chung một hàng: hai yêu cầu bất kỳ cách nhau ít nhất seranking_gap_ms, dù có giữ khóa hay không.
 * Giữ chỗ bằng một lệnh UPDATE có điều kiện trên giá trị cũ, nên hai tiến trình không thể nhận cùng một chỗ.
 */
function sr_pace(): void
{
    $gap = max(0.0, (float) cfg('seranking_gap_ms', SR_GAP * 1000) / 1000);
    if ($gap <= 0) {
        return;
    }
    if (gm_meta('sr:next') === null) {
        try {
            q('INSERT INTO meta (k, v) VALUES (?, ?)', ['sr:next', '0.000']);
        } catch (PDOException $e) {
            // Tiến trình khác vừa tạo.
        }
    }
    for ($i = 0; $i < 200; $i++) {
        $cur  = (string) gm_meta('sr:next');
        $mine = max(microtime(true), (float) $cur);
        if (q("UPDATE meta SET v = ? WHERE k = 'sr:next' AND v = ?", [sprintf('%.3F', $mine + $gap), $cur])->rowCount() === 1) {
            $wait = $mine - microtime(true);
            if ($wait > 0) {
                usleep((int) (min(30.0, $wait) * 1_000_000));
            }
            return;
        }
    }
    usleep((int) ($gap * 1_000_000)); // không giữ được chỗ sau nhiều lần: chờ một nhịp rồi gọi
}

/**
 * Một yêu cầu GET tới Data API. $targets được gửi thành nhiều tham số target= (cách gộp nhiều tên miền của API).
 * Trả về ['status' => mã HTTP, 'json' => mảng, 'text' => 300 ký tự đầu]. Khóa API chỉ nằm trong header, không vào nhật ký.
 */
function sr_http(string $path, array $query = [], array $targets = []): array
{
    $qs = http_build_query($query);
    foreach ($targets as $t) {
        $qs .= ($qs === '' ? '' : '&') . 'target=' . rawurlencode((string) $t);
    }
    $ch = curl_init(sr_base() . $path . ($qs !== '' ? '?' . $qs : ''));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => ['Authorization: Token ' . sr_key(), 'Accept: application/json'],
        CURLOPT_USERAGENT      => 'BacklinkAZ-SEO-Tool/' . APP_VERSION,
    ]);
    $res    = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $json = is_string($res) ? json_decode($res, true) : null;
    return ['status' => $status, 'json' => is_array($json) ? $json : [], 'text' => is_string($res) ? mb_substr($res, 0, 300) : ''];
}

/** Câu báo lỗi của API (nếu có), rút gọn. */
function sr_err_text(array $res): string
{
    $e = $res['json']['error'] ?? ($res['json']['message'] ?? '');
    if (is_array($e)) {
        $e = trim(($e['message'] ?? '') . '. ' . ($e['description'] ?? ''), '. ');
    }
    return short(trim((string) $e) !== '' ? (string) $e : trim(strip_tags($res['text'])), 180);
}

/**
 * Xếp loại một câu trả lời không phải 2xx: 'key' (khóa sai), 'funds' (hết credit), 'access' (tài khoản không có quyền Data API),
 * 'rate' (quá nhanh), 'bad' (tên miền không hợp lệ với API), 'retry' (lỗi tạm thời).
 */
function sr_classify(array $res): string
{
    $s   = $res['status'];
    $msg = mb_strtolower(sr_err_text($res));
    if ($s === 429) {
        return 'rate';
    }
    if ($s === 402 || (($s === 403 || $s === 401) && str_contains($msg, 'fund'))) {
        return 'funds';
    }
    if ($s === 401 || (in_array($s, [400, 403], true) && (str_contains($msg, 'token') || str_contains($msg, 'api key') || str_contains($msg, 'apikey')))) {
        return 'key';
    }
    if ($s === 403) {
        return 'access';
    }
    return in_array($s, [400, 404, 422], true) ? 'bad' : 'retry';
}

/** Một yêu cầu vừa thành công: bỏ dấu giới hạn tốc độ và dấu lỗi liên tiếp nếu có. */
function sr_ok(): void
{
    foreach (['sr:rate_hits', 'sr:fail_hits'] as $k) {
        if (gm_meta($k) !== null) {
            gm_meta_set($k, null);
        }
    }
    if (sr_state()) {
        sr_state_set(null);
    }
}

/**
 * Ghi tình trạng chung theo loại lỗi. Trả về true khi mọi lô phải dừng lại: khóa sai, hết credit, không có quyền,
 * gọi quá nhanh (nghỉ 1 đến 15 phút), hoặc API lỗi 3 lần liên tiếp (nghỉ 5 phút rồi thử lại một yêu cầu).
 */
function sr_note_failure(array $res): bool
{
    $kind = sr_classify($res);
    $txt  = 'HTTP ' . $res['status'] . (sr_err_text($res) !== '' ? ': ' . sr_err_text($res) : '');
    if ($kind === 'rate') {
        $n = (int) gm_meta('sr:rate_hits') + 1;
        gm_meta_set('sr:rate_hits', (string) $n);
        sr_state_set('rate', $txt, time() + min(900, 60 * (2 ** min(4, $n - 1))));
        return true;
    }
    if (in_array($kind, ['key', 'funds', 'access'], true)) {
        // v0.32.0: đánh dấu riêng khóa đang dùng; còn khóa khác thì lượt chạy kế tiếp dùng khóa đó
        $k = sr_active();
        if ($k) {
            sr_key_update((string) $k['id'], ['dead' => $kind, 'dead_msg' => $txt, 'dead_at' => now()]);
        }
        return true;
    }
    if ($kind === 'retry') {
        $n = (int) gm_meta('sr:fail_hits') + 1;
        gm_meta_set('sr:fail_hits', (string) $n);
        if ($n >= 3) {
            sr_state_set('down', $txt, time() + 300);
            return true;
        }
    }
    return false;
}

/* ---------- Danh sách tên miền, bộ nhớ dùng lại ---------- */

/** [danh sách tên miền gốc không trùng, số mục không hợp lệ]. Tên miền con được gộp về tên miền gốc. */
function sr_parse(string $text): array
{
    $ok  = [];
    $bad = 0;
    foreach (preg_split('/[\s,;]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $raw) {
        $n = dc_norm($raw);
        $n && strlen($n[0]) <= 190 ? $ok[$n[0]] = true : $bad++;
    }
    return [array_keys($ok), $bad];
}

/** Số credit ước tính cho một nhóm việc (bit) trên $n tên miền. */
function sr_cost(int $bits, int $n = 1): int
{
    $c = 0;
    foreach (SR_COST as $bit => $each) {
        $c += $bits & $bit ? $each : 0;
    }
    return $c * $n;
}

/** Kết quả còn mới của một tên miền trong bộ nhớ dùng lại: [bit đã có, các cột]. */
function sr_cached(string $domain): array
{
    $d = row('SELECT * FROM sr_domains WHERE domain = ?', [$domain]);
    if (!$d) {
        return [0, []];
    }
    $min  = gmdate('Y-m-d H:i:s', time() - SR_FRESH_DAYS * 86400);
    $bits = 0;
    $cols = [];
    if ($d['links_at'] && $d['links_at'] >= $min) {
        $bits |= SR_LINKS;
        $cols += ['refdomains' => $d['refdomains'], 'backlinks' => $d['backlinks'], 'dofollow' => $d['dofollow']];
    }
    if ($d['da_at'] && $d['da_at'] >= $min) {
        $bits |= SR_AUTH;
        $cols += ['da' => $d['da']];
    }
    if ($d['traffic_at'] && $d['traffic_at'] >= $min) {
        $bits |= SR_TRAFFIC;
        $cols += ['traffic' => $d['traffic'], 'keywords' => $d['keywords'], 'price' => $d['price'], 'traffic_vn' => $d['traffic_vn'], 'top_country' => $d['top_country'], 'top_traffic' => $d['top_traffic']];
    }
    return [$bits, $cols];
}

/** Ghi kết quả vừa lấy vào bộ nhớ dùng lại. $stamp là tên cột giờ: links_at, da_at hoặc traffic_at. */
function sr_remember(string $domain, array $cols, string $stamp): void
{
    if (!val('SELECT id FROM sr_domains WHERE domain = ?', [$domain])) {
        try {
            q('INSERT INTO sr_domains (domain) VALUES (?)', [$domain]);
        } catch (PDOException $e) {
            // Tiến trình khác vừa thêm.
        }
    }
    $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($cols)));
    q("UPDATE sr_domains SET $set, $stamp = ? WHERE domain = ?", [...array_values($cols), now(), $domain]);
}

/** Thêm tên miền vào một lô. Phần nào đã có kết quả còn mới thì chép sang luôn. Trả về [số tên miền thêm, credit ước tính]. */
function sr_add(int $batchId, array $domains, int $want): array
{
    $have = array_flip(array_column(rows('SELECT domain FROM sr_items WHERE batch_id = ?', [$batchId]), 'domain'));
    $sort = (int) val('SELECT COALESCE(MAX(sort), 0) FROM sr_items WHERE batch_id = ?', [$batchId]);
    $n    = 0;
    $cost = 0;
    foreach ($domains as $d) {
        if (isset($have[$d])) {
            continue;
        }
        [$bits, $cols] = sr_cached($d);
        $bits &= $want;
        $cols  = array_intersect_key($cols, array_flip(sr_cols($bits)));
        $todo  = $want & ~$bits;
        $names = array_keys($cols);
        q('INSERT INTO sr_items (batch_id, domain, sort, todo, reused' . ($names ? ', ' . implode(', ', $names) : '') . ', fetched_at) VALUES (?,?,?,?,?' . str_repeat(',?', count($names)) . ',?)',
            [$batchId, $d, ++$sort, $todo, $bits, ...array_values($cols), $bits ? now() : null]);
        $n++;
        $cost += sr_cost($todo);
    }
    return [$n, $cost];
}

/** Các cột kết quả thuộc về một nhóm việc. */
function sr_cols(int $bits): array
{
    return array_merge($bits & SR_LINKS ? ['refdomains', 'backlinks', 'dofollow'] : [], $bits & SR_AUTH ? ['da'] : [], $bits & SR_TRAFFIC ? ['traffic', 'keywords', 'price', 'traffic_vn', 'top_country', 'top_traffic'] : []);
}

/* ---------- Gọi API ---------- */

/** Thông tin tài khoản (0 credit), có giãn cách như mọi yêu cầu khác. Ghi lại để trang Cài đặt hiện số dư. Trả về câu trả lời của sr_http(). */
function sr_account(): array
{
    $k = sr_active();
    sr_pace();
    $res = sr_http('/v1/account/subscription');
    if ($k && $res['status'] >= 200 && $res['status'] < 300) {
        // Chỉ giữ các trường đã trải phẳng và đã bỏ trường có vẻ là khóa, để khóa không bao giờ nằm trong bảng meta ở dạng chữ thường
        gm_meta_set('sr:account:' . $k['id'], json_encode(['at' => now(), 'data' => array_slice(sr_flat($res['json']), 0, 40, true)], JSON_UNESCAPED_UNICODE));
    }
    return $res;
}

/** Thông tin tài khoản đã lưu của một khóa: ['at' => …, 'data' => […]] hoặc null. */
function sr_account_info(?string $id = null): ?array
{
    $id ??= (string) (sr_active()['id'] ?? '');
    $j    = $id !== '' ? json_decode((string) gm_meta('sr:account:' . $id), true) : null;
    return is_array($j) ? $j : null;
}

/** Hỏi lại số dư khi lần hỏi gần nhất đã cũ hơn $maxAge giây. Không làm gì khi chưa có khóa hoặc đang phải dừng. */
function sr_account_refresh(int $maxAge = 600): void
{
    if (sr_hold() !== '') {
        return;
    }
    $j = sr_account_info();
    if (!is_array($j) || empty($j['at']) || strtotime($j['at'] . ' UTC') < time() - $maxAge) {
        sr_account();
    }
}

/** Số credit còn lại của một khóa theo lần hỏi gần nhất (null khi chưa hỏi hay không nhận ra trường số dư). */
function sr_credits_left_key(string $id): ?int
{
    $j = sr_account_info($id);
    if (!is_array($j['data'] ?? null)) {
        return null;
    }
    $best = null;
    $walk = function (array $a, string $path) use (&$walk, &$best): void {
        foreach ($a as $k => $v) {
            $p = strtolower($path . '.' . $k);
            if (is_array($v)) {
                $walk($v, $p);
            } elseif (is_numeric($v) && preg_match('/(left|remain|balance|available)/', $p) && preg_match('/(credit|unit|balance)/', $p)) {
                $best ??= (int) $v;
            }
        }
    };
    $walk($j['data'], '');
    return $best;
}

/** Tổng credit còn lại của các khóa còn dùng được (null khi chưa biết số dư của khóa nào). */
function sr_credits_left(): ?int
{
    $sum  = null;
    foreach (sr_keys_alive() as $k) {
        $l = sr_credits_left_key((string) $k['id']);
        if ($l !== null) {
            $sum = ($sum ?? 0) + $l;
        }
    }
    return $sum;
}

/** Mỗi ngày một lần: hỏi lại số dư (0 credit) của khóa đã hết credit; có credit trở lại (gói tháng mới) thì dùng lại khóa đó. */
function sr_revive_daily(): void
{
    if ((int) gm_meta('sr:revive_at') > time() - 86400) {
        return;
    }
    gm_meta_set('sr:revive_at', (string) time());
    foreach (sr_keys() as $k) {
        if (($k['dead'] ?? '') !== 'funds') {
            continue;
        }
        $res = sr_with_key((string) $k['id'], fn() => sr_account());
        $l   = sr_credits_left_key((string) $k['id']);
        if ($res['status'] >= 200 && $res['status'] < 300 && $l !== null && $l > 0) {
            sr_key_update((string) $k['id'], ['dead' => '', 'dead_msg' => '', 'dead_at' => null]);
        }
    }
}

/** Các trường của câu trả lời tài khoản, trải phẳng để hiện; bỏ trường có vẻ là khóa. */
function sr_flat(array $a, string $path = ''): array
{
    $out = [];
    foreach ($a as $k => $v) {
        $p = $path === '' ? (string) $k : $path . '.' . $k;
        if (is_array($v)) {
            $out += sr_flat($v, $p);
        } elseif (!preg_match('/(key|token|secret|password)/i', $p)) {
            $out[$p] = is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
        }
    }
    return $out;
}

/** Chuẩn hóa tên máy chủ trong câu trả lời để khớp với tên miền đã gửi. */
function sr_host(string $s): string
{
    $s = strtolower(trim($s));
    if (str_contains($s, '://')) {
        $s = (string) parse_url($s, PHP_URL_HOST);
    }
    return rtrim((string) preg_replace('#^www\.|[/?\#:].*$#', '', $s), '.');
}

/** Con số nguyên không âm trong câu trả lời, hoặc null. */
function sr_int(mixed $v): ?int
{
    return is_numeric($v) ? max(0, (int) round((float) $v)) : null;
}

/** Ref domain và backlink của tối đa 100 tên miền. Trả về [câu trả lời, [tên miền => các cột]]. */
function sr_fetch_links(array $domains): array
{
    $res = sr_http('/v1/backlinks/metrics', ['mode' => 'domain', 'output' => 'json'], $domains);
    $out = [];
    foreach ($res['json']['metrics'] ?? [] as $m) {
        if (is_array($m) && isset($m['target'])) {
            $out[sr_host((string) $m['target'])] = ['refdomains' => sr_int($m['refdomains'] ?? null), 'backlinks' => sr_int($m['backlinks'] ?? null), 'dofollow' => sr_int($m['dofollow_backlinks'] ?? null)];
        }
    }
    return [$res, $out];
}

/** Điểm uy tín tên miền của tối đa 100 tên miền. Trả về [câu trả lời, [tên miền => ['da' => điểm]]]. */
function sr_fetch_auth(array $domains): array
{
    $res = sr_http('/v1/backlinks/authority/domain', ['output' => 'json'], $domains);
    $out = [];
    foreach ($res['json']['pages'] ?? [] as $p) {
        if (is_array($p) && (isset($p['url']) || isset($p['target']))) {
            $out[sr_host((string) ($p['url'] ?? $p['target']))] ??= ['da' => sr_int($p['domain_inlink_rank'] ?? null)];
        }
    }
    return [$res, $out];
}

/** Traffic tự nhiên ước tính của một tên miền (toàn cầu, kèm chia theo nước). Trả về [câu trả lời, các cột hoặc null]. */
function sr_fetch_traffic(string $domain): array
{
    $res = sr_http('/v1/domain/overview/worldwide', ['domain' => $domain, 'currency' => 'USD', 'fields' => 'price,traffic,keywords', 'show_zones_list' => 1, 'with_subdomains' => 1]);
    if ($res['status'] < 200 || $res['status'] >= 300) {
        return [$res, null];
    }
    $org = $res['json']['organic'] ?? [];
    $org = is_array($org) ? (array_is_list($org) ? $org : [$org]) : [];
    $all = null;
    $vn  = null;
    $top = null;
    foreach ($org as $z) {
        if (!is_array($z)) {
            continue;
        }
        $src = strtolower((string) ($z['source'] ?? ''));
        if ($src === 'worldwide' || ($all === null && $src === '')) {
            $all = $z;
        } else {
            $vn = $src === 'vn' ? $z : $vn;
            if ($top === null || (float) ($z['traffic_sum'] ?? 0) > (float) ($top['traffic_sum'] ?? 0)) {
                $top = $z;
            }
        }
    }
    return [$res, [
        'traffic'     => sr_int($all['traffic_sum'] ?? 0) ?? 0,
        'keywords'    => sr_int($all['keywords_count'] ?? 0) ?? 0,
        'price'       => is_numeric($all['price_sum'] ?? null) ? round((float) $all['price_sum'], 2) : 0.0,
        'traffic_vn'  => $vn ? sr_int($vn['traffic_sum'] ?? 0) : ($org ? 0 : null),
        'top_country' => $top && (float) ($top['traffic_sum'] ?? 0) > 0 ? short((string) ($top['country'] ?? strtoupper((string) ($top['source'] ?? ''))), 58) : null,
        'top_traffic' => $top && (float) ($top['traffic_sum'] ?? 0) > 0 ? sr_int($top['traffic_sum']) : null,
    ]];
}

/* ---------- Hàng đợi ---------- */

function sr_due(int $bit, int $limit, ?int $batchId = null): array
{
    // Toán tử & trên số nguyên chạy giống nhau ở MariaDB/MySQL và SQLite; $bit là hằng số nguyên của mã nguồn.
    $w = 'todo > 0 AND (todo & ' . $bit . ') <> 0 AND (next_at IS NULL OR next_at <= ?)';
    $p = [now()];
    if ($batchId) {
        $w  .= ' AND batch_id = ?';
        $p[] = $batchId;
    }
    return rows("SELECT * FROM sr_items WHERE $w ORDER BY id LIMIT " . max(1, $limit), $p);
}

/** Ghi kết quả một nhóm việc cho một dòng và xóa bit việc đó. $cols rỗng nghĩa là API không có dữ liệu cho tên miền. */
function sr_done(array $it, int $bit, array $cols, string $stamp): void
{
    if ($cols) {
        $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($cols)));
        q("UPDATE sr_items SET $set, todo = ?, tries = 0, next_at = NULL, error = NULL, fetched_at = ? WHERE id = ?", [...array_values($cols), (int) $it['todo'] & ~$bit, now(), (int) $it['id']]);
        sr_remember((string) $it['domain'], $cols, $stamp);
    } else {
        q('UPDATE sr_items SET todo = ?, tries = 0, next_at = NULL, fetched_at = ? WHERE id = ?', [(int) $it['todo'] & ~$bit, now(), (int) $it['id']]);
    }
}

/** Một nhóm việc của một dòng thất bại: hẹn thử lại, quá 3 lần thì bỏ nhóm việc đó và ghi lỗi. */
function sr_failed(array $it, int $bit, string $why, bool $giveUp = false): void
{
    $tries = (int) $it['tries'] + 1;
    if ($giveUp || $tries >= 3) {
        q('UPDATE sr_items SET todo = ?, tries = 0, next_at = NULL, error = ? WHERE id = ?', [(int) $it['todo'] & ~$bit, short($why, 190), (int) $it['id']]);
    } else {
        q('UPDATE sr_items SET tries = ?, next_at = ?, error = ? WHERE id = ?', [$tries, gmdate('Y-m-d H:i:s', time() + ($tries === 1 ? 60 : 300)), short($why, 190), (int) $it['id']]);
    }
}

function sr_spend(array $perBatch): void
{
    foreach ($perBatch as $batchId => $credits) {
        q('UPDATE sr_batches SET credits = credits + ? WHERE id = ?', [(int) $credits, (int) $batchId]);
    }
    gm_meta_set('sr:spent', (string) ((int) gm_meta('sr:spent') + array_sum($perBatch)));
    $k = sr_active();
    if ($k && array_sum($perBatch)) {
        sr_key_update((string) $k['id'], ['spent' => (int) ($k['spent'] ?? 0) + array_sum($perBatch)]);
    }
}

/**
 * Làm một việc: một yêu cầu backlink (tới 100 tên miền), một yêu cầu điểm uy tín (tới 100), hoặc một yêu cầu traffic (1 tên miền).
 * Trả về 'did', 'idle' (không còn gì tới hạn), 'hold' (đang phải dừng), 'busy' (tiến trình khác đang gọi). $touched nhận id các dòng vừa đổi.
 */
function sr_step(?int $batchId = null, array &$touched = []): string
{
    if (sr_hold() !== '') {
        return 'hold';
    }
    $lock = sr_lock();
    if ($lock === null) {
        return 'busy';
    }
    try {
        foreach ([[SR_LINKS, 'links_at', 'sr_fetch_links'], [SR_AUTH, 'da_at', 'sr_fetch_auth']] as [$bit, $stamp, $fn]) {
            $items = sr_due($bit, sr_batch_size(), $batchId);
            if (!$items) {
                continue;
            }
            sr_pace();
            [$res, $got] = $fn(array_column($items, 'domain'));
            $touched     = array_merge($touched, array_column($items, 'id'));
            if ($res['status'] < 200 || $res['status'] >= 300) {
                $kind = sr_classify($res);
                $hold = sr_note_failure($res);
                if ($hold && $kind !== 'retry') {
                    return 'hold';
                }
                $bad = $kind === 'bad';
                foreach ($items as $it) {
                    // Cả nhóm bị từ chối: lần sau gửi từng tên miền một để tìm ra tên miền làm hỏng yêu cầu.
                    sr_failed($it, $bit, 'HTTP ' . $res['status'] . ' ' . sr_err_text($res), $bad && count($items) === 1);
                }
                if ($bad && count($items) > 1) {
                    gm_meta_set('sr:single', (string) (time() + 600));
                }
                return $hold ? 'hold' : 'did';
            }
            sr_ok();
            $spend = [];
            foreach ($items as $it) {
                $cols = $got[(string) $it['domain']] ?? [];
                sr_done($it, $bit, $cols, $stamp);
                if ($cols) {
                    $spend[(int) $it['batch_id']] = ($spend[(int) $it['batch_id']] ?? 0) + SR_COST[$bit];
                }
            }
            sr_spend($spend);
            return 'did';
        }
        $items = sr_due(SR_TRAFFIC, 1, $batchId);
        if (!$items) {
            return 'idle';
        }
        $it = $items[0];
        sr_pace();
        [$res, $cols] = sr_fetch_traffic((string) $it['domain']);
        $touched[]    = (int) $it['id'];
        if ($cols === null) {
            $kind = sr_classify($res);
            $hold = sr_note_failure($res);
            if ($hold && $kind !== 'retry') {
                return 'hold';
            }
            sr_failed($it, SR_TRAFFIC, 'HTTP ' . $res['status'] . ' ' . sr_err_text($res), $kind === 'bad');
            return $hold ? 'hold' : 'did';
        }
        sr_ok();
        sr_done($it, SR_TRAFFIC, $cols, 'traffic_at');
        sr_spend([(int) $it['batch_id'] => SR_COST[SR_TRAFFIC]]);
        return 'did';
    } finally {
        sr_unlock($lock);
    }
}

/** Khi một yêu cầu gộp bị API từ chối vì một tên miền lạ, tạm gửi từng tên miền một trong 10 phút. */
function sr_batch_size(): int
{
    return (int) gm_meta('sr:single') > time() ? 1 : SR_BATCH;
}

/** Chạy hàng đợi trong khoảng $seconds giây (cron). Trả về số việc đã làm. */
function sr_run_queue(float $seconds): int
{
    $end = microtime(true) + $seconds;
    $n   = 0;
    $switch = 0;
    while (microtime(true) < $end) {
        $r = sr_step();
        if ($r === 'did') {
            $n++;
            continue;
        }
        // Khóa vừa hết credit / bị từ chối mà còn khóa khác: chạy tiếp ngay bằng khóa kế tiếp
        if ($r === 'hold' && sr_hold() === '' && $switch++ < 5) {
            continue;
        }
        break;
    }
    if ($n) {
        sr_account_refresh(600); // số dư mới cho trang tạo lô (0 credit)
    }
    sr_revive_daily();
    return $n;
}

/* ---------- Đọc lô ---------- */

function sr_batch(int $id): array
{
    $user = require_login();
    $b    = row('SELECT * FROM sr_batches WHERE id = ?', [$id]);
    if (!$b || ((int) $b['user_id'] !== (int) $user['id'] && !$user['is_admin'])) {
        http_response_code(404);
        render('Không tìm thấy lô', '<section class="panel empty"><h2>Không tìm thấy lô này</h2><p><a class="btn" href="' . e(url('/domain-metrics')) . '">Về danh sách lô</a></p></section>', ['nav' => 'domainmetrics']);
        exit;
    }
    return $b;
}

function sr_stats(int $batchId): array
{
    $r = row('SELECT COUNT(*) AS n_total, SUM(CASE WHEN todo > 0 THEN 1 ELSE 0 END) AS n_queue, SUM(CASE WHEN traffic IS NOT NULL THEN 1 ELSE 0 END) AS n_traffic,
            SUM(CASE WHEN refdomains IS NOT NULL THEN 1 ELSE 0 END) AS n_links, SUM(CASE WHEN todo = 0 AND error IS NOT NULL THEN 1 ELSE 0 END) AS n_error,
            SUM(CASE WHEN reused > 0 THEN 1 ELSE 0 END) AS n_reused, MAX(fetched_at) AS last_at FROM sr_items WHERE batch_id = ?', [$batchId]) ?? [];
    $left = 0;
    foreach (rows('SELECT todo, COUNT(*) AS n FROM sr_items WHERE batch_id = ? AND todo > 0 GROUP BY todo', [$batchId]) as $t) {
        $left += sr_cost((int) $t['todo'], (int) $t['n']);
    }
    return ['total' => (int) ($r['n_total'] ?? 0), 'queue' => (int) ($r['n_queue'] ?? 0), 'with_traffic' => (int) ($r['n_traffic'] ?? 0), 'with_links' => (int) ($r['n_links'] ?? 0),
        'error' => (int) ($r['n_error'] ?? 0), 'reused' => (int) ($r['n_reused'] ?? 0), 'last' => $r['last_at'] ?? null, 'left' => $left];
}

/** Các cột xếp được ở trang lô: khóa trên URL => [cột trong sr_items, chiều mặc định khi bấm lần đầu]. */
const SR_SORTS = [
    'name'    => ['domain', 'asc'],
    'rd'      => ['refdomains', 'desc'],
    'bl'      => ['backlinks', 'desc'],
    'da'      => ['da', 'desc'],
    'traffic' => ['traffic', 'desc'],
    'kw'      => ['keywords', 'desc'],
    'vn'      => ['traffic_vn', 'desc'],
    'country' => ['top_country', 'asc'],
];

/** [khóa cột, chiều] hợp lệ từ tham số URL. Khóa rỗng là thứ tự nhập. Thiếu chiều thì lấy chiều mặc định của cột. */
function sr_sort_from(mixed $sort, mixed $dir): array
{
    $sort = is_string($sort) && isset(SR_SORTS[$sort]) ? $sort : '';
    $dir  = in_array($dir, ['asc', 'desc'], true) ? (string) $dir : ($sort !== '' ? SR_SORTS[$sort][1] : 'asc');
    return [$sort, $dir];
}

/**
 * Mệnh đề ORDER BY cho trang lô và tệp xuất. Dòng chưa có số liệu ở cột đang xếp luôn nằm cuối, dù xếp tăng hay giảm.
 * Hai dòng bằng nhau thì giữ thứ tự nhập. Chỉ ghép tên cột lấy từ SR_SORTS, không ghép chữ từ URL.
 */
function sr_order(string $sort, string $dir = ''): string
{
    [$sort, $dir] = sr_sort_from($sort, $dir);
    if ($sort === '') {
        return $dir === 'desc' ? 'sort DESC, id DESC' : 'sort, id';
    }
    $col = SR_SORTS[$sort][0];
    $way = $dir === 'asc' ? 'ASC' : 'DESC';
    if ($sort === 'country') {
        $col = "NULLIF($col, '')"; // tên nước rỗng coi như chưa có
    }
    return "($col IS NULL), $col $way" . ($sort === 'country' ? ', top_traffic DESC' : '') . ', sort, id';
}

function sr_export_rows(array $items): array
{
    $out = [['STT', 'Tên miền', 'Ref domain', 'Backlink', 'Backlink dofollow', 'Điểm uy tín tên miền', 'Traffic tự nhiên / tháng', 'Số từ khóa', 'Giá trị traffic (USD)', 'Traffic từ Việt Nam', 'Nước nhiều traffic nhất', 'Traffic của nước đó', 'Ngày lấy', 'Ghi chú']];
    foreach ($items as $i => $it) {
        $num   = fn(string $c) => $it[$c] !== null ? (int) $it[$c] : '';
        $out[] = [$i + 1, $it['domain'], $num('refdomains'), $num('backlinks'), $num('dofollow'), $num('da'), $num('traffic'), $num('keywords'), $it['price'] !== null ? (float) $it['price'] : '', $num('traffic_vn'),
            (string) ($it['top_country'] ?? ''), $num('top_traffic'), $it['fetched_at'] ? lc_dt((string) $it['fetched_at'], 'd/m/Y') : '', (string) ($it['error'] ?? '')];
    }
    return $out;
}
