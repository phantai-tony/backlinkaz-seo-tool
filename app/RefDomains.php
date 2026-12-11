<?php
/**
 * Ref domain miễn phí từ dữ liệu mở của Common Crawl (web graph mức tên miền, phát hành khoảng mỗi quý).
 *
 * Không gọi API hay công cụ của bên nào: server tự tải 3 file công khai về và tự tính.
 *  - vertices: "id <tab> tên miền đảo ngược <tab> số host" (vd. "12 com.example 3")
 *  - edges:    "id nguồn <tab> id đích" (mỗi cặp tên miền một dòng, nên đếm id đích = số ref domain)
 *  - ranks:    harmonic centrality và PageRank theo tên miền (dùng làm "Điểm CC" 0–100)
 *
 * Mọi dữ liệu nằm trong storage/ccgraph/ (xóa thư mục là trả lại toàn bộ dung lượng). Tra cứu: tên miền chia vào
 * CC_BUCKETS ô theo crc32, mỗi ô một file gzip "tên đảo <tab> id <tab> ref domain <tab> điểm <tab> hạng".
 * Việc nặng (tải, đếm) chạy trong tiến trình cron sau khi đã nhả khóa cron, có khóa riêng storage/ccgraph/run.lock.
 */
declare(strict_types=1);

const CC_BUCKETS       = 2048;
const CC_FLUSH_BYTES   = 65536;    // ghi nối vào file ô khi bộ đệm của ô đủ 64 KB (2048 ô x 64 KB = tối đa 128 MB bộ nhớ)
const CC_MAX_LOOKUP    = 10000;    // số tên tối đa mỗi lần tra
const CC_LIST_TARGETS  = 50;       // số tên lấy danh sách ref domain trong một lượt đọc file liên kết
const CC_LIST_CAP      = 100000;   // số ref domain tối đa giữ cho một tên
const CC_LIST_SHOW     = 500;      // số dòng hiện trên trang danh sách
const CC_MONTHS        = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

function cc_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS cc_lists (
            id $pk, user_id BIGINT NOT NULL, domain VARCHAR(190) NOT NULL, status VARCHAR(8) NOT NULL DEFAULT 'wait', release_name VARCHAR(40) NULL,
            total INT NOT NULL DEFAULT 0, note VARCHAR(300) NULL, created_at DATETIME NOT NULL, done_at DATETIME NULL)$tail",
        // Schema 12: lịch sử các lô tra ref domain (kết quả lưu sẵn để xem lại, không tra lại).
        "CREATE TABLE IF NOT EXISTS rd_lookups (
            id $pk, user_id BIGINT NOT NULL, name VARCHAR(150) NOT NULL, n INT NOT NULL DEFAULT 0, bad INT NOT NULL DEFAULT 0,
            hits INT NOT NULL DEFAULT 0, top_rd INT NOT NULL DEFAULT 0, release_name VARCHAR(40) NOT NULL DEFAULT '', list_hash CHAR(32) NOT NULL,
            results " . (str_contains($tail, 'InnoDB') ? 'MEDIUMTEXT' : 'TEXT') . " NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL)$tail",
    ];
}

function cc_columns(): array
{
    return [
        'ALTER TABLE dc_items ADD COLUMN cc_rd INT NULL',
        'ALTER TABLE dc_items ADD COLUMN cc_score SMALLINT NULL',
        'ALTER TABLE dc_items ADD COLUMN cc_rel VARCHAR(40) NULL',
    ];
}

function cc_indexes(): array
{
    return ['cc_lists_user' => 'CREATE INDEX cc_lists_user ON cc_lists (user_id, id)', 'cc_lists_status' => 'CREATE INDEX cc_lists_status ON cc_lists (status, id)',
        'rd_lookups_user' => 'CREATE INDEX rd_lookups_user ON rd_lookups (user_id, id)', 'rd_lookups_hash' => 'CREATE INDEX rd_lookups_hash ON rd_lookups (user_id, list_hash)'];
}

/* ---------- Đường dẫn, trạng thái ---------- */

function cc_dir(string $sub = ''): string
{
    return APP_ROOT . '/storage/ccgraph' . ($sub !== '' ? '/' . $sub : '');
}

function cc_base(): string
{
    return rtrim((string) cfg('cc_base', 'https://data.commoncrawl.org'), '/');
}

function cc_file_url(string $rel, string $kind): string
{
    return cc_base() . '/projects/hyperlinkgraph/' . $rel . '/domain/' . $rel . '-domain-' . $kind . '.txt.gz';
}

function cc_valid_release(string $rel): bool
{
    return (bool) preg_match('/^cc-main-\d{4}(?:-\d{2})?(?:-[a-z]{3}){1,4}$/', $rel);
}

/** Trạng thái việc xây dữ liệu (storage/ccgraph/state.json). */
function cc_state(): array
{
    $f = cc_dir('state.json');
    $s = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return (is_array($s) ? $s : []) + ['want' => '', 'release' => '', 'keep_edges' => false, 'step' => '', 'pct' => 0, 'msg' => '', 'error' => '', 'cancel' => false, 'started_at' => '', 'updated_at' => ''];
}

