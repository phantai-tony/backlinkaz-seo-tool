<?php
/** Check ref domain (dữ liệu mở Common Crawl): tra nhiều tên, danh sách ref domain, cài đặt tải / xóa dữ liệu. Phần xử lý ở app/RefDomains.php. */
declare(strict_types=1);

function rd_render(string $title, string $body, array $crumbs = [], string $sub = ''): void
{
    render($title, $body, ['nav' => 'refdomain', 'tool' => 'refdomain', 'crumbs' => array_merge([['Tên miền', '/tools']], $crumbs), 'js' => 'domains.js',
        'sub' => $sub !== '' ? $sub : '<p class="sub">Ước tính số website thật trỏ link về (RD chất lượng) và điểm uy tín của bất kỳ tên miền nào, từ dữ liệu mở Common Crawl. Miễn phí; không thay được số của Ahrefs.</p>']);
}

/** Dòng cho biết bản dữ liệu đang dùng, hoặc hướng dẫn khi chưa có. */
function rd_data_note(): string
{
    $m    = cc_meta();
    $user = current_user();
    if (!$m) {
        $st = cc_state();
        $busy = $st['want'] === 'build';
        return '<div class="flash warn" role="status"><b>' . ($busy ? 'Đang chuẩn bị dữ liệu Common Crawl' : 'Chưa có dữ liệu Common Crawl trên máy chủ') . '.</b> '
            . ($busy ? e((string) $st['msg']) . ' (' . e((string) $st['pct']) . '%). Xong thì tra được ngay.'
                : ($user && $user['is_admin'] ? 'Vào <a href="' . e(url('/settings/refdomains')) . '">Cài đặt dữ liệu ref domain</a> và bấm <b>Tải và xử lý</b> (khoảng 1–2 giờ, tự chạy nền).' : 'Nhờ quản trị viên tải dữ liệu ở Cài đặt.'))
            . '</div>';
    }
    return '<p class="hint rd-src">Dữ liệu: Common Crawl bản <b>' . e($m['release']) . '</b> (' . lc_n((int) $m['domains']) . ' tên miền, ' . lc_n((int) $m['edges']) . ' cặp liên kết), xử lý ' . e(lc_dt($m['built_at'], 'd/m/Y')) . '.'
        . ' Đây là <b>RD chất lượng (ước tính)</b>: thường chỉ bằng một phần nhỏ số của Ahrefs vì Common Crawl hầu như không thu thập site tự sinh / spam; dùng để lọc và so sánh, cần số đầy đủ thì xem Ahrefs.</p>';
}

function rd_score_html(?int $score, ?int $pos): string
{
    if ($score === null) {
        return '<span class="muted">—</span>';
    }
    $tone = $score >= 60 ? 'good' : ($score >= 35 ? 'info' : ($score >= 15 ? 'warning' : 'muted'));
    return '<span class="badge ' . $tone . '" title="Hạng harmonic centrality #' . lc_n((int) $pos) . '">' . $score . '</span>';
}

/** Đọc danh sách tên miền người dùng dán vào: [tên đã chuẩn hóa, số dòng bỏ]. */
function rd_parse(string $raw): array
{
    $list = [];
    $bad  = 0;
    foreach (preg_split('/[\r\n,;\t]+/', $raw) as $t) {
        $t = trim($t);
        if ($t === '') {
            continue;
        }
        $d = dc_norm($t);
        $d ? $list[$d[0]] = true : $bad++;
    }
    return [array_slice(array_keys($list), 0, CC_MAX_LOOKUP), $bad];
}

/** Kết quả tra lưu trong lô: mỗi dòng "tên\trd\tđiểm\thạng" (rd rỗng = không có trong dữ liệu), mở đầu bằng "\n" để tìm theo tên. */
function rd_pack(array $list, array $hit): string
{
    $s = '';
    foreach ($list as $d) {
        $r  = $hit[$d] ?? null;
        $s .= "\n" . $d . "\t" . ($r ? $r['rd'] : '') . "\t" . ($r && $r['score'] !== null ? $r['score'] : '') . "\t" . ($r && $r['pos'] ? $r['pos'] : '');
    }
    return $s . "\n";
}

/** Giải nén kết quả lô: [danh sách tên theo thứ tự, [tên => ['rd','score','pos']] cho tên có trong dữ liệu]. */
function rd_unpack(string $packed): array
{
    $list = [];
    $hit  = [];
    foreach (explode("\n", trim($packed, "\n")) as $line) {
        $f = explode("\t", $line);
        if ($f[0] === '') {
            continue;
        }
        $list[] = $f[0];
        if (($f[1] ?? '') !== '') {
            $hit[$f[0]] = ['rd' => (int) $f[1], 'score' => ($f[2] ?? '') === '' ? null : (int) $f[2], 'pos' => ($f[3] ?? '') === '' ? null : (int) $f[3]];
        }
    }
    return [$list, $hit];
}

function rd_lot(int $id, int $userId): ?array
{
    return row('SELECT * FROM rd_lookups WHERE id = ? AND user_id = ?', [$id, $userId]);
}

function rd_lot_url(int $id): string
{
    return url('/refdomains/history/' . $id);
}

