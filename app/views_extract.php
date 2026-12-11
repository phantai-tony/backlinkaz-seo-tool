<?php
/**
 * Giao diện v0.25.0: Tìm & trích dữ liệu (tab Trang), phạm vi quét (Tổng quan), quét lại theo danh sách URL (Lịch sử quét).
 */
declare(strict_types=1);

/* ---------- Tìm & trích dữ liệu ---------- */

function page_extract(int $id): void
{
    $site  = own_site($id);
    $rules = cx_rules($id);
    $cnt   = cx_counts($id);
    $rid   = (int) ($_GET['r'] ?? 0);
    $rule  = null;
    foreach ($rules as $r) {
        if ((int) $r['id'] === $rid) {
            $rule = $r;
        }
    }
    if ($rule && ($_GET['export'] ?? '') === 'csv') {
        cx_export($site, $rule);
    }
    $h = gx_pages_nav($id, 'extract')
        . '<section class="panel"><h2>Tìm & trích dữ liệu</h2><p>Đặt quy tắc để tìm một đoạn mã, một chuỗi chữ hoặc trích giá trị trên mọi trang: mã theo dõi (GTM, Analytics), ngày cập nhật, giá, tác giả, đoạn chữ cũ cần thay.</p>'
        . '<p class="hint">Quy tắc chạy trên HTML của từng trang trong lúc quét, nên kết quả có sau lần quét kế tiếp. Muốn thử nhanh: thêm quy tắc, rồi vào <a href="' . e(url('/sites/' . $id . '/scans')) . '">Lịch sử quét</a> và quét lại vài URL. Mỗi website tối đa ' . CX_MAX_RULES . ' quy tắc.</p>';
    if (count($rules) < CX_MAX_RULES) {
        $opts = '';
        foreach (CX_KINDS as $k => $label) {
            $opts .= '<option value="' . $k . '">' . e($label) . '</option>';
        }
        $h .= '<form method="post" action="' . e(url('/sites/' . $id . '/extract')) . '" class="cx-form">' . csrf_field() . '<input type="hidden" name="a" value="add">'
            . '<div class="lc-grid"><label>Tên quy tắc<input name="name" maxlength="80" required placeholder="Ví dụ: Mã GTM"></label><label>Loại<select name="kind">' . $opts . '</select></label></div>'
            . '<label>Mẫu tìm<input name="pattern" maxlength="500" required spellcheck="false" autocomplete="off" placeholder="GTM-([A-Z0-9]+)"></label>'
            . '<details class="cx-help"><summary>Cách viết mẫu tìm</summary><ul class="plain">'
            . '<li><b>Có chứa / Không chứa:</b> một chuỗi trong mã HTML, không phân biệt hoa thường. Ví dụ <code>googletagmanager.com</code>. “Không chứa” liệt kê các trang thiếu chuỗi đó.</li>'
            . '<li><b>Regex:</b> biểu thức chính quy trên mã HTML. Có ngoặc thì trích phần trong ngoặc đầu tiên. Ví dụ <code>GTM-([A-Z0-9]+)</code>, <code>Updated: (\d{4}-\d{2}-\d{2})</code>.</li>'
            . '<li><b>CSS selector:</b> trích chữ của phần tử. Thêm <code>@thuộc_tính</code> ở cuối để trích một thuộc tính. Ví dụ <code>.author-name</code>, <code>meta[name=author]@content</code>, <code>a.btn@href</code>.</li>'
            . '<li><b>XPath:</b> biểu thức XPath 1.0 trả về phần tử hoặc thuộc tính. Ví dụ <code>//time/@datetime</code>.</li></ul></details>'
            . '<p><button class="btn">' . icon('plus') . 'Thêm quy tắc</button></p></form>';
    } else {
        $h .= '<p class="flash warn" role="status">Website đã có đủ ' . CX_MAX_RULES . ' quy tắc. Xóa bớt để thêm quy tắc mới.</p>';
    }
    $h .= '</section>';

    if ($rules) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Quy tắc của website</h2></div><table data-sort-table><thead><tr><th>Tên</th><th>Loại</th><th>Mẫu tìm</th><th class="num" data-sort="num">Số trang khớp</th><th></th></tr></thead><tbody>';
        foreach ($rules as $r) {
            $n  = $cnt[(int) $r['id']] ?? 0;
            $h .= '<tr' . ($rule && $rule['id'] === $r['id'] ? ' class="on"' : '') . '><td><a href="' . e(url('/sites/' . $id . '/extract', ['r' => $r['id']])) . '"><b>' . e($r['name']) . '</b></a></td><td>' . e(CX_KINDS[$r['kind']] ?? $r['kind']) . '</td><td><code>' . e(short((string) $r['pattern'], 90)) . '</code></td>'
                . '<td class="num" data-v="' . $n . '">' . gx_n($n) . '</td><td class="rowlinks"><form method="post" action="' . e(url('/sites/' . $id . '/extract')) . '" data-confirm="Xóa quy tắc này và kết quả của nó?">' . csrf_field() . '<input type="hidden" name="a" value="delete"><input type="hidden" name="rule" value="' . (int) $r['id'] . '"><button class="textbtn danger">Xóa</button></form></td></tr>';
        }
        $h .= '</tbody></table></section>';
    }

    if ($rule) {
        $total = (int) val('SELECT COUNT(*) FROM cx_hits WHERE site_id = ? AND rule_id = ?', [$id, $rule['id']]);
        $hits  = rows('SELECT h.n, h.sample, u.id url_id, u.url, u.title FROM cx_hits h JOIN urls u ON u.id = h.url_id WHERE h.site_id = ? AND h.rule_id = ? ORDER BY h.n DESC, u.url LIMIT 500', [$id, $rule['id']]);
        $neg   = $rule['kind'] === 'not_contains';
        $h    .= '<section class="panel flush"><div class="panelhead pad"><h2>' . e($rule['name']) . ': ' . gx_n($total) . ' trang ' . ($neg ? 'không chứa' : 'khớp') . '</h2>' . ($total ? '<a class="btn quiet" href="' . e(url('/sites/' . $id . '/extract', ['r' => $rule['id'], 'export' => 'csv'])) . '">Xuất CSV</a>' : '') . '</div>';
        if ($hits) {
            $h .= '<table class="gi-table" data-sort-table><thead><tr><th>Trang</th>' . ($neg ? '' : '<th class="num" data-sort="num">Số lần</th><th>Giá trị trích được</th>') . '</tr></thead><tbody>';
            foreach ($hits as $x) {
                $vals = implode('', array_map(fn($v) => '<li>' . e((string) $v) . '</li>', (array) json_decode((string) $x['sample'], true)));
                $h   .= '<tr>' . gx_url($id, (string) $x['url'], (int) $x['url_id'], (string) $x['title']) . ($neg ? '' : '<td class="num" data-v="' . (int) $x['n'] . '">' . gx_n((int) $x['n']) . '</td><td>' . ($vals !== '' ? '<ul class="gi-issues">' . $vals . '</ul>' : '<span class="muted">–</span>') . '</td>') . '</tr>';
            }
            $h .= '</tbody></table>' . ($total > 500 ? '<p class="hint pad">Hiện 500 / ' . gx_n($total) . ' trang đầu. Xuất CSV để xem đủ.</p>' : '');
        } else {
            $h .= '<p class="pad muted">' . ($site['last_crawl_at'] && strtotime((string) $rule['created_at']) < strtotime((string) $site['last_crawl_at']) ? 'Lần quét gần nhất không có trang nào ' . ($neg ? 'thiếu chuỗi này' : 'khớp') . '.' : 'Quy tắc mới thêm, chưa có lần quét nào chạy nó. Quét lại website hoặc quét lại vài URL để có kết quả.') . '</p>';
        }
        $h .= '</section>';
    }
    site_frame($site, '/urls', $h);
}

