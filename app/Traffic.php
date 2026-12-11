<?php
/**
 * Ước tính traffic toàn cầu của bất kỳ website nào từ dữ liệu mở, miễn phí:
 *   - Chrome UX Report (CrUX) top 1 triệu origin toàn cầu mỗi tháng (lượt truy cập thật của người dùng Chrome), bản CSV công khai
 *     github.com/zakird/crux-top-lists (lấy từ BigQuery của Google, cập nhật hằng tháng). Chỉ có bậc: top 1K, 5K, 10K, 50K… 1M.
 *   - Tranco top 1 triệu (tranco-list.eu): thứ hạng tổng hợp nhiều nguồn, có số thứ hạng cụ thể.
 *   - Cloudflare Radar (tùy chọn, cần API token miễn phí): bậc theo DNS 1.1.1.1 và các nước truy cập nhiều.
 * Dữ liệu tải về storage/traffic/ (mỗi tháng một file nhị phân, bản ghi 12 byte: 8 byte md5 tên miền + thứ hạng big-endian,
 * xếp theo khóa, tìm kiếm nhị phân). Không ước tính số lượt truy cập: chỉ có bậc / thứ hạng thật.
 */
declare(strict_types=1);

const TR_REC        = 12;
const TR_MAX_LOOKUP = 10000;
const TR_FIRST      = '202102'; // tháng đầu tiên CrUX có bậc độ phổ biến

function tr_schema(string $pk, string $tail): array
{
    $big = str_contains($tail, 'InnoDB') ? 'MEDIUMTEXT' : 'TEXT';
    return [
        "CREATE TABLE IF NOT EXISTS tr_lookups (
            id $pk, user_id BIGINT NOT NULL, name VARCHAR(150) NOT NULL, n INT NOT NULL DEFAULT 0, bad INT NOT NULL DEFAULT 0, ranked INT NOT NULL DEFAULT 0,
            month VARCHAR(6) NOT NULL DEFAULT '', list_hash CHAR(32) NOT NULL, domains $big NOT NULL, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS tr_cf (domain VARCHAR(190) NOT NULL PRIMARY KEY, data TEXT NOT NULL, fetched_at DATETIME NOT NULL)$tail",
    ];
}

function tr_indexes(): array
{
    return ['tr_lookups_user' => 'CREATE INDEX tr_lookups_user ON tr_lookups (user_id, id)'];
}

/* ---------- Thư mục, trạng thái ---------- */

function tr_dir(string $sub = ''): string
{
    return APP_ROOT . '/storage/traffic' . ($sub !== '' ? '/' . $sub : '');
}

function tr_state(): array
{
    $f = tr_dir('state.json');
    $s = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return (is_array($s) ? $s : []) + ['want' => '', 'months' => 24, 'step' => '', 'pct' => 0, 'msg' => '', 'error' => '', 'cancel' => false, 'started_at' => '', 'updated_at' => '', 'auto_at' => ''];
}

