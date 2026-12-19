<?php
declare(strict_types=1);

/*
 * Google ADS → Theo dõi tài khoản (v0.40.0): danh sách tài khoản đang theo dõi, trang một tài khoản (biểu đồ tổng mẫu,
 * mẫu mới, mẫu ngừng, quốc gia), nút Theo dõi ở kết quả Quét dự án. Mỗi người chỉ thấy tài khoản mình theo dõi;
 * quản trị viên thấy hết.
 */

function aw_render(string $title, string $body, array $crumbs = [], string $sub = '', string $actions = ''): void
{
    render($title, $body, ['nav' => 'adswatch', 'tool' => 'adswatch', 'crumbs' => array_merge([['Google ADS', '/tools']], $crumbs), 'actions' => $actions,
        'sub' => $sub !== '' ? $sub : '<p class="sub">Quét lại hằng ngày (từ 1 giờ sáng) mọi mẫu của tài khoản quảng cáo trên Google Ads Transparency Center: tổng số mẫu theo thời gian, mẫu mới, mẫu ngừng chạy, số mẫu ở từng nước.</p>']);
}

/** Tài khoản theo dõi mà người dùng được xem (chủ hoặc quản trị viên). */
function aw_get(int $id, array $user): array
{
    $w = row('SELECT w.*, u.email FROM ads_watch w LEFT JOIN users u ON u.id = w.user_id WHERE w.id = ?', [$id]);
    if (!$w || ((int) $w['user_id'] !== (int) $user['id'] && empty($user['is_admin']))) {
        http_response_code(404);
        exit('Không tìm thấy tài khoản theo dõi này.');
    }
    return $w;
}

/** "+12" / "−3" / "0" so với lần trước. */
function aw_delta(?int $now, ?int $before): string
{
    if ($now === null || $before === null) {
        return '';
    }
    $d = $now - $before;
    return '<small class="aw-delta ' . ($d > 0 ? 'up' : ($d < 0 ? 'dn' : '')) . '">' . ($d > 0 ? '+' : ($d < 0 ? '−' : '±')) . lc_n(abs($d)) . '</small>';
}

function aw_scan_badge(?array $s): string
{
    if (!$s) {
        return lc_badge('Chưa quét', 'muted');
    }
    return (int) $s['list_end'] && (int) $s['geo_end'] ? lc_badge('Đủ', 'good') : lc_badge('Chưa đủ', 'warning');
}

/** Lần quét theo dõi đang chờ / đang chạy / vừa xong (24 giờ). */
function aw_jobs(array $user, ?int $watchId = null): string
{
    $admin = !empty($user['is_admin']);
    $where = ($admin ? '' : ' AND j.user_id = ' . (int) $user['id']) . ($watchId ? ' AND j.watch_id = ' . (int) $watchId : '');
    $jobs  = rows("SELECT j.*, w.name, w.adv_id FROM ads_jobs j LEFT JOIN ads_watch w ON w.id = j.watch_id WHERE j.kind = 'watch' AND (j.status IN ('queued','running') OR j.finished_at > ?)" . $where . ' ORDER BY j.id DESC LIMIT 30', [gmdate('Y-m-d H:i:s', time() - 86400)]);
    if (!$jobs) {
        return '';
    }
    $live  = (bool) array_filter($jobs, fn($j) => in_array($j['status'], ADS_JOB_ACTIVE, true));
    $badge = ['queued' => ['Đang chờ', 'muted'], 'running' => ['Đang quét', 'info'], 'done' => ['Xong', 'good'], 'stopped' => ['Đã dừng', 'muted'], 'blocked' => ['Google giới hạn', 'serious'], 'error' => ['Lỗi', 'critical']];
    $h     = '<section class="panel flush" id="quet"' . ($live ? ' data-autoreload="15"' : '') . '><div class="panelhead pad"><h2>Lần quét gần đây</h2></div><div class="ads-tablewrap"><table class="lc-table ads-jobs"><thead><tr><th>Tạo lúc</th><th>Tài khoản</th><th>Tình trạng</th><th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
    foreach ($jobs as $j) {
        [$lab, $kind] = $badge[$j['status']] ?? [$j['status'], 'muted'];
        $h .= '<tr><td class="nowrap">' . e(lc_dt($j['created_at'], 'd/m H:i')) . '</td><td>' . e($j['name'] !== null && $j['name'] !== '' ? $j['name'] : $j['domains']) . (($j['runner'] ?? 'server') === 'pc' ? ' ' . lc_badge('Máy ở nhà', 'info') : '') . '</td>'
            . '<td>' . lc_badge($lab, $kind) . '<small class="cellnote ads-jobline">' . e(ads_job_line($j)) . '</small></td><td class="nowrap"><div class="ads-rowacts">'
            . ($j['watch_id'] && $j['adv_id'] ? '<a href="' . e(url('/ads/watch/' . $j['watch_id'])) . '">Xem</a>' : '')
            . (in_array($j['status'], ADS_JOB_ACTIVE, true) && !(int) $j['stop_req'] ? '<form method="post" action="' . e(url('/ads/jobs/' . $j['id'] . '/stop')) . '" class="inline">' . csrf_field() . '<input type="hidden" name="back" value="/ads/watch"><button class="textbtn danger">Dừng</button></form>' : '')
            . '</div></td></tr>';
    }
    return $h . '</tbody></table></div></section>';
}

