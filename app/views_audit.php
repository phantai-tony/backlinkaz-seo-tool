<?php
/**
 * Pages for working through an audit: the decision on each finding, the history of scans with what
 * changed between them, and the pages Google has not indexed yet.
 */
declare(strict_types=1);

function status_chip(string $status, string $note = ''): string
{
    return '<span class="stt stt-' . e($status) . '"' . ($note !== '' ? ' title="' . e($note) . '"' : '') . '>' . (Marks::LABELS[$status] ?? '') . '</span>';
}

/** The rescan button. It is never disabled: starting again in the middle of a scan simply restarts it. */
function rescan_form(int $id, string $back = '', string $label = 'Quét lại toàn bộ', string $class = 'btn'): string
{
    return '<form method="post" action="' . e(url('/sites/' . $id . '/scan')) . '">' . csrf_field() . '<input type="hidden" name="back" value="' . e($back) . '"><button class="' . $class . '">' . icon('refresh') . $label . '</button></form>';
}

/** Live progress: the crawl first, then (with Search Console connected) Google's answers about each page. */
function scan_panel(int $id, array $st): string
{
    if (!$st['busy'] && !$st['gsc_busy']) {
        return '';
    }
    $crawl = $st['busy'];
    [$done, $all] = $crawl ? [$st['crawled'], $st['total']] : [min($st['gsc_fresh'], $st['indexable']), $st['indexable']];
    // A scan that was just requested has not reset the pages yet; the old numbers would show a full bar.
    $fresh = $crawl && ($st['job']['type'] ?? '') === 'sitemap';
    $pct   = $all && !$fresh ? (int) round(100 * $done / $all) : 0;
    return '<div class="panel scan' . ($crawl ? '' : ' quiet') . '" id="scan" data-mode="' . ($crawl ? 'crawl' : 'gsc') . '" data-run="' . e(url('/sites/' . $id . '/run')) . '" data-csrf="' . e(csrf_token()) . '"><div class="scanhead"><b>' . ($crawl ? 'Đang quét website' : 'Đang hỏi Google về trạng thái index') . '</b><span id="scan-text">' . ($fresh ? 'Đang đọc sitemap' : $done . '/' . $all . ' URL' . (in_array($st['job']['type'] ?? '', ['extlinks', 'render'], true) && ($st['job']['note'] ?? '') !== '' ? ', ' . e((string) $st['job']['note']) : '')) . '</span></div><div class="bar"><span id="scan-bar" style="width:' . $pct . '%"></span></div><p class="hint">' . ($crawl ? 'Trang tự cập nhật. Bạn có thể rời đi, việc quét vẫn tiếp tục ở nền.' : 'Kết quả quét đã đầy đủ. Bước này chỉ cập nhật cột Google, và vẫn chạy ở nền nếu bạn rời trang.') . '</p></div>';
}

/** "12 đã hết, 3 mới" for a scan, from the numbers stored when it finished. Empty for the first scan. */
function scan_delta(array $scan): string
{
    $c = (array) json_decode((string) ($scan['counts'] ?? ''), true);
    if (!isset($c['fixed'])) {
        return '';
    }
    return '<span class="delta' . ($c['fixed'] ? ' good' : '') . '">' . (int) $c['fixed'] . ' đã hết</span> <span class="delta' . ($c['new'] ? ' bad' : '') . '">' . (int) $c['new'] . ' mới</span>';
}

/** Form that sets the decision for a whole issue type on this site. */
function mark_form(int $siteId, string $code, ?array $mark, string $back, string $f = ''): string
{
    $cur = $mark['status'] ?? 'open';
    $h   = '<details class="markbox"><summary>' . ($mark ? 'Sửa trạng thái' : 'Đặt trạng thái') . '</summary><form method="post" action="' . e(url('/sites/' . $siteId . '/mark')) . '">' . csrf_field() . '<input type="hidden" name="code" value="' . e($code) . '"><input type="hidden" name="back" value="' . e($back) . '"><input type="hidden" name="f" value="' . e($f) . '"><fieldset class="radios"><legend>Trạng thái của cả nhóm lỗi này</legend>';
    foreach (['open', 'doing', 'done', 'skip'] as $s) {
        $h .= '<label><input type="radio" name="status" value="' . $s . '"' . ($cur === $s ? ' checked' : '') . '> ' . Marks::LABELS[$s] . '</label>';
    }
    return $h . '</fieldset><label>Ghi chú<textarea name="note" rows="2" maxlength="480" placeholder="Lý do, người phụ trách, hạn xử lý…">' . e($mark['note'] ?? '') . '</textarea><span class="hint">Bắt buộc khi chọn Không xử lý. Ghi chú hiện trong báo cáo gửi khách.</span></label><button class="btn quiet">Lưu</button></form></details>';
}

/* ---------- audit: findings and decisions ---------- */