function cc_state_set(array $patch): array
{
    @mkdir(cc_dir(), 0775, true);
    $s = array_merge(cc_state(), $patch, ['updated_at' => now()]);
    $tmp = cc_dir('state.json.' . getmypid());
    file_put_contents($tmp, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    rename($tmp, cc_dir('state.json'));
    return $s;
}

/** Dữ liệu đã sẵn sàng: thông tin bản đang dùng, hoặc null. */
function cc_meta(): ?array
{
    static $m = false;
    if ($m === false) {
        $f = cc_dir('data/meta.json');
        $m = is_file($f) ? (json_decode((string) @file_get_contents($f), true) ?: null) : null;
    }
    return $m;
}

function cc_has_edges(): bool
{
    return is_file(cc_dir('data/edges.txt.gz'));
}

/** Đang có tiến trình xây dữ liệu / lấy danh sách chạy không (khóa run.lock đang bị giữ). */
function cc_running(): bool
{
    if (!is_dir(cc_dir())) {
        return false;
    }
    $h = @fopen(cc_dir('run.lock'), 'c');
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

/** Tổng dung lượng thư mục dữ liệu (byte). */
function cc_disk_usage(): int
{
    if (!is_dir(cc_dir())) {
        return 0;
    }
    $n = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(cc_dir(), FilesystemIterator::SKIP_DOTS)) as $f) {
        $n += $f->isFile() ? $f->getSize() : 0;
    }
    return $n;
}

function cc_rmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/** Xóa toàn bộ dữ liệu Common Crawl (chỉ khi không có tiến trình đang chạy). */
function cc_delete_all(): bool
{
    if (cc_running()) {
        return false;
    }
    cc_rmdir(cc_dir());
    q("UPDATE cc_lists SET status = 'err', note = 'Dữ liệu Common Crawl đã bị xóa' WHERE status IN ('wait','run')");
    return true;
}

function cc_size_text(int $bytes): string
{
    return $bytes >= 1 << 30 ? number_format($bytes / (1 << 30), 1, ',', '.') . ' GB' : ($bytes >= 1 << 20 ? number_format($bytes / (1 << 20), 0, ',', '.') . ' MB' : number_format($bytes / 1024, 0, ',', '.') . ' KB');
}

/* ---------- Tìm bản phát hành ---------- */

/** Các tên bản phát hành có thể có (3 tháng liền nhau, hoặc 1 tháng), mới trước. */
function cc_release_candidates(int $months = 15): array
{
    $out = [];
    $y   = (int) gmdate('Y');
    $m   = (int) gmdate('n');
    for ($i = 0; $i < $months; $i++) {
        $end = [$y, $m];
        $p   = [];
        for ($k = 2; $k >= 0; $k--) {
            $mm = $m - $k;
            $yy = $y;
            if ($mm < 1) {
                $mm += 12;
                $yy--;
            }
            $p[] = [$yy, $mm];
        }
        $names = array_map(fn($x) => CC_MONTHS[$x[1] - 1], $p);
        $out[] = $p[0][0] === $end[0] ? 'cc-main-' . $end[0] . '-' . implode('-', $names) : 'cc-main-' . $p[0][0] . '-' . substr((string) $end[0], 2) . '-' . implode('-', $names);
        $out[] = 'cc-main-' . $y . '-' . CC_MONTHS[$m - 1];
        if (--$m < 1) {
            $m = 12;
            $y--;
        }
    }
    return array_values(array_unique($out));
}

/** Hỏi máy chủ Common Crawl xem bản nào có thật (file vertices tồn tại). Lưu 1 ngày. Trả về danh sách, mới trước. */
function cc_discover(bool $fresh = false): array
{
    $cache = APP_ROOT . '/storage/cc-releases.json';
    if (!$fresh && is_file($cache) && filemtime($cache) > time() - 86400) {
        return json_decode((string) file_get_contents($cache), true) ?: [];
    }
    $found = [];
    $mh    = curl_multi_init();
    $hs    = [];
    foreach (cc_release_candidates() as $rel) {
        $h = curl_init(cc_file_url($rel, 'vertices'));
        curl_setopt_array($h, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => 'BacklinkAZ-SEO-Tool/' . APP_VERSION]);
        curl_multi_add_handle($mh, $h);
        $hs[$rel] = $h;
    }
    do {
        $st = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 1.0);
        }
    } while ($running && $st === CURLM_OK);
    foreach ($hs as $rel => $h) {
        if ((int) curl_getinfo($h, CURLINFO_RESPONSE_CODE) === 200) {
            $found[] = $rel;
        }
        curl_multi_remove_handle($mh, $h);
        curl_close($h);
    }
    curl_multi_close($mh);
    if ($found) {
        @file_put_contents($cache, json_encode($found));
    }
    return $found;
}

/** Kích thước file trên máy chủ (HEAD), -1 nếu không lấy được. */
function cc_remote_size(string $url): int
{
    $h = curl_init($url);
    curl_setopt_array($h, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'BacklinkAZ-SEO-Tool/' . APP_VERSION]);
    curl_exec($h);
    $code = (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE);
    $len  = (int) curl_getinfo($h, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
    curl_close($h);
    return $code === 200 && $len > 0 ? $len : -1;
}