function page_ads_watch(): void
{
    $user  = require_login();
    $admin = !empty($user['is_admin']);
    $ws    = rows('SELECT w.*, u.email FROM ads_watch w LEFT JOIN users u ON u.id = w.user_id WHERE w.active = 1' . ($admin ? '' : ' AND w.user_id = ' . (int) $user['id']) . ' ORDER BY w.name, w.id');
    $h     = '<section class="panel"><h2>Thêm tài khoản</h2><form method="post" action="' . e(url('/ads/watch')) . '" class="ads-jobform">' . csrf_field()
        . '<label>Mã tài khoản (AR…) hoặc link trang tài khoản trên Transparency Center, mỗi dòng một tài khoản<textarea name="advs" rows="3" required spellcheck="false" placeholder="AR05315522821986713601&#10;https://adstransparency.google.com/advertiser/AR01441183766595764225"></textarea></label>'
        . '<div class="ads-jobopts"><button class="btn">Theo dõi</button></div>'
        . '<p class="hint">Tài khoản mới được quét ngay, sau đó mỗi ngày một lần từ 1 giờ sáng. Mỗi lần quét liệt kê hết mẫu của tài khoản rồi xét ' . count(ads_geo_list()) . ' nước. Tài khoản có hàng chục nghìn mẫu có thể mất 30 phút trở lên. Cũng có thể bấm <b>Theo dõi</b> ở bảng tài khoản trong Quét dự án. Tối đa ' . ADS_WATCH_MAX . ' tài khoản mỗi người.</p></form>'
        . ads_agent_line() . '</section>';
    $h .= aw_jobs($user);
    $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Đang theo dõi (' . count($ws) . ')</h2></div>';
    if (!$ws) {
        $h .= '<p class="muted pad">Chưa theo dõi tài khoản nào.</p></section>';
    } else {
        // v0.47.0: chọn nhiều tài khoản để bỏ theo dõi cùng lúc (ô chọn gắn vào form riêng, không lồng form)
        $h .= '<form method="post" action="' . e(url('/ads/watch/delete')) . '" id="aw-bulk" class="ads-bulk pad" data-confirm="Bỏ theo dõi các tài khoản đã chọn và xóa mọi lần quét của chúng? Không hoàn tác được.">' . csrf_field()
            . '<button class="btn quiet lc-danger">Bỏ theo dõi các tài khoản đã chọn</button><span class="hint">Tick ở cột đầu bảng, hoặc ô ở tiêu đề để chọn tất cả.</span></form>';
        $h .= '<div class="ads-tablewrap"><table class="lc-table"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả"></th><th>Tài khoản</th><th class="num">Tổng mẫu</th><th class="num">Còn chạy (' . ADS_ACTIVE_DAYS . ' ngày)</th><th class="num">Mẫu mới</th><th class="num">Mẫu ngừng</th><th class="num">Số nước</th><th>Lần quét gần nhất</th>' . ($admin ? '<th>Người theo dõi</th>' : '') . '<th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
        foreach ($ws as $w) {
            $two  = rows('SELECT * FROM ads_watch_scans WHERE watch_id = ? ORDER BY id DESC LIMIT 2', [$w['id']]);
            $s    = $two[0] ?? null;
            $p    = $two[1] ?? null;
            $h   .= '<tr><td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $w['id'] . '" form="aw-bulk" aria-label="' . e('Chọn ' . ($w['name'] !== '' ? $w['name'] : $w['adv_id'])) . '"></td><td><a href="' . e(url('/ads/watch/' . $w['id'])) . '"><b>' . e($w['name'] !== '' ? $w['name'] : $w['adv_id']) . '</b></a><small class="cellnote">' . e($w['adv_id']) . ($w['country'] !== '' ? ' · ' . e(ads_country($w['country'])) : '') . '</small></td>'
                . '<td class="num">' . ($s ? lc_n((int) $s['total']) . aw_delta((int) $s['total'], $p ? (int) $p['total'] : null) : '') . '</td>'
                . '<td class="num">' . ($s ? lc_n((int) $s['active7']) . aw_delta((int) $s['active7'], $p ? (int) $p['active7'] : null) : '') . '</td>'
                . '<td class="num">' . ($s && $p ? lc_n((int) $s['n_new']) : '<span class="muted">–</span>') . '</td>'
                . '<td class="num">' . ($s && $p ? lc_n((int) $s['n_stopped']) : '<span class="muted">–</span>') . '</td>'
                . '<td class="num">' . ($s ? lc_n((int) $s['n_countries']) : '') . '</td>'
                . '<td class="nowrap">' . ($s ? e(lc_dt($s['scanned_at'], 'd/m H:i')) . ' ' : '') . aw_scan_badge($s) . '</td>'
                . ($admin ? '<td>' . e((string) $w['email']) . '</td>' : '')
                . '<td class="nowrap"><div class="ads-rowacts"><a href="' . e(url('/ads/watch/' . $w['id'])) . '">Xem</a>'
                . '<form method="post" action="' . e(url('/ads/watch/' . $w['id'] . '/scan')) . '" class="inline">' . csrf_field() . '<button class="textbtn">Quét ngay</button></form>'
                . '<form method="post" action="' . e(url('/ads/watch/' . $w['id'] . '/delete')) . '" class="inline" data-confirm="' . e('Bỏ theo dõi ' . ($w['name'] !== '' ? $w['name'] : $w['adv_id']) . ' và xóa mọi lần quét của tài khoản này? Không hoàn tác được.') . '">' . csrf_field() . '<button class="textbtn danger">Bỏ theo dõi</button></form></div></td></tr>';
        }
        $h .= '</tbody></table></div></section>';
    }
    aw_render('Theo dõi tài khoản', $h);
}

