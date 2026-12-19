<?php
/**
 * v0.37.0: tiến trình nền quét quảng cáo đối thủ trên máy chủ (Chrome không giao diện). Cron tự bật khi có lần quét đang chờ;
 * mỗi lúc chỉ một tiến trình (storage/ads-worker.lock). Chạy tay để thử: php bin/ads-worker.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';
set_time_limit(0);
ads_worker_run();