function tr_state_set(array $patch): array
{
    @mkdir(tr_dir(), 0775, true);
    $s   = array_merge(tr_state(), $patch, ['updated_at' => now()]);
    $tmp = tr_dir('state.json.' . getmypid());
    file_put_contents($tmp, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    rename($tmp, tr_dir('state.json'));
    return $s;
}

/** Các tháng CrUX đã có trên máy chủ (YYYYMM, mới nhất trước). */
function tr_months(): array
{
    $m = [];
    foreach (glob(tr_dir('crux/*.bin')) ?: [] as $f) {
        if (preg_match('/(\d{6})\.bin$/', $f, $x)) {
            $m[] = $x[1];
        }
    }
    rsort($m);
    return $m;
}

function tr_tranco_meta(): ?array
{
    $f = tr_dir('tranco/meta.json');
    return is_file($f) ? (json_decode((string) @file_get_contents($f), true) ?: null) : null;
}

function tr_ready(): bool
{
    return (bool) tr_months();
}

function tr_running(): bool
{
    if (!is_dir(tr_dir())) {
        return false;
    }
    $h = @fopen(tr_dir('run.lock'), 'c');
    if (!$h) {
        return false;
    }
    $free = flock($h, LOCK_EX | LOCK_NB);
    if ($free) {
        flock($h, LOCK_UN);
    }
    fclose($h);
    return !$free;
}

function tr_month_label(string $ym): string
{
    return substr($ym, 4, 2) . '/' . substr($ym, 0, 4);
}

/** Tháng trước tháng $ym ($n tháng). */
function tr_month_back(string $ym, int $n): string
{
    $t = mktime(0, 0, 0, (int) substr($ym, 4, 2) - $n, 1, (int) substr($ym, 0, 4));
    return date('Ym', $t);
}

/* ---------- Bậc CrUX: nhãn, mức ---------- */

/** Nhãn bậc: 1000 -> "Top 1K", 5000 -> "Top 5K", 1000000 -> "Top 1M". */
function tr_bucket_label(int $rank): string
{
    return 'Top ' . ($rank >= 1000000 ? rtrim(rtrim(number_format($rank / 1000000, 1, '.', ''), '0'), '.') . 'M' : ($rank >= 1000 ? rtrim(rtrim(number_format($rank / 1000, 1, '.', ''), '0'), '.') . 'K' : (string) $rank));
}

/** Mức traffic theo bậc CrUX toàn cầu: [nhãn, màu]. */
function tr_level(?int $rank): array
{
    return match (true) {
        $rank === null   => ['Ngoài top 1 triệu', 'muted'],
        $rank <= 1000    => ['Cực lớn', 'good'],
        $rank <= 10000   => ['Rất lớn', 'good'],
        $rank <= 100000  => ['Lớn', 'info'],
        $rank <= 500000  => ['Khá', 'warning'],
        default          => ['Trung bình', 'warning'],
    };
}

/* ---------- Đọc / ghi file nhị phân ---------- */

function tr_key(string $domain): string
{
    return substr(md5($domain, true), 0, 8);
}

/** Tìm thứ hạng của nhiều tên trong một file .bin (đã xếp theo khóa). Trả về [tên => thứ hạng]. */
function tr_bin_lookup(string $file, array $domains): array
{
    $fh = is_file($file) ? fopen($file, 'rb') : false;
    if (!$fh) {
        return [];
    }
    $count = intdiv((int) filesize($file), TR_REC);
    $out   = [];
    foreach ($domains as $d) {
        $key = tr_key((string) $d);
        $lo  = 0;
        $hi  = $count - 1;
        while ($lo <= $hi) {
            $mid = ($lo + $hi) >> 1;
            fseek($fh, $mid * TR_REC);
            $r = (string) fread($fh, TR_REC);
            $c = strcmp(substr($r, 0, 8), $key);
            if ($c === 0) {
                $out[$d] = unpack('N', substr($r, 8, 4))[1];
                break;
            }
            $c < 0 ? $lo = $mid + 1 : $hi = $mid - 1;
        }
    }
    fclose($fh);
    return $out;
}

/** Ghi file nhị phân từ 256 chuỗi bản ghi (theo byte đầu của khóa); trùng tên giữ thứ hạng nhỏ nhất. Trả về số tên. */
function tr_write_bin(array $buckets, string $dest): int
{
    $tmp = $dest . '.tmp';
    $fh  = fopen($tmp, 'wb');
    $n   = 0;
    for ($b = 0; $b < 256; $b++) {
        if (empty($buckets[$b])) {
            continue;
        }
        $recs = str_split($buckets[$b], TR_REC);
        unset($buckets[$b]);
        sort($recs, SORT_STRING); // cùng khóa: thứ hạng big-endian nhỏ hơn đứng trước
        $prev = '';
        $out  = '';
        foreach ($recs as $r) {
            $k = substr($r, 0, 8);
            if ($k !== $prev) {
                $out .= $r;
                $prev = $k;
                $n++;
            }
        }
        fwrite($fh, $out);
    }
    fclose($fh);
    rename($tmp, $dest);
    return $n;
}

/* ---------- Tra cứu ---------- */

/**
 * Tra traffic của nhiều tên miền (đã chuẩn hóa). Trả về [tên => ['crux' => [YYYYMM => bậc] (các tháng có trong top 1M),
 * 'rank' => bậc tháng mới nhất hoặc null, 'tranco' => thứ hạng hoặc null]].
 * $months: số tháng lịch sử cần đọc (0 = chỉ tháng mới nhất).
 */
function tr_lookup(array $domains, int $months = 12): array
{
    $all  = tr_months();
    $out  = [];
    foreach ($domains as $d) {
        $out[$d] = ['crux' => [], 'rank' => null, 'tranco' => null];
    }
    if (!$all) {
        return $out;
    }
    foreach (array_slice($all, 0, max(1, $months + 1)) as $ym) {
        foreach (tr_bin_lookup(tr_dir('crux/' . $ym . '.bin'), $domains) as $d => $r) {
            $out[$d]['crux'][$ym] = $r;
        }
    }
    foreach ($out as $d => &$x) {
        $x['rank'] = $x['crux'][$all[0]] ?? null;
    }
    unset($x);
    foreach (tr_bin_lookup(tr_dir('tranco/latest.bin'), $domains) as $d => $r) {
        $out[$d]['tranco'] = $r;
    }
    return $out;
}

/** Xu hướng so với $n tháng trước: 1 lên bậc, -1 xuống bậc, 0 giữ, null không đủ dữ liệu. */
function tr_trend(array $crux, int $n): ?int
{
    $all = tr_months();
    if (count($all) <= $n) {
        return null;
    }
    $now = $crux[$all[0]] ?? null;
    $old = $crux[tr_month_back($all[0], $n)] ?? null;
    if ($now === null && $old === null) {
        return null;
    }
    if ($old === null) {
        return 1;  // mới vào top 1 triệu
    }
    if ($now === null) {
        return -1; // rơi khỏi top 1 triệu
    }
    return $now < $old ? 1 : ($now > $old ? -1 : 0);
}

/* ---------- Cloudflare Radar (tùy chọn) ---------- */

function tr_cf_token(): string
{
    $b = setting('tr_cf_token');
    return $b !== '' ? secret_open($b) : '';
}

/** Bậc và các nước truy cập nhiều theo Cloudflare Radar (lưu đệm 7 ngày). Trả về null khi chưa có token hoặc lỗi. */
function tr_cloudflare(string $domain): ?array
{
    $have = row('SELECT data, fetched_at FROM tr_cf WHERE domain = ?', [$domain]);
    if ($have && strtotime($have['fetched_at'] . ' UTC') > time() - 7 * 86400) {
        return json_decode((string) $have['data'], true) ?: null;
    }
    $token = tr_cf_token();
    if ($token === '') {
        return null;
    }
    $h = curl_init(rtrim((string) cfg('tr_cf_base', 'https://api.cloudflare.com/client/v4'), '/') . '/radar/ranking/domain/' . rawurlencode($domain) . '?includeTopLocations=true&format=json');
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token], CURLOPT_USERAGENT => 'BacklinkAZ-SEO-Tool/' . APP_VERSION]);
    $body = (string) curl_exec($h);
    $code = (int) curl_getinfo($h, CURLINFO_HTTP_CODE);
    curl_close($h);
    $j = json_decode($body, true);
    if ($code !== 200 || empty($j['success'])) {
        return ['error' => $code === 401 || $code === 403 ? 'Token Cloudflare không hợp lệ hoặc thiếu quyền Radar' : 'Cloudflare trả lỗi ' . $code];
    }
    $det  = $j['result']['details_0'] ?? [];
    $data = ['bucket' => $det['bucket'] ?? null, 'rank' => $det['rank'] ?? null, 'categories' => array_column($det['categories'] ?? [], 'name'),
        'locations' => array_map(fn($l) => ['code' => $l['locationCode'] ?? '', 'name' => $l['locationName'] ?? '', 'rank' => $l['rank'] ?? null], array_slice($det['top_locations'] ?? [], 0, 10))];
    q('DELETE FROM tr_cf WHERE domain = ?', [$domain]);
    q('INSERT INTO tr_cf (domain, data, fetched_at) VALUES (?,?,?)', [$domain, json_encode($data, JSON_UNESCAPED_UNICODE), now()]);
    return $data;
}