function page_issues(int $id): void
{
    $site = own_site($id);
    $cat  = Checks::catalog();
    $code = (string) ($_GET['code'] ?? '');
    if ($code !== '' && isset($cat[$code])) {
        page_issue_code($site, $code);
        return;
    }
    $st        = site_stats($id);
    $groups    = $st['groups'];
    $confirmed = Marks::confirmed($id);
    $f         = in_array($_GET['f'] ?? '', ['doing', 'done', 'skip', 'all'], true) ? (string) $_GET['f'] : 'todo';
    $pick      = ['todo' => fn($g) => $g['todo'], 'doing' => fn($g) => $g['doing'], 'done' => fn($g) => $g['done'], 'skip' => fn($g) => $g['skip'], 'all' => fn($g) => $g['c']];
    $labels    = ['todo' => 'Cần xử lý', 'doing' => 'Đang xử lý', 'done' => 'Đã xử lý', 'skip' => 'Không xử lý', 'all' => 'Tất cả'];

    $h = scan_panel($id, $st) . '<div class="toolbar"><div class="seg-control">';
    foreach ($labels as $k => $label) {
        $n  = array_sum(array_map($pick[$k], $groups));
        $h .= '<a href="' . e(url('/sites/' . $id . '/issues', $k === 'todo' ? [] : ['f' => $k])) . '"' . ($f === $k ? ' class="on"' : '') . '>' . $label . ' <span>' . $n . '</span></a>';
    }
    $h .= '</div>' . rescan_form($id, 'issues', 'Quét lại để kiểm tra', 'btn quiet') . '</div>';

    $last  = Scans::latest($id);
    $delta = $last ? scan_delta($last) : '';
    if ($delta !== '') {
        $h .= '<p class="verify">Lần quét ' . fmt_date($last['finished_at']) . ' so với lần trước: ' . $delta . '. <a href="' . e(url('/sites/' . $id . '/scans/' . $last['id'])) . '">Xem lỗi nào đã hết</a></p>';
    }
    $h .= el_summary_line($id) . paged_line($id);

    $rows = '';
    foreach ($groups as $g) {
        $n = $pick[$f]($g);
        if ($n < 1) {
            continue;
        }
        $c     = $cat[$g['code']] ?? [1, 'practice', $g['code'], ''];
        $chips = '';
        // "Cần xử lý" shows what is in motion; "Tất cả" shows every decision; the other tabs already say the status.
        foreach (['todo' => ['redo', 'doing'], 'all' => ['redo', 'doing', 'done', 'skip']][$f] ?? [] as $s) {
            if ($g[$s] > 0) {
                $chips .= status_chip($s) . ($g[$s] !== $n ? '<span class="chipn">' . $g[$s] . ' trang</span>' : '');
            }
        }
        $note  = $g['mark'] && $g['mark']['note'] !== '' ? '<p class="marknote">' . e($g['mark']['note']) . ' <span>' . fmt_date($g['mark']['updated_at']) . '</span></p>' : '';
        $rows .= '<li class="s' . $g['severity'] . ' issue"><div class="issue-main"><a href="' . e(url('/sites/' . $id . '/issues', ['code' => $g['code']])) . '"><span class="t">' . e(issue_title($g['code'], $g['severity'])) . '</span><span class="d">' . e($c[3]) . '</span></a><div class="issue-meta">' . src_tag($c[1]) . $chips . '</div>' . $note . mark_form($id, $g['code'], $g['mark'], 'list', $f === 'todo' ? '' : $f) . '</div><b>' . $n . '<small>trang</small></b></li>';
    }
    if ($f === 'done') {
        foreach ($confirmed as $m) {
            $c     = $cat[$m['code']] ?? [1, 'practice', $m['code'], ''];
            $rows .= '<li class="issue fixed"><div class="issue-main"><span class="t">' . e($c[2]) . '</span><div class="issue-meta"><span class="stt stt-ok">Đã hết sau khi quét lại</span></div>' . ($m['note'] !== '' ? '<p class="marknote">' . e($m['note']) . ' <span>' . fmt_date($m['updated_at']) . '</span></p>' : '') . '</div><b>0<small>trang</small></b></li>';
        }
    }
    if ($rows !== '') {
        $h .= '<section class="panel"><ul class="todo detail">' . $rows . '</ul></section>';
        if ($f === 'done' && array_sum(array_map($pick['done'], $groups)) > 0) {
            $h .= '<p class="hint">Lỗi “Đã xử lý” được xác nhận ở lần quét tiếp theo: hết thì biến khỏi danh sách, còn thì chuyển thành “Vẫn còn sau khi quét lại”.</p>';
        }
    } else {
        $empty = [
            'todo'  => [$st['crawled'] ? 'Không còn lỗi nào cần xử lý' : 'Chưa có kết quả audit', $st['crawled'] ? 'Các lỗi còn lại đã được đánh dấu xử lý hoặc không xử lý.' : 'Kết quả hiện ra khi lượt quét hoàn tất.'],
            'doing' => ['Chưa có lỗi nào đang xử lý', 'Ở tab Cần xử lý, bấm “Đặt trạng thái” trên một lỗi rồi chọn Đang xử lý.'],
            'done'  => ['Chưa có lỗi nào đánh dấu đã xử lý', 'Sửa xong trên website thì đánh dấu Đã xử lý, rồi bấm Quét lại để kiểm tra.'],
            'skip'  => ['Chưa có lỗi nào chọn không xử lý', 'Lỗi không xử lý cần ghi lý do; chúng không làm giảm điểm audit và hiện riêng trong báo cáo.'],
            'all'   => ['Chưa có kết quả audit', 'Kết quả hiện ra khi lượt quét hoàn tất.'],
        ][$f];
        $h .= '<section class="panel empty"><h2>' . $empty[0] . '</h2><p>' . $empty[1] . '</p></section>';
    }
    site_frame($site, '/issues', $h);
}

/** One issue type: the pages that have it, each with its own status. */
function page_issue_code(array $site, string $code): void
{
    $id   = (int) $site['id'];
    $c    = Checks::catalog()[$code];
    $list = Marks::issues($id, $code);
    $mark = Marks::forSite($id)[$code][0] ?? null;
    $h    = '<p class="crumb"><a href="' . e(url('/sites/' . $id . '/issues')) . '">Audit</a> / ' . e($c[2]) . '</p><section class="panel"><div class="panelhead"><h2>' . e($c[2]) . '</h2>' . ($mark ? status_chip($mark['status']) : '') . '</div><p>' . e($c[3]) . '</p><p class="hint">Công cụ báo khi: ' . e($c['rule'] ?? '') . '</p>' . src_tag($c[1], $code) . ($mark && $mark['note'] !== '' ? '<p class="marknote">' . e($mark['note']) . ' <span>' . fmt_date($mark['updated_at']) . '</span></p>' : '') . mark_form($id, $code, $mark, 'code') . '</section>';
    if (!$list) {
        $h .= '<section class="panel empty"><h2>Lần quét mới nhất không còn trang nào có lỗi này</h2><p><a href="' . e(url('/sites/' . $id . '/issues')) . '">Về danh sách audit</a></p></section>';
        site_frame($site, '/issues', $h);
        return;
    }
    $h .= '<form method="post" action="' . e(url('/sites/' . $id . '/mark')) . '">' . csrf_field() . '<input type="hidden" name="code" value="' . e($code) . '"><input type="hidden" name="back" value="code"><input type="hidden" name="scope" value="urls"><div class="bulkbar"><span>Với các URL đã tích</span><select name="status" aria-label="Trạng thái"><option value="">Chọn trạng thái</option><option value="doing">Đang xử lý</option><option value="done">Đã xử lý</option><option value="skip">Không xử lý</option><option value="open">Chưa xử lý</option><option value="inherit">Theo trạng thái của nhóm</option></select><input name="note" maxlength="480" placeholder="Ghi chú, bắt buộc khi Không xử lý" aria-label="Ghi chú"><button class="btn quiet">Áp dụng</button><button class="btn quiet" formaction="' . e(url('/sites/' . $id . '/recrawl')) . '" title="Đọc lại các trang đã tích để kiểm tra sau khi sửa, không quét cả website">' . icon('refresh') . 'Quét lại URL đã tích</button></div>';
    // Trang nhiều lượt nhấp / hiển thị lên đầu (số liệu Search Console 28 ngày, nếu đã kết nối)
    $traffic = [];
    foreach (gi_pages($id) as $g) {
        $traffic[$g['page_hash']] = $g;
    }
    foreach ($list as &$u) {
        $t                = $traffic[sha1(Http::clean((string) $u['url']))] ?? null;
        $u['clicks']      = (int) ($t['clicks'] ?? 0);
        $u['impressions'] = (int) ($t['impressions'] ?? 0);
    }
    unset($u);
    usort($list, fn($a, $b) => [$b['clicks'], $b['impressions']] <=> [$a['clicks'], $a['impressions']]);
    $h .= '<section class="panel flush"><table data-sort-table><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả"></th><th>URL</th><th class="num" data-sort="num">Nhấp 28 ngày</th><th class="num" data-sort="num">Hiển thị</th><th>Chi tiết</th><th>Trạng thái</th></tr></thead><tbody>';
    foreach (array_slice($list, 0, 500) as $u) {
        $h .= '<tr><td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $u['url_id'] . '" aria-label="Chọn URL"></td><td class="urlcell"><a href="' . e(url('/sites/' . $id . '/url/' . $u['url_id'])) . '">' . e(url_label($u['url'], 80)) . '</a></td>'
            . '<td class="num" data-v="' . $u['clicks'] . '">' . ($traffic ? gx_n($u['clicks']) : '–') . '</td><td class="num" data-v="' . $u['impressions'] . '">' . ($traffic ? gx_n($u['impressions']) : '–') . '</td>'
            . '<td>' . e($u['detail'] !== '' ? $u['detail'] : short((string) $u['title'], 80)) . '</td><td>' . status_chip($u['status']) . ($u['own'] && $u['note'] !== '' ? '<span class="cellnote">' . e($u['note']) . '</span>' : '') . '</td></tr>';
    }
    $h .= '</tbody></table></section></form>' . ($traffic ? '<p class="hint">Xếp sẵn theo lượt nhấp 28 ngày của trang: trang mang nhiều traffic nên sửa trước.</p>' : '') . (count($list) > 500 ? '<p class="hint">Hiện 500 trên ' . count($list) . ' URL. Xuất Excel ở mục Lịch sử quét để có đủ danh sách.</p>' : '');
    site_frame($site, '/issues', $h);
}

