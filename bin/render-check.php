<?php
/**
 * v0.26.0: kiểm tra máy chủ có dựng trang bằng Chrome được không, và đo thời gian, bộ nhớ khi dựng thử một trang.
 * Chạy trên VPS của công cụ:
 *   php bin/render-check.php                 dựng thử trang chủ của công cụ (base_url trong config.php)
 *   php bin/render-check.php https://ten-mien/duong-dan/
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

$url = (string) ($argv[1] ?? cfg('base_url', ''));
echo 'PHP ' . PHP_VERSION . ', proc_open: ' . (function_exists('proc_open') ? 'dùng được' : 'BỊ TẮT (disable_functions trong ' . (php_ini_loaded_file() ?: 'php.ini') . ')') . "\n";
$bin = Chrome::binary();
echo 'Chrome: ' . ($bin !== '' ? $bin : 'CHƯA CÀI') . "\n";
$free = Render::freeMb();
echo 'RAM trống: ' . ($free === null ? 'không đọc được' : $free . ' MB (cần từ ' . (int) cfg('render_min_free_mb', RENDER_MIN_FREE) . ' MB)') . ', số nhân CPU: ' . cpu_cores() . "\n";
$state = Render::probe(true);
if (empty($state['ok'])) {
    echo 'KẾT QUẢ: chưa dựng trang được. ' . ($state['why'] ?? '') . "\n";
    if ($bin === '') {
        echo "Cài Chrome (cần quyền root):\n  wget -O /tmp/chrome.deb https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb && apt install -y /tmp/chrome.deb && rm /tmp/chrome.deb\n";
    }
    exit(1);
}
echo 'Phiên bản ' . $state['ver'] . ', chạy dưới tài khoản ' . ($state['user'] ?: '(không rõ)') . "\n";
if ($url === '' || !Http::allowed($url)) {
    echo "KẾT QUẢ: Chrome mở được. Thêm một địa chỉ để dựng thử: php bin/render-check.php https://ten-mien/\n";
    exit(0);
}
$t = microtime(true);
$c = Chrome::launch(60);
if (!$c) {
    echo 'KẾT QUẢ: không mở được Chrome. ' . Chrome::$lastError . "\n";
    exit(1);
}
$boot = microtime(true) - $t;
$r    = $c->page($url);
$mem  = $c->memoryMb();
$c->close();
if (!$r['ok']) {
    echo 'KẾT QUẢ: Chrome mở được nhưng không dựng được ' . $url . ': ' . $r['error'] . "\n";
    exit(1);
}
$robots = ['allow' => [], 'disallow' => []];
$dom    = Crawler::parse(Crawler::blank($robots, $url), $r['html'], $r['final'] ?: $url, [], $robots);
$raw    = $r['raw'] !== null ? Crawler::parse(Crawler::blank($robots, $url), $r['raw'], $url, [], $robots) : null;
echo 'Dựng ' . $url . ': HTTP ' . $r['status'] . ', ' . round($r['ms'] / 1000, 1) . ' giây (mở Chrome ' . round($boot, 1) . ' giây), ' . $r['requests'] . ' yêu cầu mạng, không tải ' . $r['blocked'] . " (ảnh, video, font, khung nhúng)\n";
echo 'Bộ nhớ Chrome lúc dựng: khoảng ' . $mem . " MB\n";
echo 'Title sau khi dựng: ' . $dom['title'] . "\n";
echo 'Số từ nội dung chính: HTML gốc ' . ($raw === null ? '?' : $raw['words']) . ', sau khi dựng ' . $dom['words'] . '; link nội bộ: ' . ($raw === null ? '?' : count($raw['links'])) . ' → ' . count($dom['links']) . "\n";
if ($r['errors']) {
    echo "Lỗi JavaScript:\n  " . implode("\n  ", $r['errors']) . "\n";
}
echo "KẾT QUẢ: dựng trang được. Bật cho từng website ở Tổng quan → Phạm vi quét.\n";