/* ---------- Tra cứu ---------- */

/** example.com.vn -> vn.com.example */
function cc_rev(string $domain): string
{
    return implode('.', array_reverse(explode('.', strtolower($domain))));
}

function cc_bucket(string $rev): int
{
    return crc32($rev) & (CC_BUCKETS - 1);
}

/**
 * Nội dung một ô dạng chữ (đã giải nén, có "\n" ở đầu để tìm "\nten\t"). Mỗi ô khoảng 3 MB khi giải nén nên chỉ giữ ô vừa đọc,
 * để trang web không vượt giới hạn bộ nhớ của PHP (thường 128 MB). Chỉ dùng khi chưa có bản nhị phân hoặc cần id (danh sách ref domain).
 */
function cc_bucket_text(int $b): string
{
    static $last = -1, $text = '';
    if ($b === $last) {
        return $text;
    }
    $text = '';
    $f    = cc_dir('data/b/' . $b . '.gz');
    $text = "\n" . (is_file($f) ? (string) @gzdecode((string) file_get_contents($f)) : '');
    $last = $b;
    return $text;
}

/* Bản nhị phân để tra nhanh, ít bộ nhớ: mỗi ô một file data/x/<ô>.bin gồm các bản ghi 16 byte xếp theo khóa
   (8 byte đầu md5 của tên đảo, số ref domain uint32, hạng uint32), tìm bằng tìm kiếm nhị phân, không phải giải nén. */
const CC_REC = 16;

function cc_key(string $rev): string
{
    return substr(md5($rev, true), 0, 8);
}

function cc_score(int $pos, int $ranked): ?int
{
    return $pos > 0 ? max(0, min(100, (int) round(100 * (1 - log($pos) / log(max(2, $ranked)))))) : null;
}

/** Ghi file nhị phân của một ô từ các dòng "tên đảo, id, ref domain, điểm, hạng". */
function cc_write_bin(int $b, string $text, string $dir): void
{
    $recs = [];
    foreach (explode("\n", $text) as $l) {
        if ($l === '') {
            continue;
        }
        $f = explode("\t", $l);
        if (count($f) >= 3) {
            $recs[] = cc_key($f[0]) . pack('VV', (int) $f[2], (int) ($f[4] ?? 0));
        }
    }
    sort($recs, SORT_STRING);
    file_put_contents($dir . '/' . $b . '.bin', implode('', $recs));
}

/** Tìm bản ghi theo khóa trong file nhị phân của một ô. */
function cc_bin_find($fh, int $count, string $key): ?string
{
    $lo = 0;
    $hi = $count - 1;
    while ($lo <= $hi) {
        $mid = ($lo + $hi) >> 1;
        fseek($fh, $mid * CC_REC);
        $r = (string) fread($fh, CC_REC);
        $c = strcmp(substr($r, 0, 8), $key);
        if ($c === 0) {
            return $r;
        }
        if ($c < 0) {
            $lo = $mid + 1;
        } else {
            $hi = $mid - 1;
        }
    }
    return null;
}

/** Đổi dữ liệu dạng chữ (bản đã xử lý trước v0.10.2) sang dạng nhị phân; không giữ file liên kết thì xóa bản chữ. */
function cc_convert_bin(): void
{
    $meta = cc_meta();
    if (!$meta || !empty($meta['bin'])) {
        return;
    }
    $dir = cc_dir('data/x');
    @mkdir($dir, 0775, true);
    for ($b = 0; $b < CC_BUCKETS; $b++) {
        cc_write_bin($b, substr(cc_bucket_text($b), 1), $dir);
        cc_progress('convert', 100 * ($b + 1) / CC_BUCKETS, 'Đổi dữ liệu sang dạng tra nhanh: ô ' . ($b + 1) . '/' . CC_BUCKETS);
    }
    $meta['bin'] = true;
    file_put_contents(cc_dir('data/meta.json'), json_encode($meta, JSON_UNESCAPED_SLASHES));
    if (empty($meta['keep_edges'])) {
        cc_rmdir(cc_dir('data/b'));
    }
    cc_state_set(['step' => 'ready', 'pct' => 100, 'msg' => 'Đã đổi dữ liệu sang dạng tra nhanh']);
}

/**
 * Tra số ref domain và điểm của nhiều tên miền. Trả về [tên => ['rd' => int, 'score' => ?int, 'pos' => ?int, 'id' => int]]
 * cho tên có trong dữ liệu; tên không có (không website nào trỏ tới và chưa được thu thập) không có trong kết quả.
 */
