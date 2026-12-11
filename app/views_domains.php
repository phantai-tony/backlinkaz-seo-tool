<?php
/** Check tên miền hết hạn: danh sách lô, tạo lô, trang lô, xuất file. Phần tra cứu ở app/DomainCheck.php. */
declare(strict_types=1);

function dc_vbadge(string $v): string
{
    [$label, $kind, $why] = DC_VERDICTS[$v] ?? [$v, 'muted', ''];
    return '<span class="badge ' . e($kind) . '" title="' . e($why) . '">' . e($label) . '</span>';
}

function dc_url(int $id, string $more = '', array $query = []): string
{
    return url('/domains/' . $id . $more, $query);
}

/** Các ô của một dòng (trang lô và cập nhật trực tiếp khi đang chạy). */
function dc_row_html(array $it, int $no, ?array $watched = null): string
{
    $watched ??= dw_watched((int) (current_user()['id'] ?? 0), [(string) $it['domain']]);
    $left = dc_days_left($it['expires_on']);
    $leftTxt = $left === null ? '<span class="muted">—</span>' : ($left < 0 ? '<b class="hot">Quá ' . lc_n(-$left) . ' ngày</b>' : ($left <= DC_SOON_DAYS ? '<b class="warn-text">' . lc_n($left) . ' ngày</b>' : lc_n($left) . ' ngày'));
    $note = array_filter([dc_notable_statuses($it['statuses']), (string) $it['note']]);
    $src  = ['rdap' => 'RDAP', 'whois' => 'WHOIS', 'dns' => 'DNS'][(string) $it['source']] ?? '';
    return '<td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $it['id'] . '" aria-label="Chọn ' . e($it['domain']) . '"></td>'
        . '<td class="num muted dc-no">' . $no . '</td>'
        . '<td class="dc-domain"><b>' . e($it['domain']) . '</b>'
        . (isset($watched[$it['domain']]) ? dw_mark_html($watched[$it['domain']]) : '<button class="textbtn dw-add" type="submit" name="one" value="' . (int) $it['id'] . '" formaction="' . e(url('/domain-watch/add')) . '" title="Thêm tên này vào lô theo dõi đang chọn ở thanh trên bảng">＋ theo dõi</button>')
        . dc_ah_html($it) . dc_cc_html($it) . dc_refs_html($it) . ($it['nameservers'] ? '<small class="cellnote">NS: ' . e(short((string) $it['nameservers'], 70)) . '</small>' : '') . '</td>'
        . '<td class="dc-res"' . ($it['statuses'] ? ' title="Trạng thái đầy đủ: ' . e((string) $it['statuses']) . '"' : '') . '>' . dc_vbadge((string) $it['verdict']) . ($note ? '<small class="cellnote">' . e(short(implode('. ', $note), 160)) . '</small>' : '') . '</td>'
        . '<td class="nowrap">' . ($it['created_on'] ? e(lc_dt($it['created_on'], 'd/m/Y')) : '<span class="muted">—</span>') . '</td>'
        . '<td class="nowrap">' . ($it['expires_on'] ? e(lc_dt($it['expires_on'], 'd/m/Y')) : '<span class="muted">—</span>') . '</td>'
        . '<td class="nowrap">' . $leftTxt . '</td>'
        . '<td class="dc-wb">' . dc_wb_html($it) . '</td>'
        . '<td class="dc-reg">' . ($it['registrar'] ? e(short((string) $it['registrar'], 40)) : '<span class="muted">—</span>')
        . '<small class="cellnote"><span title="Nguồn dữ liệu">' . e($src ?: '—') . '</span> · <a href="' . e(dc_manual_url((string) $it['domain'], (string) $it['tld'])) . '" target="_blank" rel="noopener noreferrer" title="Tra tay ở ' . ($it['tld'] === 'vn' ? 'cổng tracuutenmien.gov.vn của VNNIC' : 'ICANN Lookup') . '">tra tay ↗</a>'
        . (in_array($it['verdict'], ['available', 'ask_reg', 'premium'], true) ? ' · <a href="' . e(dc_registrar_url((string) $it['domain'])) . '" target="_blank" rel="noopener noreferrer" title="Mở trang tìm tên miền của Namecheap: xem tên mua được không và giá">hỏi nhà đăng ký ↗</a>' : '') . '</small></td>';
}

/** Số link trỏ tới tên này trong lô quét / file (và trang đầu tiên thấy link). */
function dc_refs_html(array $it): string
{
    $n = (int) ($it['refs'] ?? 0);
    if (!$n) {
        return '';
    }
    $ref = (string) ($it['ref_url'] ?? '');
    $ref = preg_match('#^https?://#i', $ref) ? $ref : '';
    $from = $ref !== '' ? ' · từ <a href="' . e($ref) . '" target="_blank" rel="noopener noreferrer nofollow" title="' . e($ref) . '">' . e(short(preg_replace('#^https?://(www\.)?#', '', $ref), 38)) . '</a>' : '';
    return '<small class="cellnote dc-refs"><b>' . lc_n($n) . ' link</b>' . $from . '</small>';
}

/** Ref domain và điểm CC (Common Crawl) của tên miền, khi đã có dữ liệu. */
function dc_cc_html(array $it): string
{
    if (($it['cc_rel'] ?? null) === null) {
        return '';
    }
    $rd = (int) $it['cc_rd'];
    return '<small class="cellnote dc-cc" title="RD chất lượng (ước tính): số website thật trỏ link về theo dữ liệu mở Common Crawl bản ' . e((string) $it['cc_rel']) . '; thường thấp hơn Ahrefs vì không đếm site tự sinh / spam"><span class="dc-ccrd' . ($rd ? '' : ' zero') . '">RD chất lượng ≈ ' . lc_n($rd) . '</span>'
        . ($it['cc_score'] !== null ? ' · điểm CC <b>' . (int) $it['cc_score'] . '</b>' : '') . '</small>';
}

/** Chỉ số Ahrefs đã nhập từ file Batch Analysis. */
function dc_ah_html(array $it): string
{
    if (($it['ah_at'] ?? null) === null) {
        return '';
    }
    $dr = $it['ah_dr'] !== null ? (float) $it['ah_dr'] : null;
    return '<small class="cellnote dc-ah" title="Theo file Ahrefs nhập ' . e(lc_dt((string) $it['ah_at'])) . '">Ahrefs: ' . ($dr !== null ? '<b class="dc-dr' . ($dr >= 20 ? ' hi' : '') . '">DR ' . e(rtrim(rtrim(number_format($dr, 1, '.', ''), '0'), '.')) . '</b>' : '')
        . ($it['ah_rd'] !== null ? ' · ' . lc_n((int) $it['ah_rd']) . ' RD' : '') . ($it['ah_bl'] !== null ? ' · ' . lc_n((int) $it['ah_bl']) . ' backlink' : '') . '</small>';
}

/** Lịch sử Wayback: năm đầu – năm cuối, số năm, tiêu đề cũ, dấu hiệu spam. */
function dc_wb_html(array $it): string
{
    $st = (string) ($it['wb_state'] ?? '');
    if ($st === 'wait' || $st === 'run') {
        return '<span class="muted">Đang lấy…</span>';
    }
    if ($st === 'err') {
        return '<span class="muted" title="' . e((string) $it['wb_title']) . '">Không lấy được</span>';
    }
    if ($st !== 'done') {
        return '<span class="muted">—</span>';
    }
    if (!(int) $it['wb_years']) {
        return '<span class="muted">Chưa từng có bản lưu</span>';
    }
    $y1 = substr((string) $it['wb_first'], 0, 4);
    $y2 = substr((string) $it['wb_last'], 0, 4);
    $h  = '<a href="' . e(dh_wb_base() . '/web/*/' . $it['domain']) . '" target="_blank" rel="noopener noreferrer" title="Xem các bản lưu trên Wayback Machine"><b>' . e($y1 === $y2 ? $y1 : $y1 . '–' . $y2) . '</b></a> · ' . lc_n((int) $it['wb_years']) . ' năm';
    if ($it['wb_title']) {
        $h .= '<small class="cellnote" title="Tiêu đề bản lưu gần nhất">' . e(short((string) $it['wb_title'], 70)) . '</small>';
    }
    if ($it['wb_flag']) {
        $h .= '<small class="cellnote"><span class="badge serious" title="Bản lưu cũ có chữ: ' . e((string) $it['wb_flag']) . '">Dấu hiệu spam</span> <span class="muted">' . e(short((string) $it['wb_flag'], 40)) . '</span></small>';
    }
    return $h;
}

