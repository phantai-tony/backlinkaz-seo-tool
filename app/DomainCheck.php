<?php
/**
 * Check tên miền hết hạn / còn đăng ký được, chế độ miễn phí. Không dùng API trả phí:
 *   1. RDAP (chuẩn thay WHOIS, JSON): máy chủ RDAP của từng đuôi lấy từ danh sách của IANA (data.iana.org/rdap/dns.json).
 *      .com, .net, .org và hầu hết đuôi quốc tế có RDAP. Không tìm thấy (HTTP 404) = chưa ai đăng ký.
 *   2. WHOIS cổng 43, cho đuôi không có RDAP: máy chủ WHOIS hỏi whois.iana.org, rồi đọc ngày và trạng thái trong chữ trả về.
 *   3. DNS, cho đuôi không có cả hai (.vn, .com.vn…: VNNIC chỉ có cổng tra cứu tay tracuutenmien.gov.vn):
 *      có bản ghi NS = đã có người đăng ký, không có = có thể còn trống (cần xác nhận tay). Không có ngày.
 * Danh sách máy chủ RDAP / WHOIS được lưu ở storage/ (1 ngày / 30 ngày) để không hỏi IANA mỗi lần.
 * Hàng đợi: dc_items.next_check_at <= bây giờ là tới lượt; trang lô tự chạy từng nhóm nhỏ khi mở, bin/cron.php chạy phần còn lại.
 * Giãn nhịp: tối đa 1 truy vấn mỗi DC_GAP_MS cho cùng một máy chủ; bị giới hạn (429) thì thử lại sau, tối đa 4 lần.
 *
 * Chế độ trả phí (API có dữ liệu .vn từ VNNIC, nhiều truy vấn hơn) để sau: thêm một nguồn vào dc_lookup().
 */
declare(strict_types=1);

const DC_MAX_DOMAINS = 10000;  // số tên miền tối đa của một lô (dán tay, quét website, nhập file đều chung giới hạn)
const DC_WEB_CHUNK   = 6;      // số tên miền mỗi lượt khi chạy từ trang lô
const DC_GAP_MS      = 1200;   // khoảng cách tối thiểu giữa 2 truy vấn tới cùng một máy chủ
const DC_SOON_DAYS   = 30;     // còn ít hơn số ngày này thì báo "Sắp hết hạn"

/** Kết luận: nhãn, màu nhãn, giải thích ngắn. */
const DC_VERDICTS = [
    'available'   => ['Có thể đăng ký', 'good', 'Nhà quản lý đuôi không có bản ghi của tên miền này'],
    'ask_reg'     => ['Có thể còn trống, hỏi nhà đăng ký', 'info', 'Nhà quản lý đuôi không có bản ghi, nhưng đuôi này có danh sách tên bị giữ / bán giá cao mà RDAP không cho biết: xem ở nhà đăng ký trước khi tính mua'],
    'premium'     => ['Có thể bị giữ / giá cao cấp', 'warning', 'Chưa ai đăng ký nhưng tên rất ngắn hoặc là từ phổ thông trên đuôi mới: nhà quản lý đuôi thường giữ lại hoặc bán giá cao cấp, hãy xem giá ở nhà đăng ký'],
    'maybe_free'  => ['Có thể còn trống', 'good', 'Không thấy bản ghi DNS; đuôi này không có WHOIS công khai nên cần xác nhận tay'],
    'pending_del' => ['Sắp bị xóa', 'serious', 'Đang chờ xóa (pending delete), thường trả về đăng ký tự do sau khoảng 5 ngày'],
    'redemption'  => ['Hết hạn, chờ chuộc', 'serious', 'Đang trong thời gian chủ cũ chuộc lại (redemption), khoảng 30 ngày rồi mới chờ xóa'],
    'expired'     => ['Đã hết hạn', 'warning', 'Đã qua ngày hết hạn, đang trong thời gian gia hạn của nhà đăng ký'],
    'expiring'    => ['Sắp hết hạn', 'warning', 'Còn dưới 30 ngày'],
    'active'      => ['Còn hạn', 'muted', 'Đã có người đăng ký'],
    'registered'  => ['Đã đăng ký', 'muted', 'Có bản ghi DNS; đuôi này không có WHOIS công khai nên không biết ngày'],
    'invalid'     => ['Không hợp lệ', 'muted', 'Không phải tên miền'],
    'error'       => ['Không kiểm tra được', 'muted', 'Máy chủ tra cứu không trả lời hoặc giới hạn số lần hỏi'],
    'pending'     => ['Đang chờ', 'muted', ''],
];

/** Kết luận đáng chú ý khi tìm tên miền để mua (thứ tự hiện trên trang). */
const DC_BUYABLE = ['available', 'ask_reg', 'premium', 'maybe_free', 'pending_del', 'redemption', 'expired'];

function dc_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS dc_batches (
            id $pk, user_id BIGINT NOT NULL, name VARCHAR(190) NOT NULL, note VARCHAR(300) NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS dc_items (
            id $pk, batch_id BIGINT NOT NULL, sort INT NOT NULL DEFAULT 0, domain VARCHAR(190) NOT NULL, tld VARCHAR(63) NOT NULL DEFAULT '',
            verdict VARCHAR(16) NOT NULL DEFAULT 'pending', source VARCHAR(8) NULL, registrar VARCHAR(190) NULL,
            created_on DATETIME NULL, expires_on DATETIME NULL, updated_on DATETIME NULL, statuses VARCHAR(500) NULL, nameservers VARCHAR(500) NULL,
            note VARCHAR(500) NULL, tries INT NOT NULL DEFAULT 0, checked_at DATETIME NULL, next_check_at DATETIME NULL,
            lock_token VARCHAR(32) NULL, locked_at DATETIME NULL)$tail",
    ];
}

function dc_indexes(): array
{
    return [
        'dc_batches_user' => 'CREATE INDEX dc_batches_user ON dc_batches (user_id, id)',
        'dc_items_key'    => 'CREATE UNIQUE INDEX dc_items_key ON dc_items (batch_id, domain)',
        'dc_items_due'    => 'CREATE INDEX dc_items_due ON dc_items (next_check_at)',
        'dc_items_verdict'=> 'CREATE INDEX dc_items_verdict ON dc_items (batch_id, verdict)',
    ];
}

