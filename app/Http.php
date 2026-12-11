<?php
/**
 * Outbound requests. Anyone can type a domain into a public tool, so every request is checked:
 * http/https only, standard ports, and never an address inside the server's own network.
 */
declare(strict_types=1);

final class Http
{
    /** Is this host safe to fetch from a public service? */
    public static function allowed(string $url): bool
    {
        $p = parse_url($url);
        if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }
        if (cfg('allow_private_hosts', false)) {
            return true;
        }
        if (isset($p['port']) && !in_array((int) $p['port'], [80, 443], true)) {
            return false;
        }
        $host = $p['host'];
        $ips  = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }

    /**
     * GET a page. Redirects are followed by hand so each hop is checked again.
     * Returns status 0 with an 'error' when nothing could be fetched.
     */
    public static function get(string $url, int $maxBytes = 2_000_000, int $timeout = 15, ?string $accept = null): array
    {
        $chain = [];
        $start = microtime(true);
        for ($hop = 0; $hop <= 10; $hop++) { // Googlebot follows up to 10 redirect hops
            if (!self::allowed($url)) {
                return self::fail($url, $chain, 'blocked_host', $start);
            }
            $headers = [];
            $body    = '';
            // Ký tự ngoài ASCII (đường dẫn có dấu tiếng Việt…) gửi đi ở dạng mã hóa phần trăm như trình duyệt
            $ch      = curl_init((string) preg_replace_callback('/[^\x00-\x7F]+/', fn($m) => rawurlencode($m[0]), $url));
            // Connect to the address that was just checked, so a second DNS answer cannot point elsewhere.
            $host = (string) parse_url($url, PHP_URL_HOST);
            if (!cfg('allow_private_hosts', false) && !filter_var($host, FILTER_VALIDATE_IP) && ($ips = gethostbynamel($host))) {
                $port = parse_url($url, PHP_URL_PORT) ?: (stripos($url, 'https://') === 0 ? 443 : 80);
                curl_setopt($ch, CURLOPT_RESOLVE, [$host . ':' . $port . ':' . $ips[0]]);
            }
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_ENCODING       => '',
                CURLOPT_USERAGENT      => (string) cfg('user_agent', 'BacklinkAZ-SEO-Tool/' . APP_VERSION . ' (+https://tool.backlinkaz.com/bot)'),
                CURLOPT_HTTPHEADER     => ['Accept: ' . ($accept ?? 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.5'), 'Accept-Language: en,vi;q=0.8'],
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
                    $parts = explode(':', $line, 2);
                    if (count($parts) === 2) {
                        $headers[strtolower(trim($parts[0]))][] = trim($parts[1]);
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body, $maxBytes) {
                    $body .= $chunk;
                    return strlen($body) > $maxBytes ? 0 : strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err    = curl_errno($ch);
            curl_close($ch);
            if ($status === 0 || ($err && $err !== CURLE_WRITE_ERROR)) {
                return self::fail($url, $chain, 'fetch_error', $start);
            }
            if ($status >= 300 && $status < 400 && !empty($headers['location'][0])) {
                $chain[] = ['url' => $url, 'status' => $status];
                $url     = self::absolute($headers['location'][0], $url);
                continue;
            }
            return [
                'status'       => $status,
                'url'          => $url,
                'chain'        => $chain,
                'headers'      => $headers,
                'body'         => $body,
                'content_type' => strtolower(trim(explode(';', $headers['content-type'][0] ?? '')[0])),
                'ms'           => (int) round((microtime(true) - $start) * 1000),
                'error'        => '',
            ];
        }
        return self::fail($url, $chain, 'redirect_loop', $start);
    }

    private static function fail(string $url, array $chain, string $error, float $start): array
    {
        return ['status' => 0, 'url' => $url, 'chain' => $chain, 'headers' => [], 'body' => '', 'content_type' => '', 'ms' => (int) round((microtime(true) - $start) * 1000), 'error' => $error];
    }

    /** Resolve a link found on a page against that page's address. Empty string when it is not a web link. */
    public static function absolute(string $href, string $base): string
    {
        $href = trim($href);
        if ($href === '' || preg_match('/^(mailto|tel|javascript|data|sms|whatsapp):/i', $href) || $href[0] === '#') {
            return '';
        }
        if (preg_match('#^https?://#i', $href)) {
            return self::clean($href);
        }
        $b = parse_url($base);
        if (!$b || empty($b['host'])) {
            return '';
        }
        $origin = ($b['scheme'] ?? 'https') . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($href, '//')) {
            return self::clean(($b['scheme'] ?? 'https') . ':' . $href);
        }
        if ($href[0] === '/') {
            return self::clean($origin . $href);
        }
        if ($href[0] === '?') {
            return self::clean($origin . ($b['path'] ?? '/') . $href);
        }
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');
        return self::clean($origin . $dir . $href);
    }

    /** Drop the fragment and resolve ./ and ../ so the same page is stored once. */
    public static function clean(string $url): string
    {
        $url = preg_replace('/#.*$/', '', trim($url));
        $p   = parse_url($url);
        if (!$p || empty($p['host'])) {
            return '';
        }
        $out = [];
        foreach (explode('/', $p['path'] ?? '/') as $seg) {
            if ($seg === '..') {
                array_pop($out);
            } elseif ($seg !== '.') {
                $out[] = $seg;
            }
        }
        $path = '/' . ltrim(implode('/', $out), '/');
        return strtolower($p['scheme'] ?? 'https') . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '') . $path . (isset($p['query']) ? '?' . $p['query'] : '');
    }

    /** Bỏ tham số theo dõi (utm_*, gclid, fbclid, msclkid…) khỏi URL; các tham số khác và thứ tự giữ nguyên. */
    public static function stripTracking(string $url): string
    {
        $q = parse_url($url, PHP_URL_QUERY);
        if ($q === null || $q === false || $q === '') {
            return $url;
        }
        $keep = array_filter(explode('&', $q), fn($kv) => $kv !== '' && !preg_match('/^(utm_[a-z_]+|gclid|gbraid|wbraid|fbclid|msclkid|yclid|dclid|mc_cid|mc_eid|_ga|_gl)(=|$)/i', $kv));
        $pos  = strpos($url, '?');
        $hash = strpos($url, '#', $pos) !== false ? substr($url, strpos($url, '#', $pos)) : '';
        return substr($url, 0, $pos) . ($keep ? '?' . implode('&', $keep) : '') . $hash;
    }

    public static function host(string $url): string
    {
        return preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    }

    /** JSON API call (Google). Returns [status, decoded body]. */
    public static function api(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $res    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $json = is_string($res) ? json_decode($res, true) : null;
        return [$status, is_array($json) ? $json : []];
    }
}