function dc_kpis_html(array $s): string
{
    $k = fn(string $label, int $v, string $sub, string $cls = ''): string => '<div><span>' . e($label) . '</span><b' . ($cls ? ' class="' . $cls . '"' : '') . '>' . lc_n($v) . '</b><small>' . e($sub) . '</small></div>';
    return '<div class="kpis kpis-big">'
        . $k('Tổng số tên miền', $s['total'], $s['queue'] ? lc_n($s['queue']) . ' đang chờ check' : ' ')
        . $k('Có thể đăng ký', $s['available'], implode(', ', array_filter([$s['ask_reg'] ? '+' . lc_n($s['ask_reg']) . ' cần hỏi nhà đăng ký (đuôi khác .com/.net/.org…)' : '', $s['maybe_free'] ? '+' . lc_n($s['maybe_free']) . ' cần xác nhận tay (.vn…)' : ''])) ?: 'chưa ai đăng ký', 'goodnum')
        . $k('Sắp bị xóa · chờ chuộc', $s['pending_del'] + $s['redemption'], 'canh để đăng ký khi được thả')
        . $k('Đã hết hạn', $s['expired'], 'trong thời gian gia hạn')
        . $k('Sắp hết hạn', $s['expiring'], 'dưới ' . DC_SOON_DAYS . ' ngày')
        . $k('Còn hạn / đã đăng ký', $s['active'] + $s['registered'], $s['error'] ? lc_n($s['error']) . ' chưa kiểm tra được' : ' ')
        . '</div>';
}

function dc_tabs_html(int $id, array $s, string $v, array $keep = []): string
{
    $tab = fn(string $key, string $label, int $n, string $tone): string => '<a href="' . e(dc_url($id, '', array_filter(['v' => $key ?: null] + $keep))) . '" class="t-' . $tone . ($v === $key ? ' on" aria-current="page"' : '"') . '>' . e($label) . ' <span>' . lc_n($n) . '</span></a>';
    $h   = $tab('', 'Tất cả', $s['total'], 'all') . ($s['buy'] || $v === 'buy' ? $tab('buy', 'Đáng chú ý để mua', $s['buy'], 'buy') : '') . ($s['spam'] || $v === 'spam' ? $tab('spam', 'Dấu hiệu spam', $s['spam'], 'spam') : '');
    foreach (DC_VERDICTS as $key => [$label, $tone]) {
        if ($s[$key] || $v === $key) {
            $h .= $tab($key, $label, $s[$key], $tone);
        }
    }
    return $h;
}

/** Số tên mỗi trang ở trang lô: chọn bằng ?n=, nhớ trong cookie cho các lần sau (mặc định 200). */
const DC_PER_PAGE = [50, 100, 200, 500, 1000];

