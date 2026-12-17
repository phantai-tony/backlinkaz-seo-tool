<?php
/**
 * Quét Google Maps: gom địa điểm (tên, danh mục, điện thoại, website, số sao, số đánh giá, địa chỉ) của một từ khóa
 * trong một khu vực (tỉnh, thành phố, quốc gia). Miễn phí: không API trả phí, không cần trình duyệt.
 *  - Ranh giới khu vực lấy từ OpenStreetMap (Nominatim).
 *  - Khu vực chia thành lưới ô. Mỗi ô hỏi đúng đường dữ liệu mà trang Google Maps tự dùng (/search?tbm=map), 20 địa điểm
 *    mỗi lượt. Link của đường dữ liệu đó lấy từ chính trang Google Maps, theo hai cách (v0.27.1):
 *      + Link không có chữ ký: dùng làm mẫu, công cụ chỉ đổi từ khóa, tâm ô, mức zoom và vị trí trang (1 lượt gọi mỗi trang).
 *      + Link có chữ ký (tham số sig) hoặc Google từ chối yêu cầu dựng từ mẫu: với mỗi ô, mở trang Google Maps đúng khung
 *        nhìn của ô rồi gọi link trang đó đưa ra, đúng nguyên văn (2 lượt gọi mỗi ô, không lật trang). Công cụ không bao
 *        giờ tự tạo, sửa hay bỏ chữ ký.
 *      + v0.27.2: câu trả lời của link có chữ ký không ở dạng dữ liệu đọc được (đo trên VPS ngày 16/12/2026). Công cụ không
 *        tìm cách giải mã: trang nào đưa link có chữ ký thì bỏ qua, ô chờ lượt sau; GM_SIGNED_LIMIT trang liên tiếp như
 *        vậy thì mọi lượt quét nghỉ GM_SIGNED_HOLD giây.
 *  - Ô còn đầy kết quả thì lật trang hoặc chia 4 ô nhỏ hơn. Địa điểm trùng gộp theo mã của Google, rồi lọc theo ranh giới.
 *  - Hỏi chậm, mỗi lúc một yêu cầu cho cả hệ thống, có trần số lượt mỗi ngày. Khi Google báo giới hạn (HTTP 429, trang
 *    /sorry/) thì mọi lượt quét dừng lại và chờ quản trị viên bấm chạy tiếp. Công cụ không tìm cách vượt qua giới hạn đó.
 */
declare(strict_types=1);

const GM_PAGE          = 20;     // số địa điểm Google trả mỗi lượt
const GM_MAX_KEYWORDS  = 20;
const GM_MIN_ZOOM      = 10;
const GM_MAX_ZOOM      = 16;     // ô nhỏ nhất: khoảng 1,8 × 1,4 km (nhỏ hơn nữa khi Google không nhận lật trang)
const GM_START_CELLS   = 120;    // lưới ban đầu: mức zoom lớn nhất mà số ô không vượt con số này
const GM_MAX_CELLS     = 6000;   // số ô ban đầu × số từ khóa tối đa của một lượt quét
const GM_MAX_CALLS     = 30000;  // một lượt quét dừng lại khi đã dùng chừng này lượt gọi
const GM_STOP_BELOW    = 6;      // trang có ít hơn 6/20 địa điểm nằm trong ô: trong ô không còn gì mới
const GM_SPLIT_FROM    = 16;     // trang có từ 16/20 địa điểm nằm trong ô: chia 4 ngay, không cần lật trang
const GM_MAX_PAGES     = 8;      // số trang tối đa của một ô đã nhỏ hết mức
const GM_CELL_FILL     = 0.8;    // ô lưới chiếm 80% khung nhìn, để các ô chờm lên nhau
const GM_TPL_TTL       = 21600;  // giữ mẫu yêu cầu tối đa 6 giờ (bị Google từ chối thì bỏ ngay)
const GM_SIGNED_LIMIT  = 10;     // chừng này trang liên tiếp chỉ đưa link có chữ ký thì các lượt quét tạm nghỉ
const GM_SIGNED_HOLD   = 10800;  // nghỉ 3 giờ rồi tự thử lại
const GM_VIEW_W        = 1024;
const GM_VIEW_H        = 768;
const GM_FOV           = 13.1;
const GM_EARTH         = 6371010.0;
const GM_DEG           = 111194.93;  // mét trên một độ vĩ
const GM_NEAR_M        = 5000;   // địa điểm ngoài khu vực cách ranh giới tới 5 km: nhóm "sát ranh giới"; xa hơn: nhóm "ở xa"

/** Website không phải của riêng địa điểm (mạng xã hội, sàn, trang đặt chỗ): hiện link nhưng không gửi sang Tìm email. */
const GM_NOT_OWN = ['facebook.com', 'fb.com', 'fb.me', 'm.me', 'messenger.com', 'zalo.me', 'instagram.com', 'tiktok.com', 'youtube.com', 'youtu.be',
    'linktr.ee', 'twitter.com', 'x.com', 'linkedin.com', 'pinterest.com', 'google.com', 'goo.gl', 'g.page', 'business.site', 'bit.ly', 'shopee.vn', 'lazada.vn',
    'tiki.vn', 'sendo.vn', 'booking.com', 'agoda.com', 'traveloka.com', 'tripadvisor.com', 'tripadvisor.com.vn', 'foody.vn', 'shopeefood.vn', 'grab.com',
    'airbnb.com', 'airbnb.com.vn', 'wa.me', 'whatsapp.com', 't.me', 'telegram.me', 'threads.net', 'threads.com', 'beacons.ai', 'taplink.cc'];

const GM_STATUS = [
    'running' => ['Đang quét', 'warning'],
    'paused'  => ['Tạm dừng', 'neutral'],
    'failed'  => ['Dừng vì lỗi', 'serious'],
    'done'    => ['Xong', 'good'],
];

function gm_schema(string $pk, string $tail, bool $mysql): array
{
    $big = $mysql ? 'MEDIUMTEXT' : 'TEXT';
    return [
        "CREATE TABLE IF NOT EXISTS gm_scans (
            id $pk, user_id BIGINT NOT NULL, name VARCHAR(150) NOT NULL, note VARCHAR(300) NULL,
            area VARCHAR(255) NOT NULL, area_kind VARCHAR(40) NOT NULL DEFAULT '', bbox VARCHAR(120) NOT NULL, boundary $big NULL,
            keywords TEXT NOT NULL, lang VARCHAR(8) NOT NULL DEFAULT 'vi', zoom INT NOT NULL DEFAULT 12,
            status VARCHAR(12) NOT NULL DEFAULT 'running', reason VARCHAR(300) NULL, paging TINYINT NOT NULL DEFAULT 1,
            calls INT NOT NULL DEFAULT 0, fails INT NOT NULL DEFAULT 0, em_batches VARCHAR(255) NULL,
            created_at DATETIME NOT NULL, last_at DATETIME NULL, finished_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS gm_cells (
            id $pk, scan_id BIGINT NOT NULL, kw INT NOT NULL DEFAULT 0,
            south DOUBLE NOT NULL, west DOUBLE NOT NULL, north DOUBLE NOT NULL, east DOUBLE NOT NULL, zoom INT NOT NULL,
            page INT NOT NULL DEFAULT 0, status VARCHAR(10) NOT NULL DEFAULT 'pending', found INT NOT NULL DEFAULT 0, fresh INT NOT NULL DEFAULT 0,
            sig CHAR(40) NULL, tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, note VARCHAR(200) NULL, link TEXT NULL, link_at DATETIME NULL)$tail",
        "CREATE TABLE IF NOT EXISTS gm_drafts (id $pk, token CHAR(24) NOT NULL, user_id BIGINT NOT NULL, data $big NOT NULL, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS gm_places (
            id $pk, scan_id BIGINT NOT NULL, fid VARCHAR(48) NOT NULL, place_id VARCHAR(64) NOT NULL DEFAULT '',
            name VARCHAR(255) NOT NULL, cats VARCHAR(500) NOT NULL DEFAULT '', phone VARCHAR(40) NOT NULL DEFAULT '', phone_intl VARCHAR(40) NOT NULL DEFAULT '',
            website VARCHAR(700) NOT NULL DEFAULT '', domain VARCHAR(190) NOT NULL DEFAULT '', own_site TINYINT NOT NULL DEFAULT 0,
            address VARCHAR(500) NOT NULL DEFAULT '', lat DOUBLE NULL, lng DOUBLE NULL, rating DECIMAL(3,1) NULL, reviews INT NULL,
            kw INT NOT NULL DEFAULT 0, inside TINYINT NOT NULL DEFAULT 1, found_at DATETIME NOT NULL, out_m INT NULL)$tail",
    ];
}

/** Cột thêm sau (lỗi = đã có, bỏ qua). v0.27.1: link dữ liệu của trang Google Maps cho từng ô và lúc lấy. */
function gm_columns(): array
{
    return ['ALTER TABLE gm_cells ADD COLUMN link TEXT NULL', 'ALTER TABLE gm_cells ADD COLUMN link_at DATETIME NULL', 'ALTER TABLE gm_places ADD COLUMN out_m INT NULL'];
}

function gm_indexes(): array
{
    return [
        'gm_scans_user'  => 'CREATE INDEX gm_scans_user ON gm_scans (user_id)',
        'gm_cells_queue' => 'CREATE INDEX gm_cells_queue ON gm_cells (scan_id, status)',
        'gm_places_key'  => 'CREATE UNIQUE INDEX gm_places_key ON gm_places (scan_id, fid)',
        'gm_places_dom'  => 'CREATE INDEX gm_places_dom ON gm_places (scan_id, domain)',
        'gm_drafts_token' => 'CREATE UNIQUE INDEX gm_drafts_token ON gm_drafts (token)',
    ];
}

/* ---------- Quyền dùng và cài đặt ---------- */

