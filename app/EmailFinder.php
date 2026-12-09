<?php
/**
 * Tìm email (kèm số điện thoại, Facebook / Zalo) công khai trên website, để chăm sóc khách hàng.
 * Với mỗi website: mở trang chủ, đọc email ở cả trang (gồm footer), rồi mở thêm tối đa EM_MAX_EXTRA trang liên hệ /
 * giới thiệu tìm thấy qua link (lien-he, contact, about, gioi-thieu…); không thấy link thì thử vài đường dẫn quen thuộc.
 * Theo robots.txt, hỏi chậm từng website. Nhận cả email bị Cloudflare che (data-cfemail), mã HTML (&#64;), [at] / (at).
 */
declare(strict_types=1);

const EM_MAX_SITES  = 1000;
const EM_MAX_EXTRA  = 7;     // số trang ngoài trang chủ cho mỗi website (chưa tính trang đoán)
const EM_WEB_CHUNK  = 3;     // số website mỗi lượt trang tự chạy
const EM_GAP_MS     = 700;

/**
 * Chữ (dạng slug không dấu) cho thấy trang có thể có email, theo tầng điểm. Khớp khi slug của trang (đoạn cuối đường dẫn)
 * BẮT ĐẦU bằng chữ đó, có hay không có phần đuôi: /lien-he, /lien-he/, /lien-he.html, /lien-he-voi-chung-toi, /lienhe24h,
 * /gioi-thieu-cong-ty-abc, /about-us, /contact.php… Khớp yếu hơn khi chữ đứng đầu một từ ở giữa đường dẫn, hoặc ở chữ của link.
 */
const EM_KEYS = [
    10 => ['lien-he', 'lienhe', 'lien-lac', 'thong-tin-lien-he', 'contact', 'contacts', 'kontakt', 'impressum', 'get-in-touch', 'hotline', 'dia-chi'],
    7  => ['gioi-thieu', 'gioithieu', 've-chung-toi', 'vechungtoi', 'about', 'cong-ty', 'company', 'who-we-are', 'our-story', 'ho-so-nang-luc', 'profile'],
    4  => ['ho-tro', 'hotro', 'support', 'help', 'cham-soc-khach-hang', 'cskh', 'chinh-sach', 'privacy', 'policy', 'dieu-khoan', 'terms', 'tuyen-dung', 'career',
           'jobs', 'he-thong', 'chi-nhanh', 'showroom', 'cua-hang', 'dai-ly', 'store', 'locations', 'thanh-toan', 'bao-hanh', 'doi-tra', 'faq', 'hoi-dap',
           'huong-dan', 'quang-cao', 'advertise', 'hop-tac', 'doi-tac', 'partner', 'team', 'doi-ngu', 'phap-ly', 'legal'],
];
/** Đoán thêm khi website không có link nào khớp (cả trang chủ lẫn sitemap). */
const EM_GUESS_PATHS = ['/lien-he', '/lien-he/', '/contact', '/contact-us', '/lien-he.html', '/gioi-thieu', '/about', '/about-us'];
const EM_MAX_FALLBACK = 3;  // trang không có chữ khóa (link ở footer, trang cấp 1) chỉ mở khi chưa thấy email

/** Email rác hay gặp trong mã nguồn (ảnh @2x, thư viện, ví dụ mẫu). */
const EM_JUNK_DOMAINS = ['example.com', 'example.org', 'domain.com', 'email.com', 'yourdomain.com', 'yoursite.com', 'tenmien.com', 'sentry.io', 'sentry-next.wixpress.com',
    'wixpress.com', 'sentry.wixpress.com', 'ingest.sentry.io', 'company.com', 'mysite.com', 'website.com', 'test.com', 'mail.com.vn'];

const EM_STATUS = [
    'pending' => ['Đang chờ', 'neutral'],
    'found'   => ['Có email', 'good'],
    'phone'   => ['Chỉ có điện thoại', 'warning'],
    'none'    => ['Không thấy email', 'neutral'],
    'error'   => ['Không mở được', 'serious'],
];

