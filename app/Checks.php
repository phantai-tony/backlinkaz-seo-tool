<?php
/**
 * What the audit looks for. Each check says where the rule comes from:
 * "google" is a documented Google requirement or recommendation, "practice" is common SEO practice
 * that Google has not confirmed as a ranking factor. Reports show the difference.
 */
declare(strict_types=1);

final class Checks
{
    public const HIGH = 3;
    public const MED  = 2;
    public const LOW  = 1;

    /**
     * code => [severity, source, title, what to do] plus the details shown on the criteria page:
     * group, rule (exactly when the tool reports it), says (what the cited source says, paraphrased),
     * url (the source), limit (what this check cannot see). Sources were read on 23/11/2026.
     */
    public static function catalog(): array
    {
        $g = 'https://developers.google.com/search/docs/';
        return [
            'http_error' => [self::HIGH, 'google', 'Trang trả về lỗi 4xx/5xx', 'Sửa trang hoặc chuyển hướng 301 về trang đúng; gỡ link nội bộ trỏ tới trang này.',
                'group' => 'index', 'rule' => 'Mã trạng thái HTTP cuối cùng từ 400 trở lên. Mức Cao nếu URL nằm trong sitemap, Trung bình nếu chỉ tìm thấy qua link nội bộ (link hỏng).',
                'says' => 'Google bỏ qua nội dung của URL trả về 4xx (trừ 429); trang đã index sẽ bị gỡ. Với 5xx, Google giảm tốc độ thu thập và gỡ dần các URL lỗi kéo dài.',
                'url' => $g . 'crawling-indexing/http-network-errors', 'limit' => 'Kiểm tra từ máy chủ của công cụ; tường lửa có thể chặn công cụ nhưng vẫn cho Googlebot vào, hoặc ngược lại.'],
            'fetch_error' => [self::HIGH, 'google', 'Không tải được trang', 'Kiểm tra máy chủ, tường lửa, DNS và chứng chỉ SSL.',
                'group' => 'index', 'rule' => 'Không nhận được phản hồi: lỗi DNS, hết 15 giây chờ, lỗi SSL, hoặc chuyển hướng quá 10 lần.',
                'says' => 'Trang không tải được thì Google cũng không lấy được nội dung. Với robots.txt, Google xử lý lỗi DNS và lỗi mạng như lỗi máy chủ. Googlebot đi theo tối đa 10 lần chuyển hướng.',
                'url' => $g . 'crawling-indexing/http-network-errors', 'limit' => 'Một lần thử tại thời điểm quét; lỗi thoáng qua cũng bị ghi nhận.'],
            'blocked_robots' => [self::HIGH, 'google', 'Bị robots.txt chặn', 'Bỏ dòng Disallow nếu trang cần lên Google; nếu cố ý chặn thì gỡ URL khỏi sitemap.',
                'group' => 'index', 'rule' => 'Đọc robots.txt như Googlebot: chỉ dùng nhóm “googlebot” nếu có, không thì nhóm “*”; quy tắc khớp dài nhất thắng, bằng nhau thì Allow thắng. Mức Cao nếu URL nằm trong sitemap; Thấp nếu không (có thể cố ý).',
                'says' => 'Google chỉ áp dụng một nhóm user-agent cụ thể nhất, không gộp với nhóm “*”. Trang bị chặn thì Google không đọc được nội dung, kể cả thẻ noindex trên trang.',
                'url' => $g . 'crawling-indexing/robots/robots_txt', 'limit' => 'robots.txt trả về 5xx: Google tạm ngừng thu thập cả site, còn công cụ coi như không có giới hạn. Công cụ không kiểm tra các nhóm dành riêng cho Googlebot-Image hay Googlebot-News.'],
            'noindex' => [self::HIGH, 'google', 'Trang mang thẻ noindex', 'Gỡ noindex nếu trang cần lên Google; nếu cố ý thì gỡ URL khỏi sitemap.',
                'group' => 'index', 'rule' => 'Có quy tắc noindex hoặc none trong thẻ meta robots, meta googlebot, hoặc header X-Robots-Tag (không ghi tên bot, hoặc ghi googlebot). Mức Cao nếu URL nằm trong sitemap; Thấp nếu không (có thể cố ý).',
                'says' => 'Google gộp mọi quy tắc hạn chế từ thẻ chung và thẻ riêng cho Googlebot; “none” tương đương noindex, nofollow. Sitemap nên chỉ liệt kê URL bạn muốn xuất hiện trên Google.',
                'url' => $g . 'crawling-indexing/robots-meta-tag', 'limit' => 'Chỉ đọc HTML máy chủ trả về; noindex do JavaScript chèn sau khi tải trang không được phát hiện.'],
            'canonical_other' => [self::MED, 'google', 'Canonical trỏ sang trang khác', 'Nếu đây là trang chính, sửa canonical về chính nó. Nếu là bản trùng, gỡ khỏi sitemap.',
                'group' => 'index', 'rule' => 'Thẻ link rel=canonical trỏ tới URL khác URL đang xét (bỏ qua khác biệt http/https, www và dấu / cuối). Mức Trung bình nếu URL nằm trong sitemap; Thấp nếu không.',
                'says' => 'rel=canonical là tín hiệu mạnh, Google vẫn có thể chọn URL khác. Sitemap liệt kê URL khác với URL canonical là tín hiệu mâu thuẫn. Nên có canonical tự trỏ về chính trang.',
                'url' => $g . 'crawling-indexing/consolidate-duplicate-urls', 'limit' => 'Không đọc canonical trong header HTTP và không biết canonical Google thực sự chọn (cần Search Console).'],
            'canonical_http' => [self::MED, 'google', 'Canonical dùng http trong khi trang chạy https', 'Đổi canonical sang địa chỉ https.',
                'group' => 'index', 'rule' => 'Trang tải bằng https nhưng canonical trỏ tới bản http của cùng địa chỉ.',
                'says' => 'Google khuyến nghị dùng HTTPS cho URL canonical và mặc định ưu tiên HTTPS; không đưa bản HTTP vào sitemap hay hreflang.',
                'url' => $g . 'crawling-indexing/consolidate-duplicate-urls', 'limit' => ''],
            'redirect_in_map' => [self::MED, 'google', 'URL trong sitemap bị chuyển hướng', 'Thay bằng địa chỉ đích cuối cùng trả về 200.',
                'group' => 'index', 'rule' => 'URL lấy từ sitemap trả về chuyển hướng 3xx.',
                'says' => 'Sitemap nên chứa URL canonical bạn muốn xuất hiện trên Google. Tài liệu không nói riêng về URL chuyển hướng; tiêu chí này suy ra từ yêu cầu “chỉ liệt kê URL canonical”.',
                'url' => $g . 'crawling-indexing/sitemaps/build-sitemap', 'limit' => ''],
            'not_in_sitemap' => [self::LOW, 'google', 'Trang index được nhưng không có trong sitemap', 'Thêm vào sitemap nếu muốn trang xuất hiện trên Google.',
                'group' => 'links', 'rule' => 'Trang đủ điều kiện index, tìm thấy qua link nội bộ, nhưng không có trong sitemap mà công cụ đọc được.',
                'says' => 'Sitemap không bắt buộc. Đó là danh sách URL bạn muốn Google index, giúp Google phát hiện trang.',
                'url' => $g . 'crawling-indexing/sitemaps/build-sitemap', 'limit' => 'Công cụ đọc sitemap khai báo trong robots.txt, hoặc thử sitemap.xml, sitemap_index.xml, wp-sitemap.xml. Sitemap chỉ khai báo trong Search Console thì công cụ không thấy.'],
            'orphan' => [self::MED, 'google', 'Không có link nội bộ nào trỏ tới', 'Thêm link từ trang liên quan, dùng thẻ <a href> với chữ mô tả.',
                'group' => 'links', 'rule' => 'Trang đủ điều kiện index (trừ trang chủ) mà không trang nào đã quét có thẻ <a href> trỏ tới. Không chạy khi website chạm giới hạn số URL, vì lúc đó chưa quét hết.',
                'says' => 'Mọi trang quan trọng nên có link từ ít nhất một trang khác trên site. Google chủ yếu tìm trang mới qua link, và chỉ chắc chắn đi theo thẻ <a> có href.',
                'url' => $g . 'crawling-indexing/links-crawlable', 'limit' => 'Link có rel=nofollow và link do JavaScript tạo sau khi tải trang không được tính.'],
            'title_missing' => [self::MED, 'google', 'Thiếu thẻ title', 'Viết title riêng, mô tả đúng nội dung trang.',
                'group' => 'meta', 'rule' => 'Không có thẻ <title> trong <head>, hoặc thẻ rỗng.',
                'says' => 'Mỗi trang nên có title trong thẻ <title>, mô tả rõ và ngắn gọn nội dung riêng của trang.',
                'url' => $g . 'appearance/title-link', 'limit' => ''],
            'title_dup' => [self::MED, 'google', 'Title trùng với trang khác', 'Mỗi trang cần một title riêng.',
                'group' => 'meta', 'rule' => 'Hai trang index được trở lên có title giống hệt nhau.',
                'says' => 'Title giống nhau hoặc theo khuôn trên nhiều trang làm người dùng khó phân biệt các trang; title nên viết riêng theo nội dung từng trang.',
                'url' => $g . 'appearance/title-link', 'limit' => 'Chỉ bắt trùng hoàn toàn; title gần giống nhau (chỉ khác một chữ) không bị báo.'],
            'title_long' => [self::LOW, 'practice', 'Title dài hơn 60 ký tự', 'Đưa ý chính lên đầu để phần bị cắt không mất thông tin.',
                'group' => 'meta', 'rule' => 'Title dài hơn 60 ký tự (đếm theo ký tự Unicode).',
                'says' => 'Google không giới hạn độ dài title; title quá dài bị cắt theo chiều rộng màn hình. Mốc 60 ký tự là ước lượng của ngành SEO, không phải con số của Google.',
                'url' => $g . 'appearance/title-link', 'limit' => 'Google cắt theo chiều rộng hiển thị (pixel), nên số ký tự chỉ là ước lượng.'],
            'title_short' => [self::LOW, 'practice', 'Title ngắn hơn 20 ký tự', 'Bổ sung để người tìm biết trang nói về gì.',
                'group' => 'meta', 'rule' => 'Title có dưới 20 ký tự.',
                'says' => 'Google khuyên tránh title chung chung như “Home” hay “Profile”. Mốc 20 ký tự là quy ước của công cụ.',
                'url' => $g . 'appearance/title-link', 'limit' => 'Title ngắn nhưng rõ nghĩa (ví dụ tên thương hiệu trên trang chủ) vẫn bị báo.'],
            'desc_missing' => [self::LOW, 'google', 'Thiếu meta description', 'Viết mô tả cho các trang quan trọng trước, như trang chủ và trang nhiều lượt xem.',
                'group' => 'meta', 'rule' => 'Không có thẻ meta name=description, hoặc nội dung rỗng.',
                'says' => 'Đoạn mô tả trên kết quả chủ yếu lấy từ nội dung trang; Google chỉ dùng meta description khi thấy nó chính xác hơn. Nếu không viết được cho mọi trang, ưu tiên trang chủ và trang phổ biến.',
                'url' => $g . 'appearance/snippet', 'limit' => ''],
            'desc_dup' => [self::LOW, 'google', 'Meta description trùng với trang khác', 'Viết mô tả riêng theo nội dung từng trang.',
                'group' => 'meta', 'rule' => 'Hai trang index được trở lên có meta description giống hệt nhau.',
                'says' => 'Mô tả giống nhau hoặc gần giống nhau trên nhiều trang không giúp người dùng phân biệt trang. Trang chủ và trang tổng hợp có thể dùng mô tả chung cho cả site.',
                'url' => $g . 'appearance/snippet', 'limit' => 'Chỉ bắt trùng hoàn toàn.'],
            'desc_long' => [self::LOW, 'practice', 'Meta description dài hơn 160 ký tự', 'Đưa ý chính lên đầu.',
                'group' => 'meta', 'rule' => 'Meta description dài hơn 160 ký tự.',
                'says' => 'Google không giới hạn độ dài meta description; phần hiển thị bị cắt theo chiều rộng màn hình. Mốc 160 ký tự là ước lượng của ngành SEO.',
                'url' => $g . 'appearance/snippet', 'limit' => ''],
            'h1_missing' => [self::LOW, 'practice', 'Thiếu thẻ H1', 'Thêm một tiêu đề chính mô tả nội dung trang.',
                'group' => 'content', 'rule' => 'Trang không có thẻ <h1>.',
                'says' => 'Google không yêu cầu thứ tự heading và không đưa ra số heading lý tưởng; heading có thứ tự giúp người dùng trình đọc màn hình. Đây là thực hành ngành, không phải yêu cầu của Google.',
                'url' => $g . 'fundamentals/seo-starter-guide', 'limit' => ''],
            'h1_multiple' => [self::LOW, 'practice', 'Có nhiều hơn một thẻ H1', 'Không bắt buộc sửa. Nếu muốn cấu trúc gọn, giữ một H1 và dùng H2, H3 cho các mục.',
                'group' => 'content', 'rule' => 'Trang có từ hai thẻ <h1> trở lên.',
                'says' => 'Google không đưa ra số heading lý tưởng. Mục này chỉ để tham khảo, không ảnh hưởng điểm audit.',
                'url' => $g . 'fundamentals/seo-starter-guide', 'limit' => ''],
            'thin' => [self::LOW, 'practice', 'Nội dung chính dưới 300 từ', 'Xem trang có trả lời đủ câu hỏi của người tìm không. Không cần thêm chữ nếu trang đã đủ ý.',
                'group' => 'content', 'rule' => 'Đếm chữ trong <main>, hoặc <article>, hoặc <body>, sau khi bỏ menu, header, footer, form, aside và script. Dưới 300 thì báo.',
                'says' => 'Độ dài nội dung tự nó không ảnh hưởng thứ hạng và không có số từ lý tưởng. Mốc 300 là quy ước để lọc trang có thể thiếu thông tin, cần người xem lại.',
                'url' => $g . 'fundamentals/seo-starter-guide', 'limit' => 'Tiếng Việt được đếm theo âm tiết (mỗi khoảng trắng một từ). Trang công cụ, liên hệ, danh mục thường ngắn một cách hợp lý.'],
            'img_no_alt' => [self::LOW, 'google', 'Có ảnh thiếu thuộc tính alt', 'Thêm alt mô tả nội dung ảnh, viết tự nhiên, không nhồi từ khóa.',
                'group' => 'content', 'rule' => 'Có thẻ <img> không có thuộc tính alt. alt="" (rỗng) được coi là ảnh trang trí và không bị báo.',
                'says' => 'Alt là thuộc tính quan trọng nhất để Google hiểu ảnh; ảnh không có alt bị coi là cách làm kém.',
                'url' => $g . 'appearance/google-images', 'limit' => 'Ảnh nền CSS và ảnh do JavaScript chèn sau khi tải trang không được kiểm tra.'],
            'no_schema' => [self::LOW, 'practice', 'Không có dữ liệu có cấu trúc', 'Thêm JSON-LD phù hợp loại trang (Article, Product, Organization…).',
                'group' => 'content', 'rule' => 'Không tìm thấy JSON-LD có @type, cũng không có microdata itemtype của schema.org.',
                'says' => 'Google khuyến nghị JSON-LD. Dữ liệu có cấu trúc giúp trang đủ điều kiện hiện kết quả nâng cao nhưng không bảo đảm; Google không nói đây là yếu tố xếp hạng.',
                'url' => $g . 'appearance/structured-data/intro-structured-data', 'limit' => 'Không kiểm tra dữ liệu có hợp lệ hay đủ trường bắt buộc; dùng Rich Results Test của Google cho việc đó.'],
            'hreflang_no_self' => [self::MED, 'google', 'hreflang không tự tham chiếu', 'Thêm dòng hreflang trỏ về chính trang này.',
                'group' => 'intl', 'rule' => 'Trang có thẻ link hreflang nhưng không thẻ nào trỏ về chính URL của trang.',
                'says' => 'Mỗi phiên bản ngôn ngữ phải liệt kê chính nó và mọi phiên bản khác; các trang phải trỏ qua lại với nhau, nếu không Google bỏ qua chú thích.',
                'url' => $g . 'specialty/international/localized-versions', 'limit' => 'Chưa kiểm tra liên kết hai chiều giữa các phiên bản, và chưa đọc hreflang khai báo trong sitemap hoặc header HTTP.'],
            'hreflang_relative' => [self::MED, 'google', 'hreflang dùng địa chỉ không đầy đủ', 'Ghi địa chỉ đầy đủ, có https://.',
                'group' => 'intl', 'rule' => 'Có thẻ hreflang với href không bắt đầu bằng http:// hoặc https://.',
                'says' => 'URL trong hreflang phải đầy đủ, có giao thức; dạng /foo hoặc //example.com/foo không hợp lệ.',
                'url' => $g . 'specialty/international/localized-versions', 'limit' => ''],
            'slow' => [self::LOW, 'practice', 'Máy chủ trả HTML chậm hơn 2 giây', 'Kiểm tra cache trang, hosting và plugin nặng.',
                'group' => 'speed', 'rule' => 'Thời gian từ lúc gửi yêu cầu tới khi tải xong HTML, đo từ máy chủ của công cụ, lớn hơn 2 giây.',
                'says' => 'Mốc 2 giây là quy ước của công cụ. Để tham khảo, web.dev coi thời gian tới byte đầu tiên (TTFB) từ 0,8 giây trở xuống là tốt, và TTFB không phải chỉ số Core Web Vitals.',
                'url' => 'https://web.dev/articles/ttfb', 'limit' => 'Không phải Core Web Vitals và không phải trải nghiệm người dùng thật; một lần đo từ một vị trí. Dùng PageSpeed Insights để xem số liệu thật.'],
        ];
    }