function cc_lookup(array $domains): array
{
    $meta = cc_meta();
    if (!$meta) {
        return [];
    }
    if (empty($meta['bin'])) {
        return cc_lookup_text($domains);
    }
    $by = [];
    foreach ($domains as $d) {
        $rev                     = cc_rev((string) $d);
        $by[cc_bucket($rev)][$d] = cc_key($rev);
    }
    $out = [];
    foreach ($by as $b => $list) {
        $f  = cc_dir('data/x/' . $b . '.bin');
        $fh = is_file($f) ? fopen($f, 'rb') : false;
        if (!$fh) {
            continue;
        }
        $count = intdiv((int) filesize($f), CC_REC);
        foreach ($list as $d => $key) {
            $r = cc_bin_find($fh, $count, $key);
            if ($r !== null) {
                $v       = unpack('Vrd/Vpos', $r, 8);
                $out[$d] = ['id' => null, 'rd' => (int) $v['rd'], 'score' => cc_score((int) $v['pos'], (int) $meta['ranked']), 'pos' => (int) $v['pos'] ?: null];
            }
        }
        fclose($fh);
    }
    return $out;
}

/** Tra theo dữ liệu dạng chữ (có id; dùng cho danh sách ref domain và khi chưa đổi sang nhị phân). */
function cc_lookup_text(array $domains): array
{
    if (!cc_meta() || !is_dir(cc_dir('data/b'))) {
        return [];
    }
    $by = [];
    foreach ($domains as $d) {
        $rev                    = cc_rev((string) $d);
        $by[cc_bucket($rev)][$d] = $rev;
    }
    ksort($by);
    $out = [];
    foreach ($by as $b => $list) {
        $t = cc_bucket_text($b);
        foreach ($list as $d => $rev) {
            $p = strpos($t, "\n" . $rev . "\t");
            if ($p === false) {
                continue;
            }
            $e    = strpos($t, "\n", $p + 1);
            $f    = explode("\t", substr($t, $p + 1, ($e === false ? strlen($t) : $e) - $p - 1));
            $out[$d] = ['id' => (int) $f[1], 'rd' => (int) $f[2], 'score' => ($f[3] ?? '') === '' ? null : (int) $f[3], 'pos' => ($f[4] ?? '') === '' ? null : (int) $f[4]];
        }
    }
    return $out;
}

/** Cron: điền số ref domain cho các tên trong lô Check tên miền (theo bản dữ liệu đang dùng). */
function cc_fill_dc(int $seconds): int
{
    $meta = cc_meta();
    if (!$meta) {
        return 0;
    }
    $end  = time() + $seconds;
    $done = 0;
    while (time() < $end) {
        $items = rows('SELECT id, domain FROM dc_items WHERE cc_rel IS NULL OR cc_rel <> ? LIMIT 2000', [$meta['release']]);
        if (!$items) {
            break;
        }
        $hit = cc_lookup(array_unique(array_column($items, 'domain')));
        db()->beginTransaction();
        foreach ($items as $it) {
            $r = $hit[$it['domain']] ?? null;
            q('UPDATE dc_items SET cc_rd = ?, cc_score = ?, cc_rel = ? WHERE id = ?', [$r ? $r['rd'] : 0, $r ? $r['score'] : null, $meta['release'], $it['id']]);
        }
        db()->commit();
        $done += count($items);
    }
    return $done;
}

/* ---------- Tiến trình nền ---------- */

/** Gọi từ cron sau khi đã nhả khóa cron: xây dữ liệu khi được yêu cầu, hoặc lấy danh sách ref domain đang chờ. */
function cc_runner(): string
{
    $st        = cc_state();
    $wantBuild = $st['want'] === 'build';
    $wantConv  = !$wantBuild && cc_meta() && empty(cc_meta()['bin']);
    $wantList  = !$wantBuild && !$wantConv && cc_meta() && cc_has_edges() && (int) val("SELECT COUNT(*) FROM cc_lists WHERE status = 'wait'");
    if (!$wantBuild && !$wantConv && !$wantList) {
        return '';
    }
    @mkdir(cc_dir(), 0775, true);
    $lk = fopen(cc_dir('run.lock'), 'c');
    if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) {
        return '';
    }
    set_time_limit(0);
    ignore_user_abort(true);
    ini_set('memory_limit', '2048M');
    try {
        if ($wantBuild) {
            cc_build();
            return 'ccgraph: built';
        }
        if ($wantConv) {
            cc_convert_bin();
            return 'ccgraph: converted to binary';
        }
        return 'ccgraph lists: ' . cc_run_lists();
    } catch (Throwable $e) {
        if ($wantBuild) {
            $cancel = $e->getMessage() === 'cancel';
            cc_state_set(['want' => '', 'step' => $cancel ? 'stopped' : 'error', 'cancel' => false, 'error' => $cancel ? '' : $e->getMessage(), 'msg' => $cancel ? 'Đã dừng theo yêu cầu. Bấm Tải và xử lý để chạy tiếp từ chỗ đã dừng.' : '']);
        } else {
            q("UPDATE cc_lists SET status = 'wait' WHERE status = 'run'");
        }
        return 'ccgraph error: ' . $e->getMessage();
    } finally {
        flock($lk, LOCK_UN);
        fclose($lk);
    }
}

