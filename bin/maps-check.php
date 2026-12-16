<?php
/**
 * Kiểm tra máy chủ có lấy được dữ liệu Google Maps không, và bằng cách nào, trước khi quét cả một khu vực.
 * Gửi 5 đến 7 yêu cầu tới Google, cách nhau đúng khoảng giãn cách của công cụ, rồi in kết quả từng bước:
 *   1-2  mở trang Google Maps ở zoom 14, rồi gọi link dữ liệu của trang đó đúng nguyên văn
 *   3-4  mở trang Google Maps ở zoom 16, rồi gọi link của trang đó đúng nguyên văn
 *   5    khi có một trang đưa link không có chữ ký: dựng yêu cầu từ mẫu đó (zoom 14, trang 2, zoom 16)
 * Chạy trên VPS của công cụ:
 *   php bin/maps-check.php                                  thử "nha khoa" ở trung tâm Vinh
 *   php bin/maps-check.php "quán cà phê" 21.0285 105.8542   từ khóa, vĩ độ, kinh độ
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

$first = true;
/** Một yêu cầu tới Google, có giãn cách và đếm lượt. Bị giới hạn thì ghi trạng thái dừng và thoát. */
$get = function (string $url, string $step) use (&$first, $gap): array {
    if (!$first) {
        usleep((int) ($gap * 1e6));
    }
    $first = false;
    $res   = gm_http($url);
    gm_count_call(null);
    if (($why = gm_blocked($res)) !== '') {
        gm_block($why);
        exit("$step: BỊ GIỚI HẠN. $why. Công cụ đã chuyển sang trạng thái dừng; hãy chờ vài giờ.\n");
    }
    return $res;
};
/** Số địa điểm nằm trong khung nhìn 1024×768 quanh tâm ở mức zoom. */
$inView = function (array $places, int $zoom) use ($lat, $lng): int {
    $hh = GM_VIEW_H * gm_mpp($lat, $zoom) / GM_DEG / 2;
    $hw = GM_VIEW_W * 360 / (256 * 2 ** $zoom) / 2;
    return count(array_filter($places, fn($p) => $p['lat'] !== null && abs($p['lat'] - $lat) <= $hh && abs($p['lng'] - $lng) <= $hw));
};
/** Mở trang Google Maps ở một mức zoom và đọc link dữ liệu của nó. Trả về [link|null, có chữ ký hay không]. */
$openPage = function (int $zoom, string $step) use ($get, $kw, $lat, $lng): array {
    $res  = $get(gm_page_url('vi', $kw, $lat, $lng, $zoom), $step);
    $link = $res['status'] === 200 ? gm_link_from($res['body']) : null;
    echo $step . ', trang Google Maps ở zoom ' . $zoom . ': HTTP ' . $res['status'] . ', ' . lc_n(strlen($res['body'])) . ' byte, ' . $res['ms'] . ' ms' . ($res['location'] !== '' ? ', chuyển tới ' . short($res['location'], 70) : '') . "\n";
    if ($link === null) {
        echo "  KHÔNG thấy link dữ liệu trong trang\n";
        return [null, false];
    }
    $i    = gm_link_info($link);
    $view = ['ok' => 'đúng', 'zoom' => 'SAI mức zoom', 'center' => 'SAI tâm', 'none' => 'không đọc được'][gm_view_check($link, $lat, $lng, $zoom)];
    echo '  link ' . strlen($link) . ' ký tự, pb ' . strlen($i['pb']) . ' ký tự, tham số: ' . implode(' ', $i['names']) . ' => ' . ($i['plain'] ? 'KHÔNG có chữ ký' : 'CÓ chữ ký hoặc tham số lạ') . '; khung nhìn trong link: ' . $view
        . ($i['view'] ? ' (' . gm_num($i['view'][0], 0) . ' m, ' . gm_num($i['view'][2], 4) . ',' . gm_num($i['view'][1], 4) . ')' : '') . "\n";
    return [$link, !$i['plain']];
};
/** Gọi một địa chỉ dữ liệu và đọc kết quả. Trả về danh sách địa điểm, hoặc null khi không đọc được. */
$ask = function (string $url, int $zoom, string $step) use ($get, $inView): ?array {
    $res    = $get($url, $step);
    $places = $res['status'] === 200 ? gm_parse($res['body']) : null;
    echo $step . ': HTTP ' . $res['status'] . ', ' . lc_n(strlen($res['body'])) . ' byte, ' . $res['ms'] . ' ms, '
        . ($places === null ? 'KHÔNG đọc được dữ liệu' : count($places) . ' địa điểm, ' . $inView($places, $zoom) . ' trong khung nhìn') . "\n";
    if ($places === null) {
        // Vài thông tin để biết câu trả lời ở dạng gì (không in nội dung)
        $h = $res['headers'] ?? [];
        echo '  content-type: ' . ($h['content-type'] ?? '-') . '; content-encoding: ' . ($h['content-encoding'] ?? '-') . '; 16 byte đầu (hex): ' . bin2hex(substr($res['body'], 0, 16))
            . '; là chữ UTF-8: ' . (mb_check_encoding(substr($res['body'], 0, 3000), 'UTF-8') ? 'có' : 'không') . "\n";
    }
    return $places;
};
$same = fn(?array $a, ?array $b): int => count(array_intersect(array_column($a ?? [], 'fid'), array_column($b ?? [], 'fid')));