/* ---------- Tải và xử lý dữ liệu (cron) ---------- */

function tr_crux_url(string $ym): string
{
    return rtrim((string) cfg('tr_crux_base', 'https://raw.githubusercontent.com/zakird/crux-top-lists/main/data/global'), '/') . '/' . $ym . '.csv.gz';
}

function tr_tranco_url(): string
{
    return (string) cfg('tr_tranco_url', 'https://tranco-list.eu/top-1m.csv.zip');
}

/** Tải một file nhỏ (vài chục MB) về $dest. Trả về mã HTTP. */
function tr_fetch(string $url, string $dest): int
{
    @mkdir(dirname($dest), 0775, true);
    $fh = fopen($dest . '.part', 'wb');
    if (!$fh) {
        throw new RuntimeException('Không ghi được vào ' . dirname($dest) . ' (kiểm tra quyền thư mục storage)');
    }
    $h  = curl_init($url);
    curl_setopt_array($h, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 600, CURLOPT_USERAGENT => 'BacklinkAZ-SEO-Tool/' . APP_VERSION]);
    curl_exec($h);
    $code = (int) curl_getinfo($h, CURLINFO_HTTP_CODE);
    curl_close($h);
    fclose($fh);
    if ($code === 200 && filesize($dest . '.part') > 0) {
        rename($dest . '.part', $dest);
    } else {
        @unlink($dest . '.part');
    }
    return $code;
}