function dc_per_page(): int
{
    $n = (int) ($_GET['n'] ?? 0);
    if (in_array($n, DC_PER_PAGE, true)) {
        if ((int) ($_COOKIE['dc_per'] ?? 0) !== $n) {
            setcookie('dc_per', (string) $n, ['expires' => time() + 365 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        }
        return $n;
    }
    $c = (int) ($_COOKIE['dc_per'] ?? 0);
    return in_array($c, DC_PER_PAGE, true) ? $c : 200;
}

/** Đuôi tên miền (phần sau tên chính: com, net, com.vn…) trong SQL; tên trong lô luôn là tên miền chính. */
const DC_SUFFIX_SQL = "SUBSTR(domain, INSTR(domain, '.') + 1)";

/** Đuôi hợp lệ từ ?tld= (bỏ dấu chấm đầu). */
function dc_tld_param(string $raw): string
{
    $t = strtolower(ltrim(trim($raw), '.'));
    return preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)?$/', $t) && strlen($t) <= 70 ? $t : '';
}

/** Số tên theo từng đuôi trong phần đang xem (theo bộ lọc kết quả), nhiều nhất trước. */
function dc_tld_counts(int $id, string $v): array
{
    $out = [];
    foreach (rows('SELECT ' . DC_SUFFIX_SQL . ' t, COUNT(*) n FROM dc_items WHERE batch_id = ?' . dc_view_where($v) . ' GROUP BY ' . DC_SUFFIX_SQL . ' ORDER BY COUNT(*) DESC, t', [$id]) as $r) {
        $out[(string) $r['t']] = (int) $r['n'];
    }
    return $out;
}

/** Số tên theo kết luận trong một đuôi (cho các tab lọc khi đang chọn đuôi). */
function dc_stats_tld(int $id, string $tld, array $s): array
{
    $w = ' AND ' . DC_SUFFIX_SQL . ' = ?';
    foreach (array_keys(DC_VERDICTS) as $k) {
        $s[$k] = 0;
    }
    foreach (rows('SELECT verdict, COUNT(*) n FROM dc_items WHERE batch_id = ?' . $w . ' GROUP BY verdict', [$id, $tld]) as $r) {
        $s[$r['verdict']] = (int) $r['n'];
    }
    $s['total'] = array_sum(array_map(fn($k) => $s[$k], array_keys(DC_VERDICTS)));
    $s['buy']   = array_sum(array_map(fn($k) => $s[$k], DC_BUYABLE));
    $s['spam']  = (int) val('SELECT COUNT(*) FROM dc_items WHERE batch_id = ? AND wb_flag IS NOT NULL' . $w, [$id, $tld]);
    return $s;
}

/* ---------- Danh sách lô + tạo lô ---------- */

const DC_SOURCES = ['paste' => 'Dán danh sách', 'site' => 'Quét website', 'wayback' => 'Quét Wayback', 'both' => 'Quét website + Wayback', 'import' => 'File backlink'];

/** Ô tạo lô: 3 cách (dán danh sách, quét từ website, nhập file backlink). */
function dc_create_html(string $new): string
{
    $tabs = ['paste' => ['Dán danh sách tên miền', 'domaincheck'], 'site' => ['Quét domain từ website', 'domainharvest'], 'import' => ['Nhập file backlink', 'backlinkimport']];
    $h    = '<section class="panel" id="new"><h2>Tạo lô check tên miền</h2><nav class="dc-src" aria-label="Cách lấy tên miền">';
    foreach ($tabs as $k => [$label, $ic]) {
        $h .= '<a href="' . e(url('/domain-check', $k === 'paste' ? [] : ['new' => $k])) . '#new" class="dc-src-' . $k . ($new === $k ? ' on" aria-current="page"' : '"') . '>' . svg_icon($ic, 18) . '<span>' . e($label) . '</span></a>';
    }
    $h   .= '</nav>';
    $name = '<div class="lc-grid"><label>Tên lô<input name="name" maxlength="150" placeholder="Có thể để trống"></label><label>Ghi chú<input name="note" maxlength="300" placeholder="Có thể để trống"></label></div>';
    if ($new === 'site') {
        $h .= '<form method="post" action="' . e(url('/domain-check')) . '">' . csrf_field() . '<input type="hidden" name="src" value="site">'
            . '<p class="hint">Công cụ đọc website, đi theo link nội bộ và gom mọi tên miền mà website trỏ link ra ngoài, rồi check từng tên. Website cũ thường trỏ tới nhiều website đã bỏ: nguồn tên miền hết hạn rất tốt. Website đã chết thì quét bằng <b>Wayback Machine</b> (bản lưu của archive.org).</p>'
            . '<div class="lc-grid"><label>Website cần quét<input name="target" required placeholder="vd. tenmien-cu.com" spellcheck="false" autocomplete="off"></label>'
            . '<label>Số trang tối đa<input type="number" name="max_pages" min="20" max="' . DH_LIMIT_PAGES . '" step="10" value="' . DH_DEFAULT_PAGES . '"></label></div>'
            . dh_filter_fields(null)
            . '<fieldset class="dc-modes"><legend>Quét từ</legend>';
        foreach (DH_MODES as $k => $label) {
            $tip = ['site' => 'đọc thẳng website theo robots.txt, khoảng 2.000 trang / giờ', 'wayback' => 'đọc bản lưu trên archive.org, khoảng 14 trang / phút (archive.org giới hạn), tối đa ' . lc_n(DH_LIMIT_WB) . ' trang', 'both' => 'website trước, thêm bản lưu Wayback để lấy cả link đã bị gỡ'][$k];
            $h  .= '<label class="chk"><input type="radio" name="mode" value="' . $k . '"' . ($k === 'site' ? ' checked' : '') . '> <b>' . e($label) . '</b> <span class="muted">' . e($tip) . '</span></label>';
        }
        $h .= '</fieldset>' . $name . '<p class="hint">Bỏ qua sẵn các tên miền lớn chắc chắn còn sống (Google, Facebook, YouTube, Wikipedia, báo lớn…). Tối đa ' . lc_n(DH_LIMIT_PAGES) . ' trang và ' . lc_n(DH_MAX_DOMAINS) . ' tên miền một lô; quét xong mà còn trang chưa đọc thì bấm <b>Quét tiếp</b>. Đóng trang thì công cụ vẫn quét nền mỗi phút.</p>'
            . '<p class="lc-actions"><button class="btn">Bắt đầu quét</button></p></form></section>';
        return $h;
    }
    if ($new === 'import') {
        $h .= '<form method="post" action="' . e(url('/domain-check')) . '" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="src" value="import">'
            . '<p class="hint">Tải file backlink (CSV / TSV / TXT) xuất từ <b>Ahrefs</b> (Backlinks hoặc Referring domains), <b>Semrush</b>, <b>Majestic</b>, <b>Moz</b> hoặc <b>Search Console</b> (Liên kết → Các trang web liên kết nhiều nhất). Công cụ tự tìm cột URL / tên miền trỏ link, đếm số link mỗi tên miền rồi check hết hạn. Nhận cả file UTF-16 của Ahrefs. File Excel (.xlsx) thì mở ra và lưu lại dạng CSV trước.</p>'
            . '<div class="lc-grid"><label>File backlink<input type="file" name="file" required accept=".csv,.tsv,.txt,text/csv,text/plain,text/tab-separated-values"></label>'
            . '<label>Tên miền được trỏ link tới<input name="target" placeholder="vd. tenmien-dang-xem.com (bỏ khỏi kết quả)" spellcheck="false" autocomplete="off"></label></div>'
            . $name . '<p class="lc-actions"><button class="btn">Đọc file và bắt đầu check</button></p></form></section>';
        return $h;
    }
    return $h . '<form method="post" action="' . e(url('/domain-check')) . '">' . csrf_field() . '<input type="hidden" name="src" value="paste">'
        . '<label>Danh sách tên miền, mỗi dòng một tên (tối đa ' . lc_n(DC_MAX_DOMAINS) . ')<textarea name="domains" rows="9" required spellcheck="false" placeholder="tenmien.com&#10;https://www.ten-mien-khac.net/trang&#10;tenmien.com.vn" data-dc-count="dc_count"></textarea>'
        . '<span class="hint" id="dc_count">Nhận cả URL, có hay không có www; tên trùng tự bỏ. Miễn phí, không tốn credit.</span></label>'
        . $name . '<p class="lc-actions"><button class="btn">Tạo lô và bắt đầu check</button></p></form></section>';
}

function page_dc_list(): void
{
    $user  = require_login();
    $new   = in_array($_GET['new'] ?? '', ['site', 'import'], true) ? (string) $_GET['new'] : 'paste';
    $per   = 30;
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $total = (int) val('SELECT COUNT(*) FROM dc_batches WHERE user_id = ?', [$user['id']]);
    $list  = rows('SELECT * FROM dc_batches WHERE user_id = ? ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$user['id']]);
    $h     = '<p class="hint lc-intro">Công cụ tra từng tên miền ở nguồn chính thức, miễn phí: <b>RDAP</b> của nhà quản lý đuôi (.com, .net, .org và hầu hết đuôi quốc tế), <b>WHOIS</b> khi đuôi không có RDAP, và <b>DNS</b> cho đuôi không công bố dữ liệu (.vn, .com.vn: chỉ biết đã có người đăng ký hay chưa, không có ngày). Tên mua được có thêm lịch sử <b>Wayback</b>: có bản lưu từ năm nào, tiêu đề cũ, dấu hiệu spam.</p>';
    $h    .= dc_create_html($new);
    $h    .= '<form method="post" action="' . e(url('/domain-check/delete')) . '" data-dc-bulk>' . csrf_field()
        . '<section class="panel flush"><div class="panelhead pad"><h2>Các lô đã check <span class="muted">(' . lc_n($total) . ')</span></h2></div>'
        . ($list ? '<div class="bulkbar lc-bulkbar"><span class="lc-idle hint">Tick ô đầu dòng để xóa nhiều lô cùng lúc.</span><span class="lc-on">Đã chọn <b data-dc-picked>0</b> lô.</span>'
            . '<button class="btn quiet lc-danger" type="submit" data-dc-need disabled data-lc-confirm="Xóa các lô đã chọn cùng toàn bộ kết quả? Không hoàn tác được.">Xóa lô đã chọn</button></div>' : '')
        . '<table class="lc-table lc-list"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả lô trên trang này"></th><th>Ngày tạo</th><th>Lô</th><th class="num">Số tên miền</th><th class="num">Có thể đăng ký</th><th class="num">Sắp xóa / chờ chuộc</th><th class="num">Đã hết hạn</th><th>Tình trạng</th><th><span class="sr-only">Xóa</span></th></tr></thead><tbody>';
    foreach ($list as $b) {
        $s   = dc_stats((int) $b['id']);
        $job = dh_job_for((int) $b['id']);
        $src = DC_SOURCES[$b['source'] ?? ''] ?? '';
        $sub = array_filter([$src !== '' && ($b['source'] ?? '') !== 'paste' ? $src . ($b['target'] ? ': ' . $b['target'] : '') : '', (string) $b['note']]);
        $st  = $job && in_array($job['status'], ['queued', 'running'], true) ? lc_badge('Đang quét ' . lc_n((int) $job['pages_done']) . '/' . lc_n(dh_goal($job)) . ' trang', 'warning')
            : ($s['queue'] ? lc_badge('Đang check ' . lc_n($s['total'] - $s['queue']) . '/' . lc_n($s['total']), 'warning') : ($s['error'] ? lc_badge(lc_n($s['error']) . ' chưa kiểm tra được', 'serious') : lc_badge('Xong', 'good')));
        $h  .= '<tr data-dc-row="' . (int) $b['id'] . '"><td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $b['id'] . '" aria-label="Chọn lô ' . e($b['name']) . '"></td><td class="nowrap">' . e(lc_dt($b['created_at'], 'd/m/Y')) . '</td><td class="lc-name"><a href="' . e(dc_url((int) $b['id'])) . '"><b>' . e($b['name']) . '</b></a>' . ($sub ? '<small class="cellnote">' . e(implode(' · ', $sub)) . '</small>' : '') . '</td>'
            . '<td class="num">' . lc_n($s['total']) . '</td><td class="num"><b class="goodnum">' . lc_n($s['available']) . '</b>' . ($s['ask_reg'] + $s['maybe_free'] ? '<small class="cellnote" title="Cần hỏi nhà đăng ký hoặc xác nhận tay">+' . lc_n($s['ask_reg'] + $s['maybe_free']) . ' cần xác nhận</small>' : '') . '</td><td class="num">' . lc_n($s['pending_del'] + $s['redemption']) . '</td><td class="num">' . lc_n($s['expired']) . '</td>'
            . '<td class="nowrap">' . $st . '</td>'
            . '<td class="nowrap"><button class="textbtn danger" type="submit" name="one" value="' . (int) $b['id'] . '" data-lc-confirm="Xóa lô “' . e($b['name']) . '” (' . lc_n($s['total']) . ' tên miền) cùng toàn bộ kết quả? Không hoàn tác được.">Xóa</button></td></tr>';
    }
    if (!$list) {
        $h .= '<tr><td colspan="9" class="muted">Chưa có lô nào. Dán danh sách, quét một website hoặc nhập file backlink ở ô phía trên để bắt đầu.</td></tr>';
    }
    $h  .= '</tbody></table></section></form>' . lc_pager($total, $page, $per, fn(int $p) => url('/domain-check', $p > 1 ? ['p' => $p] : []));
    $nav = ['site' => 'domainharvest', 'import' => 'backlinkimport'][$new] ?? 'domaincheck';
    render('Check tên miền hết hạn', $h, ['nav' => $nav, 'tool' => 'domaincheck', 'crumbs' => [['Tên miền', '/tools']], 'js' => 'domains.js',
        'sub' => '<p class="sub">Tìm tên miền đăng ký được, đã hết hạn hoặc sắp bị xóa: dán danh sách, quét link ra ngoài của một website, hoặc nhập file backlink. Chế độ miễn phí.</p>']);
}

function do_dc_create(): never
{
    $src = (string) ($_POST['src'] ?? 'paste');
    if ($src === 'site') {
        do_dh_create_site();
    }
    if ($src === 'import') {
        do_dh_import();
    }
    $user           = require_login();
    [$parsed, $bad] = dc_parse((string) ($_POST['domains'] ?? ''));
    if (!$parsed) {
        flash('Chưa có tên miền hợp lệ nào. Mỗi dòng cần là một tên miền dạng tenmien.com.', 'err');
        redirect('/domain-check');
    }
    $over   = max(0, count($parsed) - DC_MAX_DOMAINS);
    $name   = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: 'Check tên miền ' . lc_dt(now());
    db()->beginTransaction();
    q('INSERT INTO dc_batches (user_id, name, note, created_at, source) VALUES (?,?,?,?,?)', [$user['id'], $name, mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, now(), 'paste']);
    $id = (int) db()->lastInsertId();
    $n  = dc_add($id, array_slice($parsed, 0, DC_MAX_DOMAINS));
    db()->commit();
    flash('Đã tạo lô với ' . lc_n($n) . ' tên miền' . ($bad ? ', bỏ ' . $bad . ' dòng không phải tên miền' : '') . ($over ? ', bỏ ' . $over . ' tên vượt giới hạn ' . lc_n(DC_MAX_DOMAINS) : '') . '. Đang check…');
    redirect('/domains/' . $id);
}

/** Ô lọc khi quét website: chỉ quét / bỏ qua đường dẫn, đọc sitemap, bỏ bản dịch. $job = null khi tạo lô mới. */
function dh_filter_fields(?array $job): string
{
    $only = $job ? implode(', ', dh_paths($job['only_paths'])) : '';
    $skip = $job ? implode(', ', dh_paths($job['skip_paths'])) : '';
    return '<div class="lc-grid"><label>Chỉ quét đường dẫn chứa<input name="only_paths" maxlength="500" value="' . e($only) . '" placeholder="vd. /url (để trống = mọi trang)" spellcheck="false" autocomplete="off"></label>'
        . '<label>Bỏ qua đường dẫn chứa<input name="skip_paths" maxlength="500" value="' . e($skip) . '" placeholder="vd. /url" spellcheck="false" autocomplete="off"></label></div>'
        . '<p class="dc-opts"><label class="chk"><input type="checkbox" name="sitemap" value="1" checked> <b>Đọc sitemap.xml trước</b> <span class="muted">lấy ngay toàn bộ trang website khai báo (kể cả sitemap ở tên miền con), không phải đi dò từng link</span></label>'
        . '<label class="chk"><input type="checkbox" name="lang" value="1" checked> <b>Bỏ qua bản dịch</b> <span class="muted">không đọc /vi/, /ja/, /ar/… vì link ra ngoài thường trùng bản gốc (tự tắt nếu trang chủ nằm trong thư mục ngôn ngữ)</span></label></p>'
        . '<p class="hint">Lọc đường dẫn: gõ một phần địa chỉ, cách nhau bằng dấu phẩy. Trang chủ và file sitemap luôn được đọc.</p>';
}

/** Bộ lọc gửi lên từ form tạo lô / quét tiếp. */
function dh_filter_post(): array
{
    return [
        'only'    => dh_paths_parse((string) ($_POST['only_paths'] ?? '')),
        'skip'    => dh_paths_parse((string) ($_POST['skip_paths'] ?? '')),
        'sitemap' => !empty($_POST['sitemap']),
        'lang'    => !empty($_POST['lang']),
    ];
}

/** Một dòng tóm tắt việc quét (trang đã đọc, sitemap, bộ lọc, kết quả). */
function dh_job_summary(array $job): string
{
    $wb   = $job['mode'] === 'wayback';
    $left = in_array($job['status'], ['done', 'stopped'], true) ? (int) val("SELECT COUNT(*) FROM dh_pages WHERE job_id = ? AND state = 0 AND kind <> 'm'", [$job['id']]) : -1;
    $read = $left === 0 ? 'đã đọc hết ' . lc_n((int) $job['pages_done']) : 'đã đọc ' . lc_n((int) $job['pages_done']) . '/' . lc_n((int) $job['max_pages']);
    $h    = e(DC_SOURCES[$job['mode']] ?? '') . ' <b>' . e($job['target']) . '</b>: ' . $read . ' trang'
        . ((int) $job['pages_failed'] ? ' (' . lc_n((int) $job['pages_failed']) . ' trang lỗi)' : '');
    if ($left > 0 && $job['status'] === 'stopped') {
        $h .= ', còn ' . lc_n($left) . ' trang chưa đọc';
    }
    if (!$wb && (int) $job['use_sitemap']) {
        $h .= ' · sitemap: ' . ((int) $job['sitemap_files'] ? lc_n((int) $job['sitemap_files']) . ' file, ' . lc_n((int) $job['sitemap_urls']) . ' trang' : 'chưa có');
    }
    if ($only = dh_paths($job['only_paths'])) {
        $h .= ' · chỉ quét: ' . e(implode(', ', $only));
    }
    if ($skip = dh_paths($job['skip_paths'])) {
        $h .= ' · bỏ qua: ' . e(implode(', ', $skip));
    }
    $h .= ' · ' . lc_n((int) $job['links_ext']) . ' link ra ngoài, ' . lc_n((int) $job['domains_new']) . ' tên miền'
        . ($job['status'] === 'stopped' ? '. Đã dừng.' : ($job['status'] === 'done' ? '. Quét xong ' . e(lc_dt($job['finished_at'])) . '.' : '.'))
        . ($job['note'] ? ' ' . e(rtrim((string) $job['note'], '.')) . '.' : '');
    return $h;
}

/** Ô "Quét tiếp" cho lô quét website đã xong / đã dừng. */
function dh_continue_html(int $id, array $job): string
{
    $done = (int) $job['pages_done'];
    if ($done >= DH_LIMIT_PAGES) {
        return '<p class="hint">Lô đã đọc đủ ' . lc_n(DH_LIMIT_PAGES) . ' trang (tối đa một lô). Muốn đọc thêm thì tạo lô mới với bộ lọc đường dẫn khác.</p>';
    }
    $next = min(DH_LIMIT_PAGES, max((int) $job['max_pages'], $done) + 5000);
    return '<details class="panel dc-more"><summary><b>Quét tiếp</b> <span class="muted">đọc thêm trang chưa đọc, giữ nguyên ' . lc_n((int) $job['domains_new']) . ' tên miền đã có</span></summary>'
        . '<form method="post" action="' . e(dc_url($id, '/continue')) . '">' . csrf_field()
        . '<p class="hint">Trang đã đọc không đọc lại. Có sitemap thì công cụ lấy thêm trang từ sitemap; dùng bộ lọc đường dẫn để dồn lượt cho nhóm trang có giá trị.</p>'
        . '<div class="lc-grid"><label>Số trang tối đa (tính cả ' . lc_n($done) . ' trang đã đọc)<input type="number" name="max_pages" min="' . ($done + 10) . '" max="' . DH_LIMIT_PAGES . '" step="10" value="' . $next . '"></label></div>'
        . dh_filter_fields($job) . '<p class="lc-actions"><button class="btn">Quét tiếp</button></p></form></details>';
}

/** Ô "Quét lại bằng Wayback" cho lô quét website bị chặn / không đọc được trang nào. */
function dh_wayback_html(int $id, array $job): string
{
    $why = match ($job['blocked'] ?? null) {
        'cf'    => '<b>' . e($job['target']) . '</b> chặn công cụ bằng Cloudflare: website vẫn hoạt động nhưng không cho máy chủ đọc trang.',
        'http'  => '<b>' . e($job['target']) . '</b> từ chối công cụ đọc trang.',
        default => 'Không đọc được trang nào của <b>' . e($job['target']) . '</b>.',
    };
    $max = min(DH_LIMIT_WB, max(20, min((int) $job['max_pages'], DH_DEFAULT_PAGES)));
    return '<div class="panel dc-rewb"><p>' . $why . ' Có thể lấy link ra ngoài từ <b>bản lưu Wayback</b> (archive.org) thay thế: link cũ, đã bị gỡ khỏi website, thường là nơi có tên miền hết hạn.</p>'
        . '<form method="post" action="' . e(dc_url($id, '/rewayback')) . '" class="dc-rewb-form">' . csrf_field()
        . '<label>Số bản lưu tối đa<input type="number" name="max_pages" min="20" max="' . DH_LIMIT_WB . '" step="10" value="' . $max . '"></label>'
        . '<button class="btn">Quét lại bằng Wayback</button>'
        . '<span class="hint">Chạy ngay trong lô này, chạy nền. archive.org cho khoảng 14 lượt / phút (' . lc_n($max) . ' bản lưu ≈ ' . lc_n((int) ceil($max * DH_WB_GAP_MS / 60000)) . ' phút).</span></form></div>';
}

/** Chuyển lô quét website bị chặn sang quét bản lưu Wayback. */
function do_dc_rewayback(int $id): never
{
    dc_batch($id);
    $job = dh_job_for($id);
    if (!dh_can_wayback($job)) {
        flash('Lô này không chuyển sang quét Wayback được (chỉ lô quét website đã xong mà bị chặn hoặc không đọc được trang nào).', 'err');
        redirect('/domains/' . $id);
    }
    $max = max(20, min(DH_LIMIT_WB, (int) ($_POST['max_pages'] ?? DH_DEFAULT_PAGES)));
    dh_to_wayback($job, $max);
    flash('Đang quét bản lưu Wayback của ' . $job['target'] . ', tối đa ' . lc_n($max) . ' bản lưu. Tên miền tìm thấy được check ngay trong lúc quét.');
    redirect('/domains/' . $id);
}

/** Quét tiếp lô quét website. */
function do_dc_continue(int $id): never
{
    dc_batch($id);
    $job = dh_job_for($id);
    if (!dh_can_continue($job)) {
        flash($job && (int) $job['domains_full'] ? 'Lô đã đủ ' . lc_n(DH_MAX_DOMAINS) . ' tên miền, không quét tiếp được. Hãy tạo lô mới với bộ lọc đường dẫn khác.' : 'Lô này không quét tiếp được.', 'err');
        redirect('/domains/' . $id);
    }
    $max = max((int) $job['pages_done'] + 10, min(DH_LIMIT_PAGES, (int) ($_POST['max_pages'] ?? 0)));
    if ($max > DH_LIMIT_PAGES) {
        flash('Lô đã đọc đủ ' . lc_n(DH_LIMIT_PAGES) . ' trang (tối đa một lô).', 'err');
        redirect('/domains/' . $id);
    }
    dh_continue($job, $max, dh_filter_post());
    flash('Đang quét tiếp ' . $job['target'] . ', tối đa ' . lc_n($max) . ' trang. Tên miền mới được thêm và check ngay trong lúc quét.');
    redirect('/domains/' . $id);
}

/** Tạo lô quét website / Wayback. */
function do_dh_create_site(): never
{
    $user   = require_login();
    $target = dc_norm((string) ($_POST['target'] ?? ''));
    if (!$target) {
        flash('Website cần quét chưa đúng dạng tên miền (vd. tenmien.com).', 'err');
        redirect('/domain-check', ['new' => 'site']);
    }
    $mode = isset(DH_MODES[$_POST['mode'] ?? '']) ? (string) $_POST['mode'] : 'site';
    $max  = max(20, min($mode === 'wayback' ? DH_LIMIT_WB : DH_LIMIT_PAGES, (int) ($_POST['max_pages'] ?? DH_DEFAULT_PAGES)));
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: 'Quét ' . $target[0] . ' ' . lc_dt(now(), 'd/m/Y H:i');
    $id   = dh_create_job((int) $user['id'], $target[0], $mode, $max, $name, dh_filter_post());
    if ($note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300)) {
        q('UPDATE dc_batches SET note = ? WHERE id = ?', [$note, $id]);
    }
    flash('Đã tạo lô quét ' . $target[0] . ' (' . DH_MODES[$mode] . ', tối đa ' . lc_n($max) . ' trang). Tên miền tìm thấy được check ngay trong lúc quét.');
    redirect('/domains/' . $id);
}

/** Tạo lô từ file backlink. */
function do_dh_import(): never
{
    $user = require_login();
    $f    = $_FILES['file'] ?? null;
    $err  = is_array($f) ? (int) $f['error'] : UPLOAD_ERR_NO_FILE;
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
        flash($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE ? 'File quá lớn so với giới hạn tải lên của máy chủ (upload_max_filesize = ' . ini_get('upload_max_filesize') . '). Hãy chia nhỏ file.' : 'Chưa chọn file backlink.', 'err');
        redirect('/domain-check', ['new' => 'import']);
    }
    if ((int) $f['size'] > DH_IMPORT_BYTES) {
        flash('File lớn hơn ' . (DH_IMPORT_BYTES / 1_000_000) . ' MB. Hãy chia nhỏ file.', 'err');
        redirect('/domain-check', ['new' => 'import']);
    }
    $target = dc_norm((string) ($_POST['target'] ?? ''));
    $res    = dh_import_parse((string) file_get_contents((string) $f['tmp_name']), $target ? [$target[0]] : []);
    if (!$res['found']) {
        flash('Không tìm thấy tên miền nào trong file (đã đọc ' . lc_n($res['rows']) . ' dòng). File cần có cột URL hoặc tên miền trỏ link, như "Referring page URL", "Source url" hoặc "Domain".', 'err');
        redirect('/domain-check', ['new' => 'import']);
    }
    $tgt  = $target[0] ?? ($res['excluded'][0] ?? null);
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: 'Backlink ' . ($tgt ?: preg_replace('/\.[a-z0-9]+$/i', '', (string) $f['name'])) . ' ' . lc_dt(now(), 'd/m/Y H:i');
    db()->beginTransaction();
    q('INSERT INTO dc_batches (user_id, name, note, created_at, source, target) VALUES (?,?,?,?,?,?)', [$user['id'], $name, mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, now(), 'import', $tgt]);
    $id = (int) db()->lastInsertId();
    $n  = dh_store_domains($id, $res['found'], $res['excluded']);
    db()->commit();
    $skipped = count($res['found']) - $n;
    flash('Đã đọc ' . lc_n($res['rows']) . ' dòng (cột “' . $res['column'] . '”), được ' . lc_n(count($res['found'])) . ' tên miền trỏ link; thêm ' . lc_n($n) . ' tên vào lô'
        . ($skipped ? ', bỏ ' . lc_n($skipped) . ' tên lớn chắc chắn còn sống' . (count($res['found']) > DH_MAX_DOMAINS ? ' hoặc vượt giới hạn ' . lc_n(DH_MAX_DOMAINS) : '') : '')
        . ($res['excluded'] ? '. Đã bỏ tên được trỏ tới: ' . implode(', ', array_slice($res['excluded'], 0, 3)) : '') . '. Đang check…');
    redirect('/domains/' . $id);
}