/** Ai được quét: quản trị viên, hoặc mọi tài khoản nếu quản trị viên đã bật. Mọi lượt gọi đi từ cùng một địa chỉ IP của máy chủ. */
function gm_allowed(?array $user): bool
{
    return $user && ((int) $user['is_admin'] === 1 || setting('gm_all_users') === '1');
}

/** Số giây giữa hai lượt gọi Google (ít nhất 3). */
function gm_gap(): float
{
    $s = (float) setting('gm_gap', (string) (cfg('maps_gap_ms', 5000) / 1000));
    return max(cfg('maps_mock', '') !== '' ? 0.02 : 3.0, min(120.0, $s)); // máy giả lập khi kiểm thử không cần giãn cách
}

function gm_daily_cap(): int
{
    return max(100, min(50000, (int) setting('gm_daily_cap', (string) cfg('maps_daily_cap', 5000))));
}

/** Địa chỉ gốc để gọi Google (khi kiểm thử, cfg maps_mock chuyển sang máy giả lập). */
function gm_base(): string
{
    $mock = (string) cfg('maps_mock', '');
    return $mock !== '' ? rtrim($mock, '/') . '/google' : 'https://www.google.com';
}

function gm_osm_base(): string
{
    $mock = (string) cfg('maps_mock', '');
    return $mock !== '' ? rtrim($mock, '/') . '/nominatim' : 'https://nominatim.openstreetmap.org';
}

function gm_meta(string $key): ?string
{
    $v = val('SELECT v FROM meta WHERE k = ?', [$key]);
    return $v === null ? null : (string) $v;
}

function gm_meta_set(string $key, ?string $value): void
{
    q('DELETE FROM meta WHERE k = ?', [$key]);
    if ($value !== null) {
        q('INSERT INTO meta (k, v) VALUES (?, ?)', [$key, $value]);
    }
}

/** Tình trạng chung: ['blocked_at' => giờ UTC, 'reason' => chữ] khi Google đang giới hạn, mảng rỗng khi bình thường. */
function gm_state(): array
{
    $j = json_decode((string) gm_meta('gm:state'), true);
    return is_array($j) ? $j : [];
}

function gm_block(string $reason): void
{
    gm_meta_set('gm:state', json_encode(['blocked_at' => now(), 'reason' => $reason], JSON_UNESCAPED_UNICODE));
}

function gm_day_key(): string
{
    return 'gm:day:' . gmdate('Ymd', time() + 7 * 3600);
}

function gm_calls_today(): int
{
    return (int) gm_meta(gm_day_key());
}

function gm_count_call(?int $scanId): void
{
    gm_meta_set(gm_day_key(), (string) (gm_calls_today() + 1));
    gm_meta_set('gm:next', sprintf('%.3F', microtime(true) + gm_gap()));
    if ($scanId) {
        q('UPDATE gm_scans SET calls = calls + 1, last_at = ? WHERE id = ?', [now(), $scanId]);
        // Dừng ở mỗi mốc GM_MAX_CALLS lượt gọi; bấm Quét tiếp thì chạy tới mốc kế
        if ((int) val('SELECT calls FROM gm_scans WHERE id = ?', [$scanId]) % GM_MAX_CALLS === 0) {
            q("UPDATE gm_scans SET status = 'paused', reason = ? WHERE id = ? AND status = 'running'", ['Lượt quét đã dùng thêm ' . lc_n(GM_MAX_CALLS) . ' lượt gọi. Hãy xem kết quả; nếu cần quét tiếp, bấm Quét tiếp.', $scanId]);
        }
    }
}

/* ---------- Hình học: mức zoom, ô lưới, ranh giới ---------- */

/** Mét trên mỗi điểm ảnh ở một vĩ độ và mức zoom, theo cách Google Maps tính. */
function gm_mpp(float $lat, int $zoom): float
{
    return 2 * M_PI * GM_EARTH * cos(deg2rad($lat)) / (256 * 2 ** $zoom);
}

/** Tham số 1d của pb: độ cao máy ảnh (mét) để khung 1024×768 hiện đúng mức zoom đó. */
function gm_dist(float $lat, int $zoom): float
{
    return GM_VIEW_H * gm_mpp($lat, $zoom) / (2 * tan(deg2rad(GM_FOV / 2)));
}

/** Kích thước một ô lưới ở mức zoom, tính bằng độ: [cao, rộng]. */
function gm_cell_size(float $lat, int $zoom): array
{
    return [GM_CELL_FILL * GM_VIEW_H * gm_mpp($lat, $zoom) / GM_DEG, GM_CELL_FILL * GM_VIEW_W * 360 / (256 * 2 ** $zoom)];
}

function gm_num(float $v, int $dec = 7): string
{
    $s = rtrim(rtrim(sprintf('%.' . $dec . 'F', $v), '0'), '.');
    return $s === '' || $s === '-0' ? '0' : $s;
}

/** GeoJSON Polygon / MultiPolygon -> danh sách đa giác [[vòng ngoài, lỗ…], …]; null khi không phải vùng. */
function gm_polys(?array $geo): ?array
{
    $type = (string) ($geo['type'] ?? '');
    $c    = $geo['coordinates'] ?? null;
    if (!is_array($c)) {
        return null;
    }
    $polys = $type === 'Polygon' ? [$c] : ($type === 'MultiPolygon' ? $c : null);
    if (!$polys) {
        return null;
    }
    $out = [];
    foreach ($polys as $poly) {
        $rings = [];
        foreach ((array) $poly as $ring) {
            $pts = [];
            foreach ((array) $ring as $p) {
                if (is_array($p) && isset($p[0], $p[1]) && is_numeric($p[0]) && is_numeric($p[1])) {
                    $pts[] = [(float) $p[0], (float) $p[1]];
                }
            }
            if (count($pts) >= 4) {
                $rings[] = $pts;
            } elseif (!$rings) {
                continue 2; // vòng ngoài hỏng: bỏ cả đa giác
            }
        }
        if ($rings) {
            $out[] = $rings;
        }
    }
    return $out ?: null;
}

/** Rút gọn một vòng (Douglas–Peucker, không đệ quy). $eps tính bằng độ. */
function gm_simplify_ring(array $pts, float $eps): array
{
    $n = count($pts);
    if ($n < 6) {
        return $pts;
    }
    $keep  = array_fill(0, $n, false);
    $keep[0] = $keep[$n - 1] = true;
    $stack = [[0, $n - 1]];
    while ($stack) {
        [$a, $b] = array_pop($stack);
        if ($b - $a < 2) {
            continue;
        }
        [$ax, $ay] = $pts[$a];
        [$bx, $by] = $pts[$b];
        $dx  = $bx - $ax;
        $dy  = $by - $ay;
        $len = $dx * $dx + $dy * $dy;
        $max = -1.0;
        $at  = -1;
        for ($i = $a + 1; $i < $b; $i++) {
            [$px, $py] = $pts[$i];
            if ($len == 0.0) {
                $d = ($px - $ax) ** 2 + ($py - $ay) ** 2;
            } else {
                $t = max(0.0, min(1.0, (($px - $ax) * $dx + ($py - $ay) * $dy) / $len));
                $d = ($px - $ax - $t * $dx) ** 2 + ($py - $ay - $t * $dy) ** 2;
            }
            if ($d > $max) {
                $max = $d;
                $at  = $i;
            }
        }
        if ($max > $eps * $eps) {
            $keep[$at] = true;
            $stack[]   = [$a, $at];
            $stack[]   = [$at, $b];
        }
    }
    $out = [];
    foreach ($pts as $i => $p) {
        if ($keep[$i]) {
            $out[] = $p;
        }
    }
    return count($out) >= 4 ? $out : $pts;
}

/** Rút gọn ranh giới xuống tối đa $max điểm (mảnh quá nhỏ sau khi rút gọn bị bỏ, trừ mảnh lớn nhất). */
function gm_simplify(array $polys, int $max = 3000): array
{
    $count = fn(array $ps): int => array_sum(array_map(fn($rings) => array_sum(array_map('count', $rings)), $ps));
    $eps   = 0.0004;
    $cur   = $polys;
    for ($i = 0; $i < 12 && $count($cur) > $max; $i++) {
        $cur = [];
        foreach ($polys as $rings) {
            $r2 = [];
            foreach ($rings as $k => $ring) {
                $s = gm_simplify_ring($ring, $eps);
                if (count($s) >= 5 || ($k === 0 && count($ring) > 40)) {
                    $r2[] = $s;
                } elseif ($k === 0) {
                    continue 2;
                }
            }
            if ($r2) {
                $cur[] = $r2;
            }
        }
        if (!$cur) { // mọi mảnh đều nhỏ: giữ mảnh nhiều điểm nhất
            usort($polys, fn($a, $b) => count($b[0]) <=> count($a[0]));
            $cur = [[gm_simplify_ring($polys[0][0], $eps)]];
        }
        $eps *= 2;
    }
    return $cur;
}

function gm_in_ring(float $lat, float $lng, array $ring): bool
{
    $in = false;
    $n  = count($ring);
    for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
        [$xi, $yi] = $ring[$i];
        [$xj, $yj] = $ring[$j];
        if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
            $in = !$in;
        }
    }
    return $in;
}

