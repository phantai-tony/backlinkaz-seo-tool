<?php
/**
 * Tìm & trích dữ liệu tùy chọn (v0.25.0). Mỗi website có tối đa CX_MAX_RULES quy tắc; quy tắc chạy trên HTML của
 * từng trang ngay trong lúc quét (công cụ không lưu HTML), nên kết quả có sau lần quét kế tiếp hoặc sau khi quét lại
 * các URL cần xem.
 *
 * Loại quy tắc:
 *   contains      mã HTML có chứa chuỗi (không phân biệt hoa thường); kết quả = số lần xuất hiện
 *   not_contains  mã HTML không chứa chuỗi; kết quả = các trang thiếu chuỗi đó
 *   regex         biểu thức chính quy trên mã HTML; trích nhóm 1 nếu có, không thì cả đoạn khớp
 *   css           CSS selector; trích chữ của phần tử, hoặc một thuộc tính nếu viết "selector@thuộc_tính"
 *   xpath         biểu thức XPath 1.0
 *
 * Bảng (APP_SCHEMA 24): cx_rules (quy tắc), cx_hits (mỗi trang khớp một dòng: số lần, tối đa 5 giá trị mẫu).
 */
declare(strict_types=1);

const CX_MAX_RULES = 10;
const CX_KINDS     = ['contains' => 'Có chứa', 'not_contains' => 'Không chứa', 'regex' => 'Regex', 'css' => 'CSS selector', 'xpath' => 'XPath'];

function cx_schema(string $pk, string $tail): array
{
    return [
        "CREATE TABLE IF NOT EXISTS cx_rules (id $pk, site_id BIGINT NOT NULL, name VARCHAR(80) NOT NULL, kind VARCHAR(12) NOT NULL, pattern VARCHAR(500) NOT NULL, created_at DATETIME NOT NULL)$tail",
        "CREATE TABLE IF NOT EXISTS cx_hits (site_id BIGINT NOT NULL, rule_id BIGINT NOT NULL, url_id BIGINT NOT NULL, n INT NOT NULL DEFAULT 0, sample TEXT)$tail",
    ];
}

function cx_indexes(): array
{
    return [
        'cx_rules_site' => 'CREATE INDEX cx_rules_site ON cx_rules (site_id)',
        'cx_hits_rule'  => 'CREATE INDEX cx_hits_rule ON cx_hits (site_id, rule_id)',
        'cx_hits_url'   => 'CREATE INDEX cx_hits_url ON cx_hits (url_id)',
    ];
}

function cx_rules(int $siteId): array
{
    return rows('SELECT * FROM cx_rules WHERE site_id = ? ORDER BY id', [$siteId]);
}

/** Tách "selector@thuộc_tính" → [selector, thuộc tính hoặc '']. Dấu @ trong ngoặc vuông không tính. */
function cx_split_attr(string $pattern): array
{
    if (preg_match('/^(.*[^\[@=\s"\'])\s*@([a-zA-Z_:][\w:.-]*)$/s', $pattern, $m) && substr_count($m[1], '[') === substr_count($m[1], ']')) {
        return [trim($m[1]), strtolower($m[2])];
    }
    return [$pattern, ''];
}

/** Lỗi của một quy tắc (chuỗi tiếng Việt), hoặc null khi hợp lệ. */
function cx_validate(string $kind, string $pattern): ?string
{
    if (!isset(CX_KINDS[$kind])) {
        return 'Chưa chọn loại quy tắc.';
    }
    if ($pattern === '' || mb_strlen($pattern) > 500) {
        return 'Mẫu tìm phải có từ 1 đến 500 ký tự.';
    }
    if ($kind === 'regex' && @preg_match(cx_regex($pattern), '') === false) {
        return 'Regex không hợp lệ. Kiểm tra dấu ngoặc và ký tự đặc biệt.';
    }
    if ($kind === 'css' && cx_css_to_xpath(cx_split_attr($pattern)[0]) === null) {
        return 'CSS selector này công cụ chưa đọc được. Hỗ trợ: thẻ, #id, .class, [thuộc tính], khoảng trắng, >, +, ~, dấu phẩy, :first-child, :last-child, :nth-child(n), :not(…), :contains("chữ").';
    }
    if ($kind === 'xpath') {
        $doc = new DOMDocument();
        $doc->loadHTML('<html><body></body></html>');
        libxml_use_internal_errors(true);
        $ok = @(new DOMXPath($doc))->query($pattern);
        libxml_clear_errors();
        if ($ok === false) {
            return 'XPath không hợp lệ.';
        }
    }
    return null;
}

function cx_regex(string $pattern): string
{
    return '~' . str_replace('~', '\~', $pattern) . '~iu';
}