/* ---------- scan history ---------- */

function page_scans(int $id): void
{
    $site = own_site($id);
    $st   = site_stats($id);
    if (!$st['busy']) {
        Scans::baseline($id);
    }
    $list = Scans::history($id);
    $h    = scan_panel($id, $st) . '<div class="toolbar"><p class="hint">Mỗi lần quét toàn bộ website được lưu lại để so sánh và xuất báo cáo. Công cụ tự quét lại mỗi ' . (int) cfg('rescan_days', 7) . ' ngày.</p>' . rescan_form($id, 'scans') . '</div>' . ($list ? recrawl_form($id) : '');
    if (!$list) {
        $h .= '<section class="panel empty"><h2>Chưa có lần quét nào được lưu</h2><p>Lịch sử bắt đầu từ lần quét tiếp theo. Bấm Quét lại toàn bộ để tạo bản ghi đầu tiên.</p></section>';
        site_frame($site, '/scans', $h);
        return;
    }
    $h .= '<section class="panel flush"><table class="scans" data-sort-table><thead><tr><th>Thời gian quét</th><th class="num">URL</th><th class="num">Index được</th><th class="num">Điểm</th><th class="num">Cao</th><th class="num">TB</th><th class="num">Thấp</th><th>So với lần trước</th><th></th></tr></thead><tbody>';
    foreach ($list as $s) {
        $part = (int) (((array) json_decode((string) $s['counts'], true))['partial'] ?? 0);
        $h   .= '<tr><td><a href="' . e(url('/sites/' . $id . '/scans/' . $s['id'])) . '">' . fmt_date($s['finished_at']) . '</a>' . ($part ? ' <span class="chip" title="Chỉ đọc lại các URL được chọn; các trang khác giữ kết quả của lần quét trước">Quét lại ' . $part . ' URL</span>' : '') . '</td><td class="num">' . (int) $s['crawled'] . '</td><td class="num">' . (int) $s['indexable'] . '</td><td class="num"><b>' . ($s['score'] === null ? '–' : (int) $s['score']) . '</b></td><td class="num' . ($s['high'] ? ' hot' : '') . '">' . (int) $s['high'] . '</td><td class="num">' . (int) $s['med'] . '</td><td class="num">' . (int) $s['low'] . '</td><td>' . (scan_delta($s) ?: '<span class="muted">Lần đầu</span>') . '</td><td class="rowlinks">' . ($s['has_snapshot'] ? '<a href="' . e(url('/sites/' . $id . '/scans/' . $s['id'] . '/export')) . '">Xuất Excel</a>' : '<span class="muted">Chỉ còn số tổng</span>') . '</td></tr>';
    }
    $h .= '</tbody></table></section><p class="hint">Cột Cao, TB, Thấp là số lỗi theo mức độ, không tính lỗi đã chọn Không xử lý. Chi tiết từng URL được giữ cho 30 lần quét gần nhất.</p>';
    site_frame($site, '/scans', $h);
}