/** Cập nhật tiến độ (tối đa 1 lần / 3 giây) và dừng nếu người dùng bấm Dừng. */
function cc_progress(string $step, float $pct, string $msg, bool $force = false): void
{
    static $last = 0.0;
    if (!$force && microtime(true) - $last < 3) {
        return;
    }
    $last = microtime(true);
    clearstatcache(true, cc_dir('state.json'));
    if (cc_state()['cancel']) {
        throw new RuntimeException('cancel');
    }
    cc_state_set(['step' => $step, 'pct' => round($pct, 1), 'msg' => $msg]);
}

/** Tải file về (nối tiếp nếu đã tải dở), thử lại khi đứt mạng. */
function cc_download(string $url, string $dest, string $label): void
{
    $size = cc_remote_size($url);
    if ($size < 0) {
        throw new RuntimeException('Không tải được ' . basename($url) . ' (bản phát hành không có file này hoặc máy chủ Common Crawl không trả lời)');
    }
    for ($try = 1; $try <= 30; $try++) {
        clearstatcache(true, $dest);
        $have = is_file($dest) ? filesize($dest) : 0;
        if ($have === $size) {
            return;
        }
        if ($have > $size) {
            unlink($dest);
            $have = 0;
        }
        $fh = fopen($dest, 'ab');
        $h  = curl_init($url);
        curl_setopt_array($h, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_LOW_SPEED_LIMIT => 10240, CURLOPT_LOW_SPEED_TIME => 90,
            CURLOPT_USERAGENT => 'BacklinkAZ-SEO-Tool/' . APP_VERSION, CURLOPT_NOPROGRESS => false, CURLOPT_FAILONERROR => true]);
        if ($have > 0) {
            curl_setopt($h, CURLOPT_RANGE, $have . '-');
        }
        curl_setopt($h, CURLOPT_XFERINFOFUNCTION, function ($c, $dlTotal, $dl) use ($have, $size, $label) {
            try {
                cc_progress('download', 100 * ($have + $dl) / $size, 'Đang tải ' . $label . ': ' . cc_size_text((int) ($have + $dl)) . ' / ' . cc_size_text($size));
            } catch (RuntimeException $e) {
                return 1; // dừng tải
            }
            return 0;
        });
        $ok = curl_exec($h);
        $err = curl_error($h);
        curl_close($h);
        fclose($fh);
        clearstatcache(true, $dest);
        if (cc_state()['cancel']) {
            throw new RuntimeException('cancel');
        }
        if ($ok && filesize($dest) === $size) {
            return;
        }
        cc_state_set(['msg' => 'Mạng bị gián đoạn khi tải ' . $label . ' (' . $err . '), thử lại lần ' . $try]);
        sleep(min(60, 5 * $try));
    }
    throw new RuntimeException('Tải ' . basename($url) . ' thất bại nhiều lần');
}

/**
 * Đọc file gzip từng dòng theo khối lớn (giải nén từng phần, nhận cả file gồm nhiều khối gzip nối nhau);
 * $fn nhận mảng các dòng. Tiến độ tính theo số byte nén đã đọc. Trả về số dòng.
 */
function cc_gz_lines(string $file, callable $fn, string $step, string $label): int
{
    $size = max(1, (int) filesize($file));
    $fp   = fopen($file, 'rb');
    $ctx  = inflate_init(ZLIB_ENCODING_GZIP);
    $fed  = 0;   // số byte đã đưa vào khối gzip hiện tại
    $read = 0;
    $rest = '';
    $n    = 0;
    while (!feof($fp)) {
        $raw   = (string) fread($fp, 1 << 20);
        $read += strlen($raw);
        $data  = '';
        while ($raw !== '') {
            $fed += strlen($raw);
            $out  = @inflate_add($ctx, $raw, ZLIB_SYNC_FLUSH);
            if ($out === false) {
                throw new RuntimeException('File ' . basename($file) . ' bị hỏng, hãy xóa dữ liệu và tải lại');
            }
            $data .= $out;
            if (inflate_get_status($ctx) === ZLIB_STREAM_END) {
                // Hết một khối gzip: phần còn lại của $raw là khối tiếp theo
                $left = $fed - inflate_get_read_len($ctx);
                $raw  = $left > 0 ? substr($raw, -$left) : '';
                $ctx  = inflate_init(ZLIB_ENCODING_GZIP);
                $fed  = 0;
                if (trim($raw, "\0") === '') {
                    $raw = '';
                }
            } else {
                $raw = '';
            }
        }
        if ($data === '') {
            continue;
        }
        $chunk = $rest . $data;
        $cut   = strrpos($chunk, "\n");
        if ($cut === false) {
            $rest = $chunk;
            continue;
        }
        $rest  = (string) substr($chunk, $cut + 1);
        $lines = explode("\n", substr($chunk, 0, $cut));
        $n    += count($lines);
        $fn($lines);
        cc_progress($step, 100 * $read / $size, $label . ': đã đọc ' . number_format($n, 0, ',', '.') . ' dòng');
    }
    fclose($fp);
    if ($rest !== '') {
        $fn([$rest]);
        $n++;
    }
    return $n;
}

/** Bộ đệm theo ô: gom dòng, đủ thì ghi nối (gzip) vào file ô. */
final class CcBuckets
{
    private array $buf = [];

    public function __construct(private string $dir)
    {
        @mkdir($dir, 0775, true);
    }