/** Bảng kết quả (lọc đuôi, sắp xếp, xuất file, lấy danh sách). $export: địa chỉ nhận form xuất file. */
/** $watch (trang lô đã lưu): ['lot' => id, 'name' => tên lô, 'watched' => dw_watched()] để thêm vào Domain theo dõi. */
function rd_results_html(array $list, array $hit, int $bad, string $export, string $title = 'Kết quả', array $watch = []): string
{
    $keep = '<input type="hidden" name="domains" value="' . e(implode("\n", $list)) . '" data-rd-domains>';
    $tlds = [];
    foreach ($list as $d) {
        $t        = substr($d, strpos($d, '.') + 1);
        $tlds[$t] = ($tlds[$t] ?? 0) + 1;
    }
    arsort($tlds);
    $opts = '<option value="">Mọi đuôi (' . lc_n(count($list)) . ')</option>';
    foreach ($tlds as $t => $c) {
        $opts .= '<option value="' . e((string) $t) . '">.' . e((string) $t) . ' (' . lc_n($c) . ')</option>';
    }
    $sortTh = fn(string $label, string $type, string $cls = '') => '<th' . ($cls ? ' class="' . $cls . '"' : '') . ' data-sort="' . $type . '" title="Bấm để sắp xếp">' . $label . '</th>';
    $edges  = cc_has_edges();
    $h      = '<section class="panel flush"><div class="panelhead pad rd-head"><h2>' . e($title) . ' <span class="muted">(<span data-rd-shown>' . lc_n(count($list)) . '</span> tên' . ($bad ? ', bỏ ' . lc_n($bad) . ' dòng không phải tên miền' : '') . ')</span></h2>'
        . '<label class="dc-sort">Đuôi <select data-rd-tld aria-label="Lọc theo đuôi tên miền">' . $opts . '</select></label>'
        . '<form method="post" action="' . e($export) . '" class="rd-exp" data-rd-export>' . csrf_field() . $keep
        . '<button class="btn quiet" name="fmt" value="xlsx">Xuất Excel</button><button class="btn quiet" name="fmt" value="csv">Xuất CSV</button></form>'
        . ($watch ? '<form id="rd-watch" method="post" action="' . e(url('/domain-watch/add')) . '" class="rd-exp dw-pick" data-rd-export>' . csrf_field() . '<input type="hidden" name="from" value="rd"><input type="hidden" name="lot" value="' . (int) $watch['lot'] . '">'
            . '<input type="hidden" name="domains" value="' . e(implode("\n", $list)) . '" data-rd-domains><label>Lô theo dõi ' . dw_select((int) current_user()['id'], (string) $watch['name']) . '</label>'
            . '<button class="btn quiet" data-lc-confirm="Đưa mọi tên đang hiện (theo bộ lọc đuôi) vào lô theo dõi đã chọn?" title="Đưa mọi tên đang hiện vào lô theo dõi">Theo dõi tên đang hiện</button></form>' : '')
        . '</div>'
        . '<p class="hint rd-tip">Bấm tiêu đề cột để sắp xếp. Xuất file theo đúng các tên đang hiện (đã lọc đuôi) và thứ tự đang xếp.</p>'
        . '<table class="lc-table rd-table" data-sort-table><thead><tr>' . $sortTh('#', 'num', 'num') . $sortTh('Tên miền', 'text') . $sortTh('RD chất lượng (ước tính)', 'num', 'num')
        . $sortTh('Điểm CC', 'num') . $sortTh('Hạng', 'num', 'num') . ($edges ? '<th></th>' : '') . '</tr></thead><tbody>';
    foreach ($list as $i => $d) {
        $r  = $hit[$d] ?? null;
        $h .= '<tr data-tld="' . e(substr($d, strpos($d, '.') + 1)) . '" data-domain="' . e($d) . '"><td class="num muted" data-v="' . ($i + 1) . '">' . ($i + 1) . '</td><td data-v="' . e($d) . '"><b>' . e($d) . '</b>'
            . ($watch ? (isset($watch['watched'][$d]) ? dw_mark_html($watch['watched'][$d]) : ' <button class="textbtn dw-add" form="rd-watch" name="domain" value="' . e($d) . '" title="Thêm tên này vào lô theo dõi đang chọn">＋ theo dõi</button>') : '') . '</td>'
            . '<td class="num" data-v="' . ($r ? $r['rd'] : 0) . '">' . ($r ? '<b>' . lc_n($r['rd']) . '</b>' : '<span class="muted" title="Không có trong dữ liệu: chưa thấy website nào trỏ tới">0</span>') . '</td>'
            . '<td data-v="' . ($r['score'] ?? '') . '">' . rd_score_html($r['score'] ?? null, $r['pos'] ?? null) . '</td><td class="num" data-v="' . ($r && $r['pos'] ? -$r['pos'] : '') . '">' . ($r && $r['pos'] ? '#' . lc_n($r['pos']) : '<span class="muted">—</span>') . '</td>'
            . ($edges ? '<td class="nowrap">' . ($r && $r['rd'] ? '<form method="post" action="' . e(url('/refdomains/lists')) . '">' . csrf_field() . '<input type="hidden" name="domain" value="' . e($d) . '"><button class="textbtn">Lấy danh sách</button></form>' : '') . '</td>' : '')
            . '</tr>';
    }
    return $h . '</tbody></table></section>';
}