/** The body of one scan's report: numbers, changes since the scan before, findings. Used signed in and on the client link. */
function scan_body(array $site, array $scan, ?array $base = null): string
{
    $cat  = Checks::catalog();
    $data = Scans::data($scan);
    $h    = '<div class="kpis"><div><b>' . (int) $scan['crawled'] . '</b><span>URL đã quét</span></div><div><b>' . (int) $scan['indexable'] . '</b><span>index được</span></div><div><b>' . (int) $scan['blocked'] . '</b><span>không index được</span></div><div><b>' . ($scan['score'] === null ? '–' : (int) $scan['score']) . '</b><span>điểm audit trên 100</span></div><div><b>' . (int) $scan['high'] . ' / ' . (int) $scan['med'] . ' / ' . (int) $scan['low'] . '</b><span>lỗi cao / trung bình / thấp</span></div>' . ((int) $scan['gsc_checked'] ? '<div><b>' . (int) $scan['gsc_indexed'] . '/' . (int) $scan['gsc_checked'] . '</b><span>Google đã index</span></div>' : '') . '</div>';
    if (!$data) {
        return $h . '<section class="panel"><p>Chi tiết từng URL của lần quét này đã được dọn; công cụ giữ chi tiết cho 30 lần quét gần nhất. Các con số tổng hợp ở trên vẫn đúng.</p></section>';
    }
    $prev  = $base ?? Scans::previous($scan);
    $pdata = $prev ? Scans::data($prev) : null;
    if ($pdata) {
        $d  = Scans::compare($pdata, $data);
        $h .= '<section class="panel"><h2>So với lần quét ' . fmt_date($prev['finished_at']) . '</h2><div class="diffnums"><div class="good"><b>' . count($d['fixed']) . '</b><span>lỗi đã hết</span></div><div class="bad"><b>' . count($d['new']) . '</b><span>lỗi mới</span></div><div><b>' . $d['kept'] . '</b><span>lỗi còn nguyên</span></div><div><b>' . ((int) $scan['score'] - (int) $prev['score'] >= 0 ? '+' : '') . ((int) $scan['score'] - (int) $prev['score']) . '</b><span>điểm audit</span></div></div>';
        foreach (['fixed' => 'Đã hết', 'new' => 'Mới xuất hiện'] as $kind => $label) {
            if (!$d[$kind]) {
                continue;
            }
            $by = [];
            foreach ($d[$kind] as $i) {
                $by[$i['code'] . '|' . $i['severity']][] = $i['url'];
            }
            $h .= '<h3 class="difftitle ' . ($kind === 'fixed' ? 'good' : 'bad') . '">' . $label . '</h3>';
            foreach ($by as $k => $urls) {
                [$code, $sev] = explode('|', $k);
                $h           .= '<details class="difflist"><summary>' . e(issue_title($code, (int) $sev)) . ' <span>' . count($urls) . ' trang</span></summary><ul>';
                foreach (array_slice($urls, 0, 100) as $u) {
                    $h .= '<li>' . e(short($u, 120)) . '</li>';
                }
                $h .= (count($urls) > 100 ? '<li class="muted">và ' . (count($urls) - 100) . ' URL khác, có đủ trong file Excel</li>' : '') . '</ul></details>';
            }
        }
        foreach (['gained' => 'Trang trở thành index được', 'lost' => 'Trang không còn index được'] as $kind => $label) {
            if ($d[$kind]) {
                $h .= '<details class="difflist"><summary>' . $label . ' <span>' . count($d[$kind]) . ' trang</span></summary><ul>';
                foreach (array_slice($d[$kind], 0, 100) as $u) {
                    $h .= '<li>' . e(short($u, 120)) . '</li>';
                }
                $h .= '</ul></details>';
            }
        }
        foreach (['added' => 'Trang mới xuất hiện', 'removed' => 'Trang không còn trong lần quét'] as $kind => $label) {
            if ($d[$kind]) {
                $h .= '<details class="difflist"><summary>' . $label . ' <span>' . count($d[$kind]) . ' trang</span></summary><ul>';
                foreach (array_slice($d[$kind], 0, 100) as $u) {
                    $h .= '<li>' . e(short($u, 120)) . '</li>';
                }
                $h .= (count($d[$kind]) > 100 ? '<li class="muted">và ' . (count($d[$kind]) - 100) . ' URL khác</li>' : '') . '</ul></details>';
            }
        }
        foreach (['retitled' => 'Title đã đổi', 'redesc' => 'Meta description đã đổi'] as $kind => $label) {
            if ($d[$kind]) {
                $h .= '<details class="difflist"><summary>' . $label . ' <span>' . count($d[$kind]) . ' trang</span></summary><ul>';
                foreach (array_slice($d[$kind], 0, 100) as [$u, $was, $now]) {
                    $h .= '<li>' . e(short($u, 100)) . '<br><span class="muted">Trước:</span> ' . e(short($was, 160)) . '<br><span class="muted">Sau:</span> ' . e(short($now, 160)) . '</li>';
                }
                $h .= '</ul></details>';
            }
        }
        if (!$d['fixed'] && !$d['new'] && !$d['gained'] && !$d['lost'] && !$d['added'] && !$d['removed'] && !$d['retitled'] && !$d['redesc']) {
            $h .= '<p class="muted">Không có thay đổi nào giữa hai lần quét.</p>';
        }
        $h .= '</section>';
    } else {
        $h .= '<section class="panel"><p class="muted">' . ($prev ? 'Lần quét trước không còn dữ liệu chi tiết để so sánh.' : 'Đây là lần quét đầu tiên được lưu, chưa có gì để so sánh.') . '</p></section>';
    }

    $groups = [];
    foreach ($data['issues'] as $i) {
        $k = $i['code'] . '|' . $i['severity'];
        $groups[$k] ??= ['code' => $i['code'], 'severity' => (int) $i['severity'], 'c' => 0, 'skip' => 0, 'doing' => 0, 'done' => 0, 'note' => ''];
        $groups[$k]['c']++;
        if (isset($groups[$k][$i['status']])) {
            $groups[$k][$i['status']]++;
        }
        if ($i['status'] === 'skip' && $i['note'] !== '') {
            $groups[$k]['note'] = $i['note'];
        }
    }
    usort($groups, fn($a, $b) => [$b['severity'], $b['c']] <=> [$a['severity'], $a['c']]);
    $open = $left = '';
    foreach ($groups as $g) {
        $c = $cat[$g['code']] ?? [1, 'practice', $g['code'], ''];
        if ($g['c'] - $g['skip'] > 0) {
            $open .= '<li class="s' . $g['severity'] . '"><div><span class="t">' . e(issue_title($g['code'], $g['severity'])) . '</span><span class="d">' . e($c[3]) . '</span><div class="issue-meta">' . src_tag($c[1], $g['code']) . ($g['doing'] ? status_chip('doing') : '') . ($g['done'] ? status_chip('done') : '') . '</div></div><b>' . ($g['c'] - $g['skip']) . '<small>trang</small></b></li>';
        }
        if ($g['skip'] > 0) {
            $left .= '<li class="s0"><div><span class="t">' . e(issue_title($g['code'], $g['severity'])) . '</span>' . ($g['note'] !== '' ? '<span class="d">Lý do: ' . e($g['note']) . '</span>' : '') . '</div><b>' . $g['skip'] . '<small>trang</small></b></li>';
        }
    }
    $h .= '<section class="panel"><h2>Lỗi audit của lần quét này</h2>' . ($open !== '' ? '<ul class="todo detail">' . $open . '</ul>' : '<p>Không có lỗi nào cần xử lý.</p>') . '</section>';
    if ($left !== '') {
        $h .= '<section class="panel"><h2>Không xử lý, kèm lý do</h2><ul class="todo detail">' . $left . '</ul><p class="hint">Các mục này không tính vào điểm audit.</p></section>';
    }
    return $h;
}

function page_scan(int $id, int $scanId): void
{
    $site = own_site($id);
    $scan = row("SELECT * FROM scans WHERE id = ? AND site_id = ? AND status = 'done'", [$scanId, $id]);
    if (!$scan) {
        not_found();
    }
    $public  = url('/r/' . $site['report_token'] . '/s/' . $scan['id']);
    // v0.19.0: chọn lần quét để so sánh (mặc định lần ngay trước)
    $older = rows("SELECT id, finished_at FROM scans WHERE site_id = ? AND status = 'done' AND id < ? AND snapshot IS NOT NULL ORDER BY id DESC LIMIT 30", [$id, $scan['id']]);
    $vs    = (int) ($_GET['vs'] ?? 0);
    $base  = $vs ? row("SELECT * FROM scans WHERE id = ? AND site_id = ? AND status = 'done' AND id < ?", [$vs, $id, $scan['id']]) : null;
    $pick  = '';
    if (count($older) > 1) {
        $pick = '<form method="get" class="noprint scanvs"><label>So sánh với lần quét <select name="vs" onchange="this.form.submit()">';
        foreach ($older as $i => $o) {
            $pick .= '<option value="' . (int) $o['id'] . '"' . (($base ? (int) $base['id'] === (int) $o['id'] : $i === 0) ? ' selected' : '') . '>' . fmt_date($o['finished_at']) . ($i === 0 ? ' (ngay trước)' : '') . '</option>';
        }
        $pick .= '</select></label> <button class="btn quiet">So sánh</button></form>';
    }
    $h       = '<p class="crumb noprint"><a href="' . e(url('/sites/' . $id . '/scans')) . '">Lịch sử quét</a> / ' . fmt_date($scan['finished_at']) . '</p><h2 class="printonly">Báo cáo lần quét ' . fmt_date($scan['finished_at']) . ', ' . e($site['domain']) . '</h2>' . $pick . scan_body($site, $scan, $base);
    $h      .= '<section class="panel noprint"><h2>Gửi báo cáo lần quét này cho khách</h2><p class="hint">Link chỉ xem, không cần đăng nhập.</p><div class="copyrow"><input readonly id="scan-link" value="' . e($public) . '" aria-label="Link báo cáo lần quét"><button type="button" class="btn quiet" data-copy="scan-link">Chép</button></div></section>';
    $actions = ($scan['snapshot'] ? '<a class="btn" href="' . e(url('/sites/' . $id . '/scans/' . $scan['id'] . '/export')) . '">Xuất Excel</a>' : '') . '<button type="button" class="btn quiet" onclick="window.print()">In hoặc lưu PDF</button>';
    site_frame($site, '/scans', $h, $actions);
}

