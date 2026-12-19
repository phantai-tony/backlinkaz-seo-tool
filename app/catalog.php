<?php
/**
 * Danh mục công cụ: nhóm, tên, mô tả, trạng thái, biểu tượng, đường dẫn.
 * Menu bên trái, trang Tất cả công cụ, ô tìm kiếm và trang Tổng quan đều đọc từ đây:
 * thêm một công cụ mới = thêm một dòng vào tools(), đặt status 'soon' cho tới khi làm xong.
 *
 * Ngôn ngữ: chữ hiển thị lấy qua t(['vi' => …, 'en' => …]). Hiện chỉ bật tiếng Việt (lang()); khi có bản tiếng Anh,
 * điền 'en' và mở nút EN ở thanh trên cùng.
 */
declare(strict_types=1);

/** Ngôn ngữ giao diện. Chỉ 'vi' cho tới khi bản tiếng Anh xong. */
function lang(): string
{
    return 'vi';
}

/** Chữ theo ngôn ngữ đang dùng; thiếu bản dịch thì dùng tiếng Việt. */
function t(array|string $s): string
{
    return is_string($s) ? $s : (string) ($s[lang()] ?? $s['vi'] ?? '');
}

final class Catalog
{
    /** Màu của nhóm: [chữ / biểu tượng, nền nhạt]. */
    public const COLORS = [
        'ads'     => ['#c2410c', '#fdeee6'],
        'project' => ['#4338ca', '#eceafd'],
        'audit'   => ['#1e40af', '#e6edfd'],
        'index'   => ['#15803d', '#e7f4ec'],
        'kw'      => ['#6d28d9', '#f1ebfd'],
        'content' => ['#b45309', '#fdf1dc'],
        'domain'  => ['#0f766e', '#e0f2f1'],
        'customer'=> ['#be185d', '#fce7f3'],
        'report'  => ['#334766', '#eef1f6'],
    ];

    /** Đường vẽ của biểu tượng (SVG 24×24, nét). */
    public const ICONS = [
        'projects'   => 'M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM8 13h8M8 16.5h5',
        'check'      => 'M5 12.5l4.5 4.5L19 7.5',
        'refresh'    => 'M20 11a8 8 0 1 0-2.3 5.7M20 5v6h-6',
        'home'       => 'M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
        'tools'      => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
        'sites'      => 'M3 5h18v14H3zM3 9h18M8 5v4',
        'indexing'   => 'M12 4v12M7 11l5 5 5-5M5 20h14',
        'gsc'        => 'M4 19V5M4 19h16M8 16v-5M12 16V8M16 16v-3',
        'indexcheck' => 'M10.5 4.5a6 6 0 1 0 0 12 6 6 0 0 0 0-12zM15 15l5 5M8 10.5l1.8 1.8 3.2-3.4',
        'refdomain'  => 'M4 12a2 2 0 1 0 4 0 2 2 0 1 0-4 0M16 5a2 2 0 1 0 4 0 2 2 0 1 0-4 0M16 19a2 2 0 1 0 4 0 2 2 0 1 0-4 0M16.3 6.1L7.7 11M16.3 17.9L7.7 13',
        'linkcheck'  => 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
        'textlink'   => 'M4 6h16M4 12h10M4 18h7M17 15l2 2 3-4',
        'keywords'   => 'M4 7h10M4 12h16M4 17h8M18 5v4M16 7h4',
        'rank'       => 'M4 18l5-6 4 3 7-9M15 6h5v5',
        'brief'      => 'M6 3h9l4 4v14H6zM14 3v5h5M9 12h7M9 16h5',
        'optimize'   => 'M4 20l4-1 10-10-3-3L5 16zM13 7l3 3',
        'score'      => 'M12 3a9 9 0 1 0 9 9M12 12l6-6M15 3h6v6',
        'reports'    => 'M5 3h14v18H5zM9 8h6M9 12h6M9 16h3',
        'domaincheck'=> 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9M12 3C9.5 5.6 8.2 8.6 8.2 12s1.3 6.4 3.8 9',
        'domainwatch' => 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
        'waybackrestore' => 'M12 3a9 9 0 1 0 9 9M12 3v4M3.6 8.5h4.2M3 13h4.5M21 3l-6 6M21 3v5M21 3h-5M12 8v4l3 2',
        'domainharvest' => 'M10.5 4.5a6 6 0 1 0 0 12 6 6 0 0 0 0-12zM15 15l5 5M6.5 10.5h8M10.5 6.5c1.3 1.1 2 2.5 2 4s-.7 2.9-2 4M10.5 6.5c-1.3 1.1-2 2.5-2 4s.7 2.9 2 4',
        'backlinkimport'=> 'M12 15V4M8 8l4-4 4 4M5 14v5h14v-5',
        'emailfinder'   => 'M4 6h16v12H4zM4 7l8 6 8-6',
        'domainmetrics' => 'M4 20V11M10 20V4M16 20v-7M21 20H3',
        'adsrivals'     => 'M4 10v4h3l5 4V6L7 10zM15.5 9.5a3.5 3.5 0 0 1 0 5M18 7a7 7 0 0 1 0 10',
        'adswatch'      => 'M3 17l5-5 4 4 8-9M14 7h6v6',
        'sidefold'      => 'M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM9 4v16M16 10l-2 2 2 2',
        'mapscan'       => 'M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11zM12 7.6a2.4 2.4 0 1 0 0 4.8 2.4 2.4 0 0 0 0-4.8z',
        'settings'   => 'M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1',
        'help'       => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17.2v.1',
        'criteria'   => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17.2v.1',
        'search'     => 'M10.5 4.5a6 6 0 1 0 0 12 6 6 0 0 0 0-12zM15 15l5 5',
        'plus'       => 'M12 5v14M5 12h14',
        'menu'       => 'M4 7h16M4 12h16M4 17h16',
    ];