/* ---------- Tên miền ---------- */

/** Đuôi hai cấp phổ biến (tên miền đăng ký nằm dưới cấp này): abc.com.vn, abc.co.uk… */
const DC_SECOND_LEVEL = ['com.vn', 'net.vn', 'org.vn', 'edu.vn', 'gov.vn', 'int.vn', 'ac.vn', 'biz.vn', 'info.vn', 'name.vn', 'pro.vn', 'health.vn', 'id.vn', 'io.vn',
    'co.uk', 'org.uk', 'me.uk', 'com.au', 'net.au', 'org.au', 'co.nz', 'co.jp', 'co.kr', 'com.cn', 'com.sg', 'com.my', 'co.id', 'co.th', 'com.br', 'com.tw', 'com.hk', 'co.in'];

/**
 * Chuẩn hóa một dòng nhập (tên miền, URL, có www, chữ có dấu) thành tên miền đăng ký: [domain ascii, đuôi] hoặc null.
 * "https://www.Abc.com.vn/trang" -> ["abc.com.vn", "vn"]; đuôi dùng để tìm máy chủ là cấp cuối cùng.
 */
function dc_norm(string $raw): ?array
{
    $s = strtolower(trim($raw, " \t\r\n\"'<>,;"));
    if ($s === '') {
        return null;
    }
    if (str_contains($s, '://')) {
        $s = (string) parse_url($s, PHP_URL_HOST);
    }
    $s = preg_replace('#[/?\#:].*$#', '', $s);
    $s = rtrim(preg_replace('/^www\./', '', $s), '.');
    if (preg_match('/[^\x20-\x7e]/', $s)) {
        if (!function_exists('idn_to_ascii')) {
            return null; // tên miền có dấu cần extension intl
        }
        $s = (string) idn_to_ascii($s, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
    }
    if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/', $s) || strlen($s) > 190) {
        return null;
    }
    $labels = explode('.', $s);
    $n      = count($labels);
    $suffix = dc_suffix_len($labels);
    if ($n <= $suffix) {
        return null; // bản thân là đuôi tên miền (com.tr, org.tr, co.kr…), không đăng ký được
    }
    return [implode('.', array_slice($labels, -($suffix + 1))), $labels[$n - 1]];
}

/** Danh sách đuôi tên miền (Public Suffix List, phần ICANN) trong app/data/psl.php. */
function dc_psl(): array
{
    static $p = null;
    return $p ??= require __DIR__ . '/data/psl.php';
}

/** Số nhãn của phần đuôi theo Public Suffix List ("a.b.com.tr" -> 2, "x.io" -> 1, đuôi lạ -> 1). */
function dc_suffix_len(array $labels): int
{
    $psl  = dc_psl();
    $n    = count($labels);
    $best = 1;
    for ($i = 0; $i < $n; $i++) {
        $cand = implode('.', array_slice($labels, $i));
        $len  = $n - $i;
        if (isset($psl['e'][$cand])) {
            return $len - 1; // ngoại lệ (vd. !www.ck): đuôi ngắn hơn một nhãn
        }
        if (isset($psl['n'][$cand]) && $len > $best) {
            $best = $len;
        }
        if ($i > 0 && isset($psl['w'][$cand]) && $len + 1 > $best) {
            $best = $len + 1; // đuôi dạng *.x
        }
    }
    return $best;
}

/** Tên miền đúng là một đuôi (com.tr, org.tr, in.th…)? */
function dc_is_suffix(string $domain): bool
{
    $labels = explode('.', strtolower($domain));
    return count($labels) <= dc_suffix_len($labels);
}

/** Đuôi không bán giá cao cấp theo nhà quản lý (tên trống thường là giá thường). */
const DC_PLAIN_TLDS   = ['com', 'net', 'org', 'info', 'biz', 'name', 'edu', 'gov', 'mil', 'int'];
/** Đuôi quốc gia hay bán tên ngắn / từ phổ thông giá cao cấp. */
const DC_PREMIUM_CC   = ['io', 'ai', 'co', 'me', 'tv', 'cc', 'gg', 'so', 'sh', 'to', 'fm', 'ly', 'ws', 'la', 'ac', 'vc', 'im', 'gl', 'sx', 'bz'];

/**
 * Tên chưa ai đăng ký nhưng nhiều khả năng bị nhà quản lý đuôi giữ lại hoặc bán giá cao cấp: lý do (chuỗi) hoặc ''.
 * Quy tắc: tên 1–2 ký tự ở mọi đuôi; trên đuôi mới (.xyz, .one, .fun…) và đuôi quốc gia hay bán giá cao (.io, .ai, .co…):
 * tên 3–4 ký tự hoặc là một từ tiếng Anh phổ thông.
 */
function dc_premium_hint(string $domain): string
{
    $labels = explode('.', strtolower($domain));
    $suffix = dc_suffix_len($labels);
    $name   = $labels[count($labels) - $suffix - 1] ?? '';
    $tld    = (string) end($labels);
    if ($name === '') {
        return '';
    }
    if (strlen($name) <= 2) {
        return 'tên chỉ ' . strlen($name) . ' ký tự';
    }
    $plain = $suffix > 1 || in_array($tld, DC_PLAIN_TLDS, true) || (strlen($tld) === 2 && !in_array($tld, DC_PREMIUM_CC, true));
    if ($plain) {
        return '';
    }
    if (strlen($name) <= 4) {
        return 'tên ngắn ' . strlen($name) . ' ký tự trên đuôi .' . $tld;
    }
    return isset(dc_words()[$name]) ? 'từ phổ thông “' . $name . '” trên đuôi .' . $tld : '';
}

/** Đuôi mà RDAP "không tìm thấy" gần như chắc chắn là tên còn trống (nhà quản lý đuôi ít giữ tên). */
const DC_FREE_RELIABLE = ['com', 'net', 'org', 'info', 'biz'];

/** RDAP / WHOIS "không tìm thấy" có đủ tin là đăng ký được không: chỉ với các đuôi phổ thông ở DC_FREE_RELIABLE. */
function dc_free_reliable(string $domain): bool
{
    $labels = explode('.', strtolower($domain));
    return dc_suffix_len($labels) === 1 && in_array((string) end($labels), DC_FREE_RELIABLE, true);
}

