<?php
/**
 * Google sign-in and Search Console. Read-only, except for re-submitting a sitemap when the user grants that.
 * Inactive until the OAuth client is saved in Settings (or set in config.php).
 * Quotas (Google, per site): 2,000 URL inspections a day, 600 a minute.
 */
declare(strict_types=1);

final class Gsc
{
    private const AUTH  = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN = 'https://oauth2.googleapis.com/token';
    private const SCOPE       = 'openid email https://www.googleapis.com/auth/webmasters.readonly';
    // Needed for one thing only: asking Google to fetch a sitemap again. Requested when the user turns that on.
    private const SCOPE_WRITE = 'openid email https://www.googleapis.com/auth/webmasters';

    /** Gốc địa chỉ API (đổi được trong config.php để chạy thử với máy chủ giả lập). */
    private static function api(string $which): string
    {
        $base = rtrim((string) cfg('gsc_api_base', ''), '/');
        return $which === 'inspect' ? ($base !== '' ? $base : 'https://searchconsole.googleapis.com') : ($base !== '' ? $base : 'https://www.googleapis.com') . '/webmasters/v3';
    }

    public static function enabled(): bool
    {
        return google_client_id() !== '' && google_client_secret() !== '';
    }

    public static function redirectUri(): string
    {
        return url('/google/callback');
    }

    /** Id của tài khoản Google vừa kết nối ở lần gọi connect() gần nhất (v0.30.1: gắn ngay vào website đang kết nối). */
    public static ?int $lastId = null;
    /** Tài khoản đó vừa được thêm mới ở lần connect() gần nhất (chưa từng kết nối trước). */
    public static bool $lastNew = false;

    /** $pick: v0.30.1, luôn hiện bảng chọn tài khoản Google (mỗi website có thể nằm ở một email khác). $hint: email gợi ý sẵn. */
    public static function authUrl(string $state, bool $write = false, bool $ga = false, bool $pick = false, string $hint = ''): string
    {
        return self::AUTH . '?' . http_build_query([
            'client_id'     => google_client_id(),
            'redirect_uri'  => self::redirectUri(),
            'response_type' => 'code',
            // v0.21.0: thêm quyền đọc Google Analytics khi người dùng kết nối GA4; giữ các quyền đã cho trước đó
            'scope'         => ($write ? self::SCOPE_WRITE : self::SCOPE) . ($ga ? ' https://www.googleapis.com/auth/analytics.readonly' : ''),
            'include_granted_scopes' => 'true',
            'access_type'   => 'offline',
            'prompt'        => $pick ? 'select_account consent' : 'consent',
            'state'         => $state,
        ] + ($hint !== '' ? ['login_hint' => $hint] : []));
    }