    public static function groups(): array
    {
        return [
            'ads'     => ['name' => ['vi' => 'Google ADS', 'en' => 'Google Ads'], 'desc' => ['vi' => 'Đối thủ đang chạy quảng cáo Google Ads trỏ về tên miền nào, ở nước nào, từ bao giờ']],
            'project' => ['name' => ['vi' => 'Quản lý dự án', 'en' => 'Projects'], 'desc' => ['vi' => 'Việc cần làm, content, từ khóa và chỉ số của từng dự án']],
            'audit'   => ['name' => ['vi' => 'Website & audit', 'en' => 'Website & audit'], 'desc' => ['vi' => 'Website của bạn có đủ điều kiện lên Google không, và vì sao']],
            'index'   => ['name' => ['vi' => 'Index & backlink', 'en' => 'Index & backlinks'], 'desc' => ['vi' => 'Backlink đã bàn giao có sống và lên Google chưa']],
            'kw'      => ['name' => ['vi' => 'Từ khóa', 'en' => 'Keywords'], 'desc' => ['vi' => 'Chọn từ khóa và theo dõi vị trí']],
            'content' => ['name' => ['vi' => 'Content', 'en' => 'Content'], 'desc' => ['vi' => 'Viết và tối ưu bài theo từ khóa']],
            'domain'  => ['name' => ['vi' => 'Tên miền', 'en' => 'Domains'], 'desc' => ['vi' => 'Tìm tên miền hết hạn để đăng ký']],
            'customer'=> ['name' => ['vi' => 'Khách hàng', 'en' => 'Customers'], 'desc' => ['vi' => 'Tìm thông tin liên hệ để chăm sóc khách hàng']],
            'report'  => ['name' => ['vi' => 'Báo cáo', 'en' => 'Reports'], 'desc' => ['vi' => 'Gửi kết quả cho khách']],
        ];
    }

