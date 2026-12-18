<?php
/**
 * Kiểm tra chính tả bằng từ điển Hunspell (.aff + .dic), viết bằng PHP: không cần cài chương trình hunspell,
 * chỉ cần file từ điển (trên Ubuntu/Debian: apt install hunspell-en-us hunspell-es).
 *
 * Hỗ trợ phần Hunspell dùng cho tiếng Anh và tiếng Tây Ban Nha: tiền tố / hậu tố (PFX / SFX, kể cả ghép một tiền tố
 * với một hậu tố), FLAG mặc định / long / num / UTF-8, NEEDAFFIX, ONLYINCOMPOUND, FORBIDDENWORD, ICONV đơn giản.
 * Không hỗ trợ từ ghép (COMPOUND) và hậu tố hai tầng: từ đúng ở dạng đó có thể bị báo, nên công cụ chỉ báo ở mức Thấp.
 * Tiếng Việt không có từ điển Hunspell đủ tin cậy nên không kiểm tra.
 */
declare(strict_types=1);

final class Spell
{
    private static array $cache = [];

    /** Tên file từ điển theo mã ngôn ngữ chính (phần trước dấu gạch của thuộc tính lang). */
    private const NAMES = ['en' => ['en_US', 'en_GB', 'en_AU', 'en'], 'es' => ['es_ES', 'es_MX', 'es_ANY', 'es']];

    /** Thư mục riêng của công cụ cho từ điển: dùng khi PHP bị open_basedir chặn đọc /usr/share. */
    public static function ownDir(): string
    {
        return APP_ROOT . '/storage/dict';
    }

    /** Mọi thư mục tìm từ điển, kể cả thư mục bị open_basedir chặn. */
    public static function allDirs(): array
    {
        return array_values(array_unique(array_merge([self::ownDir()], (array) cfg('dict_dirs', ['/usr/share/hunspell', '/usr/share/myspell', '/usr/share/myspell/dicts']))));
    }

    /** Thư mục tìm từ điển mà PHP được phép đọc (bỏ thư mục nằm ngoài open_basedir, tránh hàng loạt Warning). */
    public static function dirs(): array
    {
        return array_values(array_filter(self::allDirs(), [self::class, 'allowed']));
    }

    /** Thư mục bị open_basedir chặn (để trang Cài đặt hướng dẫn chép từ điển vào storage/dict). */
    public static function blocked(): array
    {
        return array_values(array_filter(self::allDirs(), fn($d) => !self::allowed($d)));
    }

    /** Đường dẫn có nằm trong open_basedir không (không đặt open_basedir thì luôn được). */
    public static function allowed(string $path): bool
    {
        $ob = (string) ini_get('open_basedir');
        if ($ob === '') {
            return true;
        }
        $path = rtrim($path, '/') . '/';
        foreach (explode(PATH_SEPARATOR, $ob) as $base) {
            $base = trim($base);
            if ($base === '') {
                continue;
            }
            if ($base === '.' ) {
                $base = (string) getcwd();
            }
            if (str_starts_with($path, rtrim($base, '/') . '/') || str_starts_with($path, $base)) {
                return true;
            }
        }
        return false;
    }

    /** Ngôn ngữ đã có từ điển: [mã => [tên từ điển…]]. */
    public static function available(): array
    {
        $out = [];
        foreach (array_keys(self::NAMES) as $lang) {
            if ($ps = self::paths($lang)) {
                $out[$lang] = array_map(fn($p) => basename($p[1], '.dic'), $ps);
            }
        }
        return $out;
    }

    /** Mọi bộ [file .aff, file .dic] của ngôn ngữ (en_US và en_GB đều dùng nếu có: chấp nhận cả licence lẫn license). */
    public static function paths(string $lang): array
    {
        $out = [];
        foreach (self::NAMES[$lang] ?? [] as $name) {
            foreach (self::dirs() as $d) {
                if (@is_readable("$d/$name.aff") && @is_readable("$d/$name.dic") && !isset($out[(string) realpath("$d/$name.dic")])) {
                    $out[(string) realpath("$d/$name.dic")] = ["$d/$name.aff", "$d/$name.dic"];
                    break;
                }
            }
        }
        return array_values($out);
    }

    /** Các từ điển đã đọc của ngôn ngữ (giữ trong bộ nhớ của lượt chạy); [] khi không có. */
    public static function dicts(string $lang): array
    {
        if (!array_key_exists($lang, self::$cache)) {
            self::$cache[$lang] = array_map(fn($p) => self::load($p[0], $p[1]), self::paths($lang));
        }
        return self::$cache[$lang];
    }

    /** Từ điển đầu tiên của ngôn ngữ, hoặc null. */
    public static function dict(string $lang): ?array
    {
        return self::dicts($lang)[0] ?? null;
    }

