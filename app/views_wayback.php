<?php
/** Khôi phục website từ Wayback: chọn bản lưu, theo dõi tiến độ, tải gói HTML tĩnh và file nhập WordPress. Phần xử lý ở app/WaybackRestore.php. */
declare(strict_types=1);

function wr_render(string $title, string $body, array $crumbs = []): void
{
    render($title, $body, ['nav' => 'waybackrestore', 'tool' => 'waybackrestore', 'crumbs' => array_merge([['Tên miền', '/tools']], $crumbs),
        'sub' => '<p class="sub">Tải lại website cũ của một tên miền từ Wayback Machine tại thời điểm bạn chọn, để dựng lại trên tên miền đã mua: gói HTML tĩnh giữ nguyên giao diện và đường dẫn cũ, kèm file nhập WordPress.</p>']);
}

function wr_job(int $id): array
{
    $user = require_login();
    $job  = row('SELECT * FROM wr_jobs WHERE id = ? AND user_id = ?', [$id, $user['id']]);
    if (!$job) {
        http_response_code(404);
        wr_render('Không tìm thấy', '<section class="panel empty"><h2>Không tìm thấy việc khôi phục này</h2><p><a href="' . e(url('/wayback-restore')) . '">Về danh sách</a></p></section>');
        exit;
    }
    return $job;
}

function wr_status_badge(array $j): string
{
    return match ($j['status']) {
        'queued'   => lc_badge('Đang chờ', 'muted'),
        'running'  => lc_badge('Đang tải', 'warning'),
        'building' => lc_badge('Đang đóng gói', 'warning'),
        'done'     => lc_badge('Xong', 'good'),
        default    => lc_badge($j['status'], 'muted'),
    };
}