function do_extract(int $id): never
{
    own_site($id);
    $a = (string) ($_POST['a'] ?? '');
    if ($a === 'add') {
        $name    = trim((string) ($_POST['name'] ?? ''));
        $kind    = (string) ($_POST['kind'] ?? '');
        $pattern = trim((string) ($_POST['pattern'] ?? ''));
        $err     = $name === '' ? 'Hãy đặt tên cho quy tắc.' : cx_validate($kind, $pattern);
        if ($err === null && count(cx_rules($id)) >= CX_MAX_RULES) {
            $err = 'Website đã có đủ ' . CX_MAX_RULES . ' quy tắc.';
        }
        if ($err !== null) {
            flash($err, 'err');
            redirect('/sites/' . $id . '/extract');
        }
        q('INSERT INTO cx_rules (site_id, name, kind, pattern, created_at) VALUES (?,?,?,?,?)', [$id, short($name, 78), $kind, $pattern, now()]);
        $rid = (int) db()->lastInsertId();
        flash('Đã thêm quy tắc. Kết quả có sau lần quét kế tiếp; muốn xem ngay thì quét lại vài URL ở mục Lịch sử quét.');
        redirect('/sites/' . $id . '/extract', ['r' => $rid]);
    }
    if ($a === 'delete') {
        $rid = (int) ($_POST['rule'] ?? 0);
        if (val('SELECT id FROM cx_rules WHERE id = ? AND site_id = ?', [$rid, $id])) {
            q('DELETE FROM cx_hits WHERE site_id = ? AND rule_id = ?', [$id, $rid]);
            q('DELETE FROM cx_rules WHERE id = ? AND site_id = ?', [$rid, $id]);
            flash('Đã xóa quy tắc.');
        }
    }
    redirect('/sites/' . $id . '/extract');
}