    /** The groups the criteria page shows, in order. */
    public static function groups(): array
    {
        return ['index' => 'Khả năng index', 'links' => 'Sitemap và link nội bộ', 'meta' => 'Title và meta description', 'content' => 'Nội dung và cấu trúc trang', 'intl' => 'Đa ngôn ngữ (hreflang)', 'speed' => 'Tốc độ máy chủ'];
    }

    /**
     * Can this page be indexed, judging only by what the site itself sends?
     * Returns [indexable (bool), reason]. This is "eligible", not "indexed": only Search Console knows the second.
     */
    public static function indexability(array $p, string $url): array
    {
        if ($p['blocked']) {
            return [false, 'blocked_robots'];
        }
        if ($p['http_status'] === 0) {
            return [false, 'fetch_error'];
        }
        if ($p['http_status'] >= 400) {
            return [false, 'http_error'];
        }
        if ($p['redirected']) {
            return [false, 'redirect'];
        }
        if (!str_contains((string) $p['content_type'], 'html')) {
            return [false, 'not_html'];
        }
        if (self::hasNoindex((string) $p['robots_meta'])) {
            return [false, 'noindex'];
        }
        if ($p['canonical'] !== '' && self::same($p['canonical'], $url) === false) {
            return [false, 'canonical_other'];
        }
        return [true, ''];
    }