function tr_progress(float $pct, string $msg): void
{
    static $last = 0.0;
    if (microtime(true) - $last < 3) {
        return;
    }
    $last = microtime(true);
    clearstatcache(true, tr_dir('state.json'));
    if (tr_state()['cancel']) {
        throw new RuntimeException('cancel');
    }
    tr_state_set(['pct' => round($pct, 1), 'msg' => $msg]);
}

/** Tên miền đăng ký từ một origin CrUX (https://www.abc.co.uk:8443 -> abc.co.uk). */
function tr_origin_domain(string $origin): ?string
{
    $host = (string) preg_replace('#^[a-z]+://#i', '', trim($origin));
    $host = (string) preg_replace('#[:/].*$#', '', $host);
    $n    = $host !== '' ? dc_norm($host) : null;
    return $n[0] ?? null;
}

/** Đọc một tháng CrUX (origin,rank) thành file nhị phân theo tên miền. Trả về số tên. */
function tr_build_crux(string $gz, string $ym, float $p0, float $p1): int
{
    $buckets = array_fill(0, 256, '');
    $fp      = gzopen($gz, 'rb');
    $i       = 0;
    while (($line = gzgets($fp)) !== false) {
        if (++$i % 20000 === 0) {
            tr_progress($p0 + ($p1 - $p0) * min(1, $i / 1000000), 'Đang xử lý CrUX ' . tr_month_label($ym) . ': ' . number_format($i, 0, ',', '.') . ' origin');
        }
        $c = strrpos($line, ',');
        if ($c === false) {
            continue;
        }
        $rank = (int) trim(substr($line, $c + 1));
        if ($rank <= 0) {
            continue; // dòng tiêu đề
        }
        $d = tr_origin_domain(substr($line, 0, $c));
        if ($d === null) {
            continue;
        }
        $k                  = tr_key($d);
        $buckets[ord($k[0])] .= $k . pack('N', $rank);
    }
    gzclose($fp);
    @mkdir(tr_dir('crux'), 0775, true);
    return tr_write_bin($buckets, tr_dir('crux/' . $ym . '.bin'));
}

/** Tải và xử lý danh sách Tranco mới nhất. */
function tr_build_tranco(): int
{
    @mkdir(tr_dir('tranco'), 0775, true);
    $zip = tr_dir('tranco/top-1m.csv.zip');
    $code = tr_fetch(tr_tranco_url(), $zip);
    if ($code !== 200) {
        throw new RuntimeException('Không tải được danh sách Tranco (HTTP ' . $code . ')');
    }
    $z = new ZipArchive();
    if ($z->open($zip) !== true || $z->numFiles < 1) {
        throw new RuntimeException('File Tranco tải về bị hỏng');
    }
    $fp      = $z->getStream($z->getNameIndex(0));
    $buckets = array_fill(0, 256, '');
    $i       = 0;
    while (($line = fgets($fp)) !== false) {
        if (++$i % 50000 === 0) {
            tr_progress(95 + 4 * min(1, $i / 1000000), 'Đang xử lý Tranco: ' . number_format($i, 0, ',', '.') . ' tên');
        }
        [$rank, $dom] = array_pad(explode(',', trim($line), 2), 2, '');
        $n = (int) $rank > 0 && $dom !== '' ? dc_norm($dom) : null;
        if ($n) {
            $k                  = tr_key($n[0]);
            $buckets[ord($k[0])] .= $k . pack('N', (int) $rank);
        }
    }
    fclose($fp);
    $z->close();
    @unlink($zip);
    $count = tr_write_bin($buckets, tr_dir('tranco/latest.bin'));
    file_put_contents(tr_dir('tranco/meta.json'), json_encode(['domains' => $count, 'built_at' => now()]));
    return $count;
}

/** Tháng CrUX mới nhất có thể đã phát hành (dữ liệu tháng trước, ra khoảng thứ Ba tuần 2). */
function tr_latest_month_guess(): string
{
    return date('Ym', mktime(0, 0, 0, (int) gmdate('n') - 1, 1, (int) gmdate('Y')));
}

/**
 * Cron (khóa riêng storage/traffic/run.lock): khi được yêu cầu, tải các tháng CrUX còn thiếu (trong số tháng cần giữ),
 * xóa tháng quá hạn, cập nhật Tranco. Đã có dữ liệu thì mỗi ngày tự kiểm tra tháng mới và mỗi tuần cập nhật Tranco.
 */