function dc_ask_reg_note(string $domain): string
{
    $labels = explode('.', strtolower($domain));
    $suffix = implode('.', array_slice($labels, -dc_suffix_len($labels)));
    return 'Đuôi .' . $suffix . ' có thể bị giữ lại hoặc bán giá cao mà RDAP không cho biết';
}

/** Trang tìm tên miền của nhà đăng ký (xem tên mua được không, giá thường hay giá cao cấp). */
function dc_registrar_url(string $domain): string
{
    return 'https://www.namecheap.com/domains/registration/results/?domain=' . rawurlencode($domain);
}

/** Từ tiếng Anh phổ thông 3–8 chữ (app/data/words.txt). */
function dc_words(): array
{
    static $w = null;
    if ($w === null) {
        $w = [];
        foreach (@file(__DIR__ . '/data/words.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
            if ($l[0] !== '#') {
                $w[$l] = true;
            }
        }
    }
    return $w;
}

/** Tách văn bản dán vào thành danh sách tên miền (bỏ trùng). Trả về [[domain, tld], …], số dòng bỏ. */
function dc_parse(string $text): array
{
    $ok  = [];
    $bad = 0;
    foreach (preg_split('/[\s,;]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $raw) {
        $n = dc_norm($raw);
        if (!$n) {
            $bad++;
            continue;
        }
        $ok[$n[0]] ??= $n;
    }
    return [array_values($ok), $bad];
}

/* ---------- Danh sách máy chủ (IANA), lưu ở storage/ ---------- */

function dc_store(string $name): string
{
    return APP_ROOT . '/storage/' . $name;
}

/** Máy chủ RDAP của một đuôi, hoặc '' khi đuôi không có RDAP. */
function dc_rdap_base(string $tld): string
{
    static $map = null;
    if ($map === null) {
        $file = dc_store('rdap-dns.json');
        $map  = is_file($file) && filemtime($file) > time() - 86400 ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        if (!$map) {
            [$code, $body] = dc_http(cfg('dc_mock_base', '') !== '' ? rtrim((string) cfg('dc_mock_base'), '/') . '/iana/dns.json' : 'https://data.iana.org/rdap/dns.json', 20);
            $j = $code === 200 ? json_decode($body, true) : null;
            foreach ((array) ($j['services'] ?? []) as $svc) {
                $base = '';
                foreach ((array) ($svc[1] ?? []) as $u) {
                    if (is_string($u) && str_starts_with($u, 'https://')) {
                        $base = $u;
                        break;
                    }
                }
                foreach ((array) ($svc[0] ?? []) as $t) {
                    if (is_string($t) && $base !== '') {
                        $map[strtolower($t)] = rtrim($base, '/') . '/';
                    }
                }
            }
            if ($map) {
                @file_put_contents($file, json_encode($map));
            } elseif (is_file($file)) {
                $map = json_decode((string) file_get_contents($file), true) ?: []; // IANA không trả lời: dùng bản cũ
            }
        }
    }
    return (string) ($map[$tld] ?? '');
}

/** Máy chủ WHOIS (cổng 43) của một đuôi theo whois.iana.org, hoặc '' khi không có (như .vn). Lưu 30 ngày. */
function dc_whois_server(string $tld): string
{
    $file = dc_store('whois-servers.json');
    $map  = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $hit  = $map[$tld] ?? null;
    if (is_array($hit) && $hit['t'] > time() - 30 * 86400) {
        return (string) $hit['s'];
    }
    [$ok, $text] = dc_whois_query('whois.iana.org', $tld);
    if (!$ok) {
        return is_array($hit) ? (string) $hit['s'] : '';
    }
    $server = preg_match('/^whois:[ \t]*([a-z0-9.-]+\.[a-z]{2,})[ \t]*$/mi', $text, $m) ? strtolower($m[1]) : ''; // dòng "whois:" rỗng (như .vn) = không có
    $map[$tld] = ['s' => $server, 't' => time()];
    @file_put_contents($file, json_encode($map));
    return $server;
}

/* ---------- Mạng ---------- */

/** Giãn nhịp theo máy chủ: chờ tới khi đã qua DC_GAP_MS kể từ lần hỏi trước tới máy chủ đó (trong cùng tiến trình). */
function dc_pace(string $host): void
{
    static $last = [];
    $wait = (int) (($last[$host] ?? 0) + (int) cfg('dc_gap_ms', DC_GAP_MS) * 1000 - (int) (microtime(true) * 1e6));
    if ($wait > 0) {
        usleep(min($wait, 3_000_000));
    }
    $last[$host] = (int) (microtime(true) * 1e6);
}

/** GET qua HTTPS, đi theo chuyển hướng (RDAP thường chuyển sang máy chủ của nhà đăng ký). Trả về [mã HTTP, nội dung]. */
function dc_http(string $url, int $timeout = 12): array
{
    dc_pace((string) parse_url($url, PHP_URL_HOST));
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => ['Accept: application/rdap+json, application/json'], CURLOPT_USERAGENT => 'BacklinkAZ-SEO-Tool/' . APP_VERSION,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | (cfg('dc_mock_base', '') !== '' ? CURLPROTO_HTTP : 0),
    ]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

/** Một truy vấn WHOIS cổng 43. Trả về [ok, chữ trả về]. */
function dc_whois_query(string $server, string $query): array
{
    $mock = (string) cfg('dc_whois_mock', ''); // chỉ dùng khi kiểm thử: "127.0.0.1:4343"
    dc_pace($server);
    [$host, $port] = $mock !== '' ? explode(':', $mock) : [$server, 43];
    $fp = @fsockopen($host, (int) $port, $errno, $errstr, 8);
    if (!$fp) {
        return [false, ''];
    }
    stream_set_timeout($fp, 10);
    fwrite($fp, ($mock !== '' ? $server . ' ' : '') . ($server === 'whois.verisign-grs.com' ? 'domain ' : '') . $query . "\r\n");
    $out = '';
    while (!feof($fp) && strlen($out) < 200_000) {
        $chunk = fread($fp, 8192);
        if ($chunk === false || ($chunk === '' && stream_get_meta_data($fp)['timed_out'])) {
            break;
        }
        $out .= $chunk;
    }
    fclose($fp);
    if (!mb_check_encoding($out, 'UTF-8')) {
        $out = (string) mb_convert_encoding($out, 'UTF-8', 'ISO-8859-1');
    }
    return [$out !== '', $out];
}

/* ---------- Tra cứu một tên miền ---------- */

/** Ngày từ chuỗi bất kỳ -> 'Y-m-d H:i:s' UTC, hoặc null. */
function dc_date(?string $s): ?string
{
    $s = trim((string) $s);
    if ($s === '' || str_starts_with($s, '0000')) {
        return null;
    }
    $s = preg_replace('/^(\d{4})\.(\d{2})\.(\d{2})/', '$1-$2-$3', $s); // 2026.12.09
    $s = preg_replace('#^(\d{2})[./-](\d{2})[./-](\d{4})#', '$3-$2-$1', $s); // 09.12.2026 / 09/12/2026 (ngày trước)
    $t = strtotime($s . (preg_match('/(Z|[+-]\d{2}:?\d{2}|UTC|GMT)\s*$/i', $s) ? '' : ' UTC'));
    return $t ? gmdate('Y-m-d H:i:s', $t) : null;
}

/** Kết quả rỗng của một lần tra cứu. */
function dc_blank(string $source): array
{
    return ['found' => null, 'source' => $source, 'registrar' => null, 'created' => null, 'expires' => null, 'updated' => null, 'statuses' => [], 'ns' => [], 'note' => '', 'retry' => false];
}

/** RDAP: null khi đuôi không có RDAP; kết quả có 'retry' = true khi máy chủ bận / lỗi. */
function dc_rdap(string $domain, string $tld): ?array
{
    $base = dc_rdap_base($tld);
    if ($base === '') {
        return null;
    }
    $r = dc_blank('rdap');
    if (cfg('dc_mock_base', '') !== '') {
        $base = rtrim((string) cfg('dc_mock_base'), '/') . '/rdap/';
    }
    [$code, $body] = dc_http($base . 'domain/' . rawurlencode($domain));
    if ($code === 404) {
        $r['found'] = false;
        return $r;
    }
    $j = json_decode($body, true);
    if ($code !== 200 || !is_array($j)) {
        $r['retry'] = true;
        $r['note']  = $code === 429 ? 'Máy chủ RDAP giới hạn số lần hỏi (HTTP 429)' : ($code ? 'Máy chủ RDAP trả HTTP ' . $code : 'Không kết nối được máy chủ RDAP');
        return $r;
    }
    $r['found'] = true;
    foreach ((array) ($j['events'] ?? []) as $ev) {
        $a = strtolower((string) ($ev['eventAction'] ?? ''));
        $d = dc_date($ev['eventDate'] ?? null);
        if ($a === 'registration') {
            $r['created'] = $d;
        } elseif ($a === 'expiration') {
            $r['expires'] = $d;
        } elseif ($a === 'last changed') {
            $r['updated'] = $d;
        }
    }
    $r['statuses'] = array_values(array_filter(array_map(fn($s) => strtolower(trim((string) $s)), (array) ($j['status'] ?? []))));
    foreach ((array) ($j['entities'] ?? []) as $en) {
        if (in_array('registrar', (array) ($en['roles'] ?? []), true)) {
            foreach ((array) ($en['vcardArray'][1] ?? []) as $v) {
                if (($v[0] ?? '') === 'fn' && is_string($v[3] ?? null)) {
                    $r['registrar'] = $v[3];
                }
            }
        }
    }
    foreach ((array) ($j['nameservers'] ?? []) as $ns) {
        if (!empty($ns['ldhName'])) {
            $r['ns'][] = strtolower((string) $ns['ldhName']);
        }
    }
    return $r;
}

/** Chữ WHOIS cho biết không có bản ghi. */
const DC_WHOIS_FREE = ['/^no match/mi', '/^not found/mi', '/no data found/i', '/^status:\s*(free|available)/mi', '/domain not found/i', '/no entries found/i',
    '/is available for/i', '/^%+ no entries/mi', '/object does not exist/i', '/no matching record/i', '/the queried object does not exist/i', '/^available$/mi', '/not registered/i'];

/** WHOIS cổng 43: null khi đuôi không có máy chủ WHOIS. */
function dc_whois(string $domain, string $tld): ?array
{
    $server = dc_whois_server($tld);
    if ($server === '') {
        return null;
    }
    $r           = dc_blank('whois');
    [$ok, $text] = dc_whois_query($server, $domain);
    if (!$ok) {
        $r['retry'] = true;
        $r['note']  = 'Máy chủ WHOIS ' . $server . ' không trả lời';
        return $r;
    }
    foreach (DC_WHOIS_FREE as $re) {
        if (preg_match($re, $text)) {
            $r['found'] = false;
            return $r;
        }
    }
    // Chỉ coi là bị giới hạn khi máy chủ không trả bản ghi nào: phần điều khoản ở cuối bản ghi thật
    // (ví dụ của .io, .org) cũng có chữ "rate limit", "quota"… nên không được dựa vào đó.
    $hasData = preg_match('/^[ \t]*(domain name|domain|registry domain id|creation date|registrar|name server|nserver)[ \t]*:/mi', $text);
    if (!$hasData && preg_match('/^.*(limit exceeded|too many|quota|try again later|rate limit|exceeded).*$/mi', $text, $lm)) {
        $r['retry'] = true;
        $r['note']  = 'Máy chủ WHOIS ' . $server . ' giới hạn số lần hỏi (trả lời: “' . short(trim($lm[0]), 90) . '”)';
        return $r;
    }
    if (!$hasData) {
        $r['retry'] = true;
        $r['note']  = 'Máy chủ WHOIS ' . $server . ' trả lời không có bản ghi: “' . short(trim((string) strtok(trim($text), "\n")), 90) . '”';
        return $r;
    }
    $r['found'] = true;
    $pick       = function (array $labels) use ($text): ?string {
        foreach ($labels as $l) {
            if (preg_match('/^[ \t]*' . $l . '[ \t]*[:.]+[ \t]*(\S.*?)[ \t]*$/mi', $text, $m)) {
                return trim($m[1]);
            }
        }
        return null;
    };
    $r['created']   = dc_date($pick(['Creation Date', 'Created On', 'Created', 'Registered on', 'Registration Time', 'Domain Registration Date', 'registered', 'created']));
    $r['expires']   = dc_date($pick(['Registry Expiry Date', 'Registrar Registration Expiration Date', 'Expiration Date', 'Expiry Date', 'Expires On', 'Expiration Time', 'paid-till', 'Expiry date', 'expires', 'expire']));
    $r['updated']   = dc_date($pick(['Updated Date', 'Last Updated On', 'Last Modified', 'last-update', 'changed', 'Updated']));
    $r['registrar'] = $pick(['Registrar', 'Sponsoring Registrar', 'registrar', 'Registrar Name']);
    if (preg_match_all('/^[ \t]*(?:Domain )?Status:[ \t]*([A-Za-z]+)/mi', $text, $m)) {
        $r['statuses'] = array_values(array_unique(array_map(fn($s) => strtolower(preg_replace('/(?<!^)([A-Z])/', ' $1', $s)), $m[1])));
    }
    if (preg_match_all('/^[ \t]*(?:Name Server|nserver|Nameservers?)[ \t]*:[ \t]*([a-z0-9.-]+\.[a-z]{2,})/mi', $text, $m)) {
        $r['ns'] = array_values(array_unique(array_map('strtolower', $m[1])));
    }
    if (!$r['expires'] && !$r['created']) {
        $r['note'] = 'Máy chủ WHOIS ' . $server . ' không công bố ngày';
    }
    return $r;
}

/** DNS: đuôi không có RDAP lẫn WHOIS công khai (như .vn). Có NS = đã đăng ký. */
function dc_dns(string $domain): array
{
    $r    = dc_blank('dns');
    $mock = cfg('dc_dns_mock', null); // chỉ dùng khi kiểm thử: mảng domain => [ns…]
    $ns   = is_array($mock) ? ($mock[$domain] ?? []) : array_column(@dns_get_record($domain, DNS_NS) ?: [], 'target');
    if ($ns) {
        $r['found'] = true;
        $r['ns']    = array_map('strtolower', $ns);
    } else {
        $soa        = is_array($mock) ? [] : (@dns_get_record($domain, DNS_SOA) ?: []);
        $r['found'] = $soa ? true : false;
    }
    return $r;
}

/** Tra một tên miền theo thứ tự RDAP → WHOIS → DNS. */
function dc_lookup(string $domain, string $tld): array
{
    $r = dc_rdap($domain, $tld) ?? dc_whois($domain, $tld) ?? dc_dns($domain);
    if ($r['retry']) {
        // Máy chủ chính bận hoặc giới hạn: hỏi DNS để ít nhất biết đã có người đăng ký hay chưa
        $r['dns'] = dc_dns($domain);
    }
    return $r;
}

/** Kết luận từ kết quả tra cứu. */
function dc_verdict(array $r): string
{
    if ($r['retry']) {
        return 'error';
    }
    if ($r['found'] === false) {
        return $r['source'] === 'dns' ? 'maybe_free' : 'available';
    }
    $st = ' ' . implode(' | ', $r['statuses']) . ' ';
    if (str_contains($st, 'pending delete') || str_contains($st, 'pendingdelete')) {
        return 'pending_del';
    }
    if (str_contains($st, 'redemption')) {
        return 'redemption';
    }
    if ($r['source'] === 'dns' || !$r['expires']) {
        return $r['source'] === 'dns' ? 'registered' : 'active';
    }
    if (strtotime($r['expires'] . ' UTC') < time()) {
        return 'expired';
    }
    return dc_days_left($r['expires']) <= DC_SOON_DAYS ? 'expiring' : 'active';
}

/* ---------- Hàng đợi ---------- */

/** Nhận tối đa $limit tên miền tới lượt (khóa để trang web và cron không check trùng). */
function dc_claim(int $limit, ?int $batchId = null): array
{
    $token = bin2hex(random_bytes(8));
    $stale = gmdate('Y-m-d H:i:s', time() - 300);
    $w     = 'next_check_at IS NOT NULL AND next_check_at <= ? AND (locked_at IS NULL OR locked_at < ?)';
    $p     = [now(), $stale];
    if ($batchId) {
        $w  .= ' AND batch_id = ?';
        $p[] = $batchId;
    }
    $ids = array_column(rows("SELECT id FROM dc_items WHERE $w ORDER BY next_check_at, id LIMIT " . max(1, $limit), $p), 'id');
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_map('intval', $ids));
    q("UPDATE dc_items SET lock_token = ?, locked_at = ? WHERE id IN ($in) AND (locked_at IS NULL OR locked_at < ?)", [$token, now(), $stale]);
    return rows('SELECT * FROM dc_items WHERE lock_token = ? ORDER BY id', [$token]);
}

/**
 * Tra một tên miền và kết luận (kèm các bước hỏi thêm khi "không tìm thấy": DNS, tên bị giữ / giá cao cấp, đuôi cần hỏi nhà đăng ký).
 * Trả về kết quả của dc_lookup() có thêm khóa 'verdict'. Dùng chung cho lô Check tên miền và Domain theo dõi.
 */
function dc_check(string $domain, string $tld): array
{
    try {
        $r = dc_lookup($domain, $tld);
    } catch (Throwable $e) {
        $r          = dc_blank('');
        $r['retry'] = true;
        $r['note']  = 'Lỗi khi tra cứu: ' . short($e->getMessage(), 120);
    }
    $v = dc_verdict($r);
    if ($v === 'available') {
        // Hỏi thêm DNS: còn máy chủ tên miền thì không thể là tên trống
        $dns = dc_dns($domain);
        if ($dns['found']) {
            $v         = 'registered';
            $r['ns']   = $dns['ns'];
            $r['note'] = 'Nhà quản lý đuôi không trả về bản ghi nhưng DNS vẫn có máy chủ tên miền: nhiều khả năng đã có người dùng, cần xác nhận tay';
        } elseif (($why = dc_premium_hint($domain)) !== '') {
            $v         = 'premium';
            $r['note'] = 'Chưa ai đăng ký nhưng ' . $why . ': thường bị giữ lại hoặc bán giá cao cấp, xem giá ở nhà đăng ký';
        } elseif (!dc_free_reliable($domain)) {
            $v         = 'ask_reg';
            $r['note'] = dc_ask_reg_note($domain);
        }
    }
    $r['verdict'] = $v;
    return $r;
}

/** Check các tên miền đã nhận, dừng sau khoảng $seconds giây (phần chưa làm trả về hàng đợi). Trả về số tên miền đã ghi kết quả. */
function dc_run(array $items, int $seconds = 20): int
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
            // Giữ kết quả cũ nếu đã có; thử lại sau 2, 5, 15 phút, rồi thôi
            $next = $tries < 4 ? gmdate('Y-m-d H:i:s', time() + [1 => 120, 2 => 300, 3 => 900][$tries]) : null;
            $dns  = $r['dns'] ?? null;
            if (!$next && $dns && !$it['checked_at']) {
                // Hết lượt thử: ghi kết luận theo DNS (không có ngày) thay vì để "Không kiểm tra được"
                q('UPDATE dc_items SET verdict = ?, source = ?, nameservers = ?, note = ?, tries = ?, checked_at = ?, next_check_at = NULL, lock_token = NULL, locked_at = NULL WHERE id = ?', [
                    dc_verdict($dns), 'dns', $dns['ns'] ? short(implode(', ', array_slice($dns['ns'], 0, 6)), 480) : null,
                    short($r['note'] . '. Đã thử ' . $tries . ' lần, kết luận theo DNS nên không có ngày; bấm "tra tay" để xem ngày', 480), $tries, now(), $it['id'],
                ]);
                $done++;
                continue;
            }
            if ($dns) {
                $r['note'] .= $dns['found'] ? '. Theo DNS: đã có người đăng ký' : '. Theo DNS: chưa thấy ai dùng tên này';
            }
            q('UPDATE dc_items SET verdict = ?, note = ?, tries = ?, next_check_at = ?, lock_token = NULL, locked_at = NULL WHERE id = ?', [
                $it['checked_at'] ? $it['verdict'] : 'error', short($r['note'] . ($next ? '. Tự thử lại sau' : ''), 480), $tries, $next, $it['id'],
            ]);
        } else {
            q('UPDATE dc_items SET verdict = ?, source = ?, registrar = ?, created_on = ?, expires_on = ?, updated_on = ?, statuses = ?, nameservers = ?, note = ?, tries = 0, checked_at = ?, next_check_at = NULL, lock_token = NULL, locked_at = NULL WHERE id = ?', [
                $v, $r['source'], $r['registrar'] ? short($r['registrar'], 180) : null, $r['created'], $r['expires'], $r['updated'],
                $r['statuses'] ? short(implode(', ', $r['statuses']), 480) : null, $r['ns'] ? short(implode(', ', array_slice($r['ns'], 0, 6)), 480) : null,
                $r['note'] !== '' ? short($r['note'], 480) : null, now(), $it['id'],
            ]);
        }
        $done++;
    }
    if ($done && function_exists('dh_wb_queue_buyable')) {
        dh_wb_queue_buyable(array_map(fn($x) => (int) $x['id'], array_slice($items, 0, $done)));
    }
    $left = array_slice($items, $done);
    if ($left) {
        q('UPDATE dc_items SET lock_token = NULL, locked_at = NULL WHERE id IN (' . implode(',', array_map(fn($x) => (int) $x['id'], $left)) . ')');
    }
    return $done;
}