/** Điểm có nằm trong ranh giới không. $tolM > 0: nhận cả điểm ngoài ranh giới trong khoảng đó (ranh giới đã rút gọn). */
function gm_inside(float $lat, float $lng, ?array $polys, array $bbox, float $tolM = 0.0): bool
{
    $tol = $tolM / GM_DEG;
    if ($lat < $bbox[0] - $tol || $lat > $bbox[2] + $tol || $lng < $bbox[1] - 2 * $tol || $lng > $bbox[3] + 2 * $tol) {
        return false;
    }
    if (!$polys) {
        return true;
    }
    foreach ($polys as $rings) {
        if (gm_in_ring($lat, $lng, $rings[0])) {
            $hole = false;
            foreach (array_slice($rings, 1) as $h) {
                if (gm_in_ring($lat, $lng, $h)) {
                    $hole = true;
                    break;
                }
            }
            if (!$hole) {
                return true;
            }
        }
    }
    if ($tol <= 0) {
        return false;
    }
    $kx = cos(deg2rad($lat));
    foreach ($polys as $rings) {
        $ring = $rings[0];
        $n    = count($ring);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $ax = ($ring[$j][0] - $lng) * $kx;
            $ay = $ring[$j][1] - $lat;
            $bx = ($ring[$i][0] - $lng) * $kx;
            $by = $ring[$i][1] - $lat;
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $l  = $dx * $dx + $dy * $dy;
            $t  = $l == 0.0 ? 0.0 : max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $l));
            if (($ax + $t * $dx) ** 2 + ($ay + $t * $dy) ** 2 <= $tol * $tol) {
                return true;
            }
        }
    }
    return false;
}

/** Ô [nam, tây, bắc, đông] có chạm khu vực không. */
function gm_rect_hits(array $r, ?array $polys, array $bbox): bool
{
    [$s, $w, $n, $e] = $r;
    if ($n < $bbox[0] || $s > $bbox[2] || $e < $bbox[1] || $w > $bbox[3]) {
        return false;
    }
    if (!$polys) {
        return true;
    }
    for ($i = 0; $i <= 3; $i++) {
        for ($j = 0; $j <= 3; $j++) {
            if (gm_inside($s + ($n - $s) * $i / 3, $w + ($e - $w) * $j / 3, $polys, $bbox)) {
                return true;
            }
        }
    }
    foreach ($polys as $rings) {
        foreach ($rings[0] as [$x, $y]) {
            if ($y >= $s && $y <= $n && $x >= $w && $x <= $e) {
                return true;
            }
        }
    }
    return false;
}

/** Lưới ô phủ khu vực ở một mức zoom. Trả về null khi số ô vượt $limit. */
function gm_grid(array $bbox, ?array $polys, int $zoom, int $limit = 2000): ?array
{
    [$s, $w, $n, $e] = $bbox;
    if ($e <= $w || $n <= $s) {
        return [];
    }
    // Ước lượng trước theo diện tích khung bao, để không dựng những lưới quá lớn
    [$h0, $w0] = gm_cell_size(($s + $n) / 2, $zoom);
    if (($n - $s) / $h0 * ($e - $w) / $w0 > $limit * 6) {
        return null;
    }
    $cells = [];
    for ($lat = $s; $lat < $n;) {
        [$h, $wd] = gm_cell_size(min(85.0, abs($lat)), $zoom);
        $h        = max($h, 1e-4);
        for ($lng = $w; $lng < $e; $lng += $wd) {
            $r = [$lat, $lng, $lat + $h, $lng + $wd];
            if (gm_rect_hits($r, $polys, $bbox)) {
                $cells[] = $r;
                if (count($cells) > $limit) {
                    return null;
                }
            }
        }
        $lat += $h;
    }
    return $cells;
}

/**
 * Mức zoom bắt đầu và lưới ban đầu của một khu vực: [zoom, các ô]. Khu vực quá rộng: [0, []].
 * Chọn mức zoom lớn nhất mà số ô không vượt GM_START_CELLS (riêng mức thấp nhất cho tới 1.500 ô). Số ô được ước lượng
 * theo diện tích trước, rồi mới dựng lưới, trên bản ranh giới thô (tối đa 500 điểm) cho nhanh.
 */
function gm_start_grid(array $bbox, ?array $polys): array
{
    $coarse = $polys ? gm_simplify($polys, 500) : null;
    $km2    = gm_area_km2($coarse, $bbox);
    $mid    = ($bbox[0] + $bbox[2]) / 2;
    for ($z = 14; $z >= GM_MIN_ZOOM; $z--) {
        [$h, $w] = gm_cell_size($mid, $z);
        $cell    = $h * $w * cos(deg2rad($mid)) * (GM_DEG / 1000) ** 2;
        if ($z > GM_MIN_ZOOM && $km2 / $cell > GM_START_CELLS * 1.2) {
            continue; // chắc chắn vượt số ô: không cần dựng lưới
        }
        $g = gm_grid($bbox, $coarse, $z, $z === GM_MIN_ZOOM ? 1500 : GM_START_CELLS);
        if ($g !== null && $g) {
            return [$z, $g];
        }
    }
    return [0, []];
}

/** Diện tích gần đúng (km²) của ranh giới, hoặc của khung bao khi không có ranh giới. */
function gm_area_km2(?array $polys, array $bbox): float
{
    $ring = function (array $pts): float {
        $k = cos(deg2rad(array_sum(array_column($pts, 1)) / count($pts)));
        $a = 0.0;
        $n = count($pts);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $a += $pts[$j][0] * $pts[$i][1] - $pts[$i][0] * $pts[$j][1];
        }
        return abs($a) / 2 * $k * (GM_DEG / 1000) ** 2;
    };
    if (!$polys) {
        return ($bbox[2] - $bbox[0]) * ($bbox[3] - $bbox[1]) * cos(deg2rad(($bbox[0] + $bbox[2]) / 2)) * (GM_DEG / 1000) ** 2;
    }
    $sum = 0.0;
    foreach ($polys as $rings) {
        $sum += $ring($rings[0]);
        foreach (array_slice($rings, 1) as $h) {
            $sum -= $ring($h);
        }
    }
    return max(0.0, $sum);
}

/* ---------- Tìm khu vực trên OpenStreetMap ---------- */

function gm_kind_label(string $type): string
{
    return [
        'country' => 'Quốc gia', 'state' => 'Tỉnh / thành phố', 'province' => 'Tỉnh / thành phố', 'region' => 'Vùng', 'state_district' => 'Vùng',
        'city' => 'Thành phố', 'county' => 'Quận / huyện', 'district' => 'Quận / huyện', 'city_district' => 'Quận', 'municipality' => 'Thành phố / thị xã',
        'town' => 'Thị xã / thị trấn', 'borough' => 'Quận', 'suburb' => 'Phường', 'quarter' => 'Phường', 'village' => 'Xã', 'neighbourhood' => 'Khu dân cư',
        'administrative' => 'Đơn vị hành chính', 'island' => 'Đảo',
    ][$type] ?? 'Khu vực';
}

/**
 * Tìm khu vực theo tên. Trả về [danh sách ứng viên, lỗi]. Mỗi ứng viên: name, kind, bbox [nam, tây, bắc, đông],
 * polys (ranh giới đã rút gọn hoặc null), km2, zoom, cells (lưới ban đầu).
 */
function gm_geocode(string $q): array
{
    $url = gm_osm_base() . '/search?' . http_build_query(['q' => $q, 'format' => 'jsonv2', 'polygon_geojson' => 1, 'polygon_threshold' => 0.003, 'limit' => 5, 'accept-language' => 'vi', 'dedupe' => 1]);
    $res = Http::get($url, 8_000_000, 30, 'application/json'); // ranh giới đã được OpenStreetMap rút gọn (khoảng 300 m) nên nhẹ
    if ($res['status'] !== 200) {
        return [[], $res['status'] === 429 ? 'OpenStreetMap đang giới hạn lượt hỏi. Hãy thử lại sau một phút.' : 'Không hỏi được OpenStreetMap (' . ($res['status'] ? 'HTTP ' . $res['status'] : 'không kết nối được') . '). Hãy thử lại sau.'];
    }
    $list = json_decode($res['body'], true);
    if (!is_array($list)) {
        return [[], 'OpenStreetMap trả dữ liệu không đọc được. Hãy thử lại.'];
    }
    $out = [];
    foreach ($list as $it) {
        $bb = $it['boundingbox'] ?? null; // [nam, bắc, tây, đông]
        if (!is_array($bb) || count($bb) < 4) {
            continue;
        }
        $bbox  = [(float) $bb[0], (float) $bb[2], (float) $bb[1], (float) $bb[3]];
        $polys = gm_polys(is_array($it['geojson'] ?? null) ? $it['geojson'] : null);
        if (!$polys && ($bbox[2] - $bbox[0] < 0.002 || $bbox[3] - $bbox[1] < 0.002)) {
            continue; // một điểm (tòa nhà, cửa hàng), không phải khu vực
        }
        if ($bbox[3] <= $bbox[1]) {
            continue; // khu vực vắt qua kinh tuyến 180: chưa hỗ trợ
        }
        $polys        = $polys ? gm_simplify($polys) : null;
        [$zoom, $cells] = gm_start_grid($bbox, $polys);
        $out[]        = [
            'name'  => mb_substr((string) ($it['display_name'] ?? $q), 0, 250),
            'kind'  => gm_kind_label((string) ($it['addresstype'] ?? $it['type'] ?? '')),
            'bbox'  => $bbox, 'polys' => $polys, 'km2' => gm_area_km2($polys, $bbox), 'zoom' => $zoom, 'cells' => $cells,
        ];
    }
    return [$out, $out ? '' : 'Không tìm thấy khu vực nào tên “' . $q . '” trên OpenStreetMap. Hãy ghi rõ hơn, ví dụ thêm tên tỉnh hoặc quốc gia.'];
}

/** Từ khóa nhập vào -> danh sách (bỏ trùng, tối đa GM_MAX_KEYWORDS). */
function gm_keywords(string $text): array
{
    $out = [];
    foreach (preg_split('/[\r\n;]+/u', $text) as $line) {
        $k = trim(preg_replace('/\s+/u', ' ', $line));
        if ($k !== '' && mb_strlen($k) <= 80) {
            $out[mb_strtolower($k)] ??= $k;
        }
    }
    return array_slice(array_values($out), 0, GM_MAX_KEYWORDS);
}