/** Xuất file từ kết quả đã có; $_POST['domains'] (nếu có) quyết định các tên và thứ tự. */
function rd_export(array $list, array $hit, string $release, string $name, string $fmt): never
{
    $want = rd_parse((string) ($_POST['domains'] ?? ''))[0];
    if ($want) {
        $in   = array_flip($list);
        $list = array_values(array_filter($want, fn($d) => isset($in[$d])));
    }
    $rows = [['STT', 'Tên miền', 'RD chất lượng ước tính (Common Crawl)', 'Điểm CC (0-100)', 'Hạng harmonic centrality', 'Bản dữ liệu']];
    foreach ($list as $i => $d) {
        $r      = $hit[$d] ?? null;
        $rows[] = [$i + 1, $d, $r ? $r['rd'] : 0, $r && $r['score'] !== null ? $r['score'] : '', $r && $r['pos'] ? $r['pos'] : '', $release];
    }
    rd_send_rows($rows, $name, $fmt, [6, 34, 16, 12, 16, 26]);
}

/** Trang tra cứu: ô nhập tên miền, lịch sử các lô đã tra, tìm một tên trong lịch sử. POST: tra và lưu thành lô mới. */
function page_rd(): void
{
    $user = require_login();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        do_rd_lookup($user);
    }
    $m   = cc_meta();
    $h   = rd_data_note();
    $h  .= '<section class="panel"><h2>Tra ref domain</h2><form method="post" action="' . e(url('/refdomains')) . '">' . csrf_field()
        . '<label>Tên miền, mỗi dòng một tên (tối đa ' . lc_n(CC_MAX_LOOKUP) . ')<textarea name="domains" rows="7" required spellcheck="false" placeholder="tenmien.com&#10;https://www.website.vn/bai-viet&#10;shop.ten-mien.net"></textarea>'
        . '<span class="hint">Nhận cả URL; tên miền con được tính theo tên miền chính. Mỗi lần tra được lưu thành một lô trong <b>Lịch sử tra</b> bên dưới để xem lại, không cần tra lại.</span></label>'
        . '<label>Tên lô (không bắt buộc)<input name="name" maxlength="150" placeholder="Ví dụ: Lô coinmarketcap.com có thể đăng ký"></label>'
        . '<p class="lc-actions"><button class="btn"' . ($m ? '' : ' disabled') . '>Tra ref domain</button></p></form></section>';

    // Tìm một tên miền trong các lô đã tra
    $qd = trim((string) ($_GET['q'] ?? ''));
    $qn = $qd !== '' ? dc_norm($qd) : null;
    $h .= '<section class="panel flush"><div class="panelhead pad rd-head"><h2>Lịch sử tra</h2>'
        . '<form method="get" action="' . e(url('/refdomains')) . '" class="rd-find"><input type="search" name="q" value="' . e($qd) . '" placeholder="Tìm tên miền đã tra" aria-label="Tìm tên miền trong lịch sử tra"><button class="btn quiet">Tìm</button>'
        . ($qd !== '' ? '<a class="textbtn" href="' . e(url('/refdomains')) . '">Bỏ tìm</a>' : '') . '</form></div>';
    if ($qd !== '') {
        if (!$qn) {
            $h .= '<p class="pad hint">“' . e($qd) . '” không phải tên miền.</p></section>';
        } else {
            $pat  = '%' . "\n" . strtr($qn[0], ['!' => '!!', '%' => '!%', '_' => '!_']) . "\t%";
            $hits = rows("SELECT id, name, release_name, created_at, results FROM rd_lookups WHERE user_id = ? AND results LIKE ? ESCAPE '!' ORDER BY id DESC LIMIT 50", [$user['id'], $pat]);
            $h   .= '<table class="lc-table lc-list"><thead><tr><th>Ngày tra</th><th>Lô</th><th class="num">RD chất lượng (ước tính)</th><th>Điểm CC</th><th>Bản dữ liệu</th></tr></thead><tbody>';
            foreach ($hits as $l) {
                $r  = rd_unpack((string) preg_match('/\n(' . preg_quote($qn[0], '/') . '\t[^\n]*)/', (string) $l['results'], $mm) ? $mm[1] : '')[1][$qn[0]] ?? null;
                $h .= '<tr><td class="nowrap">' . e(lc_dt($l['created_at'])) . '</td><td><a href="' . e(rd_lot_url((int) $l['id'])) . '"><b>' . e($l['name']) . '</b></a></td>'
                    . '<td class="num">' . ($r ? '<b>' . lc_n($r['rd']) . '</b>' : '<span class="muted">0</span>') . '</td><td>' . rd_score_html($r['score'] ?? null, $r['pos'] ?? null) . '</td>'
                    . '<td>' . e((string) $l['release_name']) . ($m && $l['release_name'] !== $m['release'] ? ' <span class="badge muted">bản cũ</span>' : '') . '</td></tr>';
            }
            if (!$hits) {
                $h .= '<tr><td colspan="5" class="muted">Chưa tra ' . e($qn[0]) . ' lần nào.</td></tr>';
            }
            $h .= '</tbody></table></section>';
        }
    } else {
        $per   = 30;
        $page  = max(1, (int) ($_GET['p'] ?? 1));
        $total = (int) val('SELECT COUNT(*) FROM rd_lookups WHERE user_id = ?', [$user['id']]);
        $list  = rows('SELECT id, name, n, bad, hits, top_rd, release_name, created_at, updated_at FROM rd_lookups WHERE user_id = ? ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$user['id']]);
        $h    .= '<table class="lc-table lc-list"><thead><tr><th>Ngày tra</th><th>Lô</th><th class="num">Số tên</th><th class="num">Có ref domain</th><th class="num">RD cao nhất</th><th>Bản dữ liệu</th><th><span class="sr-only">Xóa</span></th></tr></thead><tbody>';
        foreach ($list as $l) {
            $old = $m && $l['release_name'] !== $m['release'];
            $h  .= '<tr><td class="nowrap">' . e(lc_dt($l['updated_at'] ?: $l['created_at'])) . '</td><td class="lc-name"><a href="' . e(rd_lot_url((int) $l['id'])) . '"><b>' . e($l['name']) . '</b></a></td>'
                . '<td class="num">' . lc_n((int) $l['n']) . '</td><td class="num"><b class="goodnum">' . lc_n((int) $l['hits']) . '</b></td><td class="num">' . lc_n((int) $l['top_rd']) . '</td>'
                . '<td class="nowrap">' . e((string) $l['release_name']) . ($old ? ' <span class="badge muted" title="Tra theo bản dữ liệu cũ; mở lô để tra lại theo bản mới">bản cũ</span>' : '') . '</td>'
                . '<td class="nowrap"><form method="post" action="' . e(rd_lot_url((int) $l['id'])) . '" data-confirm="Xóa lô “' . e($l['name']) . '” khỏi lịch sử?">' . csrf_field() . '<button class="textbtn danger" name="act" value="delete">Xóa</button></form></td></tr>';
        }
        if (!$list) {
            $h .= '<tr><td colspan="7" class="muted">Chưa tra lô nào. Dán danh sách tên miền ở ô phía trên để bắt đầu.</td></tr>';
        }
        $h .= '</tbody></table></section>' . lc_pager($total, $page, $per, fn(int $p) => url('/refdomains', $p > 1 ? ['p' => $p] : []));
    }
    $h .= '<section class="panel"><h2>Cách tính</h2><ul class="rd-how">'
        . '<li><b>RD chất lượng (ước tính)</b>: số tên miền khác có link trỏ tới tên miền này trong các trang Common Crawl thu thập 3 tháng của bản dữ liệu. Common Crawl chủ yếu đọc website thật, hầu như bỏ qua site tự sinh / spam, nên số này thường chỉ bằng một phần nhỏ “Ref. domains” của Ahrefs (với tên miền crypto hết hạn có khi chỉ 1%), nhưng bám sát DR hơn. Không có số backlink.</li>'
        . '<li><b>Điểm CC</b> (0–100): đổi hạng harmonic centrality của Common Crawl theo thang log; 100 là tên miền đứng đầu. Dùng tương tự DR để so sánh, không phải DR của Ahrefs.</li>'
        . '<li>Dữ liệu cập nhật khi quản trị viên tải bản phát hành mới (khoảng mỗi quý), chậm 1–3 tháng so với hiện tại. Lô tra theo bản cũ được đánh dấu “bản cũ”; mở lô và bấm <b>Tra lại theo bản mới</b> khi cần.</li></ul>'
        . (cc_has_edges() ? '<p><a class="btn quiet" href="' . e(url('/refdomains/lists')) . '">Các danh sách ref domain đã lấy</a></p>' : '') . '</section>';
    rd_render('Check ref domain', $h);
}

