<?php
/**
 * Tối ưu content / Chấm điểm theo từ khóa (v0.22.0): so một trang với 10 kết quả tự nhiên đứng đầu Google cho một từ khóa.
 *   1. Hỏi Google qua Serper (1 credit, cùng tài khoản Serper của Check index / Check link).
 *   2. Đọc từng trang (mỗi bước một trang để request nào cũng ngắn): title, mô tả, H1–H3, nội dung chính, số từ, cụm từ.
 *   3. Phân tích: vị trí từ khóa, độ dài, số mục H2, cụm từ đối thủ hay dùng mà trang còn thiếu, câu hỏi đối thủ trả lời,
 *      dàn ý của 3 trang đầu; chấm điểm 0–100. Không nhập URL thì chỉ ra gợi ý để viết bài mới.
 * Bảng (APP_SCHEMA 22): co_runs (mỗi lần phân tích; data = JSON kết quả từng trang và phân tích).
 */
declare(strict_types=1);

const CO_TOP = 10;

/** Từ dừng (đã bỏ dấu): cụm từ bắt đầu hoặc kết thúc bằng các từ này bị bỏ. */
const CO_STOP = ['va', 'cua', 'la', 'co', 'cho', 'cac', 'nhung', 'voi', 'mot', 'nhieu', 'duoc', 'khi', 'de', 'trong', 'nay', 'do', 'thi', 'se', 'da', 'dang', 'tai',
    'tu', 've', 'nhu', 'cung', 'hay', 'hoac', 'neu', 'vi', 'nen', 'lam', 'ra', 'vao', 'len', 'con', 'chi', 'rat', 'qua', 'den', 'theo', 'sau', 'truoc', 'khong',
    'bang', 'tren', 'duoi', 'nao', 'gi', 'ai', 'the', 'nhat', 'hon', 'moi', 'them', 'can', 'phai', 'viec', 'dieu', 'ban', 'chung', 'toi', 'minh', 'ho', 'no',
    'day', 'kia', 'luc', 'cung', 'nhe', 'a', 'o', 'oi', 'ma', 'thu', 'tung', 'tat', 'ca', 'roi', 'van', 'deu', 'lai', 'ngay', 'xem', 'them', 'click', 'and', 'of',
    'to', 'in', 'for', 'is', 'on', 'with', 'that', 'by', 'as', 'are', 'be', 'this', 'it', 'at', 'or', 'from', 'an', 'your', 'you', 'we', 'our', 'can', 'will',
    'has', 'have', 'not', 'but', 'all', 'more', 'their', 'its', 'was', 'which', 'if', 'how', 'what', 'about', 'than', 'so', 'do', 'also', 'any', 'into'];

/** Đầu câu hỏi thường gặp (đã bỏ dấu). */
const CO_ASK = ['bao nhieu', 'nhu the nao', 'the nao', 'tai sao', 'vi sao', 'co nen', 'co phai', 'o dau', 'khi nao', 'la gi', 'gom nhung', 'nhung gi', 'cach nao',
    'how', 'what', 'why', 'when', 'where', 'which', 'can', 'should', 'does', 'is'];

function co_schema(string $pk, string $tail, bool $mysql): array
{
    return ["CREATE TABLE IF NOT EXISTS co_runs (
        id $pk, user_id BIGINT NOT NULL, site_id BIGINT NULL, keyword VARCHAR(190) NOT NULL, url VARCHAR(700) NOT NULL DEFAULT '',
        gl VARCHAR(4) NOT NULL DEFAULT 'vn', hl VARCHAR(8) NOT NULL DEFAULT 'vi', status VARCHAR(8) NOT NULL DEFAULT 'run', score INT NULL,
        created_at DATETIME NOT NULL, data " . ($mysql ? 'MEDIUMTEXT' : 'TEXT') . ")$tail"];
}

/* ---------- Đọc một trang ---------- */

