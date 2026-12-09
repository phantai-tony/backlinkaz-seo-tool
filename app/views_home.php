<?php
/** Trang chung của khung ứng dụng: Tổng quan, Tất cả công cụ, Tìm kiếm, Báo cáo gửi khách. Danh mục công cụ ở app/catalog.php. */
declare(strict_types=1);

/** Chữ thường, bỏ dấu tiếng Việt: để "tuong phung" khớp "Tưởng Phùng". Không cần extension intl (aaPanel thường không bật). */
function fold(string $s): string
{
    static $map = ['à' => 'a', 'á' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a', 'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a', 'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a', 'è' => 'e', 'é' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e', 'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e', 'ì' => 'i', 'í' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i', 'ò' => 'o', 'ó' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o', 'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o', 'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o', 'ù' => 'u', 'ú' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u', 'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u', 'ỳ' => 'y', 'ý' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y', 'đ' => 'd'];
    $s = mb_strtolower($s);
    if (class_exists('Normalizer')) {
        $s = (string) Normalizer::normalize($s, Normalizer::FORM_C); // chữ gõ kiểu "Unicode tổ hợp" về dạng dựng sẵn
    }
    return strtr($s, $map);
}

/** Dòng của một lô check trong các danh sách ngắn (Tổng quan, Tìm kiếm). */
function lc_brief_row(array $b): string
{
    $n     = rows('SELECT verdict, COUNT(*) n FROM lc_links WHERE batch_id = ? GROUP BY verdict', [$b['id']]);
    $cnt   = array_column($n, 'n', 'verdict') + array_fill_keys(array_keys(LC_VERDICTS), 0);
    $tot   = array_sum($cnt);
    $queue = (int) val('SELECT COUNT(*) FROM lc_links WHERE batch_id = ? AND next_check_at IS NOT NULL AND next_check_at <= ?', [$b['id'], now()]);
    $alive = $cnt['indexed'] + $cnt['not_indexed'] + $cnt['redirect'] + $cnt['noindex'];
    $meta  = ($b['kind'] === 'link' ? 'Check link' : 'Check index') . ' · ' . lc_n($tot) . ' link' . ($alive && $b['kind'] !== 'link' ? ' · ' . round(100 * $cnt['indexed'] / $alive) . '% đã index' : '');
    $state = $queue ? lc_badge('Đang check ' . lc_n($tot - $queue) . '/' . lc_n($tot), 'warning') : ($cnt['dead'] + $cnt['error'] ? lc_badge(lc_n($cnt['dead'] + $cnt['error']) . ' link lỗi', 'serious') : lc_badge('Xong', 'good'));
    return '<a class="listrow" href="' . e(lc_url((int) $b['id'])) . '"><span><b>' . e($b['name']) . '</b><small>' . e($meta) . ((string) $b['client'] !== '' ? ' · ' . e($b['client']) : '') . '</small></span>' . $state . '</a>';
}

/* ---------- Tổng quan ---------- */