/** Tra danh sách vừa dán và lưu thành lô. Cùng danh sách, cùng bản dữ liệu đã tra rồi thì mở lại lô cũ, không tra lại. */
function do_rd_lookup(array $user): never
{
    $m = cc_meta();
    [$list, $bad] = rd_parse((string) ($_POST['domains'] ?? ''));
    if (!$m) {
        flash('Chưa có dữ liệu Common Crawl trên máy chủ.', 'err');
        redirect('/refdomains');
    }
    if (!$list) {
        flash('Chưa có tên miền hợp lệ nào. Mỗi dòng cần là một tên miền dạng tenmien.com.', 'err');
        redirect('/refdomains');
    }
    $sorted = $list;
    sort($sorted);
    $hash = md5(implode("\n", $sorted));
    $have = row('SELECT id, name, created_at FROM rd_lookups WHERE user_id = ? AND list_hash = ? AND release_name = ? ORDER BY id DESC LIMIT 1', [$user['id'], $hash, $m['release']]);
    if ($have) {
        flash('Danh sách này đã tra lúc ' . lc_dt($have['created_at']) . ' (lô “' . $have['name'] . '”) theo đúng bản dữ liệu hiện tại, nên mở lại kết quả cũ, không tra lại.');
        redirect('/refdomains/history/' . (int) $have['id']);
    }
    $hit  = cc_lookup($list);
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: (count($list) === 1 ? $list[0] : $list[0] . ' và ' . lc_n(count($list) - 1) . ' tên khác');
    $top  = $hit ? max(array_column($hit, 'rd')) : 0;
    $hits = count(array_filter($hit, fn($r) => $r['rd'] > 0));
    q('INSERT INTO rd_lookups (user_id, name, n, bad, hits, top_rd, release_name, list_hash, results, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$user['id'], $name, count($list), $bad, $hits, $top, $m['release'], $hash, rd_pack($list, $hit), now()]);
    redirect('/refdomains/history/' . (int) db()->lastInsertId());
}

/** Xem lại một lô đã tra. */
function page_rd_lot(int $id): void
{
    $user = require_login();
    $l    = rd_lot($id, (int) $user['id']);
    if (!$l) {
        rd_render('Không tìm thấy lô', '<section class="panel empty"><h2>Không tìm thấy lô này</h2><p><a href="' . e(url('/refdomains')) . '">Về Check ref domain</a></p></section>', [['Check ref domain', '/refdomains']]);
        return;
    }
    $m           = cc_meta();
    [$list, $hit] = rd_unpack((string) $l['results']);
    $h  = '';
    if ($m && $l['release_name'] !== $m['release']) {
        $h .= '<div class="flash warn" role="status">Lô này tra theo bản dữ liệu <b>' . e((string) $l['release_name']) . '</b>; máy chủ đã có bản mới <b>' . e($m['release']) . '</b>.'
            . ' <form method="post" action="' . e(rd_lot_url($id)) . '" class="inline">' . csrf_field() . '<button class="btn quiet" name="act" value="refresh">Tra lại theo bản mới</button></form></div>';
    }
    $h .= '<section class="panel"><div class="rd-lothead"><p class="hint">Tra lúc <b>' . e(lc_dt($l['created_at'])) . '</b>' . ($l['updated_at'] ? ', tra lại lúc <b>' . e(lc_dt($l['updated_at'])) . '</b>' : '')
        . ' · bản dữ liệu <b>' . e((string) $l['release_name']) . '</b> · ' . lc_n((int) $l['n']) . ' tên, <b>' . lc_n((int) $l['hits']) . '</b> tên có ref domain.</p>'
        . '<form method="post" action="' . e(rd_lot_url($id)) . '" class="rd-rename">' . csrf_field() . '<input name="name" value="' . e($l['name']) . '" maxlength="150" aria-label="Tên lô"><button class="btn quiet" name="act" value="rename">Đổi tên</button></form></div></section>';
    $h .= rd_results_html($list, $hit, (int) $l['bad'], rd_lot_url($id), 'Kết quả', ['lot' => $id, 'name' => $l['name'], 'watched' => dw_watched((int) $user['id'], $list)]);
    $h .= '<section class="panel foot"><span class="hint">Kết quả lưu sẵn, mở lại không tốn lượt tra. <a href="' . e(url('/refdomains')) . '">Tra lô mới</a></span>'
        . '<form method="post" action="' . e(rd_lot_url($id)) . '" data-confirm="Xóa lô “' . e($l['name']) . '” khỏi lịch sử?">' . csrf_field() . '<button class="textbtn danger" name="act" value="delete">Xóa lô</button></form></section>';
    rd_render($l['name'], $h, [['Check ref domain', '/refdomains'], ['Lịch sử tra', '/refdomains']]);
}

/** Thao tác trên lô: xuất file, đổi tên, tra lại theo bản dữ liệu mới, xóa. */
function do_rd_lot(int $id): never
{
    $user = require_login();
    $l    = rd_lot($id, (int) $user['id']);
    if (!$l) {
        redirect('/refdomains');
    }
    $fmt = (string) ($_POST['fmt'] ?? '');
    $act = (string) ($_POST['act'] ?? '');
    if (in_array($fmt, ['csv', 'xlsx'], true)) {
        [$list, $hit] = rd_unpack((string) $l['results']);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $l['name']) ?: '')), '-');
        rd_export($list, $hit, (string) $l['release_name'], 'ref-domain-' . ($slug !== '' ? substr($slug, 0, 60) . '-' : '') . $id, $fmt);
    }
    if ($act === 'delete') {
        q('DELETE FROM rd_lookups WHERE id = ?', [$id]);
        flash('Đã xóa lô “' . $l['name'] . '”.');
        redirect('/refdomains');
    }
    if ($act === 'rename') {
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
        if ($name !== '') {
            q('UPDATE rd_lookups SET name = ? WHERE id = ?', [$name, $id]);
        }
        redirect('/refdomains/history/' . $id);
    }
    if ($act === 'refresh' && ($m = cc_meta())) {
        $list = rd_unpack((string) $l['results'])[0];
        $hit  = cc_lookup($list);
        q('UPDATE rd_lookups SET results = ?, hits = ?, top_rd = ?, release_name = ?, updated_at = ? WHERE id = ?',
            [rd_pack($list, $hit), count(array_filter($hit, fn($r) => $r['rd'] > 0)), $hit ? max(array_column($hit, 'rd')) : 0, $m['release'], now(), $id]);
        flash('Đã tra lại ' . lc_n(count($list)) . ' tên theo bản dữ liệu ' . $m['release'] . '.');
    }
    redirect('/refdomains/history/' . $id);
}