/* ---------- Trang một lô ---------- */

const DC_SORTS = ['' => 'Thứ tự tìm thấy', 'name' => 'Tên miền A → Z', 'verdict' => 'Kết quả', 'created' => 'Ngày đăng ký', 'exp' => 'Ngày hết hạn', 'registrar' => 'Nhà đăng ký', 'refs' => 'Số link nhiều nhất', 'dr' => 'DR Ahrefs cao nhất', 'ahrd' => 'RD Ahrefs nhiều nhất', 'rd' => 'RD chất lượng (ước tính) nhiều nhất', 'score' => 'Điểm CC cao nhất', 'age' => 'Lâu đời nhất (Wayback)'];

/** Cách xếp: [cột SQL, chiều mặc định]. Ô trống luôn nằm cuối. */
const DC_SORT_COLS = [
    ''          => ['sort', 'asc'],
    'name'      => ['domain', 'asc'],
    'verdict'   => ['verdict', 'asc'],
    'created'   => ['created_on', 'asc'],
    'exp'       => ['expires_on', 'asc'],
    'registrar' => ['registrar', 'asc'],
    'refs'      => ['refs', 'desc'],
    'dr'        => ['ah_dr', 'desc'],
    'ahrd'      => ['ah_rd', 'desc'],
    'rd'        => ['cc_rd', 'desc'],
    'score'     => ['cc_score', 'desc'],
    'age'       => ['wb_first', 'asc'],
];