function em_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS em_batches (id $pk, user_id BIGINT NOT NULL, name VARCHAR(150) NOT NULL, note VARCHAR(300) NULL, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS em_items (
            id $pk, batch_id BIGINT NOT NULL, sort INT NOT NULL DEFAULT 0, site VARCHAR(190) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending',
            title VARCHAR(255) NULL, emails TEXT NULL, phones TEXT NULL, socials TEXT NULL, pages INT NOT NULL DEFAULT 0, final_url VARCHAR(500) NULL, visited TEXT NULL,
            note VARCHAR(500) NULL, tries INT NOT NULL DEFAULT 0, checked_at DATETIME NULL, next_check_at DATETIME NULL,
            lock_token VARCHAR(32) NULL, locked_at DATETIME NULL)$tail",
    ];
}

/** Cột thêm sau (lỗi = đã có, bỏ qua). */
function em_columns(): array
{
    return ['ALTER TABLE em_items ADD COLUMN visited TEXT NULL'];
}

function em_indexes(): array
{
    return [
        'em_batches_user' => 'CREATE INDEX em_batches_user ON em_batches (user_id)',
        'em_items_key'    => 'CREATE UNIQUE INDEX em_items_key ON em_items (batch_id, site)',
        'em_items_queue'  => 'CREATE INDEX em_items_queue ON em_items (next_check_at)',
    ];
}

/* ---------- Đầu vào ---------- */

/** URL / tên miền -> host (bỏ www, chữ thường, IDN -> punycode). null nếu không hợp lệ. */
function em_norm(string $line): ?string
{
    $line = trim($line, " \t\r\n,;\"'<>");
    if ($line === '' || str_contains($line, '@')) {
        return null;
    }
    $host = (string) parse_url(preg_match('#^[a-z][a-z0-9+.-]*://#i', $line) ? $line : 'http://' . $line, PHP_URL_HOST);
    $host = strtolower(rtrim($host, '.'));
    if ($host !== '' && preg_match('/[^\x00-\x7F]/', $host) && function_exists('idn_to_ascii')) {
        $host = (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
    }
    $host = preg_replace('/^www\d?\./', '', $host);
    return preg_match('/^(?=.{4,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/', $host) ? $host : null;
}

/** Danh sách nhập vào -> [[host…], số dòng bỏ]. */
function em_parse(string $text): array
{
    $out = [];
    $bad = 0;
    foreach (preg_split('/[\r\n,;\s]+/', $text) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $h = em_norm($line);
        $h === null ? $bad++ : $out[$h] = true;
    }
    return [array_keys($out), $bad];
}

function em_add(int $batchId, array $hosts): int
{
    $sort = (int) val('SELECT COALESCE(MAX(sort), 0) FROM em_items WHERE batch_id = ?', [$batchId]);
    $have = array_flip(array_column(rows('SELECT site FROM em_items WHERE batch_id = ?', [$batchId]), 'site'));
    $n    = 0;
    foreach ($hosts as $h) {
        if (isset($have[$h])) {
            continue;
        }
        q('INSERT INTO em_items (batch_id, sort, site, status, next_check_at) VALUES (?,?,?,?,?)', [$batchId, ++$sort, $h, 'pending', now()]);
        $n++;
    }
    return $n;
}

/* ---------- Đọc một trang ---------- */

/** Email trong HTML: mailto, chữ trên trang, thuộc tính, Cloudflare data-cfemail, [at] / (at). */
function em_emails(string $html): array
{
    $found = [];
    // Cloudflare Email Obfuscation: hex, byte đầu là khoá XOR
    if (preg_match_all('#(?:data-cfemail="|/cdn-cgi/l/email-protection\#)([0-9a-f]{6,})#i', $html, $m)) {
        foreach ($m[1] as $hex) {
            $key = hexdec(substr($hex, 0, 2));
            $e   = '';
            for ($i = 2; $i < strlen($hex); $i += 2) {
                $e .= chr(hexdec(substr($hex, $i, 2)) ^ $key);
            }
            $found[] = $e;
        }
    }
    $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $text) . ' ' . $text; // ưu tiên chữ hiển thị, vẫn đọc cả script (JSON-LD)
    $text = rawurldecode(str_ireplace('mailto:', ' ', $text));
    // Dạng che: ten [at] mien [dot] com, ten(at)mien.com, ten @ mien . com
    $text = preg_replace('/\s*[\[\(\{]\s*(?:at|a còng|@)\s*[\]\)\}]\s*/iu', '@', $text);
    $text = preg_replace('/\s*[\[\(\{]\s*(?:dot|chấm)\s*[\]\)\}]\s*/iu', '.', $text);
    if (preg_match_all('/[a-z0-9][a-z0-9._%+\-]{0,63}@(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}/i', $text, $mm)) {
        $found = array_merge($found, $mm[0]);
    }
    $ok = [];
    foreach ($found as $e) {
        $e = strtolower(trim($e, " .-_\t\r\n"));
        if (em_valid($e)) {
            $ok[$e] = true;
        }
    }
    return array_keys($ok);
}