    public function add(int $b, string $line): void
    {
        $this->buf[$b] = ($this->buf[$b] ?? '') . $line;
        if (strlen($this->buf[$b]) >= CC_FLUSH_BYTES) {
            $this->flush($b);
        }
    }

    public function flush(int $b): void
    {
        if (($this->buf[$b] ?? '') === '') {
            return;
        }
        file_put_contents($this->dir . '/' . $b . '.gz', gzencode($this->buf[$b], 1), FILE_APPEND);
        $this->buf[$b] = '';
    }

    public function flushAll(): void
    {
        foreach (array_keys($this->buf) as $b) {
            $this->flush($b);
        }
    }

    /** File ô gồm nhiều khối gzip nối nhau: gzread đọc liền hết các khối (gzdecode chỉ đọc khối đầu). */
    public function read(int $b): string
    {
        $f = $this->dir . '/' . $b . '.gz';
        if (!is_file($f)) {
            return '';
        }
        $g = gzopen($f, 'rb');
        $s = '';
        while (!gzeof($g)) {
            $s .= (string) gzread($g, 1 << 20);
        }
        gzclose($g);
        return $s;
    }
}

/**
 * Xây dữ liệu cho một bản phát hành: tải, chia ô, đếm ref domain, gộp điểm. Chạy tiếp được nếu bị dừng giữa chừng
 * (mỗi bước xong được ghi vào build/done.json). Xong thì thay bản cũ bằng bản mới.
 */