/** Cron: chạy hàng đợi trong khoảng $seconds giây. */
function dc_run_queue(int $seconds = 15): int
{
    $end = microtime(true) + $seconds;
    $n   = 0;
    while (microtime(true) < $end && ($items = dc_claim(10))) {
        $n += dc_run($items, (int) max(1, $end - microtime(true)));
    }
    return $n;
}

/* ---------- Lô ---------- */

function dc_batch(int $id): array
{
    $u = require_login();
    $b = row('SELECT * FROM dc_batches WHERE id = ? AND user_id = ?', [$id, $u['id']]);
    if (!$b) {
        http_response_code(404);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && function_exists('render')) {
            render('Không tìm thấy lô', '<section class="panel empty"><h2>Không tìm thấy lô này trong tài khoản của bạn</h2><p>Lô có thể đã bị xóa, hoặc thuộc tài khoản khác. Mỗi tài khoản chỉ xem được lô của mình.</p><p><a class="btn quiet" href="' . e(url('/domain-check')) . '">Về danh sách lô tên miền</a></p></section>');
            exit;
        }
        exit('Không tìm thấy lô này trong tài khoản của bạn.');
    }
    return $b;
}

/** Thêm tên miền vào lô (bỏ tên đã có). Trả về số tên mới. */
function dc_add(int $batchId, array $parsed): int
{
    $have = array_flip(array_column(rows('SELECT domain FROM dc_items WHERE batch_id = ?', [$batchId]), 'domain'));
    $sort = (int) val('SELECT COALESCE(MAX(sort), 0) FROM dc_items WHERE batch_id = ?', [$batchId]);
    $room = DC_MAX_DOMAINS - count($have);
    $n    = 0;
    foreach ($parsed as [$domain, $tld]) {
        if (isset($have[$domain]) || $n >= $room) {
            continue;
        }
        q('INSERT INTO dc_items (batch_id, sort, domain, tld, verdict, next_check_at) VALUES (?,?,?,?,?,?)', [$batchId, ++$sort, $domain, $tld, 'pending', now()]);
        $have[$domain] = 1;
        $n++;
    }
    return $n;
}