/** Trang chính: nhập tên miền -> danh sách bản lưu trang chủ -> chọn và tạo việc; dưới là các việc đã tạo. */
function page_wr(): void
{
    $user   = require_login();
    $raw    = trim((string) ($_GET['domain'] ?? ''));
    $d      = $raw !== '' ? dc_norm($raw) : null;
    $h      = cron_note();
    $h     .= '<section class="panel"><h2>1. Tên miền cần khôi phục</h2><form method="get" action="' . e(url('/wayback-restore')) . '" class="lc-grid wr-find">'
        . '<label>Tên miền<input name="domain" value="' . e($d[0] ?? $raw) . '" placeholder="vd. tenmien-cu.com" required spellcheck="false" autocomplete="off"></label>'
        . '<p class="lc-actions"><button class="btn">Xem các bản lưu</button></p></form></section>';
    if ($raw !== '' && !$d) {
        $h .= '<p class="flash err">“' . e($raw) . '” không phải tên miền.</p>';
    } elseif ($d) {
        $snaps = wr_snapshots($d[0]);
        if ($snaps === null) {
            $h .= '<p class="flash warn">archive.org đang giới hạn số lượt hỏi, thử lại sau ' . ceil(max(60, dh_wb_paused()) / 60) . ' phút.</p>';
        } elseif (!$snaps) {
            $h .= '<p class="flash warn">Wayback Machine không có bản lưu trang chủ nào của ' . e($d[0]) . '.</p>';
        } else {
            $years = [];
            foreach ($snaps as $s) {
                $years[substr($s['ts'], 0, 4)][] = $s;
            }
            krsort($years);
            $h .= '<section class="panel"><h2>2. Chọn bản lưu (' . lc_n(count($snaps)) . ' tháng có bản lưu)</h2>'
                . '<p class="hint">Mỗi tháng một bản lưu trang chủ. Chọn thời điểm website còn hoạt động tốt, trước khi tên miền hết hạn hoặc bị dùng làm trang rác; bấm “xem” để mở bản lưu trên archive.org. Các trang khác lấy bản lưu mới nhất không sau thời điểm này.</p>'
                . '<form method="post" action="' . e(url('/wayback-restore')) . '">' . csrf_field() . '<input type="hidden" name="domain" value="' . e($d[0]) . '"><div class="wr-years">';
            $first = true;
            foreach ($years as $y => $list) {
                $h .= '<div class="wr-year"><b>' . e((string) $y) . '</b><div class="wr-snaps">';
                foreach ($list as $s) {
                    $h .= '<label class="wr-snap"><input type="radio" name="ts" value="' . e($s['ts']) . '"' . ($first ? ' checked' : '') . ' required> <span>' . e(wr_ts_text($s['ts'])) . '</span>'
                        . ' <a href="' . e('https://web.archive.org/web/' . $s['ts'] . '/' . $s['url']) . '" target="_blank" rel="noopener noreferrer">xem</a></label>';
                    $first = false;
                }
                $h .= '</div></div>';
            }
            $h .= '</div><h2 class="wr-h3">3. Lấy những gì</h2><div class="lc-grid"><label>Số trang tối đa<input type="number" name="max_pages" min="10" max="' . WR_MAX_PAGES . '" step="10" value="' . WR_DEFAULT_PAGES . '"></label></div>'
                . '<p class="dc-opts"><label class="chk"><input type="checkbox" name="images" value="1" checked> <b>Ảnh</b> <span class="muted">ảnh trong bài và giao diện</span></label>'
                . '<label class="chk"><input type="checkbox" name="assets" value="1" checked> <b>CSS, JS, font</b> <span class="muted">để giữ đúng giao diện cũ</span></label>'
                . '<label class="chk"><input type="checkbox" name="spam" value="1" checked> <b>Bỏ trang rác / spam</b> <span class="muted">trang có từ 2 dấu hiệu cờ bạc, thuốc, người lớn… trở lên</span></label></p>'
                . '<p class="hint">archive.org chỉ cho hỏi chậm (khoảng 14 lượt / phút) nên 1.000 trang kèm ảnh, CSS, JS mất khoảng 2–4 giờ; tool chạy nền, đóng trang không sao.</p>'
                . '<p class="lc-actions"><button class="btn">Bắt đầu khôi phục</button></p></form></section>';
        }
    }
    $jobs = rows('SELECT * FROM wr_jobs WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$user['id']]);
    if ($jobs) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Các lần khôi phục</h2></div><table class="lc-table lc-list"><thead><tr><th>Ngày tạo</th><th>Tên miền</th><th>Bản lưu</th><th class="num">Trang</th><th class="num">File tĩnh</th><th class="num">Dung lượng</th><th>Tình trạng</th></tr></thead><tbody>';
        foreach ($jobs as $j) {
            $h .= '<tr><td class="nowrap">' . e(lc_dt($j['created_at'])) . '</td><td><a href="' . e(url('/wayback-restore/' . (int) $j['id'])) . '"><b>' . e($j['domain']) . '</b></a></td><td>' . e(wr_ts_text((string) $j['ts'])) . '</td>'
                . '<td class="num">' . lc_n((int) $j['pages_done']) . '/' . lc_n((int) $j['pages_total']) . '</td><td class="num">' . lc_n((int) $j['assets_done']) . '</td><td class="num">' . e(cc_size_text((int) $j['bytes'])) . '</td><td>' . wr_status_badge($j) . '</td></tr>';
        }
        $h .= '</tbody></table></section>';
    }
    wr_render('Khôi phục web từ Wayback', $h);
}

function do_wr_create(): never
{
    $user = require_login();
    $d    = dc_norm((string) ($_POST['domain'] ?? ''));
    $ts   = (string) ($_POST['ts'] ?? '');
    if (!$d || !preg_match('/^\d{14}$/', $ts)) {
        flash('Chọn tên miền và một bản lưu.', 'err');
        redirect('/wayback-restore');
    }
    if ((int) val("SELECT COUNT(*) FROM wr_jobs WHERE user_id = ? AND status IN ('queued','running')", [$user['id']]) >= 3) {
        flash('Đang có 3 việc khôi phục chạy. Đợi xong bớt rồi tạo thêm.', 'err');
        redirect('/wayback-restore', ['domain' => $d[0]]);
    }
    $max = max(10, min(WR_MAX_PAGES, (int) ($_POST['max_pages'] ?? WR_DEFAULT_PAGES)));
    $id  = wr_create((int) $user['id'], $d[0], $ts, $max, ['images' => !empty($_POST['images']), 'assets' => !empty($_POST['assets']), 'spam' => !empty($_POST['spam'])]);
    flash('Đã tạo việc khôi phục ' . $d[0] . ' theo bản lưu ' . wr_ts_text($ts) . '. Tool chạy nền, tải lại trang để xem tiến độ.');
    redirect('/wayback-restore/' . $id);
}