/** ORDER BY cho trang lô. Kết quả xếp theo thứ tự nhóm trên trang (mua được trước). */
function dc_order_sql(string $sort, string $dir): string
{
    $d   = $dir === 'desc' ? 'DESC' : 'ASC';
    $col = DC_SORT_COLS[$sort][0] ?? 'sort';
    if ($sort === 'verdict') {
        $case = 'CASE verdict';
        foreach (array_keys(DC_VERDICTS) as $i => $k) {
            $case .= " WHEN '" . $k . "' THEN " . $i;
        }
        return $case . ' ELSE 99 END ' . $d . ', sort';
    }
    if ($sort === '') {
        return 'sort ' . $d . ', id ' . $d;
    }
    return '(' . $col . ' IS NULL), ' . $col . ' ' . $d . ($sort === 'dr' ? ', ah_rd DESC' : ($sort === 'score' ? ', cc_rd DESC' : '')) . ', sort';
}

/** Tiêu đề cột bấm được để xếp (bấm lại để đảo chiều). */
function dc_th(int $id, string $label, string $key, string $sort, string $dir, array $keep, string $class = ''): string
{
    $on   = $sort === $key;
    $def  = DC_SORT_COLS[$key][1];
    $next = $on ? ($dir === 'asc' ? 'desc' : 'asc') : $def;
    $q    = array_filter(['v' => $keep['v'] ?? null, 'tld' => $keep['tld'] ?? null, 'sort' => $key ?: null, 'dir' => $next !== $def ? $next : null]);
    return '<th class="' . trim($class . ' sortable') . '"' . ($on ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '') . '><a href="' . e(dc_url($id, '', $q)) . '" title="Xếp theo ' . e(mb_strtolower($label)) . '">' . e($label) . '</a></th>';
}

/** Điều kiện lọc theo tab. */
function dc_view_where(string $v, string $tld = ''): string
{
    return ($tld !== '' ? ' AND ' . DC_SUFFIX_SQL . ' = ' . db()->quote($tld) : '') . ($v === 'buy' ? " AND verdict IN ('" . implode("','", DC_BUYABLE) . "')" : ($v === 'spam' ? ' AND wb_flag IS NOT NULL' : (isset(DC_VERDICTS[$v]) ? " AND verdict = '" . $v . "'" : '')));
}

