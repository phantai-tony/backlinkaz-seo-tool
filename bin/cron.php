<?php
/**
 * Background worker. Run every minute from cron:
 *   * * * * * php /path/to/seotool/bin/cron.php >/dev/null 2>&1
 * Also queues a weekly re-scan of every site, and runs the Check link & index queue (app/LinkCheck.php).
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
setting_save('cron_cli_at', (string) time()); // v0.26.0: cron dòng lệnh còn chạy (chỉ nó được mở Chrome để dựng trang)
// v0.26.0: ghi lại máy chủ có Chrome để dựng trang hay không (hỏi phiên bản tối đa mỗi giờ một lần; không mở Chrome khi chưa website nào bật)
if (val('SELECT id FROM sites WHERE render_max > 0 LIMIT 1') || Chrome::binary() !== (Render::state()['bin'] ?? null)) {
    Render::probe();
}
// v0.37.0: quét quảng cáo đối thủ trên máy chủ: bật tiến trình nền khi có lần quét đang chờ (bin/ads-worker.php)
ads_worker_kick();
foreach (rows('SELECT id, last_sitemap_at FROM sites') as $s) {
    if (!$s['last_sitemap_at'] || strtotime($s['last_sitemap_at'] . ' UTC') < time() - (int) cfg('rescan_days', 7) * 86400) {
        Jobs::enqueue((int) $s['id'], 'sitemap');
    }
}
// Google Analytics 4 (v0.21.0): mỗi website đã chọn property, mỗi ngày một lần
foreach (rows("SELECT id, ga_at FROM sites WHERE ga_property <> '' AND ga_account_id IS NOT NULL") as $s) {
    if (!$s['ga_at'] || strtotime($s['ga_at'] . ' UTC') < time() - 20 * 3600) {
        Jobs::enqueue((int) $s['id'], 'ga');
    }
}
// PageSpeed Insights (v0.20.0): mỗi website một lượt đo mỗi psi_days ngày, khi đã có API key
if (ps_enabled()) {
    foreach (rows('SELECT id, psi_at FROM sites') as $s) {
        if (ps_due($s) && !val("SELECT id FROM jobs WHERE site_id = ? AND type = 'psi' AND status IN ('queued','running')", [$s['id']])) {
            ps_start((int) $s['id']);
        }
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
// Số liệu Search Analytics cho audit: mỗi ngày một lần (app/GscData.php)
foreach (rows("SELECT * FROM sites WHERE google_account_id IS NOT NULL AND gsc_property <> ''") as $s) {
    if (gd_due($s)) {
        Jobs::enqueue((int) $s['id'], 'gscdata');
    }
}
// Check link & index (app/LinkCheck.php): link đang chờ và link tới hẹn check lại. Lấy tối đa 25 giây
// khi có việc, phần còn lại của phút dành cho quét website. Hết credit Serper thì tạm dừng 15 phút (lc:state).
$started = time();
$budget  = (int) ($argv[1] ?? 50);
lc_state_set(['last_cron_at' => now()]);
$st = lc_state();
if ($st['paused_until'] === '' || $st['paused_until'] < now()) {
    [$links, $queries, $err] = lc_run_queue(min(25, max(5, $budget - 10)));
    if ($links || $err !== '') {
        echo 'links: ' . $links . ', serper queries: ' . $queries . ($err !== '' ? ', ' . lc_fatal_text($err) : '') . "\n";
    }
} else {
    // Đang tạm dừng vì key Serper: vẫn chạy các lô Check link chỉ check tình trạng (không cần Serper)
    lc_run_queue(min(25, max(5, $budget - 10)), true);
}
// Quét tên miền từ website / Wayback và lịch sử Wayback (app/DomainHarvest.php): archive.org chỉ cho khoảng 14 lượt / phút.
$hp = dh_run_queue(min(20, max(5, $budget - (time() - $started) - 10)));
// Check tên miền (app/DomainCheck.php): tối đa 15 giây mỗi phút khi có việc, tra cứu chậm để không bị máy chủ WHOIS / RDAP chặn.
dc_fix_once(); // một lần sau v0.11.0
dc_fix_0132(); // một lần sau v0.13.2
// v0.15.1 đã bỏ công cụ Ước tính traffic: một lần xóa bảng, token Cloudflare đã lưu và thư mục dữ liệu storage/traffic/
if (setting('tr_removed') !== '1') {
    foreach (['tr_lookups', 'tr_cf'] as $t) {
        try {
            db()->exec('DROP TABLE IF EXISTS ' . $t);
        } catch (Throwable $e) {
        }
    }
    setting_save('tr_cf_token', '');
    $dir = APP_ROOT . '/storage/traffic';
    if (is_dir($dir)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
    setting_save('tr_removed', is_dir($dir) ? '0' : '1');
}
$dn = dc_run_queue(min(15, max(5, $budget - (time() - $started) - 10)));
if ($dn) {
    echo 'domains: ' . $dn . "\n";
}
// Domain theo dõi (app/DomainWatch.php): tra lại các tên tới lịch, chung nhịp hỏi chậm với Check tên miền
$dw = dw_run_queue(min(10, max(0, $budget - (time() - $started) - 10)));
if ($dw) {
    echo 'watch: ' . $dw . "\n";
}
$wb = dh_wb_run(min(15, max(0, $budget - (time() - $started) - 10)));
// Khôi phục website từ Wayback (dùng chung nhịp hỏi archive.org)
$wr = wr_run_queue(min(20, max(0, $budget - (time() - $started) - 12)));
if ($wr) {
    echo 'wayback restore: ' . $wr . "\n";
}
// Tìm email website (app/EmailFinder.php)
$em = em_run_queue(min(20, max(0, $budget - (time() - $started) - 10)));
if ($em) {
    echo 'email sites: ' . $em . "\n";
}
// Phân tích tên miền (app/SeRanking.php): tối đa khoảng một yêu cầu mỗi giây tới Data API của SE Ranking
$sr = sr_run_queue(min(20, max(0, $budget - (time() - $started) - 10)));
if ($sr) {
    echo 'domain metrics: ' . $sr . "\n";
}
// Quét Google Maps (app/Maps.php): từng lượt gọi cách nhau gm_gap() giây; dừng hẳn khi Google báo giới hạn
$gm = gm_run_queue(min(25, max(0, $budget - (time() - $started) - 10)));
// Thời gian còn lại của phút (các hàng khác đã xong việc) dành tiếp cho quét website, chừa 15 giây cho quét site SEO
if (($rest = $budget - (time() - $started) - 15) >= 5) {
    $hp += dh_run_queue($rest);
}
// Còn thời gian thì khôi phục Wayback tiếp (archive.org vẫn giãn nhịp chung)
if (($rest = $budget - (time() - $started) - 15) >= 5) {
    $wr += wr_run_queue($rest);
}
// Quét Google Maps dùng tiếp phần còn lại của phút
if (($rest = $budget - (time() - $started) - 15) >= 8) {
    $gm += gm_run_queue($rest);
}
if ($gm) {
    echo 'maps calls: ' . $gm . "\n";
}
if ($hp || $wb) {
    echo 'harvest pages: ' . $hp . ', wayback: ' . count($wb) . "\n";
}
// Ref domain (app/RefDomains.php): điền số ref domain cho các tên trong lô Check tên miền
$cf = cc_fill_dc(min(10, max(0, $budget - (time() - $started) - 15)));
if ($cf) {
    echo 'ref domain filled: ' . $cf . "\n";
}
// Dự án SEO (app/Projects.php): thứ hạng từ khóa theo dõi từ Search Console, mỗi dự án mỗi ngày một lần
$pj = pj_rank_run(min(15, max(0, $budget - (time() - $started) - 20)));
if ($pj) {
    echo 'project ranks: ' . $pj . "\n";
}
// v0.34.0: thứ hạng thật qua Serper cho từ khóa ★ (mỗi tuần, trong trần credit tháng của từng dự án)
$ps = pj_serp_run(min(15, max(0, $budget - (time() - $started) - 25)));
if ($ps) {
    echo 'project serp: ' . $ps . "\n";
}
// v0.33.0: bản tóm tắt Dự án SEO qua Telegram, mỗi ngày một lần sau giờ đã đặt
$tg = tg_run();
if ($tg) {
    echo 'telegram digests: ' . $tg . "\n";
}
// v0.32.0: đối thủ của dự án (đọc sitemap mỗi tuần, lấy tiêu đề trang mới, lô SE Ranking hằng tháng)
$pc = pj_comp_run(min(12, max(0, $budget - (time() - $started) - 20)));
if ($pc) {
    echo 'project competitors: ' . $pc . "\n";
}
echo 'batches: ' . Jobs::run(max(10, $budget - (time() - $started))) . "\n";
q("DELETE FROM jobs WHERE status IN ('done','failed') AND finished_at < ?", [gmdate('Y-m-d H:i:s', time() - 14 * 86400)]);

// Việc nặng của Common Crawl (tải, đếm ref domain hàng giờ, lấy danh sách ref domain): nhả khóa cron trước
// để các phút sau cron vẫn chạy các việc khác; tiến trình này giữ khóa riêng storage/ccgraph/run.lock.
flock($lock, LOCK_UN);
fclose($lock);
$cc = cc_runner();
if ($cc !== '') {
    echo $cc . "\n";
}