function dc_stats(int $batchId): array
{
    $s = array_fill_keys(array_keys(DC_VERDICTS), 0);
    foreach (rows('SELECT verdict, COUNT(*) n FROM dc_items WHERE batch_id = ? GROUP BY verdict', [$batchId]) as $r) {
        $s[$r['verdict']] = (int) $r['n'];
    }
    $s['total'] = array_sum($s);
    $s['queue'] = (int) val('SELECT COUNT(*) FROM dc_items WHERE batch_id = ? AND next_check_at IS NOT NULL AND next_check_at <= ?', [$batchId, now()]);
    $s['buy']   = array_sum(array_map(fn($k) => $s[$k], DC_BUYABLE));
    $s['last']  = (string) val('SELECT MAX(checked_at) FROM dc_items WHERE batch_id = ?', [$batchId]);
    $s['spam']  = (int) val('SELECT COUNT(*) FROM dc_items WHERE batch_id = ? AND wb_flag IS NOT NULL', [$batchId]);
    $s['wbq']   = (int) val("SELECT COUNT(*) FROM dc_items WHERE batch_id = ? AND wb_state IN ('wait','run')", [$batchId]);
    $s['wbdone']= (int) val("SELECT COUNT(*) FROM dc_items WHERE batch_id = ? AND wb_state = 'done'", [$batchId]);
    return $s;
}