/** Chuỗi → hằng XPath (có nháy). Trả null nếu chuỗi chứa cả hai loại nháy. */
function cx_xlit(string $s): ?string
{
    if (!str_contains($s, '"')) {
        return '"' . $s . '"';
    }
    return str_contains($s, "'") ? null : "'" . $s . "'";
}

/**
 * CSS selector → XPath 1.0 (phần CSS hay dùng khi audit). Trả null khi gặp cú pháp chưa hỗ trợ.
 */
function cx_css_to_xpath(string $css): ?string
{
    $parts = [];
    $depth = 0;
    $cur   = '';
    foreach (mb_str_split($css) as $ch) { // tách theo dấu phẩy ngoài ngoặc
        $depth += $ch === '(' || $ch === '[' ? 1 : ($ch === ')' || $ch === ']' ? -1 : 0);
        if ($ch === ',' && $depth === 0) {
            $parts[] = $cur;
            $cur     = '';
        } else {
            $cur .= $ch;
        }
    }
    $parts[] = $cur;
    $out     = [];
    foreach ($parts as $sel) {
        $x = cx_css_one(trim($sel));
        if ($x === null) {
            return null;
        }
        $out[] = $x;
    }
    return $out ? implode(' | ', $out) : null;
}

/** Một selector (không có dấu phẩy) → XPath. */
function cx_css_one(string $s): ?string
{
    if ($s === '') {
        return null;
    }
    $x    = '';
    $axis = '//';
    $pos  = 0;
    $len  = strlen($s);
    while ($pos < $len) {
        [$step, $pos] = cx_css_compound($s, $pos);
        if ($step === null) {
            return null;
        }
        [$tag, $preds] = $step;
        $x .= match ($axis) {
            '+'     => '/following-sibling::*[1]/self::' . $tag,
            '~'     => '/following-sibling::' . $tag,
            '>'     => '/' . $tag,
            default => '//' . $tag,
        } . $preds;
        if ($pos >= $len) {
            break;
        }
        if (!preg_match('/\G\s*([>+~])\s*|\G\s+/', $s, $m, 0, $pos)) {
            return null;
        }
        $axis = $m[1] ?? ' ';
        $axis = $axis === '' ? ' ' : $axis;
        $pos += strlen($m[0]);
        if ($pos >= $len) {
            return null; // kết thúc bằng dấu nối
        }
    }
    return $x;
}

/** Đọc một cụm (thẻ + #id .class [attr] :pseudo) từ vị trí $pos. Trả [[thẻ, vị từ] | null, vị trí mới]. */
function cx_css_compound(string $s, int $pos): array
{
    $tag = '*';
    if (preg_match('/\G(\*|[a-zA-Z][\w-]*)/', $s, $m, 0, $pos)) {
        $tag  = strtolower($m[1]);
        $pos += strlen($m[0]);
        $any  = true;
    }
    $preds = '';
    $any   = $any ?? false;
    while ($pos < strlen($s)) {
        if (preg_match('/\G#([\w-]+)/', $s, $m, 0, $pos)) {
            $preds .= '[@id="' . $m[1] . '"]';
        } elseif (preg_match('/\G\.([\w-]+)/', $s, $m, 0, $pos)) {
            $preds .= '[contains(concat(" ", normalize-space(@class), " "), " ' . $m[1] . ' ")]';
        } elseif (preg_match('/\G\[\s*([\w:-]+)\s*(?:([~^$*|]?=)\s*(?:"([^"]*)"|\'([^\']*)\'|([^\]\s]+))\s*)?\]/', $s, $m, 0, $pos)) {
            $a = '@' . strtolower($m[1]);
            if (($m[2] ?? '') === '') {
                $preds .= '[' . $a . ']';
            } else {
                $v = cx_xlit(($m[3] ?? '') !== '' ? $m[3] : ((($m[4] ?? '') !== '') ? $m[4] : ($m[5] ?? '')));
                if ($v === null) {
                    return [null, $pos];
                }
                $preds .= match ($m[2]) {
                    '='  => "[$a=$v]",
                    '^=' => "[starts-with($a, $v)]",
                    '$=' => "[substring($a, string-length($a) - string-length($v) + 1) = $v]",
                    '*=' => "[contains($a, $v)]",
                    '~=' => "[contains(concat(\" \", normalize-space($a), \" \"), concat(\" \", $v, \" \"))]",
                    '|=' => "[$a=$v or starts-with($a, concat($v, \"-\"))]",
                };
            }
        } elseif (preg_match('/\G:first-child/', $s, $m, 0, $pos)) {
            $preds .= '[not(preceding-sibling::*)]';
        } elseif (preg_match('/\G:last-child/', $s, $m, 0, $pos)) {
            $preds .= '[not(following-sibling::*)]';
        } elseif (preg_match('/\G:nth-child\(\s*(\d+)\s*\)/', $s, $m, 0, $pos)) {
            $preds .= '[count(preceding-sibling::*) = ' . ((int) $m[1] - 1) . ']';
        } elseif (preg_match('/\G:contains\(\s*(?:"([^"]*)"|\'([^\']*)\')\s*\)/', $s, $m, 0, $pos)) {
            $v = cx_xlit(($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? ''));
            if ($v === null) {
                return [null, $pos];
            }
            $preds .= "[contains(., $v)]";
        } elseif (preg_match('/\G:not\(\s*([^()]+)\s*\)/', $s, $m, 0, $pos)) {
            [$inner, $end] = cx_css_compound($m[1], 0);
            if ($inner === null || $end < strlen($m[1])) {
                return [null, $pos];
            }
            $preds .= '[not(self::' . $inner[0] . $inner[1] . ')]';
        } else {
            break;
        }
        $pos += strlen($m[0]);
        $any  = true;
    }
    return $any ? [[$tag, $preds], $pos] : [null, $pos];
}