    /**
     * Mọi công cụ, theo thứ tự hiện trong menu. status: live (dùng được), beta, soon (sắp ra mắt).
     * path: trang mở công cụ ('' khi chưa có). needs: 'lc' = cần quyền Check link & index (lc_allowed); 'gm' = cần quyền Quét Google Maps (gm_allowed).
     */
    public static function tools(): array
    {
        return [
            'projects'   => ['group' => 'project', 'status' => 'beta', 'path' => '/projects', 'name' => ['vi' => 'Dự án SEO', 'en' => 'SEO projects'],
                'desc' => ['vi' => 'Mỗi dự án một website: việc cần làm (có mẫu và việc lặp lại), danh sách content, từ khóa theo dõi thứ hạng hằng ngày, lượt nhấp và vị trí từ Search Console. Miễn phí.']],
            'sites'      => ['group' => 'audit', 'status' => 'live', 'path' => '/sites', 'name' => ['vi' => 'Website & audit', 'en' => 'Site audit'],
                'desc' => ['vi' => 'Quét toàn bộ website theo sitemap, 24 tiêu chí theo tài liệu Google, điểm audit, theo dõi lỗi đã xử lý.']],
            'indexing'   => ['group' => 'audit', 'status' => 'beta', 'path' => '/sites?go=indexing', 'name' => ['vi' => 'Nạp index', 'en' => 'Indexing'],
                'desc' => ['vi' => 'Danh sách URL Google chưa index kèm lý do, gửi lại sitemap, mở URL Inspection cho từng trang.']],
            'gsc'        => ['group' => 'audit', 'status' => 'beta', 'path' => '/google', 'name' => ['vi' => 'Search Console', 'en' => 'Search Console'],
                'desc' => ['vi' => 'Trạng thái index thật của từng URL và từ khóa website đang hiển thị trong 28 ngày.']],
            'linkcheck'  => ['group' => 'index', 'status' => 'live', 'path' => '/link-check', 'needs' => 'lc', 'name' => ['vi' => 'Check link & index', 'en' => 'Link & index checker'],
                'desc' => ['vi' => 'Dán danh sách link: mã trạng thái thật (200, 301, 404…), chuỗi chuyển hướng, thẻ noindex và Google đã index chưa (qua Serper); link báo cáo gửi khách.']],
            'textlink'   => ['group' => 'index', 'status' => 'soon', 'path' => '', 'name' => ['vi' => 'Check textlink', 'en' => 'Text link checker'],
                'desc' => ['vi' => 'Bài báo còn chứa link đúng URL của khách không, đúng anchor và dofollow không.']],
            'keywords'   => ['group' => 'kw', 'status' => 'live', 'path' => '/sites?go=keywords', 'name' => ['vi' => 'Kế hoạch từ khóa', 'en' => 'Keyword plan'],
                'desc' => ['vi' => 'Nhập file Google Ads Keyword Planner, đối chiếu với title và H1 để tìm từ khóa chưa có trang.']],
            'rank'       => ['group' => 'kw', 'status' => 'soon', 'path' => '', 'name' => ['vi' => 'Theo dõi thứ hạng', 'en' => 'Rank tracker'],
                'desc' => ['vi' => 'Vị trí của từ khóa trên Google theo ngày, cho website của bạn và đối thủ.']],
            'brief'      => ['group' => 'content', 'status' => 'soon', 'path' => '', 'name' => ['vi' => 'Dàn ý bài SEO', 'en' => 'SEO brief'],
                'desc' => ['vi' => 'Dàn ý theo từ khóa chính và ý định tìm kiếm, gồm các ý mà trang đứng đầu đang có.']],
            'optimize'   => ['group' => 'content', 'status' => 'live', 'path' => '/content', 'needs' => 'lc', 'name' => ['vi' => 'Tối ưu content', 'en' => 'Content optimizer'],
                'desc' => ['vi' => 'So bài đã đăng với 10 trang đứng đầu Google: từ khóa chính ở title / H1 / đoạn đầu, cụm từ và câu hỏi còn thiếu, dàn ý đối thủ.']],
            'score'      => ['group' => 'content', 'status' => 'live', 'path' => '/content', 'needs' => 'lc', 'name' => ['vi' => 'Chấm điểm theo từ khóa', 'en' => 'Content score'],
                'desc' => ['vi' => 'So bài với các trang đứng đầu: chủ đề con, thực thể, độ dài, câu hỏi còn thiếu.']],
            'domaincheck'=> ['group' => 'domain', 'status' => 'live', 'path' => '/domain-check', 'name' => ['vi' => 'Check tên miền hết hạn', 'en' => 'Expired domain checker'],
                'desc' => ['vi' => 'Dán danh sách tên miền, tra RDAP / WHOIS miễn phí: tên nào đăng ký được, đã hết hạn, sắp bị xóa, ngày đăng ký và hết hạn.']],
            'refdomain'  => ['group' => 'domain', 'status' => 'live', 'path' => '/refdomains', 'name' => ['vi' => 'Check ref domain', 'en' => 'Referring domains'],
                'desc' => ['vi' => 'Ước tính số website thật trỏ link về (RD chất lượng) và điểm uy tín của bất kỳ tên miền nào, từ dữ liệu mở Common Crawl, miễn phí.']],
            'domainmetrics' => ['group' => 'domain', 'status' => 'live', 'path' => '/domain-metrics', 'name' => ['vi' => 'Phân tích tên miền', 'en' => 'Domain metrics'],
                'desc' => ['vi' => 'Dán danh sách tên miền đối thủ, lấy số ref domain, backlink, điểm uy tín và traffic tự nhiên ước tính từ SE Ranking (cần API key).']],
            'domainwatch' => ['group' => 'domain', 'status' => 'live', 'path' => '/domain-watch', 'name' => ['vi' => 'Domain theo dõi', 'en' => 'Domain watchlist'],
                'desc' => ['vi' => 'Xếp các tên miền có chỉ số tốt vào từng lô theo dõi (Sport, Finance…), kèm ghi chú; tự tra lại để biết tên nào sắp hết hạn, đã hết hạn, sắp bị xóa hoặc đăng ký được.']],
            'waybackrestore' => ['group' => 'domain', 'status' => 'live', 'path' => '/wayback-restore', 'name' => ['vi' => 'Khôi phục web từ Wayback', 'en' => 'Wayback site restore'],
                'desc' => ['vi' => 'Tải lại website cũ của tên miền từ Wayback Machine tại thời điểm chọn: gói HTML tĩnh giữ giao diện, đường dẫn cũ và file nhập WordPress.']],
            'domainharvest' => ['group' => 'domain', 'status' => 'live', 'path' => '/domain-check?new=site', 'name' => ['vi' => 'Quét domain từ website', 'en' => 'Outbound domain finder'],
                'desc' => ['vi' => 'Quét một website (hoặc bản lưu Wayback khi website đã chết), gom mọi tên miền nó trỏ link ra rồi check hết hạn.']],
            'backlinkimport'=> ['group' => 'domain', 'status' => 'live', 'path' => '/domain-check?new=import', 'name' => ['vi' => 'Nhập file backlink', 'en' => 'Backlink file import'],
                'desc' => ['vi' => 'Tải file backlink xuất từ Ahrefs, Semrush, Majestic, Search Console: lấy các tên miền trỏ link và check hết hạn.']],
            'adsrivals'  => ['group' => 'ads', 'status' => 'beta', 'path' => '/ads', 'name' => ['vi' => 'Quét nhiều đối thủ', 'en' => 'Competitor ads scanner'],
                'desc' => ['vi' => 'Gõ tên miền các sàn, máy chủ tự quét và liệt kê mọi tài khoản Google Ads đang chạy quảng cáo trỏ về đó (từ Ads Transparency Center): quốc gia chạy, thời gian chạy, còn chạy hay đã ngừng; dashboard so sánh và Excel 4 trang. Miễn phí.']],
            'adswatch'   => ['group' => 'ads', 'status' => 'beta', 'path' => '/ads/watch', 'name' => ['vi' => 'Theo dõi tài khoản', 'en' => 'Advertiser tracker'],
                'desc' => ['vi' => 'Theo dõi hằng ngày một tài khoản Google Ads trên Ads Transparency Center: tổng số mẫu theo thời gian, mẫu mới, mẫu ngừng chạy, số mẫu ở từng nước. Miễn phí.']],
            'emailfinder' => ['group' => 'customer', 'status' => 'live', 'path' => '/email-finder', 'name' => ['vi' => 'Tìm email website', 'en' => 'Website email finder'],
                'desc' => ['vi' => 'Nhập danh sách website, tìm email, số điện thoại, Facebook / Zalo công khai ở footer và trang liên hệ, giới thiệu.']],
            'mapscan'     => ['group' => 'customer', 'status' => 'live', 'path' => '/maps', 'needs' => 'gm', 'name' => ['vi' => 'Quét Google Maps', 'en' => 'Google Maps scanner'],
                'desc' => ['vi' => 'Gom mọi địa điểm của một từ khóa trong một tỉnh, thành phố hoặc quốc gia: tên, danh mục, điện thoại, website, email, số sao. Miễn phí, không cần API.']],
            'reports'    => ['group' => 'report', 'status' => 'live', 'path' => '/reports', 'name' => ['vi' => 'Báo cáo gửi khách', 'en' => 'Client reports'],
                'desc' => ['vi' => 'Link chỉ xem cho audit và các lô check index, khách tải được Excel hoặc in PDF, không cần đăng nhập.']],
        ];
    }