// Bước 1-4: mở trang ở hai khung nhìn, gọi link của từng trang đúng nguyên văn
$show = function (array $p): void {
    $n = count($p);
    echo '  có điện thoại ' . count(array_filter($p, fn($x) => $x['phone'] !== '' || $x['phone_intl'] !== '')) . "/$n, có website " . count(array_filter($p, fn($x) => $x['website'] !== '')) . "/$n, website riêng "
        . count(array_filter($p, fn($x) => $x['own_site'])) . "/$n, có số sao " . count(array_filter($p, fn($x) => $x['rating'] !== null)) . "/$n, có danh mục " . count(array_filter($p, fn($x) => $x['cats'] !== '')) . "/$n\n";
    $f = $p[0];
    echo '  ví dụ: ' . $f['name'] . ' | ' . ($f['phone'] ?: $f['phone_intl'] ?: 'không có điện thoại') . ' | ' . ($f['domain'] ?: 'không có website') . ' | ' . ($f['rating'] ?? '-') . ' sao, ' . ($f['reviews'] ?? '-') . ' đánh giá | ' . short($f['address'], 60) . "\n";
};
[$link, $signed] = $openPage(14, 'Bước 1');
if ($link === null) {
    exit("KẾT QUẢ: KHÔNG lấy được link dữ liệu từ trang Google Maps. Hãy gửi toàn bộ các dòng trên cho người phát triển.\n");
}
gm_page_seen(14, $signed);
$p1 = $ask(gm_base() . $link, 14, 'Bước 2, link nguyên văn ở zoom 14');
if ($p1) {
    $show($p1);
}
[$link2, $signed2] = $openPage(16, 'Bước 3');
$p2 = null;
if ($link2 !== null) {
    gm_page_seen(16, $signed2);
    $p2 = $ask(gm_base() . $link2, 16, 'Bước 4, link nguyên văn ở zoom 16');
    if ($p2 !== null) {
        echo '  địa điểm mới so với bước 2: ' . (count($p2) - $same($p2, $p1)) . '/' . count($p2) . "\n";
        if (!$p1 && $p2) {
            $show($p2);
        }
    }
}
// Ghi nhớ điều vừa biết về link có chữ ký, để lượt quét không phải tự dò
foreach ([[$signed, $p1], [$link2 !== null && $signed2, $p2]] as [$sg, $got]) {
    if ($sg) {
        gm_signed_set(['bad_until' => $got === null ? time() + 6 * 3600 : 0]);
    }
}
if (gm_signed()['bad_until'] > time()) {
    echo "  => link có chữ ký trả nội dung công cụ không đọc được: trong 6 giờ tới, trang nào đưa link có chữ ký sẽ bị bỏ qua.\n";
}