function cx_export(array $site, array $rule): never
{
    $rows = [['URL', 'Title', 'Số lần', 'Giá trị 1', 'Giá trị 2', 'Giá trị 3', 'Giá trị 4', 'Giá trị 5']];
    foreach (rows('SELECT h.n, h.sample, u.url, u.title FROM cx_hits h JOIN urls u ON u.id = h.url_id WHERE h.site_id = ? AND h.rule_id = ? ORDER BY h.n DESC, u.url', [$site['id'], $rule['id']]) as $x) {
        $rows[] = array_merge([$x['url'], (string) $x['title'], (int) $x['n']], array_slice(array_pad((array) json_decode((string) $x['sample'], true), 5, ''), 0, 5));
    }
    session_release();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9.-]+/i', '-', $site['domain']) . '-tim-trich-' . (int) $rule['id'] . '-' . gmdate('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $row) {
        fputcsv($out, array_map(fn($x) => is_string($x) && preg_match('/^[=+\-@]/', $x) ? "'" . $x : $x, $row), ',', '"', '');
    }
    exit;
}

/* ---------- Phạm vi quét (Tổng quan) ---------- */

function scope_panel(array $site): string
{
    $id  = (int) $site['id'];
    $max = Scope::maxDepth($site);
    return '<section class="panel"><details class="scope-box"' . (Scope::active($site) ? ' open' : '') . '><summary><h2>Phạm vi quét</h2>' . (Scope::active($site) ? '<span class="chip ok">' . icon('check') . 'Đang giới hạn</span>' : '<span class="chip">Quét toàn bộ website</span>') . '</summary>'
        . '<form method="post" action="' . e(url('/sites/' . $id . '/scope')) . '">' . csrf_field()
        . '<p class="hint">Mỗi dòng một mẫu. Mẫu bắt đầu bằng <code>/</code> so từ đầu đường dẫn, <code>*</code> là chuỗi bất kỳ, <code>$</code> là hết địa chỉ (giống robots.txt). Mẫu khác chỉ cần có trong địa chỉ. Trang chủ luôn được quét. Áp dụng từ lần quét toàn bộ kế tiếp; URL ngoài phạm vi bị bỏ khỏi danh sách trang.</p>'
        . '<div class="lc-grid"><label>Chỉ quét các đường dẫn<textarea name="scope_include" rows="4" spellcheck="false" placeholder="/brokers/&#10;/es/brokers/">' . e((string) ($site['scope_include'] ?? '')) . '</textarea><span class="hint">Để trống: quét mọi đường dẫn.</span></label>'
        . '<label>Bỏ qua các đường dẫn<textarea name="scope_exclude" rows="4" spellcheck="false" placeholder="/compare/?ids=&#10;/tag/&#10;/*.pdf$">' . e((string) ($site['scope_exclude'] ?? '')) . '</textarea></label></div>'
        . '<label class="scope-depth">Độ sâu tối đa<input type="number" name="max_depth" min="1" max="50" value="' . ($max ?? '') . '" placeholder="Không giới hạn"><span class="hint">Số bước đi theo link tính từ trang chủ; URL trong sitemap tính là 1 bước.</span></label>'
        . '<p><button class="btn quiet">Lưu phạm vi quét</button></p></form></details></section>';
}