function page_overview(): void
{
    $user  = require_login();
    $lc    = lc_allowed($user);
    $sites = rows('SELECT * FROM sites WHERE user_id = ? ORDER BY domain', [$user['id']]);
    $stats = [];
    foreach ($sites as $s) {
        $stats[(int) $s['id']] = site_stats((int) $s['id']);
    }
    $scores = array_filter(array_map(fn($st) => $st['score'], $stats), fn($v) => $v !== null);

    $quick = [['sites', 'audit', 'Audit một website', 'Nhập tên miền, công cụ đọc sitemap, mở từng trang như Google và chỉ ra lỗi cần sửa.', 'Thêm website', url('/sites', ['add' => 1]) . '#add']];
    if ($lc) {
        $quick[] = ['indexcheck', 'index', 'Check index backlink', 'Dán danh sách link Entity, textlink, báo PR; biết link nào đã lên Google, link nào chết.', 'Tạo lô check', url('/index-check') . '#new'];
    }
    $quick[] = ['keywords', 'kw', 'Kế hoạch từ khóa', 'Nhập file Keyword Planner, tìm từ khóa chưa có trang nào trên website phủ tới.', 'Nhập từ khóa', url('/sites', ['go' => 'keywords'])];
    if (!$lc) {
        $quick[] = ['gsc', 'audit', 'Nối Search Console', 'Xem trạng thái index thật của từng URL và từ khóa website đang hiển thị.', 'Kết nối', url('/google')];
    }

    $h = cron_note() . '<section class="quick" aria-label="Bắt đầu nhanh">';
    foreach ($quick as [$key, $group, $title, $text, $cta, $href]) {
        $h .= '<a class="quickcard" href="' . e($href) . '">' . Catalog::chip($key, $group) . '<b>' . e($title) . '</b><span>' . e($text) . '</span><em>' . e($cta) . ' →</em></a>';
    }
    $h .= '</section>';

    $k = [['Website đang theo dõi', lc_n(count($sites)), count(array_filter($sites, fn($s) => $s['gsc_property'] !== '')) . ' website đã nối Search Console'],
        ['Điểm audit trung bình', $scores ? (string) round(array_sum($scores) / count($scores)) : '–', 'trên 100']];
    if ($lc) {
        $month = (int) val('SELECT COUNT(*) FROM lc_checks c JOIN lc_links l ON l.id = c.link_id JOIN lc_batches b ON b.id = l.batch_id WHERE b.user_id = ? AND c.checked_at >= ?', [$user['id'], gmdate('Y-m-01 00:00:00', time() + 7 * 3600)]);
        $not   = (int) val("SELECT COUNT(*) FROM lc_links l JOIN lc_batches b ON b.id = l.batch_id WHERE b.user_id = ? AND b.kind = 'index' AND l.verdict = 'not_indexed'", [$user['id']]);
        $nb    = (int) val('SELECT COUNT(*) FROM lc_batches WHERE user_id = ?', [$user['id']]);
        $k[]   = ['Lượt check link tháng này', lc_n($month), 'trong ' . lc_n($nb) . ' lô'];
        $k[]   = ['Backlink chưa index', lc_n($not), 'trong các lô Check index'];
    } else {
        $high = array_sum(array_map(fn($st) => array_sum(array_map(fn($i) => (int) $i['severity'] === 3 ? (int) $i['c'] : 0, $st['issues'])), $stats));
        $k[]  = ['URL đã quét', lc_n(array_sum(array_column($stats, 'crawled'))), 'trên mọi website'];
        $k[]  = ['Lỗi mức cao', lc_n($high), 'cần xử lý trước'];
    }
    $h .= '<div class="kpis kpis-big">';
    foreach ($k as [$label, $v, $sub]) {
        $h .= '<div><span>' . e($label) . '</span><b>' . e($v) . '</b><small>' . e($sub) . '</small></div>';
    }
    $h .= '</div><div class="cols2">';

    $h .= '<section class="panel flush grow3"><div class="panelhead pad"><h2>Website của bạn</h2><a href="' . e(url('/sites', ['add' => 1])) . '#add">+ Thêm website</a></div>';
    if (!$sites) {
        $h .= '<p class="emptyline">Chưa có website nào. <a href="' . e(url('/sites', ['add' => 1])) . '#add">Thêm website đầu tiên</a>.</p>';
    }
    foreach (array_slice($sites, 0, 6) as $s) {
        $st  = $stats[(int) $s['id']];
        $h  .= '<a class="siteline" href="' . e(url('/sites/' . $s['id'])) . '"><span class="sl-name"><b>' . e($s['domain']) . '</b><small>' . e($s['label'] !== '' ? $s['label'] : 'Quét ' . fmt_date($s['last_crawl_at'])) . '</small></span>'
            . '<span class="sl-cov">' . coverage_bar($st, null, false) . '<small>' . ($st['busy'] ? 'Đang quét ' . $st['crawled'] . '/' . lc_n($st['total']) . ' URL' : $st['indexable'] . '/' . $st['total'] . ' URL index được') . '</small></span>'
            . '<span class="sl-score"><b>' . ($st['score'] === null ? '–' : $st['score']) . '</b><small>điểm audit</small></span></a>';
    }
    if (count($sites) > 6) {
        $h .= '<p class="emptyline"><a href="' . e(url('/sites')) . '">Xem cả ' . count($sites) . ' website</a></p>';
    }
    $h .= '</section>';

    if ($lc) {
        $batches = rows('SELECT * FROM lc_batches WHERE user_id = ? ORDER BY id DESC LIMIT 5', [$user['id']]);
        $h      .= '<section class="panel flush grow2"><div class="panelhead pad"><h2>Lô check gần đây</h2><a href="' . e(url('/index-check')) . '">Xem tất cả</a></div>';
        $h      .= $batches ? implode('', array_map('lc_brief_row', $batches)) : '<p class="emptyline">Chưa có lô nào. <a href="' . e(url('/index-check')) . '#new">Tạo lô check index</a>.</p>';
        $h      .= '</section>';
    }
    $h .= '</div>';

    $soon = array_filter(Catalog::visible($user), fn($t) => $t['status'] === 'soon');
    if ($soon) {
        $h .= '<section class="panel soonstrip"><div><h2>Sắp ra mắt</h2><p class="hint">Các công cụ đang làm, sẽ nằm sẵn trong menu khi xong.</p></div><div class="soonlist">';
        foreach ($soon as $key => $t) {
            $h .= '<a href="' . e(url('/tools') . '#tool-' . $key) . '"><span class="dot" style="background:' . Catalog::COLORS[$t['group']][0] . '"></span>' . e(t($t['name'])) . '</a>';
        }
        $h .= '</div></section>';
    }
    render('Tổng quan', $h, ['nav' => 'home', 'sub' => '<p class="sub">Mọi công cụ SEO cho website và backlink của bạn, ở một chỗ.</p>', 'actions' => '<a class="btn quiet" href="' . e(url('/tools')) . '">Tất cả công cụ</a>']);
}

