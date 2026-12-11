<?php
/**
 * Reads a site the way a search engine does: robots.txt, sitemaps, then each page.
 * Nothing here needs access to the site's Search Console.
 */
declare(strict_types=1);

final class Crawler
{
    /**
     * robots.txt read the way Google reads it for Googlebot: only one group applies, the "googlebot" group
     * when there is one, otherwise the "*" group (groups are not merged). Consecutive user-agent lines share
     * the rules that follow them. Content past 500 KiB is ignored. A 4xx file means no restrictions.
     */
    public static function robots(string $homeUrl): array
    {
        $res   = Http::get(rtrim($homeUrl, '/') . '/robots.txt', 512_000, 10);
        // v0.26.0: 'notes' là các điểm bất thường của tệp (để báo ở mục robots.txt), 'group' là nhóm user-agent được áp dụng
        $rules = ['allow' => [], 'disallow' => [], 'sitemaps' => [], 'found' => $res['status'] === 200, 'status' => $res['status'], 'bytes' => strlen($res['body']), 'notes' => [], 'group' => ''];
        if ($res['status'] !== 200) {
            return $rules;
        }
        $body = substr($res['body'], 0, 512_000);
        $html = str_contains($res['content_type'], 'html') || (bool) preg_match('/^\s*(<!doctype|<html)/i', $body);
        if (strlen($res['body']) >= 512_000) {
            $rules['notes'][] = 'Tệp lớn hơn 500 KiB: Google bỏ qua phần vượt quá';
        }
        if ($html) {
            $rules['notes'][] = 'robots.txt trả về một trang HTML, không phải tệp văn bản';
        }
        $groups  = [];
        $current = null;
        $inRules = false;
        $odd     = ['orphan' => [], 'noindex' => [], 'unknown' => [], 'sitemap' => []];
        foreach (preg_split('/\R/', (string) preg_replace('/^\xEF\xBB\xBF/', '', $body)) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line === '') {
                continue;
            }
            if (!str_contains($line, ':')) {
                $odd['unknown'][] = $line;
                continue;
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'sitemap') {
                // Google yêu cầu địa chỉ sitemap đầy đủ; dòng ghi đường dẫn tương đối bị bỏ qua
                if (preg_match('#^https?://#i', $v)) {
                    $rules['sitemaps'][] = $v;
                } elseif ($v !== '') {
                    $odd['sitemap'][] = $v;
                }
            } elseif ($k === 'user-agent') {
                if ($current === null || $inRules) {
                    $groups[] = ['agents' => [], 'allow' => [], 'disallow' => []];
                    $current  = count($groups) - 1;
                    $inRules  = false;
                }
                $groups[$current]['agents'][] = strtolower($v);
            } elseif ($k === 'allow' || $k === 'disallow') {
                if ($current === null) {
                    $odd['orphan'][] = $line;
                    continue;
                }
                $inRules = true;
                if ($v !== '') {
                    $groups[$current][$k][] = $v;
                }
            } elseif ($k === 'noindex') {
                $odd['noindex'][] = $v;
            } elseif (!in_array($k, ['crawl-delay', 'host', 'clean-param', 'request-rate', 'visit-time'], true)) {
                $odd['unknown'][] = $line;
            }
        }
        if (!$html) {
            $some = fn(array $l): string => implode('; ', array_map(fn($x) => short((string) $x, 50), array_slice($l, 0, 2))) . (count($l) > 2 ? '…' : '');
            foreach (['orphan' => 'Quy tắc đứng trước dòng User-agent đầu tiên, Google bỏ qua', 'noindex' => 'Google không hỗ trợ chỉ thị Noindex trong robots.txt', 'unknown' => 'Dòng không nhận ra (có thể gõ sai)', 'sitemap' => 'Dòng Sitemap phải ghi địa chỉ đầy đủ'] as $kind => $label) {
                if ($odd[$kind]) {
                    $rules['notes'][] = $label . ': ' . $some($odd[$kind]);
                }
            }
        }
        $pick = fn(string $agent): array => array_values(array_filter($groups, fn($g) => in_array($agent, $g['agents'], true)));
        $rules['group'] = $pick('googlebot') ? 'googlebot' : ($pick('*') ? '*' : '');
        foreach ($pick('googlebot') ?: $pick('*') as $g) {
            $rules['allow']    = array_merge($rules['allow'], $g['allow']);
            $rules['disallow'] = array_merge($rules['disallow'], $g['disallow']);
        }
        return $rules;
    }

    /**
     * Khả năng tiếp cận đọc được từ HTML (không tính CSS, không chạy JavaScript):
     * chặn phóng to, ô nhập không có nhãn, nút không có tên, iframe không có tiêu đề, tabindex dương.
     */
    public static function a11y(DOMXPath $xp, string $viewport, callable $text): array
    {
        $out = ['zoom' => '', 'unlabeled' => [], 'btn_noname' => 0, 'iframe_notitle' => 0, 'tabindex_pos' => 0];
        if (preg_match('/user-scalable\s*=\s*(no|0)\b/i', $viewport) || (preg_match('/maximum-scale\s*=\s*([\d.]+)/i', $viewport, $m) && (float) $m[1] < 2)) {
            $out['zoom'] = $viewport;
        }
        $nonEmpty = fn(DOMElement $e, string $a): bool => trim($e->getAttribute($a)) !== '';
        $hidden   = fn(DOMElement $e): bool => $e->getAttribute('aria-hidden') === 'true' || $e->hasAttribute('hidden') || $e->getAttribute('tabindex') === '-1'
            || (bool) preg_match('/display\s*:\s*none|visibility\s*:\s*hidden/i', $e->getAttribute('style')) || (bool) preg_match('/(^|\s)(hidden|honeypot|screen-reader-text)(\s|$)/i', $e->getAttribute('class'));
        $forIds = [];
        foreach ($xp->query('//label[@for]') as $l) {
            $forIds[trim($l->getAttribute('for'))] = true;
        }
        foreach ($xp->query('//input|//select|//textarea') as $e) {
            $type = strtolower(trim($e->getAttribute('type'))) ?: 'text';
            if ($e->nodeName === 'input' && in_array($type, ['hidden', 'submit', 'button', 'reset', 'image'], true)) {
                continue;
            }
            if ($hidden($e) || $xp->query('ancestor::label', $e)->length || $nonEmpty($e, 'aria-label') || $nonEmpty($e, 'aria-labelledby') || $nonEmpty($e, 'title')
                || $nonEmpty($e, 'placeholder') || ($e->getAttribute('id') !== '' && isset($forIds[$e->getAttribute('id')]))) {
                continue;
            }
            $out['unlabeled'][] = ($e->nodeName === 'input' ? 'ô ' . $type : ($e->nodeName === 'select' ? 'ô chọn' : 'ô nhiều dòng')) . ($e->getAttribute('name') !== '' ? ' "' . mb_substr($e->getAttribute('name'), 0, 30) . '"' : '');
        }
        foreach ($xp->query('//button|//*[@role="button"]|//input[@type="image"]') as $e) {
            if ($hidden($e) || $nonEmpty($e, 'aria-label') || $nonEmpty($e, 'aria-labelledby') || $nonEmpty($e, 'title') || $text($e) !== ''
                || ($e->nodeName === 'input' && $nonEmpty($e, 'alt')) || $xp->query('.//img[normalize-space(@alt)!=""]|.//*[local-name()="title" and normalize-space(.)!=""]', $e)->length) {
                continue;
            }
            $out['btn_noname']++;
        }
        foreach ($xp->query('//iframe') as $e) {
            if (!$hidden($e) && !$nonEmpty($e, 'title') && !$nonEmpty($e, 'aria-label') && !in_array(trim($e->getAttribute('width')), ['0', '1'], true)) {
                $out['iframe_notitle']++;
            }
        }
        foreach ($xp->query('//*[@tabindex]') as $e) {
            if ((int) $e->getAttribute('tabindex') > 0) {
                $out['tabindex_pos']++;
            }
        }
        $out['unlabeled'] = array_slice(array_values(array_unique($out['unlabeled'])), 0, 20);
        return $out;
    }

    /** Longest matching rule wins, and Allow wins a tie: the rule Google documents. */
    public static function blocked(array $rules, string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH) . (parse_url($url, PHP_URL_QUERY) ? '?' . parse_url($url, PHP_URL_QUERY) : '');
        $best = ['len' => -1, 'allow' => true];
        foreach (['allow' => true, 'disallow' => false] as $kind => $isAllow) {
            foreach ($rules[$kind] as $rule) {
                $re = '#^' . str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule, '#')) . '#';
                if (preg_match($re, $path === '' ? '/' : $path)) {
                    $len = strlen($rule);
                    if ($len > $best['len'] || ($len === $best['len'] && $isAllow)) {
                        $best = ['len' => $len, 'allow' => $isAllow];
                    }
                }
            }
        }
        return !$best['allow'];
    }

    /**
     * Every page address in the site's sitemaps (index files are followed), up to $limit.
     * v0.26.0: $audit nhận kết quả kiểm tra từng tệp: ['declared' (robots.txt có khai sitemap), 'files' => [[url, src, status, kind, n, err, big]…],
     * 'foreign' + 'foreign_ex' (URL thuộc tên miền khác), 'lastmod' => [n, bad, bad_ex, future, same]].
     */
    public static function sitemapUrls(string $homeUrl, array $robots, int $limit, array &$roots = [], array &$audit = []): array
    {
        $home  = rtrim($homeUrl, '/');
        $queue = $robots['sitemaps'] ? array_map(fn($u) => [$u, 'robots'], $robots['sitemaps']) : [[$home . '/sitemap.xml', 'guess'], [$home . '/sitemap_index.xml', 'guess'], [$home . '/wp-sitemap.xml', 'guess']];
        $roots = [];
        $seen  = [];
        $urls  = [];
        $host  = Http::host($homeUrl);
        $audit = ['declared' => (bool) $robots['sitemaps'], 'files' => [], 'foreign' => 0, 'foreign_ex' => [], 'lastmod' => ['n' => 0, 'bad' => 0, 'bad_ex' => [], 'future' => 0, 'same' => '', 'same_n' => 0]];
        while ($queue && count($seen) < 60 && count($urls) < $limit) {
            [$sm, $src] = array_shift($queue);
            if (isset($seen[$sm])) {
                continue;
            }
            $seen[$sm] = true;
            $res       = Http::get($sm, 8_000_000, 20);
            $body      = $res['body'];
            if (str_starts_with($body, "\x1f\x8b") && function_exists('gzdecode')) {
                $body = (string) @gzdecode($body); // sitemap nén .xml.gz
            }
            $file = ['url' => $sm, 'src' => $src, 'status' => (int) $res['status'], 'kind' => '', 'n' => 0, 'err' => '', 'big' => ''];
            $locs = [];
            if ($res['status'] !== 200) {
                $file['err'] = $res['status'] ? 'HTTP ' . $res['status'] : 'không tải được';
            } elseif (preg_match_all('#<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]]+?)\s*(?:\]\]>)?\s*</loc>#i', $body, $m)) {
                $locs         = $m[1];
                $file['kind'] = stripos($body, '<sitemapindex') !== false ? 'index' : 'urlset';
            } elseif (stripos($body, '<urlset') !== false || stripos($body, '<sitemapindex') !== false) {
                $file['kind'] = 'urlset';
                $file['err']  = 'không có URL nào';
            } elseif (preg_match('/<(rss|feed)[\s>]/i', substr($body, 0, 2000))) {
                $file['kind'] = 'feed'; // RSS / Atom cũng là định dạng sitemap hợp lệ; công cụ không đọc URL từ đó
            } elseif (!str_contains($res['content_type'], 'html') && preg_match_all('#^\s*(https?://\S+)\s*$#mi', $body, $m) && count($m[1]) >= 0.9 * max(1, substr_count(trim($body), "\n") + 1)) {
                $locs         = $m[1];
                $file['kind'] = 'text';
            } else {
                $file['err'] = str_contains($res['content_type'], 'html') || preg_match('/^\s*(<!doctype|<html)/i', $body) ? 'trả về trang HTML, không phải sitemap' : 'không đọc được định dạng sitemap';
            }
            $file['n'] = count($locs);
            $len       = (int) ($res['headers']['content-length'][0] ?? 0);
            if ($file['kind'] !== 'index' && count($locs) > 50_000) {
                $file['big'] = lc_n(count($locs)) . ' URL (giới hạn 50.000)';
            } elseif (max($len, strlen($body)) > 52_428_800) {
                $file['big'] = 'lớn hơn 50 MB';
            }
            if (count($audit['files']) < 60) {
                $audit['files'][] = $file;
            }
            if (!$locs) {
                continue;
            }
            if ($src !== 'index') {
                $roots[] = $sm; // a top-level sitemap that exists: the one to submit to Google
            }
            if ($file['kind'] === 'urlset' && preg_match_all('#<lastmod>\s*([^<]*?)\s*</lastmod>#i', $body, $lm)) {
                // Cả tệp (từ 20 URL) cùng một lastmod có kèm giờ, hoặc cùng là hôm nay / hôm qua: sitemap ghi giờ tạo tệp chứ không phải giờ sửa bài
                $one = array_unique($lm[1]);
                if (count($lm[1]) >= 20 && count($one) === 1 && (str_contains((string) $one[0], 'T') || (strtotime((string) $one[0]) ?: 0) > time() - 2 * 86400)) {
                    $audit['lastmod']['same']    = short((string) $one[0], 30);
                    $audit['lastmod']['same_n'] += count($lm[1]);
                }
                foreach ($lm[1] as $v) {
                    $audit['lastmod']['n']++;
                    $ok = (bool) preg_match('/^\d{4}(-\d{2}(-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2}))?)?)?$/', $v);
                    $ts = $ok ? strtotime($v) : false;
                    if (!$ok || $ts === false) {
                        $audit['lastmod']['bad']++;
                        if (count($audit['lastmod']['bad_ex']) < 3) {
                            $audit['lastmod']['bad_ex'][] = short($v, 30);
                        }
                    } elseif ($ts > time() + 86400) {
                        $audit['lastmod']['future']++;
                    }
                }
            }
            foreach ($locs as $loc) {
                $loc = html_entity_decode(trim($loc), ENT_QUOTES | ENT_XML1, 'UTF-8');
                if ($file['kind'] === 'index') {
                    $queue[] = [$loc, 'index'];
                } elseif (Http::host($loc) !== $host) {
                    $audit['foreign']++;
                    if (count($audit['foreign_ex']) < 3) {
                        $audit['foreign_ex'][] = short($loc, 80);
                    }
                } elseif (!preg_match('/\.(jpe?g|png|gif|webp|svg|pdf|mp4|zip)(\?|$)/i', $loc)) {
                    $urls[Http::clean($loc)] = true;
                    if (count($urls) >= $limit) {
                        break;
                    }
                }
            }
        }
        return array_keys($urls);
    }

    /**
     * X-Robots-Tag rules that apply to Googlebot: lines without a crawler name, or naming googlebot.
     * "unavailable_after: date" and "max-snippet: n" also contain a colon but are rules, not crawler names.
     */
    public static function headerRobots(array $lines): string
    {
        $keep = [];
        foreach ($lines as $line) {
            $line = strtolower(trim($line));
            if (preg_match('/^([a-z0-9_-]+)\s*:\s*(.*)$/', $line, $m) && !in_array($m[1], ['unavailable_after', 'max-snippet', 'max-image-preview', 'max-video-preview'], true)) {
                if ($m[1] === 'googlebot') {
                    $keep[] = $m[2];
                }
                continue;
            }
            $keep[] = $line;
        }
        return implode(',', $keep);
    }

    /** Chữ link chung chung, không nói trang đích là gì (so sau khi bỏ dấu, chữ thường, bỏ ký hiệu). */
    public const GENERIC_ANCHORS = ['xem them', 'xem chi tiet', 'chi tiet', 'tai day', 'o day', 'bam vao day', 'bam day', 'click vao day', 'click day', 'nhan vao day',
        'nhan day', 'doc tiep', 'doc them', 'xem tiep', 'xem ngay', 'tim hieu them', 'tim hieu ngay', 'xem', 'link', 'day', 'click', 'here', 'click here',
        'read more', 'more', 'learn more', 'see more', 'continue reading', 'continue', 'details', 'more details', 'view more', 'view details', 'this', 'this page', 'go'];

    public static function genericAnchor(string $anchor): bool
    {
        $f = trim((string) preg_replace('/[^\p{L}\p{N} ]+/u', ' ', gd_fold($anchor)));
        $f = (string) preg_replace('/\s+/', ' ', $f);
        return in_array($f, self::GENERIC_ANCHORS, true);
    }

    /** Mã hreflang hợp lệ theo Google: ngôn ngữ ISO 639-1 (2 chữ), có thể thêm vùng ISO 3166-1 Alpha 2, hoặc chữ viết ISO 15924 (zh-Hant). */
    public static function hreflangOk(string $code): bool
    {
        $c = strtolower(trim($code));
        if (!preg_match('/^([a-z]{2})(?:-([a-z]{4}))?(?:-([a-z]{2}))?$/', $c, $m)) {
            return false;
        }
        return !in_array($m[3] ?? '', ['eu', 'un', 'uk'], true);
    }

    /**
     * Dấu vân tay simhash 64 bit (16 ký tự hex) của nội dung: hai trang gần giống nhau có dấu khác nhau ít bit.
     * Tính trên cụm 3 từ liên tiếp của chữ đã bỏ dấu.
     */
    public static function simhash(string $fold): string
    {
        $w = preg_split('/\s+/u', $fold, -1, PREG_SPLIT_NO_EMPTY);
        $v = array_fill(0, 64, 0);
        $n = count($w);
        for ($i = 0; $i + 2 < $n || ($i === 0 && $n > 0); $i++) {
            $h = md5($w[$i] . ' ' . ($w[$i + 1] ?? '') . ' ' . ($w[$i + 2] ?? ''), true);
            for ($b = 0; $b < 64; $b++) {
                $v[$b] += (ord($h[$b >> 3]) >> ($b & 7)) & 1 ? 1 : -1;
            }
            if ($n < 3) {
                break;
            }
        }
        $bytes = '';
        for ($k = 0; $k < 8; $k++) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                if ($v[$k * 8 + $j] > 0) {
                    $byte |= 1 << $j;
                }
            }
            $bytes .= chr($byte);
        }
        return bin2hex($bytes);
    }

    /** Số bit khác nhau giữa hai simhash (hex 16 ký tự). */
    public static function hamming(string $a, string $b): int
    {
        $x = (string) hex2bin($a) ^ (string) hex2bin($b);
        $c = 0;
        for ($i = 0; $i < 8; $i++) {
            $c += substr_count(decbin(ord($x[$i])), '1');
        }
        return $c;
    }

    /** Header bảo mật còn thiếu (chỉ xét trang https). */
    public static function securityMissing(array $headers, string $url): array
    {
        if (stripos($url, 'https://') !== 0) {
            return [];
        }
        $miss = [];
        if (empty($headers['strict-transport-security'])) {
            $miss[] = 'Strict-Transport-Security';
        }
        if (empty($headers['x-content-type-options'])) {
            $miss[] = 'X-Content-Type-Options';
        }
        if (empty($headers['x-frame-options']) && !str_contains(strtolower(implode(';', $headers['content-security-policy'] ?? [])), 'frame-ancestors')) {
            $miss[] = 'X-Frame-Options';
        }
        return $miss;
    }

    /** Kết quả rỗng của một trang (mọi trường mà các mục kiểm tra đọc). */
    public static function blank(array $robots, string $url): array
    {
        return [
            'http_status' => null, 'final_url' => '', 'content_type' => '', 'title' => '', 'description' => '', 'h1' => '', 'h1_count' => 0,
            'canonical' => '', 'robots_meta' => '', 'lang' => '', 'hreflang_count' => 0, 'words' => 0, 'images' => 0, 'images_no_alt' => 0,
            'links_internal' => 0, 'links_external' => 0, 'schema_types' => '', 'bytes' => 0, 'ms' => 0, 'links' => [], 'redirected' => false,
            'blocked' => self::blocked($robots, $url), 'hreflang_self' => false, 'hreflang_xdefault' => false, 'hreflang_relative' => 0, 'text' => '',
            // v0.17.0
            'redirect_hops' => 0, 'redirect_code' => 0, 'title_count' => 0, 'desc_count' => 0, 'canonical_count' => 0, 'canonicals' => [],
            'h2_count' => 0, 'heading_skip' => '', 'hreflang_bad' => [], 'nofollow_internal' => 0, 'anchor_generic' => [], 'anchor_empty' => [],
            'img_no_size' => 0, 'img_urls' => [], 'mixed' => [], 'insecure_forms' => 0, 'sec_missing' => [], 'body_hash' => null, 'ext' => [],
            // v0.19.0
            'hreflangs' => [], 'jsonld' => [], 'simhash' => null,
            // v0.23.0: viewport, thẻ chia sẻ mạng xã hội, class của body (soft 404), mã hreflang trỏ về chính trang
            'viewport' => null, 'og' => [], 'twitter_card' => '', 'body_class' => '', 'hreflang_self_code' => '',
            // v0.24.0: khả năng tiếp cận đọc được từ HTML (WCAG 2.2)
            'a11y' => ['zoom' => '', 'unlabeled' => [], 'btn_noname' => 0, 'iframe_notitle' => 0, 'tabindex_pos' => 0],
            // v0.25.0: tệp CSS / JavaScript của trang, kết quả các quy tắc Tìm & trích
            'res_urls' => [], 'cx' => [],
            // v0.26.0: số thứ tự trong chuỗi phân trang (0 = không phải trang phân trang)
            'paged' => 0,
        ];
    }

    /**
     * v0.26.0: số thứ tự của trang trong chuỗi phân trang (từ 2 trở lên), hoặc 0.
     * Nhận /page/N/, /trang/N/, /comment-page-N/, ?page=N, ?paged=N…; riêng dạng /bai-viet/N/ (bài chia nhiều trang) chỉ tin khi
     * thẻ rel="prev" trỏ về phần trước của chính bài đó, vì WordPress còn in rel="prev" tới BÀI liền trước (không phải phân trang).
     */
    public static function pagedNo(string $url, string $prev = ''): int
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $n    = 0;
        if (preg_match('#/(?:page|trang|pagina|seite)/(\d{1,5})/?$#i', $path, $m) || preg_match('#/comment-page-(\d{1,5})/?$#i', $path, $m)) {
            $n = (int) $m[1];
        } elseif (preg_match('/(?:^|&)(?:page|paged|pg|pagenum|pagina|trang|cpage)=(\d{1,5})(?:&|$)/i', (string) parse_url($url, PHP_URL_QUERY), $m)) {
            $n = (int) $m[1];
        } elseif ($prev !== '' && preg_match('#^(.*)/(\d{1,3})/?$#', $path, $m) && (int) $m[2] >= 2) {
            $pp = rtrim((string) parse_url($prev, PHP_URL_PATH), '/');
            if (Http::host($prev) === Http::host($url) && ($pp === $m[1] || $pp === $m[1] . '/' . ((int) $m[2] - 1))) {
                $n = (int) $m[2];
            }
        }
        return $n >= 2 ? $n : 0;
    }

    /** Địa chỉ trang đầu của chuỗi phân trang chứa $url (bỏ phần /page/N/, ?page=N hoặc /N/ ở cuối). */
    public static function pagedBase(string $url): string
    {
        $p = parse_url($url);
        if (!$p || empty($p['host'])) {
            return $url;
        }
        $path  = (string) ($p['path'] ?? '/');
        $query = (string) ($p['query'] ?? '');
        $new   = (string) preg_replace(['#/(?:page|trang|pagina|seite)/\d{1,5}/?$#i', '#/comment-page-\d{1,5}/?$#i'], '/', $path);
        if ($new === $path) {
            $keep = array_filter(explode('&', $query), fn($kv) => $kv !== '' && !preg_match('/^(?:page|paged|pg|pagenum|pagina|trang|cpage)=\d+$/i', $kv));
            if (count($keep) < count(array_filter(explode('&', $query), fn($kv) => $kv !== ''))) {
                $query = implode('&', $keep);
            } else {
                $new = (string) preg_replace('#/\d{1,3}/?$#', '/', $path);
            }
        }
        return ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . $new . ($query !== '' ? '?' . $query : '');
    }

    /** Fetch one page and pull out everything the checks need. */
    public static function page(string $url, array $robots, array $rules = []): array
    {
        $out = self::blank($robots, $url);
        if ($out['blocked']) {
            return $out;
        }
        $res                 = Http::get($url);
        $out['http_status']  = $res['status'];
        $out['final_url']    = $res['url'];
        $out['content_type'] = $res['content_type'];
        $out['bytes']        = strlen($res['body']);
        $out['ms']           = $res['ms'];
        $out['redirected']   = (bool) $res['chain'];
        $out['redirect_hops'] = count($res['chain']);
        $out['redirect_code'] = (int) ($res['chain'][0]['status'] ?? 0);
        $out['sec_missing']   = self::securityMissing($res['headers'], $res['url']);
        if ($res['status'] !== 200 || !str_contains($res['content_type'], 'html') || $res['body'] === '') {
            $out['robots_meta'] = self::headerRobots($res['headers']['x-robots-tag'] ?? []);
            return $out;
        }
        return self::parse($out, $res['body'], $res['url'], $res['headers'], $robots, $rules);
    }

    /**
     * Đọc một tài liệu HTML và điền vào $out (kết quả của blank()). Dùng cho cả HTML máy chủ trả về và trang đã dựng bằng Chrome (v0.26.0),
     * nên hai bản được đo bằng cùng một thước.
     */
    public static function parse(array $out, string $html, string $url, array $headers, array $robots, array $rules = []): array
    {
        $res     = ['url' => $url, 'headers' => $headers, 'body' => $html];
        $xRobots = self::headerRobots($headers['x-robots-tag'] ?? []);
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $res['body'], LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
        libxml_clear_errors();
        $xp   = new DOMXPath($doc);
        $text = fn(?DOMNode $n): string => $n ? trim(preg_replace('/\s+/u', ' ', $n->textContent)) : '';
        $attr = fn(string $query, string $name): string => ($n = $xp->query($query)->item(0)) instanceof DOMElement ? trim($n->getAttribute($name)) : '';

        $out['title']       = $text($xp->query('//head/title')->item(0));
        $out['title_count'] = $xp->query('//head/title')->length;
        $out['description'] = $attr('//meta[translate(@name,"DESCRIPTION","description")="description"]', 'content');
        $out['desc_count']  = $xp->query('//meta[translate(@name,"DESCRIPTION","description")="description"]')->length;
        $out['canonical']   = Http::absolute($attr('//link[translate(@rel,"CANONICAL","canonical")="canonical"]', 'href'), $res['url']);
        // Mọi canonical khai báo: thẻ <link> và header HTTP Link (để bắt khai báo mâu thuẫn)
        $cans = [];
        foreach ($xp->query('//link[translate(@rel,"CANONICAL","canonical")="canonical"]') as $l) {
            if (($c = Http::absolute(trim($l->getAttribute('href')), $res['url'])) !== '') {
                $cans[] = Http::clean($c);
            }
        }
        foreach ($res['headers']['link'] ?? [] as $line) {
            foreach (explode(',', $line) as $part) {
                if (preg_match('#<([^>]+)>\s*;.*rel\s*=\s*"?canonical"?#i', $part, $m) && ($c = Http::absolute(trim($m[1]), $res['url'])) !== '') {
                    $cans[] = Http::clean($c);
                    if ($out['canonical'] === '') {
                        $out['canonical'] = $c;
                    }
                }
            }
        }
        $out['canonical_count'] = count($cans);
        $out['canonicals']      = array_values(array_unique($cans));
        // Google combines the general robots tag, the googlebot tag and the header, keeping every restriction.
        $metas = [];
        foreach ($xp->query('//meta[@name]') as $m) {
            if (in_array(strtolower(trim($m->getAttribute('name'))), ['robots', 'googlebot'], true)) {
                $metas[] = strtolower(trim($m->getAttribute('content')));
            }
        }
        $out['robots_meta'] = trim(implode(',', array_filter([...$metas, $xRobots])), ',');
        $out['lang']        = $attr('//html', 'lang');
        $out['paged']       = self::pagedNo($res['url'], Http::absolute($attr('//link[translate(@rel,"PREV","prev")="prev"]', 'href'), $res['url']));
        $vp                 = $xp->query('//meta[translate(@name,"VIEWPORT","viewport")="viewport"]')->item(0);
        $out['viewport']    = $vp instanceof DOMElement ? trim($vp->getAttribute('content')) : null;
        // Open Graph (Facebook, Zalo, LinkedIn…) và thẻ X: lấy giá trị đầu tiên của mỗi thẻ; chấp nhận cả property= và name=
        foreach ($xp->query('//meta[@property or @name]') as $m) {
            $k = strtolower(trim($m->getAttribute('property') ?: $m->getAttribute('name')));
            if (in_array($k, ['og:title', 'og:description', 'og:image', 'og:url', 'og:type'], true) && !isset($out['og'][$k])) {
                $out['og'][$k] = trim($m->getAttribute('content'));
            } elseif ($k === 'twitter:card' && $out['twitter_card'] === '') {
                $out['twitter_card'] = trim($m->getAttribute('content'));
            }
        }
        $out['body_class']  = substr($attr('//body', 'class'), 0, 500);
        $out['a11y']        = self::a11y($xp, (string) $out['viewport'], $text);
        $h1s                = $xp->query('//h1');
        $out['h1_count']    = $h1s->length;
        $out['h1']          = $text($h1s->item(0));
        $out['h2_count']    = $xp->query('//h2')->length;
        // Thứ tự tiêu đề: nhảy cấp (vd. H2 rồi H4) là "không tuần tự"
        $prev = 0;
        foreach ($xp->query('//h1|//h2|//h3|//h4|//h5|//h6') as $hn) {
            $lv = (int) substr(strtolower($hn->nodeName), 1);
            if ($prev && $lv > $prev + 1 && $out['heading_skip'] === '') {
                $out['heading_skip'] = 'H' . $prev . ' → H' . $lv . ($text($hn) !== '' ? ': ' . mb_substr($text($hn), 0, 60) : '');
            }
            $prev = $lv;
        }

        foreach ($xp->query('//link[@hreflang]') as $l) {
            $out['hreflang_count']++;
            $code = strtolower($l->getAttribute('hreflang'));
            if ($code === 'x-default') {
                $out['hreflang_xdefault'] = true;
            }
            if (!preg_match('#^https?://#i', trim($l->getAttribute('href')))) {
                $out['hreflang_relative']++;
            }
            if (Http::clean(Http::absolute($l->getAttribute('href'), $res['url'])) === Http::clean($res['url'])) {
                $out['hreflang_self'] = true;
                if ($code !== 'x-default' && $out['hreflang_self_code'] === '') {
                    $out['hreflang_self_code'] = substr($code, 0, 20);
                }
            }
            if (count($out['hreflangs']) < 60 && ($hu = Http::absolute(trim($l->getAttribute('href')), $res['url'])) !== '') {
                $out['hreflangs'][] = [substr($code, 0, 20), $hu];
            }
            if ($code !== 'x-default' && !self::hreflangOk($code)) {
                $out['hreflang_bad'][] = $l->getAttribute('hreflang');
            }
        }
        $types = [];
        foreach ($xp->query('//script[@type="application/ld+json"]') as $s) {
            if (count($out['jsonld']) < 10) {
                $out['jsonld'][] = substr(trim($s->textContent), 0, 60000);
            }
            if (preg_match_all('/"@type"\s*:\s*"([A-Za-z]+)"/', $s->textContent, $m)) {
                $types = array_merge($types, $m[1]);
            }
        }
        foreach ($xp->query('//*[@itemtype]') as $n) {
            if (preg_match('#schema\.org/([A-Za-z]+)#', $n->getAttribute('itemtype'), $m)) {
                $types[] = $m[1];
            }
        }
        $out['schema_types'] = substr(implode(',', array_slice(array_values(array_unique($types)), 0, 12)), 0, 250);

        $https = stripos($res['url'], 'https://') === 0;
        foreach ($xp->query('//img') as $img) {
            $out['images']++;
            if (!$img->hasAttribute('alt')) {
                $out['images_no_alt']++;
            }
            $src = trim($img->getAttribute('src'));
            if ($src === '' || str_starts_with($src, 'data:')) {
                $src = trim((string) preg_replace('/\s.*$/s', '', $img->getAttribute('data-src') ?: $img->getAttribute('data-lazy-src')));
            }
            if ($src === '' || str_starts_with($src, 'data:')) {
                continue;
            }
            // Ảnh không khai báo width / height làm trang nhảy bố cục khi tải (CLS); ảnh SVG thường co giãn theo CSS nên bỏ qua
            if ((!$img->hasAttribute('width') || !$img->hasAttribute('height')) && !preg_match('/\.svg(\?|$)/i', $src)) {
                $out['img_no_size']++;
            }
            $abs = Http::absolute($src, $res['url']);
            if ($abs !== '' && count($out['img_urls']) < 30) {
                $out['img_urls'][$abs] = true;
            }
        }
        $out['img_urls'] = array_keys($out['img_urls']);
        // Tệp CSS và JavaScript trang tải (để kiểm tra tệp hỏng): tối đa 40 tệp mỗi trang
        foreach ($xp->query('//link[@href][contains(translate(@rel,"STYLESHEET","stylesheet"),"stylesheet")]|//script[@src]') as $n) {
            $ru = Http::absolute(trim($n->getAttribute($n->nodeName === 'link' ? 'href' : 'src')), $res['url']);
            if ($ru !== '' && count($out['res_urls']) < 40) {
                $out['res_urls'][$ru] = true;
            }
        }
        $out['res_urls'] = array_keys($out['res_urls']);
        if ($rules) {
            $out['cx'] = cx_eval($rules, $res['body'], $xp);
        }
        if ($https) {
            // Tài nguyên http:// trên trang https (mixed content): trình duyệt chặn hoặc cảnh báo
            foreach ($xp->query('//img[@src]|//script[@src]|//iframe[@src]|//source[@src]|//video[@src]|//audio[@src]|//embed[@src]|//link[@href][contains(translate(@rel,"STYLESHEET","stylesheet"),"stylesheet")]') as $n) {
                $u = trim($n->getAttribute($n->nodeName === 'link' ? 'href' : 'src'));
                if (stripos($u, 'http://') === 0 && count($out['mixed']) < 50) {
                    $out['mixed'][$u] = true;
                }
            }
            $out['mixed'] = array_keys($out['mixed']);
            foreach ($xp->query('//form[@action]') as $f) {
                if (stripos(trim($f->getAttribute('action')), 'http://') === 0) {
                    $out['insecure_forms']++;
                }
            }
        }
        $host = Http::host($res['url']);
        foreach ($xp->query('//a[@href]') as $a) {
            $abs = Http::absolute($a->getAttribute('href'), $res['url']);
            if ($abs === '') {
                continue;
            }
            if (Http::host($abs) === $host) {
                $out['links_internal']++;
                // Tham số theo dõi (utm_*, gclid…) không tạo ra trang mới: đi theo địa chỉ gốc để không quét trùng một trang
                $abs  = Http::stripTracking($abs);
                $file = (bool) preg_match('/\.(jpe?g|png|gif|webp|svg|pdf|zip|mp4|css|js)(\?|$)/i', $abs);
                // Đường dẫn nội bộ của Cloudflare (che email, kiểm tra bot…) không phải trang của website
                $cdn  = str_starts_with((string) parse_url($abs, PHP_URL_PATH), '/cdn-cgi/');
                if (stripos($a->getAttribute('rel'), 'nofollow') !== false) {
                    // nofollow tới đường dẫn robots.txt đã chặn (link affiliate /go/…) là cố ý: Google không thu thập nó, không mất gì
                    if (!self::blocked($robots, $abs)) {
                        $out['nofollow_internal']++;
                    }
                } elseif (!$file && !$cdn) {
                    $out['links'][$abs] = true;
                }
                if (!$file && Http::clean($abs) !== Http::clean($res['url'])) {
                    // Chữ của link: Google dùng chữ trong thẻ a, link ảnh thì dùng alt, trống hết thì dùng title
                    $anchor = $text($a);
                    if ($anchor === '') {
                        foreach ($a->getElementsByTagName('img') as $im) {
                            $anchor = trim($im->getAttribute('alt'));
                            if ($anchor !== '') {
                                break;
                            }
                        }
                    }
                    $anchor = $anchor !== '' ? $anchor : trim($a->getAttribute('title')) . trim($a->getAttribute('aria-label'));
                    $path   = (string) (parse_url($abs, PHP_URL_PATH) ?: '/');
                    if ($anchor === '') {
                        $out['anchor_empty'][$path] = true;
                    } elseif (self::genericAnchor($anchor)) {
                        $out['anchor_generic'][mb_substr($anchor, 0, 40) . ' → ' . $path] = true;
                    }
                }
            } else {
                $out['links_external']++;
                if (count($out['ext']) < 100 && !isset($out['ext'][$abs])) {
                    $anchor = $text($a);
                    if ($anchor === '' && ($im = $a->getElementsByTagName('img')->item(0)) instanceof DOMElement) {
                        $anchor = trim($im->getAttribute('alt')) ?: '[ảnh]';
                    }
                    $out['ext'][$abs] = [mb_substr($anchor, 0, 180), strtolower(trim($a->getAttribute('rel')))];
                }
            }
        }
        $out['links']          = array_keys($out['links']);
        $out['anchor_empty']   = array_keys($out['anchor_empty']);
        $out['anchor_generic'] = array_keys($out['anchor_generic']);

        // Words of the main content: the page without navigation, scripts and the footer.
        foreach (['//script', '//style', '//noscript', '//nav', '//header', '//footer', '//svg', '//form', '//aside'] as $junk) {
            foreach (iterator_to_array($xp->query($junk)) as $n) {
                $n->parentNode?->removeChild($n);
            }
        }
        $main         = $xp->query('//main')->item(0) ?? $xp->query('//article')->item(0) ?? $xp->query('//body')->item(0);
        $body         = $main ? $text($main) : '';
        $out['words'] = $body !== '' ? count(preg_split('/\s+/u', $body, -1, PREG_SPLIT_NO_EMPTY)) : 0;
        // Nội dung chính đã bỏ dấu, chữ thường: để đối chiếu từ khóa Search Console và gợi ý link nội bộ
        $fold         = gd_fold($body);
        $out['text']  = mb_substr($fold, 0, GSC_TEXT_CHARS);
        // Dấu vân tay của toàn bộ nội dung chính (giữ cả chữ số) để bắt trang trùng hoàn toàn
        $out['body_hash'] = $fold !== '' ? sha1($fold) : null;
        $out['simhash']   = $out['words'] >= 100 ? self::simhash($fold) : null;
        return $out;
    }
}