/** Biểu đồ đường tổng mẫu và mẫu còn chạy qua các lần quét (SVG, không thư viện ngoài). */
function aw_chart(array $scans): string
{
    $scans = array_reverse(array_slice($scans, 0, 90)); // cũ → mới
    if (count($scans) < 2) {
        return '<p class="muted">Cần ít nhất 2 lần quét để vẽ biểu đồ.</p>';
    }
    $W = 720;
    $H = 220;
    $pl = 52;
    $pr = 12;
    $pt = 12;
    $pb = 28;
    $max = max(1, max(array_map(fn($s) => (int) $s['total'], $scans)));
    $n   = count($scans);
    $x   = fn(int $i): float => round($pl + ($W - $pl - $pr) * $i / max(1, $n - 1), 1);
    $y   = fn(int $v): float => round($pt + ($H - $pt - $pb) * (1 - $v / $max), 1);
    $line = function (string $k) use ($scans, $x, $y): string {
        $pts = [];
        foreach ($scans as $i => $s) {
            $pts[] = $x($i) . ',' . $y((int) $s[$k]);
        }
        return implode(' ', $pts);
    };
    $svg = '<svg class="aw-chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Tổng mẫu và mẫu còn chạy qua ' . $n . ' lần quét">'
        . '<line x1="' . $pl . '" y1="' . $y(0) . '" x2="' . ($W - $pr) . '" y2="' . $y(0) . '" class="ax"/><line x1="' . $pl . '" y1="' . $y($max) . '" x2="' . ($W - $pr) . '" y2="' . $y($max) . '" class="grid"/>'
        . '<text x="' . ($pl - 6) . '" y="' . ($y($max) + 4) . '" text-anchor="end">' . lc_n($max) . '</text><text x="' . ($pl - 6) . '" y="' . ($y(0) + 4) . '" text-anchor="end">0</text>'
        . '<text x="' . $pl . '" y="' . ($H - 8) . '">' . e(lc_dt($scans[0]['scanned_at'], 'd/m')) . '</text><text x="' . ($W - $pr) . '" y="' . ($H - 8) . '" text-anchor="end">' . e(lc_dt($scans[$n - 1]['scanned_at'], 'd/m')) . '</text>'
        . '<polyline class="l1" points="' . $line('total') . '"/><polyline class="l2" points="' . $line('active7') . '"/></svg>';
    return '<p class="ads-legend"><span><i class="sw aw1"></i>Tổng mẫu</span><span><i class="sw aw2"></i>Còn chạy (' . ADS_ACTIVE_DAYS . ' ngày)</span></p>' . $svg;
}