/**
 * Chạy các quy tắc trên một trang. Trả [rule_id => [số lần, [giá trị mẫu…]]], chỉ gồm quy tắc có kết quả
 * (với not_contains: trang thiếu chuỗi → [1, []]).
 */
function cx_eval(array $rules, string $html, DOMXPath $xp): array
{
    $out   = [];
    $lower = null;
    $clip  = fn(string $v): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $v)), 0, 200);
    foreach ($rules as $r) {
        $n       = 0;
        $samples = [];
        $pattern = (string) $r['pattern'];
        switch ($r['kind']) {
            case 'contains':
            case 'not_contains':
                $lower ??= mb_strtolower($html);
                $n       = substr_count($lower, mb_strtolower($pattern));
                if ($r['kind'] === 'not_contains') {
                    $n = $n === 0 ? 1 : 0;
                }
                break;
            case 'regex':
                $old = ini_get('pcre.backtrack_limit');
                ini_set('pcre.backtrack_limit', '200000');
                $c = @preg_match_all(cx_regex($pattern), $html, $m, PREG_SET_ORDER);
                ini_set('pcre.backtrack_limit', (string) $old);
                $n = (int) $c;
                foreach (array_slice($m ?? [], 0, 20) as $hit) {
                    $samples[] = $clip(strip_tags((string) ($hit[1] ?? $hit[0])));
                }
                break;
            case 'css':
            case 'xpath':
                [$sel, $attr] = $r['kind'] === 'css' ? cx_split_attr($pattern) : [$pattern, ''];
                $expr         = $r['kind'] === 'css' ? cx_css_to_xpath($sel) : $sel;
                libxml_use_internal_errors(true);
                $nodes = $expr === null ? false : @$xp->query($expr);
                libxml_clear_errors();
                if ($nodes === false) {
                    break;
                }
                foreach ($nodes as $node) {
                    if ($attr !== '' && $node instanceof DOMElement) {
                        if (!$node->hasAttribute($attr)) {
                            continue;
                        }
                        $v = $node->getAttribute($attr);
                    } else {
                        $v = $node instanceof DOMAttr ? $node->value : $node->textContent;
                    }
                    $n++;
                    if (count($samples) < 20) {
                        $samples[] = $clip((string) $v);
                    }
                }
                break;
        }
        if ($n > 0) {
            $out[(int) $r['id']] = [$n, array_slice(array_values(array_unique(array_filter($samples, fn($v) => $v !== ''))), 0, 5)];
        }
    }
    return $out;
}

/** Ghi kết quả của một trang (thay kết quả cũ của trang đó). */
function cx_save(int $siteId, int $urlId, array $hits): void
{
    q('DELETE FROM cx_hits WHERE url_id = ?', [$urlId]);
    foreach ($hits as $ruleId => [$n, $samples]) {
        q('INSERT INTO cx_hits (site_id, rule_id, url_id, n, sample) VALUES (?,?,?,?,?)', [$siteId, (int) $ruleId, $urlId, (int) $n, json_encode($samples, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)]);
    }
}

/** Số trang khớp của từng quy tắc: [rule_id => số trang]. */
function cx_counts(int $siteId): array
{
    $out = [];
    foreach (rows('SELECT rule_id, COUNT(*) c FROM cx_hits WHERE site_id = ? GROUP BY rule_id', [$siteId]) as $r) {
        $out[(int) $r['rule_id']] = (int) $r['c'];
    }
    return $out;
}