/** Nội dung chính đã bỏ dấu và các thành phần của một trang HTML. */
function co_extract(string $html, string $url): array
{
    // Ranh giới khối (đoạn, tiêu đề, mục danh sách…) thành xuống dòng để chữ của hai khối liền nhau không dính vào nhau
    // và cụm từ không vắt qua hai câu; thẻ nội dòng thì chỉ thêm khoảng trắng.
    $html = (string) preg_replace('#<(br|hr)\b[^>]*>|</(p|h[1-6]|li|div|td|th|tr|section|article|blockquote|dd|dt|figcaption|caption)>#i', "$0\n", $html);
    $html = (string) preg_replace('#</(span|a|strong|b|em|i|label|small)>#i', '$0 ', $html);
    $doc  = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
    libxml_clear_errors();
    $xp   = new DOMXPath($doc);
    $text = fn(?DOMNode $n): string => $n ? trim((string) preg_replace('/\s+/u', ' ', $n->textContent)) : '';
    $out  = [
        'title' => $text($xp->query('//head/title')->item(0)),
        'desc'  => ($m = $xp->query('//meta[translate(@name,"DESCRIPTION","description")="description"]')->item(0)) instanceof DOMElement ? trim($m->getAttribute('content')) : '',
        'h1'    => $text($xp->query('//h1')->item(0)),
        'heads' => [],
    ];
    foreach (['//script', '//style', '//noscript', '//nav', '//header', '//footer', '//svg', '//form', '//aside', '//iframe'] as $junk) {
        foreach (iterator_to_array($xp->query($junk)) as $n) {
            $n->parentNode?->removeChild($n);
        }
    }
    $main = $xp->query('//main')->item(0) ?? $xp->query('//article')->item(0) ?? $xp->query('//body')->item(0);
    if ($main) {
        foreach ($xp->query('.//h2|.//h3', $main) as $hn) {
            $t = mb_substr($text($hn), 0, 160);
            if ($t !== '' && count($out['heads']) < 60) {
                $out['heads'][] = [strtolower($hn->nodeName), $t];
            }
        }
    }
    $body          = $main ? $text($main) : '';
    $fold          = gd_fold($body);
    $out['words']  = $body !== '' ? count(preg_split('/\s+/u', $body, -1, PREG_SPLIT_NO_EMPTY)) : 0;
    $out['first']  = implode(' ', array_slice(preg_split('/\s+/u', $fold, -1, PREG_SPLIT_NO_EMPTY), 0, 100));
    $out['terms']  = co_terms($main ? (string) $main->textContent : '');
    $out['images'] = $main ? $xp->query('.//img', $main)->length : 0;
    $out['h2']     = count(array_filter($out['heads'], fn($h) => $h[0] === 'h2'));
    return $out;
}

/**
 * Cụm 1–3 từ (đã bỏ dấu) và số lần xuất hiện, đếm trong từng câu / dòng (không vắt qua dấu câu);
 * bỏ cụm bắt đầu / kết thúc bằng từ dừng; giữ 400 cụm nhiều nhất.
 */