/* ---------- pages Google has not indexed ---------- */

/** Search Console's wording for a page that is not indexed, in Vietnamese, with what Google's help says to do. */
function page_indexing(int $id): void
{
    $site = own_site($id);
    $st   = site_stats($id);
    $acc  = (int) $site['google_account_id'];
    if (!$acc || $site['gsc_property'] === '') {
        site_frame($site, '/indexing', '<section class="panel empty"><h2>Cần kết nối Search Console</h2><p>Danh sách URL Google chưa index, lý do Google đưa ra và việc gửi sitemap đều lấy từ Search Console của website.</p><p><a class="btn" href="' . e(url('/google')) . '">' . icon('google') . 'Kết nối Search Console</a></p></section>');
        return;
    }
    $write   = Gsc::canWrite($acc);
    $missing = max(0, $st['gsc_checked'] - $st['gsc_indexed']);
    $h       = scan_panel($id, $st) . '<div class="kpis"><div><b>' . $st['indexable'] . '</b><span>URL đủ điều kiện index</span></div><div><b>' . $st['gsc_indexed'] . '</b><span>Google đã index</span></div><div><b>' . $missing . '</b><span>Google chưa index</span></div><div><b>' . max(0, $st['indexable'] - $st['gsc_checked']) . '</b><span>chưa hỏi Google</span></div></div>';

    // How pages get into Google's index, and the one bulk action the API allows.
    $h .= '<section class="panel"><h2>Google nhận yêu cầu index bằng cách nào</h2><p>Google không có API yêu cầu index cho trang thông thường; Indexing API chỉ dùng được cho trang tin tuyển dụng và livestream. Có hai cách chính thức:</p><ul class="plain"><li><b>Gửi sitemap</b>, cho nhiều URL cùng lúc. Làm được ngay tại đây.</li><li><b>Request indexing trong URL Inspection</b> của Search Console, cho từng URL. Công cụ mở sẵn đúng trang kiểm tra của từng URL; bạn bấm nút yêu cầu ở đó, rồi tích “Đã yêu cầu index” để công cụ theo dõi.</li></ul><p class="hint">Theo Google: yêu cầu nhiều lần cho cùng một URL không làm nhanh hơn, việc thu thập có thể mất vài ngày tới vài tuần, và không có gì bảo đảm trang sẽ được index. Google tự thu thập lại các trang; chỉ nên yêu cầu sau một thay đổi quan trọng.</p>';
    $roots = json_decode((string) $site['sitemaps'], true) ?: [];
    // Asking Google takes about a second, so the answer is kept for ten minutes.
    $known = cache_get('sm:' . $id, 600);
    if ($known === null) {
        $known = Gsc::sitemaps($acc, $site['gsc_property']);
        cache_set('sm:' . $id, $known);
    }
    if ($known) {
        $h .= '<table class="inner" data-sort-table><thead><tr><th>Sitemap Google đang giữ</th><th>Gửi lần cuối</th><th>Google tải lần cuối</th><th class="num">Số URL</th><th class="num">Lỗi</th><th class="num">Cảnh báo</th></tr></thead><tbody>';
        foreach (array_slice($known, 0, 20) as $sm) {
            $n  = array_sum(array_map(fn($c) => (int) ($c['submitted'] ?? 0), (array) ($sm['contents'] ?? [])));
            $h .= '<tr><td class="urlcell">' . e((string) ($sm['path'] ?? '')) . (!empty($sm['isPending']) ? ' <span class="muted">đang chờ xử lý</span>' : '') . '</td><td>' . fmt_date(isset($sm['lastSubmitted']) ? gmdate('Y-m-d H:i:s', (int) strtotime($sm['lastSubmitted'])) : null) . '</td><td>' . fmt_date(isset($sm['lastDownloaded']) ? gmdate('Y-m-d H:i:s', (int) strtotime($sm['lastDownloaded'])) : null) . '</td><td class="num">' . ($n ?: '–') . '</td><td class="num' . (!empty($sm['errors']) ? ' hot' : '') . '">' . (int) ($sm['errors'] ?? 0) . '</td><td class="num">' . (int) ($sm['warnings'] ?? 0) . '</td></tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<p class="muted">' . ($known === null ? 'Không đọc được danh sách sitemap từ Search Console lúc này.' : 'Search Console chưa có sitemap nào của website này.') . '</p>';
    }
    $h .= '<p class="hint">Sitemap công cụ tìm thấy trên website: ' . ($roots ? e(implode(', ', $roots)) : 'chưa có, hãy quét lại') . '.' . ($site['gsc_sitemap_at'] ? ' Gửi từ công cụ lần cuối: ' . fmt_date($site['gsc_sitemap_at']) . '.' : '') . '</p>';
    if ($write) {
        $h .= '<form method="post" action="' . e(url('/sites/' . $id . '/indexing')) . '">' . csrf_field() . '<input type="hidden" name="action" value="sitemap"><button class="btn"' . ($roots ? '' : ' disabled') . '>Gửi lại sitemap cho Google</button></form>';
    } else {
        $h .= '<p><a class="btn" href="' . e(url('/google/connect', ['write' => 1, 'site' => $id])) . '">Cấp quyền gửi sitemap</a></p><p class="hint">Kết nối hiện tại chỉ có quyền đọc. Gửi sitemap cần thêm quyền quản lý Search Console; công cụ chỉ dùng quyền này để gửi sitemap, và tài khoản Google phải là Owner hoặc Full user của property.</p>';
    }
    $h .= '</section>';

    $all   = rows("SELECT * FROM urls WHERE site_id = ? AND indexable = 1 AND gsc_checked_at IS NOT NULL AND gsc_verdict <> 'PASS' ORDER BY (idx_requested_at IS NOT NULL), in_sitemap DESC, inlinks DESC, id", [$id]);
    $stale = array_values(array_filter($all, fn($u) => str_contains(strtolower((string) $u['gsc_coverage']), 'noindex') && !empty($u['crawled_at']) && gsc_noindex_stale($u)));
    $f     = ($_GET['f'] ?? '') === 'stale' && $stale ? 'stale' : '';
    $list  = array_slice($f === 'stale' ? $stale : $all, 0, 300);
    if ($list) {
        if ($stale) {
            $h .= '<div class="toolbar"><nav class="seg-control" aria-label="Lọc URL"><a href="' . e(url('/sites/' . $id . '/indexing')) . '"' . ($f === '' ? ' class="on"' : '') . '>Tất cả <span>' . gx_n(count($all)) . '</span></a><a href="' . e(url('/sites/' . $id . '/indexing', ['f' => 'stale'])) . '"' . ($f === 'stale' ? ' class="on"' : '') . '>Đã gỡ noindex, Google chưa thu thập lại <span>' . gx_n(count($stale)) . '</span></a></nav></div>';
            if ($f === 'stale') {
                $h .= '<p class="hint">Các trang này đã sửa xong: lần quét gần nhất thấy trang index được, nhưng Google thu thập lần cuối khi trang còn noindex. Bấm “Gửi lại sitemap cho Google” ở trên, rồi yêu cầu index từng trang quan trọng trong Search Console và tích “Đã yêu cầu index” để công cụ theo dõi.</p>';
            }
        }
        $h .= '<form method="post" action="' . e(url('/sites/' . $id . '/indexing')) . '">' . csrf_field() . '<input type="hidden" name="f" value="' . e($f) . '"><div class="bulkbar"><span>Với các URL đã tích</span><button class="btn quiet" name="action" value="requested">Đã yêu cầu index</button><button class="btn quiet" name="action" value="recheck">Hỏi lại Google ngay</button><button class="textbtn" name="action" value="clear">Bỏ đánh dấu</button></div><section class="panel flush"><div class="panelhead pad"><h2>' . ($f === 'stale' ? count($stale) . ' URL đã gỡ noindex, Google chưa thu thập lại' : $missing . ' URL Google chưa index') . '</h2></div><table data-sort-table><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả"></th><th>URL</th><th>Google nói</th><th>Google thu thập lần cuối</th><th>Sitemap</th><th class="num">Link tới</th></tr></thead><tbody>';
        foreach ($list as $u) {
            [$label, $advice] = gsc_explain((string) $u['gsc_coverage'], $u);
            $link             = $u['gsc_link'] !== '' ? $u['gsc_link'] : 'https://search.google.com/search-console/inspect?resource_id=' . rawurlencode($site['gsc_property']) . '&id=' . rawurlencode($u['url']);
            $h               .= '<tr><td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $u['id'] . '" aria-label="Chọn URL"></td><td class="urlcell"><a href="' . e(url('/sites/' . $id . '/url/' . $u['id'])) . '">' . e(url_label($u['url'], 60)) . '</a><span>' . e(short((string) $u['title'], 70)) . '</span>' . ($u['idx_requested_at'] ? '<span class="stt stt-doing">Đã yêu cầu index ' . e(substr(fmt_date($u['idx_requested_at']), 0, 5)) . '</span>' : '') . '</td><td class="gsay"><b>' . e($label) . '</b><span>' . e($advice) . '</span><a class="extlink" href="' . e($link) . '" target="_blank" rel="noopener noreferrer">Mở trong Search Console để yêu cầu index</a></td><td>' . fmt_date($u['gsc_last_crawl']) . '</td><td>' . ($u['in_sitemap'] ? 'Có' : '<span class="st bad">Không</span>') . '</td><td class="num">' . (int) $u['inlinks'] . '</td></tr>';
        }
        $h .= '</tbody></table></section></form><p class="hint">“Hỏi lại Google ngay” kiểm tra tối đa 10 URL mỗi lần. URL đã đánh dấu yêu cầu được công cụ hỏi lại Google mỗi ngày.</p>';
    } else {
        $h .= '<section class="panel empty"><h2>' . ($st['gsc_checked'] ? 'Google đã index mọi URL đã kiểm tra' : 'Chưa có câu trả lời từ Google') . '</h2><p>' . ($st['gsc_checked'] ? 'Không có URL nào cần yêu cầu index.' : 'Công cụ đang hỏi Google về từng URL; mỗi website tối đa 2.000 URL mỗi ngày.') . '</p></section>';
    }
    $won = rows("SELECT id, url, idx_requested_at, gsc_checked_at FROM urls WHERE site_id = ? AND idx_requested_at IS NOT NULL AND gsc_verdict = 'PASS' ORDER BY idx_requested_at DESC LIMIT 50", [$id]);
    if ($won) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Đã được index sau khi yêu cầu</h2></div><table data-sort-table><thead><tr><th>URL</th><th>Yêu cầu lúc</th><th>Google xác nhận lúc</th></tr></thead><tbody>';
        foreach ($won as $u) {
            $h .= '<tr><td class="urlcell">' . e(url_label($u['url'], 80)) . '</td><td>' . fmt_date($u['idx_requested_at']) . '</td><td>' . fmt_date($u['gsc_checked_at']) . '</td></tr>';
        }
        $h .= '</tbody></table></section>';
    }
    site_frame($site, '/indexing', $h);
}