/** Gửi bảng ra file CSV / Excel. */
function rd_send_rows(array $rows, string $name, string $fmt, array $widths): never
{
    session_release();
    if ($fmt !== 'csv' && Xlsx::available()) {
        $bytes = Xlsx::build(['Ref domain' => [$rows, $widths]]);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $name . '.xlsx"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $r) {
        fputcsv($out, array_map(fn($x) => is_string($x) && preg_match('/^[=+\-@]/', $x) ? "'" . $x : $x, $r), ',', '"', '');
    }
    exit;
}

/** Xếp hàng lấy danh sách ref domain cho một tên. */
function do_rd_list_create(): never
{
    $user = require_login();
    $d    = dc_norm((string) ($_POST['domain'] ?? ''));
    if (!$d || !cc_meta() || !cc_has_edges()) {
        flash('Chưa lấy được danh sách: máy chủ không giữ file liên kết của Common Crawl (bật ở Cài đặt dữ liệu ref domain).', 'err');
        redirect('/refdomains');
    }
    $have = row("SELECT id FROM cc_lists WHERE user_id = ? AND domain = ? AND (status IN ('wait','run') OR (status = 'done' AND release_name = ?)) ORDER BY id DESC LIMIT 1", [$user['id'], $d[0], cc_meta()['release']]);
    if ($have) {
        redirect('/refdomains/lists/' . (int) $have['id']);
    }
    if ((int) val("SELECT COUNT(*) FROM cc_lists WHERE user_id = ? AND status IN ('wait','run')", [$user['id']]) >= 50) {
        flash('Đang có 50 tên chờ lấy danh sách. Đợi xong bớt rồi thêm.', 'err');
        redirect('/refdomains/lists');
    }
    q('INSERT INTO cc_lists (user_id, domain, status, created_at) VALUES (?,?,?,?)', [$user['id'], $d[0], 'wait', now()]);
    flash('Đã xếp hàng lấy danh sách ref domain của ' . $d[0] . '. Mỗi lượt đọc file liên kết mất khoảng 30–60 phút (tối đa ' . CC_LIST_TARGETS . ' tên một lượt), tool tự chạy nền.');
    redirect('/refdomains/lists');
}