function cc_build(): void
{
    $st  = cc_state();
    $rel = (string) $st['release'];
    if ($rel === '' || $rel === 'latest') {
        $rel = cc_discover(true)[0] ?? '';
        if ($rel === '') {
            throw new RuntimeException('Không tìm thấy bản phát hành nào của Common Crawl trong 15 tháng gần đây');
        }
    }
    if (!cc_valid_release($rel)) {
        throw new RuntimeException('Tên bản phát hành không hợp lệ: ' . $rel);
    }
    $keep = (bool) $st['keep_edges'];
    $dir  = cc_dir('build/' . $rel);
    @mkdir($dir, 0775, true);
    $doneF = $dir . '/done.json';
    $done  = is_file($doneF) ? (json_decode((string) file_get_contents($doneF), true) ?: []) : [];
    $mark  = function (string $k, mixed $v = true) use (&$done, $doneF): void {
        $done[$k] = $v;
        file_put_contents($doneF, json_encode($done));
    };
    cc_state_set(['release' => $rel, 'step' => 'start', 'pct' => 0, 'error' => '', 'cancel' => false, 'started_at' => $st['started_at'] ?: now(), 'msg' => 'Bắt đầu xử lý bản ' . $rel]);

    // 1. Danh sách tên miền -> các ô (tên đảo, id); biết số tên miền N
    if (empty($done['vertices'])) {
        $f = $dir . '/vertices.txt.gz';
        cc_download(cc_file_url($rel, 'vertices'), $f, 'danh sách tên miền (bước 1/3)');
        cc_rmdir($dir . '/vb');
        $vb  = new CcBuckets($dir . '/vb');
        $max = -1;
        cc_gz_lines($f, function (array $lines) use ($vb, &$max) {
            foreach ($lines as $l) {
                $p = strpos($l, "\t");
                if ($p === false) {
                    continue;
                }
                $q   = strpos($l, "\t", $p + 1);
                $id  = (int) substr($l, 0, $p);
                $rev = $q === false ? substr($l, $p + 1) : substr($l, $p + 1, $q - $p - 1);
                $vb->add(cc_bucket($rev), $rev . "\t" . $id . "\n");
                if ($id > $max) {
                    $max = $id;
                }
            }
        }, 'vertices', 'Chia danh sách tên miền');
        $vb->flushAll();
        unlink($f);
        $mark('vertices', $max + 1);
    }
    $n = (int) $done['vertices'];

    // 2. Xếp hạng (harmonic centrality) -> các ô (tên đảo, hạng); biết số tên có hạng
    if (empty($done['ranks'])) {
        $f = $dir . '/ranks.txt.gz';
        cc_download(cc_file_url($rel, 'ranks'), $f, 'bảng xếp hạng (bước 2/3)');
        cc_rmdir($dir . '/rb');
        $rb   = new CcBuckets($dir . '/rb');
        $cols = null;
        $cnt  = 0;
        cc_gz_lines($f, function (array $lines) use ($rb, &$cols, &$cnt) {
            foreach ($lines as $l) {
                if ($l === '') {
                    continue;
                }
                $c = explode("\t", $l);
                if ($l[0] === '#') {
                    $cols = cc_rank_columns($c);
                    continue;
                }
                $cols ??= cc_rank_columns(null, $c);
                $pos = (int) ($c[$cols[0]] ?? 0);
                $rev = (string) ($c[$cols[1]] ?? '');
                if ($pos > 0 && $rev !== '') {
                    $rb->add(cc_bucket($rev), $rev . "\t" . $pos . "\n");
                    $cnt++;
                }
            }
        }, 'ranks', 'Đọc bảng xếp hạng');
        $rb->flushAll();
        unlink($f);
        $mark('ranks', $cnt);
    }
    $ranked = (int) $done['ranks'];

    // 3. Liên kết: đếm số tên miền trỏ tới mỗi id (bộ đếm 4 byte / tên, khoảng 480 MB cho 120 triệu tên)
    $countsF = $dir . '/counts.bin';
    $edgesF  = $dir . '/edges.txt.gz';
    if (empty($done['edges'])) {
        cc_download(cc_file_url($rel, 'edges'), $edgesF, 'danh sách liên kết (bước 3/3, file lớn nhất)');
        $buf   = str_repeat("\0", $n * 4);
        $edges = cc_gz_lines($edgesF, function (array $lines) use (&$buf, $n) {
            foreach ($lines as $l) {
                $p = strpos($l, "\t");
                if ($p === false) {
                    continue;
                }
                $to = (int) substr($l, $p + 1);
                if ($to < 0 || $to >= $n) {
                    continue;
                }
                $o = $to << 2;
                $c = ord($buf[$o]);
                if ($c < 255) {
                    $buf[$o] = chr($c + 1);
                } else {
                    $buf[$o] = "\0";
                    $k       = $o + 1;
                    while (($c = ord($buf[$k])) === 255) {
                        $buf[$k] = "\0";
                        $k++;
                    }
                    $buf[$k] = chr($c + 1);
                }
            }
        }, 'edges', 'Đếm ref domain');
        file_put_contents($countsF, $buf);
        unset($buf);
        if (!$keep) {
            unlink($edgesF); // tiết kiệm chỗ: không giữ file liên kết 13 GB
        }
        $mark('edges', $edges);
    }

    // 4. Gộp từng ô: tên, id, số ref domain, điểm, hạng
    cc_progress('merge', 0, 'Gộp dữ liệu', true);
    $out = $dir . '/out';
    cc_rmdir($out);
    @mkdir($out . '/x', 0775, true);
    if ($keep) {
        @mkdir($out . '/b', 0775, true);
    }
    $counts = (string) file_get_contents($countsF);
    $vb     = new CcBuckets($dir . '/vb');
    $rb     = new CcBuckets($dir . '/rb');
    $logR   = log(max(2, $ranked));
    $withRd = 0;
    for ($b = 0; $b < CC_BUCKETS; $b++) {
        $rank = [];
        foreach (explode("\n", $rb->read($b)) as $l) {
            if (($p = strpos($l, "\t")) !== false) {
                $rank[substr($l, 0, $p)] = (int) substr($l, $p + 1);
            }
        }
        $txt = '';
        foreach (explode("\n", $vb->read($b)) as $l) {
            if (($p = strpos($l, "\t")) === false) {
                continue;
            }
            $rev = substr($l, 0, $p);
            $id  = (int) substr($l, $p + 1);
            $rd  = $id < $n ? unpack('V', $counts, $id << 2)[1] : 0;
            $pos = $rank[$rev] ?? null;
            $sc  = $pos ? max(0, min(100, (int) round(100 * (1 - log($pos) / $logR)))) : '';
            $txt .= $rev . "\t" . $id . "\t" . $rd . "\t" . $sc . "\t" . ($pos ?? '') . "\n";
            $withRd += $rd > 0 ? 1 : 0;
        }
        cc_write_bin($b, $txt, $out . '/x');
        if ($keep) {
            file_put_contents($out . '/b/' . $b . '.gz', gzencode($txt, 6)); // cần tên + id để lấy danh sách ref domain
        }
        cc_progress('merge', 100 * ($b + 1) / CC_BUCKETS, 'Gộp dữ liệu: ô ' . ($b + 1) . '/' . CC_BUCKETS);
    }
    unset($counts);
    $meta = ['release' => $rel, 'domains' => $n, 'with_rd' => $withRd, 'ranked' => $ranked, 'edges' => (int) $done['edges'], 'built_at' => now(), 'keep_edges' => $keep, 'bin' => true];
    file_put_contents($out . '/meta.json', json_encode($meta, JSON_UNESCAPED_SLASHES));
    if ($keep && is_file($edgesF)) {
        rename($edgesF, $out . '/edges.txt.gz');
    }

    // 5. Thay bản cũ bằng bản mới, xóa thư mục tạm
    cc_rmdir(cc_dir('data.old'));
    if (is_dir(cc_dir('data'))) {
        rename(cc_dir('data'), cc_dir('data.old'));
    }
    rename($out, cc_dir('data'));
    cc_rmdir(cc_dir('data.old'));
    cc_rmdir(cc_dir('build'));
    cc_state_set(['want' => '', 'step' => 'ready', 'pct' => 100, 'error' => '', 'cancel' => false, 'started_at' => '', 'msg' => 'Đã xong bản ' . $rel . ': ' . number_format($n, 0, ',', '.') . ' tên miền']);
}