    /** True when one of the comma-separated rules is exactly noindex or none ("max-image-preview:none" is not). */
    public static function hasNoindex(string $rules): bool
    {
        foreach (explode(',', strtolower($rules)) as $r) {
            if (in_array(trim($r), ['noindex', 'none'], true)) {
                return true;
            }
        }
        return false;
    }

    public static function same(string $a, string $b): bool
    {
        $n = fn(string $u): string => rtrim(preg_replace('#^https?://(www\.)?#', '', strtolower(Http::clean($u))), '/');
        return $n($a) === $n($b);
    }

    /**
     * Issues that can be decided from the page alone: code => detail, or code => [detail, severity]
     * when the severity depends on whether the site asks Google to index the URL (it is in the sitemap).
     */
    public static function pageIssues(array $p, string $url, bool $inSitemap, bool $indexable, string $reason): array
    {
        $issues = [];
        $where  = $inSitemap ? 'URL có trong sitemap' : 'Không có trong sitemap, có thể cố ý';
        if ($reason === 'http_error') {
            $issues['http_error'] = ['HTTP ' . $p['http_status'] . ($inSitemap ? ', URL có trong sitemap' : ', tìm thấy qua link nội bộ'), $inSitemap ? self::HIGH : self::MED];
        } elseif ($reason === 'fetch_error') {
            $issues['fetch_error'] = '';
        } elseif ($reason === 'blocked_robots' || $reason === 'noindex') {
            $issues[$reason] = [$where, $inSitemap ? self::HIGH : self::LOW];
        } elseif ($reason === 'canonical_other') {
            $issues['canonical_other'] = [short($p['canonical'], 180) . ($inSitemap ? ' (URL có trong sitemap)' : ''), $inSitemap ? self::MED : self::LOW];
        }
        if ($reason === 'redirect' && $inSitemap) {
            $issues['redirect_in_map'] = short($p['final_url'], 200);
        }
        if (($p['canonical'] ?? '') !== '' && stripos((string) $p['final_url'], 'https://') === 0 && stripos($p['canonical'], 'http://') === 0 && self::same($p['canonical'], $url)) {
            $issues['canonical_http'] = short($p['canonical'], 200);
        }
        if (!$indexable) {
            return $issues;
        }
        $tl = mb_strlen($p['title']);
        $dl = mb_strlen($p['description']);
        if ($tl === 0) {
            $issues['title_missing'] = '';
        } elseif ($tl > 60) {
            $issues['title_long'] = $tl . ' ký tự';
        } elseif ($tl < 20) {
            $issues['title_short'] = $tl . ' ký tự';
        }
        if ($dl === 0) {
            $issues['desc_missing'] = '';
        } elseif ($dl > 160) {
            $issues['desc_long'] = $dl . ' ký tự';
        }
        if ($p['h1_count'] === 0) {
            $issues['h1_missing'] = '';
        } elseif ($p['h1_count'] > 1) {
            $issues['h1_multiple'] = $p['h1_count'] . ' thẻ H1';
        }
        if ($p['words'] < 300) {
            $issues['thin'] = $p['words'] . ' từ';
        }
        if ($p['schema_types'] === '') {
            $issues['no_schema'] = '';
        }
        if ($p['images_no_alt'] > 0) {
            $issues['img_no_alt'] = $p['images_no_alt'] . '/' . $p['images'] . ' ảnh';
        }
        if ($p['hreflang_count'] > 0 && !$p['hreflang_self']) {
            $issues['hreflang_no_self'] = '';
        }
        if (($p['hreflang_relative'] ?? 0) > 0) {
            $issues['hreflang_relative'] = $p['hreflang_relative'] . ' thẻ';
        }
        if (!$inSitemap) {
            $issues['not_in_sitemap'] = '';
        }
        if ($p['ms'] > 2000) {
            $issues['slow'] = round($p['ms'] / 1000, 1) . ' giây';
        }
        return $issues;
    }

