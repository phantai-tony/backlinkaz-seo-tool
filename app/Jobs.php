<?php
/**
 * Background work. Each job does a small batch and puts itself back in the queue until the site is done,
 * so one cron run never takes long and many sites share the time fairly.
 *   sitemap → crawl → (gsc) ; keywords from Search Console come with the gsc job.
 */
declare(strict_types=1);

const IMG_HEAVY_BYTES = 200_000;
const IMG_LEGACY_BYTES = 50_000; // v0.23.0: ảnh từ 50 KB trở lên đáng đổi sang WebP/AVIF
const RECRAWL_MAX      = 200;    // v0.25.0: số URL tối đa của một lượt quét lại theo danh sách

final class Jobs
{
    /** Thời điểm lượt chạy hiện tại phải dừng (để việc dài như dựng trang bằng Chrome tự chia lượt cho vừa). */
    public static float $deadline = 0.0;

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
        self::$deadline = $end;
        // v0.26.0: dựng trang bằng Chrome là việc của cron dòng lệnh. Yêu cầu web không đụng tới việc này, trừ khi cron dòng lệnh
        // đã ngừng hơn 10 phút: lúc đó nhận việc chỉ để bỏ phần dựng trang, cho lượt quét kết thúc được.
        $noRender = PHP_SAPI !== 'cli' && (int) setting('cron_cli_at') > time() - 600 ? " AND type <> 'render'" : '';
        // A job left "running" by a crashed request is picked up again after ten minutes.
        q("UPDATE jobs SET status = 'queued' WHERE status = 'running' AND run_after < ?", [gmdate('Y-m-d H:i:s', time() - 600)]);
        while (microtime(true) < $end) {
            // The scan goes first: it is what someone is watching. Questions to Google wait their turn,
            // otherwise a long round of them (seconds per page) would hold the scan back.
            $job = $onlySite
                ? row("SELECT * FROM jobs WHERE status = 'queued' AND run_after <= ? AND site_id = ?$noRender ORDER BY (type IN ('gsc','gscdata')), id LIMIT 1", [now(), $onlySite])
                : row("SELECT * FROM jobs WHERE status = 'queued' AND run_after <= ?$noRender ORDER BY (type IN ('gsc','gscdata')), run_after, id LIMIT 1", [now()]);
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

    /** Thêm URL vào danh sách quét (hoặc trả id nếu đã có). $site: áp dụng phạm vi quét của website (v0.25.0). */
    private static function addUrl(int $siteId, string $url, bool $inSitemap, int $depth, ?array $site = null): ?int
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
        if ($site !== null && !Scope::allowed($site, $url)) {
            return null;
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
        self::dropUrls($siteId, $ids);
    }

    /** Xóa hẳn các URL khỏi website, cùng dữ liệu gắn với chúng. */
    private static function dropUrls(int $siteId, array $ids): void
    {
        foreach (array_chunk($ids, 200) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            foreach (['url_hreflang', 'url_changes', 'psi', 'marks', 'cx_hits', 'renders'] as $t) {
                q("DELETE FROM $t WHERE site_id = ? AND url_id IN ($in)", [$siteId]);
            }
            q("DELETE FROM urls WHERE site_id = ? AND id IN ($in)", [$siteId]);
        }
    }

    /** v0.25.0: bỏ các URL đã lưu nhưng nay nằm ngoài phạm vi quét (lọc đường dẫn, độ sâu) của website. */
    private static function dropOutOfScope(array $site): void
    {
        if (!Scope::active($site)) {
            return;
        }
        $max = Scope::maxDepth($site);
        $ids = [];
        foreach (rows('SELECT id, url, depth FROM urls WHERE site_id = ?', [$site['id']]) as $r) {
            if (!Scope::allowed($site, (string) $r['url']) || ($max !== null && (int) $r['depth'] > $max)) {
                $ids[] = (int) $r['id'];
            }
        }
        self::dropUrls((int) $site['id'], $ids);
    }

    /**
     * v0.25.0: quét lại một nhóm URL của website (không đọc lại sitemap, không đi theo link mới).
     * $ids: id các URL đã có; $urls: địa chỉ dán vào (cùng tên miền, trong phạm vi quét; URL mới được thêm nếu còn chỗ).
     * Trả [số URL sẽ quét, thông báo lỗi hoặc ''].
     */
    public static function recrawl(array $site, array $ids, array $urls = []): array
    {
        $siteId = (int) $site['id'];
        if (val("SELECT id FROM jobs WHERE site_id = ? AND type IN ('sitemap','crawl','render','extlinks') AND status IN ('queued','running')", [$siteId])) {
            return [0, 'Website đang được quét. Chờ lượt quét này xong rồi thử lại.'];
        }
        if (!Scans::latest($siteId)) {
            return [0, 'Website chưa có lần quét toàn bộ nào. Hãy bấm Quét lại toàn bộ trước.'];
        }
        $pick = [];
        $ids  = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids) {
            foreach (rows('SELECT id FROM urls WHERE site_id = ? AND id IN (' . implode(',', array_slice($ids, 0, RECRAWL_MAX)) . ')', [$siteId]) as $r) {
                $pick[(int) $r['id']] = true;
            }
        }
        $host  = Http::host((string) $site['home_url']);
        $total = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ?', [$siteId]);
        $skip  = 0;
        foreach (array_slice($urls, 0, RECRAWL_MAX) as $raw) {
            $u = Http::stripTracking(Http::clean(preg_match('#^https?://#i', trim($raw)) ? trim($raw) : Http::absolute(trim($raw), (string) $site['home_url'])));
            if ($u === '' || Http::host($u) !== $host) {
                $skip++;
                continue;
            }
            $id = val('SELECT id FROM urls WHERE site_id = ? AND url_hash = ?', [$siteId, sha1($u)]);
            if (!$id && $total < (int) $site['max_urls']) {
                $id = self::addUrl($siteId, $u, false, 1, $site);
                $total += $id ? 1 : 0;
            }
            $id ? $pick[(int) $id] = true : $skip++;
        }
        $pick = array_slice(array_keys($pick), 0, RECRAWL_MAX);
        if (!$pick) {
            return [0, $skip ? 'Không có URL nào hợp lệ: URL phải thuộc tên miền của website và nằm trong phạm vi quét.' : 'Chưa chọn URL nào.'];
        }
        Scans::start($siteId, count($pick));
        q('UPDATE urls SET crawled_at = NULL WHERE site_id = ? AND id IN (' . implode(',', $pick) . ')', [$siteId]);
        self::enqueue($siteId, 'crawl');
        return [count($pick), $skip ? 'Bỏ qua ' . $skip . ' dòng không thuộc website hoặc ngoài phạm vi quét.' : ''];
    }