function rd_list_badge(array $l): string
{
    return match ($l['status']) {
        'wait'  => lc_badge('Đang chờ', 'muted'),
        'run'   => lc_badge('Đang lấy', 'warning'),
        'done'  => lc_badge('Xong', 'good'),
        default => lc_badge('Lỗi', 'critical'),
    };
}

function page_rd_lists(): void
{
    $user = require_login();
    $list = rows('SELECT * FROM cc_lists WHERE user_id = ? ORDER BY id DESC LIMIT 200', [$user['id']]);
    $st   = cc_state();
    $h    = rd_data_note();
    if ($st['step'] === 'lists' && cc_running()) {
        $h .= '<p class="hint">' . e((string) $st['msg']) . ' (' . e((string) $st['pct']) . '%)</p>';
    }
    $h .= '<section class="panel flush"><table class="lc-list"><thead><tr><th>Ngày</th><th>Tên miền</th><th class="num">Ref domain</th><th>Tình trạng</th></tr></thead><tbody>';
    foreach ($list as $l) {
        $h .= '<tr><td class="nowrap">' . e(lc_dt($l['created_at'])) . '</td><td><a href="' . e(url('/refdomains/lists/' . (int) $l['id'])) . '"><b>' . e($l['domain']) . '</b></a>' . ($l['note'] ? '<small class="cellnote">' . e($l['note']) . '</small>' : '') . '</td>'
            . '<td class="num">' . ($l['status'] === 'done' ? lc_n((int) $l['total']) : '<span class="muted">—</span>') . '</td><td>' . rd_list_badge($l) . '</td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="4" class="muted">Chưa lấy danh sách nào. Ở trang Check ref domain, bấm “Lấy danh sách” cạnh một tên miền.</td></tr>';
    }
    $h .= '</tbody></table></section>';
    rd_render('Danh sách ref domain', $h, [['Check ref domain', '/refdomains']]);
}

function page_rd_list(int $id): void
{
    $user = require_login();
    $l    = row('SELECT * FROM cc_lists WHERE id = ? AND user_id = ?', [$id, $user['id']]);
    if (!$l) {
        http_response_code(404);
        rd_render('Không tìm thấy danh sách', '<section class="panel empty"><h2>Không tìm thấy danh sách này</h2><p><a href="' . e(url('/refdomains/lists')) . '">Về các danh sách</a></p></section>');
        return;
    }
    $fmt = (string) ($_GET['fmt'] ?? '');
    if ($l['status'] === 'done' && in_array($fmt, ['csv', 'xlsx'], true)) {
        $rows = [['STT', 'Ref domain', 'Ref domain của tên đó', 'Điểm CC']];
        foreach (cc_list_rows($id) as $i => $r) {
            $rows[] = [$i + 1, $r[0], $r[1], $r[2] ?? ''];
        }
        rd_send_rows($rows, 'ref-domain-' . preg_replace('/[^a-z0-9.-]/', '', $l['domain']) . '-' . gmdate('Ymd', time() + 7 * 3600), $fmt, [6, 36, 18, 10]);
    }
    $h = '';
    if ($l['status'] !== 'done') {
        $h .= '<section class="panel"><p>' . rd_list_badge($l) . ' ' . ($l['status'] === 'err' ? e((string) $l['note']) : 'Tool đọc file liên kết của Common Crawl ở chế độ nền, mỗi lượt khoảng 30–60 phút. Tải lại trang sau để xem kết quả.') . '</p></section>';
    } else {
        $rows = cc_list_rows($id, CC_LIST_SHOW);
        $h   .= '<p class="hint">' . lc_n((int) $l['total']) . ' tên miền trỏ link tới <b>' . e($l['domain']) . '</b> (bản ' . e((string) $l['release_name']) . '), xếp theo điểm CC rồi số ref domain của chính tên đó. '
            . ((int) $l['total'] > CC_LIST_SHOW ? 'Trang này hiện ' . lc_n(CC_LIST_SHOW) . ' tên đầu; tải file để có đủ.' : '') . '</p>'
            . '<p class="lc-actions"><a class="btn quiet" href="' . e(url('/refdomains/lists/' . $id, ['fmt' => 'xlsx'])) . '">Xuất Excel</a><a class="btn quiet" href="' . e(url('/refdomains/lists/' . $id, ['fmt' => 'csv'])) . '">Xuất CSV</a></p>'
            . '<section class="panel flush"><table class="lc-table rd-table" data-sort-table><thead><tr><th class="num" data-sort="num">#</th><th data-sort="text">Ref domain</th><th class="num" data-sort="num">Ref domain của tên đó</th><th data-sort="num">Điểm CC</th></tr></thead><tbody>';
        foreach ($rows as $i => $r) {
            $h .= '<tr><td class="num muted" data-v="' . ($i + 1) . '">' . ($i + 1) . '</td><td data-v="' . e($r[0]) . '"><a href="https://' . e($r[0]) . '/" target="_blank" rel="noopener noreferrer nofollow">' . e($r[0]) . '</a></td><td class="num" data-v="' . $r[1] . '">' . lc_n($r[1]) . '</td><td data-v="' . ($r[2] ?? '') . '">' . rd_score_html($r[2], null) . '</td></tr>';
        }
        $h .= (!$rows ? '<tr><td colspan="4" class="muted">Không có tên miền nào trỏ tới trong bản dữ liệu này.</td></tr>' : '') . '</tbody></table></section>';
    }
    rd_render('Ref domain của ' . $l['domain'], $h, [['Check ref domain', '/refdomains'], ['Danh sách', '/refdomains/lists']], '<p class="sub">Các tên miền trỏ link tới ' . e($l['domain']) . ' theo Common Crawl.</p>');
}

