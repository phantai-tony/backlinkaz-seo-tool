<?php
/**
 * v0.27.0: kiểm tra máy chủ có lấy được dữ liệu Google Maps không, trước khi quét cả một khu vực.
 * Gửi 4 yêu cầu tới Google, cách nhau đúng khoảng giãn cách của công cụ, rồi in kết quả từng bước.
 * Chạy trên VPS của công cụ:
 *   php bin/maps-check.php                               thử "nha khoa" ở trung tâm Vinh
 *   php bin/maps-check.php "quán cà phê" 21.0285 105.8542  từ khóa, vĩ độ, kinh độ
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

$kw  = trim((string) ($argv[1] ?? 'nha khoa'));
$lat = (float) ($argv[2] ?? 18.6796);
$lng = (float) ($argv[3] ?? 105.6813);
$gap = gm_gap();
echo 'BacklinkAZ SEO Tool ' . APP_VERSION . ', PHP ' . PHP_VERSION . ', cURL ' . (curl_version()['version'] ?? '?') . "\n";
echo 'Từ khóa "' . $kw . '", tâm ' . gm_num($lat, 4) . ',' . gm_num($lng, 4) . ', giãn cách ' . gm_num($gap, 1) . " giây\n";
if (!empty(gm_state()['blocked_at'])) {
    exit('DỪNG: công cụ đang ở trạng thái "Google giới hạn" từ ' . fmt_date((string) gm_state()['blocked_at']) . ". Quản trị viên bấm Chạy tiếp ở trang Quét Google Maps trước đã.\n");
}

// Giữ khóa "mỗi lúc một yêu cầu" trong lúc kiểm tra, để không gọi chồng lên một lượt quét đang chạy
$lock = null;
for ($i = 0; $i < 60 && ($lock = gm_lock()) === null; $i++) {
    sleep(1);
}
if ($lock === null) {
    exit("DỪNG: một lượt quét đang gọi Google. Hãy thử lại sau một phút.\n");
}
register_shutdown_function(fn() => gm_unlock($lock));
if (($early = (float) gm_meta('gm:next') - microtime(true)) > 0) {
    usleep((int) (min($early, 120) * 1e6));
}

/** Số địa điểm nằm trong khung nhìn 1024×768 quanh tâm ở mức zoom. */
$inView = function (array $places, int $zoom) use ($lat, $lng): int {
    $hh = GM_VIEW_H * gm_mpp($lat, $zoom) / GM_DEG / 2;
    $hw = GM_VIEW_W * 360 / (256 * 2 ** $zoom) / 2;
    return count(array_filter($places, fn($p) => $p['lat'] !== null && abs($p['lat'] - $lat) <= $hh && abs($p['lng'] - $lng) <= $hw));
};
$stop = function (array $res, string $step): void {
    if (($why = gm_blocked($res)) !== '') {
        gm_block($why);
        exit("$step: BỊ GIỚI HẠN. $why. Công cụ đã chuyển sang trạng thái dừng; hãy chờ vài giờ.\n");
    }
};
$wait = function () use ($gap): void {
    usleep((int) ($gap * 1e6));
};

// Bước 1: mở trang Google Maps, đọc mẫu yêu cầu
cache_set('gm:tpl:vi', null);
$t = gm_template('vi', $kw, $lat, $lng);
gm_count_call(null);
$res = $t['res'];
echo 'Bước 1, trang Google Maps: HTTP ' . $res['status'] . ', ' . lc_n(strlen($res['body'])) . ' byte, ' . $res['ms'] . ' ms' . ($res['location'] !== '' ? ', chuyển tới ' . short($res['location'], 70) : '') . "\n";
$stop($res, 'Bước 1');
if (!$t['tpl']) {
    exit("KẾT QUẢ: KHÔNG đọc được mẫu yêu cầu trong trang Google Maps. Hãy gửi dòng này cho người phát triển.\n");
}
echo '  mẫu yêu cầu: pb ' . strlen($t['tpl']['pb']) . ' ký tự, tham số ' . json_encode($t['tpl']['params']) . "\n";

$ask = function (int $zoom, int $offset, string $label) use ($t, $kw, $lat, $lng, $stop, $inView): array {
    $res = gm_http(gm_request_url($t['tpl'], $kw, $lat, $lng, $zoom, $offset));
    gm_count_call(null);
    $stop($res, $label);
    $places = $res['status'] === 200 ? gm_parse($res['body']) : null;
    echo $label . ': HTTP ' . $res['status'] . ', ' . lc_n(strlen($res['body'])) . ' byte, ' . $res['ms'] . ' ms, '
        . ($places === null ? 'KHÔNG đọc được dữ liệu (mở đầu: ' . json_encode(substr($res['body'], 0, 12)) . ')' : count($places) . ' địa điểm, ' . $inView($places, $zoom) . ' trong khung nhìn') . "\n";
    return $places ?? [];
};

$wait();
$p1 = $ask(14, 0, 'Bước 2, trang 1 ở zoom 14');
if ($p1) {
    $n = count($p1);
    echo '  có điện thoại ' . count(array_filter($p1, fn($p) => $p['phone'] !== '' || $p['phone_intl'] !== '')) . "/$n, có website " . count(array_filter($p1, fn($p) => $p['website'] !== '')) . "/$n, website riêng "
        . count(array_filter($p1, fn($p) => $p['own_site'])) . "/$n, có số sao " . count(array_filter($p1, fn($p) => $p['rating'] !== null)) . "/$n, có danh mục " . count(array_filter($p1, fn($p) => $p['cats'] !== '')) . "/$n\n";
    $f = $p1[0];
    echo '  ví dụ: ' . $f['name'] . ' | ' . ($f['phone'] ?: $f['phone_intl'] ?: 'không có điện thoại') . ' | ' . ($f['domain'] ?: 'không có website') . ' | ' . ($f['rating'] ?? '-') . ' sao, ' . ($f['reviews'] ?? '-') . ' đánh giá | ' . short($f['address'], 60) . "\n";
}
$wait();
$p2   = $ask(14, GM_PAGE, 'Bước 3, trang 2 ở zoom 14');
$same = count(array_intersect(array_column($p1, 'fid'), array_column($p2, 'fid')));
$page = $p2 && $same <= count($p2) / 2;
echo '  trùng với trang 1: ' . $same . '/' . count($p2) . ' => lật trang ' . (!$p2 ? 'không có trang 2' : ($page ? 'HOẠT ĐỘNG' : 'KHÔNG hoạt động (công cụ sẽ chỉ chia ô)')) . "\n";
$wait();
$p3  = $ask(16, 0, 'Bước 4, ô nhỏ ở zoom 16');
$new = count(array_diff(array_column($p3, 'fid'), array_column($p1, 'fid'), array_column($p2, 'fid')));
echo '  địa điểm mới so với hai trang ở zoom 14: ' . $new . '/' . count($p3) . "\n";

echo 'Hôm nay đã gọi ' . lc_n(gm_calls_today()) . '/' . lc_n(gm_daily_cap()) . " lượt.\n";
echo 'KẾT QUẢ: ' . ($p1 ? 'lấy được dữ liệu Google Maps từ máy chủ này' . ($page ? ', lật trang hoạt động.' : ', lật trang không hoạt động.') : 'KHÔNG lấy được địa điểm nào. Hãy gửi toàn bộ các dòng trên cho người phát triển.') . "\n";
exit($p1 ? 0 : 1);