/* ---------- Tất cả công cụ ---------- */

/** Người đã bấm "Báo tôi khi có" cho một công cụ (lưu ở bảng meta). */
function tool_waitlist(string $key): array
{
    return json_decode((string) val('SELECT v FROM meta WHERE k = ?', ['notify:' . $key]), true) ?: [];
}

function page_tools(): void
{
    $user  = require_login();
    $tools = Catalog::visible($user);
    $f     = in_array($_GET['f'] ?? '', ['live', 'soon'], true) ? (string) $_GET['f'] : '';
    $nLive = count(array_filter($tools, fn($t) => $t['status'] !== 'soon'));
    $h     = '<div class="toolbar"><nav class="seg-control" aria-label="Lọc công cụ">';
    foreach (['' => ['Tất cả', count($tools)], 'live' => ['Đang dùng được', $nLive], 'soon' => ['Sắp ra mắt', count($tools) - $nLive]] as $k => [$label, $n]) {
        $h .= '<a href="' . e(url('/tools', $k ? ['f' => $k] : [])) . '"' . ($f === $k ? ' class="on" aria-current="page"' : '') . '>' . $label . ' <span>' . $n . '</span></a>';
    }
    $h .= '</nav></div>';
    foreach (Catalog::groups() as $g => $group) {
        $items = array_filter($tools, fn($t) => $t['group'] === $g && ($f === '' || ($f === 'soon') === ($t['status'] === 'soon')));
        if (!$items) {
            continue;
        }
        $h .= '<section class="toolgroup"><div class="grouphead"><h2>' . e(t($group['name'])) . '</h2><span>' . e(t($group['desc'])) . '</span></div><div class="toolgrid">';
        foreach ($items as $key => $t) {
            $soon      = $t['status'] === 'soon';
            [$sl, $sk] = Catalog::label($t['status']);
            $wait      = $soon ? tool_waitlist($key) : [];
            $h        .= '<article class="toolcard' . ($soon ? ' soon' : '') . '" id="tool-' . e($key) . '"><div class="tc-top">' . Catalog::chip($key, $g) . lc_badge($sl, $sk) . '</div><h3>' . e(t($t['name'])) . '</h3><p>' . e(t($t['desc'])) . '</p>';
            if (!$soon) {
                $h .= '<a class="btn" href="' . e(url($t['path'])) . '">Mở công cụ</a>';
            } elseif (in_array((int) $user['id'], $wait, true)) {
                $h .= '<p class="hint tc-note">' . svg_icon('help', 14) . ' Đã ghi nhận, bạn sẽ được báo khi công cụ ra mắt.</p>';
            } else {
                $h .= '<form method="post" action="' . e(url('/tools/notify')) . '">' . csrf_field() . '<input type="hidden" name="tool" value="' . e($key) . '"><button class="btn quiet">Báo tôi khi có</button></form>';
            }
            if ($soon && $user['is_admin'] && $wait) {
                $h .= '<p class="hint tc-note">' . count($wait) . ' tài khoản đang chờ công cụ này.</p>';
            }
            $h .= '</article>';
        }
        $h .= '</div></section>';
    }
    render('Tất cả công cụ', $h, ['nav' => 'tools', 'sub' => '<p class="sub">' . count($tools) . ' công cụ trong ' . count(Catalog::groups()) . ' nhóm. Công cụ mới tự xuất hiện ở đây và trong menu.</p>']);
}