function page_ads_watch_one(int $id): void
{
    $user  = require_login();
    $w     = aw_get($id, $user);
    $scans = rows('SELECT * FROM ads_watch_scans WHERE watch_id = ? ORDER BY id DESC LIMIT 400', [$id]);
    $s     = $scans[0] ?? null;
    $p     = $scans[1] ?? null;
    $link  = ADS_ATC . '/advertiser/' . $w['adv_id'] . '?region=anywhere';
    $h     = '';
    if (!$w['active']) {
        $h .= '<div class="flash warn">Đã bỏ theo dõi tài khoản này.</div>';
    }
    $h .= aw_jobs($user, $id);
    if (!$s) {
        $h .= '<section class="panel"><p class="muted">Chưa có lần quét nào. Lần quét đầu đang chờ trong hàng đợi.</p></section>';
    } else {
        $h .= '<div class="kpis"><div><b>' . lc_n((int) $s['total']) . '</b><span>mẫu quảng cáo ' . aw_delta((int) $s['total'], $p ? (int) $p['total'] : null) . '</span></div>'
            . '<div><b>' . lc_n((int) $s['active7']) . '</b><span>còn chạy ' . ADS_ACTIVE_DAYS . ' ngày ' . aw_delta((int) $s['active7'], $p ? (int) $p['active7'] : null) . '</span></div>'
            . '<div><b>' . ($p ? lc_n((int) $s['n_new']) : '–') . '</b><span>mẫu mới so với lần trước</span></div>'
            . '<div><b>' . ($p ? lc_n((int) $s['n_stopped']) : '–') . '</b><span>mẫu ngừng chạy</span></div>'
            . '<div><b>' . lc_n((int) $s['n_countries']) . '</b><span>quốc gia có quảng cáo</span></div></div>';
        if (!(int) $s['list_end'] || !(int) $s['geo_end']) {
            $h .= '<div class="flash warn">Lần quét gần nhất chưa đủ (' . (!(int) $s['list_end'] ? 'danh sách mẫu chưa chắc đủ' : 'chưa xét hết các nước') . '), nên số liệu có thể thiếu. Google giới hạn giữa chừng thì lần quét sau sẽ bù.</div>';
        }
        $h .= '<section class="panel"><h2>Tổng mẫu theo thời gian</h2>' . aw_chart($scans) . '</section>';
        // mẫu mới, mẫu ngừng của lần quét gần nhất
        $crLink = fn(string $cr): string => ADS_ATC . '/advertiser/' . $w['adv_id'] . '/creative/' . $cr . '?region=anywhere';
        $fmtN   = [1 => 'Văn bản', 2 => 'Hình ảnh', 3 => 'Video'];
        $crTable = function (string $title, string $anchor, array $rows, int $total, string $empty) use ($crLink, $fmtN): string {
            $h = '<section class="panel flush" id="' . $anchor . '"><div class="panelhead pad"><h2>' . e($title) . ' (' . lc_n($total) . ')</h2></div>';
            if (!$rows) {
                return $h . '<p class="muted pad">' . e($empty) . '</p></section>';
            }
            $h .= '<div class="ads-tablewrap"><table class="lc-table"><thead><tr><th>Mã mẫu</th><th>Định dạng</th><th>Bắt đầu</th><th>Hiển thị gần nhất</th><th class="num">Số ngày hiển thị</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $h .= '<tr><td><a href="' . e($crLink($r['cr'])) . '" target="_blank" rel="noopener">' . e($r['cr']) . '</a></td><td>' . e($fmtN[(int) $r['fmt']] ?? '') . '</td>'
                    . '<td class="nowrap">' . ((int) $r['first_ts'] ? gmdate('Y-m-d', (int) $r['first_ts']) : '') . '</td><td class="nowrap">' . ((int) $r['last_ts'] ? gmdate('Y-m-d', (int) $r['last_ts']) : '') . '</td><td class="num">' . lc_n((int) $r['days']) . '</td></tr>';
            }
            return $h . '</tbody></table></div>' . ($total > count($rows) ? '<p class="hint pad">Hiện ' . lc_n(count($rows)) . ' mẫu gần nhất.</p>' : '') . '</section>';
        };
        if ($p) {
            $nNew  = (int) $s['n_new'];
            $nStop = (int) $s['n_stopped'];
            $h    .= $crTable('Mẫu mới so với lần quét trước', 'mau-moi', rows('SELECT * FROM ads_watch_cr WHERE watch_id = ? AND first_scan_id = ? ORDER BY first_ts DESC, cr LIMIT 300', [$id, $s['id']]), $nNew, 'Không có mẫu mới.');
            $h    .= $crTable('Mẫu ngừng chạy (không hiển thị trong ' . ADS_ACTIVE_DAYS . ' ngày, lần trước còn chạy)', 'mau-ngung', rows('SELECT * FROM ads_watch_cr WHERE watch_id = ? AND stopped_scan_id = ? ORDER BY last_ts DESC, cr LIMIT 300', [$id, $s['id']]), $nStop, 'Không có mẫu nào ngừng chạy.');
            if ((int) $s['n_gone']) {
                $h .= '<p class="hint">' . lc_n((int) $s['n_gone']) . ' mẫu có ở lần quét trước nhưng lần này không còn trên Transparency Center (Google gỡ hoặc tài khoản xóa).</p>';
            }
        }
        // quốc gia: lần này so với lần trước
        $geo  = rows('SELECT * FROM ads_watch_geo WHERE scan_id = ? ORDER BY n DESC, country', [$s['id']]);
        $prev = $p ? array_column(rows('SELECT country, n FROM ads_watch_geo WHERE scan_id = ?', [$p['id']]), 'n', 'country') : [];
        $h   .= '<section class="panel flush" id="quoc-gia"><div class="panelhead pad"><h2>Quốc gia chạy (' . lc_n(count(array_filter($geo, fn($g) => (int) $g['n'] > 0))) . ')</h2></div>'
            . '<p class="hint ads-pad">Số mẫu thật hiển thị ở từng nước (tool liệt kê trang tài khoản với bộ lọc vùng tới trang cuối). Một mẫu chạy ở nhiều nước được đếm ở mỗi nước.</p>';
        if ($geo) {
            $h .= '<div class="ads-tablewrap"><table class="lc-table"><thead><tr><th>Quốc gia</th><th class="num">Số mẫu</th><th class="num">So với lần trước</th><th>Google báo</th><th>Đã liệt kê đủ</th><th><span class="sr-only">Xem</span></th></tr></thead><tbody>';
            foreach ($geo as $g) {
                $b  = $g['bound_lo'] !== '' && $g['bound_hi'] !== '' && $g['bound_lo'] !== $g['bound_hi'] ? $g['bound_lo'] . '–' . $g['bound_hi'] : $g['bound_lo'];
                $h .= '<tr><td>' . e(ads_country($g['country'])) . '</td><td class="num">' . lc_n((int) $g['n']) . '</td><td class="num">' . ($p ? aw_delta((int) $g['n'], (int) ($prev[$g['country']] ?? 0)) : '') . '</td>'
                    . '<td class="nowrap">' . e($b) . '</td><td>' . ((int) $g['list_end'] ? 'Có' : lc_badge('Chưa', 'warning')) . '</td>'
                    . '<td><a href="' . e(ADS_ATC . '/advertiser/' . $w['adv_id'] . '?region=' . $g['country']) . '" target="_blank" rel="noopener">Xem</a></td></tr>';
            }
            foreach (array_diff_key($prev, array_column($geo, 'n', 'country')) as $c => $n) { // nước lần trước có, lần này không
                $h .= '<tr><td>' . e(ads_country((string) $c)) . '</td><td class="num">0</td><td class="num">' . aw_delta(0, (int) $n) . '</td><td></td><td></td><td></td></tr>';
            }
            $h .= '</tbody></table></div>';
        } else {
            $h .= '<p class="muted pad">Chưa có số liệu quốc gia.</p>';
        }
        $h .= '</section>';
        // lịch sử
        $h .= '<details class="panel flush ads-crs"><summary class="pad">Các lần quét (' . count($scans) . ')</summary><div class="ads-tablewrap"><table class="lc-table"><thead><tr><th>Lúc</th><th class="num">Tổng mẫu</th><th class="num">Còn chạy</th><th class="num">Mẫu mới</th><th class="num">Ngừng</th><th class="num">Biến mất</th><th class="num">Số nước</th><th>Văn bản / Hình ảnh / Video</th><th>Đủ chưa</th><th>Quét bằng</th></tr></thead><tbody>';
        foreach ($scans as $i => $r) {
            $first = !isset($scans[$i + 1]);
            $h .= '<tr><td class="nowrap">' . e(lc_dt($r['scanned_at'], 'd/m/Y H:i')) . '</td><td class="num">' . lc_n((int) $r['total']) . '</td><td class="num">' . lc_n((int) $r['active7']) . '</td>'
                . '<td class="num">' . ($first ? '–' : lc_n((int) $r['n_new'])) . '</td><td class="num">' . ($first ? '–' : lc_n((int) $r['n_stopped'])) . '</td><td class="num">' . ($first ? '–' : lc_n((int) $r['n_gone'])) . '</td>'
                . '<td class="num">' . lc_n((int) $r['n_countries']) . '</td><td class="nowrap">' . lc_n((int) $r['fmt_text']) . ' / ' . lc_n((int) $r['fmt_image']) . ' / ' . lc_n((int) $r['fmt_video']) . '</td>'
                . '<td>' . aw_scan_badge($r) . '</td><td>' . e($r['who']) . '</td></tr>';
        }
        $h .= '</tbody></table></div></details>';
    }
    $acts = ($w['active'] ? '<form method="post" action="' . e(url('/ads/watch/' . $id . '/scan')) . '" class="inline">' . csrf_field() . '<button class="btn">Quét ngay</button></form>' : '')
        . '<form method="post" action="' . e(url('/ads/watch/' . $id . '/delete')) . '" class="inline" data-confirm="Bỏ theo dõi ' . e($w['name'] !== '' ? $w['name'] : $w['adv_id']) . ' và xóa mọi lần quét của tài khoản này?">' . csrf_field() . '<button class="btn danger">Bỏ theo dõi</button></form>';
    aw_render($w['name'] !== '' ? $w['name'] : $w['adv_id'], $h, [['Theo dõi tài khoản', '/ads/watch']],
        '<p class="sub"><a href="' . e($link) . '" target="_blank" rel="noopener">' . e($w['adv_id']) . '</a>' . ($w['legal'] !== '' ? ' · ' . e($w['legal']) : '') . ($w['country'] !== '' ? ' · ' . e(ads_country($w['country'])) : '') . (!empty($user['is_admin']) && (int) $w['user_id'] !== (int) $user['id'] ? ' · người theo dõi ' . e((string) $w['email']) : '') . '</p>', $acts);
}