    /** Exchange the code from Google for tokens and store the account for this user. */
    public static function connect(int $userId, string $code): ?string
    {
        [$status, $tok] = Http::api('POST', (string) cfg('google_token_url', self::TOKEN), ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'code'          => $code,
            'client_id'     => google_client_id(),
            'client_secret' => google_client_secret(),
            'redirect_uri'  => self::redirectUri(),
            'grant_type'    => 'authorization_code',
        ]));
        if ($status !== 200 || empty($tok['access_token'])) {
            return 'Google từ chối kết nối (' . ($tok['error'] ?? $status) . ').';
        }
        $email = '';
        if (!empty($tok['id_token'])) {
            $parts   = explode('.', $tok['id_token']);
            $payload = json_decode((string) base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
            $email   = is_array($payload) ? (string) ($payload['email'] ?? '') : '';
        }
        if (empty($tok['refresh_token'])) {
            return 'Google không trả về quyền truy cập lâu dài. Hãy gỡ ứng dụng trong tài khoản Google rồi kết nối lại.';
        }
        $existing = row('SELECT id FROM google_accounts WHERE user_id = ? AND email = ?', [$userId, $email]);
        $expires  = gmdate('Y-m-d H:i:s', time() + (int) ($tok['expires_in'] ?? 3000));
        $scope = short((string) ($tok['scope'] ?? ''), 480);
        if ($existing) {
            q('UPDATE google_accounts SET refresh_token = ?, access_token = ?, expires_at = ?, scope = ? WHERE id = ?', [secret_box($tok['refresh_token']), secret_box($tok['access_token']), $expires, $scope, $existing['id']]);
            self::$lastId = (int) $existing['id'];
            self::$lastNew = false;
        } else {
            q('INSERT INTO google_accounts (user_id, email, refresh_token, access_token, expires_at, scope, created_at) VALUES (?,?,?,?,?,?,?)', [$userId, $email, secret_box($tok['refresh_token']), secret_box($tok['access_token']), $expires, $scope, now()]);
            self::$lastId = (int) db()->lastInsertId();
            self::$lastNew = true;
        }
        return null;
    }

    /**
     * Ngắt một tài khoản Google: thu hồi quyền ở phía Google (nếu Google còn nhận), gỡ khỏi mọi website đang dùng nó,
     * rồi xoá token đã lưu. Dữ liệu đã lấy về trước đó (trạng thái index, từ khoá) vẫn giữ.
     * Trả về [số website bị gỡ, Google đã thu hồi được hay không].
     */
    public static function disconnect(int $userId, int $accountId): ?array
    {
        $acc = row('SELECT * FROM google_accounts WHERE id = ? AND user_id = ?', [$accountId, $userId]);
        if (!$acc) {
            return null;
        }
        $revoked = false;
        $token   = secret_open((string) $acc['refresh_token']);
        if ($token !== '') {
            // Thu hồi refresh token là thu hồi luôn quyền đã cấp cho ứng dụng (Google trả 200; token đã hết hạn thì 400).
            [$status] = Http::api('POST', 'https://oauth2.googleapis.com/revoke', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['token' => $token]));
            $revoked  = $status === 200;
        }
        $sites = q("UPDATE sites SET google_account_id = NULL, gsc_property = '' WHERE google_account_id = ? AND user_id = ?", [$accountId, $userId])->rowCount();
        q('DELETE FROM google_accounts WHERE id = ?', [$accountId]);
        cache_set('pr:' . $accountId, null);
        return [$sites, $revoked];
    }

    /** Did this Google account grant the permission to submit sitemaps (the non-read-only scope)? */
    public static function canWrite(int $accountId): bool
    {
        return (bool) preg_match('#auth/webmasters(\s|$)#', (string) val('SELECT scope FROM google_accounts WHERE id = ?', [$accountId]));
    }

    /** A valid access token for a stored Google account, refreshed when it has expired. */
    public static function token(int $accountId): string
    {
        $acc = row('SELECT * FROM google_accounts WHERE id = ?', [$accountId]);
        if (!$acc) {
            return '';
        }
        if ($acc['access_token'] && $acc['expires_at'] && strtotime($acc['expires_at'] . ' UTC') > time() + 120) {
            return secret_open($acc['access_token']);
        }
        [$status, $tok] = Http::api('POST', (string) cfg('google_token_url', self::TOKEN), ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'refresh_token' => secret_open($acc['refresh_token']),
            'client_id'     => google_client_id(),
            'client_secret' => google_client_secret(),
            'grant_type'    => 'refresh_token',
        ]));
        if ($status !== 200 || empty($tok['access_token'])) {
            return '';
        }
        q('UPDATE google_accounts SET access_token = ?, expires_at = ? WHERE id = ?', [secret_box($tok['access_token']), gmdate('Y-m-d H:i:s', time() + (int) ($tok['expires_in'] ?? 3000)), $accountId]);
        return $tok['access_token'];
    }

    /** Gọi API Google khác (Analytics) bằng tài khoản đã kết nối. */
    public static function request(int $accountId, string $method, string $url, ?array $body = null): array
    {
        return self::call($accountId, $method, $url, $body);
    }

    private static function call(int $accountId, string $method, string $url, ?array $body = null, bool $emptyBody = false): array
    {
        $token = self::token($accountId);
        if ($token === '') {
            return [401, []];
        }
        // A PUT without content still has to say so (Content-Length: 0), hence the empty string.
        return Http::api($method, $url, ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], $body === null ? ($emptyBody ? '' : null) : json_encode($body));
    }

    /** Search Console properties this Google account can read: [siteUrl => permissionLevel]. */
    public static function properties(int $accountId): array
    {
        [$status, $data] = self::call($accountId, 'GET', self::api('webmasters') . '/sites');
        $out             = [];
        foreach ($data['siteEntry'] ?? [] as $s) {
            if (($s['permissionLevel'] ?? '') !== 'siteUnverifiedUser') {
                $out[$s['siteUrl']] = $s['permissionLevel'];
            }
        }
        return $out;
    }

    /** The property that covers a domain: the domain property first, then a URL-prefix property. */
    public static function matchProperty(array $properties, string $domain): string
    {
        foreach (['sc-domain:' . $domain, 'https://' . $domain . '/', 'https://www.' . $domain . '/', 'http://' . $domain . '/', 'http://www.' . $domain . '/'] as $candidate) {
            if (isset($properties[$candidate])) {
                return $candidate;
            }
        }
        return '';
    }

    /** Index status of one URL as Google reports it. Null when the call failed (quota, permission). */
    public static function inspect(int $accountId, string $property, string $url): ?array
    {
        [$status, $data] = self::call($accountId, 'POST', self::api('inspect') . '/v1/urlInspection/index:inspect', ['inspectionUrl' => $url, 'siteUrl' => $property]);
        $r               = $data['inspectionResult']['indexStatusResult'] ?? null;
        if ($status !== 200 || !is_array($r)) {
            return null;
        }
        return [
            'verdict'    => (string) ($r['verdict'] ?? ''),
            'coverage'   => (string) ($r['coverageState'] ?? ''),
            'last_crawl' => isset($r['lastCrawlTime']) ? gmdate('Y-m-d H:i:s', (int) strtotime($r['lastCrawlTime'])) : null,
            'canonical'  => (string) ($r['googleCanonical'] ?? ''),
            'fetch'      => (string) ($r['pageFetchState'] ?? ''),
            'indexing'   => (string) ($r['indexingState'] ?? ''),
            'robots'     => (string) ($r['robotsTxtState'] ?? ''),
            'link'       => (string) ($data['inspectionResult']['inspectionResultLink'] ?? ''),
            'rich'       => self::richResults($data['inspectionResult']['richResultsResult'] ?? null),
        ];
    }

    /** Dữ liệu có cấu trúc Google đọc được: [verdict, [[loại, [[mức, thông báo], …]], …]] hoặc null khi trang không có. */
    private static function richResults(?array $r): ?array
    {
        if (!$r) {
            return null;
        }
        $items = [];
        foreach ($r['detectedItems'] ?? [] as $d) {
            $issues = [];
            foreach ($d['items'] ?? [] as $it) {
                foreach ($it['issues'] ?? [] as $is) {
                    $issues[] = [(string) ($is['severity'] ?? ''), short((string) ($is['issueMessage'] ?? ''), 200)];
                }
            }
            $items[] = [(string) ($d['richResultType'] ?? ''), array_slice($issues, 0, 20)];
        }
        return [(string) ($r['verdict'] ?? ''), $items];
    }

    /**
     * Search Analytics: một lần hỏi (tối đa 25.000 dòng). $body theo tài liệu searchAnalytics.query.
     * Trả về [các dòng, mã HTTP]; lỗi thì dòng rỗng.
     */
    public static function analytics(int $accountId, string $property, array $body): array
    {
        [$status, $data] = self::call($accountId, 'POST', self::api('webmasters') . '/sites/' . rawurlencode($property) . '/searchAnalytics/query', $body + ['rowLimit' => 25000, 'dataState' => 'final']);
        return [$status === 200 ? ($data['rows'] ?? []) : [], $status];
    }

    /** Store one inspection result on the page's row. */
    public static function saveInspection(int $urlId, array $r): void
    {
        q('UPDATE urls SET gsc_verdict = ?, gsc_coverage = ?, gsc_last_crawl = ?, gsc_canonical = ?, gsc_fetch = ?, gsc_indexing = ?, gsc_robots = ?, gsc_link = ?, gsc_checked_at = ?, gsc_rich = ?, gsc_rich_verdict = ? WHERE id = ?', [$r['verdict'], short($r['coverage'], 190), $r['last_crawl'], short($r['canonical'], 690), substr($r['fetch'], 0, 40), substr($r['indexing'], 0, 40), substr($r['robots'], 0, 40), short($r['link'], 690), now(),
            $r['rich'] ? json_encode($r['rich'][1], JSON_UNESCAPED_UNICODE) : null, $r['rich'] ? substr($r['rich'][0], 0, 20) : null, $urlId]);
    }

    /** Sitemaps Google has on file for the property, as Search Console lists them. Null when the call failed. */
    public static function sitemaps(int $accountId, string $property): ?array
    {
        [$status, $data] = self::call($accountId, 'GET', self::api('webmasters') . '/sites/' . rawurlencode($property) . '/sitemaps');
        return $status === 200 ? ($data['sitemap'] ?? []) : null;
    }

    /**
     * Ask Google to fetch a sitemap (again). This is the only way the API offers to point Google at many URLs:
     * there is no API call that requests indexing of an ordinary page. Returns [ok, HTTP status].
     */
    public static function submitSitemap(int $accountId, string $property, string $sitemapUrl): array
    {
        [$status] = self::call($accountId, 'PUT', self::api('webmasters') . '/sites/' . rawurlencode($property) . '/sitemaps/' . rawurlencode($sitemapUrl), null, true);
        return [$status >= 200 && $status < 300, $status];
    }

    /** Queries and their landing pages for the last 28 days. */
    public static function queries(int $accountId, string $property, int $limit = 1000): array
    {
        [$status, $data] = self::call($accountId, 'POST', self::api('webmasters') . '/sites/' . rawurlencode($property) . '/searchAnalytics/query', [
            'startDate'  => gmdate('Y-m-d', time() - 30 * 86400),
            'endDate'    => gmdate('Y-m-d', time() - 2 * 86400),
            'dimensions' => ['query', 'page'],
            'rowLimit'   => $limit,
        ]);
        return $status === 200 ? ($data['rows'] ?? []) : [];
    }
}