/* ---------- client report ---------- */

/** The read-only report a client opens from a link: the current state, or one past scan. No sign-in and no way into the tool. */
function page_report(string $token, int $scanId = 0): void
{
    $site = row('SELECT * FROM sites WHERE report_token = ?', [$token]);
    if (!$site) {
        http_response_code(404);
        render('Báo cáo không tồn tại', '<section class="panel empty"><h1>Báo cáo không tồn tại hoặc link đã bị thu hồi</h1><p>Hãy xin link mới từ người gửi báo cáo.</p></section>', ['public' => true]);
        return;
    }
    $id   = (int) $site['id'];
    $foot = '<p class="hint reportfoot">Mỗi mục lỗi ghi rõ quy tắc lấy từ tài liệu Google hay từ thực hành ngành. <a href="' . e(url('/criteria')) . '">Xem đầy đủ tiêu chí audit</a>.</p>';
    if ($scanId) {
        $scan = row("SELECT * FROM scans WHERE id = ? AND site_id = ? AND status = 'done'", [$scanId, $id]);
        if (!$scan) {
            http_response_code(404);
            render('Không có lần quét này', '<section class="panel empty"><h1>Không có lần quét này</h1><p><a href="' . e(url('/r/' . $token)) . '">Mở báo cáo mới nhất</a></p></section>', ['public' => true]);
            return;
        }
        $h = '<div class="reporthead"><div><h1>Báo cáo SEO: ' . e($site['domain']) . '</h1><p class="sub">Lần quét ' . fmt_date($scan['finished_at']) . ', giờ Việt Nam. <a class="noprint" href="' . e(url('/r/' . $token)) . '">Xem báo cáo mới nhất</a></p></div><button type="button" class="btn quiet noprint" onclick="window.print()">In hoặc lưu PDF</button></div>' . scan_body($site, $scan) . $foot;
        render('Báo cáo ' . $site['domain'], $h, ['public' => true]);
        return;
    }
    $st  = site_stats($id);
    $cat = Checks::catalog();
    $h   = '<div class="reporthead"><div><h1>Báo cáo SEO: ' . e($site['domain']) . '</h1><p class="sub">Dữ liệu quét ngày ' . fmt_date($site['last_crawl_at']) . ', giờ Việt Nam</p></div><button type="button" class="btn quiet noprint" onclick="window.print()">In hoặc lưu PDF</button></div>';
    $h  .= '<div class="kpis"><div><b>' . $st['crawled'] . '</b><span>URL đã quét</span></div><div><b>' . $st['indexable'] . '</b><span>index được</span></div><div><b>' . $st['blocked'] . '</b><span>không index được</span></div><div><b>' . ($st['score'] === null ? '–' : $st['score']) . '</b><span>điểm audit trên 100</span></div>' . ($st['gsc_checked'] ? '<div><b>' . $st['gsc_indexed'] . '/' . $st['gsc_checked'] . '</b><span>Google đã index</span></div>' : '') . '</div>';
    $h  .= '<section class="panel"><h2>Khả năng index</h2>' . coverage_bar($st) . '<p class="hint">' . ($st['gsc_checked'] ? 'Số “Google đã index” lấy từ Google Search Console.' : 'Báo cáo cho biết trang có đủ điều kiện để index hay không. Trạng thái index thật cần kết nối Google Search Console.') . '</p></section>';

    $todo = $wait = $left = '';
    foreach ($st['groups'] as $g) {
        $c    = $cat[$g['code']] ?? [1, 'practice', $g['code'], ''];
        $name = '<span class="t">' . e(issue_title($g['code'], $g['severity'])) . '</span>';
        if ($g['todo'] > 0) {
            $todo .= '<li class="s' . $g['severity'] . '"><div>' . $name . '<span class="d">' . e($c[3]) . '</span><div class="issue-meta">' . src_tag($c[1], $g['code']) . ($g['doing'] ? status_chip('doing') : '') . ($g['redo'] ? status_chip('redo') : '') . '</div></div><b>' . $g['todo'] . '<small>trang</small></b></li>';
        }
        if ($g['done'] > 0) {
            $wait .= '<li class="s0"><div>' . $name . ($g['mark'] && $g['mark']['note'] !== '' ? '<span class="d">' . e($g['mark']['note']) . '</span>' : '') . '</div><b>' . $g['done'] . '<small>trang</small></b></li>';
        }
        if ($g['skip'] > 0) {
            $left .= '<li class="s0"><div>' . $name . ($g['mark'] && $g['mark']['status'] === 'skip' && $g['mark']['note'] !== '' ? '<span class="d">Lý do: ' . e($g['mark']['note']) . '</span>' : '<span class="d">Lý do ghi theo từng URL.</span>') . '</div><b>' . $g['skip'] . '<small>trang</small></b></li>';
        }
    }
    $h .= '<section class="panel"><h2>Lỗi cần xử lý và cách xử lý</h2>' . ($todo !== '' ? '<ul class="todo detail">' . $todo . '</ul>' : '<p>Không còn lỗi nào cần xử lý trong các mục kiểm tra.</p>') . '</section>';
    if ($wait !== '') {
        $h .= '<section class="panel"><h2>Đã xử lý, chờ lần quét sau xác nhận</h2><ul class="todo detail">' . $wait . '</ul></section>';
    }
    if ($left !== '') {
        $h .= '<section class="panel"><h2>Không xử lý, kèm lý do</h2><ul class="todo detail">' . $left . '</ul><p class="hint">Các mục này không tính vào điểm audit.</p></section>';
    }
    $scans = array_slice(Scans::history($id, 12), 0, 12);
    if ($scans) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Các lần quét</h2></div><table class="scans"><thead><tr><th>Thời gian quét</th><th class="num">URL</th><th class="num">Index được</th><th class="num">Điểm</th><th class="num">Lỗi cao / TB / thấp</th><th>So với lần trước</th></tr></thead><tbody>';
        foreach ($scans as $s) {
            $h .= '<tr><td><a href="' . e(url('/r/' . $token . '/s/' . $s['id'])) . '">' . fmt_date($s['finished_at']) . '</a></td><td class="num">' . (int) $s['crawled'] . '</td><td class="num">' . (int) $s['indexable'] . '</td><td class="num"><b>' . ($s['score'] === null ? '–' : (int) $s['score']) . '</b></td><td class="num">' . (int) $s['high'] . ' / ' . (int) $s['med'] . ' / ' . (int) $s['low'] . '</td><td>' . (scan_delta($s) ?: '<span class="muted">Lần đầu</span>') . '</td></tr>';
        }
        $h .= '</tbody></table></section>';
    }
    $kw = rows("SELECT keyword, SUM(impressions) AS i, SUM(clicks) AS c, MIN(position) AS p FROM keywords WHERE site_id = ? AND source = 'gsc' GROUP BY keyword ORDER BY i DESC LIMIT 20", [$id]);
    if ($kw) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Từ khóa hiển thị nhiều nhất, 28 ngày</h2></div><table><thead><tr><th>Từ khóa</th><th class="num">Hiển thị</th><th class="num">Nhấp</th><th class="num">Vị trí tốt nhất</th></tr></thead><tbody>';
        foreach ($kw as $k) {
            $h .= '<tr><td>' . e($k['keyword']) . '</td><td class="num">' . (int) $k['i'] . '</td><td class="num">' . (int) $k['c'] . '</td><td class="num">' . e($k['p']) . '</td></tr>';
        }
        $h .= '</tbody></table></section>';
    }
    render('Báo cáo ' . $site['domain'], $h . $foot, ['public' => true]);
}