function page_wr_job(int $id): void
{
    $j    = wr_job($id);
    $busy = in_array($j['status'], ['queued', 'running', 'building'], true);
    $h    = cron_note();
    $h   .= '<section class="panel"><h2>' . e($j['domain']) . ' · bản lưu ' . e(wr_ts_text((string) $j['ts'], true)) . ' ' . wr_status_badge($j) . '</h2>';
    // Tiến độ tính cả trang lẫn file tĩnh (ảnh, CSS, JS): một trang có thể kéo theo hàng chục file
    $all  = (int) $j['pages_total'] + (int) $j['assets_total'];
    $left = (int) val('SELECT COUNT(*) FROM wr_items WHERE job_id = ? AND state = 0', [$id]);
    $pct  = $all ? min(99.5, 100 * ($all - $left) / $all) : 2;
    $h   .= '<div class="dc-kpis wr-kpis">'
        . '<div class="kpi"><span>Trang đã tải</span><b>' . lc_n((int) $j['pages_done']) . '</b><small>/ ' . lc_n((int) $j['pages_total']) . ' trang</small></div>'
        . '<div class="kpi"><span>File tĩnh</span><b>' . lc_n((int) $j['assets_done']) . '</b><small>/ ' . lc_n((int) $j['assets_total']) . ' ảnh, CSS, JS</small></div>'
        . '<div class="kpi"><span>Trang rác đã bỏ</span><b>' . lc_n((int) $j['pages_spam']) . '</b><small>' . ((int) $j['opt_spam'] ? 'theo dấu hiệu spam' : 'không lọc') . '</small></div>'
        . '<div class="kpi"><span>Không tải được</span><b>' . lc_n((int) $j['failed']) . '</b><small>Wayback không có / lỗi</small></div>'
        . '<div class="kpi"><span>Dung lượng</span><b>' . e(cc_size_text((int) $j['bytes'])) . '</b><small>đã tải</small></div></div>';
    if ($busy) {
        $h .= '<div class="bar"><span style="width:' . number_format($pct, 1, '.', '') . '%"></span></div>'
            . '<p class="hint">' . ($j['status'] === 'queued' ? 'Đang lấy danh sách trang từ Wayback…' : ($j['status'] === 'building' ? 'Đang đóng gói…' : ($left ? 'Còn ' . lc_n($left) . ' mục chưa tải (trang trước, rồi tới ảnh, CSS, JS), khoảng ' . lc_n(max(1, (int) ceil($left * 4.5 / 60))) . ' phút nữa' : 'Sắp xong, đang chờ đóng gói') . '.')) . ' Khi xong, trạng thái chuyển sang “Xong” và hiện nút tải gói. Tải lại trang để xem tiến độ.</p>';
    }
    if ($j['note']) {
        $h .= '<p class="hint">' . e((string) $j['note']) . '</p>';
    }
    $h .= '<p class="lc-actions">';
    if ($j['status'] === 'done') {
        $h .= (is_file(wr_dir($id, 'site.zip')) ? '<a class="btn" href="' . e(url('/wayback-restore/' . $id . '/download', ['f' => 'zip'])) . '">Tải gói HTML tĩnh (.zip, ' . e(cc_size_text((int) filesize(wr_dir($id, 'site.zip')))) . ')</a>' : '')
            . (is_file(wr_dir($id, 'wordpress.xml')) ? '<a class="btn quiet" href="' . e(url('/wayback-restore/' . $id . '/download', ['f' => 'xml'])) . '">Tải file nhập WordPress (.xml)</a>' : '')
            . '<a class="btn quiet" href="' . e(url('/wayback-restore/' . $id . '/download', ['f' => 'nginx'])) . '">nginx.conf</a>';
    }
    $h .= '</p><form method="post" action="' . e(url('/wayback-restore/' . $id)) . '" class="lc-actions">' . csrf_field()
        . ($busy && $j['status'] !== 'building' ? '<button class="btn quiet" name="act" value="stop" data-confirm="Dừng tải và đóng gói các trang đã có?">Dừng và đóng gói</button>' : '')
        . ($j['status'] === 'done' ? '<button class="btn quiet" name="act" value="rebuild">Đóng gói lại</button>' : '')
        . '<button class="btn quiet lc-danger" name="act" value="delete" data-confirm="Xóa việc khôi phục này và mọi file đã tải?">Xóa</button></form></section>';
    if ($j['status'] === 'done') {
        $h .= '<section class="panel"><h2>Cách dựng lại</h2><ol class="rd-how">'
            . '<li><b>Giữ nguyên giao diện cũ (HTML tĩnh):</b> tạo site cho tên miền trong aaPanel, giải nén thư mục <code>site/</code> trong gói .zip vào thư mục website, dán nội dung <code>nginx.conf</code> vào cấu hình site (Website → Conf). Đường dẫn trang giữ như cũ để giữ backlink.</li>'
            . '<li><b>Dựng bằng WordPress:</b> cài WordPress mới, vào Công cụ → Nhập → WordPress, chọn file .xml (bỏ chọn tải tệp đính kèm). Ảnh trong bài trỏ về đường dẫn cũ trên tên miền: chép thư mục ảnh từ gói .zip (vd. <code>site/wp-content/uploads/</code>) lên đúng chỗ.</li>'
            . '<li>Nội dung là của chủ website cũ: nên kiểm tra, viết lại hoặc bổ sung trước khi dùng lâu dài.</li></ol></section>';
    }
    $items = rows("SELECT * FROM wr_items WHERE job_id = ? AND kind = 'p' ORDER BY CASE WHEN state = 0 THEN 1 ELSE 0 END, id LIMIT 300", [$id]);
    if ($items) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Trang (300 trang đầu)</h2></div><table class="lc-table rd-table" data-sort-table><thead><tr><th data-sort="text">Đường dẫn</th><th data-sort="text">Tiêu đề cũ</th><th data-sort="text">Bản lưu</th><th data-sort="text">Tình trạng</th></tr></thead><tbody>';
        foreach ($items as $it) {
            $st = ['0' => ['Chờ', 'muted'], '1' => ['Đã tải', 'good'], '2' => ['Không có', 'muted'], '3' => ['Trang rác, bỏ', 'critical']][(string) $it['state']];
            $p  = (string) (parse_url($it['url'], PHP_URL_PATH) ?: '/') . (($q = parse_url($it['url'], PHP_URL_QUERY)) ? '?' . $q : '');
            $h .= '<tr><td data-v="' . e($p) . '"><a href="' . e('https://web.archive.org/web/' . $it['ts'] . '/' . $it['url']) . '" target="_blank" rel="noopener noreferrer">' . e(short($p, 90)) . '</a></td>'
                . '<td data-v="' . e((string) $it['title']) . '">' . e(short((string) $it['title'], 80)) . '</td><td data-v="' . e($it['ts']) . '">' . e(wr_ts_text((string) $it['ts'])) . '</td><td data-v="' . $it['state'] . '">' . lc_badge($st[0], $st[1]) . '</td></tr>';
        }
        $h .= '</tbody></table></section>';
    }
    wr_render('Khôi phục ' . $j['domain'], $h, [['Khôi phục web từ Wayback', '/wayback-restore']]);
}