/** Cột "hạng harmonic centrality" và cột tên miền trong file ranks (đọc theo dòng tiêu đề, hoặc đoán theo dòng đầu). */
function cc_rank_columns(?array $head, ?array $row = null): array
{
    if ($head) {
        $pos = $name = null;
        foreach ($head as $i => $h) {
            $h = strtolower(ltrim($h, '#'));
            if ($pos === null && str_contains($h, 'harmonic') && str_contains($h, 'pos')) {
                $pos = $i;
            }
            if ($name === null && (str_contains($h, '_rev') || str_contains($h, 'domain') || str_contains($h, 'host'))) {
                $name = $i;
            }
        }
        return [$pos ?? 0, $name ?? count($head) - 1];
    }
    foreach ((array) $row as $i => $v) {
        if (!is_numeric($v) && str_contains((string) $v, '.') && !preg_match('/^[\d.eE+-]+$/', (string) $v)) {
            return [0, $i];
        }
    }
    return [0, count((array) $row) - 1];
}

/* ---------- Danh sách ref domain (khi giữ file liên kết) ---------- */

/** Một lượt đọc file liên kết cho tối đa CC_LIST_TARGETS tên đang chờ. Trả về số tên đã xong. */
function cc_run_lists(): int
{
    $meta = cc_meta();
    $jobs = rows("SELECT * FROM cc_lists WHERE status = 'wait' ORDER BY id LIMIT " . CC_LIST_TARGETS);
    if (!$meta || !$jobs) {
        return 0;
    }
    q("UPDATE cc_lists SET status = 'run' WHERE id IN (" . implode(',', array_map(fn($j) => (int) $j['id'], $jobs)) . ')');
    $hit     = cc_lookup_text(array_unique(array_column($jobs, 'domain')));
    $targets = [];
    foreach ($jobs as $j) {
        if (isset($hit[$j['domain']])) {
            $targets[$hit[$j['domain']]['id']] = true;
        }
    }
    $from = [];
    $tot  = [];
    if ($targets) {
        cc_gz_lines(cc_dir('data/edges.txt.gz'), function (array $lines) use ($targets, &$from, &$tot) {
            foreach ($lines as $l) {
                $p = strpos($l, "\t");
                if ($p === false) {
                    continue;
                }
                $to = (int) substr($l, $p + 1);
                if (isset($targets[$to])) {
                    $tot[$to] = ($tot[$to] ?? 0) + 1;
                    if ($tot[$to] <= CC_LIST_CAP) {
                        $from[$to][] = (int) substr($l, 0, $p);
                    }
                }
            }
        }, 'lists', 'Lấy danh sách ref domain cho ' . count($targets) . ' tên');
    }
    // id -> tên, số ref domain, điểm: đọc lần lượt các ô
    $need = [];
    foreach ($from as $ids) {
        foreach ($ids as $id) {
            $need[$id] = true;
        }
    }
    $info = [];
    if ($need) {
        for ($b = 0; $b < CC_BUCKETS; $b++) {
            foreach (explode("\n", substr(cc_bucket_text($b), 1)) as $l) {
                $f = explode("\t", $l);
                if (isset($f[1]) && isset($need[(int) $f[1]])) {
                    $info[(int) $f[1]] = [cc_rev($f[0]), (int) $f[2], $f[3] === '' ? -1 : (int) $f[3]];
                }
            }
        }
    }
    @mkdir(cc_dir('lists'), 0775, true);
    foreach ($jobs as $j) {
        $id   = $hit[$j['domain']]['id'] ?? null;
        $list = [];
        foreach ($id !== null ? ($from[$id] ?? []) : [] as $fid) {
            if (isset($info[$fid])) {
                $list[] = $info[$fid];
            }
        }
        usort($list, fn($a, $b) => [$b[2], $b[1], $a[0]] <=> [$a[2], $a[1], $b[0]]);
        $csv = '';
        foreach ($list as $r) {
            $csv .= $r[0] . "\t" . $r[1] . "\t" . ($r[2] < 0 ? '' : $r[2]) . "\n";
        }
        file_put_contents(cc_dir('lists/' . (int) $j['id'] . '.gz'), gzencode($csv, 6));
        $total = $id !== null ? ($tot[$id] ?? 0) : 0;
        q("UPDATE cc_lists SET status = 'done', total = ?, release_name = ?, done_at = ?, note = ? WHERE id = ?",
            [$total, $meta['release'], now(), $total > CC_LIST_CAP ? 'Giữ ' . number_format(CC_LIST_CAP, 0, ',', '.') . ' tên đầu tiên' : null, $j['id']]);
    }
    return count($jobs);
}

/** Đọc danh sách ref domain đã lấy: mảng [tên, ref domain của tên đó, điểm|-1]. */
function cc_list_rows(int $listId, int $limit = 0): array
{
    $f = cc_dir('lists/' . $listId . '.gz');
    if (!is_file($f)) {
        return [];
    }
    $out = [];
    foreach (explode("\n", (string) gzdecode((string) file_get_contents($f))) as $l) {
        if ($l === '') {
            continue;
        }
        $c     = explode("\t", $l);
        $out[] = [$c[0], (int) $c[1], $c[2] === '' ? null : (int) $c[2]];
        if ($limit && count($out) >= $limit) {
            break;
        }
    }
    return $out;
}