function do_tool_notify(): never
{
    $user = require_login();
    $key  = (string) ($_POST['tool'] ?? '');
    $t    = Catalog::tools()[$key] ?? null;
    if (!$t || $t['status'] !== 'soon') {
        redirect('/tools');
    }
    $list = tool_waitlist($key);
    if (!in_array((int) $user['id'], $list, true)) {
        $list[] = (int) $user['id'];
        q('DELETE FROM meta WHERE k = ?', ['notify:' . $key]);
        q('INSERT INTO meta (k, v) VALUES (?, ?)', ['notify:' . $key, json_encode($list)]);
    }
    flash('Đã ghi nhận. Bạn sẽ được báo khi “' . t($t['name']) . '” ra mắt.');
    header('Location: ' . url('/tools') . '#tool-' . rawurlencode($key), true, 302);
    exit;
}

/* ---------- Tìm kiếm ---------- */

function page_search(): void
{
    $user = require_login();
    $q    = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
    $fq   = fold($q);
    $h    = '';
    if ($q === '') {
        $h = '<section class="panel empty"><h2>Gõ tên công cụ, tên miền hoặc tên lô check</h2><p>Ví dụ: “check index”, “brokerdossier”, “tháng 12”. Không cần gõ dấu.</p></section>';
        render('Tìm kiếm', $h, ['nav' => 'search']);
        return;
    }
    $hit   = fn(string ...$parts): bool => str_contains(fold(implode(' ', $parts)), $fq);
    $tools = array_filter(Catalog::visible($user), fn($t) => $hit(t($t['name']), t($t['desc']), t(Catalog::groups()[$t['group']]['name'])));
    $sites = array_filter(rows('SELECT * FROM sites WHERE user_id = ? ORDER BY domain', [$user['id']]), fn($s) => $hit($s['domain'], $s['label']));
    $batch = lc_allowed($user) ? array_slice(array_filter(rows('SELECT * FROM lc_batches WHERE user_id = ? ORDER BY id DESC LIMIT 2000', [$user['id']]), fn($b) => $hit($b['name'], $b['client'], (string) $b['target_domain'])), 0, 30) : [];
    if ($tools) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Công cụ</h2></div>';
        foreach ($tools as $key => $t) {
            [$sl, $sk] = Catalog::label($t['status']);
            $h        .= '<a class="listrow" href="' . e($t['status'] === 'soon' ? url('/tools') . '#tool-' . $key : url($t['path'])) . '"><span class="lr-icon">' . Catalog::chip($key, $t['group'], 32) . '<span><b>' . e(t($t['name'])) . '</b><small>' . e(t($t['desc'])) . '</small></span></span>' . lc_badge($sl, $sk) . '</a>';
        }
        $h .= '</section>';
    }
    if ($sites) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Website</h2></div>';
        foreach ($sites as $s) {
            $h .= '<a class="listrow" href="' . e(url('/sites/' . $s['id'])) . '"><span><b>' . e($s['domain']) . '</b><small>' . e($s['label'] !== '' ? $s['label'] : 'Quét ' . fmt_date($s['last_crawl_at'])) . '</small></span></a>';
        }
        $h .= '</section>';
    }
    if ($batch) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Lô check</h2></div>' . implode('', array_map('lc_brief_row', $batch)) . '</section>';
    }
    if (!$h) {
        $h = '<section class="panel empty"><h2>Không tìm thấy “' . e($q) . '”</h2><p>Thử từ khác, hoặc xem <a href="' . e(url('/tools')) . '">tất cả công cụ</a>.</p></section>';
    }
    render('Kết quả cho “' . $q . '”', $h, ['nav' => 'search', 'sub' => '<p class="sub">' . (count($tools) + count($sites) + count($batch)) . ' kết quả</p>']);
}

