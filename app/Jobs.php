<?php
/**
 * Background work. Each job does a small batch and puts itself back in the queue until the site is done,
 * so one cron run never takes long and many sites share the time fairly.
 *   sitemap → crawl → (gsc) ; keywords from Search Console come with the gsc job.
 */
declare(strict_types=1);

const IMG_HEAVY_BYTES = 200_000;
const IMG_LEGACY_BYTES = 50_000; // v0.23.0: ảnh từ 50 KB trở lên đáng đổi sang WebP/AVIF

final class Jobs
{
    public static function enqueue(int $siteId, string $type, int $delaySeconds = 0): void
    {
        if (val("SELECT id FROM jobs WHERE site_id = ? AND type = ? AND status IN ('queued','running')", [$siteId, $type])) {
            return;
        }
        q('INSERT INTO jobs (site_id, type, status, run_after, created_at) VALUES (?,?,?,?,?)', [$siteId, $type, 'queued', gmdate('Y-m-d H:i:s', time() + $delaySeconds), now()]);
    }

    /** Work through the queue for at most $seconds. Returns the number of batches run. */
    public static function run(int $seconds = 50, ?int $onlySite = null): int
    {
        $end  = microtime(true) + $seconds;
        $done = 0;
        // A job left "running" by a crashed request is picked up again after ten minutes.
        q("UPDATE jobs SET status = 'queued' WHERE status = 'running' AND run_after < ?", [gmdate('Y-m-d H:i:s', time() - 600)]);
        while (microtime(true) < $end) {
            // The scan goes first: it is what someone is watching. Questions to Google wait their turn,
            // otherwise a long round of them (seconds per page) would hold the scan back.
            $job = $onlySite
                ? row("SELECT * FROM jobs WHERE status = 'queued' AND run_after <= ? AND site_id = ? ORDER BY (type IN ('gsc','gscdata')), id LIMIT 1", [now(), $onlySite])
                : row("SELECT * FROM jobs WHERE status = 'queued' AND run_after <= ? ORDER BY (type IN ('gsc','gscdata')), run_after, id LIMIT 1", [now()]);
            if (!$job) {
                break;
            }
            q("UPDATE jobs SET status = 'running', run_after = ?, attempts = attempts + 1 WHERE id = ? AND status = 'queued'", [now(), $job['id']]);
            $site = row('SELECT * FROM sites WHERE id = ?', [$job['site_id']]);
            try {
                $result = $site ? self::{'job' . ucfirst($job['type'])}($site) : ['done', 'site removed'];
            } catch (Throwable $e) {
                $result = [(int) $job['attempts'] >= 5 ? 'failed' : 'again', short($e->getMessage(), 200)];
            }
            [$state, $note, $wait] = $result + [1 => '', 2 => 0];
            if ($state === 'again') {
                q("UPDATE jobs SET status = 'queued', run_after = ?, note = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', time() + (int) $wait), short($note, 250), $job['id']]);
            } else {
                q('UPDATE jobs SET status = ?, note = ?, finished_at = ? WHERE id = ?', [$state === 'failed' ? 'failed' : 'done', short($note, 250), now(), $job['id']]);
            }
            $done++;
        }
        return $done;
    }

    private static function addUrl(int $siteId, string $url, bool $inSitemap, int $depth): ?int
    {
        $url = Http::clean($url);
        if ($url === '' || strlen($url) > 690) {
            return null;
        }
        $hash = sha1($url);
        $id   = val('SELECT id FROM urls WHERE site_id = ? AND url_hash = ?', [$siteId, $hash]);
        if ($id) {
            if ($inSitemap) {
                q('UPDATE urls SET in_sitemap = 1 WHERE id = ?', [$id]);
            }
            return (int) $id;
        }
        q('INSERT INTO urls (site_id, url, url_hash, in_sitemap, depth, first_seen) VALUES (?,?,?,?,?,?)', [$siteId, $url, $hash, $inSitemap ? 1 : 0, $depth, now()]);
        return (int) db()->lastInsertId();
    }

    /**
     * Bỏ các URL chỉ khác trang thật ở tham số theo dõi (utm_*, gclid…), do bản quét cũ (trước v0.22.4) lưu lại.
     * Từ v0.22.4 trình quét đi theo địa chỉ gốc, nên giữ các URL này chỉ sinh lỗi trùng (hreflang, title, nội dung).
     */
    private static function dropTrackingUrls(int $siteId): void
    {
        $ids = [];
        foreach (rows('SELECT id, url FROM urls WHERE site_id = ? AND url LIKE ?', [$siteId, '%?%']) as $r) {
            if (Http::stripTracking((string) $r['url']) !== (string) $r['url']) {
                $ids[] = (int) $r['id'];
            }
        }
        foreach (array_chunk($ids, 200) as $chunk) {
            $in = implode(',', $chunk);
            foreach (['url_hreflang', 'url_changes', 'psi', 'marks'] as $t) {
                q("DELETE FROM $t WHERE site_id = ? AND url_id IN ($in)", [$siteId]);
            }
            q("DELETE FROM urls WHERE site_id = ? AND id IN ($in)", [$siteId]);
        }
    }

    /** Step 1: read robots.txt and the sitemaps, and start a fresh crawl. */
    private static function jobSitemap(array $site): array
    {
        $siteId = (int) $site['id'];
        $robots = Crawler::robots($site['home_url']);
        $roots  = [];
        $found  = Crawler::sitemapUrls($site['home_url'], $robots, (int) $site['max_urls'], $roots);
        Scans::baseline($siteId);
        Scans::start($siteId);
        q('UPDATE sites SET sitemaps = ? WHERE id = ?', [json_encode(array_slice($roots, 0, 10)), $siteId]);
        q('DELETE FROM issues WHERE site_id = ?', [$siteId]);
        q('DELETE FROM url_links WHERE site_id = ?', [$siteId]);
        q('DELETE FROM img_sizes WHERE site_id = ?', [$siteId]); // đo lại dung lượng ảnh mỗi lần quét
        el_reset($siteId); // kiểm tra lại link ra ngoài mỗi lần quét
        self::dropTrackingUrls($siteId);
        q('UPDATE urls SET in_sitemap = 0, inlinks = 0, crawled_at = NULL WHERE site_id = ?', [$siteId]);
        self::addUrl($siteId, $site['home_url'], false, 0);
        foreach ($found as $u) {
            self::addUrl($siteId, $u, true, 1);
        }
        q('UPDATE sites SET last_sitemap_at = ? WHERE id = ?', [now(), $siteId]);
        self::enqueue($siteId, 'crawl');
        return ['done', count($found) . ' URL trong sitemap' . ($robots['found'] ? '' : ', không có robots.txt')];
    }

    /** Step 2: fetch a batch of pages, record what they say about themselves, follow internal links. */
    private static function jobCrawl(array $site): array
    {
        $siteId = (int) $site['id'];
        $batch  = rows('SELECT * FROM urls WHERE site_id = ? AND crawled_at IS NULL ORDER BY in_sitemap DESC, depth, id LIMIT ' . (int) cfg('crawl_batch', 12), [$siteId]);
        if (!$batch) {
            Checks::siteIssues($siteId);
            q('UPDATE sites SET last_crawl_at = ? WHERE id = ?', [now(), $siteId]);
            // Còn link ra ngoài chưa kiểm tra: kiểm tra xong mới chốt lần quét (để lỗi link ra ngoài có trong báo cáo)
            if (cfg('ext_check', true) && val('SELECT id FROM ext_links WHERE site_id = ? AND status IS NULL LIMIT 1', [$siteId])) {
                self::enqueue($siteId, 'extlinks');
                return ['done', 'Thu thập xong, đang kiểm tra link ra ngoài'];
            }
            self::finishScan($site);
            return ['done', 'Thu thập xong'];
        }
        $robots  = Crawler::robots($site['home_url']);
        $total   = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ?', [$siteId]);
        $catalog = Checks::catalog();
        foreach ($batch as $u) {
            $p                    = Crawler::page($u['url'], $robots);
            [$indexable, $reason] = Checks::indexability($p, $u['url']);
            // Trang đọc được: ghi lại title / H1 / mô tả / nội dung đổi so với lần quét trước (để so traffic trước và sau khi sửa)
            $hash = $p['http_status'] === 200 && $p['text'] !== '' ? gd_track_changes($siteId, $u, $p) : ($u['content_hash'] ?? null);
            q(
                'UPDATE urls SET http_status=?, final_url=?, content_type=?, indexable=?, index_reason=?, title=?, description=?, h1=?, h1_count=?, canonical=?, robots_meta=?, lang=?, hreflang_count=?, words=?, images=?, images_no_alt=?, links_internal=?, links_external=?, schema_types=?, bytes=?, ms=?, crawled_at=?, body_fold=?, content_hash=?, body_hash=?, simhash=? WHERE id=?',
                [$p['http_status'], short($p['final_url'], 690), substr($p['content_type'], 0, 80), $indexable ? 1 : 0, $reason, $p['title'], $p['description'], $p['h1'], $p['h1_count'], short($p['canonical'], 690), substr($p['robots_meta'], 0, 190), substr($p['lang'], 0, 20), $p['hreflang_count'], $p['words'], $p['images'], $p['images_no_alt'], $p['links_internal'], $p['links_external'], $p['schema_types'], $p['bytes'], $p['ms'], now(), $p['text'] !== '' ? $p['text'] : null, $hash, $p['body_hash'], $p['simhash'], $u['id']]
            );
            $linkIds = [];
            q('DELETE FROM issues WHERE url_id = ?', [$u['id']]);
            [$p['img_heavy'], $p['img_legacy']] = $indexable && $p['img_urls'] ? self::heavyImages($siteId, $p['img_urls']) : [[], []];
            foreach (Checks::pageIssues($p, $u['url'], (bool) $u['in_sitemap'], $indexable, $reason, Checks::same($u['url'], (string) $site['home_url'])) as $code => $found) {
                [$detail, $sev] = is_array($found) ? $found : [$found, $catalog[$code][0]];
                q('INSERT INTO issues (site_id, url_id, code, severity, detail) VALUES (?,?,?,?,?)', [$siteId, $u['id'], $code, $sev, short($detail, 250)]);
            }
            foreach ($p['links'] as $link) {
                if (Checks::same($link, $u['url'])) {
                    continue;
                }
                $id = val('SELECT id FROM urls WHERE site_id = ? AND url_hash = ?', [$siteId, sha1(Http::clean($link))]);
                if (!$id && $total < (int) $site['max_urls']) {
                    $id = self::addUrl($siteId, $link, false, (int) $u['depth'] + 1);
                    $total++;
                }
                if ($id) {
                    q('UPDATE urls SET inlinks = inlinks + 1 WHERE id = ?', [$id]);
                    $linkIds[] = (int) $id;
                }
            }
            gd_save_links($siteId, (int) $u['id'], $linkIds);
            q('DELETE FROM url_hreflang WHERE site_id = ? AND url_id = ?', [$siteId, $u['id']]);
            foreach ($p['hreflangs'] as [$lang, $href]) {
                q('INSERT INTO url_hreflang (site_id, url_id, lang, href_hash) VALUES (?,?,?,?)', [$siteId, $u['id'], $lang, sha1(Http::clean($href))]);
            }
            if ($p['ext'] && cfg('ext_check', true)) {
                el_save($siteId, (int) $u['id'], $p['ext']);
            }
            usleep((int) cfg('crawl_delay_ms', 250) * 1000);
        }
        $left = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ? AND crawled_at IS NULL', [$siteId]);
        return ['again', 'Còn ' . $left . ' URL'];
    }

    /** Chốt lần quét: lỗi link ra ngoài, số liệu lần quét, rồi hỏi Google (nếu đã kết nối Search Console). */
    private static function finishScan(array $site): void
    {
        $siteId = (int) $site['id'];
        Checks::extIssues($siteId);
        Checks::psiIssues($siteId); // kết quả PageSpeed đã có (đo theo lịch riêng)
        Scans::finish($siteId);
        if ($site['google_account_id'] && $site['gsc_property'] !== '') {
            self::enqueue($siteId, 'gsc');
        }
    }

    /** Google Analytics 4 (v0.21.0): một lần gọi runReport cho cả website, mỗi ngày. */
    private static function jobGa(array $site): array
    {
        $err = ga_sync($site);
        if ($err !== null) {
            q('UPDATE sites SET ga_error = ?, ga_at = ? WHERE id = ?', [short($err, 240), now(), $site['id']]);
            return ['done', $err];
        }
        return ['done', 'Đã lấy số liệu GA4'];
    }

    /** PageSpeed Insights (v0.20.0): đo từng trang một (10–40 giây / trang, máy chủ Google đo), lưu và cập nhật lỗi tốc độ khi xong. */
    private static function jobPsi(array $site): array
    {
        $siteId = (int) $site['id'];
        if (!ps_enabled()) {
            return ['done', 'Chưa có API key PageSpeed'];
        }
        if (val("SELECT id FROM jobs WHERE site_id = ? AND type IN ('sitemap','crawl','extlinks') AND status IN ('queued','running')", [$siteId])) {
            return ['again', 'Chờ quét xong', 60];
        }
        $t = ps_next($site);
        if (!$t) {
            Checks::psiIssues($siteId);
            return ['done', 'Đã đo PageSpeed'];
        }
        $r = ps_fetch((string) $t['url']);
        ps_save($siteId, $t, $r);
        // Google báo hết hạn mức / key sai: dừng lượt này, thử lại sau 1 giờ
        if ($r['error'] !== '' && preg_match('/HTTP (400|403|429)/', $r['error'])) {
            return ['again', $r['error'], 3600];
        }
        return ['again', 'Đã đo ' . short((string) $t['url'], 80)];
    }

    /** Step 3 (v0.18.0): kiểm tra link ra ngoài gom được trong lúc quét (app/ExtLinks.php), mỗi lượt khoảng 25 giây. */
    private static function jobExtlinks(array $site): array
    {
        $siteId = (int) $site['id'];
        if (val("SELECT id FROM jobs WHERE site_id = ? AND type IN ('sitemap','crawl') AND status IN ('queued','running')", [$siteId])) {
            return ['done', 'Bỏ: website đang được quét lại'];
        }
        $left = el_run($siteId, (float) cfg('ext_batch_seconds', 25));
        if ($left > 0) {
            $all = (int) val("SELECT COUNT(*) FROM ext_links WHERE site_id = ? AND (status IS NULL OR status <> 'skip')", [$siteId]);
            return ['again', 'kiểm tra link ra ngoài ' . max(0, $all - $left) . '/' . $all];
        }
        self::finishScan($site);
        return ['done', 'Đã kiểm tra link ra ngoài'];
    }

    /**
     * Ảnh của một trang: [nặng hơn IMG_HEAVY_BYTES, từ IMG_LEGACY_BYTES trở lên mà vẫn trả JPEG/PNG/GIF/BMP].
     * Dung lượng lấy từ header Content-Length (chỉ tải vài KB đầu rồi ngắt), mỗi ảnh đo một lần mỗi lần quét;
     * tối đa img_check_max ảnh / lần quét và 8 ảnh mới / trang để nhẹ cho VPS và website.
     * Hỏi kèm header Accept nhận WebP/AVIF như trình duyệt, nên CDN tự đổi định dạng theo trình duyệt không bị báo nhầm.
     */
    private static function heavyImages(int $siteId, array $imgs): array
    {
        $heavy  = [];
        $legacy = [];
        $new    = 0;
        $budget = (int) cfg('img_check_max', 300);
        foreach ($imgs as $img) {
            $hash = sha1($img);
            $have = row('SELECT bytes, ctype FROM img_sizes WHERE site_id = ? AND img_hash = ?', [$siteId, $hash]);
            if (!$have) {
                if ($new >= 8 || (int) val('SELECT COUNT(*) FROM img_sizes WHERE site_id = ?', [$siteId]) >= $budget) {
                    continue;
                }
                $new++;
                $res   = Http::get($img, 1, 8, 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8');
                $len   = (int) ($res['headers']['content-length'][0] ?? 0);
                $bytes = $res['status'] === 200 && $len > 0 ? $len : null;
                $ctype = $res['status'] === 200 ? substr($res['content_type'], 0, 40) : '';
                q('INSERT INTO img_sizes (site_id, img_hash, url, bytes, ctype) VALUES (?,?,?,?,?)', [$siteId, $hash, short($img, 690), $bytes, $ctype]);
                $have = ['bytes' => $bytes, 'ctype' => $ctype];
            }
            $label = basename((string) parse_url($img, PHP_URL_PATH)) . ' (' . lc_n((int) round(((int) $have['bytes']) / 1024)) . ' KB)';
            if ($have['bytes'] !== null && (int) $have['bytes'] > IMG_HEAVY_BYTES) {
                $heavy[] = $label;
            }
            if ($have['bytes'] !== null && (int) $have['bytes'] >= IMG_LEGACY_BYTES && in_array((string) $have['ctype'], ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/bmp'], true)) {
                $legacy[] = $label;
            }
        }
        return [$heavy, $legacy];
    }

    /** Số liệu Search Analytics cho phần audit (app/GscData.php): mỗi ngày một lần, chia nhiều lượt ngắn. */
    private static function jobGscdata(array $site): array
    {
        if (!$site['google_account_id'] || $site['gsc_property'] === '' || !Gsc::enabled()) {
            return ['done', 'Chưa kết nối Search Console'];
        }
        if (!gd_due($site)) {
            return ['done', 'Số liệu còn mới'];
        }
        return gd_sync($site, 8);
    }

    /** Step 3 (only with Search Console connected): Google's own index status, then the queries. */
    private static function jobGsc(array $site): array
    {
        $siteId = (int) $site['id'];
        $acc    = (int) $site['google_account_id'];
        if (!$acc || $site['gsc_property'] === '' || !Gsc::enabled()) {
            return ['done', 'Chưa kết nối Search Console'];
        }
        // While the site is being scanned, Google's answers would be about pages whose result is about to
        // change, and would be asked again once the scan ends. Wait for the scan instead.
        if (val("SELECT id FROM jobs WHERE site_id = ? AND type IN ('sitemap','crawl','extlinks') AND status IN ('queued','running')", [$siteId])) {
            return ['again', 'Chờ quét xong', 30];
        }
        // Từ khóa và số liệu hiệu suất: việc gscdata (app/GscData.php), mỗi ngày một lần.
        $today = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ? AND gsc_checked_at >= ?', [$siteId, gmdate('Y-m-d 00:00:00')]);
        $room  = max(0, (int) cfg('gsc_daily_limit', 1800) - $today);
        // A page is asked about again when Google's answer is older than the latest scan (so a rescan verifies
        // the index status too) or a week old; pages someone asked Google to index are re-checked daily.
        $scan  = (string) val("SELECT started_at FROM scans WHERE site_id = ? AND status = 'done' ORDER BY id DESC LIMIT 1", [$siteId]);
        $stale = max(gmdate('Y-m-d H:i:s', time() - 7 * 86400), $scan);
        $batch = rows(
            "SELECT id, url FROM urls WHERE site_id = ? AND indexable = 1 AND (gsc_checked_at IS NULL OR gsc_checked_at < ? OR (idx_requested_at IS NOT NULL AND gsc_verdict <> 'PASS' AND gsc_checked_at < ?))
             ORDER BY (idx_requested_at IS NOT NULL AND gsc_verdict <> 'PASS') DESC, (gsc_checked_at IS NOT NULL), gsc_checked_at, id LIMIT " . min(8, $room),
            [$siteId, $stale, gmdate('Y-m-d H:i:s', time() - 86400)]
        );
        if (!$batch) {
            Scans::refresh($siteId);
            return ['done', $room === 0 ? 'Hết hạn mức kiểm tra hôm nay' : 'Đã kiểm tra index xong'];
        }
        // One answer takes one to several seconds. A round stops after about five seconds so the request
        // that runs it returns promptly; the rest is asked in the next round.
        $start = microtime(true);
        foreach ($batch as $u) {
            $r = Gsc::inspect($acc, $site['gsc_property'], $u['url']);
            if ($r === null) {
                return ['done', 'Google từ chối yêu cầu (hạn mức hoặc quyền truy cập)'];
            }
            Gsc::saveInspection((int) $u['id'], $r);
            if (microtime(true) - $start > 5) {
                break;
            }
        }
        return ['again', 'Đang kiểm tra index'];
    }
}