function em_valid(string $e): bool
{
    if (strlen($e) > 100 || !filter_var($e, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    [$local, $dom] = explode('@', $e, 2);
    if (preg_match('/\.(png|jpe?g|gif|webp|svg|bmp|ico|css|js|json|php|html?|mp4|pdf|woff2?|ttf|avif)$/', $dom)) {
        return false; // tên tệp kiểu logo@2x.png
    }
    if (in_array($dom, EM_JUNK_DOMAINS, true) || preg_match('/(^|\.)(sentry|wixpress|example)\./', $dom)) {
        return false;
    }
    if (preg_match('/^[0-9a-f]{16,}$/', $local) || preg_match('/^(your|ten|name|email|user|username|abc|xyz)$/', $local) && in_array($dom, ['gmail.com', 'yahoo.com'], true)) {
        return false; // mã băm của thư viện, hoặc email mẫu trong ô nhập
    }
    return true;
}

/** Số điện thoại Việt Nam (tel: và chữ trên trang) -> dạng 0xxx… */
function em_phones(string $html): array
{
    $out  = [];
    $text = html_entity_decode(strip_tags(preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    preg_match_all('/href=["\']tel:([^"\']+)/i', $html, $tel);
    foreach (array_merge($tel[1] ?? [], [$text]) as $chunk) {
        if (preg_match_all('/(?<![\d])(?:\+?84|0)[\s.\-]?(?:\(?\d\)?[\s.\-]?){8,10}(?![\d])|(?<![\d])1[89]00[\s.\-]?\d{2,3}[\s.\-]?\d{2,3}(?![\d])/', rawurldecode($chunk), $m)) {
            foreach ($m[0] as $p) {
                $d = preg_replace('/\D/', '', $p);
                $d = str_starts_with($d, '84') && strlen($d) >= 11 ? '0' . substr($d, 2) : $d;
                if (preg_match('/^0(3|5|7|8|9)\d{8}$|^02\d{9}$|^1[89]00\d{4,6}$/', $d)) {
                    $out[$d] = true;
                }
            }
        }
    }
    return array_slice(array_keys($out), 0, 6);
}

/** Facebook, Zalo, Messenger, LinkedIn của website. */
function em_socials(array $links): array
{
    $out = [];
    foreach ($links as $l) {
        if (preg_match('#^https?://(?:www\.|m\.|web\.)?(facebook\.com|fb\.com|zalo\.me|m\.me|linkedin\.com|tiktok\.com)/([^?\#]+)#i', $l, $m)
            && !preg_match('#^(sharer|share|plugins|dialog|tr|login|groups/?$|hashtag|events|intent|shareArticle)#i', $m[2])) {
            $out[strtolower($m[1]) . '/' . rtrim($m[2], '/')] = rtrim($l, '/');
        }
    }
    return array_slice(array_values($out), 0, 5);
}

/** Phân tích trang: [tiêu đề, link (tuyệt đối, kèm chữ của link)]. */
function em_page_links(string $html, string $base): array
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
    libxml_clear_errors();
    $xp    = new DOMXPath($doc);
    $title = trim(preg_replace('/\s+/u', ' ', (string) ($xp->query('//title')->item(0)?->textContent)));
    $links = [];
    foreach ($xp->query('//a[@href]') as $a) {
        $abs = Http::absolute($a->getAttribute('href'), $base);
        if ($abs === '') {
            continue;
        }
        // Link nằm trong footer (thẻ <footer> hoặc khối có class / id chứa "footer")
        $foot = false;
        for ($n = $a->parentNode, $i = 0; $n instanceof DOMElement && $i < 12; $n = $n->parentNode, $i++) {
            if ($n->nodeName === 'footer' || preg_match('/foot/i', $n->getAttribute('class') . ' ' . $n->getAttribute('id'))) {
                $foot = true;
                break;
            }
        }
        $links[] = [$abs, trim(preg_replace('/\s+/u', ' ', $a->textContent . ' ' . $a->getAttribute('title'))), $foot];
    }
    return [$title, $links];
}

/** Chữ -> slug không dấu: "Liên hệ với chúng tôi" -> "lien-he-voi-chung-toi". */
function em_slug(string $s): string
{
    return trim(preg_replace('/[^a-z0-9]+/', '-', fold($s)), '-');
}

/**
 * Điểm "trang có thể có email" của một link (0 = không khớp chữ khóa nào).
 * Đoạn cuối đường dẫn bắt đầu bằng chữ khóa: đủ điểm; chữ khóa đầu một từ ở giữa đường dẫn: trừ 3;
 * chữ của link (ngắn) bắt đầu bằng chữ khóa: trừ 1, chứa chữ khóa: trừ 3. Link ở footer: cộng 2.
 */
function em_contact_score(string $url, string $text = '', bool $footer = false): int
{
    $path  = rawurldecode((string) parse_url($url, PHP_URL_PATH));
    $last  = em_slug((string) basename(rtrim($path, '/')));
    $all   = '-' . em_slug($path) . '-';
    $txt   = mb_strlen($text) <= 60 ? em_slug($text) : '';
    $score = 0;
    foreach (EM_KEYS as $pts => $keys) {
        foreach ($keys as $k) {
            if ($last !== '' && str_starts_with($last, $k)) {
                $score = max($score, $pts);
            } elseif (str_contains($all, '-' . $k)) {
                $score = max($score, $pts - 3);
            }
            if ($txt !== '' && str_starts_with($txt, $k)) {
                $score = max($score, $pts - 1);
            } elseif ($txt !== '' && str_contains('-' . $txt, '-' . $k)) {
                $score = max($score, $pts - 3);
            }
        }
    }
    return $score > 0 ? $score + ($footer ? 2 : 0) : 0;
}

/**
 * URL trong sitemap của website (đọc nhẹ: tối đa 4 file, ưu tiên sitemap của "page"), dùng khi trang liên hệ không có link
 * trên trang chủ. $origin là https://ten-mien (địa chỉ thật).
 */
function em_sitemap(string $origin, array $robotSitemaps): array
{
    $queue = array_values(array_unique(array_merge(array_slice($robotSitemaps, 0, 2), [$origin . '/sitemap.xml', $origin . '/sitemap_index.xml', $origin . '/wp-sitemap.xml', $origin . '/page-sitemap.xml'])));
    $urls  = [];
    $seen  = [];
    $fetch = 0;
    while ($queue && $fetch < 4 && count($urls) < 3000) {
        $sm = array_shift($queue);
        if (isset($seen[$sm])) {
            continue;
        }
        $seen[$sm] = true;
        $fetch++;
        $res = em_fetch($sm);
        if ($res['status'] !== 200 || !preg_match_all('#<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]]+?)\s*(?:\]\]>)?\s*</loc>#i', $res['body'], $m)) {
            continue;
        }
        $locs = array_map(fn($l) => html_entity_decode(trim($l), ENT_QUOTES | ENT_XML1, 'UTF-8'), $m[1]);
        if (stripos($res['body'], '<sitemapindex') !== false) {
            // Sitemap con của trang tĩnh (page) lên trước, bài viết / sản phẩm để sau
            usort($locs, fn($a, $b) => (int) !preg_match('/page/i', $a) <=> (int) !preg_match('/page/i', $b));
            array_unshift($queue, ...array_slice($locs, 0, 3));
            continue;
        }
        foreach ($locs as $l) {
            $urls[$l] = true;
        }
    }
    return array_keys($urls);
}

function em_pace(string $host): void
{
    static $last = [];
    $wait = ($last[$host] ?? 0) + EM_GAP_MS / 1000 - microtime(true);
    if ($wait > 0) {
        usleep((int) ($wait * 1e6));
    }
    $last[$host] = microtime(true);
}

/** Địa chỉ thật sẽ gọi (khi kiểm thử, cfg em_site_mock chuyển sang máy giả lập). */
function em_real(string $url): string
{
    if (($mock = (string) cfg('em_site_mock', '')) === '') {
        return $url;
    }
    $p = parse_url($url);
    return rtrim($mock, '/') . '/site/' . ($p['host'] ?? '') . ($p['path'] ?? '/');
}

function em_fetch(string $url): array
{
    em_pace((string) parse_url($url, PHP_URL_HOST));
    $real = em_real($url);
    $res  = Http::get($real, 1_500_000, 12);
    if ($real !== $url && preg_match('#/site/([^/]+)(/.*)?$#', $res['url'], $m)) {
        $res['url'] = 'https://' . $m[1] . ($m[2] ?? '/');
    }
    return $res;
}

/* ---------- Tìm trên một website ---------- */

/** Tìm email trên một website. Trả về mảng kết quả để ghi vào em_items. */
function em_lookup(string $host): array
{
    $r    = ['status' => 'error', 'title' => null, 'emails' => [], 'phones' => [], 'socials' => [], 'pages' => 0, 'final' => null, 'note' => null, 'visited' => []];
    $home = null;
    foreach (['https://' . $host . '/', 'http://' . $host . '/', 'https://www.' . $host . '/'] as $try) {
        $res = em_fetch($try);
        if ($res['status'] === 200 && str_contains($res['content_type'], 'html') && $res['body'] !== '') {
            $home = $res;
            break;
        }
        $r['note'] = $res['status'] ? 'Trang chủ trả HTTP ' . $res['status'] : 'Không kết nối được (' . ($res['error'] ?: 'hết thời gian') . ')';
        if ($res['status'] && $res['status'] !== 200) {
            break; // máy chủ có trả lời: không cần thử http / www
        }
    }
    if (!$home) {
        return $r;
    }
    $r['note']      = null;
    $r['final']     = $home['url'];
    $r['visited'][] = $home['url'];
    $finalHost  = preg_replace('/^www\./', '', strtolower((string) parse_url($home['url'], PHP_URL_HOST)));
    $robots     = Crawler::robots(em_real(preg_replace('#^(https?://[^/]+).*$#', '$1/', $home['url'])));
    $emails     = [];   // email => trang thấy đầu tiên
    $phones     = [];
    $links      = [];
    $read       = function (array $res) use (&$emails, &$phones, &$links, &$r): array {
        $r['pages']++;
        [$title, $ls] = em_page_links($res['body'], $res['url']);
        foreach (em_emails($res['body']) as $e) {
            $emails[$e] ??= $res['url'];
        }
        foreach (em_phones($res['body']) as $p) {
            $phones[$p] = true;
        }
        foreach ($ls as [$u]) {
            $links[] = $u;
        }
        return [$title, $ls];
    };
    [$title, $ls] = $read($home);
    $r['title']   = $title !== '' ? mb_substr($title, 0, 250) : null;

    // Hàng trang cần mở, cùng website: [url => điểm]. Điểm ≥ 1 = có chữ khóa; 0 = không có chữ khóa (dự phòng).
    $same    = fn(string $u): bool => preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST))) === $finalHost;
    $key     = fn(string $u): string => rtrim(preg_replace('/#.*$/', '', $u), '/');
    $visited = [$key($home['url']) => true, $key('https://' . $finalHost . '/') => true, $key('http://' . $finalHost . '/') => true];
    $pool    = [];
    $spare   = [];
    $addLinks = function (array $ls) use (&$pool, &$spare, &$visited, $same, $key): void {
        foreach ($ls as [$u, $text, $foot]) {
            $k = $key($u);
            if (!$same($u) || isset($visited[$k]) || dh_is_file($u) || !preg_match('#^https?://#', $u)) {
                continue;
            }
            $sc = em_contact_score($u, $text, $foot);
            if ($sc > 0) {
                $pool[$k] = max($pool[$k] ?? 0, $sc);
            } elseif ($foot || substr_count(trim((string) parse_url($u, PHP_URL_PATH), '/'), '/') === 0) {
                // Không có chữ khóa: link ở footer hoặc trang cấp 1 (vd. /trang-a) làm dự phòng, footer trước
                $spare[$k] = max($spare[$k] ?? 0, $foot ? 2 : 1);
            }
        }
    };
    $addLinks($ls);
    // Trang chủ không có link liên hệ / giới thiệu rõ ràng: tìm thêm trong sitemap
    if (!$pool || max($pool) < 9) {
        $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', $home['url']);
        foreach (em_sitemap($origin, $robots['sitemaps'] ?? []) as $u) {
            if (($sc = em_contact_score($u)) >= 4 && !isset($visited[$key($u)])) {
                $pool[$key($u)] = max($pool[$key($u)] ?? 0, $sc);
            }
        }
        $r['sitemap'] = true;
    }
    $open = function (string $u) use (&$visited, $key, $robots, $read, $addLinks, &$r): bool {
        $visited[$key($u)] = true;
        if (Crawler::blocked($robots, $u)) {
            return false;
        }
        $res = em_fetch($u);
        if ($res['status'] !== 200 || !str_contains($res['content_type'], 'html')) {
            return false;
        }
        $r['visited'][] = $res['url'];
        [, $ls] = $read($res);
        $addLinks($ls); // trang liên hệ có thể dẫn tiếp tới trang khác (vd. /lien-he-hop-tac)
        return true;
    };
    // 1) Trang có chữ khóa, điểm cao trước. Trang tầng thấp (chính sách, hỗ trợ…) chỉ mở khi chưa có email.
    $extra = 0;
    while ($extra < EM_MAX_EXTRA) {
        $pool = array_diff_key($pool, $visited);
        if (!$pool) {
            break;
        }
        arsort($pool);
        $u  = (string) array_key_first($pool);
        $sc = $pool[$u];
        if ($sc < 7 && $emails) {
            break;
        }
        $open($u);
        $extra++;
    }
    // 2) Chưa có email: thử các đường dẫn quen thuộc
    if (!$emails) {
        $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', $home['url']);
        $tries  = 0;
        foreach (EM_GUESS_PATHS as $p) {
            if ($tries >= 3 || $emails) {
                break;
            }
            if (!isset($visited[$key($origin . $p)])) {
                $open($origin . $p);
                $tries++;
            }
        }
    }
    // 3) Vẫn chưa có email: mở vài trang không có chữ khóa (link ở footer, trang cấp 1)
    if (!$emails) {
        arsort($spare);
        $n = 0;
        foreach (array_keys(array_diff_key($spare, $visited)) as $u) {
            if ($n++ >= EM_MAX_FALLBACK || $emails) {
                break;
            }
            $open((string) $u);
        }
    }
    // Email cùng tên miền website lên trước
    $base = (dc_norm($finalHost) ?? [$finalHost])[0]; // tên miền gốc (bỏ tên miền con)
    $list = [];
    foreach ($emails as $e => $src) {
        $own    = str_ends_with($e, '@' . $base) || str_ends_with($e, '.' . $base);
        $list[] = ['e' => $e, 'src' => $src, 'own' => $own];
    }
    usort($list, fn($a, $b) => [$b['own'], $a['e']] <=> [$a['own'], $b['e']]);
    $r['emails']  = array_slice($list, 0, 15);
    $r['phones']  = array_keys($phones);
    $r['socials'] = em_socials($links);
    $r['status']  = $r['emails'] ? 'found' : ($r['phones'] ? 'phone' : 'none');
    return $r;
}