/* ---------- Link ra ngoài (v0.18.0) ---------- */

/** Một dòng tóm tắt link ra ngoài ở trang Audit kỹ thuật. */
function el_summary_line(int $id): string
{
    $c = el_counts($id);
    if (!$c) {
        return '';
    }
    $n = fn(string $k): int => $c[$k][0] ?? 0;
    return '<p class="verify el-line">' . icon('link') . ' <b>Link ra ngoài:</b> ' . lc_n(array_sum(array_column($c, 0))) . ' URL'
        . ($n('wait') ? ', đang kiểm tra ' . lc_n($n('wait')) : '')
        . ($n('dead') ? ', <b class="hot">' . lc_n($c['dead'][1]) . ' tên miền đã chết</b>' : '')
        . ($n('broken') ? ', ' . lc_n($n('broken')) . ' link hỏng' : '')
        . '. <a href="' . e(url('/sites/' . $id . '/outlinks')) . '">Xem danh sách</a></p>';
}

/** v0.26.0: một dòng cho biết công cụ đã nhận ra bao nhiêu trang phân trang và không báo những gì ở đó. */
function paged_line(int $id): string
{
    $n = (int) val('SELECT COUNT(*) FROM urls WHERE site_id = ? AND paged >= 2 AND crawled_at IS NOT NULL', [$id]);
    if ($n === 0) {
        return '';
    }
    $ex = (string) val('SELECT url FROM urls WHERE site_id = ? AND paged >= 2 AND crawled_at IS NOT NULL ORDER BY paged, id LIMIT 1', [$id]);
    return '<p class="verify el-line">' . icon('link') . ' <b>Phân trang:</b> ' . lc_n($n) . ' trang thuộc chuỗi phân trang (ví dụ ' . e(short((string) (parse_url($ex, PHP_URL_PATH) ?: '/') . (parse_url($ex, PHP_URL_QUERY) ? '?' . parse_url($ex, PHP_URL_QUERY) : ''), 50)) . '). ' . PAGED_SKIPS
        . ' <a href="' . e(url('/sites/' . $id . '/urls', ['f' => 'paged'])) . '">Xem danh sách</a></p>';
}