    /** Công cụ người này dùng được hoặc sắp có (bỏ công cụ cần quyền họ chưa có). */
    public static function visible(?array $user): array
    {
        return array_filter(self::tools(), fn($t) => match ($t['needs'] ?? '') {
            'lc'    => lc_allowed($user),
            'gm'    => gm_allowed($user),
            default => true,
        });
    }

    public static function label(string $status): array
    {
        return ['live' => ['Đang dùng được', 'good'], 'beta' => ['Beta', 'info'], 'soon' => ['Sắp ra mắt', 'muted']][$status] ?? [$status, 'muted'];
    }

    /** Ô biểu tượng tròn góc theo màu nhóm. */
    public static function chip(string $key, string $group, int $size = 40): string
    {
        [$fg, $bg] = self::COLORS[$group] ?? self::COLORS['report'];
        return '<span class="toolchip" style="width:' . $size . 'px;height:' . $size . 'px;color:' . $fg . ';background:' . $bg . '" aria-hidden="true">' . svg_icon($key, (int) round($size / 2)) . '</span>';
    }
}

/** Biểu tượng nét từ Catalog::ICONS. */
function svg_icon(string $key, int $size = 18, float $stroke = 1.8): string
{
    return '<svg class="ic" viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="' . $stroke . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . (Catalog::ICONS[$key] ?? '') . '"/></svg>';
}

/** Chữ thường, bỏ dấu tiếng Việt (tìm kiếm không dấu, so slug). Dùng ở cả trang web lẫn cron. */
function fold(string $s): string
{
    static $map = ['à' => 'a', 'á' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a', 'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a', 'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a', 'è' => 'e', 'é' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e', 'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e', 'ì' => 'i', 'í' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i', 'ò' => 'o', 'ó' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o', 'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o', 'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o', 'ù' => 'u', 'ú' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u', 'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u', 'ỳ' => 'y', 'ý' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y', 'đ' => 'd'];
    $s = mb_strtolower($s);
    if (class_exists('Normalizer')) {
        $s = (string) Normalizer::normalize($s, Normalizer::FORM_C); // chữ gõ kiểu "Unicode tổ hợp" về dạng dựng sẵn
    }
    return strtr($s, $map);
}