/** Giữ tạm các ứng viên khu vực giữa bước tìm và bước xác nhận (xóa sau một ngày). Trả về mã của bản nháp. */
function gm_draft_save(int $userId, array $data): string
{
    q('DELETE FROM gm_drafts WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
    $token = bin2hex(random_bytes(12));
    q('INSERT INTO gm_drafts (token, user_id, data, created_at) VALUES (?,?,?,?)', [$token, $userId, json_encode($data), now()]);
    return $token;
}

function gm_draft(string $token, int $userId): ?array
{
    $raw = preg_match('/^[a-f0-9]{24}$/', $token) ? val('SELECT data FROM gm_drafts WHERE token = ? AND user_id = ?', [$token, $userId]) : null;
    $j   = $raw ? json_decode((string) $raw, true) : null;
    return is_array($j) && !empty($j['cands']) ? $j : null;
}

/** Tạo lượt quét từ một ứng viên khu vực. Trả về id. */
function gm_create(int $userId, string $name, ?string $note, array $cand, array $keywords, string $lang): int
{
    db()->beginTransaction();
    q('INSERT INTO gm_scans (user_id, name, note, area, area_kind, bbox, boundary, keywords, lang, zoom, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [
        $userId, $name, $note, $cand['name'], $cand['kind'], implode(',', array_map(fn($v) => gm_num((float) $v, 6), $cand['bbox'])),
        $cand['polys'] ? json_encode($cand['polys']) : null, implode("\n", $keywords), $lang, (int) $cand['zoom'], 'running', now(),
    ]);
    $id = (int) db()->lastInsertId();
    $st = db()->prepare('INSERT INTO gm_cells (scan_id, kw, south, west, north, east, zoom) VALUES (?,?,?,?,?,?,?)');
    foreach (array_keys($keywords) as $kw) {
        foreach ($cand['cells'] as $c) {
            $st->execute([$id, $kw, $c[0], $c[1], $c[2], $c[3], (int) $cand['zoom']]);
        }
    }
    db()->commit();
    return $id;
}

/* ---------- Gọi Google Maps ---------- */

/** Một yêu cầu GET tới Google, không theo chuyển hướng, không cookie. */
function gm_http(string $url, string $lang = 'vi', int $maxBytes = 4_000_000): array
{
    $body    = '';
    $headers = [];
    $start   = microtime(true);
    $ch      = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_ENCODING       => '',
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 BacklinkAZ-SEO-Tool/' . APP_VERSION,
        CURLOPT_HTTPHEADER     => ['Accept-Language: ' . $lang, 'Accept: */*'],
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
            $p = explode(':', $line, 2);
            if (count($p) === 2) {
                $headers[strtolower(trim($p[0]))] = trim($p[1]);
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body, $maxBytes) {
            $body .= $chunk;
            return strlen($body) > $maxBytes ? 0 : strlen($chunk);
        },
    ]);
    curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err    = curl_errno($ch) && curl_errno($ch) !== CURLE_WRITE_ERROR ? curl_error($ch) : '';
    curl_close($ch);
    return ['status' => $err !== '' && $body === '' ? 0 : $status, 'body' => $body, 'location' => (string) ($headers['location'] ?? ''), 'headers' => $headers, 'error' => $err, 'ms' => (int) round((microtime(true) - $start) * 1000)];
}

/** Google có đang giới hạn không. Trả về lý do, hoặc chuỗi rỗng. */
function gm_blocked(array $res): string
{
    if ($res['status'] === 429) {
        return 'Google trả HTTP 429 (quá nhiều yêu cầu)';
    }
    if (in_array($res['status'], [301, 302, 303, 307, 308], true) && str_contains($res['location'], '/sorry/')) {
        return 'Google chuyển sang trang xác minh (/sorry/)';
    }
    if ($res['status'] === 403) {
        return 'Google trả HTTP 403 (từ chối)';
    }
    if (!str_starts_with(ltrim($res['body']), ")]}'") && preg_match('#unusual traffic|/sorry/index|g-recaptcha|recaptcha/api#i', substr($res['body'], 0, 200000))) {
        return 'Google yêu cầu xác minh không phải máy tự động';
    }
    return '';
}

/** Chuỗi trong pb: dấu * và ! viết thành *2A và *21. */
function gm_pb_text(string $s): string
{
    return str_replace(['*', '!'], ['*2A', '*21'], $s);
}

/** Tham số của một link không có chữ ký. Link có tham số nào khác (ví dụ sig) chỉ được gọi đúng nguyên văn. */
const GM_PLAIN_PARAMS = ['tbm', 'authuser', 'hl', 'gl', 'q', 'pb'];

/** Link dữ liệu mà trang Google Maps tự nạp (bắt đầu bằng /search?tbm=map), đúng nguyên văn; null khi trang không có. */
function gm_link_from(string $html): ?string
{
    if (!preg_match('#/search\?tbm=map[^"<>\s\\\\]+#', $html, $m)) {
        return null;
    }
    $link = html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'); // giá trị của thuộc tính href trong HTML
    return strlen($link) <= 8000 ? $link : null;
}

/**
 * Đọc một link: tên các tham số, 'plain' (không có chữ ký hay tham số lạ), chuỗi pb, khung nhìn [độ cao máy ảnh, kinh độ,
 * vĩ độ] hoặc null.
 */
function gm_link_info(string $link): array
{
    parse_str((string) parse_url($link, PHP_URL_QUERY), $p);
    $pb   = is_string($p['pb'] ?? null) ? $p['pb'] : '';
    $view = preg_match('/!1m3!1d([-\d.]+)!2d([-\d.]+)!3d([-\d.]+)/', $pb, $m) ? [(float) $m[1], (float) $m[2], (float) $m[3]] : null;
    return ['names' => array_keys($p), 'plain' => !array_diff(array_keys($p), GM_PLAIN_PARAMS), 'pb' => $pb, 'view' => $view, 'params' => $p];
}

/** Mẫu yêu cầu từ một link KHÔNG có chữ ký: ['params' => tham số khác, 'pb' => chuỗi pb]; null với link có chữ ký. */
function gm_template_from_link(string $link): ?array
{
    $i  = gm_link_info($link);
    $pb = $i['pb'];
    if (!$i['plain'] || !str_starts_with($pb, '!1s') || !$i['view'] || !preg_match('/!7i\d+/', $pb)) {
        return null;
    }
    $p = $i['params'];
    unset($p['pb'], $p['q'], $p['tbm']);
    return ['params' => array_map('strval', array_filter($p, 'is_scalar')), 'pb' => $pb];
}

function gm_template_from(string $html): ?array
{
    $link = gm_link_from($html);
    return $link !== null ? gm_template_from_link($link) : null;
}

/** Địa chỉ trang Google Maps mở đúng một khung nhìn: từ khóa, tâm, mức zoom. */
function gm_page_url(string $lang, string $query, float $lat, float $lng, int $zoom): string
{
    return gm_base() . '/maps/search/' . str_replace('%20', '+', rawurlencode($query)) . '/@' . gm_num($lat) . ',' . gm_num($lng) . ',' . $zoom . 'z?hl=' . rawurlencode($lang);
}

/** Link có mở đúng khung nhìn đã yêu cầu không: 'ok', 'zoom' (sai mức zoom), 'center' (sai tâm), 'none' (không đọc được). */
function gm_view_check(string $link, float $lat, float $lng, int $zoom): string
{
    $v = gm_link_info($link)['view'];
    if (!$v) {
        return 'none';
    }
    [$h, $w] = gm_cell_size($lat, $zoom);
    if (abs($v[2] - $lat) > $h / 2 || abs($v[1] - $lng) > $w / 2) {
        return 'center';
    }
    $want = gm_dist($lat, $zoom);
    return $v[0] > $want * 1.5 || $v[0] < $want / 1.5 ? 'zoom' : 'ok';
}

/** Tình trạng của cách "sửa mẫu": ['off_until' => giờ Unix, 'strikes' => số lần bị từ chối liên tiếp]. */
function gm_tpl_mode(): array
{
    $j = json_decode((string) gm_meta('gm:tplmode'), true);
    return ['off_until' => (int) ($j['off_until'] ?? 0), 'strikes' => (int) ($j['strikes'] ?? 0)];
}

function gm_tpl_on(): bool
{
    return gm_tpl_mode()['off_until'] < time();
}

/** Mẫu yêu cầu đang giữ (tối đa GM_TPL_TTL giây), hoặc null khi chưa có hay khi cách "sửa mẫu" đang tắt. */
function gm_tpl(string $lang): ?array
{
    if (!gm_tpl_on()) {
        return null;
    }
    $tpl = cache_get('gm:tpl:' . $lang, GM_TPL_TTL);
    // Mẫu chỉ được chứa tham số của link không chữ ký (mẫu do bản v0.27.0 giữ lại có thể kèm sig: bỏ)
    return is_array($tpl) && isset($tpl['pb'], $tpl['params']) && is_array($tpl['params']) && !array_diff(array_keys($tpl['params']), GM_PLAIN_PARAMS) ? $tpl : null;
}

/**
 * Ghi kết quả của một yêu cầu dựng từ mẫu. Bị Google từ chối: bỏ mẫu đang giữ; hai lần liên tiếp thì tắt cách "sửa mẫu"
 * 6 giờ, trong lúc đó mọi ô đi theo link nguyên văn của trang.
 */
function gm_tpl_result(bool $ok, string $lang): void
{
    $m = gm_tpl_mode();
    if ($ok) {
        if ($m['strikes'] > 0) {
            gm_meta_set('gm:tplmode', null);
        }
        return;
    }
    cache_set('gm:tpl:' . $lang, null);
    gm_meta_set('gm:tplmode', json_encode($m['strikes'] + 1 >= 2 ? ['off_until' => time() + 6 * 3600, 'strikes' => 0] : ['off_until' => 0, 'strikes' => $m['strikes'] + 1]));
}