function do_site_scope(array $site): void
{
    $inc = implode("\n", Scope::lines((string) ($_POST['scope_include'] ?? '')));
    $exc = implode("\n", Scope::lines((string) ($_POST['scope_exclude'] ?? '')));
    $d   = trim((string) ($_POST['max_depth'] ?? ''));
    q('UPDATE sites SET scope_include = ?, scope_exclude = ?, max_depth = ? WHERE id = ?', [$inc, $exc, $d === '' ? null : max(1, min(50, (int) $d)), $site['id']]);
    flash($inc . $exc . $d === '' ? 'Đã bỏ giới hạn phạm vi quét. Lần quét toàn bộ kế tiếp sẽ quét cả website.' : 'Đã lưu phạm vi quét, áp dụng từ lần quét toàn bộ kế tiếp.');
}

/* ---------- Quét lại theo danh sách URL (Lịch sử quét) ---------- */

function recrawl_form(int $id): string
{
    return '<section class="panel"><details class="scope-box"><summary><h2>Quét lại theo danh sách URL</h2><span class="hint">Kiểm tra nhanh một nhóm trang sau khi sửa, không cần quét cả website</span></summary>'
        . '<form method="post" action="' . e(url('/sites/' . $id . '/recrawl')) . '">' . csrf_field() . '<input type="hidden" name="back" value="scans">'
        . '<label>Danh sách URL<textarea name="urls" rows="6" spellcheck="false" placeholder="https://…/brokers/xm/&#10;/brokers/exness/" required></textarea><span class="hint">Mỗi dòng một URL của website này (địa chỉ đầy đủ hoặc đường dẫn bắt đầu bằng /), tối đa ' . RECRAWL_MAX . ' URL. Công cụ đọc lại đúng các trang này, cập nhật lỗi của chúng và các lỗi so sánh giữa các trang; không đọc lại sitemap, không đi theo link mới.</span></label>'
        . '<p><button class="btn quiet">' . icon('refresh') . 'Quét lại các URL này</button></p></form></details></section>';
}

function do_site_recrawl(array $site): never
{
    $id   = (int) $site['id'];
    $urls = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($_POST['urls'] ?? '')))));
    [$n, $msg] = Jobs::recrawl($site, (array) ($_POST['ids'] ?? []), $urls);
    if ($n > 0) {
        flash('Đang quét lại ' . $n . ' URL. ' . ($msg !== '' ? $msg . ' ' : '') . 'Khi xong, Lịch sử quét có thêm một dòng “Quét lại ' . $n . ' URL”.');
    } else {
        flash($msg, 'err');
    }
    $back = (string) ($_POST['back'] ?? '');
    if ($back === 'code' && isset(Checks::catalog()[(string) ($_POST['code'] ?? '')])) {
        redirect('/sites/' . $id . '/issues', ['code' => (string) $_POST['code']]);
    }
    if ($back === 'url' && (int) ($_POST['url_id'] ?? 0)) {
        redirect('/sites/' . $id . '/url/' . (int) $_POST['url_id']);
    }
    redirect('/sites/' . $id . ($n > 0 || $back === 'scans' ? '/scans' : ''));
}