/* ---------- Cài đặt (quản trị viên) ---------- */

function page_rd_settings(): void
{
    $user = require_login();
    if (!$user['is_admin']) {
        render('Cài đặt dữ liệu ref domain', '<section class="panel empty"><h2>Chỉ quản trị viên xem được trang này</h2></section>', ['nav' => 'settings']);
        return;
    }
    $m       = cc_meta();
    $st      = cc_state();
    $running = cc_running();
    $busy    = $st['want'] === 'build';
    $known   = is_file(APP_ROOT . '/storage/cc-releases.json') ? (json_decode((string) file_get_contents(APP_ROOT . '/storage/cc-releases.json'), true) ?: []) : [];
    $h       = cron_note();
    $h      .= '<section class="panel"><h2>Dữ liệu đang dùng</h2>';
    if ($m) {
        $h .= '<p>Bản <b>' . e($m['release']) . '</b>: ' . lc_n((int) $m['domains']) . ' tên miền (' . lc_n((int) $m['with_rd']) . ' tên có ref domain), ' . lc_n((int) $m['edges']) . ' cặp liên kết. Xử lý xong ' . e(lc_dt($m['built_at'])) . '.'
            . ($m['keep_edges'] ? ' Có giữ file liên kết: lấy được danh sách ref domain.' : ' Không giữ file liên kết (chỉ có số ref domain và điểm).') . '</p>';
    } else {
        $h .= '<p class="muted">Chưa có dữ liệu. Các trang Check ref domain và cột Ref domain trong lô Check tên miền sẽ trống cho tới khi tải xong.</p>';
    }
    $h .= '<p class="hint">Dung lượng đang dùng trong <code>storage/ccgraph/</code>: <b>' . e(cc_size_text(cc_disk_usage())) . '</b>. Ổ đĩa còn trống: ' . e(cc_size_text((int) @disk_free_space(APP_ROOT . '/storage'))) . '.</p></section>';

    if ($busy || $running || in_array($st['step'], ['error', 'stopped'], true)) {
        $h .= '<section class="panel"><h2>Tiến trình</h2>';
        if ($busy) {
            $h .= '<p><b>' . e($st['msg'] ?: 'Đang chờ cron bắt đầu (trong vòng 1 phút)') . '</b></p><div class="bar"><span style="width:' . e(number_format((float) $st['pct'], 1, '.', '')) . '%"></span></div>'
                . '<p class="hint">Bản ' . e($st['release'] ?: 'mới nhất') . '. Bắt đầu ' . e(lc_dt($st['started_at'] ?: now())) . ', cập nhật ' . e(lc_dt($st['updated_at'] ?: now())) . '. Chạy nền trong tiến trình cron, đóng trang không sao. Tải lại trang để xem tiến độ.</p>'
                . '<form method="post" action="' . e(url('/settings/refdomains')) . '">' . csrf_field() . '<button class="btn quiet" name="act" value="stop">Dừng</button></form>';
        } elseif ($st['step'] === 'error') {
            $h .= '<p class="flash err">Lỗi: ' . e((string) $st['error']) . '</p>';
        } elseif ($st['step'] === 'stopped') {
            $h .= '<p>' . e((string) $st['msg']) . '</p>';
        } elseif ($running) {
            $h .= '<p>' . e((string) $st['msg']) . ' (' . e((string) $st['pct']) . '%)</p>';
        }
        $h .= '</section>';
    }

    if (!$busy) {
        $opts = '<option value="latest">Mới nhất (tự tìm)</option>';
        foreach ($known as $r) {
            $opts .= '<option value="' . e($r) . '"' . ($m && $m['release'] === $r ? ' disabled' : '') . '>' . e($r) . ($m && $m['release'] === $r ? ' (đang dùng)' : '') . '</option>';
        }
        $h .= '<section class="panel"><h2>' . ($m ? 'Cập nhật bản mới' : 'Tải và xử lý dữ liệu') . '</h2><form method="post" action="' . e(url('/settings/refdomains')) . '">' . csrf_field()
            . '<p>Tool tải 3 file công khai của Common Crawl (danh sách tên miền khoảng 0,9 GB, bảng xếp hạng khoảng 2,2 GB, danh sách liên kết khoảng 13,6 GB), tự đếm ref domain rồi xóa file tạm. '
            . 'Mất khoảng 1–2 giờ, cần khoảng 17 GB trống trong lúc chạy; xong còn khoảng 2–3 GB. Bản mới thay bản cũ, không cộng dồn.</p>'
            . '<div class="lc-grid"><label>Bản phát hành<select name="release">' . $opts . '</select></label><label>Hoặc gõ tên bản<input name="release_custom" placeholder="vd. cc-main-2026-may-jun-jul" spellcheck="false" autocomplete="off"></label></div>'
            . '<label class="chk"><input type="checkbox" name="keep_edges" value="1"' . ($m && $m['keep_edges'] ? ' checked' : '') . '> <b>Giữ file liên kết (thêm khoảng 13,6 GB)</b> <span class="muted">để lấy được danh sách ref domain của từng tên. Không tick thì chỉ có số ref domain và điểm.</span></label>'
            . '<p class="lc-actions"><button class="btn" name="act" value="start">' . ($st['step'] === 'stopped' ? 'Chạy tiếp' : 'Tải và xử lý') . '</button><button class="btn quiet" name="act" value="discover">Tìm bản mới trên Common Crawl</button></p></form></section>';
    }

    $h .= '<section class="panel"><h2>Xóa dữ liệu</h2><p>Xóa toàn bộ thư mục <code>storage/ccgraph/</code> để trả lại dung lượng. Các chức năng khác không bị ảnh hưởng; số ref domain đã ghi trong các lô Check tên miền vẫn giữ.</p>'
        . '<form method="post" action="' . e(url('/settings/refdomains')) . '" data-confirm="Xóa toàn bộ dữ liệu Common Crawl trên máy chủ?">' . csrf_field()
        . '<button class="btn quiet lc-danger" name="act" value="delete"' . ($running || $busy ? ' disabled title="Dừng tiến trình trước khi xóa"' : '') . '>Xóa dữ liệu Common Crawl</button></form>'
        . '<p class="hint">Hoặc chạy trên VPS: <code>rm -rf ' . e(cc_dir()) . '</code></p></section>';
    render('Cài đặt dữ liệu ref domain', $h, ['nav' => 'settings', 'crumbs' => [['Cài đặt', '/settings']],
        'sub' => '<p class="sub">Tải dữ liệu mở của Common Crawl về máy chủ để tính ref domain và điểm uy tín, miễn phí.</p>']);
}