/**
 * Những gì đã biết về link có chữ ký: 'bad_until' (tới lúc đó coi như công cụ không đọc được câu trả lời của loại link này),
 * 'run' (số trang liên tiếp chỉ đưa link có chữ ký), 'hold_until' (các lượt quét nghỉ tới lúc đó).
 */
function gm_signed(): array
{
    $j = json_decode((string) gm_meta('gm:signed'), true);
    return ['bad_until' => (int) ($j['bad_until'] ?? 0), 'run' => (int) ($j['run'] ?? 0), 'hold_until' => (int) ($j['hold_until'] ?? 0)];
}

function gm_signed_set(array $patch): void
{
    gm_meta_set('gm:signed', json_encode(array_merge(gm_signed(), $patch)));
}

/** Ghi nhận một lần mở trang Google Maps: đếm theo mức zoom, và đếm chuỗi trang liên tiếp có chữ ký. */
function gm_page_seen(int $zoom, bool $signed): void
{
    $c = json_decode((string) gm_meta('gm:pages'), true);
    $c = is_array($c) ? $c : [];
    $c[$zoom]               = [(int) ($c[$zoom][0] ?? 0), (int) ($c[$zoom][1] ?? 0)];
    $c[$zoom][$signed ? 1 : 0]++;
    ksort($c);
    gm_meta_set('gm:pages', json_encode($c));
    $run = $signed ? gm_signed()['run'] + 1 : 0;
    gm_signed_set($signed && $run >= GM_SIGNED_LIMIT && gm_signed()['bad_until'] > time() ? ['run' => 0, 'hold_until' => time() + GM_SIGNED_HOLD] : ['run' => $run]);
}

/** Số trang Google Maps đã mở theo mức zoom: [zoom => [không chữ ký, có chữ ký]]. */
function gm_pages(): array
{
    $c = json_decode((string) gm_meta('gm:pages'), true);
    return is_array($c) ? $c : [];
}

/** Số lượt gọi cho trang đầu của mỗi ô theo cách đang dùng: 1 khi sửa được mẫu, 2 khi phải đi theo link của trang. */
function gm_calls_per_cell(): int
{
    return gm_tpl_on() ? 1 : 2;
}

/** Địa chỉ của một lượt hỏi: từ khóa, tâm ô, mức zoom, vị trí bắt đầu (0, 20, 40…). */
function gm_request_url(array $tpl, string $query, float $lat, float $lng, int $zoom, int $offset): string
{
    $pb = (string) preg_replace_callback('/^!1s[^!]*/', fn() => '!1s' . gm_pb_text($query), $tpl['pb'], 1);
    $pb = (string) preg_replace('/!1m3!1d[-\d.]+!2d[-\d.]+!3d[-\d.]+/', '!1m3!1d' . gm_num(gm_dist($lat, $zoom), 5) . '!2d' . gm_num($lng) . '!3d' . gm_num($lat), $pb, 1);
    $pb = (string) preg_replace('/!7i\d+(!8i\d+)?/', '!7i' . GM_PAGE . ($offset > 0 ? '!8i' . $offset : ''), $pb, 1);
    return gm_base() . '/search?' . http_build_query(['tbm' => 'map'] + $tpl['params'] + ['q' => $query, 'pb' => $pb]);
}

/** Website Google trả về (đôi khi bọc trong /url?q=…) -> địa chỉ thật. */
function gm_site_url(string $u): string
{
    if (preg_match('#^(?:https?://(?:www\.)?google\.[a-z.]+)?/url\?#i', $u)) {
        parse_str((string) parse_url($u, PHP_URL_QUERY), $p);
        $u = (string) ($p['q'] ?? $p['url'] ?? '');
    }
    return preg_match('#^https?://#i', $u) ? mb_substr($u, 0, 690) : '';
}

/** Tên miền có phải website riêng của địa điểm không (không phải mạng xã hội, sàn, trang đặt chỗ). */
function gm_own_site(string $domain): bool
{
    if ($domain === '') {
        return false;
    }
    foreach (GM_NOT_OWN as $d) {
        if ($domain === $d || str_ends_with($domain, '.' . $d)) {
            return false;
        }
    }
    return true;
}

/** Một địa điểm trong dữ liệu Google -> mảng các trường; null khi không đúng dạng. */
function gm_place(array $e): ?array
{
    $fid  = $e[10] ?? null;
    $name = $e[11] ?? null;
    if (!is_string($fid) || !preg_match('/^0x[0-9a-f]{1,16}:0x[0-9a-f]{1,16}$/', $fid) || !is_string($name) || trim($name) === '') {
        return null;
    }
    $ph   = is_array($e[178][0] ?? null) ? $e[178][0] : [];
    $web  = is_array($e[7] ?? null) && is_string($e[7][0] ?? null) ? gm_site_url($e[7][0]) : '';
    $dom  = $web !== '' ? (string) em_norm($web) : '';
    $addr = is_string($e[39] ?? null) ? $e[39] : (is_array($e[2] ?? null) ? implode(', ', array_filter($e[2], 'is_string')) : '');
    $lat  = $e[9][2] ?? null;
    $lng  = $e[9][3] ?? null;
    $rate = $e[4][7] ?? null;
    $rev  = $e[4][8] ?? null;
    return [
        'fid'        => $fid,
        'place_id'   => is_string($e[78] ?? null) ? mb_substr($e[78], 0, 60) : '',
        'name'       => mb_substr(trim($name), 0, 250),
        'cats'       => mb_substr(implode(', ', array_filter(is_array($e[13] ?? null) ? $e[13] : [], 'is_string')), 0, 490),
        'phone'      => is_string($ph[3] ?? null) ? mb_substr(preg_replace('/[^\d+]/', '', $ph[3]), 0, 30) : '',
        'phone_intl' => is_string($ph[0] ?? null) ? mb_substr($ph[0], 0, 38) : '',
        'website'    => $web,
        'domain'     => mb_substr($dom, 0, 190),
        'own_site'   => gm_own_site($dom) ? 1 : 0,
        'address'    => mb_substr($addr, 0, 490),
        'lat'        => is_numeric($lat) ? (float) $lat : null,
        'lng'        => is_numeric($lng) ? (float) $lng : null,
        'rating'     => is_numeric($rate) && $rate > 0 && $rate <= 5 ? round((float) $rate, 1) : null,
        'reviews'    => is_numeric($rev) && $rev >= 0 ? (int) $rev : null,
    ];
}

/**
 * Đọc câu trả lời của /search?tbm=map. Trả về danh sách địa điểm (có thể rỗng), hoặc null khi câu trả lời không đúng dạng
 * (Google đã đổi cấu trúc, hoặc đây không phải dữ liệu).
 */
function gm_parse(string $body): ?array
{
    $body = ltrim($body);
    if (!str_starts_with($body, ")]}'")) {
        return null;
    }
    $data = json_decode(substr($body, 4), true, 512, JSON_BIGINT_AS_STRING);
    if (!is_array($data) || !array_is_list($data) || count($data) < 8) {
        return null;
    }
    $isRows = fn($v): bool => is_array($v) && $v && is_array($v[0] ?? null) && is_array($v[0][1] ?? null) && count($v[0][1]) > 40 && is_string($v[0][1][10] ?? null);
    $rows   = $isRows($data[64] ?? null) ? $data[64] : null;
    if ($rows === null) {
        foreach ($data as $v) {
            if ($isRows($v)) {
                $rows = $v;
                break;
            }
        }
    }
    $out = [];
    foreach ($rows ?? [] as $r) {
        $p = is_array($r[1] ?? null) ? gm_place($r[1]) : null;
        if ($p) {
            $out[$p['fid']] = $p;
        }
    }
    if (!$out && preg_match_all('/0x[0-9a-f]{10,16}:0x[0-9a-f]{10,16}/', $body, $m) && count(array_unique($m[0])) >= 5) {
        return null; // dữ liệu có địa điểm nhưng không đọc ra được: cấu trúc đã đổi
    }
    return array_values($out);
}

/* ---------- Một bước quét ---------- */

function gm_scan_polys(array $scan): ?array
{
    static $cache = [];
    $id = (int) $scan['id'];
    if (!array_key_exists($id, $cache)) {
        $cache    = array_slice($cache, -3, null, true);
        $j        = $scan['boundary'] ? json_decode((string) $scan['boundary'], true) : null;
        $cache[$id] = is_array($j) && $j ? $j : null;
    }
    return $cache[$id];
}

function gm_bbox(array $scan): array
{
    return array_map('floatval', explode(',', (string) $scan['bbox']));
}

/**
 * Khoảng cách (mét) từ một điểm tới đường ranh giới của khu vực quét; khu vực không có đa giác thì tính tới khung chữ nhật.
 * Dùng để chia địa điểm ngoài khu vực thành nhóm "sát ranh giới" và nhóm "ở xa" (v0.27.4).
 */
function gm_out_dist(float $lat, float $lng, ?array $polys, array $bbox): int
{
    if (!$polys) {
        $polys = [[[[$bbox[1], $bbox[0]], [$bbox[3], $bbox[0]], [$bbox[3], $bbox[2]], [$bbox[1], $bbox[2]]]]];
    }
    $kx   = cos(deg2rad($lat));
    $best = INF;
    foreach ($polys as $rings) {
        foreach ($rings as $ring) {
            $n = count($ring);
            for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
                $ax = ($ring[$j][0] - $lng) * $kx;
                $ay = $ring[$j][1] - $lat;
                $dx = ($ring[$i][0] - $lng) * $kx - $ax;
                $dy = $ring[$i][1] - $lat - $ay;
                $l  = $dx * $dx + $dy * $dy;
                $t  = $l == 0.0 ? 0.0 : max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $l));
                $d  = ($ax + $t * $dx) ** 2 + ($ay + $t * $dy) ** 2;
                if ($d < $best) {
                    $best = $d;
                }
            }
        }
    }
    return $best === INF ? 0 : (int) round(sqrt($best) * GM_DEG);
}

