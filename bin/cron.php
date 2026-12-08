<?php
/**
 * Background worker. Run every minute from cron:
 *   * * * * * php /path/to/seotool/bin/cron.php >/dev/null 2>&1
 * Also queues a weekly re-scan of every site.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

$lock = fopen(APP_ROOT . '/storage/cron.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("already running\n");
}
setting_save('cron_at', (string) time()); // lets the tool tell the admin when cron is not running
foreach (rows('SELECT id, last_sitemap_at FROM sites') as $s) {
    if (!$s['last_sitemap_at'] || strtotime($s['last_sitemap_at'] . ' UTC') < time() - (int) cfg('rescan_days', 7) * 86400) {
        Jobs::enqueue((int) $s['id'], 'sitemap');
    }
}
foreach (rows("SELECT id FROM sites WHERE google_account_id IS NOT NULL AND gsc_property <> ''") as $s) {
    // When the last round ended with nothing left to ask, or with Google refusing (quota used up, access
    // removed), the next one waits half an hour instead of starting again every minute.
    $last = row("SELECT finished_at FROM jobs WHERE site_id = ? AND type = 'gsc' AND status = 'done' ORDER BY id DESC LIMIT 1", [$s['id']]);
    if ($last && $last['finished_at'] > gmdate('Y-m-d H:i:s', time() - 1800)) {
        continue;
    }
    Jobs::enqueue((int) $s['id'], 'gsc');
}
echo 'batches: ' . Jobs::run((int) ($argv[1] ?? 50)) . "\n";
q("DELETE FROM jobs WHERE status IN ('done','failed') AND finished_at < ?", [gmdate('Y-m-d H:i:s', time() - 14 * 86400)]);