    /** Từ đúng theo ít nhất một trong các từ điển. */
    public static function checkAny(array $dicts, string $word): bool
    {
        foreach ($dicts as $d) {
            if (self::check($d, $word)) {
                return true;
            }
        }
        return false;
    }

    public static function load(string $affFile, string $dicFile): array
    {
        $d = ['flag' => 'char', 'pfx' => [], 'sfx' => [], 'cross' => [], 'need' => null, 'only' => null, 'forbid' => null, 'iconv' => [], 'words' => [], 'pmax' => 0, 'smax' => 0];
        $aff = (string) file_get_contents($affFile);
        $enc = preg_match('/^SET\s+(\S+)/m', $aff, $m) ? strtoupper($m[1]) : 'UTF-8';
        $conv = fn(string $s): string => $enc === 'UTF-8' || $s === '' ? $s : (string) @iconv($enc, 'UTF-8//IGNORE', $s);
        $aff = $conv($aff);
        foreach (preg_split('/\R/', $aff) as $line) {
            $f = preg_split('/\s+/', trim($line));
            switch ($f[0] ?? '') {
                case 'FLAG':
                    $d['flag'] = strtolower($f[1] ?? 'char') === 'utf-8' ? 'char' : strtolower($f[1] ?? 'char');
                    break;
                case 'NEEDAFFIX':
                    $d['need'] = $f[1] ?? null;
                    break;
                case 'ONLYINCOMPOUND':
                    $d['only'] = $f[1] ?? null;
                    break;
                case 'FORBIDDENWORD':
                    $d['forbid'] = $f[1] ?? null;
                    break;
                case 'ICONV':
                    if (count($f) === 3) {
                        $d['iconv'][$f[1]] = $f[2];
                    }
                    break;
                case 'PFX':
                case 'SFX':
                    if (count($f) === 4 && in_array($f[2], ['Y', 'N'], true) && ctype_digit($f[3])) {
                        $d['cross'][$f[0] . $f[1]] = $f[2] === 'Y';
                        break;
                    }
                    if (count($f) < 4) {
                        break;
                    }
                    [$kind, $flag, $strip, $add] = $f;
                    $cond  = $f[4] ?? '.';
                    $strip = $strip === '0' ? '' : $strip;
                    $add   = explode('/', $add)[0];
                    $add   = $add === '0' ? '' : $add;
                    $re    = $cond === '.' ? null : ($kind === 'SFX' ? '/' . $cond . '$/u' : '/^' . $cond . '/u');
                    if ($re !== null && @preg_match($re, '') === false) {
                        $re = null; // điều kiện không đọc được: bỏ qua điều kiện
                    }
                    $key = $kind === 'SFX' ? 'sfx' : 'pfx';
                    $d[$key][$add][] = [$flag, $strip, $re, $kind . $flag];
                    $d[$kind === 'SFX' ? 'smax' : 'pmax'] = max($d[$kind === 'SFX' ? 'smax' : 'pmax'], mb_strlen($add));
                    break;
            }
        }
        $fh = fopen($dicFile, 'r');
        if ($fh) {
            fgets($fh); // dòng đầu: số từ
            while (($line = fgets($fh)) !== false) {
                $line = trim($conv($line));
                if ($line === '' || $line[0] === '#') {
                    continue;
                }
                $line = preg_split('/\s/', $line)[0]; // bỏ thông tin hình thái (po:…)
                // "từ/cờ", dấu / có thể được thoát bằng \/
                if (preg_match('#^((?:[^/\\\\]|\\\\.)+)(?:/(.*))?$#u', $line, $m)) {
                    $w     = str_replace('\\/', '/', $m[1]);
                    $flags = $m[2] ?? '';
                    $d['words'][$w] = isset($d['words'][$w]) ? $d['words'][$w] . ($d['flag'] === 'num' ? ',' : '') . $flags : $flags;
                }
            }
            fclose($fh);
        }
        return $d;
    }

    /** Danh sách cờ của một từ gốc. */
    private static function flags(array $d, string $raw): array
    {
        if ($raw === '') {
            return [];
        }
        return match ($d['flag']) {
            'long'  => str_split($raw, 2),
            'num'   => explode(',', $raw),
            default => mb_str_split($raw),
        };
    }

    private static function has(array $d, string $stem, string $flag, ?string $flag2 = null): bool
    {
        if (!isset($d['words'][$stem])) {
            return false;
        }
        $f = self::flags($d, $d['words'][$stem]);
        if ($d['forbid'] !== null && in_array($d['forbid'], $f, true)) {
            return false;
        }
        return in_array($flag, $f, true) && ($flag2 === null || in_array($flag2, $f, true));
    }