function do_ads_watch_add(): void
{
    $user = require_login();
    $in   = preg_split('/[\r\n,;]+/', (string) ($_POST['advs'] ?? $_POST['adv'] ?? '')) ?: [];
    $name = trim((string) ($_POST['name'] ?? ''));
    $adv  = ads_watch_parse_adv((string) ($_POST['adv'] ?? ''));
    [$add, $had, $bad] = ads_watch_add((int) $user['id'], $in, $adv !== '' && $name !== '' ? [$adv => $name] : []);
    flash(($add ? 'Đã theo dõi ' . $add . ' tài khoản, lần quét đầu đã vào hàng đợi.' : 'Không thêm tài khoản nào.') . ($had ? ' ' . $had . ' tài khoản đã có trong danh sách.' : '') . ($bad ? ' ' . $bad . ' dòng không có mã tài khoản AR… hợp lệ hoặc đã đủ ' . ADS_WATCH_MAX . ' tài khoản.' : ''), $add ? 'ok' : 'warn');
    $back = (string) ($_POST['back'] ?? '');
    redirect(str_starts_with($back, '/ads') ? $back : '/ads/watch');
}

function do_ads_watch_scan(int $id): void
{
    $user = require_login();
    aw_get($id, $user);
    flash(ads_watch_queue($id) ? 'Đã xếp một lần quét vào hàng đợi.' : 'Tài khoản này đã có lần quét đang chờ hoặc đang chạy.');
    redirect('/ads/watch/' . $id);
}

