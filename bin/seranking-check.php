<?php
/**
 * Kiểm tra API key của SE Ranking và xem Data API trả dữ liệu ở dạng công cụ đọc được không, trước khi chạy cả một lô.
 * Dùng API key đã lưu ở Cài đặt → Cài đặt SE Ranking; lệnh này không in khóa ra màn hình.
 * Tốn khoảng 130 credit: 2 tên miền × (10 + 5) credit cho ref domain và điểm uy tín, 1 tên miền × 100 credit cho traffic.
 * Chạy trên VPS của công cụ:
 *   php bin/seranking-check.php                          thử với vnexpress.net và dantri.com.vn
 *   php bin/seranking-check.php tenmien1.com tenmien2.vn tự chọn hai tên miền (traffic chỉ hỏi tên miền đầu)
 *   php bin/seranking-check.php --free                   chỉ kiểm tra khóa và số dư, không tốn credit
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

$args = array_values(array_filter(array_slice($argv, 1), fn($a) => !str_starts_with($a, '--')));
$free = in_array('--free', $argv, true);
[$doms] = sr_parse(implode("\n", $args ?: ['vnexpress.net', 'dantri.com.vn']));
$doms   = array_slice($doms, 0, 2);
echo 'BacklinkAZ SEO Tool ' . APP_VERSION . ', PHP ' . PHP_VERSION . ', máy chủ API ' . sr_base() . "\n";
if (!sr_enabled()) {
    exit("DỪNG: chưa có API key. Đăng nhập quản trị viên, vào Cài đặt → Cài đặt SE Ranking, dán Data API key rồi chạy lại.\n");
}
if (!$doms) {
    exit("DỪNG: không có tên miền hợp lệ nào để thử.\n");
}
$show = function (array $res): string {
    return 'HTTP ' . $res['status'] . ($res['status'] >= 200 && $res['status'] < 300 ? '' : ' (' . sr_classify($res) . ') ' . sr_err_text($res));
};
$lock = null;
for ($i = 0; $i < 30 && ($lock = sr_lock()) === null; $i++) {
    sleep(1);
}
if ($lock === null) {
    exit("DỪNG: một lô đang gọi SE Ranking. Hãy thử lại sau một phút.\n");
}
register_shutdown_function(fn() => sr_unlock($lock));

echo "Bước 1, tài khoản (0 credit): ";
$acc = sr_account();
echo $show($acc) . "\n";
if ($acc['status'] < 200 || $acc['status'] >= 300) {
    echo '  câu trả lời: ' . $acc['text'] . "\n";
    exit("KẾT QUẢ: SE Ranking KHÔNG nhận khóa này. Kiểm tra lại khóa (phải là Data API key) ở Cài đặt SE Ranking.\n");
}
foreach (array_slice(sr_flat($acc['json']), 0, 20, true) as $k => $v) {
    echo '  ' . $k . ': ' . short((string) $v, 70) . "\n";
}
$left = sr_credits_left();
echo '  số credit còn lại công cụ đọc được: ' . ($left === null ? 'KHÔNG nhận ra trường số dư (gửi các dòng trên cho người phát triển)' : number_format($left, 0, ',', '.')) . "\n";
if ($free) {
    exit("KẾT QUẢ: khóa hợp lệ. Chưa thử lấy dữ liệu (chạy lại không có --free để thử, tốn khoảng 130 credit).\n");
}

$okLinks = $okAuth = $okTraffic = false;
echo 'Bước 2, ref domain và backlink của ' . implode(', ', $doms) . ' (' . 10 * count($doms) . " credit): ";
sr_pace();
[$res, $got] = sr_fetch_links($doms);
echo $show($res) . "\n";
foreach ($doms as $d) {
    $g = $got[$d] ?? null;
    echo '  ' . $d . ': ' . ($g ? 'ref domain ' . json_encode($g['refdomains']) . ', backlink ' . json_encode($g['backlinks']) . ', dofollow ' . json_encode($g['dofollow']) : 'KHÔNG thấy trong câu trả lời') . "\n";
    $okLinks = $okLinks || ($g && $g['refdomains'] !== null);
}
if (!$okLinks) {
    echo '  câu trả lời thô: ' . $res['text'] . "\n";
}

echo 'Bước 3, điểm uy tín tên miền (' . 5 * count($doms) . " credit): ";
sr_pace();
[$res, $got] = sr_fetch_auth($doms);
echo $show($res) . "\n";
foreach ($doms as $d) {
    $g = $got[$d] ?? null;
    echo '  ' . $d . ': ' . ($g ? 'điểm ' . json_encode($g['da']) : 'KHÔNG thấy trong câu trả lời') . "\n";
    $okAuth = $okAuth || ($g && $g['da'] !== null);
}
if (!$okAuth) {
    echo '  câu trả lời thô: ' . $res['text'] . "\n";
}

echo 'Bước 4, traffic tự nhiên của ' . $doms[0] . " (100 credit): ";
sr_pace();
[$res, $t] = sr_fetch_traffic($doms[0]);
echo $show($res) . "\n";
if ($t) {
    echo '  toàn cầu: ' . number_format((int) $t['traffic'], 0, ',', '.') . ' lượt / tháng, ' . number_format((int) $t['keywords'], 0, ',', '.') . ' từ khóa, giá trị ' . number_format((float) $t['price'], 0, ',', '.') . " USD\n";
    echo '  Việt Nam: ' . ($t['traffic_vn'] === null ? 'không có trong câu trả lời' : number_format((int) $t['traffic_vn'], 0, ',', '.') . ' lượt / tháng') . '; nước nhiều nhất: ' . ($t['top_country'] ?? 'không rõ') . ' (' . number_format((int) ($t['top_traffic'] ?? 0), 0, ',', '.') . ")\n";
    $org = $res['json']['organic'] ?? null;
    echo '  dạng dữ liệu: organic là ' . (is_array($org) ? (array_is_list($org) ? 'danh sách ' . count($org) . ' mục' : 'một đối tượng') : 'KHÔNG có') . '; các trường của mục đầu: ' . implode(', ', array_slice(array_keys((array) (is_array($org) && array_is_list($org) ? ($org[0] ?? []) : $org)), 0, 8)) . "\n";
    $okTraffic = is_array($org) && $org !== [];
} else {
    echo '  câu trả lời thô: ' . $res['text'] . "\n";
}

$after = sr_account();
$left2 = sr_credits_left();
echo 'Số credit còn lại sau khi thử: ' . ($left2 === null ? 'không đọc được' : number_format($left2, 0, ',', '.') . ($left !== null ? ' (đã trừ ' . number_format($left - $left2, 0, ',', '.') . ')' : '')) . "\n";
echo "KẾT QUẢ:\n";
echo '  - Ref domain và backlink: ' . ($okLinks ? 'ĐỌC ĐƯỢC' : 'CHƯA đọc được') . "\n";
echo '  - Điểm uy tín tên miền: ' . ($okAuth ? 'ĐỌC ĐƯỢC' : 'CHƯA đọc được') . "\n";
echo '  - Traffic tự nhiên: ' . ($okTraffic ? 'ĐỌC ĐƯỢC' : 'CHƯA đọc được') . "\n";
echo $okLinks && $okAuth && $okTraffic ? "  - Công cụ Phân tích tên miền dùng được với tài khoản này.\n" : "  - Có phần chưa đọc được: gửi toàn bộ kết quả này cho người phát triển trước khi tạo lô.\n";