/** Điền khoảng cách tới ranh giới cho các địa điểm ngoài khu vực đã lưu từ trước v0.27.4. Trả về số dòng vừa điền. */
function gm_backfill_out(array $scan, int $max = 1500): int
{
    $todo = rows('SELECT id, lat, lng FROM gm_places WHERE scan_id = ? AND inside = 0 AND out_m IS NULL AND lat IS NOT NULL AND lng IS NOT NULL LIMIT ' . $max, [(int) $scan['id']]);
    if (!$todo) {
        return 0;
    }
    $polys = gm_scan_polys($scan);
    $bbox  = gm_bbox($scan);
    foreach ($todo as $p) {
        q('UPDATE gm_places SET out_m = ? WHERE id = ?', [gm_out_dist((float) $p['lat'], (float) $p['lng'], $polys, $bbox), (int) $p['id']]);
    }
    return count($todo);
}

/** "850 m", "3,2 km", "5 km", "412 km". */
function gm_dist_text(int $m): string
{
    return $m < 1000 ? $m . ' m' : number_format($m / 1000, $m < 100000 && $m % 1000 !== 0 ? 1 : 0, ',', '.') . ' km';
}

/** Ghi các địa điểm của một lượt hỏi. Trả về [số mới, số nằm trong ô]. */
function gm_save_places(array $scan, array $cell, array $places): array
{
    $polys = gm_scan_polys($scan);
    $bbox  = gm_bbox($scan);
    $fresh = 0;
    $in    = 0;
    foreach ($places as $p) {
        $has = $p['lat'] !== null && $p['lng'] !== null;
        if ($has && $p['lat'] >= $cell['south'] && $p['lat'] <= $cell['north'] && $p['lng'] >= $cell['west'] && $p['lng'] <= $cell['east']) {
            $in++;
        }
        if (val('SELECT id FROM gm_places WHERE scan_id = ? AND fid = ?', [$scan['id'], $p['fid']])) {
            continue;
        }
        $inside = $has ? (int) gm_inside($p['lat'], $p['lng'], $polys, $bbox, 300.0) : 0;
        try {
            q('INSERT INTO gm_places (scan_id, fid, place_id, name, cats, phone, phone_intl, website, domain, own_site, address, lat, lng, rating, reviews, kw, inside, found_at, out_m) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
                $scan['id'], $p['fid'], $p['place_id'], $p['name'], $p['cats'], $p['phone'], $p['phone_intl'], $p['website'], $p['domain'], $p['own_site'], $p['address'],
                $p['lat'], $p['lng'], $p['rating'], $p['reviews'], (int) $cell['kw'], $inside, now(), $has && !$inside ? gm_out_dist((float) $p['lat'], (float) $p['lng'], $polys, $bbox) : null,
            ]);
            $fresh++;
        } catch (PDOException $e) {
            // Một tiến trình khác vừa ghi cùng địa điểm.
        }
    }
    return [$fresh, $in];
}

/**
 * Việc tiếp theo của một ô sau một lượt hỏi: 'done' (xong), 'page' (lật trang), 'split' (chia 4).
 * Khi Google không nhận lật trang ($paging = false), ô được chia sâu thêm 2 mức zoom để bù.
 */
function gm_decide(int $n, int $inCell, int $page, int $zoom, bool $paging): string
{
    if ($n < GM_PAGE || $inCell < GM_STOP_BELOW) {
        return 'done';
    }
    if ($zoom < GM_MAX_ZOOM + ($paging ? 0 : 2)) {
        return (!$paging || $inCell >= GM_SPLIT_FROM || $page >= 1) ? 'split' : 'page';
    }
    return $paging && $page + 1 < GM_MAX_PAGES ? 'page' : 'done';
}

/** Chia một ô thành 4 ô ở mức zoom kế tiếp (chỉ giữ ô còn chạm khu vực). Trả về số ô tạo ra. */
function gm_split(array $scan, array $cell): int
{
    $polys = gm_scan_polys($scan);
    $bbox  = gm_bbox($scan);
    $mLat  = ($cell['south'] + $cell['north']) / 2;
    $mLng  = ($cell['west'] + $cell['east']) / 2;
    $n     = 0;
    foreach ([[$cell['south'], $cell['west'], $mLat, $mLng], [$cell['south'], $mLng, $mLat, $cell['east']], [$mLat, $cell['west'], $cell['north'], $mLng], [$mLat, $mLng, $cell['north'], $cell['east']]] as $r) {
        if (gm_rect_hits($r, $polys, $bbox)) {
            q('INSERT INTO gm_cells (scan_id, kw, south, west, north, east, zoom) VALUES (?,?,?,?,?,?,?)', [$scan['id'], (int) $cell['kw'], $r[0], $r[1], $r[2], $r[3], (int) $cell['zoom'] + 1]);
            $n++;
        }
    }
    return $n;
}

/** Một lượt gọi thất bại (không phải bị giới hạn): hẹn thử lại ô đó, quá 3 lần thì bỏ qua ô; lỗi liên tiếp thì dừng lượt quét. */
function gm_fail(array $scan, ?array $cell, string $why): void
{
    if ($cell) {
        $tries = (int) $cell['tries'] + 1;
        if ($tries >= 3) {
            q("UPDATE gm_cells SET status = 'error', tries = ?, note = ? WHERE id = ?", [$tries, short($why, 190), $cell['id']]);
        } else {
            q('UPDATE gm_cells SET tries = ?, next_at = ?, note = ? WHERE id = ?', [$tries, gmdate('Y-m-d H:i:s', time() + ($tries === 1 ? 60 : 300)), short($why, 190), $cell['id']]);
        }
    }
    $fails = (int) $scan['fails'] + 1;
    if ($fails >= 6) {
        q("UPDATE gm_scans SET status = 'failed', fails = ?, reason = ? WHERE id = ?", [$fails, short('Sáu lượt gọi liên tiếp không lấy được dữ liệu. Lỗi gần nhất: ' . $why, 290), $scan['id']]);
    } else {
        q('UPDATE gm_scans SET fails = ? WHERE id = ?', [$fails, $scan['id']]);
    }
}

/**
 * Khóa "mỗi lúc một yêu cầu" cho cả hệ thống (cron và trang web chạy dưới hai tài khoản khác nhau, nên khóa nằm trong
 * cơ sở dữ liệu chứ không phải tệp). Giá trị: hạn của khóa (10 chữ số) + mã. Khóa bị bỏ quên tự hết hạn sau 2 phút.
 * Trả về giá trị khóa khi lấy được, null khi tiến trình khác đang giữ.
 */
function gm_lock(): ?string
{
    if (gm_meta('gm:lock') === null) {
        try {
            q('INSERT INTO meta (k, v) VALUES (?, ?)', ['gm:lock', '0000000000:']);
        } catch (PDOException $e) {
            // Tiến trình khác vừa tạo.
        }
    }
    $mine = sprintf('%010d:%s', time() + 120, bin2hex(random_bytes(6)));
    return q("UPDATE meta SET v = ? WHERE k = 'gm:lock' AND v < ?", [$mine, sprintf('%010d', time())])->rowCount() === 1 ? $mine : null;
}

function gm_unlock(string $mine): void
{
    q("UPDATE meta SET v = '0000000000:' WHERE k = 'gm:lock' AND v = ?", [$mine]);
}

/** Lý do chung khiến chưa thể gọi tiếp: 'blocked', 'signed' (Google chỉ đưa link có chữ ký), 'cap', hoặc chuỗi rỗng. */
function gm_hold(): string
{
    if (!empty(gm_state()['blocked_at'])) {
        return 'blocked';
    }
    if (gm_signed()['hold_until'] > time()) {
        return 'signed';
    }
    return gm_calls_today() >= gm_daily_cap() ? 'cap' : '';
}

/** Đánh dấu xong các lượt quét không còn ô nào chờ. */
function gm_finish(): void
{
    foreach (rows("SELECT id FROM gm_scans s WHERE status = 'running' AND NOT EXISTS (SELECT 1 FROM gm_cells c WHERE c.scan_id = s.id AND c.status = 'pending')") as $s) {
        q("UPDATE gm_scans SET status = 'done', finished_at = ?, reason = NULL WHERE id = ?", [now(), $s['id']]);
    }
}

/**
 * Một lượt gọi Google cho ô đang chờ kế tiếp. $scanId: ưu tiên lượt quét đó. $maxWait: số giây tối đa chờ cho đủ giãn cách.
 * Trả về trạng thái: 'did' (đã gọi), 'wait' (chưa tới giờ), 'busy' (tiến trình khác đang gọi), 'idle' (hết việc),
 * 'blocked', 'cap'.
 */