    /** Step 1: read robots.txt and the sitemaps, and start a fresh crawl. */
    private static function jobSitemap(array $site): array
    {
        $siteId = (int) $site['id'];
        $robots = Crawler::robots($site['home_url']);
        $roots  = [];
        $audit  = [];
        $found  = Crawler::sitemapUrls($site['home_url'], $robots, (int) $site['max_urls'], $roots, $audit);
        Scans::baseline($siteId);
        Scans::start($siteId);
        // v0.26.0: giữ lại những gì đọc được ở robots.txt và từng tệp sitemap, để báo lỗi của chính các tệp này ở cuối lần quét
        $files  = ['at' => now(), 'robots' => ['status' => (int) $robots['status'], 'found' => (bool) $robots['found'], 'bytes' => (int) $robots['bytes'], 'group' => (string) $robots['group'], 'notes' => $robots['notes'],
            'sitemaps' => array_slice($robots['sitemaps'], 0, 10), 'rules' => count($robots['allow']) + count($robots['disallow']), 'block_all' => $robots['found'] && Crawler::blocked($robots, (string) $site['home_url'])], 'sitemap' => $audit];
        q('UPDATE sites SET sitemaps = ?, crawl_files = ? WHERE id = ?', [json_encode(array_slice($roots, 0, 10)), json_encode($files, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), $siteId]);
        q('DELETE FROM meta WHERE k = ?', ['resrobots:' . $siteId]); // robots.txt của tên miền con (kiểm tra tệp bị chặn): đọc lại mỗi lần quét
        q('DELETE FROM issues WHERE site_id = ?', [$siteId]);
        q('DELETE FROM url_links WHERE site_id = ?', [$siteId]);
        q('DELETE FROM img_sizes WHERE site_id = ?', [$siteId]); // đo lại dung lượng ảnh mỗi lần quét
        q('DELETE FROM res_checks WHERE site_id = ?', [$siteId]); // kiểm tra lại CSS, JavaScript mỗi lần quét
        el_reset($siteId); // kiểm tra lại link ra ngoài mỗi lần quét
        self::dropTrackingUrls($siteId);
        self::dropOutOfScope($site);
        q('UPDATE urls SET in_sitemap = 0, inlinks = 0, crawled_at = NULL WHERE site_id = ?', [$siteId]);
        self::addUrl($siteId, $site['home_url'], false, 0);
        foreach ($found as $u) {
            self::addUrl($siteId, $u, true, 1, $site);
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
        // v0.25.0: lượt quét lại một nhóm URL (Jobs::recrawl) không thêm URL mới và tính lại số đếm ở cuối
        $since   = Scans::partialSince($siteId);
        $partial = $since !== null;
        if (!$batch) {
            // v0.26.0: còn trang chờ dựng bằng Chrome thì việc render làm trước; xong, nó gọi lại việc crawl để đọc các URL mới
            // tìm thấy qua link do JavaScript tạo (nếu có) rồi mới chốt lần quét.
            if (Render::pending($site) > 0) {
                self::enqueue($siteId, 'render');
                q("UPDATE jobs SET note = ? WHERE site_id = ? AND type = 'render' AND status = 'queued' AND note = ''", ['chờ dựng trang bằng Chrome', $siteId]);
                return ['done', 'Thu thập xong, đang dựng trang bằng Chrome'];
            }
            if ($partial) {
                q('UPDATE urls SET inlinks = (SELECT COUNT(*) FROM url_links l WHERE l.site_id = urls.site_id AND l.to_id = urls.id) WHERE site_id = ?', [$siteId]);
                q('UPDATE ext_links SET pages = (SELECT COUNT(*) FROM ext_refs r WHERE r.ext_id = ext_links.id) WHERE site_id = ?', [$siteId]);
            }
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
        $rules   = cx_rules($siteId);
        $maxDeep = Scope::maxDepth($site);
        foreach ($batch as $u) {
            $p                    = Crawler::page($u['url'], $robots, $rules);
            [$indexable, $reason] = Checks::indexability($p, $u['url']);
            // Trang đọc được: ghi lại title / H1 / mô tả / nội dung đổi so với lần quét trước (để so traffic trước và sau khi sửa)
            $hash = $p['http_status'] === 200 && $p['text'] !== '' ? gd_track_changes($siteId, $u, $p) : ($u['content_hash'] ?? null);
            q(
                'UPDATE urls SET http_status=?, final_url=?, content_type=?, indexable=?, index_reason=?, title=?, description=?, h1=?, h1_count=?, canonical=?, robots_meta=?, lang=?, hreflang_count=?, words=?, images=?, images_no_alt=?, links_internal=?, links_external=?, schema_types=?, bytes=?, ms=?, crawled_at=?, body_fold=?, content_hash=?, body_hash=?, simhash=?, paged=? WHERE id=?',
                [$p['http_status'], short($p['final_url'], 690), substr($p['content_type'], 0, 80), $indexable ? 1 : 0, $reason, $p['title'], $p['description'], $p['h1'], $p['h1_count'], short($p['canonical'], 690), substr($p['robots_meta'], 0, 190), substr($p['lang'], 0, 20), $p['hreflang_count'], $p['words'], $p['images'], $p['images_no_alt'], $p['links_internal'], $p['links_external'], $p['schema_types'], $p['bytes'], $p['ms'], now(), $p['text'] !== '' ? $p['text'] : null, $hash, $p['body_hash'], $p['simhash'], ($p['paged'] ?? 0) ?: null, $u['id']]
            );
            $linkIds = [];
            q('DELETE FROM issues WHERE url_id = ?', [$u['id']]);
            [$p['img_heavy'], $p['img_legacy'], $p['img_broken']] = $indexable && $p['img_urls'] ? self::heavyImages($siteId, $p['img_urls'], $since) : [[], [], []];
            $p['res_broken'] = $indexable && $p['res_urls'] ? self::brokenResources($siteId, $p['res_urls'], $since) : [];
            $p['res_blocked'] = $indexable && $p['res_urls'] ? self::blockedResources($site, $robots, $p['res_urls']) : [];
            if ($p['http_status'] === 200) {
                cx_save($siteId, (int) $u['id'], $p['cx']);
            } else {
                q('DELETE FROM cx_hits WHERE url_id = ?', [$u['id']]);
            }
            foreach (Checks::pageIssues($p, $u['url'], (bool) $u['in_sitemap'], $indexable, $reason, Checks::same($u['url'], (string) $site['home_url'])) as $code => $found) {
                [$detail, $sev] = is_array($found) ? $found : [$found, $catalog[$code][0]];
                q('INSERT INTO issues (site_id, url_id, code, severity, detail) VALUES (?,?,?,?,?)', [$siteId, $u['id'], $code, $sev, short($detail, 250)]);
            }
            foreach ($p['links'] as $link) {
                if (Checks::same($link, $u['url'])) {
                    continue;
                }
                $id = val('SELECT id FROM urls WHERE site_id = ? AND url_hash = ?', [$siteId, sha1(Http::clean($link))]);
                if (!$id && !$partial && $total < (int) $site['max_urls'] && ($maxDeep === null || (int) $u['depth'] + 1 <= $maxDeep)) {
                    $id = self::addUrl($siteId, $link, false, (int) $u['depth'] + 1, $site);
                    $total += $id ? 1 : 0;
                }
                if ($id) {
                    if (!$partial) {
                        q('UPDATE urls SET inlinks = inlinks + 1 WHERE id = ?', [$id]);
                    }
                    $linkIds[] = (int) $id;
                }
            }
            gd_save_links($siteId, (int) $u['id'], $linkIds);
            q('DELETE FROM url_hreflang WHERE site_id = ? AND url_id = ?', [$siteId, $u['id']]);
            foreach ($p['hreflangs'] as [$lang, $href]) {
                q('INSERT INTO url_hreflang (site_id, url_id, lang, href_hash) VALUES (?,?,?,?)', [$siteId, $u['id'], $lang, sha1(Http::clean($href))]);
            }
            if (($p['ext'] || $partial) && cfg('ext_check', true)) {
                el_save($siteId, (int) $u['id'], $p['ext']);
            }
            usleep((int) cfg('crawl_delay_ms', 250) * 1000);
        }
        $left = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ? AND crawled_at IS NULL', [$siteId]);
        return ['again', 'Còn ' . $left . ' URL'];
    }

    /**
     * v0.26.0: dựng trang bằng Chrome rồi so với HTML gốc (app/Render.php). Mỗi lượt tối đa khoảng 25 giây, một trình duyệt, một tab.
     * Xong thì gọi lại việc crawl: nó đọc các URL mới tìm thấy qua link JavaScript (nếu có) rồi chốt lần quét.
     */
    private static function jobRender(array $site): array
    {
        $siteId = (int) $site['id'];
        if (!Chrome::canSpawn()) {
            // Chỉ tới đây khi cron dòng lệnh đã ngừng (xem Jobs::run): bỏ phần dựng trang để lượt quét kết thúc được
            $why = 'Bỏ qua dựng trang: cron dòng lệnh của công cụ không chạy trong 10 phút qua.';
            Render::skipScan($siteId, $why);
            self::enqueue($siteId, 'crawl');
            return ['done', $why];
        }
        try {
            $r = Render::batch($site, max(8.0, min(25.0, self::$deadline - microtime(true))));
        } catch (Throwable $e) {
            // Lỗi bất ngờ khi dựng trang không được làm treo lượt quét: bỏ phần dựng trang, ghi lý do
            $why = 'Bỏ qua dựng trang: ' . short($e->getMessage(), 160);
            Render::skipScan($siteId, $why);
            $r = ['left' => 0, 'note' => $why, 'wait' => 0];
        }
        if ($r['left'] > 0) {
            return ['again', $r['note'] !== '' ? $r['note'] : 'Đang dựng trang bằng Chrome, còn ' . $r['left'] . ' trang', (int) $r['wait']];
        }
        self::enqueue($siteId, 'crawl');
        return ['done', $r['note'] !== '' ? $r['note'] : 'Đã dựng trang bằng Chrome'];
    }

    /**
     * v0.26.0: link nội bộ chỉ có sau khi dựng trang. Thêm vào sơ đồ link của trang $u; khi quét toàn bộ, URL chưa có được đưa vào
     * danh sách quét (trong giới hạn URL, độ sâu và phạm vi quét của website).
     */
    public static function linksFound(array $site, array $u, array $links, bool $partial, int &$total): void
    {
        $siteId  = (int) $site['id'];
        $have    = array_flip(array_map('intval', array_column(rows('SELECT to_id FROM url_links WHERE site_id = ? AND from_id = ?', [$siteId, $u['id']]), 'to_id')));
        $maxDeep = Scope::maxDepth($site);
        foreach ($links as $link) {
            $id = val('SELECT id FROM urls WHERE site_id = ? AND url_hash = ?', [$siteId, sha1(Http::clean($link))]);
            if (!$id && !$partial && $total < (int) $site['max_urls'] && ($maxDeep === null || (int) $u['depth'] + 1 <= $maxDeep)) {
                $id     = self::addUrl($siteId, $link, false, (int) $u['depth'] + 1, $site);
                $total += $id ? 1 : 0;
            }
            if ($id && (int) $id !== (int) $u['id'] && !isset($have[(int) $id])) {
                $have[(int) $id] = true;
                q('INSERT INTO url_links (site_id, from_id, to_id) VALUES (?,?,?)', [$siteId, $u['id'], $id]);
                if (!$partial) {
                    q('UPDATE urls SET inlinks = inlinks + 1 WHERE id = ?', [$id]);
                }
            }
        }
    }

    /**
     * v0.26.0: tệp CSS / JavaScript của trang bị robots.txt chặn với Googlebot. Tệp cùng tên miền dùng robots.txt đã đọc;
     * tệp ở tên miền con (cdn.…, static.…) thì đọc robots.txt của tên miền con đó, tối đa 5 tên miền con mỗi lần quét.
     */
    private static function blockedResources(array $site, array $robots, array $urls): array
    {
        $siteHost = Http::host((string) $site['home_url']);
        $key      = 'resrobots:' . (int) $site['id'];
        $cache    = null;
        $out      = [];
        foreach ($urls as $u) {
            $host = strtolower((string) parse_url($u, PHP_URL_HOST));
            $bare = (string) preg_replace('/^www\./', '', $host);
            if ($bare === $siteHost) {
                $rules = $robots;
            } elseif ($siteHost !== '' && str_ends_with($bare, '.' . $siteHost)) {
                $cache ??= (array) json_decode((string) val('SELECT v FROM meta WHERE k = ?', [$key]), true);
                if (!isset($cache[$host])) {
                    if (count($cache) >= 5) {
                        continue;
                    }
                    $r            = Crawler::robots((parse_url($u, PHP_URL_SCHEME) ?: 'https') . '://' . $host . (parse_url($u, PHP_URL_PORT) ? ':' . parse_url($u, PHP_URL_PORT) : ''));
                    $cache[$host] = ['allow' => $r['allow'], 'disallow' => $r['disallow']];
                    q('DELETE FROM meta WHERE k = ?', [$key]);
                    q('INSERT INTO meta (k, v) VALUES (?, ?)', [$key, json_encode($cache, JSON_UNESCAPED_SLASHES)]);
                }
                $rules = $cache[$host];
            } else {
                continue; // tệp của bên thứ ba: không xét
            }
            if (Crawler::blocked($rules, $u)) {
                $out[] = short((string) (parse_url($u, PHP_URL_PATH) ?: $u), 70);
            }
        }
        return array_values(array_unique($out));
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
        if (val("SELECT id FROM jobs WHERE site_id = ? AND type IN ('sitemap','crawl','render','extlinks') AND status IN ('queued','running')", [$siteId])) {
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
    private static function heavyImages(int $siteId, array $imgs, ?string $since = null): array
    {
        $heavy  = [];
        $legacy = [];
        $broken = [];
        $new    = 0;
        $budget = (int) cfg('img_check_max', 600);
        $perPg  = $since !== null ? 30 : 12; // quét lại theo danh sách: đo lại mọi ảnh của trang
        foreach ($imgs as $img) {
            $hash  = sha1($img);
            $have  = row('SELECT bytes, ctype, status, at FROM img_sizes WHERE site_id = ? AND img_hash = ?', [$siteId, $hash]);
            $stale = $have && $since !== null && (string) ($have['at'] ?? '') < $since;
            if (!$have || $stale) {
                if ($new >= $perPg || (!$have && (int) val('SELECT COUNT(*) FROM img_sizes WHERE site_id = ?', [$siteId]) >= $budget)) {
                    continue; // hết lượt đo: không báo theo số đo cũ
                }
                $new++;
                $res    = Http::get($img, 1, 8, 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8');
                $len    = (int) ($res['headers']['content-length'][0] ?? 0);
                $bytes  = $res['status'] === 200 && $len > 0 ? $len : null;
                $ctype  = $res['status'] === 200 ? substr($res['content_type'], 0, 40) : '';
                $status = self::probeStatus($res, $img);
                if ($have) {
                    q('UPDATE img_sizes SET bytes = ?, ctype = ?, status = ?, at = ? WHERE site_id = ? AND img_hash = ?', [$bytes, $ctype, $status, now(), $siteId, $hash]);
                } else {
                    q('INSERT INTO img_sizes (site_id, img_hash, url, bytes, ctype, status, at) VALUES (?,?,?,?,?,?,?)', [$siteId, $hash, short($img, 690), $bytes, $ctype, $status, now()]);
                }
                $have = ['bytes' => $bytes, 'ctype' => $ctype, 'status' => $status];
            }
            $name  = basename((string) parse_url($img, PHP_URL_PATH)) ?: short($img, 60);
            $label = $name . ' (' . lc_n((int) round(((int) $have['bytes']) / 1024)) . ' KB)';
            if (self::isBroken($have['status'] === null ? null : (int) $have['status'])) {
                $broken[] = $name . ' (' . ((int) $have['status'] ?: 'tên máy chủ không còn') . ')';
                continue;
            }
            if ($have['bytes'] !== null && (int) $have['bytes'] > IMG_HEAVY_BYTES) {
                $heavy[] = $label;
            }
            if ($have['bytes'] !== null && (int) $have['bytes'] >= IMG_LEGACY_BYTES && in_array((string) $have['ctype'], ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/bmp'], true)) {
                $legacy[] = $label;
            }
        }
        return [$heavy, $legacy, $broken];
    }

    /**
     * v0.25.0: tệp CSS và JavaScript của trang không tải được. Mỗi tệp hỏi một lần mỗi lần quét (các trang dùng chung
     * tệp của giao diện), tối đa res_check_max tệp; chỉ tải byte đầu rồi ngắt. Trả danh sách "tên tệp (mã)".
     */
    private static function brokenResources(int $siteId, array $urls, ?string $since = null): array
    {
        $broken = [];
        $budget = (int) cfg('res_check_max', 300);
        foreach ($urls as $u) {
            $hash  = sha1($u);
            $have  = row('SELECT status, at FROM res_checks WHERE site_id = ? AND res_hash = ?', [$siteId, $hash]);
            $stale = $have && $since !== null && (string) ($have['at'] ?? '') < $since;
            if (!$have || $stale) {
                if (!$have && (int) val('SELECT COUNT(*) FROM res_checks WHERE site_id = ?', [$siteId]) >= $budget) {
                    continue;
                }
                $status = self::probeStatus(Http::get($u, 1, 8, '*/*'), $u);
                if ($have) {
                    q('UPDATE res_checks SET status = ?, at = ? WHERE site_id = ? AND res_hash = ?', [$status, now(), $siteId, $hash]);
                } else {
                    q('INSERT INTO res_checks (site_id, res_hash, url, status, at) VALUES (?,?,?,?,?)', [$siteId, $hash, short($u, 690), $status, now()]);
                }
                $have = ['status' => $status];
            }
            if (self::isBroken($have['status'] === null ? null : (int) $have['status'])) {
                $broken[] = (basename((string) parse_url($u, PHP_URL_PATH)) ?: short($u, 60)) . ' (' . ((int) $have['status'] ?: 'tên máy chủ không còn') . ')';
            }
        }
        return $broken;
    }

    /** Mã để xét "hỏng": mã HTTP cuối cùng; 0 khi tên máy chủ không còn địa chỉ; null khi không rõ (hết giờ chờ, bị chặn). */
    private static function probeStatus(array $res, string $url): ?int
    {
        if ((int) $res['status'] > 0) {
            return (int) $res['status'];
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        return ($res['error'] ?? '') === 'fetch_error' && $host !== '' && !filter_var($host, FILTER_VALIDATE_IP) && !@gethostbynamel($host) ? 0 : null;
    }

    /** Chỉ coi là hỏng khi chắc chắn: 404, 410, hoặc tên máy chủ không còn. Lỗi 5xx, 403, hết giờ chờ không tính. */
    private static function isBroken(?int $status): bool
    {
        return $status === 0 || $status === 404 || $status === 410;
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
        if (val("SELECT id FROM jobs WHERE site_id = ? AND type IN ('sitemap','crawl','render','extlinks') AND status IN ('queued','running')", [$siteId])) {
            return ['again', 'Chờ quét xong', 30];
        }
        // Từ khóa và số liệu hiệu suất: việc gscdata (app/GscData.php), mỗi ngày một lần.
        $today = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ? AND gsc_checked_at >= ?', [$siteId, gmdate('Y-m-d 00:00:00')]);
        $room  = max(0, (int) cfg('gsc_daily_limit', 1800) - $today);
        // A page is asked about again when Google's answer is older than the latest scan (so a rescan verifies
        // the index status too) or a week old; pages someone asked Google to index are re-checked daily.
        // Lượt quét lại một nhóm URL (counts có "partial") không làm mọi trang phải hỏi lại Google.
        $scan  = (string) val("SELECT started_at FROM scans WHERE site_id = ? AND status = 'done' AND (counts IS NULL OR counts NOT LIKE ?) ORDER BY id DESC LIMIT 1", [$siteId, '%"partial"%']);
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