/** Số ngày từ hôm nay tới ngày hết hạn (âm = đã qua). */
/** Số ngày còn lại theo lịch Việt Nam: ngày hết hạn (giờ VN) trừ hôm nay (giờ VN), khớp với ngày hiện trên bảng. */
function dc_days_left(?string $expires): ?int
{
    $t = $expires ? strtotime($expires . ' UTC') : false;
    if (!$t) {
        return null;
    }
    $day = fn(int $ts) => intdiv($ts + 7 * 3600, 86400);
    return $day($t) - $day(time());
}

/** Trạng thái đáng chú ý để hiện trên bảng: bỏ các khóa thông thường (client/server ... prohibited, active, ok). */
function dc_notable_statuses(?string $statuses): string
{
    $keep = array_filter(array_map('trim', explode(',', (string) $statuses)), fn($x) => $x !== '' && !preg_match('/prohibited$|^(active|ok)$/', $x));
    return implode(', ', $keep);
}

/** Trang tra tay: ICANN Lookup cho đuôi quốc tế, cổng VNNIC cho .vn. */
function dc_manual_url(string $domain, string $tld): string
{
    return $tld === 'vn' ? 'https://tracuutenmien.gov.vn/' : 'https://lookup.icann.org/en/lookup?name=' . rawurlencode($domain);
}

