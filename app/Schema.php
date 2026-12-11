<?php
/**
 * Kiểm tra dữ liệu có cấu trúc JSON-LD theo trường bắt buộc / nên có của kết quả nhiều định dạng trên Google (v0.19.0).
 * Chỉ xét các loại Google có kết quả nhiều định dạng; đối chiếu tài liệu Google Search Central ngày 11/12/2026.
 * Đây là kiểm tra nhanh lúc quét; Rich Results Test của Google và mục "Lỗi dữ liệu có cấu trúc" (URL Inspection) là kết quả chính thức.
 */
declare(strict_types=1);

/** Nhóm loại doanh nghiệp địa phương thường gặp (đều theo quy tắc của LocalBusiness). */
const SD_LOCAL = ['LocalBusiness', 'Restaurant', 'Store', 'Dentist', 'Plumber', 'Electrician', 'HomeAndConstructionBusiness', 'ProfessionalService', 'AutomotiveBusiness',
    'AutoRepair', 'FoodEstablishment', 'CafeOrCoffeeShop', 'Bakery', 'BarOrPub', 'LodgingBusiness', 'Hotel', 'MedicalBusiness', 'MedicalClinic', 'LegalService',
    'RealEstateAgent', 'HVACBusiness', 'MovingCompany', 'Locksmith', 'RoofingContractor', 'GeneralContractor', 'HealthAndBeautyBusiness', 'BeautySalon',
    'SportsActivityLocation', 'EntertainmentBusiness', 'FinancialService', 'InsuranceAgency', 'TravelAgency', 'EmploymentAgency', 'Pharmacy'];

/**
 * Loại => trường bắt buộc. Mỗi phần tử là một trường, hoặc nhiều trường cách nhau "|" (có một trong số đó là đủ).
 * Product: name + một trong offers / review / aggregateRating (đoạn trích sản phẩm).
 */
const SD_REQUIRED = [
    'Product'         => ['name', 'offers|review|aggregateRating'],
    'Offer'           => ['price|priceSpecification'],
    'AggregateOffer'  => ['lowPrice'],
    'AggregateRating' => ['ratingValue', 'ratingCount|reviewCount'],
    'Review'          => ['author', 'reviewRating'],
    'Rating'          => ['ratingValue'],
    'BreadcrumbList'  => ['itemListElement'],
    'FAQPage'         => ['mainEntity'],
    'Question'        => ['name', 'acceptedAnswer'],
    'Answer'          => ['text'],
    'Event'           => ['name', 'startDate', 'location'],
    'Recipe'          => ['name', 'image'],
    'VideoObject'     => ['name', 'thumbnailUrl', 'uploadDate'],
    'JobPosting'      => ['title', 'description', 'datePosted', 'hiringOrganization', 'jobLocation|applicantLocationRequirements'],
    'LocalBusiness'   => ['name', 'address'],
];

/** Loại => trường Google khuyên có (không bắt buộc). */
const SD_RECOMMENDED = [
    'Article'     => ['headline', 'image', 'datePublished', 'author'],
    'NewsArticle' => ['headline', 'image', 'datePublished', 'author'],
    'BlogPosting' => ['headline', 'image', 'datePublished', 'author'],
];

/** Tài liệu Google cho từng loại (để dẫn nguồn ở trang tiêu chí). */
const SD_DOCS = 'https://developers.google.com/search/docs/appearance/structured-data/search-gallery';

/**
 * Kiểm tra các khối JSON-LD của một trang.
 * Trả về ['json' => [lỗi đọc JSON…], 'missing' => ['Product: offers|review|aggregateRating', …], 'recommended' => [...]].
 */
function sd_check(array $blocks): array
{
    $out = ['json' => [], 'missing' => [], 'recommended' => []];
    foreach ($blocks as $n => $raw) {
        $raw = trim((string) $raw);
        if ($raw === '') {
            continue;
        }
        // Một số plugin bọc JSON trong chú thích HTML hoặc CDATA
        $raw  = (string) preg_replace(['#^<!--#', '#-->$#', '#^/\*<!\[CDATA\[\*/#', '#/\*\]\]>\*/$#'], '', $raw);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $out['json'][] = 'khối ' . ($n + 1) . ': ' . json_last_error_msg();
            continue;
        }
        sd_walk($data, $out, '');
    }
    foreach ($out as &$list) {
        $list = array_values(array_unique($list));
    }
    return $out;
}

/** Đi qua mọi nút có @type (kể cả @graph và giá trị lồng nhau). $parent: loại của nút cha (để xét ListItem trong Breadcrumb). */
function sd_walk(mixed $node, array &$out, string $parent): void
{
    if (!is_array($node)) {
        return;
    }
    if (array_is_list($node)) {
        foreach ($node as $x) {
            sd_walk($x, $out, $parent);
        }
        return;
    }
    $types = array_map(fn($t) => preg_replace('#^https?://schema\.org/#', '', (string) $t), (array) ($node['@type'] ?? []));
    foreach ($types as $t) {
        $rule = in_array($t, SD_LOCAL, true) ? 'LocalBusiness' : $t;
        // Offer / Review / Rating chỉ xét khi nằm trong loại có kết quả nhiều định dạng (không xét Offer đứng một mình trên trang dịch vụ)
        if (isset(SD_REQUIRED[$rule]) && !(in_array($rule, ['Offer', 'AggregateOffer', 'Review', 'Rating', 'Question', 'Answer'], true) && $parent === '')) {
            foreach (SD_REQUIRED[$rule] as $f) {
                if (!sd_has($node, $f)) {
                    $out['missing'][] = $t . ': thiếu ' . str_replace('|', ' / ', $f);
                }
            }
        }
        if ($rule === 'ListItem' && $parent === 'BreadcrumbList') {
            foreach (['position', 'name|item'] as $f) {
                if (!sd_has($node, $f)) {
                    $out['missing'][] = 'BreadcrumbList > ListItem: thiếu ' . str_replace('|', ' / ', $f);
                }
            }
        }
        foreach (SD_RECOMMENDED[$rule] ?? [] as $f) {
            if (!sd_has($node, $f)) {
                $out['recommended'][] = $t . ': nên có ' . $f;
            }
        }
    }
    $here = $types[0] ?? $parent;
    foreach ($node as $k => $v) {
        if ($k === '@graph') {
            sd_walk($v, $out, '');
        } elseif (is_array($v) && !in_array($k, ['@context', '@type'], true)) {
            sd_walk($v, $out, $here === '' ? $parent : $here);
        }
    }
}

/** Nút có ít nhất một trong các trường (cách nhau "|") với giá trị không rỗng. */
function sd_has(array $node, string $fields): bool
{
    foreach (explode('|', $fields) as $f) {
        $v = $node[$f] ?? null;
        if ($v !== null && $v !== '' && $v !== []) {
            return true;
        }
    }
    return false;
}