/* ---------- Hàng đợi ---------- */

function em_claim(int $limit, ?int $batchId = null): array
{
    $token = bin2hex(random_bytes(8));
    $stale = gmdate('Y-m-d H:i:s', time() - 300);
    $w     = 'next_check_at IS NOT NULL AND next_check_at <= ? AND (locked_at IS NULL OR locked_at < ?)';
    $p     = [now(), $stale];
    if ($batchId) {
        $w  .= ' AND batch_id = ?';
        $p[] = $batchId;
    }
    $ids = array_column(rows("SELECT id FROM em_items WHERE $w ORDER BY next_check_at, id LIMIT " . (int) $limit, $p), 'id');
    $got = [];
    foreach ($ids as $id) {
        if (q('UPDATE em_items SET lock_token = ?, locked_at = ? WHERE id = ? AND (locked_at IS NULL OR locked_at < ?)', [$token, now(), $id, $stale])->rowCount() === 1) {
            $got[] = row('SELECT * FROM em_items WHERE id = ?', [$id]);
        }
    }
    return $got;
}

/** Tìm email cho các website đã nhận, trong khoảng $seconds giây. Trả về số website xong. */
function em_run(array $items, float $seconds): int
{
    $end  = microtime(true) + $seconds;
    $done = 0;
    foreach ($items as $it) {
        if (microtime(true) > $end && $done) {
            break;
        }
        try {
            $r = em_lookup((string) $it['site']);
        } catch (Throwable $e) {
            $r = ['status' => 'error', 'title' => null, 'emails' => [], 'phones' => [], 'socials' => [], 'pages' => 0, 'final' => null, 'note' => 'Lỗi: ' . $e->getMessage(), 'visited' => []];
        }
        $tries = (int) $it['tries'] + 1;
        // Không mở được: thử lại 1 lần sau 10 phút (máy chủ có thể đang chập chờn)
        $next = $r['status'] === 'error' && $tries < 2 ? gmdate('Y-m-d H:i:s', time() + 600) : null;
        q('UPDATE em_items SET status = ?, title = ?, emails = ?, phones = ?, socials = ?, pages = ?, final_url = ?, note = ?, tries = ?, checked_at = ?, next_check_at = ?, visited = ?, lock_token = NULL, locked_at = NULL WHERE id = ?', [
            $r['status'], $r['title'], $r['emails'] ? json_encode($r['emails'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $r['phones'] ? implode(', ', $r['phones']) : null, $r['socials'] ? implode("\n", $r['socials']) : null, $r['pages'],
            $r['final'] ? short((string) $r['final'], 490) : null, $r['note'] ? short((string) $r['note'], 490) : null, $next ? $tries : 0, now(), $next,
            !empty($r['visited']) ? implode("
", array_slice($r['visited'], 0, 20)) : null, $it['id'],
        ]);
        $done++;
    }
    $left = array_slice($items, $done);
    if ($left) {
        q('UPDATE em_items SET lock_token = NULL, locked_at = NULL WHERE id IN (' . implode(',', array_map(fn($x) => (int) $x['id'], $left)) . ')');
    }
    return $done;
}

function em_run_queue(float $seconds): int
{
    $end = microtime(true) + $seconds;
    $n   = 0;
    while (microtime(true) < $end - 3 && ($items = em_claim(2))) {
        $n += em_run($items, $end - microtime(true));
    }
    return $n;
}

/* ---------- Lô ---------- */

function em_batch(int $id): array
{
    $user = require_login();
    $b    = row('SELECT * FROM em_batches WHERE id = ? AND user_id = ?', [$id, $user['id']]);
    if (!$b) {
        http_response_code(404);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && function_exists('render')) {
            render('Không tìm thấy lô', '<section class="panel empty"><h2>Không tìm thấy lô này trong tài khoản của bạn</h2><p>Lô có thể đã bị xóa, hoặc thuộc tài khoản khác. Mỗi tài khoản chỉ xem được lô của mình.</p><p><a class="btn quiet" href="' . e(url('/email-finder')) . '">Về Tìm email website</a></p></section>');
            exit;
        }
        exit('Không tìm thấy lô này trong tài khoản của bạn.');
    }
    return $b;
}

function em_stats(int $batchId): array
{
    $s = ['total' => 0] + array_fill_keys(array_keys(EM_STATUS), 0);
    foreach (rows('SELECT status, COUNT(*) n FROM em_items WHERE batch_id = ? GROUP BY status', [$batchId]) as $r) {
        $s[$r['status']] = (int) $r['n'];
        $s['total']     += (int) $r['n'];
    }
    $s['queue']  = (int) val('SELECT COUNT(*) FROM em_items WHERE batch_id = ? AND next_check_at IS NOT NULL AND next_check_at <= ?', [$batchId, now()]);
    $s['last']   = (string) val('SELECT MAX(checked_at) FROM em_items WHERE batch_id = ?', [$batchId]);
    $s['emails'] = 0;
    foreach (rows("SELECT emails FROM em_items WHERE batch_id = ? AND emails IS NOT NULL", [$batchId]) as $r) {
        $s['emails'] += count(json_decode((string) $r['emails'], true) ?: []);
    }
    return $s;
}

/** Danh sách email của một dòng. */
function em_list(array $it): array
{
    return json_decode((string) ($it['emails'] ?? ''), true) ?: [];
}

function em_export_rows(array $items, bool $perEmail): array
{
    if ($perEmail) {
        $out = [['Email', 'Cùng tên miền website', 'Website', 'Tên website', 'Trang thấy email', 'Điện thoại']];
        foreach ($items as $it) {
            foreach (em_list($it) as $e) {
                $out[] = [$e['e'], $e['own'] ? 'Có' : '', $it['site'], (string) $it['title'], $e['src'], (string) $it['phones']];
            }
        }
        return $out;
    }
    $out = [['STT', 'Website', 'Tên website', 'Kết quả', 'Email', 'Điện thoại', 'Mạng xã hội', 'Số trang đã đọc', 'Trang thấy email đầu tiên', 'Ngày kiểm tra', 'Ghi chú', 'Các trang đã đọc']];
    foreach ($items as $i => $it) {
        $em    = em_list($it);
        $out[] = [$i + 1, $it['site'], (string) $it['title'], EM_STATUS[$it['status']][0] ?? $it['status'], implode(', ', array_column($em, 'e')), (string) $it['phones'],
            str_replace("\n", ', ', (string) $it['socials']), (int) $it['pages'], $em[0]['src'] ?? '', lc_dt($it['checked_at']), (string) $it['note'], str_replace("\n", ' | ', (string) ($it['visited'] ?? ''))];
    }
    return $out;
}
