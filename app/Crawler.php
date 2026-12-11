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
        $rules = ['allow' => [], 'disallow' => [], 'sitemaps' => [], 'found' => $res['status'] === 200, 'status' => $res['status']];
        if ($res['status'] !== 200) {
            return $rules;
        }
        $groups  = [];
        $current = null;
        $inRules = false;
        foreach (preg_split('/\R/', substr($res['body'], 0, 512_000)) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'sitemap') {
                $rules['sitemaps'][] = $v;
            } elseif ($k === 'user-agent') {
                if ($current === null || $inRules) {
                    $groups[] = ['agents' => [], 'allow' => [], 'disallow' => []];
                    $current  = count($groups) - 1;
                    $inRules  = false;
                }
                $groups[$current]['agents'][] = strtolower($v);
            } elseif (($k === 'allow' || $k === 'disallow') && $current !== null) {
                $inRules = true;
                if ($v !== '') {
                    $groups[$current][$k][] = $v;
                }
            }
        }
        $pick = fn(string $agent): array => array_values(array_filter($groups, fn($g) => in_array($agent, $g['agents'], true)));
        foreach ($pick('googlebot') ?: $pick('*') as $g) {
            $rules['allow']    = array_merge($rules['allow'], $g['allow']);
            $rules['disallow'] = array_merge($rules['disallow'], $g['disallow']);
        }
        return $rules;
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

    /** Every page address in the site's sitemaps (index files are followed), up to $limit. */
    public static function sitemapUrls(string $homeUrl, array $robots, int $limit, array &$roots = []): array
    {
        $queue = $robots['sitemaps'] ?: [rtrim($homeUrl, '/') . '/sitemap.xml', rtrim($homeUrl, '/') . '/sitemap_index.xml', rtrim($homeUrl, '/') . '/wp-sitemap.xml'];
        $start = $queue;
        $roots = [];
        $seen  = [];
        $urls  = [];
        $host  = Http::host($homeUrl);
        while ($queue && count($seen) < 60 && count($urls) < $limit) {
            $sm = array_shift($queue);
            if (isset($seen[$sm])) {
                continue;
            }
            $seen[$sm] = true;
            $res       = Http::get($sm, 8_000_000, 20);
            if ($res['status'] !== 200 || !preg_match_all('#<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]]+?)\s*(?:\]\]>)?\s*</loc>#i', $res['body'], $m)) {
                continue;
            }
            if (in_array($sm, $start, true)) {
                $roots[] = $sm; // a top-level sitemap that exists: the one to submit to Google
            }
            $isIndex = stripos($res['body'], '<sitemapindex') !== false;
            foreach ($m[1] as $loc) {
                $loc = html_entity_decode(trim($loc), ENT_QUOTES | ENT_XML1, 'UTF-8');
                if ($isIndex) {
                    $queue[] = $loc;
                } elseif (Http::host($loc) === $host && !preg_match('/\.(jpe?g|png|gif|webp|svg|pdf|mp4|zip)(\?|$)/i', $loc)) {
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

    /** Fetch one page and pull out everything the checks need. */
    public static function page(string $url, array $robots): array
    {
        $out = [
            'http_status' => null, 'final_url' => '', 'content_type' => '', 'title' => '', 'description' => '', 'h1' => '', 'h1_count' => 0,
            'canonical' => '', 'robots_meta' => '', 'lang' => '', 'hreflang_count' => 0, 'words' => 0, 'images' => 0, 'images_no_alt' => 0,
            'links_internal' => 0, 'links_external' => 0, 'schema_types' => '', 'bytes' => 0, 'ms' => 0, 'links' => [], 'redirected' => false,
            'blocked' => self::blocked($robots, $url), 'hreflang_self' => false, 'hreflang_xdefault' => false, 'hreflang_relative' => 0, 'text' => '',
        ];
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
        $xRobots             = self::headerRobots($res['headers']['x-robots-tag'] ?? []);
        if ($res['status'] !== 200 || !str_contains($res['content_type'], 'html') || $res['body'] === '') {
            $out['robots_meta'] = $xRobots;
            return $out;
        }
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $res['body'], LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
        libxml_clear_errors();
        $xp   = new DOMXPath($doc);
        $text = fn(?DOMNode $n): string => $n ? trim(preg_replace('/\s+/u', ' ', $n->textContent)) : '';
        $attr = fn(string $query, string $name): string => ($n = $xp->query($query)->item(0)) instanceof DOMElement ? trim($n->getAttribute($name)) : '';

        $out['title']       = $text($xp->query('//head/title')->item(0));
        $out['description'] = $attr('//meta[translate(@name,"DESCRIPTION","description")="description"]', 'content');
        $out['canonical']   = Http::absolute($attr('//link[translate(@rel,"CANONICAL","canonical")="canonical"]', 'href'), $res['url']);
        // Google combines the general robots tag, the googlebot tag and the header, keeping every restriction.
        $metas = [];
        foreach ($xp->query('//meta[@name]') as $m) {
            if (in_array(strtolower(trim($m->getAttribute('name'))), ['robots', 'googlebot'], true)) {
                $metas[] = strtolower(trim($m->getAttribute('content')));
            }
        }
        $out['robots_meta'] = trim(implode(',', array_filter([...$metas, $xRobots])), ',');
        $out['lang']        = $attr('//html', 'lang');
        $h1s                = $xp->query('//h1');
        $out['h1_count']    = $h1s->length;
        $out['h1']          = $text($h1s->item(0));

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
            }
        }
        $types = [];
        foreach ($xp->query('//script[@type="application/ld+json"]') as $s) {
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

        foreach ($xp->query('//img') as $img) {
            $out['images']++;
            if (!$img->hasAttribute('alt')) {
                $out['images_no_alt']++;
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
                if (!preg_match('/\.(jpe?g|png|gif|webp|svg|pdf|zip|mp4|css|js)(\?|$)/i', $abs) && stripos($a->getAttribute('rel'), 'nofollow') === false) {
                    $out['links'][$abs] = true;
                }
            } else {
                $out['links_external']++;
            }
        }
        $out['links'] = array_keys($out['links']);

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
        $out['text']  = mb_substr(gd_fold($body), 0, GSC_TEXT_CHARS);
        return $out;
    }
}