function gm_step(?int $scanId = null, float $maxWait = 0.0): string
{
    if (($hold = gm_hold()) !== '') {
        return $hold;
    }
    $lock = gm_lock();
    if ($lock === null) {
        return 'busy';
    }
    try {
        $wait = (float) gm_meta('gm:next') - microtime(true);
        if ($wait > 0) {
            if ($wait > $maxWait) {
                return 'wait';
            }
            usleep((int) ($wait * 1e6));
        }
        $sql  = "SELECT c.* FROM gm_cells c JOIN gm_scans s ON s.id = c.scan_id WHERE s.status = 'running' AND c.status = 'pending' AND (c.next_at IS NULL OR c.next_at <= ?)";
        // Trang đang mở ưu tiên lượt quét của nó, trừ khi một lượt quét khác đã chờ quá 1 phút (để không ai bị bỏ đói)
        if ($scanId && val("SELECT s.id FROM gm_scans s WHERE s.status = 'running' AND s.id <> ? AND COALESCE(s.last_at, s.created_at) < ? AND EXISTS (SELECT 1 FROM gm_cells c WHERE c.scan_id = s.id AND c.status = 'pending' AND (c.next_at IS NULL OR c.next_at <= ?)) LIMIT 1", [$scanId, gmdate('Y-m-d H:i:s', time() - 60), now()])) {
            $scanId = null;
        }
        $cell = $scanId ? row($sql . ' AND s.id = ? ORDER BY c.id LIMIT 1', [now(), $scanId]) : null;
        $cell = $cell ?? row($sql . " ORDER BY COALESCE(s.last_at, s.created_at), c.id LIMIT 1", [now()]);
        if (!$cell) {
            gm_finish();
            return 'idle';
        }
        foreach (['south', 'west', 'north', 'east'] as $k) {
            $cell[$k] = (float) $cell[$k];
        }
        $scan = row('SELECT * FROM gm_scans WHERE id = ?', [$cell['scan_id']]);
        $kws  = explode("\n", (string) $scan['keywords']);
        $kw   = (string) ($kws[(int) $cell['kw']] ?? $kws[0]);
        $lat  = ($cell['south'] + $cell['north']) / 2;
        $lng  = ($cell['west'] + $cell['east']) / 2;

        $lang  = (string) $scan['lang'];
        $zoom  = (int) $cell['zoom'];
        $page  = (int) $cell['page'];
        $tpl   = gm_tpl($lang);
        $link  = (string) ($cell['link'] ?? '');
        $have  = $link !== '' && !empty($cell['link_at']) && strtotime($cell['link_at'] . ' UTC') > time() - 600;
        // Cách gọi cho lượt này: 'link' = đúng nguyên văn link mà trang Google Maps vừa đưa cho ô này; 'tpl' = dựng từ mẫu
        // không có chữ ký. Chưa có cả hai thì mở trang Google Maps của ô để lấy link, ô được hỏi ở lượt sau.
        $mode = $have && $page === 0 ? 'link' : ($tpl ? 'tpl' : ($have ? 'link' : ''));
        if ($mode === '') {
            $res = gm_http(gm_page_url($lang, $kw, $lat, $lng, $zoom), $lang);
            gm_count_call((int) $scan['id']);
            if (($why = gm_blocked($res)) !== '') {
                gm_block($why);
                return 'blocked';
            }
            $found = $res['status'] === 200 ? gm_link_from($res['body']) : null;
            if ($found === null) {
                gm_fail($scan, $cell, $res['status'] === 200 ? 'Không thấy link dữ liệu trong trang Google Maps (trang đã đổi cấu trúc)' : 'Trang Google Maps trả ' . ($res['status'] ? 'HTTP ' . $res['status'] . ($res['location'] !== '' ? ', chuyển tới ' . short($res['location'], 80) : '') : 'lỗi kết nối: ' . $res['error']));
                return 'did';
            }
            if (gm_view_check($found, $lat, $lng, $zoom) === 'center') {
                gm_fail($scan, $cell, 'Trang Google Maps không mở đúng vị trí của ô (Google bỏ qua tọa độ trong địa chỉ)');
                return 'did';
            }
            $signed = !gm_link_info($found)['plain'];
            gm_page_seen($zoom, $signed);
            if ($signed && gm_signed()['bad_until'] > time()) {
                // Link có chữ ký, mà câu trả lời của loại link này công cụ không đọc được: không gọi, ô chờ lượt sau
                q('UPDATE gm_cells SET note = ? WHERE id = ?', ['Trang Google Maps đưa link có chữ ký, ô chờ lượt sau', $cell['id']]);
                return gm_signed()['hold_until'] > time() ? 'signed' : 'did';
            }
            q('UPDATE gm_cells SET link = ?, link_at = ? WHERE id = ?', [$found, now(), $cell['id']]);
            if (gm_tpl_on() && ($t = gm_template_from_link($found))) {
                cache_set('gm:tpl:' . $lang, $t);
            }
            return 'did';
        }

        // Hỏi ô
        $url = $mode === 'tpl' ? gm_request_url($tpl, $kw, $lat, $lng, $zoom, $page * GM_PAGE) : gm_base() . $link;
        $res = gm_http($url, $lang);
        gm_count_call((int) $scan['id']);
        if (($why = gm_blocked($res)) !== '') {
            gm_block($why);
            return 'blocked';
        }
        $places = $res['status'] === 200 ? gm_parse($res['body']) : null;
        $reject = $places === null && in_array($res['status'], [200, 400, 404], true); // Google trả lời nhưng không nhận yêu cầu này
        if ($mode === 'tpl' && $reject && $page > 0) {
            // Trang đầu của ô đọc được mà trang sau thì không: Google không nhận lật trang. Từ đây chỉ chia ô.
            q('UPDATE gm_scans SET paging = 0, fails = 0 WHERE id = ?', [$scan['id']]);
            $made = $zoom < GM_MAX_ZOOM + 2 ? gm_split($scan, $cell) : 0;
            q('UPDATE gm_cells SET status = ?, tries = 0, next_at = NULL, link = NULL WHERE id = ?', [$made ? 'split' : 'done', $cell['id']]);
            gm_finish();
            return 'did';
        }
        if ($mode === 'tpl' && $reject) {
            // Yêu cầu dựng từ mẫu bị từ chối (mẫu cũ, hoặc Google chỉ còn nhận link có chữ ký): ô này đi lại theo link
            // nguyên văn của trang ở lượt sau, không tính là lỗi của ô.
            gm_tpl_result(false, $lang);
            q('UPDATE gm_cells SET link = NULL, link_at = NULL, note = ? WHERE id = ?', [short('Yêu cầu dựng từ mẫu bị từ chối (HTTP ' . $res['status'] . ')', 190), $cell['id']]);
            return 'did';
        }
        if ($places === null) {
            if ($mode === 'link') {
                q('UPDATE gm_cells SET link = NULL, link_at = NULL WHERE id = ?', [$cell['id']]);
                if ($res['status'] === 200 && !gm_link_info($link)['plain']) {
                    // Link có chữ ký trả về nội dung không phải dữ liệu đọc được. Ghi nhớ 6 giờ để không gọi loại link này
                    // nữa; không tính là lỗi của ô. Công cụ không tìm cách giải mã nội dung đó.
                    gm_signed_set(['bad_until' => time() + 6 * 3600]);
                    q('UPDATE gm_cells SET note = ? WHERE id = ?', ['Link có chữ ký trả nội dung không đọc được, ô chờ lượt sau', $cell['id']]);
                    return 'did';
                }
            }
            gm_fail($scan, $cell, $res['status'] === 200 ? 'Google trả dữ liệu không đọc được (cấu trúc có thể đã đổi)' : ($res['status'] ? 'Google trả HTTP ' . $res['status'] : 'Lỗi kết nối: ' . $res['error']));
            return 'did';
        }
        if ($mode === 'tpl') {
            gm_tpl_result(true, $lang);
        } elseif (!gm_link_info($link)['plain'] && gm_signed()['bad_until'] > 0) {
            gm_signed_set(['bad_until' => 0]); // link có chữ ký lần này đọc được
        }
        [$fresh, $in] = gm_save_places($scan, $cell, $places);
        $fids         = array_column($places, 'fid');
        sort($fids);
        $sig    = $fids ? sha1(implode(',', $fids)) : null;
        $paging = (int) $scan['paging'] === 1;
        if ($mode === 'tpl' && $paging && $page > 0 && $sig !== null && $sig === $cell['sig']) {
            // Trang sau giống hệt trang trước: Google không nhận lật trang. Từ đây chỉ chia ô.
            $paging = false;
            q('UPDATE gm_scans SET paging = 0 WHERE id = ?', [$scan['id']]);
        }
        // Lật trang chỉ làm được khi đang có mẫu không chữ ký. Ô vừa hỏi bằng link nguyên văn mà đang ở trang sau (mẫu bị
        // mất giữa chừng) thì coi như không lật trang được.
        $canPage = $paging && ($mode === 'tpl' || ($page === 0 && gm_tpl($lang) !== null));
        $next    = gm_decide(count($places), $in, $page, $zoom, $canPage);
        $note    = null;
        if ($next === 'split' && $mode === 'link' && gm_view_check($link, $lat, $lng, $zoom) === 'zoom') {
            $next = 'done'; // Google không mở đúng mức zoom đã yêu cầu: chia nhỏ thêm cũng chỉ nhận lại cùng kết quả
            $note = 'Google không nhận mức zoom ' . $zoom . ' cho ô này';
        }
        $set = [(int) $cell['found'] + count($places), (int) $cell['fresh'] + $fresh, $sig, $note];
        if ($next === 'page') {
            q('UPDATE gm_cells SET found = ?, fresh = ?, sig = ?, note = ?, page = page + 1, tries = 0, next_at = NULL, link = NULL WHERE id = ?', [...$set, $cell['id']]);
        } else {
            $made = $next === 'split' ? gm_split($scan, $cell) : 0;
            q('UPDATE gm_cells SET found = ?, fresh = ?, sig = ?, note = ?, status = ?, tries = 0, next_at = NULL, link = NULL WHERE id = ?', [...$set, $made ? 'split' : 'done', $cell['id']]);
        }
        if ((int) $scan['fails'] > 0) {
            q('UPDATE gm_scans SET fails = 0 WHERE id = ?', [$scan['id']]);
        }
        gm_finish();
        return 'did';
    } finally {
        gm_unlock($lock);
    }
}

/** Cron: gọi lần lượt trong $seconds giây. Trả về số lượt đã gọi. */
function gm_run_queue(float $seconds): int
{
    $end = microtime(true) + $seconds;
    $n   = 0;
    while (($left = $end - microtime(true)) > 4) {
        $r = gm_step(null, $left - 3);
        if ($r !== 'did') {
            break;
        }
        $n++;
    }
    return $n;
}