/** Bảng xuất file: một dòng tiêu đề + mỗi tên miền một dòng. */
function dc_export_rows(array $items): array
{
    $out = [['STT', 'Tên miền', 'Kết quả', 'Ngày đăng ký', 'Ngày hết hạn', 'Còn (ngày)', 'Nhà đăng ký', 'Trạng thái', 'Name server', 'Nguồn', 'Ngày kiểm tra', 'Ghi chú',
        'Số link', 'Trang thấy link', 'Wayback từ', 'Wayback đến', 'Số năm có bản lưu', 'Tiêu đề cũ', 'Dấu hiệu spam', 'RD chất lượng ước tính (Common Crawl)', 'Điểm CC', 'DR Ahrefs', 'RD Ahrefs', 'Backlink Ahrefs']];
    foreach (array_values($items) as $i => $it) {
        $left  = dc_days_left($it['expires_on']);
        $out[] = [$i + 1, $it['domain'], DC_VERDICTS[$it['verdict']][0] ?? $it['verdict'], lc_dt($it['created_on'], 'd/m/Y'), lc_dt($it['expires_on'], 'd/m/Y'),
            $left === null ? '' : $left, (string) $it['registrar'], (string) $it['statuses'], (string) $it['nameservers'], strtoupper((string) $it['source']), lc_dt($it['checked_at']), (string) $it['note'],
            (int) ($it['refs'] ?? 0) ?: '', (string) ($it['ref_url'] ?? ''), dh_ymd($it['wb_first'] ?? null), dh_ymd($it['wb_last'] ?? null),
            ($it['wb_state'] ?? '') === 'done' ? (int) $it['wb_years'] : '', (string) ($it['wb_title'] ?? ''), (string) ($it['wb_flag'] ?? ''),
            ($it['cc_rel'] ?? null) !== null ? (int) $it['cc_rd'] : '', ($it['cc_score'] ?? null) !== null ? (int) $it['cc_score'] : '',
            ($it['ah_dr'] ?? null) !== null ? (float) $it['ah_dr'] : '', ($it['ah_rd'] ?? null) !== null ? (int) $it['ah_rd'] : '', ($it['ah_bl'] ?? null) !== null ? (int) $it['ah_bl'] : ''];
    }
    return $out;
}

/** Ngày Wayback (Y-m-d) -> d/m/Y. */
function dh_ymd(?string $d): string
{
    return $d && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m) ? $m[3] . '/' . $m[2] . '/' . $m[1] : '';
}

/**
 * Sửa một lần sau khi cập nhật v0.11.0: tên đúng là đuôi (com.tr, org.tr…) -> Không hợp lệ;
 * tên "Có thể đăng ký" được check lại để hỏi thêm DNS và đoán tên bị giữ / giá cao cấp.
 */
function dc_fix_once(): int
{
    if (setting('dc_fix_011') === '1') {
        return 0;
    }
    $n = 0;
    foreach (rows("SELECT id, domain FROM dc_items WHERE verdict <> 'invalid'") as $it) {
        if (dc_is_suffix((string) $it['domain'])) {
            q("UPDATE dc_items SET verdict = 'invalid', note = ?, next_check_at = NULL WHERE id = ?", ['Đây là đuôi tên miền (như .' . $it['domain'] . '), không phải tên miền đăng ký được', $it['id']]);
            $n++;
        }
    }
    q("UPDATE dc_items SET next_check_at = ? WHERE verdict = 'available'", [now()]);
    setting_save('dc_fix_011', '1');
    return $n;
}

/** Sửa một lần sau khi cập nhật v0.13.2: tên "Có thể đăng ký" ở đuôi ngoài .com/.net/.org/.info/.biz -> "Có thể còn trống, hỏi nhà đăng ký". */
function dc_fix_0132(): int
{
    if (setting('dc_fix_0132') === '1') {
        return 0;
    }
    $n = 0;
    foreach (rows("SELECT id, domain FROM dc_items WHERE verdict = 'available'") as $it) {
        if (!dc_free_reliable((string) $it['domain'])) {
            q("UPDATE dc_items SET verdict = 'ask_reg', note = ? WHERE id = ?", [dc_ask_reg_note((string) $it['domain']), $it['id']]);
            $n++;
        }
    }
    setting_save('dc_fix_0132', '1');
    return $n;
}

/* ---------- Chỉ số Ahrefs nhập từ file Batch Analysis ---------- */

function ah_columns(): array
{
    return [
        'ALTER TABLE dc_items ADD COLUMN ah_dr DOUBLE NULL',
        'ALTER TABLE dc_items ADD COLUMN ah_rd INT NULL',
        'ALTER TABLE dc_items ADD COLUMN ah_bl BIGINT NULL',
        'ALTER TABLE dc_items ADD COLUMN ah_at DATETIME NULL',
    ];
}

