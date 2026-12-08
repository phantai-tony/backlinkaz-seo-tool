<?php
/** Front controller: every request comes through here. Point the domain's document root at /public. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/web.php';

try {
    route();
} catch (Throwable $e) {
    error_log('[seotool] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo cfg('debug', false) ? '<pre>' . e((string) $e) . '</pre>' : 'Đã có lỗi. Vui lòng thử lại sau.';
}