/* ---------- Lượt quét: quyền, số liệu, email, xuất file ---------- */

function gm_scan(int $id): array
{
    $user = require_login();
    $s    = gm_allowed($user) ? row('SELECT * FROM gm_scans WHERE id = ? AND user_id = ?', [$id, $user['id']]) : null;
    if (!$s) {
        http_response_code(404);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && function_exists('render')) {
            render('Không tìm thấy lượt quét', '<section class="panel empty"><h2>Không tìm thấy lượt quét này trong tài khoản của bạn</h2><p>Lượt quét có thể đã bị xóa, hoặc thuộc tài khoản khác.</p><p><a class="btn quiet" href="' . e(url('/maps')) . '">Về Quét Google Maps</a></p></section>');
            exit;
        }
        exit('Không tìm thấy lượt quét này trong tài khoản của bạn.');
    }
    return $s;
}

function gm_em_ids(array $scan): array
{
    return array_values(array_filter(array_map('intval', explode(',', (string) ($scan['em_batches'] ?? '')))));
}

function gm_stats(array $scan): array
{
    $id = (int) $scan['id'];
    $s  = ['in' => 0, 'out' => 0, 'near' => 0, 'far' => 0, 'phone' => 0, 'web' => 0, 'noweb' => 0, 'domains' => 0, 'email' => 0, 'em_wait' => 0, 'cells' => 0, 'cells_done' => 0, 'cells_err' => 0, 'pending' => 0];
    $r  = row("SELECT SUM(CASE WHEN inside = 1 THEN 1 ELSE 0 END) i, SUM(CASE WHEN inside = 0 THEN 1 ELSE 0 END) o,
            SUM(CASE WHEN inside = 1 AND phone <> '' THEN 1 ELSE 0 END) ph, SUM(CASE WHEN inside = 1 AND own_site = 1 THEN 1 ELSE 0 END) w
            FROM gm_places WHERE scan_id = ?", [$id]) ?? [];
    $s['in']      = (int) ($r['i'] ?? 0);
    $s['out']     = (int) ($r['o'] ?? 0);
    if ($s['out']) {
        gm_backfill_out($scan);
        $s['near'] = (int) val('SELECT COUNT(*) FROM gm_places WHERE scan_id = ? AND inside = 0 AND out_m IS NOT NULL AND out_m <= ' . GM_NEAR_M, [$id]);
    }
    $s['far']     = $s['out'] - $s['near'];
    $s['phone']   = (int) ($r['ph'] ?? 0);
    $s['web']     = (int) ($r['w'] ?? 0);
    $s['noweb']   = $s['in'] - $s['web'];
    $s['domains'] = (int) val('SELECT COUNT(DISTINCT domain) FROM gm_places WHERE scan_id = ? AND inside = 1 AND own_site = 1', [$id]);
    foreach (rows('SELECT status, COUNT(*) n FROM gm_cells WHERE scan_id = ? GROUP BY status', [$id]) as $c) {
        $s['cells'] += (int) $c['n'];
        if ($c['status'] === 'pending') {
            $s['pending'] = (int) $c['n'];
        } else {
            $s['cells_done'] += (int) $c['n'];
        }
        if ($c['status'] === 'error') {
            $s['cells_err'] = (int) $c['n'];
        }
    }
    if ($ids = gm_em_ids($scan)) {
        $in           = implode(',', $ids);
        $s['email']   = (int) val("SELECT COUNT(*) FROM gm_places p WHERE p.scan_id = ? AND p.inside = 1 AND p.own_site = 1 AND EXISTS (SELECT 1 FROM em_items i WHERE i.batch_id IN ($in) AND i.site = p.domain AND i.status = 'found')", [$id]);
        $s['em_wait'] = (int) val("SELECT COUNT(*) FROM em_items WHERE batch_id IN ($in) AND next_check_at IS NOT NULL AND next_check_at <= ?", [now()]);
    }
    return $s;
}

/** Email đã tìm được cho các tên miền: [tên miền => ['emails' => […], 'status' => …]]. */
function gm_emails(array $scan, array $domains): array
{
    $ids     = gm_em_ids($scan);
    $domains = array_values(array_unique(array_filter($domains)));
    if (!$ids || !$domains) {
        return [];
    }
    $out = [];
    foreach (array_chunk($domains, 300) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        foreach (rows('SELECT site, status, emails FROM em_items WHERE batch_id IN (' . implode(',', $ids) . ") AND site IN ($ph)", $chunk) as $r) {
            $out[$r['site']] = ['status' => (string) $r['status'], 'emails' => array_column(json_decode((string) $r['emails'], true) ?: [], 'e')];
        }
    }
    return $out;
}

/** Gửi các website riêng (chưa gửi) của lượt quét sang Tìm email website. Trả về [id lô mới hoặc 0, số website]. */
function gm_send_emails(array $scan): array
{
    $ids  = gm_em_ids($scan);
    $have = [];
    if ($ids) {
        $have = array_flip(array_column(rows('SELECT site FROM em_items WHERE batch_id IN (' . implode(',', $ids) . ')'), 'site'));
    }
    $doms = [];
    foreach (rows("SELECT domain, MAX(COALESCE(reviews, 0)) r FROM gm_places WHERE scan_id = ? AND inside = 1 AND own_site = 1 AND domain <> '' GROUP BY domain ORDER BY r DESC", [$scan['id']]) as $r) {
        if (!isset($have[$r['domain']]) && em_norm((string) $r['domain']) !== null) {
            $doms[] = (string) $r['domain'];
        }
    }
    $doms = array_slice($doms, 0, EM_MAX_SITES);
    if (!$doms) {
        return [0, 0];
    }
    db()->beginTransaction();
    q('INSERT INTO em_batches (user_id, name, note, created_at) VALUES (?,?,?,?)', [$scan['user_id'], mb_substr('Email · ' . $scan['name'], 0, 150), 'Website lấy từ lượt Quét Google Maps #' . $scan['id'], now()]);
    $bid = (int) db()->lastInsertId();
    $n   = em_add($bid, $doms);
    q('UPDATE gm_scans SET em_batches = ? WHERE id = ?', [implode(',', array_slice([...$ids, $bid], -20)), $scan['id']]);
    db()->commit();
    return [$bid, $n];
}

/** Link mở địa điểm trên Google Maps. */
function gm_place_url(array $p): string
{
    return 'https://www.google.com/maps/search/?' . http_build_query(['api' => 1, 'query' => $p['name'] . ((string) $p['address'] !== '' ? ', ' . $p['address'] : '')] + ((string) $p['place_id'] !== '' ? ['query_place_id' => $p['place_id']] : []));
}

/** Điều kiện lọc của bảng kết quả: [mệnh đề WHERE (bắt đầu bằng AND), tham số]. */
function gm_filter(array $scan, string $v, string $search, int $kw): array
{
    $w = match ($v) {
        'out'   => ' AND inside = 0 AND out_m IS NOT NULL AND out_m <= ' . GM_NEAR_M,
        'far'   => ' AND inside = 0 AND (out_m IS NULL OR out_m > ' . GM_NEAR_M . ')',
        'web'   => ' AND inside = 1 AND own_site = 1',
        'noweb' => ' AND inside = 1 AND own_site = 0',
        'phone' => " AND inside = 1 AND phone <> ''",
        'email' => ' AND inside = 1 AND own_site = 1',
        default => ' AND inside = 1',
    };
    $p = [];
    if ($v === 'email') {
        $ids = gm_em_ids($scan);
        $w  .= $ids ? " AND EXISTS (SELECT 1 FROM em_items i WHERE i.batch_id IN (" . implode(',', $ids) . ") AND i.site = gm_places.domain AND i.status = 'found')" : ' AND 1 = 0';
    }
    if ($search !== '') {
        $w  .= ' AND (name LIKE ? OR address LIKE ? OR cats LIKE ? OR phone LIKE ? OR domain LIKE ?)';
        $like = '%' . $search . '%';
        array_push($p, $like, $like, $like, $like, $like);
    }
    if ($kw >= 0) {
        $w  .= ' AND kw = ?';
        $p[] = $kw;
    }
    return [$w, $p];
}

function gm_order(string $sort): string
{
    return match ($sort) {
        'reviews' => 'COALESCE(reviews, -1) DESC, id',
        'rating'  => 'COALESCE(rating, -1) DESC, COALESCE(reviews, -1) DESC, id',
        'name'    => 'name, id',
        default   => 'id',
    };
}

function gm_export_rows(array $scan, array $places): array
{
    $kws   = explode("\n", (string) $scan['keywords']);
    $mails = gm_emails($scan, array_column($places, 'domain'));
    $out   = [['STT', 'Tên địa điểm', 'Danh mục', 'Điện thoại', 'Website', 'Email', 'Số sao', 'Số đánh giá', 'Địa chỉ', 'Từ khóa', 'Trong khu vực', 'Cách ranh giới (km)', 'Vĩ độ', 'Kinh độ', 'Link Google Maps']];
    foreach ($places as $i => $p) {
        $out[] = [$i + 1, $p['name'], $p['cats'], $p['phone'] !== '' ? $p['phone'] : $p['phone_intl'], $p['website'], implode(', ', $mails[$p['domain']]['emails'] ?? []),
            $p['rating'] !== null ? (float) $p['rating'] : '', $p['reviews'] !== null ? (int) $p['reviews'] : '', $p['address'], (string) ($kws[(int) $p['kw']] ?? ''),
            (int) $p['inside'] ? 'Có' : 'Không', !(int) $p['inside'] && ($p['out_m'] ?? null) !== null ? round((int) $p['out_m'] / 1000, 1) : '', $p['lat'] !== null ? (float) $p['lat'] : '', $p['lng'] !== null ? (float) $p['lng'] : '', gm_place_url($p)];
    }
    return $out;
}