function co_terms(string $raw): array
{
    $out = [];
    foreach (preg_split('/[\n\r.!?;:,()\[\]"“”‘’…|•·–—\/]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) as $seg) {
        co_terms_seg(gd_fold($seg), $out);
    }
    arsort($out);
    return array_slice($out, 0, 400, true);
}

function co_terms_seg(string $fold, array &$out): void
{
    $w    = preg_split('/[^\p{L}\p{N}]+/u', $fold, -1, PREG_SPLIT_NO_EMPTY);
    $n    = count($w);
    $stop = array_flip(CO_STOP);
    for ($i = 0; $i < $n; $i++) {
        for ($len = 1; $len <= 3 && $i + $len <= $n; $len++) {
            $first = $w[$i];
            $last  = $w[$i + $len - 1];
            if (isset($stop[$first]) || isset($stop[$last]) || ctype_digit($first) || ctype_digit($last)) {
                continue;
            }
            if ($len === 3 && isset($stop[$w[$i + 1]])) {
                continue; // "phot va khoang": cụm 3 từ có từ dừng ở giữa thường là hai ý ghép lại
            }
            if ($len === 1 && mb_strlen($first) < 4) {
                continue; // một âm tiết tiếng Việt thường không mang nghĩa riêng
            }
            $t       = implode(' ', array_slice($w, $i, $len));
            $out[$t] = ($out[$t] ?? 0) + 1;
        }
    }
}

/* ---------- Chạy từng bước ---------- */

function co_data(array $run): array
{
    return json_decode((string) $run['data'], true) ?: ['serp' => [], 'pages' => [], 'mine' => null, 'err' => ''];
}

function co_save(int $id, array $data, ?string $status = null, ?int $score = null): void
{
    q('UPDATE co_runs SET data = ?' . ($status ? ', status = ?' : '') . ($score !== null ? ', score = ?' : '') . ' WHERE id = ?',
        array_merge([json_encode($data, JSON_UNESCAPED_UNICODE)], $status ? [$status] : [], $score !== null ? [$score] : [], [$id]));
}

/** Một bước: hỏi Google (bước đầu), rồi đọc một trang mỗi bước; đọc xong thì phân tích. Trả về [xong?, số trang đã đọc, tổng]. */
function co_step(array $run): array
{
    $d = co_data($run);
    if ($run['status'] !== 'run') {
        return [true, count($d['pages']), count($d['serp'])];
    }
    if (!isset($d['serpok'])) {
        $c = lc_cfg();
        if ($c['api_key'] === '') {
            $d['err'] = 'Chưa có API key Serper (Cài đặt Serper).';
            co_save((int) $run['id'], $d, 'error');
            return [true, 0, 0];
        }
        $r = lc_serper_search(['q' => (string) $run['keyword']], ['api_key' => $c['api_key'], 'gl' => $run['gl'], 'hl' => $run['hl']], false)['q'] ?? ['ok' => false, 'err' => 'Không có phản hồi'];
        if (!$r['ok']) {
            $d['err'] = lc_fatal_text((string) $r['err']);
            co_save((int) $run['id'], $d, 'error');
            return [true, 0, 0];
        }
        $mine      = $run['url'] !== '' ? Http::clean((string) $run['url']) : '';
        $d['serp'] = [];
        foreach ($r['links'] as $l) {
            // Bỏ chính trang của mình (vẫn ghi lại vị trí) và các trang không phải bài viết thông thường
            if ($mine !== '' && Checks::same($l, $mine)) {
                $d['mypos'] = count($d['serp']) + 1;
                continue;
            }
            if (preg_match('#(youtube\.com|facebook\.com|tiktok\.com|instagram\.com|\.pdf$)#i', $l) || count($d['serp']) >= CO_TOP) {
                continue;
            }
            $d['serp'][] = $l;
        }
        $d['serpok'] = true;
        co_save((int) $run['id'], $d);
        return [false, 0, count($d['serp']) + ($mine !== '' ? 1 : 0)];
    }
    $total = count($d['serp']) + ($run['url'] !== '' ? 1 : 0);
    // Trang của mình trước, rồi lần lượt các trang đối thủ
    $next = null;
    if ($run['url'] !== '' && $d['mine'] === null) {
        $next = (string) $run['url'];
    } else {
        foreach ($d['serp'] as $u) {
            if (!array_key_exists($u, $d['pages'])) {
                $next = $u;
                break;
            }
        }
    }
    if ($next !== null) {
        $res  = Http::get($next, 2_000_000, 15);
        $page = $res['status'] === 200 && str_contains($res['content_type'], 'html') ? co_extract($res['body'], $res['url']) : ['err' => 'HTTP ' . ($res['status'] ?: $res['error'])];
        if ($run['url'] !== '' && $d['mine'] === null) {
            $d['mine'] = $page + ['url' => $next];
        } else {
            $d['pages'][$next] = $page;
        }
        co_save((int) $run['id'], $d);
        $done = count($d['pages']) + ($d['mine'] !== null ? 1 : 0);
        return [false, $done, $total];
    }
    $d['an'] = co_analyze((string) $run['keyword'], $d);
    co_save((int) $run['id'], $d, 'done', $d['an']['score'] ?? null);
    return [true, $total, $total];
}

/* ---------- Phân tích ---------- */

function co_median(array $v): float
{
    if (!$v) {
        return 0;
    }
    sort($v);
    $n = count($v);
    return $n % 2 ? (float) $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
}

function co_analyze(string $keyword, array $d): array
{
    $kw    = trim(gd_fold($keyword));
    $comps = array_filter($d['pages'], fn($p) => empty($p['err']) && ($p['words'] ?? 0) >= 150);
    $n     = count($comps);
    $mine  = $d['mine'] && empty($d['mine']['err']) ? $d['mine'] : null;
    $out   = ['n' => $n, 'kw' => $keyword];
    // Độ dài, số mục H2
    $words        = array_column($comps, 'words');
    $out['words'] = ['median' => (int) co_median($words), 'min' => $words ? min($words) : 0, 'max' => $words ? max($words) : 0, 'mine' => $mine['words'] ?? null];
    $h2           = array_column($comps, 'h2');
    $out['h2']    = ['median' => (int) round(co_median($h2)), 'mine' => $mine['h2'] ?? null];
    // Cụm từ: đối thủ dùng nhiều (xuất hiện ở ≥ 30% số trang, ít nhất 2 trang), bỏ chính từ khóa
    $df  = [];
    $tf  = [];
    foreach ($comps as $p) {
        foreach ($p['terms'] as $t => $c) {
            $df[$t] = ($df[$t] ?? 0) + 1;
            $tf[$t][] = $c;
        }
    }
    $need  = max(2, (int) ceil($n * 0.3));
    $terms = [];
    foreach ($df as $t => $c) {
        if ($c < $need || $t === $kw || str_contains($kw, (string) $t)) {
            continue;
        }
        $terms[$t] = ['df' => $c, 'avg' => (int) round(co_median($tf[$t])), 'mine' => (int) ($mine['terms'][$t] ?? 0)];
    }
    // Bỏ cụm ngắn nằm trong cụm dài hơn có cùng độ phủ (vd. "be phot" khi đã có "hut be phot")
    uksort($terms, fn($a, $b) => [$terms[$b]['df'], mb_strlen((string) $b)] <=> [$terms[$a]['df'], mb_strlen((string) $a)]);
    $keep = [];
    foreach ($terms as $t => $x) {
        foreach ($keep as $k => $y) {
            if ($y['df'] >= $x['df'] && str_contains(' ' . $k . ' ', ' ' . $t . ' ')) {
                continue 2;
            }
        }
        $keep[$t] = $x;
        if (count($keep) >= 40) {
            break;
        }
    }
    $out['terms'] = $keep;
    // Vị trí từ khóa
    if ($mine && $n > 0) {
        $slug = str_replace(['-', '_', '/'], ' ', gd_fold(rawurldecode((string) parse_url((string) $mine['url'], PHP_URL_PATH))));
        $has  = fn(string $s): bool => $kw !== '' && str_contains(' ' . preg_replace('/[^\p{L}\p{N}]+/u', ' ', gd_fold($s)) . ' ', ' ' . $kw . ' ');
        $out['place'] = [
            'title' => [$has((string) $mine['title']), 8, 'Title'],
            'h1'    => [$has((string) $mine['h1']), 7, 'H1'],
            'first' => [$has((string) $mine['first']), 5, '100 từ đầu bài'],
            'h2'    => [(bool) array_filter($mine['heads'], fn($h) => $has($h[1])), 4, 'Ít nhất một H2 / H3'],
            'desc'  => [$has((string) $mine['desc']), 3, 'Meta description'],
            'url'   => [$has($slug), 3, 'Đường dẫn URL'],
        ];
        $out['kwcount'] = (int) ($mine['terms'][$kw] ?? 0);
        $out['kwcomp']  = (int) co_median(array_map(fn($p) => (int) ($p['terms'][$kw] ?? 0), $comps));
        // Điểm: từ khóa 30, cụm từ 45, độ dài 15, số mục H2 10
        $sPlace = array_sum(array_map(fn($p) => $p[0] ? $p[1] : 0, $out['place']));
        $sTerms = $keep ? 45 * count(array_filter($keep, fn($x) => $x['mine'] > 0)) / count($keep) : 45;
        $sLen   = $out['words']['median'] ? 15 * min(1, ($mine['words'] ?? 0) / $out['words']['median']) : 15;
        $sH2    = $out['h2']['median'] ? 10 * min(1, ($mine['h2'] ?? 0) / $out['h2']['median']) : 10;
        $out['score'] = (int) round($sPlace + $sTerms + $sLen + $sH2);
        $out['parts'] = ['Từ khóa chính' => [(int) round($sPlace), 30], 'Cụm từ liên quan' => [(int) round($sTerms), 45], 'Độ dài' => [(int) round($sLen), 15], 'Số mục H2' => [(int) round($sH2), 10]];
    }
    // Câu hỏi đối thủ trả lời (H2 / H3 dạng câu hỏi), gom trùng
    $asks = [];
    foreach ($comps as $p) {
        foreach ($p['heads'] as [, $t]) {
            $f = gd_fold($t);
            $q = str_ends_with(trim($t), '?');
            foreach (CO_ASK as $a) {
                $q = $q || str_starts_with($f, $a . ' ') || str_contains(' ' . $f . ' ', ' ' . $a . ' ');
            }
            if ($q && mb_strlen($t) <= 120) {
                $asks[$f] ??= $t;
            }
        }
    }
    $out['asks'] = array_values(array_slice($asks, 0, 25));
    // Dàn ý của 3 trang đầu đọc được
    $out['outlines'] = [];
    foreach (array_slice($comps, 0, 3, true) as $u => $p) {
        $out['outlines'][] = ['url' => $u, 'title' => $p['title'], 'words' => $p['words'], 'heads' => array_slice($p['heads'], 0, 30)];
    }
    return $out;
}