    /** Checks that need the whole site: duplicate titles and descriptions, pages nobody links to. */
    public static function siteIssues(int $siteId): void
    {
        q("DELETE FROM issues WHERE site_id = ? AND code IN ('title_dup','desc_dup','orphan')", [$siteId]);
        foreach (['title' => 'title_dup', 'description' => 'desc_dup'] as $col => $code) {
            $dups = rows("SELECT $col AS v, COUNT(*) AS c FROM urls WHERE site_id = ? AND indexable = 1 AND $col IS NOT NULL AND $col <> '' GROUP BY $col HAVING COUNT(*) > 1", [$siteId]);
            foreach ($dups as $d) {
                foreach (rows("SELECT id FROM urls WHERE site_id = ? AND indexable = 1 AND $col = ?", [$siteId, $d['v']]) as $u) {
                    q('INSERT INTO issues (site_id, url_id, code, severity, detail) VALUES (?,?,?,?,?)', [$siteId, $u['id'], $code, self::catalog()[$code][0], $d['c'] . ' trang dùng chung']);
                }
            }
        }
        $site = row('SELECT home_url, max_urls FROM sites WHERE id = ?', [$siteId]);
        $home = (string) ($site['home_url'] ?? '');
        // At the URL limit the crawl stopped adding pages, so a page may have links from pages never read.
        if ((int) val('SELECT COUNT(*) FROM urls WHERE site_id = ?', [$siteId]) >= (int) ($site['max_urls'] ?? 0)) {
            return;
        }
        foreach (rows('SELECT id, url FROM urls WHERE site_id = ? AND indexable = 1 AND inlinks = 0 AND crawled_at IS NOT NULL', [$siteId]) as $u) {
            if (!self::same($u['url'], $home)) {
                q('INSERT INTO issues (site_id, url_id, code, severity, detail) VALUES (?,?,?,?,?)', [$siteId, $u['id'], 'orphan', self::catalog()['orphan'][0], '']);
            }
        }
    }

    /** One number for the report: share of crawled URLs without a high or medium issue that still counts. */
    public static function score(int $siteId): ?int
    {
        $total = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ? AND crawled_at IS NOT NULL', [$siteId]);
        if ($total === 0) {
            return null;
        }
        // Findings the team decided to leave as they are ("Không xử lý", with a reason) do not count against the site.
        $bad = (int) val("SELECT COUNT(DISTINCT i.url_id) FROM issues i LEFT JOIN marks mu ON mu.site_id = i.site_id AND mu.code = i.code AND mu.url_id = i.url_id LEFT JOIN marks mg ON mg.site_id = i.site_id AND mg.code = i.code AND mg.url_id = 0 WHERE i.site_id = ? AND i.severity >= ? AND COALESCE(mu.status, mg.status, 'open') <> 'skip'", [$siteId, self::MED]);
        return (int) round(100 * max(0, $total - $bad) / $total);
    }
}