function tr_runner(): string
{
    $st   = tr_state();
    $want = $st['want'] === 'build';
    if (!$want && tr_ready() && ($st['auto_at'] === '' || strtotime($st['auto_at'] . ' UTC') < time() - 86400)) {
        $tm   = tr_tranco_meta();
        $want = !in_array(tr_latest_month_guess(), tr_months(), true) || !$tm || strtotime($tm['built_at'] . ' UTC') < time() - 7 * 86400;
        tr_state_set(['auto_at' => now()]);
    }
    if (!$want) {
        return '';
    }
    @mkdir(tr_dir(), 0775, true);
    $lk = fopen(tr_dir('run.lock'), 'c');
    if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) {
        return '';
    }
    set_time_limit(0);
    ignore_user_abort(true);
    ini_set('memory_limit', '1024M');
    try {
        tr_state_set(['want' => 'build', 'step' => 'run', 'error' => '', 'cancel' => false]);
        $keep   = max(1, (int) $st['months']);
        $latest = tr_latest_month_guess();
        $want   = [];
        for ($i = 0; $i < $keep + 1 && ($ym = tr_month_back($latest, $i)) >= TR_FIRST; $i++) {
            $want[] = $ym;
        }
        // Xóa tháng ngoài khoảng cần giữ
        foreach (tr_months() as $ym) {
            if (!in_array($ym, $want, true)) {
                @unlink(tr_dir('crux/' . $ym . '.bin'));
            }
        }
        @mkdir(tr_dir('crux'), 0775, true);
        $missing = array_values(array_filter($want, fn($ym) => !is_file(tr_dir('crux/' . $ym . '.bin'))));
        $got     = 0;
        foreach ($missing as $i => $ym) {
            $p0 = 95 * $i / max(1, count($missing));
            $p1 = 95 * ($i + 1) / max(1, count($missing));
            tr_state_set(['msg' => 'Đang tải CrUX ' . tr_month_label($ym) . ' (' . ($i + 1) . '/' . count($missing) . ')', 'pct' => round($p0, 1)]);
            $gz   = tr_dir('crux/' . $ym . '.csv.gz');
            $code = tr_fetch(tr_crux_url($ym), $gz);
            if ($code === 404) {
                continue; // tháng này chưa phát hành (hoặc không có)
            }
            if ($code !== 200) {
                throw new RuntimeException('Không tải được CrUX ' . tr_month_label($ym) . ' (HTTP ' . $code . ')');
            }
            tr_build_crux($gz, $ym, $p0, $p1);
            @unlink($gz);
            $got++;
        }
        $tm = tr_tranco_meta();
        if ($st['want'] === 'build' || !$tm || strtotime($tm['built_at'] . ' UTC') < time() - 6 * 86400) {
            tr_build_tranco();
        }
        tr_state_set(['want' => '', 'step' => 'done', 'pct' => 100, 'msg' => 'Xong: ' . $got . ' tháng CrUX mới, Tranco cập nhật ' . lc_dt(now()), 'auto_at' => now()]);
        return 'traffic: ' . $got . ' months';
    } catch (Throwable $e) {
        $cancel = $e->getMessage() === 'cancel';
        tr_state_set(['want' => '', 'step' => $cancel ? 'stopped' : 'error', 'cancel' => false, 'error' => $cancel ? '' : $e->getMessage(), 'msg' => $cancel ? 'Đã dừng theo yêu cầu. Bấm Tải dữ liệu để chạy tiếp.' : '']);
        return 'traffic error: ' . $e->getMessage();
    } finally {
        flock($lk, LOCK_UN);
        fclose($lk);
    }
}

function tr_disk_usage(): int
{
    $n = 0;
    foreach (array_merge(glob(tr_dir('crux/*')) ?: [], glob(tr_dir('tranco/*')) ?: []) as $f) {
        $n += (int) @filesize($f);
    }
    return $n;
}

function tr_delete_all(): bool
{
    if (tr_running()) {
        return false;
    }
    foreach (array_merge(glob(tr_dir('crux/*')) ?: [], glob(tr_dir('tranco/*')) ?: []) as $f) {
        @unlink($f);
    }
    @rmdir(tr_dir('crux'));
    @rmdir(tr_dir('tranco'));
    tr_state_set(['want' => '', 'step' => '', 'pct' => 0, 'msg' => '', 'error' => '', 'auto_at' => '']);
    return true;
}