/** v0.47.0: bỏ theo dõi nhiều tài khoản đã chọn. */
function do_ads_watch_delete_many(): void
{
    $user = require_login();
    $ids  = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
    $n    = 0;
    foreach ($ids as $id) {
        $w = row('SELECT * FROM ads_watch WHERE id = ?', [$id]);
        if ($w && ((int) $w['user_id'] === (int) $user['id'] || !empty($user['is_admin']))) {
            ads_watch_delete($id);
            $n++;
        }
    }
    flash($n ? 'Đã bỏ theo dõi ' . $n . ' tài khoản và xóa các lần quét của chúng.' : 'Chưa chọn tài khoản nào.', $n ? 'ok' : 'err');
    redirect('/ads/watch');
}

function do_ads_watch_delete(int $id): void
{
    $user = require_login();
    aw_get($id, $user);
    ads_watch_delete($id);
    flash('Đã bỏ theo dõi và xóa các lần quét của tài khoản.');
    redirect('/ads/watch');
}

/** Nút Theo dõi / Đang theo dõi ở bảng tài khoản của Quét dự án. */
function aw_follow_btn(array $r, string $back, array $user): string
{
    static $mine = null;
    if ($mine === null) {
        $mine = array_column(rows('SELECT id, adv_id FROM ads_watch WHERE active = 1 AND user_id = ?', [(int) $user['id']]), 'id', 'adv_id');
    }
    if (isset($mine[$r['adv']])) {
        return '<a class="textbtn" href="' . e(url('/ads/watch/' . $mine[$r['adv']])) . '">Đang theo dõi</a>';
    }
    return '<form method="post" action="' . e(url('/ads/watch')) . '" class="inline">' . csrf_field() . '<input type="hidden" name="adv" value="' . e($r['adv']) . '"><input type="hidden" name="name" value="' . e($r['name']) . '"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<button class="textbtn" title="' . e('Theo dõi hằng ngày: ' . $r['name']) . '">Theo dõi</button></form>';
}