/** Đọc bảng (dòng x cột) từ file .xlsx (sheet đầu tiên) hoặc CSV / TSV (UTF-8, UTF-16 như file Ahrefs). */
function ah_read_table(string $path, string $name): array
{
    $raw = (string) file_get_contents($path);
    if (str_starts_with($raw, "PK\x03\x04")) {
        return ah_read_xlsx($path);
    }
    $text  = dh_utf8($raw);
    $first = strtok($text, "\n") ?: '';
    $delim = "\t";
    $best  = -1;
    foreach (["\t", ',', ';', '|'] as $d) {
        if (substr_count($first, $d) > $best) {
            $best  = substr_count($first, $d);
            $delim = $d;
        }
    }
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $text);
    rewind($fh);
    $out = [];
    while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
        $out[] = $r;
    }
    return $out;
}

/** Sheet đầu tiên của file .xlsx thành mảng dòng (chỉ đọc giá trị, không cần thư viện ngoài). */
function ah_read_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Máy chủ thiếu ZipArchive nên chưa đọc được file .xlsx; hãy xuất CSV từ Ahrefs.');
    }
    $z = new ZipArchive();
    if ($z->open($path) !== true) {
        throw new RuntimeException('File .xlsx bị hỏng.');
    }
    $strings = [];
    if (($ss = $z->getFromName('xl/sharedStrings.xml')) !== false) {
        $d = new DOMDocument();
        @$d->loadXML($ss, LIBXML_NONET | LIBXML_COMPACT);
        foreach ($d->getElementsByTagName('si') as $si) {
            $strings[] = $si->textContent;
        }
    }
    // Sheet đầu tiên theo workbook.xml -> workbook.xml.rels
    $sheet = 'xl/worksheets/sheet1.xml';
    $wb    = $z->getFromName('xl/workbook.xml');
    $rels  = $z->getFromName('xl/_rels/workbook.xml.rels');
    if ($wb !== false && $rels !== false && preg_match('/<sheet\b[^>]*\br:id="([^"]+)"/', $wb, $m) && preg_match('/<Relationship\b[^>]*Id="' . preg_quote($m[1], '/') . '"[^>]*Target="([^"]+)"/', $rels, $t)) {
        $sheet = str_starts_with($t[1], '/') ? ltrim($t[1], '/') : 'xl/' . $t[1];
    }
    $xml = $z->getFromName($sheet);
    $z->close();
    if ($xml === false) {
        throw new RuntimeException('Không thấy sheet dữ liệu trong file .xlsx.');
    }
    $d = new DOMDocument();
    @$d->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
    $out = [];
    foreach ($d->getElementsByTagName('row') as $row) {
        $r = [];
        foreach ($row->getElementsByTagName('c') as $c) {
            $ref = $c->getAttribute('r');
            $col = 0;
            for ($i = 0; $i < strlen($ref) && ctype_alpha($ref[$i]); $i++) {
                $col = $col * 26 + (ord(strtoupper($ref[$i])) - 64);
            }
            $col = max(0, $col - 1);
            $t   = $c->getAttribute('t');
            $v   = $c->getElementsByTagName('v')->item(0)?->textContent;
            $val = match ($t) {
                's'       => $strings[(int) $v] ?? '',
                'inlineStr' => $c->textContent,
                default   => $v ?? '',
            };
            $r[$col] = $val;
        }
        if ($r) {
            $max = max(array_keys($r));
            $out[] = array_replace(array_fill(0, $max + 1, ''), $r);
        }
    }
    return $out;
}

/**
 * Gắn chỉ số Ahrefs (DR, ref domain, backlink) từ file Batch Analysis vào các tên trong một lô.
 * Trả về ['rows' => số dòng dữ liệu, 'matched' => số tên khớp, 'missing' => [tên trong file không có trong lô…]].
 */
function ah_import(int $batchId, array $table): array
{
    $head = array_map(fn($h) => strtolower(trim((string) $h, " \t\"'\xEF\xBB\xBF")), $table[0] ?? []);
    $find = function (array $want, array $avoid = []) use ($head): ?int {
        foreach ($want as $w) {
            foreach ($head as $i => $h) {
                if (str_starts_with($h, $w) && !array_filter($avoid, fn($a) => str_contains($h, $a))) {
                    return $i;
                }
            }
        }
        return null;
    };
    $cT  = $find(['target', 'domain', 'url'], ['rating']);
    $cDr = $find(['domain rating', 'dr']);
    $cRd = $find(['ref. domains / all', 'ref. domains', 'referring domains', 'ref domains'], ['dofollow', 'followed']) ?? $find(['ref. domains', 'referring domains']);
    $cBl = $find(['backlinks / all', 'backlinks'], ['dofollow', 'followed']) ?? $find(['backlinks']);
    if ($cT === null || ($cDr === null && $cRd === null)) {
        throw new RuntimeException('File cần có cột "Target" và ít nhất một cột "Domain Rating" hoặc "Ref. domains" (file Batch Analysis của Ahrefs).');
    }
    $num     = fn($v) => ($v === null || trim((string) $v) === '' || !is_numeric(str_replace([',', ' '], '', (string) $v))) ? null : (float) str_replace([',', ' '], '', (string) $v);
    $matched = 0;
    $missing = [];
    $rows    = 0;
    db()->beginTransaction();
    foreach (array_slice($table, 1) as $r) {
        $t = trim((string) ($r[$cT] ?? ''));
        if ($t === '') {
            continue;
        }
        $rows++;
        $d  = dc_norm($t);
        $id = $d ? val('SELECT id FROM dc_items WHERE batch_id = ? AND domain = ?', [$batchId, $d[0]]) : null;
        if (!$id) {
            $missing[] = $t;
            continue;
        }
        $dr = $cDr !== null ? $num($r[$cDr] ?? null) : null;
        $rd = $cRd !== null ? $num($r[$cRd] ?? null) : null;
        $bl = $cBl !== null ? $num($r[$cBl] ?? null) : null;
        q('UPDATE dc_items SET ah_dr = ?, ah_rd = ?, ah_bl = ?, ah_at = ? WHERE id = ?', [$dr, $rd === null ? null : (int) $rd, $bl === null ? null : (int) $bl, now(), $id]);
        $matched++;
    }
    db()->commit();
    return ['rows' => $rows, 'matched' => $matched, 'missing' => $missing];
}