/** Tiến độ của lô: việc quét, hàng đợi check, hàng đợi Wayback. Trả về [còn việc?, dòng chữ, phần trăm]. */
function dc_progress(int $id, array $s, ?array $job): array
{
    if ($job && in_array($job['status'], ['queued', 'running'], true)) {
        $wait  = $job['next_at'] && strtotime($job['next_at'] . ' UTC') > time() + 5;
        $label = ($job['status'] === 'queued' && !(int) $job['pages_total'] ? 'Đang bắt đầu quét ' . $job['target']
            : 'Đang quét ' . $job['target'] . ': đã đọc ' . lc_n((int) $job['pages_done']) . '/' . lc_n(dh_goal($job)) . ' trang, tìm thấy ' . lc_n($s['total']) . ' tên miền'
              . ($s['queue'] ? ', đã check ' . lc_n($s['total'] - $s['queue']) : '')) . ($wait ? ' (archive.org bắt chờ, tự chạy tiếp)' : '') . '…';
        $pct = (int) $job['pages_total'] ? min(100, 100 * (int) $job['pages_done'] / max(1, dh_goal($job))) : 2;
        return [true, $label, $pct];
    }
    if ($s['queue']) {
        $done = $s['total'] - $s['queue'];
        return [true, 'Đang check ' . lc_n($done) . '/' . lc_n($s['total']) . ' tên miền…', $s['total'] ? 100 * $done / $s['total'] : 0];
    }
    if ($s['wbq']) {
        $all = $s['wbq'] + $s['wbdone'];
        $p   = dh_wb_paused();
        return [true, 'Đang lấy lịch sử Wayback của tên mua được: ' . lc_n($s['wbdone']) . '/' . lc_n($all) . ($p ? ' (archive.org bắt chờ ' . ceil($p / 60) . ' phút)' : ' (khoảng 8 giây một tên)') . '…', $all ? 100 * $s['wbdone'] / $all : 0];
    }
    return [false, '', 100];
}