/** Danh sách link ra ngoài của website, lọc theo kết quả; gửi tên miền chết sang Check tên miền hết hạn. */
function page_outlinks(int $id): void
{
    $site = own_site($id);
    $c    = el_counts($id);
    $f    = (string) ($_GET['f'] ?? '');
    $f    = $f === 'all' ? '' : (isset(EL_STATUS[$f]) || $f === 'wait' ? $f : (($c['dead'][0] ?? 0) ? 'dead' : (($c['broken'][0] ?? 0) ? 'broken' : '')));
    $per  = 200;
    $page = max(1, (int) ($_GET['p'] ?? 1));
    $w    = 'site_id = ?' . ($f === 'wait' ? ' AND status IS NULL' : ($f !== '' ? ' AND status = ?' : ''));
    $args = $f !== '' && $f !== 'wait' ? [$id, $f] : [$id];
    $n    = (int) val("SELECT COUNT(*) FROM ext_links WHERE $w", $args);
    $list = rows("SELECT * FROM ext_links WHERE $w ORDER BY pages DESC, domain, id LIMIT $per OFFSET " . (($page - 1) * $per), $args);

    $h = '<p class="crumb"><a href="' . e(url('/sites/' . $id . '/issues')) . '">Audit</a> / Link ra ngoài</p>';
    if (!$c) {
        $h .= '<section class="panel empty"><h2>Chưa có dữ liệu link ra ngoài</h2><p class="muted">Danh sách có sau lần quét tiếp theo của website (từ phiên bản 0.18.0).</p></section>';
        site_frame($site, '/issues', $h);
        return;
    }
    $dead = el_dead_domains($id);
    $h   .= '<section class="panel"><div class="panelhead"><h2>Link ra ngoài</h2><span class="hint">Kiểm tra trong lần quét gần nhất; mỗi URL hỏi một lần, tối đa ' . lc_n((int) cfg('ext_check_max', 500)) . ' URL mỗi lần quét</span></div><div class="seg-control el-tabs">';
    $tabs = ['' => ['Tất cả', array_sum(array_column($c, 0))]] + array_map(fn($k) => [EL_STATUS[$k][0], $c[$k][0] ?? 0], array_combine(array_keys(EL_STATUS), array_keys(EL_STATUS)));
    if (isset($c['wait'])) {
        $tabs['wait'] = ['Đang chờ kiểm tra', $c['wait'][0]];
    }
    foreach ($tabs as $k => [$label, $cnt]) {
        if ($k !== '' && !$cnt) {
            continue;
        }
        $h .= '<a href="' . e(url('/sites/' . $id . '/outlinks', $k === '' ? ['f' => 'all'] : ['f' => $k])) . '"' . ($f === $k || ($k === '' && $f === '') ? ' class="on"' : '') . '>' . e($label) . ' <span>' . lc_n($cnt) . '</span></a>';
    }
    $h .= '</div>' . ($f !== '' && isset(EL_STATUS[$f]) ? '<p class="hint">' . e(EL_STATUS[$f][1]) . '</p>' : '');
    if ($dead) {
        $h .= '<form method="post" action="' . e(url('/sites/' . $id . '/outlinks/domains')) . '" class="el-send">' . csrf_field()
            . '<p><b>' . lc_n(count($dead)) . ' tên miền đã chết</b> mà website đang trỏ link tới: ' . e(implode(', ', array_slice($dead, 0, 8))) . (count($dead) > 8 ? '…' : '') . '</p>'
            . '<button class="btn">Kiểm tra ở Check tên miền hết hạn</button> <span class="hint">Tạo một lô với các tên miền này để xem tên nào đăng ký được, hết hạn ngày nào.</span></form>';
    }
    $h .= '</section>';
    if (!$list) {
        $h .= '<section class="panel empty"><p class="muted">Không có link nào trong mục này.</p></section>';
        site_frame($site, '/issues', $h);
        return;
    }
    $ids  = array_map(fn($l) => (int) $l['id'], $list);
    $refs = [];
    foreach (rows('SELECT r.ext_id, r.anchor, r.rel, u.id url_id, u.url FROM ext_refs r JOIN urls u ON u.id = r.from_id WHERE r.site_id = ? AND r.ext_id IN (' . implode(',', $ids) . ') ORDER BY u.id', [$id]) as $r) {
        $refs[(int) $r['ext_id']][] = $r;
    }
    $h .= '<section class="panel flush"><table class="gi-table" data-sort-table><thead><tr><th data-sort="text">Link ra ngoài</th><th data-sort="text">Kết quả</th><th class="num" data-sort="num">Số trang trỏ tới</th><th data-sort="text">Trang có link (chữ link, rel)</th></tr></thead><tbody>';
    foreach ($list as $l) {
        $st   = $l['status'] ?? 'wait';
        $lab  = $st === 'wait' ? 'Chờ kiểm tra' : EL_STATUS[$st][0];
        $code = $l['code'] ? ' · HTTP ' . (int) $l['code'] : '';
        $from = '';
        foreach (array_slice($refs[(int) $l['id']] ?? [], 0, 3) as $r) {
            $from .= '<div><a href="' . e(url('/sites/' . $id . '/url/' . $r['url_id'])) . '">' . e(url_label($r['url'], 50)) . '</a> <span class="muted">“' . e(short((string) $r['anchor'], 50) ?: '—') . '”' . ($r['rel'] !== '' ? ' · ' . e($r['rel']) : '') . '</span></div>';
        }
        if (count($refs[(int) $l['id']] ?? []) > 3) {
            $from .= '<div class="muted">và ' . (count($refs[(int) $l['id']]) - 3) . ' trang khác</div>';
        }
        $h .= '<tr><td class="urlcell"><a href="' . e($l['url']) . '" target="_blank" rel="noopener noreferrer nofollow">' . e(url_label($l['url'], 70)) . ' ↗</a><span>' . e($l['domain']) . ($l['final_url'] !== '' ? ' → ' . e(url_label($l['final_url'], 50)) : '') . '</span></td>'
            . '<td data-v="' . e($lab) . '"><span class="el-st el-' . e($st) . '">' . e($lab) . '</span><span class="muted">' . e($code) . '</span></td><td class="num" data-v="' . (int) $l['pages'] . '">' . lc_n((int) $l['pages']) . '</td><td class="el-from">' . $from . '</td></tr>';
    }
    $h .= '</tbody></table></section>';
    if ($n > $per) {
        $h .= '<nav class="pager">';
        for ($i = 1; $i <= (int) ceil($n / $per); $i++) {
            $h .= '<a href="' . e(url('/sites/' . $id . '/outlinks', array_filter(['f' => $f ?: 'all', 'p' => $i > 1 ? $i : null]))) . '"' . ($i === $page ? ' class="on"' : '') . '>' . $i . '</a>';
        }
        $h .= '</nav>';
    }
    site_frame($site, '/issues', $h);
}

/** Gửi các tên miền đã chết sang một lô Check tên miền hết hạn. */
function do_outlinks_domains(int $id): never
{
    $site = own_site($id);
    $user = require_login();
    $dead = el_dead_domains($id);
    [$parsed] = dc_parse(implode("\n", $dead));
    if (!$parsed) {
        flash('Không có tên miền đã chết nào để kiểm tra.', 'err');
        redirect('/sites/' . $id . '/outlinks');
    }
    db()->beginTransaction();
    q('INSERT INTO dc_batches (user_id, name, note, created_at, source, target) VALUES (?,?,?,?,?,?)', [$user['id'], 'Link ra ngoài chết của ' . $site['domain'] . ' ' . lc_dt(now(), 'd/m/Y'), 'Tên miền website ' . $site['domain'] . ' đang trỏ link tới nhưng không còn máy chủ tên (Website & audit).', now(), 'paste', $site['domain']]);
    $bid = (int) db()->lastInsertId();
    $n   = dc_add($bid, array_slice($parsed, 0, DC_MAX_DOMAINS));
    db()->commit();
    flash('Đã tạo lô Check tên miền với ' . lc_n($n) . ' tên miền. Đang check…');
    redirect('/domains/' . $bid);
}