function do_wr_job(int $id): never
{
    $j   = wr_job($id);
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'delete') {
        wr_delete($id);
        flash('Đã xóa việc khôi phục ' . $j['domain'] . ' và các file đã tải.');
        redirect('/wayback-restore');
    }
    if ($act === 'stop') {
        session_release();
        wr_stop($id);
        flash('Đã dừng và đóng gói các trang đã tải.');
    } elseif ($act === 'rebuild' && $j['status'] === 'done') {
        session_release();
        wr_build_outputs($id);
        flash('Đã đóng gói lại.');
    }
    redirect('/wayback-restore/' . $id);
}

function do_wr_download(int $id): never
{
    $j    = wr_job($id);
    $f    = (string) ($_GET['f'] ?? '');
    $map  = ['zip' => ['site.zip', 'application/zip', 'zip'], 'xml' => ['wordpress.xml', 'application/xml', 'xml'], 'nginx' => ['nginx.conf', 'text/plain; charset=utf-8', 'conf']];
    $file = isset($map[$f]) ? wr_dir($id, $map[$f][0]) : '';
    if ($file === '' || !is_file($file)) {
        flash('Chưa có file này. Đợi việc khôi phục xong.', 'err');
        redirect('/wayback-restore/' . $id);
    }
    session_release();
    $name = preg_replace('/[^a-z0-9.-]/', '-', $j['domain']) . '-wayback-' . substr((string) $j['ts'], 0, 8) . '.' . $map[$f][2];
    header('Content-Type: ' . $map[$f][1]);
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($file));
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}