function page_dc_batch(int $id): void
{
    require_login();
    $b     = dc_batch($id);
    $s     = dc_stats($id);
    $job   = dh_job_for($id);
    $v     = (string) ($_GET['v'] ?? '');
    $v     = $v === 'buy' || $v === 'spam' || isset(DC_VERDICTS[$v]) ? $v : '';
    $sort  = (string) ($_GET['sort'] ?? '');
    $sort  = isset(DC_SORTS[$sort]) ? $sort : '';
    $tld   = dc_tld_param((string) ($_GET['tld'] ?? ''));
    $per   = dc_per_page();
    $page  = max(1, (int) ($_GET['p'] ?? 1));
    $w     = 'batch_id = ?' . dc_view_where($v, $tld);
    $n     = (int) val("SELECT COUNT(*) FROM dc_items WHERE $w", [$id]);
    $dir   = in_array($_GET['dir'] ?? '', ['asc', 'desc'], true) ? (string) $_GET['dir'] : DC_SORT_COLS[$sort][1];
    $order = dc_order_sql($sort, $dir);
    $items = rows("SELECT * FROM dc_items WHERE $w ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), [$id]);
    $keep  = array_filter(['v' => $v ?: null, 'tld' => $tld ?: null, 'sort' => $sort ?: null, 'dir' => $dir !== DC_SORT_COLS[$sort][1] ? $dir : null]);

    $h                    = '';
    [$busy, $label, $pct] = dc_progress($id, $s, $job);
    if ($busy) {
        $h .= '<div class="panel scan" data-dc-run="' . e(dc_url($id, '/tick')) . '" data-csrf="' . e(csrf_token()) . '">'
            . '<div class="scanhead"><b data-dc-text>' . e($label) . '</b>' . ($job && in_array($job['status'], ['queued', 'running'], true) ? '<form method="post" action="' . e(dc_url($id, '/stop')) . '" data-confirm="Dừng quét? Các tên miền đã tìm thấy vẫn được check tiếp.">' . csrf_field() . '<button class="textbtn danger">Dừng quét</button></form>' : '') . '</div>'
            . '<div class="bar"><span data-dc-fill style="width:' . e(number_format($pct, 1, '.', '')) . '%"></span></div>'
            . '<p class="hint">Mỗi máy chủ chỉ được hỏi chậm để không bị chặn: tra tên miền khoảng 1 tên / giây, archive.org khoảng 14 lượt / phút. Đóng trang thì công cụ vẫn chạy nền mỗi phút.</p><p class="flash warn" data-dc-error hidden></p></div>';
    }
    if ($job) {
        $h .= '<p class="hint dc-jobnote">' . dh_job_summary($job) . '</p>';
        if (dh_can_continue($job)) {
            $h .= dh_continue_html($id, $job);
        }
        if (dh_can_wayback($job)) {
            $h .= dh_wayback_html($id, $job);
        }
    }
    $h .= dc_ahrefs_form($id);
    $h .= '<div data-dc-kpis>' . dc_kpis_html($s) . '</div>';
    $sorts = '';
    foreach (DC_SORTS as $k => $lbl) {
        $sorts .= '<option value="' . e(dc_url($id, '', array_filter(['v' => $v ?: null, 'tld' => $tld ?: null, 'sort' => $k ?: null]))) . '"' . ($k === $sort ? ' selected' : '') . '>' . e($lbl) . '</option>';
    }
    $tlds = dc_tld_counts($id, $v);
    if ($tld !== '' && !isset($tlds[$tld])) {
        $tlds[$tld] = 0;
    }
    $opts = '<option value="' . e(dc_url($id, '', array_filter(['v' => $v ?: null, 'sort' => $sort ?: null, 'dir' => $keep['dir'] ?? null]))) . '">Mọi đuôi (' . lc_n(array_sum($tlds)) . ')</option>';
    foreach ($tlds as $t => $c) {
        $opts .= '<option value="' . e(dc_url($id, '', array_filter(['v' => $v ?: null, 'tld' => $t, 'sort' => $sort ?: null, 'dir' => $keep['dir'] ?? null]))) . '"' . ($t === $tld ? ' selected' : '') . '>.' . e($t) . ' (' . lc_n($c) . ')</option>';
    }
    $pers = '';
    foreach (DC_PER_PAGE as $k) {
        $pers .= '<option value="' . e(dc_url($id, '', $keep + ['n' => $k])) . '"' . ($k === $per ? ' selected' : '') . '>' . lc_n($k) . ' / trang</option>';
    }
    $tabStats = $tld !== '' ? dc_stats_tld($id, $tld, $s) : $s;
    $h .= '<div class="toolbar dc-toolbar"><nav class="seg-control dc-vtabs" aria-label="Lọc theo kết quả">' . dc_tabs_html($id, $tabStats, $v, array_filter(['tld' => $tld ?: null, 'sort' => $sort ?: null, 'dir' => $keep['dir'] ?? null])) . '</nav>'
        . '<div class="dc-pick"><label class="dc-sort' . ($tld !== '' ? ' on' : '') . '">Đuôi <select data-dc-go aria-label="Lọc theo đuôi tên miền">' . $opts . '</select></label>'
        . '<label class="dc-sort">Xếp theo <select data-dc-go>' . $sorts . '</select></label>'
        . '<label class="dc-sort">Hiển thị <select data-dc-go aria-label="Số tên mỗi trang">' . $pers . '</select></label></div></div>';
    if ($tld !== '') {
        $h .= '<p class="hint dc-tldnote">Đang xem đuôi <b>.' . e($tld) . '</b>: ' . lc_n($n) . ' tên. <a href="' . e(dc_url($id, '', array_filter(['v' => $v ?: null, 'sort' => $sort ?: null, 'dir' => $keep['dir'] ?? null]))) . '">Bỏ lọc đuôi</a></p>';
    }

    $h .= '<form method="post" action="' . e(dc_url($id, '/recheck')) . '" data-dc-bulk>' . csrf_field() . '<input type="hidden" name="v" value="' . e($v) . '"><input type="hidden" name="tld" value="' . e($tld) . '"><input type="hidden" name="from" value="dc"><input type="hidden" name="batch" value="' . $id . '">'
        . '<div class="bulkbar lc-bulkbar"><span class="lc-idle hint">Tick ô đầu dòng để check lại, lấy lịch sử Wayback hoặc xóa nhiều tên. “tra tay” mở trang tra cứu chính thức; “hỏi nhà đăng ký” mở Namecheap để xem tên mua được không và giá; “＋ theo dõi” đưa tên vào lô theo dõi chọn ở cuối thanh này.</span><span class="lc-on">Đã chọn <b data-dc-picked>0</b> tên.</span>'
        . '<button class="btn" type="submit" name="scope" value="picked" data-dc-need disabled>Check lại tên đã chọn</button>'
        . '<button class="btn quiet" type="submit" name="scope" value="picked" formaction="' . e(dc_url($id, '/wayback')) . '" data-dc-need disabled title="Năm có bản lưu, tiêu đề cũ, dấu hiệu spam (tên mua được tự lấy)">Lấy lịch sử Wayback</button>'
        . '<span class="dc-exp"><button class="btn quiet" type="submit" name="fmt" value="xlsx" formaction="' . e(dc_url($id, '/export')) . '" data-dc-need disabled title="Tải file Excel chỉ gồm các tên đã tick">Xuất Excel tên đã chọn</button>'
        . '<button class="btn quiet" type="submit" name="fmt" value="csv" formaction="' . e(dc_url($id, '/export')) . '" data-dc-need disabled title="Tải file CSV chỉ gồm các tên đã tick">CSV</button></span>'
        . ($v !== '' || $tld !== '' ? '<button class="btn quiet" type="submit" name="scope" value="view" formaction="' . e(dc_url($id, '/export')) . '" title="Tải file Excel gồm mọi tên theo bộ lọc đang xem (mọi trang)">Xuất ' . lc_n($n) . ' tên đang xem</button>' : '')
        . '<button class="btn quiet" type="submit" name="scope" value="view" data-lc-confirm="Check lại ' . lc_n($n) . ' tên miền đang xem?">Check lại ' . lc_n($n) . ' tên đang xem</button>'
        . '<button class="btn quiet lc-danger lc-on" type="submit" formaction="' . e(dc_url($id, '/remove')) . '" data-dc-need data-lc-confirm="Xóa các tên miền đã chọn khỏi lô?" disabled>Xóa tên đã chọn</button>'
        . '<span class="dw-pick"><label>Lô theo dõi ' . dw_select((int) current_user()['id'], $b['name']) . '</label><button class="btn quiet" type="submit" formaction="' . e(url('/domain-watch/add')) . '" data-dc-need disabled title="Đưa các tên đã tick vào lô theo dõi đang chọn">Theo dõi tên đã chọn</button></span></div>';
    $h .= '<section class="panel flush"><table class="lc-table dc-table"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả tên miền trên trang này"></th>' . dc_th($id, '#', '', $sort, $dir, $keep, 'num') . dc_th($id, 'Tên miền', 'name', $sort, $dir, $keep) . dc_th($id, 'Kết quả', 'verdict', $sort, $dir, $keep)
        . dc_th($id, 'Ngày đăng ký', 'created', $sort, $dir, $keep) . dc_th($id, 'Ngày hết hạn', 'exp', $sort, $dir, $keep) . dc_th($id, 'Còn lại', 'exp', $sort, $dir, $keep)
        . dc_th($id, 'Lịch sử Wayback', 'age', $sort, $dir, $keep) . dc_th($id, 'Nhà đăng ký', 'registrar', $sort, $dir, $keep) . '</tr></thead><tbody' . ($busy && $v === '' && $sort === '' && $dir === 'asc' && $page === 1 && $n < $per ? ' data-dc-append' : '') . '>';
    $watched = dw_watched((int) current_user()['id'], array_column($items, 'domain'));
    foreach ($items as $i => $it) {
        $no = ($page - 1) * $per + $i + 1;
        $h .= '<tr data-dc-row="' . (int) $it['id'] . '" data-no="' . $no . '">' . dc_row_html($it, $no, $watched) . '</tr>';
    }
    if (!$items) {
        $h .= '<tr><td colspan="9" class="muted">' . ($busy && !$s['total'] ? 'Chưa tìm thấy tên miền nào, đang quét…' : 'Không có tên miền nào ở mục này.') . '</td></tr>';
    }
    $h .= '</tbody></table></section></form>' . lc_pager($n, $page, $per, fn(int $pg) => dc_url($id, '', $keep + ($pg > 1 ? ['p' => $pg] : [])));

    $h .= '<div class="cols lc-manage"><details class="panel lc-add"><summary><b>Thêm tên miền vào lô này</b></summary><form method="post" action="' . e(dc_url($id, '/add')) . '">' . csrf_field()
        . '<label>Mỗi dòng một tên (tên đã có trong lô tự bỏ)<textarea name="domains" rows="6" required spellcheck="false"></textarea></label><p class="lc-actions"><button class="btn">Thêm và check</button></p></form></details>'
        . '<section class="panel"><h2>Thông tin lô</h2><form method="post" action="' . e(dc_url($id, '/update')) . '">' . csrf_field() . '<label>Tên lô<input name="name" value="' . e($b['name']) . '" maxlength="150" required></label><label>Ghi chú<input name="note" value="' . e($b['note']) . '" maxlength="300"></label><p class="lc-actions"><button class="btn quiet">Lưu</button></p></form></section></div>';
    $h .= '<section class="panel foot"><span class="hint">Kết quả đúng tại thời điểm kiểm tra. “Có thể đăng ký” theo dữ liệu của nhà quản lý đuôi; tên miền đặc biệt (premium, bị giữ) vẫn có thể bị từ chối khi đăng ký. Lịch sử Wayback chỉ là gợi ý: nên mở bản lưu xem nội dung cũ trước khi mua.</span><form method="post" action="' . e(dc_url($id, '/delete')) . '" data-confirm="Xóa lô “' . e($b['name']) . '” cùng toàn bộ kết quả?">' . csrf_field() . '<button class="textbtn danger">Xóa lô</button></form></section>';

    $sub     = '<p class="sub">' . implode(' · ', array_filter(['Tạo ' . e(lc_dt($b['created_at'])), $s['last'] ? 'Check gần nhất ' . e(lc_dt($s['last'])) : '', $b['note'] ? e($b['note']) : ''])) . '</p>';
    $actions = '<a class="btn quiet" href="' . e(dc_url($id, '/export', ['fmt' => 'xlsx'])) . '">Xuất Excel</a><a class="btn quiet" href="' . e(dc_url($id, '/export', ['fmt' => 'csv'])) . '">Xuất CSV</a>';
    render($b['name'], $h, ['nav' => ['site' => 'domainharvest', 'wayback' => 'domainharvest', 'both' => 'domainharvest', 'import' => 'backlinkimport'][$b['source'] ?? ''] ?? 'domaincheck', 'tool' => 'domaincheck',
        'crumbs' => [['Tên miền', '/tools'], ['Check tên miền hết hạn', '/domain-check']], 'sub' => $sub, 'actions' => $actions, 'js' => 'domains.js']);
}

/** Trang lô gọi liên tục khi đang mở: quét vài trang / check vài tên miền / lấy lịch sử Wayback, rồi trả tiến độ + các dòng vừa đổi (JSON). */
function do_dc_tick(int $id): never
{
    dc_batch($id);
    session_release();
    @set_time_limit(120);
    header('Content-Type: application/json; charset=utf-8');
    $out     = ['processed' => 0, 'rows' => []];
    $changed = [];
    $job     = dh_job_for($id);
    if ($job && in_array($job['status'], ['queued', 'running'], true) && ($j = dh_claim($id))) {
        $out['processed'] += dh_run_job($j, 6);
    }
    $items = dc_claim(DC_WEB_CHUNK, $id);
    if ($items) {
        $out['processed'] += dc_run($items, $job && in_array($job['status'], ['queued', 'running'], true) ? 6 : 15);
        $changed           = array_map(fn($x) => (int) $x['id'], $items);
    } elseif (!$job || !in_array($job['status'], ['queued', 'running'], true)) {
        $wb                 = dh_wb_run(12, $id);
        $out['processed'] += count($wb);
        $changed            = $wb;
    }
    if ($changed) {
        foreach (rows('SELECT * FROM dc_items WHERE id IN (' . implode(',', $changed) . ') AND lock_token IS NULL') as $it) {
            $out['rows'][(int) $it['id']] = dc_row_html($it, 0);
        }
    }
    $after = (int) ($_POST['after'] ?? -1);
    if ($after >= 0) {
        $out['newrows'] = array_map(fn($it) => ['id' => (int) $it['id'], 'html' => dc_row_html($it, 0)], rows('SELECT * FROM dc_items WHERE batch_id = ? AND id > ? ORDER BY id LIMIT 50', [$id, $after]));
    }
    $s                            = dc_stats($id);
    [$busy, $label, $pct]         = dc_progress($id, $s, dh_job_for($id));
    $out['pending']               = $busy ? 1 : 0;
    $out['label']                 = $label;
    $out['pct']                   = round($pct, 1);
    $out['found']                 = $s['total'];
    $out['kpis']                  = dc_kpis_html($s);
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Dừng việc quét của lô. */
function do_dc_stop(int $id): never
{
    dc_batch($id);
    dh_stop($id);
    flash('Đã dừng quét. Các tên miền đã tìm thấy vẫn được check tiếp.');
    redirect('/domains/' . $id);
}

/** Lấy lịch sử Wayback cho các tên đã tick. */
function do_dc_wayback(int $id): never
{
    dc_batch($id);
    $w = dc_scope_where();
    $n = $w === null ? 0 : q("UPDATE dc_items SET wb_state = 'wait', wb_next = NULL, wb_tries = 0 WHERE batch_id = ?" . $w, [$id])->rowCount();
    flash($n ? 'Đã xếp ' . lc_n($n) . ' tên miền vào hàng lấy lịch sử Wayback (khoảng 8 giây một tên).' : 'Chưa tick tên miền nào.', $n ? 'ok' : 'err');
    redirect('/domains/' . $id, dc_keep_post());
}

/** Bộ lọc đang xem gửi kèm form (để quay lại đúng chỗ). */
function dc_keep_post(): array
{
    return array_filter(['v' => (string) ($_POST['v'] ?? '') ?: null, 'tld' => dc_tld_param((string) ($_POST['tld'] ?? '')) ?: null]);
}

/** Điều kiện các tên đã tick, hoặc các tên đang xem theo bộ lọc. */
function dc_scope_where(): ?string
{
    if (($_POST['scope'] ?? '') === 'view') {
        return dc_view_where((string) ($_POST['v'] ?? ''), dc_tld_param((string) ($_POST['tld'] ?? '')));
    }
    $ids = array_slice(array_values(array_unique(array_map('intval', array_filter((array) ($_POST['ids'] ?? []), fn($x) => is_string($x) && ctype_digit($x))))), 0, DH_MAX_DOMAINS);
    return $ids ? ' AND id IN (' . implode(',', $ids) . ')' : null;
}

function do_dc_recheck(int $id): never
{
    dc_batch($id);
    $w = dc_scope_where();
    if ($w === null) {
        flash('Chưa tick tên miền nào.', 'err');
    } else {
        $n = q('UPDATE dc_items SET next_check_at = ?, tries = 0 WHERE batch_id = ?' . $w, [now(), $id])->rowCount();
        flash($n ? 'Đã xếp ' . lc_n($n) . ' tên miền vào hàng đợi check lại.' : 'Không có tên miền nào để check lại.', $n ? 'ok' : 'err');
    }
    redirect('/domains/' . $id, dc_keep_post());
}

function do_dc_remove(int $id): never
{
    dc_batch($id);
    $w = dc_scope_where();
    $n = $w === null || ($_POST['scope'] ?? '') === 'view' ? 0 : q('DELETE FROM dc_items WHERE batch_id = ?' . $w, [$id])->rowCount();
    flash($n ? 'Đã xóa ' . lc_n($n) . ' tên miền khỏi lô.' : 'Chưa tick tên miền nào.', $n ? 'ok' : 'err');
    redirect('/domains/' . $id, dc_keep_post());
}

function do_dc_add(int $id): never
{
    dc_batch($id);
    [$parsed, $bad] = dc_parse((string) ($_POST['domains'] ?? ''));
    $n              = $parsed ? dc_add($id, $parsed) : 0;
    flash($n ? 'Đã thêm ' . lc_n($n) . ' tên miền' . ($bad ? ', bỏ ' . $bad . ' dòng không phải tên miền' : '') . '.' : 'Không có tên miền mới nào được thêm (đã có trong lô hoặc không hợp lệ).', $n ? 'ok' : 'err');
    redirect('/domains/' . $id);
}

function do_dc_update(int $id): never
{
    $b = dc_batch($id);
    q('UPDATE dc_batches SET name = ?, note = ?, updated_at = ? WHERE id = ?', [mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150) ?: $b['name'], mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: null, now(), $id]);
    flash('Đã lưu thông tin lô.');
    redirect('/domains/' . $id);
}

/** Xóa một lô cùng tên miền, việc quét và hàng trang của nó. */
function dc_delete_batch(int $id): void
{
    foreach (rows('SELECT id FROM dh_jobs WHERE batch_id = ?', [$id]) as $j) {
        q('DELETE FROM dh_pages WHERE job_id = ?', [$j['id']]);
    }
    q('DELETE FROM dh_jobs WHERE batch_id = ?', [$id]);
    q('DELETE FROM dc_items WHERE batch_id = ?', [$id]);
    q('DELETE FROM dc_batches WHERE id = ?', [$id]);
}

function do_dc_delete(int $id): never
{
    $b = dc_batch($id);
    dc_delete_batch($id);
    flash('Đã xóa lô “' . $b['name'] . '”.');
    redirect('/domain-check');
}

/** Xóa lô từ danh sách: một lô (nút Xóa trên dòng) hoặc các lô đã tick. Chỉ xóa lô của chính tài khoản. */
function do_dc_delete_many(): never
{
    $user = require_login();
    $ids  = isset($_POST['one']) && ctype_digit((string) $_POST['one']) ? [(int) $_POST['one']]
        : array_values(array_unique(array_map('intval', array_filter((array) ($_POST['ids'] ?? []), fn($x) => is_string($x) && ctype_digit($x)))));
    $own  = $ids ? array_column(rows('SELECT id, name FROM dc_batches WHERE user_id = ? AND id IN (' . implode(',', array_slice($ids, 0, 500)) . ')', [$user['id']]), 'name', 'id') : [];
    if (!$own) {
        flash('Chưa chọn lô nào để xóa.', 'err');
        redirect('/domain-check');
    }
    db()->beginTransaction();
    foreach (array_keys($own) as $id) {
        dc_delete_batch((int) $id);
    }
    db()->commit();
    flash(count($own) === 1 ? 'Đã xóa lô “' . reset($own) . '”.' : 'Đã xóa ' . lc_n(count($own)) . ' lô.');
    redirect('/domain-check');
}

function do_dc_export(int $id): never
{
    $b    = dc_batch($id);
    $part = '';
    $w    = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        // Từ thanh chọn trên trang lô: các tên đã tick, hoặc mọi tên theo bộ lọc đang xem
        $w = dc_scope_where();
        if ($w === null) {
            flash('Chưa tick tên miền nào để xuất.', 'err');
            redirect('/domains/' . $id, dc_keep_post());
        }
        $part = ($_POST['scope'] ?? '') === 'view' ? '-dang-xem' : '-da-chon';
    }
    session_release();
    $rows = dc_export_rows(rows('SELECT * FROM dc_items WHERE batch_id = ?' . $w . ' ORDER BY ' . (($b['source'] ?? '') !== 'paste' && ($b['source'] ?? '') !== '' ? 'refs DESC, sort' : 'sort, id'), [$id]));
    $name = 'check-ten-mien' . $part . '-' . gmdate('Ymd-Hi', time() + 7 * 3600);
    if ((string) ($_POST['fmt'] ?? $_GET['fmt'] ?? '') !== 'csv' && Xlsx::available()) {
        $bytes = Xlsx::build(['Tên miền' => [$rows, [6, 32, 20, 14, 14, 10, 30, 40, 40, 8, 17, 50, 9, 50, 12, 12, 10, 50, 24, 14, 10, 10, 12, 12]]]);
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

/* ---------- Nhập chỉ số Ahrefs (Batch Analysis) vào lô ---------- */

function dc_ahrefs_form(int $id): string
{
    $have = (int) val('SELECT COUNT(*) FROM dc_items WHERE batch_id = ? AND ah_at IS NOT NULL', [$id]);
    return '<details class="panel dc-more"><summary><b>Nhập chỉ số Ahrefs</b> <span class="muted">' . ($have ? 'đã có DR / RD của ' . lc_n($have) . ' tên' : 'gắn DR, ref domain, backlink từ file Batch Analysis') . '</span></summary>'
        . '<form method="post" enctype="multipart/form-data" action="' . e(dc_url($id, '/ahrefs')) . '">' . csrf_field()
        . '<p class="hint">Xuất tên đang xem (ví dụ tab "Có thể đăng ký"), dán vào <b>Ahrefs → Batch Analysis</b>, xuất file (Excel .xlsx hoặc CSV) rồi chọn file ở đây. Tool gắn DR, ref domain, backlink vào đúng tên trong lô; xếp theo "DR Ahrefs cao nhất" để chọn tên mua.</p>'
        . '<label>File Batch Analysis<input type="file" name="file" accept=".xlsx,.csv,.tsv,.txt" required></label>'
        . '<p class="lc-actions"><button class="btn">Nhập chỉ số</button></p></form></details>';
}

function do_dc_ahrefs(int $id): never
{
    dc_batch($id);
    $f   = $_FILES['file'] ?? null;
    $err = is_array($f) ? (int) $f['error'] : UPLOAD_ERR_NO_FILE;
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name']) || (int) $f['size'] > 20_000_000) {
        flash($err === UPLOAD_ERR_OK ? 'File lớn hơn 20 MB.' : 'Chưa chọn file Ahrefs.', 'err');
        redirect('/domains/' . $id);
    }
    try {
        $res = ah_import($id, ah_read_table((string) $f['tmp_name'], (string) $f['name']));
    } catch (Throwable $e) {
        flash($e->getMessage(), 'err');
        redirect('/domains/' . $id);
    }
    flash('Đã đọc ' . lc_n($res['rows']) . ' dòng, gắn chỉ số Ahrefs cho ' . lc_n($res['matched']) . ' tên trong lô'
        . ($res['missing'] ? '; ' . lc_n(count($res['missing'])) . ' tên trong file không có trong lô (vd. ' . implode(', ', array_slice($res['missing'], 0, 3)) . ')' : '') . '.', $res['matched'] ? 'ok' : 'err');
    redirect('/domains/' . $id, ['sort' => 'dr']);
}