function do_rd_settings(): never
{
    $user = require_login();
    if (!$user['is_admin']) {
        redirect('/settings');
    }
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'discover') {
        $found = cc_discover(true);
        flash($found ? 'Common Crawl đang có ' . count($found) . ' bản: ' . implode(', ', array_slice($found, 0, 6)) . '.' : 'Không liên lạc được máy chủ Common Crawl hoặc không thấy bản nào.', $found ? 'ok' : 'err');
    } elseif ($act === 'start') {
        $rel = trim((string) ($_POST['release_custom'] ?? '')) ?: (string) ($_POST['release'] ?? 'latest');
        if ($rel !== 'latest' && !cc_valid_release($rel)) {
            flash('Tên bản không đúng dạng, ví dụ cc-main-2026-may-jun-jul.', 'err');
            redirect('/settings/refdomains');
        }
        $free = (int) @disk_free_space(APP_ROOT . '/storage');
        if ($free && $free < 18 * (1 << 30) && cc_state()['step'] !== 'stopped') {
            flash('Ổ đĩa chỉ còn ' . cc_size_text($free) . ', cần khoảng 18 GB trống để tải và xử lý.', 'err');
            redirect('/settings/refdomains');
        }
        $st = cc_state();
        cc_state_set(['want' => 'build', 'release' => $st['step'] === 'stopped' && $rel === 'latest' ? $st['release'] : $rel, 'keep_edges' => !empty($_POST['keep_edges']), 'cancel' => false, 'error' => '',
            'step' => 'queued', 'pct' => 0, 'msg' => 'Đang chờ cron bắt đầu (trong vòng 1 phút)', 'started_at' => now()]);
        flash('Đã yêu cầu tải và xử lý dữ liệu Common Crawl. Tác vụ nền bắt đầu trong vòng 1 phút, mất khoảng 1–2 giờ.');
    } elseif ($act === 'stop') {
        cc_state_set(['cancel' => true, 'want' => cc_running() ? 'build' : '', 'step' => cc_running() ? cc_state()['step'] : 'stopped', 'msg' => cc_running() ? 'Đang dừng…' : 'Đã dừng.']);
        flash('Đã gửi yêu cầu dừng. Phần đã tải được giữ lại, bấm Chạy tiếp để làm tiếp.');
    } elseif ($act === 'delete') {
        flash(cc_delete_all() ? 'Đã xóa dữ liệu Common Crawl.' : 'Đang có tiến trình chạy, hãy dừng trước rồi xóa.', cc_running() ? 'err' : 'ok');
    }
    redirect('/settings/refdomains');
}