/* ---------- Báo cáo gửi khách ---------- */

function page_reports(): void
{
    $user  = require_login();
    $sites = rows('SELECT id, domain, label, report_token, last_crawl_at FROM sites WHERE user_id = ? ORDER BY domain', [$user['id']]);
    $h     = '<p class="hint lc-intro">Link chỉ xem, không cần đăng nhập. Khách in ra PDF hoặc tải Excel ngay trên trang báo cáo. Muốn thu hồi một link thì tạo link mới ở trang của website hoặc tắt link ở trang của lô.</p>';
    $h    .= '<section class="panel flush"><div class="panelhead pad"><h2>Báo cáo audit website</h2></div>';
    if (!$sites) {
        $h .= '<p class="emptyline">Chưa có website nào.</p>';
    }
    foreach ($sites as $s) {
        $link = url('/r/' . $s['report_token']);
        $h   .= '<div class="listrow"><span><b>' . e($s['domain']) . '</b><small>' . e($s['label'] !== '' ? $s['label'] . ' · ' : '') . 'dữ liệu quét ' . fmt_date($s['last_crawl_at']) . '</small></span><span class="rowacts"><input readonly id="rp' . (int) $s['id'] . '" value="' . e($link) . '" aria-label="Link báo cáo ' . e($s['domain']) . '"><button type="button" class="btn quiet" data-copy="rp' . (int) $s['id'] . '">Chép</button><a href="' . e($link) . '" target="_blank" rel="noopener">Mở</a></span></div>';
    }
    $h .= '</section>';
    if (lc_allowed($user)) {
        $bs = rows('SELECT id, name, kind, client, share_token FROM lc_batches WHERE user_id = ? AND share_token IS NOT NULL ORDER BY id DESC', [$user['id']]);
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Báo cáo lô check index / check link</h2></div>';
        if (!$bs) {
            $h .= '<p class="emptyline">Chưa lô nào bật link báo cáo. Mở một lô và bấm “Tạo link báo cáo”.</p>';
        }
        foreach ($bs as $b) {
            $link = url('/lr/' . $b['share_token']);
            $h   .= '<div class="listrow"><span><b><a href="' . e(lc_url((int) $b['id'])) . '">' . e($b['name']) . '</a></b><small>' . ($b['kind'] === 'link' ? 'Check link' : 'Check index') . ((string) $b['client'] !== '' ? ' · ' . e($b['client']) : '') . '</small></span><span class="rowacts"><input readonly id="rb' . (int) $b['id'] . '" value="' . e($link) . '" aria-label="Link báo cáo ' . e($b['name']) . '"><button type="button" class="btn quiet" data-copy="rb' . (int) $b['id'] . '">Chép</button><a href="' . e($link) . '" target="_blank" rel="noopener">Mở</a></span></div>';
        }
        $h .= '</section>';
    }
    render('Báo cáo gửi khách', $h, ['nav' => 'reports', 'tool' => 'reports', 'crumbs' => [['Báo cáo', null]]]);
}