    /** Từ có trong từ điển (thử nguyên dạng, rồi dạng chữ thường nếu chỉ viết hoa chữ đầu). */
    public static function check(array $d, string $word): bool
    {
        $word = strtr($word, $d['iconv']);
        if (self::checkExact($d, $word)) {
            return true;
        }
        $lower = mb_strtolower($word);
        return $lower !== $word && self::checkExact($d, $lower);
    }

    private static function checkExact(array $d, string $w): bool
    {
        if (isset($d['words'][$w])) {
            $f = self::flags($d, $d['words'][$w]);
            if (!array_intersect(array_filter([$d['need'], $d['only'], $d['forbid']]), $f)) {
                return true;
            }
        }
        $len = mb_strlen($w);
        // Hậu tố (có thể kèm một tiền tố nếu cả hai cho phép ghép)
        for ($k = 0; $k <= min($d['smax'], $len - 1); $k++) {
            $add  = $k ? mb_substr($w, -$k) : '';
            $base = $k ? mb_substr($w, 0, $len - $k) : $w;
            foreach ($d['sfx'][$add] ?? [] as [$flag, $strip, $re, $key]) {
                $stem = $base . $strip;
                if ($re !== null && !preg_match($re, $stem)) {
                    continue;
                }
                if (self::has($d, $stem, $flag)) {
                    return true;
                }
                if (!empty($d['cross'][$key])) {
                    foreach (self::prefixStems($d, $stem) as [$stem2, $pflag]) {
                        if (self::has($d, $stem2, $flag, $pflag)) {
                            return true;
                        }
                    }
                }
            }
        }
        foreach (self::prefixStems($d, $w) as [$stem, $pflag]) {
            if (self::has($d, $stem, $pflag)) {
                return true;
            }
        }
        return false;
    }

    /** Các từ gốc có thể có sau khi bỏ một tiền tố: [[gốc, cờ tiền tố]…] (chỉ tiền tố cho phép ghép). */
    private static function prefixStems(array $d, string $w): array
    {
        $out = [];
        $len = mb_strlen($w);
        for ($k = 1; $k <= min($d['pmax'], $len - 1); $k++) {
            $add = mb_substr($w, 0, $k);
            foreach ($d['pfx'][$add] ?? [] as [$flag, $strip, $re, $key]) {
                $stem = $strip . mb_substr($w, $k);
                if (($re === null || preg_match($re, $stem)) && !empty($d['cross'][$key])) {
                    $out[] = [$stem, $flag];
                }
            }
        }
        return $out;
    }

    /** Gợi ý một từ đúng gần nhất (đổi chỗ, thiếu, thừa, sai một chữ), hoặc ''. */
    public static function suggest(array $d, string $word): string
    {
        $w     = mb_strtolower($word);
        $chars = mb_str_split($w);
        $n     = count($chars);
        $abc   = array_unique(array_merge(mb_str_split('abcdefghijklmnopqrstuvwxyz'), array_filter(mb_str_split($w), fn($c) => strlen($c) > 1), mb_str_split('áéíóúñü')));
        $cands = [];
        for ($i = 0; $i < $n - 1; $i++) {
            $c = $chars;
            [$c[$i], $c[$i + 1]] = [$c[$i + 1], $c[$i]];
            $cands[] = implode('', $c);
        }
        // Thứ tự thử: đổi chỗ hai chữ, thiếu một chữ, sai một chữ, thừa một chữ (lỗi gõ hay gặp đứng trước)
        foreach ($abc as $a) {
            for ($i = 0; $i <= $n; $i++) {
                $cands[] = implode('', array_merge(array_slice($chars, 0, $i), [$a], array_slice($chars, $i)));
            }
        }
        foreach ($abc as $a) {
            for ($i = 0; $i < $n; $i++) {
                $cands[] = implode('', array_merge(array_slice($chars, 0, $i), [$a], array_slice($chars, $i + 1)));
            }
        }
        for ($i = 0; $i < $n; $i++) {
            $cands[] = implode('', array_merge(array_slice($chars, 0, $i), array_slice($chars, $i + 1)));
        }
        foreach (array_unique($cands) as $c) {
            if ($c !== $w && mb_strlen($c) > 1 && self::checkExact($d, $c)) {
                return $word !== $w && mb_strtoupper(mb_substr($word, 0, 1)) === mb_substr($word, 0, 1) ? mb_strtoupper(mb_substr($c, 0, 1)) . mb_substr($c, 1) : $c;
            }
        }
        return '';
    }

    /** Các từ trong một đoạn chữ (tách theo gạch nối). */
    public static function words(string $text): array
    {
        preg_match_all("/\\p{L}[\\p{L}\\p{M}'’]*/u", str_replace('-', ' ', $text), $m);
        return array_map(fn($w) => rtrim($w, "'’"), $m[0]);
    }

