<?php
/**
 * Phạm vi quét của một website (v0.25.0): chỉ quét các đường dẫn được chọn, bỏ qua các đường dẫn loại trừ,
 * giới hạn độ sâu. Lưu ở sites.scope_include, sites.scope_exclude (mỗi dòng một mẫu) và sites.max_depth.
 *
 * Mẫu bắt đầu bằng "/" so với đường dẫn kể từ đầu (kèm ?tham số), giống robots.txt: "*" là chuỗi bất kỳ,
 * "$" ở cuối là hết địa chỉ. Ví dụ "/brokers/", "/compare/?ids=", "/*.pdf$".
 * Mẫu khác so với cả địa chỉ, chỉ cần có chứa (không phân biệt hoa thường). Ví dụ "utm_", "/tag/".
 * Trang chủ luôn được quét.
 */
declare(strict_types=1);

final class Scope
{
    public const MAX_PATTERNS = 50;

    /** Văn bản nhiều dòng → danh sách mẫu (bỏ dòng trống, trùng; tối đa MAX_PATTERNS, mỗi mẫu 200 ký tự). */
    public static function lines(?string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/', (string) $raw) as $line) {
            $line = trim($line);
            if ($line !== '' && mb_strlen($line) <= 200) {
                $out[$line] = true;
            }
        }
        return array_slice(array_keys($out), 0, self::MAX_PATTERNS);
    }

    public static function match(array $patterns, string $url): bool
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/') . (parse_url($url, PHP_URL_QUERY) ? '?' . parse_url($url, PHP_URL_QUERY) : '');
        foreach ($patterns as $p) {
            if ($p[0] === '/') {
                $re = '#^' . str_replace(['\*', '\$'], ['.*', '$'], preg_quote($p, '#')) . '#';
                if (preg_match($re, $path)) {
                    return true;
                }
            } elseif (stripos($url, $p) !== false) {
                return true;
            }
        }
        return false;
    }

    /** URL có nằm trong phạm vi quét của website không (không xét độ sâu). */
    public static function allowed(array $site, string $url): bool
    {
        if (Checks::same($url, (string) $site['home_url'])) {
            return true;
        }
        $inc = self::lines($site['scope_include'] ?? '');
        $exc = self::lines($site['scope_exclude'] ?? '');
        if ($exc && self::match($exc, $url)) {
            return false;
        }
        return !$inc || self::match($inc, $url);
    }

    /** Độ sâu tối đa (số bước từ trang chủ theo đường tìm thấy), hoặc null khi không giới hạn. */
    public static function maxDepth(array $site): ?int
    {
        $d = $site['max_depth'] ?? null;
        return $d === null || $d === '' ? null : max(1, (int) $d);
    }

    /** Website có đặt phạm vi quét không. */
    public static function active(array $site): bool
    {
        return trim((string) ($site['scope_include'] ?? '')) !== '' || trim((string) ($site['scope_exclude'] ?? '')) !== '' || self::maxDepth($site) !== null;
    }
}