// Bước 5: dựng từ mẫu, lấy mẫu từ trang nào đưa link không có chữ ký
$tplOk = null;
$page  = null;
$tpl   = (!$signed ? gm_template_from_link($link) : null) ?? ($link2 !== null && !$signed2 ? gm_template_from_link($link2) : null);
if (!$tpl) {
    echo 'Bước 5: bỏ qua. ' . ($signed && ($link2 === null || $signed2) ? 'Cả hai trang đều đưa link có chữ ký nên không có mẫu để dựng; chạy lại lệnh này sau vài phút.' : 'Link không đúng dạng để làm mẫu.') . "\n";
} else {
    $a     = $ask(gm_request_url($tpl, $kw, $lat, $lng, 14, 0), 14, 'Bước 5a, dựng từ mẫu, zoom 14');
    $tplOk = $a !== null && count($a) > 0;
    if ($p1) {
        echo '  trùng với bước 2: ' . $same($a, $p1) . '/' . count($a ?? []) . "\n";
    }
    if ($tplOk) {
        gm_meta_set('gm:tplmode', null);
        cache_set('gm:tpl:vi', $tpl); // lượt quét dùng luôn mẫu này, khỏi mở trang lần nữa
        $b    = $ask(gm_request_url($tpl, $kw, $lat, $lng, 14, GM_PAGE), 14, 'Bước 5b, dựng từ mẫu, trang 2');
        $page = $b !== null && count($b) > 0 && $same($b, $a) <= count($b) / 2;
        echo '  trùng với trang 1: ' . $same($b, $a) . '/' . count($b ?? []) . ' => lật trang ' . ($b === null ? 'KHÔNG được nhận' : (!$b ? 'không có trang 2' : ($page ? 'HOẠT ĐỘNG' : 'KHÔNG hoạt động'))) . "\n";
        $c = $ask(gm_request_url($tpl, $kw, $lat, $lng, 16, 0), 16, 'Bước 5c, dựng từ mẫu, zoom 16');
        echo '  địa điểm mới so với zoom 14: ' . (count($c ?? []) - $same($c, array_merge($a ?? [], $b ?? []))) . '/' . count($c ?? []) . "\n";
    } elseif ($a === null) {
        // Ghi lại ngay để lượt quét không phải tự dò: tắt cách dựng từ mẫu 6 giờ
        gm_meta_set('gm:tplmode', json_encode(['off_until' => time() + 6 * 3600, 'strikes' => 0]));
        echo "  => công cụ tắt cách dựng từ mẫu trong 6 giờ; các lượt quét đi theo link của từng trang.\n";
    }
}

echo 'Hôm nay đã gọi ' . lc_n(gm_calls_today()) . '/' . lc_n(gm_daily_cap()) . " lượt.\n";
echo "KẾT QUẢ:\n";
$r1 = fn(bool $sg, ?array $got): string => ($sg ? 'có chữ ký' : 'không chữ ký') . ', ' . ($got === null ? 'KHÔNG đọc được' : 'đọc được');
echo '  - Link nguyên văn của trang: lần 1 ' . $r1($signed, $p1) . '; lần 2 ' . ($link2 === null ? 'không có link' : $r1($signed2, $p2)) . "\n";
echo '  - Dựng từ mẫu: ' . ($tplOk === null ? 'không thử' : ($tplOk ? 'HOẠT ĐỘNG' : 'KHÔNG hoạt động')) . ($page === null ? '' : ', lật trang ' . ($page ? 'HOẠT ĐỘNG' : 'KHÔNG hoạt động')) . "\n";
$can = $tplOk || ($p1 !== null && count($p1) > 0) || ($p2 !== null && count($p2) > 0);
echo '  - ' . ($can ? 'Quét được từ máy chủ này' . ($tplOk ? ', bằng cách dựng từ mẫu' : ', theo cách 2 lượt gọi mỗi ô') . '.' : 'CHƯA quét được lúc này (cả hai trang đều không cho dữ liệu đọc được). Chạy lại sau vài phút; nếu vẫn vậy, gửi các dòng trên cho người phát triển.') . "\n";
exit($can ? 0 : 1);
