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
     * url (the source), limit (what this check cannot see). Sources were read on 23/11/2026 (v0.17.0 checks: 11/12/2026).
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

            /* ---------- v0.20.0: PageSpeed Insights (app/PageSpeed.php) ---------- */
            'cwv_poor' => [self::MED, 'google', 'Core Web Vitals kém (người dùng thật)', 'Xem mục "Nên sửa" của trang ở báo cáo Tốc độ: thường là ảnh đầu trang quá nặng, JavaScript chặn hiển thị, font, quảng cáo hoặc ảnh thiếu kích thước.',
                'group' => 'speed', 'rule' => 'Số liệu người dùng thật Chrome (CrUX, 28 ngày, bản điện thoại) của chính URL có ít nhất một chỉ số ở mức Kém: LCP > 4 giây, INP > 500 ms hoặc CLS > 0,25. Đo qua PageSpeed Insights cho các trang nhiều lượt nhấp nhất.',
                'says' => 'Core Web Vitals đo trải nghiệm tải trang, phản hồi và độ ổn định bố cục từ người dùng thật; hệ thống xếp hạng của Google có dùng các chỉ số này. Ngưỡng tốt: LCP ≤ 2,5 giây, INP ≤ 200 ms, CLS ≤ 0,1.',
                'url' => $g . 'appearance/core-web-vitals', 'limit' => 'Trang ít lượt truy cập không có số liệu người dùng thật của riêng URL; khi đó xem điểm đo phòng thí nghiệm (mục bên dưới).'],
            'cwv_needs' => [self::LOW, 'google', 'Core Web Vitals cần cải thiện (người dùng thật)', 'Xem mục "Nên sửa" của trang ở báo cáo Tốc độ, ưu tiên chỉ số đang ở mức Cần cải thiện.',
                'group' => 'speed', 'rule' => 'Số liệu người dùng thật của chính URL không có chỉ số Kém nhưng có ít nhất một chỉ số chưa đạt mức Tốt.',
                'says' => 'Ngưỡng tốt của Google: LCP ≤ 2,5 giây, INP ≤ 200 ms, CLS ≤ 0,1, tính ở phân vị 75 lượt xem trang.',
                'url' => $g . 'appearance/core-web-vitals', 'limit' => ''],
            'lab_slow' => [self::LOW, 'practice', 'Điểm PageSpeed (đo thử) dưới 50', 'Xem mục "Nên sửa" của trang ở báo cáo Tốc độ.',
                'group' => 'speed', 'rule' => 'URL chưa có số liệu người dùng thật riêng và điểm hiệu suất Lighthouse (bản điện thoại) dưới 50.',
                'says' => 'Điểm Lighthouse là đo thử trong điều kiện giả lập (máy yếu, mạng chậm), không phải chỉ số Google dùng để xếp hạng; dùng để tìm chỗ làm chậm trang khi chưa có số liệu thật.',
                'url' => 'https://developer.chrome.com/docs/lighthouse/performance/performance-scoring', 'limit' => 'Mỗi lần đo cho kết quả hơi khác nhau.'],

            /* ---------- v0.19.0 ---------- */
            'near_dup' => [self::LOW, 'google', 'Nội dung gần giống trang khác', 'Xem hai trang có trả lời cùng một ý định tìm kiếm không: nếu có, gộp về một trang (301 hoặc canonical); nếu không, viết lại phần chung cho khác biệt.',
                'group' => 'content', 'rule' => 'Hai trang index được (nội dung chính từ 100 từ) có dấu vân tay simhash 64 bit lệch nhau không quá 3 bit (khoảng trên 90% cụm 3 từ giống nhau), không tính trang đã trùng hoàn toàn.',
                'says' => 'Google tự xác định trang trùng dựa trên mức giống nhau của nội dung rồi chọn một bản đại diện; các trang na ná nhau chia nhau tín hiệu và lượt thu thập.',
                'url' => $g . 'crawling-indexing/consolidate-duplicate-urls', 'limit' => 'Trang mẫu (dịch vụ theo từng quận, huyện) thường gần giống nhau; chỉ đáng sửa khi trang không có thông tin riêng.'],
            'hreflang_no_return' => [self::MED, 'google', 'hreflang thiếu thẻ đáp lại', 'Trên trang được trỏ tới, thêm hreflang trỏ ngược về trang này (mỗi bản ngôn ngữ phải liệt kê đủ các bản còn lại).',
                'group' => 'intl', 'rule' => 'Trang A khai hreflang trỏ tới trang B (đã quét, trả 200) nhưng B không khai hreflang nào trỏ về A.',
                'says' => 'Nếu hai trang không trỏ hreflang qua lại cho nhau, Google bỏ qua các thẻ đó.',
                'url' => $g . 'specialty/international/localized-versions', 'limit' => 'Chỉ xét trang đích nằm trong số trang đã quét (cùng website).'],
            'hreflang_bad_target' => [self::MED, 'google', 'hreflang trỏ tới trang lỗi, chuyển hướng hoặc noindex', 'Sửa hreflang trỏ thẳng tới bản ngôn ngữ đang trả 200 và index được.',
                'group' => 'intl', 'rule' => 'hreflang trỏ tới URL đã quét mà URL đó trả 4xx/5xx, chuyển hướng, mang noindex hoặc canonical sang trang khác.',
                'says' => 'hreflang khai báo các bản ngôn ngữ thay thế; mỗi bản phải là trang index được thì Google mới dùng.',
                'url' => $g . 'specialty/international/localized-versions', 'limit' => ''],
            'schema_json_error' => [self::MED, 'google', 'JSON-LD không đọc được', 'Sửa lỗi cú pháp JSON (dấu phẩy, ngoặc, dấu nháy); kiểm tra lại bằng Rich Results Test.',
                'group' => 'content', 'rule' => 'Khối script type="application/ld+json" không phải JSON hợp lệ.',
                'says' => 'Dữ liệu có cấu trúc sai cú pháp thì Google không đọc được, trang mất cơ hội hiện kết quả nhiều định dạng.',
                'url' => $g . 'appearance/structured-data/intro-structured-data', 'limit' => ''],
            'schema_missing' => [self::MED, 'google', 'Schema thiếu trường bắt buộc', 'Bổ sung các trường bắt buộc được liệt kê (vd. Product cần offers, review hoặc aggregateRating; Offer cần price).',
                'group' => 'content', 'rule' => 'Khối JSON-LD thuộc loại có kết quả nhiều định dạng (Product, Review, AggregateRating, BreadcrumbList, FAQPage, Event, Recipe, VideoObject, JobPosting, LocalBusiness…) thiếu trường bắt buộc theo tài liệu Google.',
                'says' => 'Thiếu trường bắt buộc thì trang không đủ điều kiện hiện kết quả nhiều định dạng (sao đánh giá, giá, đường dẫn breadcrumb…).',
                'url' => SD_DOCS, 'limit' => 'Kiểm tra nhanh theo danh sách trường bắt buộc; Rich Results Test và báo cáo của Search Console là kết quả chính thức.'],
            'schema_recommended' => [self::LOW, 'google', 'Schema bài viết thiếu trường nên có', 'Thêm headline, image, datePublished, author cho Article / BlogPosting (đa số plugin SEO có tùy chọn này).',
                'group' => 'content', 'rule' => 'Article, NewsArticle hoặc BlogPosting thiếu một trong headline, image, datePublished, author.',
                'says' => 'Article không có trường bắt buộc; Google khuyên thêm các trường này để hiểu bài rõ hơn (tác giả, ngày đăng, ảnh).',
                'url' => $g . 'appearance/structured-data/article', 'limit' => ''],

            /* ---------- v0.18.0: link ra ngoài (app/ExtLinks.php) ---------- */
            'ext_dead_domain' => [self::MED, 'practice', 'Link ra ngoài tới tên miền đã chết', 'Gỡ link hoặc thay bằng nguồn khác còn sống. Nếu tên miền có giá trị (nhiều backlink, cùng chủ đề), kiểm tra ở Check tên miền hết hạn để cân nhắc mua lại.',
                'group' => 'ext', 'rule' => 'Trang có link (thẻ a) tới tên miền không còn máy chủ tên (NS) khi kiểm tra, đã hỏi lại lần hai để tránh lỗi DNS tạm thời.',
                'says' => 'Tên miền hết hạn ai cũng mua lại được và đặt nội dung bất kỳ (cờ bạc, spam…); link từ website của bạn khi đó trỏ tới nội dung xấu. Google không công bố đây là yếu tố xếp hạng; khuyên chỉ trỏ link tới nguồn đáng tin.',
                'url' => $g . 'crawling-indexing/links-crawlable', 'limit' => 'Tên miền không có NS cũng có thể đang chờ gia hạn hoặc cấu hình DNS sai; Check tên miền hết hạn cho kết quả chắc hơn.'],
            'ext_broken' => [self::LOW, 'practice', 'Link ra ngoài hỏng (404 / 410)', 'Thay bằng trang còn sống cùng nội dung, hoặc bản lưu trên archive.org; không còn nguồn thay thì gỡ link.',
                'group' => 'ext', 'rule' => 'Trang có link tới URL ngoài trả 404 / 410, hoặc tên máy chủ của URL không còn địa chỉ (tên miền vẫn còn). Mỗi lần quét kiểm tra tối đa 500 URL ngoài, ưu tiên URL được nhiều trang trỏ tới.',
                'says' => 'Link hỏng đưa người đọc tới trang lỗi, làm bài kém tin cậy. Google không xác nhận link ra ngoài hỏng ảnh hưởng thứ hạng. Bỏ qua mạng xã hội và website luôn chặn công cụ; lỗi 5xx, hết thời gian chờ được coi là tạm thời, không báo.',
                'url' => '', 'limit' => 'Website chặn công cụ (403, 429) không kết luận được.'],

            /* ---------- v0.17.0 ---------- */
            'nofollow_meta' => [self::MED, 'google', 'Trang mang chỉ thị nofollow', 'Gỡ nofollow khỏi thẻ meta robots / X-Robots-Tag nếu muốn Google đi theo link trên trang.',
                'group' => 'index', 'rule' => 'Trang index được nhưng thẻ meta robots, meta googlebot hoặc header X-Robots-Tag có nofollow.',
                'says' => 'nofollow nghĩa là Google không đi theo các link trên trang; thiếu nó thì Google có thể dùng link trên trang để tìm trang được trỏ tới.',
                'url' => $g . 'crawling-indexing/robots-meta-tag', 'limit' => 'Thường do plugin SEO đặt nhầm; có thể cố ý với trang đăng nhập, giỏ hàng.'],
            'nosnippet' => [self::LOW, 'google', 'Trang chặn đoạn trích (nosnippet)', 'Gỡ nosnippet hoặc max-snippet:0 nếu muốn Google hiện mô tả trang trên kết quả tìm kiếm.',
                'group' => 'index', 'rule' => 'Chỉ thị robots có nosnippet hoặc max-snippet:0.',
                'says' => 'nosnippet: không hiện đoạn chữ hay video xem trước trên kết quả tìm kiếm, và nội dung không được dùng trực tiếp cho AI Overviews, AI Mode. max-snippet:0 tương đương nosnippet.',
                'url' => $g . 'crawling-indexing/robots-meta-tag', 'limit' => ''],
            'canonical_missing' => [self::LOW, 'practice', 'Không khai báo canonical', 'Thêm thẻ canonical tự trỏ về chính trang (đa số plugin SEO làm sẵn).',
                'group' => 'index', 'rule' => 'Trang index được mà không có thẻ link rel=canonical và không có header Link canonical.',
                'says' => 'Google nói khai báo canonical không bắt buộc, không có thì Google tự chọn bản đại diện. Công cụ vẫn nhắc vì canonical tự trỏ giúp gom tín hiệu khi URL có tham số (utm, ?ref…).',
                'url' => $g . 'crawling-indexing/consolidate-duplicate-urls', 'limit' => ''],
            'canonical_bad' => [self::MED, 'practice', 'Canonical trỏ tới trang lỗi, bị chuyển hướng hoặc noindex', 'Sửa canonical trỏ thẳng tới trang đích đang trả 200 và index được.',
                'group' => 'index', 'rule' => 'Canonical trỏ sang một URL khác mà lần quét này đã đọc và URL đó trả 4xx/5xx, chuyển hướng, mang noindex hoặc bị robots.txt chặn.',
                'says' => 'Canonical là gợi ý bản đại diện; trỏ tới trang không index được thì gợi ý mâu thuẫn và Google có thể bỏ qua. Chuyển hướng vĩnh viễn được Google coi là tín hiệu canonical cho trang đích, nên trỏ thẳng tới đích cuối.',
                'url' => $g . 'crawling-indexing/consolidate-duplicate-urls', 'limit' => 'Chỉ xét được URL canonical nằm trong số trang đã quét.'],
            'canonical_multiple' => [self::MED, 'google', 'Khai báo nhiều canonical khác nhau', 'Giữ một canonical duy nhất (thẻ link hoặc header HTTP, không dùng cả hai với địa chỉ khác nhau).',
                'group' => 'index', 'rule' => 'Trang có từ hai canonical trỏ tới các địa chỉ khác nhau (nhiều thẻ link, hoặc thẻ link khác header HTTP).',
                'says' => 'Google khuyên chọn một cách khai báo, không trỏ cùng một trang tới các canonical khác nhau bằng các cách khác nhau, vì dễ sinh lỗi.',
                'url' => $g . 'crawling-indexing/consolidate-duplicate-urls', 'limit' => ''],
            'redirect_chain' => [self::MED, 'practice', 'Chuỗi chuyển hướng (từ 2 bước)', 'Cho URL đầu chuyển thẳng một bước tới đích cuối; sửa link nội bộ trỏ thẳng tới đích.',
                'group' => 'index', 'rule' => 'URL phải qua từ 2 lần chuyển hướng mới tới trang cuối.',
                'says' => 'Googlebot đi theo tối đa 10 lần chuyển hướng; mỗi bước thêm làm chậm trang và tốn lượt thu thập. Mốc 2 bước là quy ước của công cụ (giống Screaming Frog).',
                'url' => $g . 'crawling-indexing/http-network-errors', 'limit' => ''],
            'redirect_temp' => [self::LOW, 'google', 'Chuyển hướng tạm thời (302/303/307)', 'Nếu chuyển hẳn sang địa chỉ mới, đổi thành 301 hoặc 308.',
                'group' => 'index', 'rule' => 'Bước chuyển hướng đầu tiên của URL dùng mã 302, 303 hoặc 307.',
                'says' => 'Chuyển hướng vĩnh viễn (301, 308) là tín hiệu để trang đích thành bản đại diện; chuyển hướng tạm thời giữ URL cũ làm bản đại diện. Chỉ dùng vĩnh viễn khi chắc không đổi lại.',
                'url' => $g . 'crawling-indexing/301-redirects', 'limit' => 'Chuyển hướng tạm thời có thể cố ý (bảo trì, khuyến mãi ngắn ngày).'],
            'link_broken' => [self::MED, 'google', 'Có link nội bộ trỏ tới trang lỗi', 'Sửa hoặc gỡ các link trong danh sách; nếu trang đích đã chuyển, trỏ link tới địa chỉ mới.',
                'group' => 'links', 'rule' => 'Trang có link nội bộ (thẻ a, không nofollow) tới URL trả 4xx/5xx hoặc không tải được trong lần quét này. Báo ở trang chứa link, kèm vài địa chỉ hỏng. Không tính đường dẫn /cdn-cgi/ của Cloudflare (che email, kiểm tra bot).',
                'says' => 'Google bỏ qua nội dung của URL trả 4xx; link tới trang lỗi làm phí lượt thu thập và đưa người đọc tới trang hỏng.',
                'url' => $g . 'crawling-indexing/http-network-errors', 'limit' => 'Chỉ xét link tới các URL nằm trong số trang đã quét (giới hạn số URL của website).'],
            'link_redirect' => [self::LOW, 'practice', 'Có link nội bộ trỏ tới URL bị chuyển hướng', 'Đổi link trỏ thẳng tới địa chỉ đích cuối cùng.',
                'group' => 'links', 'rule' => 'Trang có link nội bộ tới URL đang chuyển hướng sang địa chỉ khác.',
                'says' => 'Link qua chuyển hướng vẫn hoạt động nhưng thêm một bước cho người đọc và Googlebot. Sửa link trỏ thẳng là thực hành phổ biến của các công cụ audit.',
                'url' => $g . 'crawling-indexing/301-redirects', 'limit' => ''],
            'deep_page' => [self::LOW, 'practice', 'Trang nằm sâu (từ 4 lần bấm từ trang chủ)', 'Đặt link tới trang từ trang chủ, chuyên mục hoặc bài liên quan để rút ngắn đường đi.',
                'group' => 'links', 'rule' => 'Đi theo link nội bộ từ trang chủ, cần ít nhất 4 lần bấm mới tới trang. Không xét khi website chạm giới hạn số URL.',
                'says' => 'Google cần link để tìm trang; mọi trang quan trọng nên có link từ ít nhất một trang khác. Mốc 4 lần bấm là quy ước của công cụ: trang càng sâu thường càng ít được thu thập và nhận ít sức mạnh link nội bộ.',
                'url' => $g . 'crawling-indexing/links-crawlable', 'limit' => 'Chỉ tính link trong HTML, không tính link do JavaScript tạo.'],
            'anchor_poor' => [self::LOW, 'google', 'Link nội bộ dùng chữ chung chung hoặc không có chữ', 'Viết chữ link mô tả trang đích (vd. "bảng giá hút bể phốt" thay cho "xem thêm"); link ảnh thì thêm alt.',
                'group' => 'links', 'rule' => 'Trang có link nội bộ với chữ như "xem thêm", "tại đây", "chi tiết", "read more", "click here"…, hoặc link không có chữ, không có alt ảnh, không có title.',
                'says' => 'Chữ link tốt là chữ mô tả, ngắn gọn, liên quan tới trang đích; "Click here", "Read more" là ví dụ chữ link kém. Với link ảnh, Google dùng alt của ảnh làm chữ link; link trống là kém.',
                'url' => $g . 'crawling-indexing/links-crawlable', 'limit' => 'Nút "Xem thêm" trong danh sách bài thường là do giao diện; ưu tiên sửa link trong nội dung bài.'],
            'nofollow_internal' => [self::LOW, 'google', 'Link nội bộ gắn nofollow', 'Bỏ rel="nofollow" khỏi link trỏ tới trang của chính website.',
                'group' => 'links', 'rule' => 'Trang có link tới trang cùng website mang rel="nofollow". Không tính link tới đường dẫn robots.txt đã chặn (ví dụ link affiliate /go/…): nofollow ở đó là cố ý.',
                'says' => 'Google khuyên chỉ dùng nofollow khi không tin nguồn được trỏ tới, không dùng tràn lan; link nội bộ không cần nofollow.',
                'url' => $g . 'crawling-indexing/links-crawlable', 'limit' => 'Link đăng nhập, giỏ hàng gắn nofollow là cố ý, không cần sửa.'],
            'desc_short' => [self::LOW, 'practice', 'Meta description ngắn hơn 70 ký tự', 'Viết mô tả đủ ý (thường 120–160 ký tự): trang có gì, vì sao nên bấm.',
                'group' => 'meta', 'rule' => 'Meta description có từ 1 tới 69 ký tự.',
                'says' => 'Google không đặt giới hạn độ dài mô tả. Mốc 70 ký tự là quy ước của công cụ: mô tả quá ngắn thường không đủ ý nên Google hay tự lấy đoạn khác trên trang.',
                'url' => $g . 'appearance/snippet', 'limit' => ''],
            'title_multiple' => [self::LOW, 'practice', 'Có nhiều thẻ title', 'Giữ một thẻ title trong phần head; thường do theme và plugin SEO cùng in title.',
                'group' => 'meta', 'rule' => 'Phần head có từ hai thẻ title.',
                'says' => 'HTML chỉ cho một thẻ title. Có nhiều thẻ thì không chắc Google lấy thẻ nào; đây là lỗi thường gặp khi theme và plugin SEO cùng in title.',
                'url' => $g . 'appearance/title-link', 'limit' => ''],
            'desc_multiple' => [self::LOW, 'practice', 'Có nhiều meta description', 'Giữ một meta description; tắt chức năng in mô tả trùng ở theme hoặc plugin.',
                'group' => 'meta', 'rule' => 'Trang có từ hai thẻ meta name="description".',
                'says' => 'Nhiều mô tả khiến không chắc Google dùng mô tả nào. Thường do hai plugin SEO cùng chạy.',
                'url' => $g . 'appearance/snippet', 'limit' => ''],
            'h1_dup' => [self::LOW, 'practice', 'H1 trùng với trang khác', 'Viết H1 riêng cho từng trang, nói rõ nội dung trang đó.',
                'group' => 'content', 'rule' => 'Từ hai trang index được trở lên dùng cùng một H1.',
                'says' => 'Google không có quy định về H1 trùng. Đây là thực hành phổ biến: H1 trùng thường cho thấy các trang na ná nhau hoặc giao diện in sẵn H1.',
                'url' => '', 'limit' => ''],
            'h2_missing' => [self::LOW, 'practice', 'Bài dài nhưng không có H2', 'Chia bài thành các mục có tiêu đề H2 để người đọc lướt nhanh.',
                'group' => 'content', 'rule' => 'Trang index được, nội dung chính từ 500 từ trở lên mà không có thẻ H2.',
                'says' => 'Tiêu đề mục giúp người đọc và trình đọc màn hình nắm cấu trúc bài. Google không xác nhận H2 là yếu tố xếp hạng.',
                'url' => 'https://web.dev/articles/headings-and-landmarks', 'limit' => ''],
            'heading_skip' => [self::LOW, 'practice', 'Tiêu đề nhảy cấp (vd. H2 rồi H4)', 'Dùng tiêu đề theo thứ tự: H1, rồi H2, rồi H3; không nhảy cấp chỉ để đổi cỡ chữ (dùng CSS).',
                'group' => 'content', 'rule' => 'Trong trang, một tiêu đề sâu hơn tiêu đề ngay trước nó từ 2 cấp trở lên.',
                'says' => 'Thứ tự tiêu đề liền mạch giúp người dùng trình đọc màn hình đi theo cấu trúc trang. Google không xác nhận đây là yếu tố xếp hạng.',
                'url' => 'https://web.dev/articles/headings-and-landmarks', 'limit' => 'Tiêu đề trong widget, footer cũng được tính.'],
            'dup_content' => [self::MED, 'google', 'Nội dung trùng hoàn toàn với trang khác', 'Giữ một trang, các trang còn lại chuyển hướng 301 hoặc đặt canonical về trang giữ lại.',
                'group' => 'content', 'rule' => 'Từ hai trang index được (nội dung chính từ 50 từ) có phần nội dung chính giống hệt nhau sau khi bỏ dấu, chữ hoa và khoảng trắng.',
                'says' => 'Google tự gom các trang trùng nội dung và chọn một bản đại diện; khai báo canonical giúp gom tín hiệu link về đúng trang và đỡ tốn lượt thu thập.',
                'url' => $g . 'crawling-indexing/consolidate-duplicate-urls', 'limit' => 'Chỉ bắt trùng hoàn toàn; trang gần giống nhau chưa xét.'],
            'url_upper' => [self::LOW, 'google', 'URL có chữ hoa', 'Dùng đường dẫn chữ thường; chuyển hướng 301 bản chữ hoa về bản chữ thường.',
                'group' => 'url', 'rule' => 'Đường dẫn của URL index được có chữ in hoa.',
                'says' => 'URL phân biệt chữ hoa, chữ thường: /APPLE và /apple là hai URL khác nhau. Nếu máy chủ coi như nhau, nên đưa về một kiểu chữ.',
                'url' => $g . 'crawling-indexing/url-structure', 'limit' => ''],
            'url_underscore' => [self::LOW, 'google', 'URL dùng dấu gạch dưới', 'Dùng gạch ngang (-) để ngăn cách từ trong đường dẫn.',
                'group' => 'url', 'rule' => 'Đường dẫn của URL index được có dấu _.',
                'says' => 'Google khuyên dùng gạch ngang thay gạch dưới để ngăn cách từ; gạch dưới thường bị đọc như nối liền hai từ.',
                'url' => $g . 'crawling-indexing/url-structure', 'limit' => 'Đổi URL đã có thứ hạng thì phải chuyển hướng 301; cân nhắc trước khi sửa trang cũ.'],
            'url_params' => [self::LOW, 'google', 'URL index được có tham số (?…)', 'Nếu tham số không đổi nội dung (utm, sắp xếp…), đặt canonical về bản không tham số và không link nội bộ tới bản có tham số.',
                'group' => 'url', 'rule' => 'URL index được có phần ?tham_số.',
                'says' => 'URL phức tạp, nhiều tham số dễ sinh nhiều URL gần trùng, phí lượt thu thập; nên bỏ tham số không làm đổi nội dung.',
                'url' => $g . 'crawling-indexing/url-structure', 'limit' => 'Trang lọc, phân trang dùng tham số có thể là cố ý.'],
            'url_long' => [self::LOW, 'practice', 'URL dài hơn 115 ký tự', 'Rút gọn đường dẫn, giữ vài từ chính.',
                'group' => 'url', 'rule' => 'URL index được dài hơn 115 ký tự.',
                'says' => 'Google khuyên URL đơn giản, dễ đọc. Mốc 115 ký tự là quy ước của công cụ (giống Screaming Frog).',
                'url' => $g . 'crawling-indexing/url-structure', 'limit' => ''],
            'url_nonascii' => [self::LOW, 'google', 'URL có ký tự chưa mã hóa (dấu tiếng Việt…)', 'Dùng đường dẫn không dấu, hoặc để link và sitemap ghi bản đã mã hóa phần trăm (%C3%A1…).',
                'group' => 'url', 'rule' => 'Địa chỉ trong link nội bộ hoặc sitemap có ký tự ngoài bảng ASCII chưa mã hóa.',
                'says' => 'Ký tự ngoài bảng ASCII trong URL phải được mã hóa phần trăm; dùng chữ của ngôn ngữ người đọc trong URL thì được.',
                'url' => $g . 'crawling-indexing/url-structure', 'limit' => ''],
            'hreflang_bad_code' => [self::MED, 'google', 'Mã hreflang không hợp lệ', 'Dùng mã ngôn ngữ ISO 639-1 (vi, en), có thể thêm vùng ISO 3166-1 (en-GB); không dùng mã vùng đứng một mình hay UK, EU.',
                'group' => 'intl', 'rule' => 'Giá trị hreflang không có dạng ngôn ngữ 2 chữ (+ vùng 2 chữ), hoặc dùng vùng EU, UN, UK.',
                'says' => 'Mã đầu là ngôn ngữ ISO 639-1, mã sau (không bắt buộc) là vùng ISO 3166-1 Alpha 2; không được ghi mã quốc gia một mình. Mã ngoài chuẩn như es-419 không được hỗ trợ; vùng EU, UN, UK bị bỏ qua.',
                'url' => $g . 'specialty/international/localized-versions', 'limit' => ''],
            'img_no_size' => [self::LOW, 'practice', 'Ảnh không khai báo width và height', 'Thêm width và height (hoặc aspect-ratio trong CSS) cho ảnh để trang không nhảy bố cục khi tải.',
                'group' => 'speed', 'rule' => 'Trang có thẻ img (trừ SVG, ảnh base64) thiếu width hoặc height.',
                'says' => 'Ảnh không có kích thước làm nội dung bị đẩy khi ảnh tải xong, làm tăng chỉ số CLS (một trong ba Core Web Vitals).',
                'url' => 'https://web.dev/articles/optimize-cls', 'limit' => 'Kích thước đặt bằng CSS (aspect-ratio) công cụ chưa thấy được.'],
            'img_heavy' => [self::LOW, 'practice', 'Ảnh nặng hơn 200 KB', 'Nén ảnh, đổi sang WebP/AVIF, cắt đúng kích thước hiển thị.',
                'group' => 'speed', 'rule' => 'Ảnh trên trang có dung lượng (header Content-Length) lớn hơn 200 KB. Mỗi lần quét đo tối đa 600 ảnh khác nhau, mỗi trang tối đa 12 ảnh mới.',
                'says' => 'Google khuyên tối ưu ảnh để trang tải nhanh. Mốc 200 KB là quy ước của công cụ.',
                'url' => $g . 'appearance/google-images', 'limit' => 'Ảnh không trả Content-Length (một số CDN) thì không đo được.'],
            'http_page' => [self::MED, 'google', 'Trang chạy http, không có HTTPS', 'Cài SSL và chuyển hướng 301 toàn bộ http sang https.',
                'group' => 'security', 'rule' => 'Trang index được có địa chỉ cuối cùng bắt đầu bằng http://.',
                'says' => 'Trang được phục vụ qua HTTPS là một phần của trải nghiệm trang mà hệ thống xếp hạng của Google xem xét.',
                'url' => $g . 'appearance/page-experience', 'limit' => ''],
            'mixed_content' => [self::MED, 'practice', 'Trang https tải tài nguyên http (mixed content)', 'Đổi các địa chỉ ảnh, script, CSS, iframe sang https (thường do link ảnh cũ trong bài).',
                'group' => 'security', 'rule' => 'Trang https có img, script, CSS, iframe, video, audio với địa chỉ http://.',
                'says' => 'Trình duyệt chặn script, CSS, iframe http trên trang https và tự nâng hoặc cảnh báo với ảnh, video; trang mất biểu tượng khóa an toàn.',
                'url' => 'https://web.dev/articles/what-is-mixed-content', 'limit' => ''],
            'insecure_form' => [self::MED, 'practice', 'Form gửi dữ liệu qua http', 'Đổi action của form sang https.',
                'group' => 'security', 'rule' => 'Trang https có form với action bắt đầu bằng http://.',
                'says' => 'Dữ liệu người dùng nhập bị gửi không mã hóa; Chrome cảnh báo trước khi gửi form không an toàn.',
                'url' => 'https://web.dev/articles/what-is-mixed-content', 'limit' => ''],
            'security_headers' => [self::LOW, 'practice', 'Thiếu header bảo mật', 'Thêm Strict-Transport-Security, X-Content-Type-Options: nosniff, X-Frame-Options (hoặc CSP frame-ancestors) ở cấu hình máy chủ hoặc plugin bảo mật.',
                'group' => 'security', 'rule' => 'Trang chủ (https) thiếu một trong các header: Strict-Transport-Security, X-Content-Type-Options, X-Frame-Options / CSP frame-ancestors. Chỉ báo ở trang chủ.',
                'says' => 'Các header này giúp trình duyệt luôn dùng HTTPS, không đoán sai loại tệp và không cho trang khác nhúng website. Không phải yếu tố xếp hạng của Google.',
                'url' => 'https://owasp.org/www-project-secure-headers/', 'limit' => ''],
            // v0.23.0
            'viewport_missing' => [self::MED, 'google', 'Thiếu thẻ viewport cho điện thoại', 'Thêm <meta name="viewport" content="width=device-width, initial-scale=1"> vào <head> (theme WordPress chuẩn đều có sẵn).',
                'group' => 'mobile', 'rule' => 'Trang index được không có thẻ meta viewport, hoặc thẻ không có width=device-width.',
                'says' => 'Google dùng bản điện thoại của trang để index và xếp hạng (mobile-first indexing). Không có viewport, trình duyệt điện thoại hiển thị trang như màn hình máy tính thu nhỏ, chữ rất bé.',
                'url' => $g . 'crawling-indexing/mobile/mobile-sites-mobile-first-indexing', 'limit' => 'Chỉ đọc HTML máy chủ trả về; viewport do JavaScript chèn không được tính.'],
            'social_meta' => [self::LOW, 'practice', 'Thiếu thẻ chia sẻ mạng xã hội (Open Graph)', 'Bật Open Graph trong plugin SEO (Rank Math, Yoast: mục Social) và đặt ảnh chia sẻ mặc định; ảnh nên 1200×630 px.',
                'group' => 'mobile', 'rule' => 'Trang index được thiếu một trong các thẻ og:title, og:description, og:image, hoặc og:image không phải địa chỉ đầy đủ (https://…). Chi tiết ghi thêm nếu thiếu twitter:card.',
                'says' => 'Facebook, Zalo, LinkedIn, X đọc Open Graph để tạo khung xem trước khi link được chia sẻ. Thiếu thẻ, link hiện không có ảnh hoặc lấy sai tiêu đề. Không phải yếu tố xếp hạng của Google.',
                'url' => 'https://ogp.me/', 'limit' => 'Không kiểm tra kích thước thật của ảnh chia sẻ.'],
            'img_legacy' => [self::LOW, 'practice', 'Ảnh lớn chưa dùng định dạng mới (WebP/AVIF)', 'Chuyển ảnh sang WebP hoặc AVIF (plugin nén ảnh, hoặc CDN tự chuyển theo trình duyệt).',
                'group' => 'speed', 'rule' => 'Ảnh trên trang từ 50 KB trở lên mà máy chủ vẫn trả JPEG, PNG, GIF hoặc BMP, dù công cụ đã báo nhận được WebP/AVIF (header Accept). Dùng cùng các ảnh đo dung lượng: tối đa 600 ảnh mỗi lần quét, 12 ảnh mới mỗi trang.',
                'says' => 'Google khuyên dùng định dạng ảnh hiện đại như WebP, AVIF: cùng chất lượng nhưng nhẹ hơn đáng kể so với JPEG, PNG, giúp trang tải nhanh hơn.',
                'url' => $g . 'appearance/google-images', 'limit' => 'Ảnh không trả Content-Length thì không đo được; ảnh nền CSS và ảnh JavaScript chèn sau không được kiểm tra.'],
            'soft_404' => [self::MED, 'google', 'Có thể là soft 404 (trang lỗi nhưng trả mã 200)', 'Trang đã mất thì cho trả 404 hoặc 410 (hoặc 301 về trang thay thế); trang còn dùng thì bổ sung nội dung thật.',
                'group' => 'index', 'rule' => 'Trang trả 200 và index được nhưng: thẻ body có class error404 (giao diện 404 của WordPress), hoặc title / H1 có cụm “not found”, “404”, “không tìm thấy”, “no encontrada”… và nội dung chính dưới 250 từ.',
                'says' => 'Trang báo không tồn tại nhưng trả mã 200 là soft 404. Google loại trang này khỏi kết quả và báo trong Search Console; người dùng và Googlebot đều nhận tín hiệu sai.',
                'url' => $g . 'crawling-indexing/http-network-errors', 'limit' => 'Đoán theo dấu hiệu; trang nói về lỗi 404 (bài hướng dẫn) có thể bị báo nhầm, khi đó chọn Không xử lý.'],
            'host_variants' => [self::MED, 'google', 'Các biến thể tên miền chưa về một địa chỉ', 'Chuyển hướng 301 http://, https://, có và không có www về đúng một địa chỉ trang chủ (ở máy chủ, Cloudflare hoặc plugin chuyển hướng).',
                'group' => 'index', 'rule' => 'Công cụ mở trang chủ ở 4 dạng http / https, có / không www. Báo khi một dạng trả 200 mà không chuyển về địa chỉ chính (bản sao toàn website), chuyển hướng bằng mã tạm thời (302/303/307), hoặc qua từ 3 bước. Dạng không có DNS hoặc không mở được cổng thì bỏ qua. Báo ở trang chủ.',
                'says' => 'Mỗi trang chỉ nên có một địa chỉ. Google khuyên chuyển hướng 301 về địa chỉ chính để gom tín hiệu và tránh nội dung trùng giữa http/https, www/không www.',
                'url' => $g . 'crawling-indexing/consolidate-duplicate-urls', 'limit' => 'Chỉ kiểm tra trang chủ; tường lửa hoặc CDN có thể trả công cụ khác với Googlebot.'],
            'lang_mismatch' => [self::LOW, 'practice', 'Thuộc tính lang không khớp hreflang', 'Đặt <html lang="…"> đúng ngôn ngữ của trang (WordPress: Cài đặt → Chung → Ngôn ngữ, hoặc cấu hình plugin đa ngôn ngữ cho từng bản).',
                'group' => 'intl', 'rule' => 'Trang có hreflang trỏ về chính nó (không tính x-default) nhưng thẻ html thiếu lang, hoặc ngôn ngữ trong lang khác ngôn ngữ của hreflang đó (so phần ngôn ngữ, bỏ vùng: en-US khớp en).',
                'says' => 'Google không dùng thuộc tính lang để xác định ngôn ngữ (dựa vào nội dung và hreflang), nhưng Bing dùng, và trình đọc màn hình cần lang để đọc đúng giọng. Lang sai thường do bản dịch dùng chung cấu hình bản gốc.',
                'url' => $g . 'specialty/international/localized-versions', 'limit' => ''],
            // v0.25.0: ảnh và tệp CSS / JavaScript không tải được
            'img_broken' => [self::MED, 'google', 'Có ảnh hỏng', 'Tải lại ảnh lên đúng địa chỉ, hoặc sửa hay gỡ thẻ ảnh trong bài (thường do ảnh bị xóa khỏi thư viện hoặc đổi tên miền).',
                'group' => 'speed', 'rule' => 'Ảnh trong thẻ <img> của trang index được trả 404 hoặc 410, hoặc tên máy chủ của ảnh không còn địa chỉ. Lỗi 5xx, 403 và hết giờ chờ không tính (có thể tạm thời hoặc do chặn công cụ). Dùng chung lượt đo ảnh: tối đa 600 ảnh mỗi lần quét, 12 ảnh mới mỗi trang.',
                'says' => 'Ảnh không tải được thì người đọc thấy ô trống và Google không thể index ảnh đó cho Google Hình ảnh.',
                'url' => $g . 'appearance/google-images', 'limit' => 'Ảnh nền CSS và ảnh do JavaScript chèn sau khi tải trang không được kiểm tra. Website quá nhiều ảnh thì phần vượt giới hạn không được đo.'],
            'res_broken' => [self::MED, 'google', 'Tệp CSS hoặc JavaScript không tải được', 'Sửa đường dẫn tệp trong giao diện hoặc plugin, hoặc gỡ dòng nạp tệp không còn dùng; xóa cache sau khi sửa.',
                'group' => 'speed', 'rule' => 'Tệp trong thẻ <link rel="stylesheet"> hoặc <script src> của trang index được trả 404 hoặc 410, hoặc tên máy chủ của tệp không còn địa chỉ. Mỗi tệp hỏi một lần mỗi lần quét, tối đa 300 tệp.',
                'says' => 'Google cần tải được CSS và JavaScript để dựng trang như người dùng thấy. Tệp hỏng có thể làm vỡ bố cục, mất chức năng, và làm chậm trang vì trình duyệt chờ tệp không tồn tại.',
                'url' => $g . 'crawling-indexing/javascript/javascript-seo-basics', 'limit' => 'Tệp do JavaScript nạp sau, font và tệp gọi từ trong CSS không được kiểm tra.'],
            // v0.24.0: khả năng tiếp cận (WCAG 2.2, phần đọc được từ HTML) và chính tả
            'a11y_zoom' => [self::LOW, 'practice', 'Chặn phóng to trên điện thoại', 'Bỏ user-scalable=no và maximum-scale khỏi thẻ viewport (hoặc đặt maximum-scale từ 2 trở lên).',
                'group' => 'a11y', 'rule' => 'Thẻ viewport có user-scalable=no / 0, hoặc maximum-scale nhỏ hơn 2. WCAG 2.2, tiêu chí 1.4.4 Resize Text (mức AA).',
                'says' => 'Người nhìn kém cần phóng to chữ tới 200% mà không mất nội dung. Chặn phóng to là lỗi tiếp cận thường gặp nhất trên điện thoại; không phải yếu tố xếp hạng.',
                'url' => 'https://www.w3.org/WAI/WCAG22/Understanding/resize-text.html', 'limit' => ''],
            'a11y_form_label' => [self::LOW, 'practice', 'Ô nhập liệu không có nhãn', 'Gắn <label for="…"> cho từng ô, hoặc thêm aria-label; form liên hệ của plugin thường có tùy chọn hiện nhãn.',
                'group' => 'a11y', 'rule' => 'Ô input (trừ hidden, submit, button, reset, image), select, textarea không có nhãn: không nằm trong <label>, không có <label for>, aria-label, aria-labelledby, title hay placeholder. Bỏ qua ô ẩn (aria-hidden, hidden, display:none, class hidden / honeypot). WCAG 2.2, tiêu chí 1.3.1 và 4.1.2 (mức A).',
                'says' => 'Trình đọc màn hình đọc nhãn để người khiếm thị biết ô cần nhập gì. Placeholder được chấp nhận ở đây nhưng biến mất khi gõ, nên nhãn hiện rõ vẫn tốt hơn.',
                'url' => 'https://www.w3.org/WAI/WCAG22/Understanding/name-role-value.html', 'limit' => 'Chỉ đọc HTML; ô do JavaScript tạo hoặc ẩn bằng CSS ngoài thẻ không được nhận ra.'],
            'a11y_button_name' => [self::LOW, 'practice', 'Nút không có tên đọc được', 'Thêm chữ trong nút, hoặc aria-label (ví dụ nút chỉ có biểu tượng: aria-label="Mở menu").',
                'group' => 'a11y', 'rule' => 'Thẻ <button>, phần tử role="button" hoặc input type="image" không có chữ, aria-label, aria-labelledby, title, ảnh có alt hay <title> trong SVG. WCAG 2.2, tiêu chí 4.1.2 Name, Role, Value (mức A).',
                'says' => 'Nút chỉ có biểu tượng (menu, tìm kiếm, đóng) mà không có tên thì trình đọc màn hình chỉ đọc “nút”, người dùng không biết bấm vào để làm gì.',
                'url' => 'https://www.w3.org/WAI/WCAG22/Understanding/name-role-value.html', 'limit' => 'Chỉ đọc HTML; biểu tượng chèn bằng CSS (font icon) không được coi là tên.'],
            'a11y_iframe_title' => [self::LOW, 'practice', 'Iframe không có tiêu đề', 'Thêm title mô tả nội dung khung nhúng, ví dụ title="Video giới thiệu", title="Bản đồ cửa hàng".',
                'group' => 'a11y', 'rule' => 'Thẻ <iframe> hiển thị (không aria-hidden, không rộng 0–1 px) thiếu title và aria-label. WCAG 2.2, tiêu chí 4.1.2 (mức A).',
                'says' => 'Trình đọc màn hình đọc title để người dùng biết khung nhúng chứa gì (video YouTube, bản đồ, form) trước khi vào trong.',
                'url' => 'https://www.w3.org/WAI/WCAG22/Understanding/name-role-value.html', 'limit' => ''],
            'a11y_lang' => [self::LOW, 'practice', 'Trang không khai báo ngôn ngữ (lang)', 'Thêm lang vào thẻ html, ví dụ <html lang="vi">; WordPress tự thêm theo Cài đặt → Chung → Ngôn ngữ của trang web.',
                'group' => 'a11y', 'rule' => 'Thẻ <html> không có thuộc tính lang (trang có hreflang đã được báo ở mục “Thuộc tính lang không khớp hreflang”). WCAG 2.2, tiêu chí 3.1.1 Language of Page (mức A).',
                'says' => 'Trình đọc màn hình dùng lang để đọc đúng giọng; trình duyệt dùng để dịch và gạch chân lỗi chính tả. Google không dùng lang để xác định ngôn ngữ.',
                'url' => 'https://www.w3.org/WAI/WCAG22/Understanding/language-of-page.html', 'limit' => ''],
            'a11y_tabindex' => [self::LOW, 'practice', 'Có tabindex lớn hơn 0', 'Bỏ tabindex dương; để thứ tự phím Tab theo thứ tự trong HTML (dùng tabindex="0" hoặc "-1" nếu cần).',
                'group' => 'a11y', 'rule' => 'Có phần tử mang tabindex lớn hơn 0. WCAG 2.2, tiêu chí 2.4.3 Focus Order (mức A).',
                'says' => 'Tabindex dương làm phím Tab nhảy lung tung, người dùng bàn phím mất dấu vị trí trên trang.',
                'url' => 'https://www.w3.org/WAI/WCAG22/Understanding/focus-order.html', 'limit' => ''],
            'spelling' => [self::LOW, 'google', 'Có thể sai chính tả ở title, mô tả hoặc H1', 'Sửa các từ trong danh sách; từ đúng (tên riêng, thuật ngữ) thì thêm vào danh sách bỏ qua ở Cài đặt.',
                'group' => 'meta', 'rule' => 'Từ trong title, meta description, H1 của trang index được không có trong từ điển Hunspell của ngôn ngữ trang (theo thuộc tính lang). Hiện kiểm tra tiếng Anh (en_US, en_GB) và tiếng Tây Ban Nha; trang tiếng Tây Ban Nha chấp nhận cả từ tiếng Anh. Bỏ qua: từ 1–2 chữ, viết tắt toàn chữ hoa, từ có chữ hoa giữa từ (cTrader), từ trong tên miền, từ xuất hiện ở từ 2 trang trở lên (tên sàn, thương hiệu), từ trong danh sách bỏ qua.',
                'says' => 'Trong bộ câu hỏi tự đánh giá nội dung hữu ích, Google hỏi nội dung có lỗi chính tả hay lỗi trình bày không. Lỗi ở title và mô tả hiện thẳng trên trang kết quả, ảnh hưởng tới lượt nhấp và độ tin cậy.',
                'url' => $g . 'fundamentals/creating-helpful-content', 'limit' => 'Cần từ điển trên VPS (apt install hunspell-en-us hunspell-en-gb hunspell-es). Không kiểm tra tiếng Việt. Không bắt lỗi dùng sai từ đúng chính tả; từ ghép hiếm có thể bị báo nhầm.'],
            // v0.26.0 (các nguồn của bản này đọc ngày 12/12/2026): phân trang
            'paged_canonical' => [self::MED, 'google', 'Trang phân trang đặt canonical về trang đầu', 'Cho mỗi trang trong chuỗi (trang 2, 3…) một canonical trỏ về chính nó; plugin SEO thường có sẵn tùy chọn này.',
                'group' => 'index', 'rule' => 'URL thuộc chuỗi phân trang (/page/N/, ?page=N… với N từ 2) có canonical trỏ về trang đầu của chuỗi. Ở các trang này, mục này thay cho mục “Canonical trỏ sang trang khác”.',
                'says' => 'Google khuyên không lấy trang đầu của chuỗi phân trang làm canonical cho cả chuỗi; mỗi trang nên có canonical riêng. Google cũng cho phép các trang trong chuỗi dùng chung title và mô tả, nên công cụ không báo trùng title, mô tả, H1 ở trang 2 trở đi.',
                'url' => $g . 'specialty/ecommerce/pagination-and-incremental-page-loading', 'limit' => 'Nhận chuỗi phân trang theo mẫu địa chỉ (/page/N/, /trang/N/, /comment-page-N/, ?page=N, ?paged=N, và /bài-viết/N/ khi có thẻ rel="prev" trỏ về phần trước); kiểu khác có thể không được nhận ra.'],
            // v0.26.0: robots.txt và sitemap, xét cả tệp (báo ở trang chủ)
            'robots_unreachable' => [self::HIGH, 'google', 'robots.txt trả lỗi máy chủ hoặc không tải được', 'Kiểm tra máy chủ, tường lửa và plugin bảo mật để /robots.txt trả mã 200 (hoặc 404 nếu website không dùng robots.txt).',
                'group' => 'crawl', 'rule' => 'Yêu cầu /robots.txt nhận mã 5xx, 429, hoặc không nhận được phản hồi. Báo ở trang chủ.',
                'says' => 'Với lỗi 5xx và 429, Google ngừng thu thập website trong 12 giờ đầu, sau đó dùng bản robots.txt đã lưu tối đa 30 ngày; chưa có bản lưu thì tiếp tục không thu thập. Lỗi DNS và lỗi mạng cũng làm Google ngừng thu thập cho tới khi hết lỗi. Lỗi 4xx (trừ 429) được coi như không có robots.txt.',
                'url' => $g . 'crawling-indexing/robots/robots_txt', 'limit' => 'Một lần thử từ máy chủ của công cụ; tường lửa có thể chặn công cụ nhưng vẫn cho Googlebot vào.'],
            'robots_block_all' => [self::HIGH, 'google', 'robots.txt chặn cả website', 'Bỏ dòng Disallow: / trong nhóm áp dụng cho Googlebot (thường còn sót từ lúc dựng web hoặc từ bản thử nghiệm).',
                'group' => 'crawl', 'rule' => 'Theo robots.txt, trang chủ bị chặn với Googlebot (nhóm “googlebot” nếu có, không thì nhóm “*”). Báo ở trang chủ.',
                'says' => 'Google hỏi robots.txt trước khi tải mỗi URL và bỏ qua URL bị chặn. Trang bị chặn thì Google không đọc được nội dung, kể cả thẻ noindex trên trang.',
                'url' => $g . 'crawling-indexing/robots/robots_txt', 'limit' => ''],
            'robots_syntax' => [self::LOW, 'google', 'robots.txt có dòng Google không dùng', 'Sửa lỗi gõ, đưa quy tắc xuống dưới một dòng User-agent, ghi địa chỉ sitemap đầy đủ. Muốn chặn index thì dùng thẻ noindex trên trang, không dùng Noindex trong robots.txt.',
                'group' => 'crawl', 'rule' => 'robots.txt có một trong các điểm: quy tắc Allow / Disallow đứng trước dòng User-agent đầu tiên; chỉ thị Noindex; dòng không nhận ra (thường do gõ sai, ví dụ “Disalow”); dòng Sitemap không ghi địa chỉ đầy đủ; tệp lớn hơn 500 KiB; tệp trả về trang HTML. Crawl-delay, Host, Clean-param không bị báo (dành cho công cụ tìm kiếm khác). Báo ở trang chủ.',
                'says' => 'Google chỉ hỗ trợ bốn trường user-agent, allow, disallow và sitemap; các trường khác (như crawl-delay) không được hỗ trợ. Địa chỉ sitemap phải đầy đủ, có giao thức và tên miền. Nội dung sau 500 KiB bị bỏ qua.',
                'url' => $g . 'crawling-indexing/robots/robots_txt', 'limit' => 'Công cụ không xét các nhóm dành riêng cho bot khác (Bingbot, GPTBot…).'],
            'res_blocked' => [self::MED, 'google', 'CSS hoặc JavaScript bị robots.txt chặn', 'Bỏ dòng Disallow đang chặn thư mục chứa CSS / JavaScript (thường là /wp-includes/, /wp-content/plugins/, /assets/), hoặc thêm dòng Allow cho các tệp .css và .js.',
                'group' => 'crawl', 'rule' => 'Tệp trong thẻ <link rel="stylesheet"> hoặc <script src> của trang index được nằm trên tên miền của website (kể cả tên miền con) và bị robots.txt của tên miền đó chặn với Googlebot. Mỗi lần quét đọc robots.txt của tối đa 5 tên miền con.',
                'says' => 'Googlebot hỏi robots.txt trước khi tải mỗi tệp. Google không dựng trang bằng JavaScript từ tệp bị chặn, nên có thể thấy trang thiếu nội dung hoặc khác với trang người dùng thấy.',
                'url' => $g . 'crawling-indexing/javascript/javascript-seo-basics', 'limit' => 'Tệp trên tên miền của bên thứ ba (CDN dùng chung, công cụ đo lường) và tệp do JavaScript nạp sau không được kiểm tra.'],
            'sitemap_missing' => [self::MED, 'google', 'Không tìm thấy sitemap', 'Bật sitemap XML trong plugin SEO (Rank Math, Yoast) hoặc dùng /wp-sitemap.xml của WordPress, rồi khai trong robots.txt và gửi ở Search Console.',
                'group' => 'crawl', 'rule' => 'robots.txt không khai sitemap nào, và công cụ không đọc được /sitemap.xml, /sitemap_index.xml, /wp-sitemap.xml. Báo ở trang chủ.',
                'says' => 'Sitemap là danh sách URL bạn muốn Google index, giúp Google tìm thấy trang. Có thể gửi qua Search Console, API, hoặc dòng Sitemap trong robots.txt; gửi sitemap chỉ là gợi ý, Google không cam kết dùng.',
                'url' => $g . 'crawling-indexing/sitemaps/build-sitemap', 'limit' => 'Sitemap đặt ở địa chỉ khác và chỉ gửi trong Search Console thì công cụ không thấy; khi đó chọn Không xử lý.'],
            'sitemap_not_declared' => [self::LOW, 'google', 'Sitemap chưa được khai trong robots.txt', 'Thêm dòng Sitemap: https://…/sitemap.xml (địa chỉ đầy đủ) vào robots.txt để mọi công cụ tìm kiếm tự tìm thấy.',
                'group' => 'crawl', 'rule' => 'Công cụ tìm thấy sitemap bằng cách thử các địa chỉ quen thuộc, còn robots.txt không có dòng Sitemap hợp lệ (hoặc website không có robots.txt). Không báo khi sitemap đã được gửi lên Search Console từ công cụ. Báo ở trang chủ.',
                'says' => 'Dòng Sitemap trong robots.txt là một trong các cách gửi sitemap cho Google, bên cạnh Search Console và API; có thể khai nhiều dòng.',
                'url' => $g . 'crawling-indexing/sitemaps/build-sitemap', 'limit' => 'Sitemap đã gửi tay trong Search Console thì Google vẫn đọc; mục này để các công cụ tìm kiếm khác cũng tìm thấy.'],
            'sitemap_error' => [self::MED, 'google', 'Tệp sitemap không đọc được', 'Sửa hoặc gỡ địa chỉ sitemap lỗi khỏi robots.txt và khỏi sitemap index; đối chiếu với báo cáo Sitemaps trong Search Console.',
                'group' => 'crawl', 'rule' => 'Một tệp sitemap được khai trong robots.txt hoặc trong sitemap index trả mã lỗi, trả về trang HTML, không đúng định dạng, hoặc không chứa URL nào. Báo ở trang chủ, kèm tên tệp.',
                'says' => 'Google nhận sitemap XML, RSS / Atom và tệp văn bản mỗi dòng một URL; sitemap HTML không gửi được.',
                'url' => $g . 'crawling-indexing/sitemaps/build-sitemap', 'limit' => 'Công cụ đọc tối đa 60 tệp sitemap và 8 MB đầu của mỗi tệp; không đọc URL trong sitemap dạng RSS / Atom.'],
            'sitemap_too_big' => [self::MED, 'google', 'Tệp sitemap vượt giới hạn', 'Chia thành nhiều tệp nhỏ hơn và gom bằng một sitemap index.',
                'group' => 'crawl', 'rule' => 'Một tệp sitemap có hơn 50.000 URL, hoặc lớn hơn 50 MB khi chưa nén. Báo ở trang chủ.',
                'says' => 'Mỗi sitemap giới hạn 50 MB chưa nén hoặc 50.000 URL; vượt thì phải chia thành nhiều sitemap, có thể gom bằng sitemap index.',
                'url' => $g . 'crawling-indexing/sitemaps/build-sitemap', 'limit' => 'Tệp lớn hơn 8 MB công cụ chỉ đọc phần đầu, nên dung lượng dựa vào header Content-Length nếu máy chủ gửi.'],
            'sitemap_foreign' => [self::LOW, 'google', 'Sitemap có URL thuộc tên miền khác', 'Gỡ các URL ngoài tên miền khỏi sitemap, trừ khi các website đó đã xác minh trong cùng tài khoản Search Console.',
                'group' => 'crawl', 'rule' => 'Sitemap liệt kê URL có tên miền khác tên miền của website (không tính khác biệt www). Báo ở trang chủ, kèm vài ví dụ.',
                'says' => 'Một sitemap có thể liệt kê URL của nhiều website khi các website đó đã xác minh trong Search Console. URL trong sitemap phải là địa chỉ đầy đủ, vì Google thu thập đúng địa chỉ được ghi.',
                'url' => $g . 'crawling-indexing/sitemaps/build-sitemap', 'limit' => 'Công cụ không biết các website đã xác minh chung trong Search Console hay chưa.'],
            'sitemap_lastmod' => [self::LOW, 'google', 'Ngày lastmod trong sitemap không đáng tin', 'Để lastmod là ngày sửa nội dung thật của từng trang, theo dạng 2026-12-11 hoặc 2026-12-11T08:30:00+07:00; không làm được thì bỏ thẻ lastmod.',
                'group' => 'crawl', 'rule' => 'Sitemap có lastmod sai định dạng W3C (có giờ mà thiếu múi giờ cũng là sai), lastmod ở tương lai, hoặc từ 20 URL trở lên mang cùng một lastmod có kèm giờ hay cùng là ngày hôm nay / hôm qua (dấu hiệu sitemap ghi giờ tạo tệp). Báo ở trang chủ.',
                'says' => 'lastmod phải theo định dạng W3C Datetime; có giờ thì phải kèm múi giờ, nếu không ngày bị coi là sai. Google chỉ dùng lastmod khi nó nhất quán và kiểm chứng được là đúng; priority và changefreq bị bỏ qua.',
                'url' => $g . 'crawling-indexing/sitemaps/build-sitemap', 'limit' => 'Website vừa đăng hàng loạt bài cùng lúc có thể bị báo nhầm ở dấu hiệu “cùng một lastmod”.'],
            // v0.26.0: so HTML gốc với trang đã dựng bằng Chrome (app/Render.php); chỉ chạy khi website bật “Dựng trang bằng Chrome”
            'js_content' => [self::LOW, 'google', 'Nhiều nội dung chỉ có sau khi chạy JavaScript', 'Đưa nội dung chính vào HTML máy chủ trả về (render phía máy chủ hoặc dựng sẵn), nhất là với trang cần xếp hạng.',
                'group' => 'js', 'rule' => 'Dựng trang bằng Chrome rồi đếm lại nội dung chính: bản đã dựng nhiều hơn HTML gốc ít nhất 100 từ và HTML gốc có dưới 75% số từ. Mức Trung bình khi HTML gốc có dưới một nửa.',
                'says' => 'Google xếp trang vào hàng chờ dựng rồi mới đọc nội dung do JavaScript tạo; trang có thể nằm trong hàng chờ vài giây hoặc lâu hơn. Google vẫn khuyên render phía máy chủ hoặc dựng sẵn vì không phải bot nào cũng chạy được JavaScript.',
                'url' => $g . 'crawling-indexing/javascript/javascript-seo-basics', 'limit' => 'Chỉ dựng các trang trong giới hạn “số trang dựng mỗi lần quét” của website. Công cụ không cuộn trang và không bấm nút, nên nội dung chỉ hiện khi cuộn hoặc bấm không được tính (Google cũng không bấm). Không tải ảnh, video, font, khung nhúng.'],
            'js_links' => [self::LOW, 'google', 'Link nội bộ chỉ có sau khi chạy JavaScript', 'Đặt các link quan trọng (menu, bài liên quan, phân trang) dưới dạng thẻ <a href> ngay trong HTML máy chủ trả về.',
                'group' => 'js', 'rule' => 'Sau khi dựng, trang có từ 3 link nội bộ (hoặc từ 20% số link nội bộ) không có trong HTML gốc. Mức Trung bình khi từ 5 link và hơn một nửa số link nội bộ do JavaScript tạo. Các link này được đưa vào sơ đồ link nội bộ và danh sách quét.',
                'says' => 'Google chỉ đi theo link là thẻ <a> có href; link do JavaScript chèn vẫn được đi theo sau khi dựng trang nếu đúng dạng đó. Bot không chạy JavaScript sẽ không thấy các link này.',
                'url' => $g . 'crawling-indexing/javascript/javascript-seo-basics', 'limit' => 'Link chỉ xuất hiện khi người dùng bấm hoặc rê chuột không được tính.'],
            'js_noindex' => [self::HIGH, 'google', 'JavaScript thêm noindex vào trang', 'Nếu trang cần lên Google: tìm đoạn script hoặc plugin chèn thẻ robots noindex và gỡ đi. Nếu cố ý (trang báo lỗi của ứng dụng một trang), chọn Không xử lý.',
                'group' => 'js', 'rule' => 'HTML gốc không có noindex, nhưng sau khi dựng thì thẻ meta robots có noindex hoặc none. Mức Cao nếu URL có trong sitemap, Trung bình nếu không.',
                'says' => 'JavaScript có thể thêm hoặc đổi thẻ meta robots, và Google làm theo thẻ thấy được sau khi dựng trang. Chiều ngược lại không chắc chạy: gặp noindex trong HTML gốc, Google có thể bỏ qua bước dựng, nên JavaScript không gỡ được noindex.',
                'url' => $g . 'crawling-indexing/javascript/javascript-seo-basics', 'limit' => ''],
            'js_canonical' => [self::MED, 'google', 'JavaScript đổi hoặc chèn canonical', 'Khai canonical ngay trong HTML máy chủ trả về; nếu buộc phải dùng JavaScript thì giữ đúng địa chỉ đã khai trong HTML.',
                'group' => 'js', 'rule' => 'Canonical sau khi dựng khác canonical trong HTML gốc (mức Trung bình), hoặc chỉ xuất hiện sau khi dựng (mức Thấp).',
                'says' => 'Google nói đặt canonical bằng JavaScript là làm được nhưng không khuyến khích; nếu dùng thì đặt cùng giá trị với HTML gốc, không đổi sang địa chỉ khác. Nhiều canonical mâu thuẫn có thể cho kết quả không mong muốn.',
                'url' => $g . 'crawling-indexing/javascript/javascript-seo-basics', 'limit' => ''],
            'js_meta' => [self::LOW, 'practice', 'JavaScript đổi title, mô tả hoặc H1', 'Đặt title, meta description và H1 đúng ngay trong HTML máy chủ trả về.',
                'group' => 'js', 'rule' => 'Title, meta description hoặc H1 đầu tiên sau khi dựng khác với HTML gốc, hoặc chỉ có sau khi dựng.',
                'says' => 'Google cho phép dùng JavaScript để đặt hoặc đổi title và meta description. Tuy vậy mạng xã hội và nhiều bot khác chỉ đọc HTML gốc, nên khung xem trước khi chia sẻ link lấy bản chưa đổi.',
                'url' => $g . 'crawling-indexing/javascript/javascript-seo-basics', 'limit' => 'Các mục kiểm tra title, mô tả, H1 khác của công cụ vẫn tính theo HTML gốc.'],
            'js_redirect' => [self::MED, 'google', 'Trang tự chuyển hướng bằng JavaScript', 'Thay bằng chuyển hướng 301 ở máy chủ; chỉ giữ chuyển hướng JavaScript khi không cấu hình được máy chủ.',
                'group' => 'js', 'rule' => 'Trang trả mã 200, nhưng khi dựng bằng Chrome thì tự chuyển sang địa chỉ khác (gán location, hoặc thẻ meta refresh).',
                'says' => 'Google khuyên dùng chuyển hướng phía máy chủ khi có thể, và chỉ dùng chuyển hướng JavaScript khi không làm được cách khác. Chuyển hướng JavaScript chỉ được nhận ra sau khi Google dựng trang, và có thể không bao giờ được thấy nếu việc dựng thất bại. Thẻ meta refresh tức thì được Google coi như chuyển hướng vĩnh viễn.',
                'url' => $g . 'crawling-indexing/301-redirects', 'limit' => 'Chuyển hướng hẹn giờ lâu hơn thời gian công cụ chờ (vài giây sau khi tải xong) không được phát hiện.'],
            'js_error' => [self::LOW, 'practice', 'Trang có lỗi JavaScript khi tải', 'Mở trang bằng Chrome, bấm F12 rồi vào Console để xem lỗi; sửa script hoặc gỡ plugin gây lỗi.',
                'group' => 'js', 'rule' => 'Khi dựng trang bằng Chrome có lỗi JavaScript không được xử lý (uncaught exception). Chi tiết ghi hai lỗi đầu.',
                'says' => 'Một lỗi JavaScript có thể làm dừng các đoạn script chạy sau nó, khiến nội dung hoặc chức năng không hiện ra với người dùng và với Google khi dựng trang. Không phải yếu tố xếp hạng trực tiếp.',
                'url' => $g . 'crawling-indexing/javascript/javascript-seo-basics', 'limit' => 'Công cụ không tải ảnh, video, font và khung nhúng khi dựng; script phụ thuộc các thứ đó có thể báo lỗi mà trình duyệt thật không gặp.'],
        ];
    }

    /** The groups the criteria page shows, in order. */
    public static function groups(): array
    {
        return ['index' => 'Khả năng index', 'crawl' => 'robots.txt và sitemap (cả tệp)', 'links' => 'Sitemap và link nội bộ', 'meta' => 'Title và meta description', 'content' => 'Nội dung và cấu trúc trang', 'url' => 'Địa chỉ URL', 'intl' => 'Đa ngôn ngữ (hreflang)', 'speed' => 'Tốc độ, ảnh và tệp tĩnh', 'security' => 'Bảo mật (HTTPS)', 'mobile' => 'Điện thoại và mạng xã hội', 'a11y' => 'Khả năng tiếp cận (WCAG)', 'js' => 'JavaScript (trang sau khi dựng bằng Chrome)', 'ext' => 'Link ra ngoài'];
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
        // Bỏ mã hóa phần trăm trước khi so: /b%C3%A0i/ và /bài/ là cùng một trang
        $n = fn(string $u): string => rtrim(preg_replace('#^https?://(www\.)?#', '', mb_strtolower(rawurldecode(Http::clean($u)))), '/');
        return $n($a) === $n($b);
    }

    /**
     * Issues that can be decided from the page alone: code => detail, or code => [detail, severity]
     * when the severity depends on whether the site asks Google to index the URL (it is in the sitemap).
     */
    public static function pageIssues(array $p, string $url, bool $inSitemap, bool $indexable, string $reason, bool $isHome = false): array
    {
        $issues = [];
        $where  = $inSitemap ? 'URL có trong sitemap' : 'Không có trong sitemap, có thể cố ý';
        // v0.26.0: trang 2 trở đi của một chuỗi phân trang. Các lỗi do chính việc phân trang sinh ra (title / mô tả theo khuôn của trang đầu,
        // không có trong sitemap, danh sách ngắn) không báo ở đây: sửa ở trang đầu là đủ, và Google cho phép chuỗi dùng chung title, mô tả.
        $paged  = (int) ($p['paged'] ?? 0);
        if ($reason === 'http_error') {
            $issues['http_error'] = ['HTTP ' . $p['http_status'] . ($inSitemap ? ', URL có trong sitemap' : ', tìm thấy qua link nội bộ'), $inSitemap ? self::HIGH : self::MED];
        } elseif ($reason === 'fetch_error') {
            $issues['fetch_error'] = '';
        } elseif ($reason === 'blocked_robots' || $reason === 'noindex') {
            $issues[$reason] = [$where, $inSitemap ? self::HIGH : self::LOW];
        } elseif ($reason === 'canonical_other') {
            // v0.26.0: trang 2, 3… của chuỗi phân trang canonical về trang đầu là lỗi riêng, Google nêu rõ không nên làm
            if ($paged >= 2 && self::same((string) $p['canonical'], Crawler::pagedBase($url))) {
                $issues['paged_canonical'] = 'Trang ' . $paged . ' của chuỗi, canonical về ' . short((string) (parse_url((string) $p['canonical'], PHP_URL_PATH) ?: '/'), 160);
            } else {
                $issues['canonical_other'] = [short($p['canonical'], 180) . ($inSitemap ? ' (URL có trong sitemap)' : ''), $inSitemap ? self::MED : self::LOW];
            }
        }
        if ($reason === 'redirect' && $inSitemap) {
            $issues['redirect_in_map'] = short($p['final_url'], 200);
        }
        if (($p['canonical'] ?? '') !== '' && stripos((string) $p['final_url'], 'https://') === 0 && stripos($p['canonical'], 'http://') === 0 && self::same($p['canonical'], $url)) {
            $issues['canonical_http'] = short($p['canonical'], 200);
        }
        // v0.17.0: chuyển hướng, canonical mâu thuẫn (xét cả trang không index được)
        if (($p['redirect_hops'] ?? 0) >= 2) {
            $issues['redirect_chain'] = $p['redirect_hops'] . ' bước → ' . short($p['final_url'], 160);
        }
        if (in_array($p['redirect_code'] ?? 0, [302, 303, 307], true)) {
            $issues['redirect_temp'] = 'HTTP ' . $p['redirect_code'] . ' → ' . short($p['final_url'], 160);
        }
        if (count($p['canonicals'] ?? []) > 1) {
            $issues['canonical_multiple'] = short(implode(' | ', $p['canonicals']), 240);
        }
        if ($isHome && !empty($p['sec_missing']) && $p['http_status'] === 200) {
            $issues['security_headers'] = 'Thiếu ' . implode(', ', $p['sec_missing']);
        }
        if (!$indexable) {
            return $issues;
        }
        $rules = array_map('trim', explode(',', strtolower((string) $p['robots_meta'])));
        if (in_array('nofollow', $rules, true) || in_array('none', $rules, true)) {
            $issues['nofollow_meta'] = short($p['robots_meta'], 120);
        }
        if (in_array('nosnippet', $rules, true) || in_array('max-snippet:0', $rules, true)) {
            $issues['nosnippet'] = short($p['robots_meta'], 120);
        }
        if (($p['canonical_count'] ?? 1) === 0 && ($p['canonical'] ?? '') === '') {
            $issues['canonical_missing'] = '';
        }
        if (($p['title_count'] ?? 0) > 1) {
            $issues['title_multiple'] = $p['title_count'] . ' thẻ title';
        }
        if (($p['desc_count'] ?? 0) > 1) {
            $issues['desc_multiple'] = $p['desc_count'] . ' thẻ description';
        }
        if ($p['words'] >= 500 && ($p['h2_count'] ?? 1) === 0) {
            $issues['h2_missing'] = $p['words'] . ' từ, 0 thẻ H2';
        }
        if (($p['heading_skip'] ?? '') !== '') {
            $issues['heading_skip'] = short($p['heading_skip'], 120);
        }
        $examples = fn(array $list, int $n = 3): string => implode('; ', array_map(fn($x) => short((string) $x, 70), array_slice($list, 0, $n))) . (count($list) > $n ? '…' : '');
        $generic  = $p['anchor_generic'] ?? [];
        $empty    = $p['anchor_empty'] ?? [];
        if ($generic || $empty) {
            $issues['anchor_poor'] = trim(($generic ? count($generic) . ' link chữ chung chung: ' . $examples($generic, 2) : '') . ($empty ? ($generic ? '. ' : '') . count($empty) . ' link không có chữ: ' . $examples($empty, 2) : ''));
        }
        if (($p['nofollow_internal'] ?? 0) > 0) {
            $issues['nofollow_internal'] = $p['nofollow_internal'] . ' link';
        }
        if (!empty($p['hreflang_bad'])) {
            $issues['hreflang_bad_code'] = short(implode(', ', array_unique($p['hreflang_bad'])), 200);
        }
        if (($p['img_no_size'] ?? 0) > 0) {
            $issues['img_no_size'] = $p['img_no_size'] . '/' . $p['images'] . ' ảnh';
        }
        if (!empty($p['img_heavy'])) {
            $issues['img_heavy'] = count($p['img_heavy']) . ' ảnh: ' . $examples($p['img_heavy'], 2);
        }
        if (stripos((string) $p['final_url'], 'http://') === 0) {
            $issues['http_page'] = '';
        }
        // v0.23.0
        if (array_key_exists('viewport', $p) && ($p['viewport'] === null || !preg_match('/width\s*=\s*device-width/i', (string) $p['viewport']))) {
            $issues['viewport_missing'] = $p['viewport'] === null ? 'Không có thẻ viewport' : 'content="' . short((string) $p['viewport'], 100) . '"';
        }
        if (isset($p['og'])) {
            $og   = $p['og'];
            $miss = array_values(array_filter(['og:title', 'og:description', 'og:image'], fn($k) => trim((string) ($og[$k] ?? '')) === ''));
            $rel  = trim((string) ($og['og:image'] ?? '')) !== '' && !preg_match('#^https?://#i', (string) $og['og:image']);
            if ($miss || $rel) {
                $issues['social_meta'] = trim(($miss ? 'Thiếu ' . implode(', ', $miss) : '') . ($rel ? ($miss ? '; ' : '') . 'og:image không phải địa chỉ đầy đủ' : '') . (($p['twitter_card'] ?? '') === '' ? '; thiếu twitter:card' : ''), '; ');
            }
        }
        if (!empty($p['img_broken'])) {
            $issues['img_broken'] = count($p['img_broken']) . ' ảnh: ' . $examples($p['img_broken'], 3);
        }
        if (!empty($p['res_broken'])) {
            $issues['res_broken'] = count($p['res_broken']) . ' tệp: ' . $examples($p['res_broken'], 3);
        }
        if (!empty($p['res_blocked'])) {
            $issues['res_blocked'] = count($p['res_blocked']) . ' tệp: ' . $examples($p['res_blocked'], 3);
        }
        if (!empty($p['img_legacy'])) {
            $issues['img_legacy'] = count($p['img_legacy']) . ' ảnh: ' . $examples($p['img_legacy'], 2);
        }
        if (($soft = self::softNotFound($p)) !== '') {
            $issues['soft_404'] = $soft;
        }
        // v0.24.0: khả năng tiếp cận
        if (isset($p['a11y'])) {
            $a = $p['a11y'];
            if ($a['zoom'] !== '') {
                $issues['a11y_zoom'] = 'content="' . short((string) $a['zoom'], 100) . '"';
            }
            if ($a['unlabeled']) {
                $issues['a11y_form_label'] = count($a['unlabeled']) . ' ô: ' . $examples($a['unlabeled'], 3);
            }
            if ($a['btn_noname'] > 0) {
                $issues['a11y_button_name'] = $a['btn_noname'] . ' nút';
            }
            if ($a['iframe_notitle'] > 0) {
                $issues['a11y_iframe_title'] = $a['iframe_notitle'] . ' iframe';
            }
            if ($a['tabindex_pos'] > 0) {
                $issues['a11y_tabindex'] = $a['tabindex_pos'] . ' phần tử';
            }
            if (trim((string) $p['lang']) === '' && ($p['hreflang_self_code'] ?? '') === '') {
                $issues['a11y_lang'] = '';
            }
        }
        if (($p['hreflang_self_code'] ?? '') !== '') {
            $want = explode('-', strtolower((string) $p['hreflang_self_code']))[0];
            $have = explode('-', strtolower(str_replace('_', '-', trim((string) $p['lang']))))[0];
            if ($have === '') {
                $issues['lang_mismatch'] = 'Thiếu lang; hreflang trỏ về chính trang: ' . $p['hreflang_self_code'];
            } elseif ($have !== $want) {
                $issues['lang_mismatch'] = 'lang="' . short((string) $p['lang'], 20) . '", hreflang trỏ về chính trang: ' . $p['hreflang_self_code'];
            }
        }
        if (!empty($p['mixed'])) {
            $issues['mixed_content'] = count($p['mixed']) . ' tài nguyên: ' . $examples($p['mixed'], 2);
        }
        if (($p['insecure_forms'] ?? 0) > 0) {
            $issues['insecure_form'] = $p['insecure_forms'] . ' form';
        }
        // Địa chỉ URL (xét chính URL đã quét, không tính tên miền)
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (preg_match('/[A-Z]/', (string) preg_replace('/%[0-9A-Fa-f]{2}/', '', $path))) {
            $issues['url_upper'] = short($path, 120);
        }
        if (str_contains($path, '_')) {
            $issues['url_underscore'] = short($path, 120);
        }
        if ((string) parse_url($url, PHP_URL_QUERY) !== '' && !($paged >= 2 && (string) parse_url(Crawler::pagedBase($url), PHP_URL_QUERY) === '')) {
            $issues['url_params'] = short('?' . parse_url($url, PHP_URL_QUERY), 120);
        }
        if (strlen($url) > 115) {
            $issues['url_long'] = strlen($url) . ' ký tự';
        }
        if (preg_match('/[^\x00-\x7F]/', $url)) {
            $issues['url_nonascii'] = short($path, 120);
        }
        $tl = mb_strlen($p['title']);
        $dl = mb_strlen($p['description']);
        if ($tl === 0) {
            $issues['title_missing'] = '';
        } elseif ($paged >= 2) {
            // độ dài title / mô tả của trang 2, 3… theo khuôn của trang đầu (thêm đuôi “- Page N”): đã báo ở trang đầu nếu có
        } elseif ($tl > 60) {
            $issues['title_long'] = $tl . ' ký tự';
        } elseif ($tl < 20) {
            $issues['title_short'] = $tl . ' ký tự';
        }
        if ($paged >= 2) {
            // xem ghi chú ở trên
        } elseif ($dl === 0) {
            $issues['desc_missing'] = '';
        } elseif ($dl > 160) {
            $issues['desc_long'] = $dl . ' ký tự';
        } elseif ($dl < 70) {
            $issues['desc_short'] = $dl . ' ký tự';
        }
        if ($p['h1_count'] === 0) {
            $issues['h1_missing'] = '';
        } elseif ($p['h1_count'] > 1) {
            $issues['h1_multiple'] = $p['h1_count'] . ' thẻ H1';
        }
        if ($p['words'] < 300 && $paged < 2) {
            $issues['thin'] = $p['words'] . ' từ';
        }
        if ($p['schema_types'] === '') {
            $issues['no_schema'] = '';
        }
        if (!empty($p['jsonld'])) {
            $sd = sd_check($p['jsonld']);
            if ($sd['json']) {
                $issues['schema_json_error'] = short(implode('; ', $sd['json']), 200);
            }
            if ($sd['missing']) {
                $issues['schema_missing'] = short(implode('; ', array_slice($sd['missing'], 0, 4)) . (count($sd['missing']) > 4 ? '…' : ''), 240);
            }
            if ($sd['recommended']) {
                $issues['schema_recommended'] = short(implode('; ', $sd['recommended']), 200);
            }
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
        if (!$inSitemap && $paged < 2) {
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
        q("DELETE FROM issues WHERE site_id = ? AND code IN ('title_dup','desc_dup','orphan','h1_dup','dup_content','link_broken','link_redirect','canonical_bad','deep_page','near_dup','hreflang_no_return','hreflang_bad_target','host_variants','spelling','" . implode("','", self::FILE_CODES) . "')", [$siteId]);
        self::linkIssues($siteId);
        // v0.24.0: chính tả title / mô tả / H1 (cần từ điển Hunspell trên máy chủ; không có thì bỏ qua)
        if (Spell::available()) {
            foreach (Spell::site($siteId, spell_ignore()) as $uid => $list) {
                self::add($siteId, $uid, 'spelling', implode('; ', array_map(fn($x) => $x[0] . ($x[1] !== '' ? ' → ' . $x[1] : '') . ' (' . $x[2] . ')', $list)));
            }
        }
        // v0.23.0: http/https, www/không www của trang chủ (4 lượt tải nhẹ mỗi lần quét)
        $site0 = row('SELECT home_url, crawl_files, gsc_sitemap_at FROM sites WHERE id = ?', [$siteId]) ?? [];
        $home0 = (string) ($site0['home_url'] ?? '');
        $hid   = $home0 !== '' ? (int) val('SELECT id FROM urls WHERE site_id = ? AND url_hash = ?', [$siteId, sha1(Http::clean($home0))]) : 0;
        if ($hid && ($hv = self::hostVariants($home0))) {
            self::add($siteId, $hid, 'host_variants', implode('; ', $hv));
        }
        // v0.26.0: robots.txt và các tệp sitemap (đã đọc ở đầu lần quét, không tải lại)
        if ($hid && ($files = json_decode((string) ($site0['crawl_files'] ?? ''), true))) {
            foreach (self::fileIssues($files, !empty($site0['gsc_sitemap_at'])) as $code => $detail) {
                self::add($siteId, $hid, $code, $detail);
            }
        }
        foreach (['title' => 'title_dup', 'description' => 'desc_dup', 'h1' => 'h1_dup'] as $col => $code) {
            // Trang 2, 3… của chuỗi phân trang không tính: Google cho phép chuỗi dùng chung title và mô tả (v0.26.0)
            $dups = rows("SELECT $col AS v, COUNT(*) AS c FROM urls WHERE site_id = ? AND indexable = 1 AND (paged IS NULL OR paged < 2) AND $col IS NOT NULL AND $col <> '' GROUP BY $col HAVING COUNT(*) > 1", [$siteId]);
            foreach ($dups as $d) {
                foreach (rows("SELECT id FROM urls WHERE site_id = ? AND indexable = 1 AND (paged IS NULL OR paged < 2) AND $col = ?", [$siteId, $d['v']]) as $u) {
                    q('INSERT INTO issues (site_id, url_id, code, severity, detail) VALUES (?,?,?,?,?)', [$siteId, $u['id'], $code, self::catalog()[$code][0], $d['c'] . ' trang dùng chung']);
                }
            }
        }
        // Nội dung chính trùng hoàn toàn (body_hash = sha1 của toàn bộ chữ đã bỏ dấu, chữ thường, gom khoảng trắng)
        foreach (rows("SELECT body_hash AS h, COUNT(*) AS c FROM urls WHERE site_id = ? AND indexable = 1 AND words >= 50 AND body_hash IS NOT NULL GROUP BY body_hash HAVING COUNT(*) > 1", [$siteId]) as $d) {
            $same = rows('SELECT id, url FROM urls WHERE site_id = ? AND indexable = 1 AND words >= 50 AND body_hash = ? ORDER BY LENGTH(url), id', [$siteId, $d['h']]);
            foreach ($same as $u) {
                $other = array_values(array_filter($same, fn($x) => $x['id'] !== $u['id']));
                self::add($siteId, (int) $u['id'], 'dup_content', 'Trùng với ' . short((string) parse_url((string) $other[0]['url'], PHP_URL_PATH), 120) . ($d['c'] > 2 ? ' và ' . ($d['c'] - 2) . ' trang khác' : ''));
            }
        }
        self::canonicalTargets($siteId);
        self::nearDuplicates($siteId);
        self::hreflangPairs($siteId);
        $site = row('SELECT home_url, max_urls FROM sites WHERE id = ?', [$siteId]);
        $home = (string) ($site['home_url'] ?? '');
        // At the URL limit the crawl stopped adding pages, so a page may have links from pages never read.
        if ((int) val('SELECT COUNT(*) FROM urls WHERE site_id = ?', [$siteId]) >= (int) ($site['max_urls'] ?? 0)) {
            q('UPDATE urls SET click_depth = NULL WHERE site_id = ?', [$siteId]);
            return;
        }
        self::clickDepth($siteId, $home);
        self::linkScore($siteId);
        foreach (rows('SELECT id, url FROM urls WHERE site_id = ? AND indexable = 1 AND inlinks = 0 AND crawled_at IS NOT NULL', [$siteId]) as $u) {
            if (!self::same($u['url'], $home)) {
                q('INSERT INTO issues (site_id, url_id, code, severity, detail) VALUES (?,?,?,?,?)', [$siteId, $u['id'], 'orphan', self::catalog()['orphan'][0], '']);
            }
        }
    }

    /** v0.26.0: các mã lỗi của robots.txt và tệp sitemap (báo ở trang chủ, tính lại ở cuối mỗi lần quét). */
    public const FILE_CODES = ['robots_unreachable', 'robots_block_all', 'robots_syntax', 'sitemap_missing', 'sitemap_not_declared', 'sitemap_error', 'sitemap_too_big', 'sitemap_foreign', 'sitemap_lastmod'];

    /**
     * Lỗi của robots.txt và các tệp sitemap từ kết quả đọc ở đầu lần quét (sites.crawl_files): mã => chi tiết.
     * $submitted: sitemap đã được gửi lên Search Console từ công cụ.
     */
    public static function fileIssues(array $f, bool $submitted = false): array
    {
        $out    = [];
        $r      = (array) ($f['robots'] ?? []);
        $s      = (array) ($f['sitemap'] ?? []);
        $status = (int) ($r['status'] ?? 200);
        $name   = fn(string $u): string => short((string) (parse_url($u, PHP_URL_PATH) ?: $u), 60);
        if ($status === 0 || $status === 429 || $status >= 500) {
            $out['robots_unreachable'] = $status ? 'HTTP ' . $status : 'Không nhận được phản hồi';
        }
        if (!empty($r['block_all'])) {
            $out['robots_block_all'] = 'Nhóm user-agent “' . ((string) ($r['group'] ?? '') ?: '*') . '” chặn trang chủ';
        }
        if (!empty($r['notes'])) {
            $out['robots_syntax'] = implode('. ', (array) $r['notes']);
        }
        $files = (array) ($s['files'] ?? []);
        $good  = array_filter($files, fn($x) => (int) $x['n'] > 0 || $x['kind'] === 'feed');
        $bad   = array_values(array_filter($files, fn($x) => $x['src'] !== 'guess' && $x['err'] !== ''));
        $big   = array_values(array_filter($files, fn($x) => ($x['big'] ?? '') !== ''));
        if ($bad) {
            $out['sitemap_error'] = count($bad) . ' tệp: ' . implode('; ', array_map(fn($x) => $name((string) $x['url']) . ' (' . $x['err'] . ')', array_slice($bad, 0, 3))) . (count($bad) > 3 ? '…' : '');
        } elseif (!$good) {
            $out['sitemap_missing'] = empty($r['found']) ? 'Website cũng không có robots.txt' : '';
        }
        if ($good && empty($s['declared']) && !$submitted) {
            $out['sitemap_not_declared'] = 'Tìm thấy ' . $name((string) array_values($good)[0]['url']) . (empty($r['found']) ? '; website không có robots.txt' : '');
        }
        if ($big) {
            $out['sitemap_too_big'] = implode('; ', array_map(fn($x) => $name((string) $x['url']) . ': ' . $x['big'], array_slice($big, 0, 3)));
        }
        if ((int) ($s['foreign'] ?? 0) > 0) {
            $out['sitemap_foreign'] = (int) $s['foreign'] . ' URL, ví dụ ' . implode('; ', (array) ($s['foreign_ex'] ?? []));
        }
        $lm    = (array) ($s['lastmod'] ?? []);
        $parts = [];
        if ((int) ($lm['bad'] ?? 0) > 0) {
            $parts[] = (int) $lm['bad'] . ' ngày sai định dạng (ví dụ ' . implode(', ', (array) ($lm['bad_ex'] ?? [])) . ')';
        }
        if ((int) ($lm['future'] ?? 0) > 0) {
            $parts[] = (int) $lm['future'] . ' ngày ở tương lai';
        }
        if ((string) ($lm['same'] ?? '') !== '') {
            $parts[] = (int) ($lm['same_n'] ?? 0) . ' URL trong một tệp cùng lastmod ' . $lm['same'];
        }
        if ($parts) {
            $out['sitemap_lastmod'] = implode('; ', $parts);
        }
        return $out;
    }

    /** Dấu hiệu trang 404 trả mã 200. Trả về chi tiết để báo, hoặc '' khi không có dấu hiệu. */
    public static function softNotFound(array $p): string
    {
        if (preg_match('/(^|\s)error404(\s|$)/', (string) ($p['body_class'] ?? ''))) {
            return 'Thẻ body có class error404 (giao diện trang 404 của WordPress)';
        }
        if ((int) ($p['words'] ?? 0) >= 250) {
            return '';
        }
        $re = '/\b404\b|not found|page (?:does not|doesn\'t) exist|nothing (?:was )?found|no encontrad[ao]|no existe|không tìm thấy|khong tim thay|không tồn tại|khong ton tai|introuvable|nicht gefunden|non trovat[ao]|não encontrad[ao]/iu';
        foreach (['title' => 'Title', 'h1' => 'H1'] as $k => $label) {
            $v = (string) ($p[$k] ?? '');
            if ($v !== '' && preg_match($re, $v)) {
                return $label . ': “' . short($v, 80) . '”, ' . (int) $p['words'] . ' từ';
            }
        }
        return '';
    }

    /**
     * Mở trang chủ ở 4 dạng (http/https × có/không www) và đánh giá: dạng nào trả 200 mà không về địa chỉ chính,
     * chuyển hướng tạm thời, hay qua nhiều bước. $fetch để kiểm thử; mặc định là Http::get.
     */
    public static function hostVariants(string $home, ?callable $fetch = null): array
    {
        $fetch ??= fn(string $u) => Http::get($u, 2048, 10);
        $p      = parse_url($home);
        $host   = strtolower((string) ($p['host'] ?? ''));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) {
            return [];
        }
        $port   = isset($p['port']) ? ':' . $p['port'] : '';
        $origin = fn(string $u): string => strtolower((string) parse_url($u, PHP_URL_SCHEME)) . '://' . strtolower((string) parse_url($u, PHP_URL_HOST)) . (parse_url($u, PHP_URL_PORT) ? ':' . parse_url($u, PHP_URL_PORT) : '');
        $main   = $fetch($home);
        if ((int) $main['status'] !== 200) {
            return [];
        }
        $canon = $origin((string) $main['url']);
        $bare  = preg_replace('/^www\./', '', $host);
        $out   = [];
        foreach (['http://' . $bare, 'http://www.' . $bare, 'https://' . $bare, 'https://www.' . $bare] as $o) {
            if ($o . $port === $canon) {
                continue;
            }
            $r = $fetch($o . $port . '/');
            if ((int) $r['status'] === 0 && !$r['chain']) {
                continue; // không có DNS hoặc không mở cổng: không ai vào được, không phải bản sao
            }
            $first = (int) ($r['chain'][0]['status'] ?? 0);
            $hops  = count($r['chain']);
            if ((int) $r['status'] === 200 && $origin((string) $r['url']) !== $canon) {
                $out[] = $o . ' trả 200, không chuyển về ' . $canon;
            } elseif (in_array($first, [302, 303, 307], true)) {
                $out[] = $o . ' chuyển hướng tạm thời ' . $first;
            } elseif ($hops >= 3) {
                $out[] = $o . ' qua ' . $hops . ' bước chuyển hướng';
            }
        }
        return $out;
    }

    private static function add(int $siteId, int $urlId, string $code, string $detail): void
    {
        q('INSERT INTO issues (site_id, url_id, code, severity, detail) VALUES (?,?,?,?,?)', [$siteId, $urlId, $code, self::catalog()[$code][0], short($detail, 250)]);
    }

    /** Lỗi tốc độ từ kết quả PageSpeed mới nhất (chạy sau mỗi lần quét và sau mỗi lượt đo). */
    public static function psiIssues(int $siteId): void
    {
        q("DELETE FROM issues WHERE site_id = ? AND code IN ('cwv_poor','cwv_needs','lab_slow')", [$siteId]);
        foreach (rows("SELECT p.* FROM psi p JOIN urls u ON u.id = p.url_id WHERE p.site_id = ? AND p.strategy = 'mobile' AND p.error = '' AND u.indexable = 1", [$siteId]) as $r) {
            $lv  = ps_field_level($r);
            $txt = 'LCP ' . ps_ms($r['f_lcp'] === null ? null : (int) $r['f_lcp']) . ', INP ' . ps_ms($r['f_inp'] === null ? null : (int) $r['f_inp']) . ', CLS ' . ps_cls($r['f_cls'] === null ? null : (float) $r['f_cls']) . ' (người dùng thật)';
            if ($lv === 'poor') {
                self::add($siteId, (int) $r['url_id'], 'cwv_poor', $txt);
            } elseif ($lv === 'needs') {
                self::add($siteId, (int) $r['url_id'], 'cwv_needs', $txt);
            } elseif ($lv === '' && $r['score'] !== null && (int) $r['score'] < 50) {
                self::add($siteId, (int) $r['url_id'], 'lab_slow', 'Điểm ' . (int) $r['score'] . '/100, LCP ' . ps_ms($r['lcp'] === null ? null : (int) $r['lcp']) . ', TBT ' . ps_ms($r['tbt'] === null ? null : (int) $r['tbt']) . ' (đo thử)');
            }
        }
    }

    /** Lỗi link ra ngoài (sau việc kiểm tra extlinks): báo ở trang chứa link. */
    public static function extIssues(int $siteId): void
    {
        q("DELETE FROM issues WHERE site_id = ? AND code IN ('ext_dead_domain','ext_broken')", [$siteId]);
        $rows = rows("SELECT r.from_id, l.url, l.domain, l.status, l.code FROM ext_refs r JOIN ext_links l ON l.id = r.ext_id WHERE r.site_id = ? AND l.status IN ('dead','broken') ORDER BY r.from_id, l.id", [$siteId]);
        $by   = [];
        foreach ($rows as $r) {
            $code = $r['status'] === 'dead' ? 'ext_dead_domain' : 'ext_broken';
            $by[$code][(int) $r['from_id']][] = $r['status'] === 'dead' ? (string) $r['domain'] : short(preg_replace('#^https?://(www\.)?#', '', (string) $r['url']), 70) . ' (' . ($r['code'] ?: 'không còn máy chủ') . ')';
        }
        foreach ($by as $code => $pages) {
            foreach ($pages as $from => $list) {
                $list = array_values(array_unique($list));
                self::add($siteId, $from, $code, count($list) . ' link: ' . implode('; ', array_slice($list, 0, 3)) . (count($list) > 3 ? '…' : ''));
            }
        }
    }

    /** Link nội bộ tới trang lỗi / trang chuyển hướng: báo ở trang chứa link (nơi cần sửa). */
    private static function linkIssues(int $siteId): void
    {
        $sql = 'SELECT l.from_id, t.url, t.http_status FROM url_links l JOIN urls t ON t.id = l.to_id JOIN urls f ON f.id = l.from_id
                WHERE l.site_id = ? AND f.crawled_at IS NOT NULL AND t.crawled_at IS NOT NULL AND %s ORDER BY l.from_id, t.id';
        $kinds = [
            'link_broken'   => '(t.http_status >= 400 OR t.http_status = 0)',
            'link_redirect' => "t.index_reason = 'redirect'",
        ];
        foreach ($kinds as $code => $where) {
            $by = [];
            foreach (rows(sprintf($sql, $where), [$siteId]) as $r) {
                $by[(int) $r['from_id']][] = short((string) (parse_url((string) $r['url'], PHP_URL_PATH) ?: '/'), 70) . ($code === 'link_broken' ? ' (' . ((int) $r['http_status'] ?: 'không tải được') . ')' : '');
            }
            foreach ($by as $from => $list) {
                self::add($siteId, $from, $code, count($list) . ' link: ' . implode('; ', array_slice($list, 0, 3)) . (count($list) > 3 ? '…' : ''));
            }
        }
    }

    /** Canonical trỏ sang trang khác mà trang đó lỗi, chuyển hướng, noindex hoặc bị chặn. */
    private static function canonicalTargets(int $siteId): void
    {
        $why = ['http_error' => 'trả lỗi', 'fetch_error' => 'không tải được', 'redirect' => 'bị chuyển hướng', 'noindex' => 'mang noindex', 'blocked_robots' => 'bị robots.txt chặn', 'canonical_other' => 'lại canonical sang trang khác'];
        foreach (rows("SELECT id, canonical FROM urls WHERE site_id = ? AND index_reason = 'canonical_other' AND canonical <> ''", [$siteId]) as $u) {
            $t = row('SELECT http_status, index_reason FROM urls WHERE site_id = ? AND url_hash = ? AND crawled_at IS NOT NULL', [$siteId, sha1(Http::clean((string) $u['canonical']))]);
            if ($t && isset($why[$t['index_reason']])) {
                self::add($siteId, (int) $u['id'], 'canonical_bad', short((string) $u['canonical'], 160) . ' ' . $why[$t['index_reason']] . ($t['index_reason'] === 'http_error' ? ' ' . $t['http_status'] : ''));
            }
        }
    }

    /**
     * Trang gần trùng: simhash lệch ≤ 3 bit. Chia 64 bit thành 4 đoạn 16 bit: hai dấu lệch ≤ 3 bit chắc chắn trùng nhau ít nhất một đoạn,
     * nên chỉ so các cặp chung đoạn (nhanh với vài nghìn trang).
     */
    private static function nearDuplicates(int $siteId): void
    {
        $pages = rows("SELECT id, url, simhash, body_hash FROM urls WHERE site_id = ? AND indexable = 1 AND simhash IS NOT NULL AND crawled_at IS NOT NULL", [$siteId]);
        $bands = [];
        foreach ($pages as $k => $p) {
            for ($b = 0; $b < 4; $b++) {
                $bands[$b . substr((string) $p['simhash'], $b * 4, 4)][] = $k;
            }
        }
        $pairs = [];
        foreach ($bands as $list) {
            if (count($list) < 2 || count($list) > 200) {
                continue; // đoạn chung quá nhiều trang thường là trang mẫu rất ngắn: bỏ để khỏi so quá nhiều
            }
            foreach ($list as $i => $a) {
                foreach (array_slice($list, $i + 1) as $b) {
                    $pa = $pages[$a];
                    $pb = $pages[$b];
                    if (isset($pairs[$a][$b]) || $pa['body_hash'] === $pb['body_hash']) {
                        continue;
                    }
                    $d = Crawler::hamming((string) $pa['simhash'], (string) $pb['simhash']);
                    if ($d <= 3) {
                        $pairs[$a][$b] = $pairs[$b][$a] = $d;
                    }
                }
            }
        }
        foreach ($pairs as $a => $others) {
            asort($others);
            $first = array_key_first($others);
            $pct   = (int) round(100 - $others[$first] / 64 * 100);
            self::add($siteId, (int) $pages[$a]['id'], 'near_dup', 'Giống ~' . $pct . '% ' . short((string) (parse_url((string) $pages[$first]['url'], PHP_URL_PATH) ?: '/'), 100) . (count($others) > 1 ? ' và ' . (count($others) - 1) . ' trang khác' : ''));
        }
    }

    /** hreflang: thẻ đáp lại và trang đích (chỉ xét trang đích đã quét). */
    private static function hreflangPairs(int $siteId): void
    {
        $links = rows('SELECT h.url_id, h.href_hash, h.lang FROM url_hreflang h JOIN urls u ON u.id = h.url_id WHERE h.site_id = ? AND u.crawled_at IS NOT NULL', [$siteId]);
        if (!$links) {
            return;
        }
        $byPage = [];
        foreach ($links as $l) {
            $byPage[(int) $l['url_id']][$l['href_hash']] = $l['lang'];
        }
        $info = [];
        foreach (rows('SELECT id, url, url_hash, http_status, index_reason, indexable FROM urls WHERE site_id = ? AND crawled_at IS NOT NULL', [$siteId]) as $u) {
            $info[$u['url_hash']] = $u;
        }
        $hashOf = array_column($info, 'url_hash', 'id');
        $why    = ['http_error' => 'trả lỗi', 'fetch_error' => 'không tải được', 'redirect' => 'bị chuyển hướng', 'noindex' => 'mang noindex', 'blocked_robots' => 'bị chặn', 'canonical_other' => 'canonical sang trang khác'];
        foreach ($byPage as $from => $targets) {
            $self = $hashOf[$from] ?? '';
            $bad  = [];
            $noRe = [];
            foreach ($targets as $hash => $lang) {
                if ($hash === $self || !isset($info[$hash])) {
                    continue;
                }
                $t = $info[$hash];
                if (!(int) $t['indexable']) {
                    $bad[] = $lang . ' → ' . short((string) (parse_url((string) $t['url'], PHP_URL_PATH) ?: '/'), 60) . ' ' . ($why[$t['index_reason']] ?? 'không index được');
                } elseif (!isset($byPage[(int) $t['id']][$self])) {
                    $noRe[] = $lang . ' → ' . short((string) (parse_url((string) $t['url'], PHP_URL_PATH) ?: '/'), 60);
                }
            }
            if ($bad) {
                self::add($siteId, $from, 'hreflang_bad_target', implode('; ', array_slice($bad, 0, 3)) . (count($bad) > 3 ? '…' : ''));
            }
            if ($noRe) {
                self::add($siteId, $from, 'hreflang_no_return', implode('; ', array_slice($noRe, 0, 3)) . (count($noRe) > 3 ? '…' : '') . ' không trỏ ngược lại');
            }
        }
    }

    /**
     * Sức mạnh link nội bộ (kiểu PageRank) của các trang index được, quy về thang 0–100 theo log (như Link Score của Screaming Frog).
     * Lưu vào urls.link_score; trang không index được = NULL.
     */
    private static function linkScore(int $siteId): void
    {
        q('UPDATE urls SET link_score = NULL WHERE site_id = ?', [$siteId]);
        $ids = array_map('intval', array_column(rows('SELECT id FROM urls WHERE site_id = ? AND indexable = 1 AND crawled_at IS NOT NULL', [$siteId]), 'id'));
        $n   = count($ids);
        if ($n < 2) {
            return;
        }
        $ok  = array_flip($ids);
        $out = [];
        foreach (rows('SELECT from_id, to_id FROM url_links WHERE site_id = ?', [$siteId]) as $l) {
            $f = (int) $l['from_id'];
            $t = (int) $l['to_id'];
            if (isset($ok[$f], $ok[$t]) && $f !== $t) {
                $out[$f][] = $t;
            }
        }
        $pr = array_fill_keys($ids, 1 / $n);
        for ($it = 0; $it < 25; $it++) {
            $next = array_fill_keys($ids, 0.15 / $n);
            $sink = 0.0;
            foreach ($pr as $id => $v) {
                if (empty($out[$id])) {
                    $sink += $v;
                    continue;
                }
                $share = 0.85 * $v / count($out[$id]);
                foreach ($out[$id] as $t) {
                    $next[$t] += $share;
                }
            }
            foreach ($next as $id => $v) {
                $next[$id] = $v + 0.85 * $sink / $n; // trang không có link đi: chia đều
            }
            $pr = $next;
        }
        $min = min($pr);
        $max = max($pr);
        $span = $max > $min ? log($max / $min) : 0;
        $by  = [];
        foreach ($pr as $id => $v) {
            $by[$span > 0 ? (int) round(100 * log($v / $min) / $span) : 100][] = $id;
        }
        foreach ($by as $score => $list) {
            foreach (array_chunk($list, 500) as $chunk) {
                q('UPDATE urls SET link_score = ' . (int) $score . ' WHERE id IN (' . implode(',', $chunk) . ')');
            }
        }
    }

    /** Số lần bấm từ trang chủ (đi theo link nội bộ), lưu vào urls.click_depth; báo trang index được từ 4 lần bấm. */
    private static function clickDepth(int $siteId, string $home): void
    {
        q('UPDATE urls SET click_depth = NULL WHERE site_id = ?', [$siteId]);
        $start = null;
        foreach (rows('SELECT id, url FROM urls WHERE site_id = ? AND crawled_at IS NOT NULL ORDER BY depth, id LIMIT 50', [$siteId]) as $u) {
            if (self::same((string) $u['url'], $home)) {
                $start = (int) $u['id'];
                break;
            }
        }
        if (!$start) {
            return;
        }
        $seen  = [$start => true];
        $level = [$start];
        for ($d = 0; $level && $d < 30; $d++) {
            foreach (array_chunk($level, 500) as $chunk) {
                q('UPDATE urls SET click_depth = ' . $d . ' WHERE id IN (' . implode(',', $chunk) . ')');
            }
            $next = [];
            foreach (array_chunk($level, 500) as $chunk) {
                foreach (rows('SELECT DISTINCT to_id FROM url_links WHERE site_id = ? AND from_id IN (' . implode(',', $chunk) . ')', [$siteId]) as $r) {
                    $to = (int) $r['to_id'];
                    if (!isset($seen[$to])) {
                        $seen[$to] = true;
                        $next[]    = $to;
                    }
                }
            }
            $level = $next;
        }
        foreach (rows('SELECT id, click_depth FROM urls WHERE site_id = ? AND indexable = 1 AND click_depth >= 4 AND (paged IS NULL OR paged < 2)', [$siteId]) as $u) {
            self::add($siteId, (int) $u['id'], 'deep_page', $u['click_depth'] . ' lần bấm từ trang chủ');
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