    /**
     * Từ viết hoa ở giữa câu (không phải chữ đầu câu) trong một đoạn không viết hoa kiểu tiêu đề: dấu hiệu tên riêng.
     * Đoạn có từ 60% số từ dài từ 4 chữ viết hoa chữ đầu được coi là kiểu tiêu đề và bỏ qua.
     */
    public static function properNouns(string $text): array
    {
        $long = array_filter(self::words($text), fn($w) => mb_strlen($w) >= 4);
        if (!$long || count(array_filter($long, fn($w) => preg_match('/^\p{Lu}/u', $w))) / count($long) >= 0.6) {
            return [];
        }
        $out = [];
        foreach (preg_split('/[.!?:;|–—]+/u', $text) as $sentence) {
            foreach (array_slice(self::words($sentence), 1) as $w) {
                if (preg_match('/^\p{Lu}\p{Ll}/u', $w)) {
                    $out[] = mb_strtolower($w);
                }
            }
        }
        return $out;
    }

    /** Từ có nên bỏ qua không (viết tắt, chữ hoa giữa từ như cTrader, từ quá ngắn). */
    public static function skip(string $w): bool
    {
        if (mb_strlen($w) <= 2) {
            return true;
        }
        if ($w === mb_strtoupper($w)) {
            return true; // FCA, ASIC, MT
        }
        return (bool) preg_match('/\p{Ll}\p{Lu}/u', $w); // cTrader, TradingView
    }

    /**
     * Lỗi chính tả trong title, meta description và H1 của các trang index được.
     * Trả về [url_id => [[từ, gợi ý, trường]…]]. Coi là tên riêng của website (không báo):
     *  - từ được viết hoa ở giữa câu trong một đoạn không viết hoa kiểu tiêu đề (ví dụ mô tả "Compare Pepperstone fees");
     *  - từ xuất hiện ở từ 2 trang trở lên mà không có từ nào trong từ điển gần giống (tên sàn, thương hiệu).
     * Lỗi gõ lặp lại do mẫu tiêu đề (ví dụ "Recieve" ở mọi trang) vẫn được báo vì có từ gần giống (receive).
     * Trang tiếng Tây Ban Nha chấp nhận thêm từ tiếng Anh (spread, broker…).
     */
    public static function site(int $siteId, array $ignore = []): array
    {
        $pages = rows('SELECT id, url, lang, title, description, h1 FROM urls WHERE site_id = ? AND indexable = 1 AND crawled_at IS NOT NULL', [$siteId]);
        $seen   = [];
        $proper = [];
        foreach ($pages as $p) {
            foreach (array_unique(array_map('mb_strtolower', self::words($p['title'] . ' ' . $p['description'] . ' ' . $p['h1']))) as $w) {
                $seen[$w] = ($seen[$w] ?? 0) + 1;
            }
            foreach ([$p['title'], $p['description'], $p['h1']] as $field) {
                foreach (self::properNouns((string) $field) as $w) {
                    $proper[$w] = true;
                }
            }
        }
        $ignore = array_flip(array_map('mb_strtolower', $ignore));
        $out    = [];
        $sugs   = [];
        foreach ($pages as $p) {
            $lang = explode('-', strtolower(str_replace('_', '-', (string) $p['lang'])))[0];
            $main = self::dicts($lang);
            if (!$main) {
                continue;
            }
            $all  = $lang !== 'en' ? array_merge($main, self::dicts('en')) : $main;
            $host = (string) parse_url((string) $p['url'], PHP_URL_HOST);
            $bad  = [];
            foreach (['title' => 'title', 'description' => 'mô tả', 'h1' => 'H1'] as $col => $label) {
                foreach (self::words((string) $p[$col]) as $w) {
                    $lw = mb_strtolower($w);
                    if (self::skip($w) || isset($ignore[$lw]) || isset($proper[$lw]) || str_contains($host, $lw) || isset($bad[$lw])) {
                        continue;
                    }
                    if (self::checkAny($all, $w)) {
                        continue;
                    }
                    $sug = $sugs[$lang][$lw] ??= self::suggest($main[0], $w);
                    if ($sug === '' && ($seen[$lw] ?? 0) >= 2) {
                        continue; // lặp ở nhiều trang, không giống từ nào: tên riêng
                    }
                    $bad[$lw] = [$w, $sug, $label];
                    if (count($bad) >= 8) {
                        break 2;
                    }
                }
            }
            if ($bad) {
                $out[(int) $p['id']] = array_values($bad);
            }
        }
        return $out;
    }
}

/** Từ bỏ qua khi kiểm tra chính tả (Cài đặt), dùng chung mọi website: mỗi dòng hoặc dấu phẩy một từ. */
function spell_ignore(): array
{
    return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/u', setting('spell_ignore', '')))));
}
