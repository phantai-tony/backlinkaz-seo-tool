<?php
/** Dự án SEO giai đoạn 3 (v0.32.0 trở đi): đối thủ. Phần dữ liệu ở cuối app/Projects.php. */
declare(strict_types=1);

function page_pj_comps(int $id): void
{
    $p     = own_project($id);
    $site  = pj_site($p);
    $view  = (string) ($_GET['v'] ?? 'new');
    $view  = in_array($view, ['new', 'gap', 'gone'], true) ? $view : 'new';
    $comps = rows('SELECT * FROM pj_comps WHERE project_id = ? ORDER BY id', [$id]);
    pj_comp_month($p, false, false); // chép số liệu khi lô của tháng vừa xong (không tạo lô mới khi chỉ mở trang)
    $p     = own_project($id);

    $h = '<p class="hint lc-intro">Mỗi tuần tool đọc sitemap của từng đối thủ để biết họ đăng bài mới hay gỡ bài nào, mở các trang mới để lấy tiêu đề (miễn phí). Mỗi tháng tool lấy ref domain, backlink, điểm uy tín và traffic của website và các đối thủ từ SE Ranking (tốn credit, dùng lại kết quả trong 30 ngày).</p>';

    // Bảng chỉ số
    $doms  = pj_comp_domains($p);
    $snaps = [];
    foreach (rows('SELECT * FROM pj_comp_snaps WHERE project_id = ? ORDER BY month', [$id]) as $s) {
        $snaps[$s['domain']][$s['month']] = $s;
    }
    $months = [];
    foreach ($snaps as $byMonth) {
        foreach (array_keys($byMonth) as $m) {
            $months[$m] = true;
        }
    }
    $months = array_keys($months);
    sort($months);
    $cur  = end($months) ?: null;
    $prev = count($months) > 1 ? $months[count($months) - 2] : null;
    $batch = $p['comp_batch'] ? row('SELECT * FROM sr_batches WHERE id = ?', [$p['comp_batch']]) : null;
    $bleft = $batch ? (int) val('SELECT COUNT(*) FROM sr_items WHERE batch_id = ? AND todo <> 0 AND error IS NULL', [$batch['id']]) : 0;
    $h .= '<section class="panel flush"><div class="panelhead pad pj-wrap"><div><h2>Website và đối thủ</h2><p class="hint">' . ($cur ? 'Số liệu SE Ranking tháng ' . e(pj_d($cur . '-01', 'm/Y')) . ($prev ? ', so với tháng ' . e(pj_d($prev . '-01', 'm/Y')) : '') : 'Chưa có số liệu SE Ranking') . ($batch && $bleft ? ' · lô tháng này đang lấy ' . ($batch ? lc_n($bleft) . ' tên miền còn lại' : '') : '') . '</p></div>'
        . '<div class="actions">' . ($batch ? '<a class="btn quiet" href="' . e(url('/domain-metrics/' . $batch['id'])) . '">Xem lô SE Ranking</a> ' : '')
        . '<form method="post" action="' . e(pj_url($id, 'competitors')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="act" value="month"><button class="btn quiet" data-pj-confirm="Tạo lô SE Ranking cho website và ' . count($comps) . ' đối thủ? Kết quả đã lấy trong 30 ngày được dùng lại, không tốn credit lần nữa.">Lấy số liệu ngay</button></form></div></div>';
    if (!sr_enabled()) {
        $h .= '<p class="emptyline">Chưa có tài khoản SE Ranking. ' . (current_user()['is_admin'] ? '<a href="' . e(url('/settings/seranking')) . '">Thêm tài khoản</a>' : 'Quản trị viên thêm ở Cài đặt SE Ranking') . ' để có số liệu ref domain và traffic.</p>';
    }
    $h .= '<table class="pj-table"><thead><tr><th>Tên miền</th><th class="num">Ref domain</th><th class="num">Backlink</th><th class="num">Điểm uy tín</th><th class="num">Traffic / tháng</th><th class="num">Từ khóa</th><th class="num">Trang sitemap</th><th class="num">Bài mới 30 ngày</th><th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
    $byDom = array_column($comps, null, 'domain');
    $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
    foreach ($doms as $d) {
        $c    = $byDom[$d] ?? null;
        $s    = $cur ? ($snaps[$d][$cur] ?? null) : null;
        $sp   = $prev ? ($snaps[$d][$prev] ?? null) : null;
        $cell = function (string $k, string $fmt = 'n') use ($s, $sp): string {
            if (!$s || $s[$k] === null) {
                return '<td class="num"><span class="muted">–</span></td>';
            }
            return '<td class="num">' . lc_n((int) $s[$k]) . ($sp && $sp[$k] !== null ? '<small class="cellnote">' . pj_count_change((int) $s[$k], (int) $sp[$k]) . '</small>' : '') . '</td>';
        };
        $newN = $c ? (int) val('SELECT COUNT(*) FROM pj_comp_pages WHERE comp_id = ? AND baseline = 0 AND first_seen >= ?', [$c['id'], $since]) : null;
        $h   .= '<tr' . (!$c ? ' class="pj-self"' : '') . '><td><b>' . e($d) . '</b>' . (!$c ? ' ' . lc_badge('Website của dự án', 'info') : '') . ($c && $c['note'] !== '' ? '<small class="cellnote">' . e($c['note']) . '</small>' : '')
            . ($c && $c['sm_error'] ? '<small class="cellnote pj-late">' . e($c['sm_error']) . '</small>' : ($c && $c['sm_at'] ? '<small class="cellnote">Đọc sitemap ' . e(lc_dt($c['sm_at'], 'd/m')) . '</small>' : ($c ? '<small class="cellnote">Chờ đọc sitemap</small>' : ''))) . '</td>'
            . $cell('refdomains') . $cell('backlinks') . $cell('da') . $cell('traffic') . $cell('keywords')
            . '<td class="num">' . ($c ? lc_n((int) $c['sm_pages']) : '<span class="muted">–</span>') . '</td><td class="num">' . ($newN === null ? '<span class="muted">–</span>' : ($newN ? '<b>' . lc_n($newN) . '</b>' : '0')) . '</td>'
            . '<td class="pj-acts">' . ($c ? '<form method="post" action="' . e(pj_url($id, 'competitors')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="act" value="rescan"><input type="hidden" name="cid" value="' . (int) $c['id'] . '"><button class="textbtn" title="Đọc lại sitemap ngay">Đọc lại</button></form> '
                . '<form method="post" action="' . e(pj_url($id, 'competitors')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="act" value="delete"><input type="hidden" name="cid" value="' . (int) $c['id'] . '"><button class="textbtn danger" data-pj-confirm="Bỏ ' . e($d) . ' khỏi danh sách đối thủ? Các trang đã đọc của đối thủ này bị xóa; số liệu SE Ranking các tháng vẫn giữ.">Bỏ</button></form>' : '') . '</td></tr>';
    }
    $h .= '</tbody></table></section>';

    $h .= pj_rivals_panel($p);

    // Lịch sử theo tháng (traffic, ref domain)
    if (count($months) > 1) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Theo tháng</h2><span class="hint">Traffic / tháng · ref domain</span></div><table class="pj-table"><thead><tr><th>Tên miền</th>';
        $last6 = array_slice($months, -6);
        foreach ($last6 as $m) {
            $h .= '<th class="num">' . e(pj_d($m . '-01', 'm/Y')) . '</th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($doms as $d) {
            $h .= '<tr><td><b>' . e($d) . '</b></td>';
            foreach ($last6 as $m) {
                $s  = $snaps[$d][$m] ?? null;
                $h .= '<td class="num">' . ($s ? lc_n((int) $s['traffic']) . '<small class="cellnote">' . lc_n((int) $s['refdomains']) . ' RD</small>' : '<span class="muted">–</span>') . '</td>';
            }
            $h .= '</tr>';
        }
        $h .= '</tbody></table></section>';
    }

    // Bài mới / khoảng trống / bài bị gỡ
    if ($comps) {
        $ids  = implode(',', array_map(fn($c) => (int) $c['id'], $comps));
        $cnt  = [
            'new'  => (int) val("SELECT COUNT(*) FROM pj_comp_pages WHERE comp_id IN ($ids) AND baseline = 0 AND gone = 0 AND first_seen >= ?", [gmdate('Y-m-d H:i:s', time() - 90 * 86400)]),
            'gone' => (int) val("SELECT COUNT(*) FROM pj_comp_pages WHERE comp_id IN ($ids) AND gone = 1"),
        ];
        $seg = '';
        foreach (['new' => 'Bài mới của đối thủ (90 ngày) <span>' . lc_n($cnt['new']) . '</span>', 'gap' => 'Khoảng trống nội dung', 'gone' => 'Bài đối thủ đã gỡ <span>' . lc_n($cnt['gone']) . '</span>'] as $k => $label) {
            $seg .= '<a href="' . e(pj_url($id, 'competitors', ['v' => $k])) . '#list"' . ($k === $view ? ' class="on"' : '') . '>' . $label . '</a>';
        }
        $h .= '<div class="toolbar" id="list"><div class="seg-control">' . $seg . '</div></div>';
        $names = array_column($comps, 'domain', 'id');
        if ($view === 'gap') {
            $gap = pj_content_gap($p);
            $h  .= '<p class="hint lc-intro">Chủ đề các đối thủ đã viết mà website chưa có: so từ có nghĩa trong tiêu đề (hoặc đường dẫn khi chưa lấy được tiêu đề) với tiêu đề, đường dẫn các trang của ' . ($site ? e($site['domain']) : 'website') . ', danh sách content và từ khóa của dự án. Chủ đề nhiều đối thủ cùng viết đứng trước. Tích để đưa vào danh sách content ở trạng thái Ý tưởng.</p>';
            if ($gap) {
                $h .= '<form method="post" action="' . e(pj_url($id, 'competitors')) . '">' . csrf_field() . '<input type="hidden" name="act" value="pick"><div class="bulkbar"><button class="btn quiet">Đưa các chủ đề đã chọn vào Content</button></div>'
                    . '<section class="panel flush"><table class="pj-table"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả"></th><th>Chủ đề</th><th class="num">Số đối thủ</th><th>Trang của đối thủ</th></tr></thead><tbody>';
                foreach ($gap as $i => $g) {
                    $pages = '';
                    foreach ($g['pages'] as $pg) {
                        $pages .= '<small class="cellnote"><a href="' . e($pg['url']) . '" target="_blank" rel="noopener noreferrer">' . e($names[$pg['comp_id']] ?? '') . e(url_label((string) $pg['url'], 50)) . ' ↗</a></small>';
                    }
                    $val  = implode(',', array_map(fn($pg) => (int) $pg['id'], $g['pages']));
                    $h   .= '<tr><td class="tick"><input type="checkbox" name="pick[]" value="' . e($val) . '" aria-label="Chọn ' . e($g['topic']) . '"></td><td><b>' . e(short((string) $g['topic'], 120)) . '</b></td><td class="num">' . count($g['comps']) . '</td><td>' . $pages . '</td></tr>';
                }
                $h .= '</tbody></table></section></form>';
            } else {
                $h .= '<section class="panel"><p class="muted">Chưa thấy khoảng trống nào, hoặc tool chưa đọc xong sitemap của đối thủ (cron đọc dần mỗi phút).</p></section>';
            }
        } else {
            $rows = $view === 'gone'
                ? rows("SELECT * FROM pj_comp_pages WHERE comp_id IN ($ids) AND gone = 1 ORDER BY last_seen DESC LIMIT 300")
                : rows("SELECT * FROM pj_comp_pages WHERE comp_id IN ($ids) AND baseline = 0 AND gone = 0 AND first_seen >= ? ORDER BY first_seen DESC LIMIT 300", [gmdate('Y-m-d H:i:s', time() - 90 * 86400)]);
            $h .= '<section class="panel flush">';
            if ($rows) {
                $h .= '<table class="pj-table"><thead><tr><th>' . ($view === 'gone' ? 'Không còn trong sitemap từ' : 'Thấy lần đầu') . '</th><th>Đối thủ</th><th>Trang</th></tr></thead><tbody>';
                foreach ($rows as $r) {
                    $h .= '<tr><td class="nowrap">' . e(lc_dt($view === 'gone' ? $r['last_seen'] : $r['first_seen'], 'd/m/Y')) . '</td><td>' . e($names[$r['comp_id']] ?? '') . '</td><td class="urlcell"><a href="' . e($r['url']) . '" target="_blank" rel="noopener noreferrer">' . e($r['title'] ?: ucfirst((string) $r['topic']) ?: url_label((string) $r['url'], 70)) . ' ↗</a><span>' . e(url_label((string) $r['url'], 80)) . '</span></td></tr>';
                }
                $h .= '</tbody></table>';
            } else {
                $h .= '<p class="emptyline">' . ($view === 'gone' ? 'Chưa có bài nào bị gỡ.' : 'Chưa có bài mới. Lần đọc sitemap đầu tiên chỉ ghi nhận các trang đang có; từ lần đọc sau (mỗi tuần), trang mới xuất hiện ở đây.') . '</p>';
            }
            $h .= '</section>';
        }
    }

    $h .= '<details class="panel lc-add" id="new"' . ($comps ? '' : ' open') . '><summary><b>Thêm đối thủ</b></summary><form method="post" action="' . e(pj_url($id, 'competitors')) . '">' . csrf_field() . '<input type="hidden" name="act" value="add">'
        . '<label>Mỗi dòng một tên miền, có thể thêm <code>| ghi chú</code><textarea name="lines" rows="4" required spellcheck="false" placeholder="doithu1.com | đứng top từ khóa hút bể phốt vinh&#10;doithu2.vn"></textarea></label>'
        . '<p class="hint">Tối đa ' . PJ_MAX_COMPS . ' đối thủ mỗi dự án. Chưa biết đối thủ là ai: xem tab Từ khóa, mục Thứ hạng thật (ai đang ở top 10).</p><p class="lc-actions"><button class="btn">Thêm đối thủ</button></p></form></details>';
    pj_render('Đối thủ', $h, $p, 'comps');
}

function do_pj_comps(int $id): never
{
    $p   = own_project($id);
    $act = (string) ($_POST['act'] ?? '');
    $cid = (int) ($_POST['cid'] ?? 0);
    $c   = $cid ? row('SELECT * FROM pj_comps WHERE id = ? AND project_id = ?', [$cid, $id]) : null;
    $back = '/projects/' . $id . '/competitors';
    switch ($act) {
        case 'add':
            $site = pj_site($p);
            $have = array_flip(array_column(rows('SELECT domain FROM pj_comps WHERE project_id = ?', [$id]), 'domain'));
            $n    = 0;
            foreach (preg_split('/\R/u', (string) ($_POST['lines'] ?? '')) ?: [] as $line) {
                $parts = array_map('trim', explode('|', $line, 2));
                $d     = norm_domain($parts[0] ?? '');
                if ($d === '' || isset($have[$d]) || ($site && $d === $site['domain']) || count($have) >= PJ_MAX_COMPS) {
                    continue;
                }
                q('INSERT INTO pj_comps (project_id, domain, note, created_at) VALUES (?,?,?,?)', [$id, $d, short($parts[1] ?? '', 240), now()]);
                $have[$d] = 1;
                $n++;
            }
            flash($n ? 'Đã thêm ' . $n . ' đối thủ. Cron đọc sitemap của họ trong vài phút tới; số liệu SE Ranking có khi bấm "Lấy số liệu ngay" hoặc đầu tháng sau.' : 'Không thêm đối thủ nào (tên miền không hợp lệ, đã có, hoặc đủ ' . PJ_MAX_COMPS . ' đối thủ).', $n ? 'ok' : 'err');
            break;
        case 'delete':
            if ($c) {
                q('DELETE FROM pj_comp_pages WHERE comp_id = ?', [$cid]);
                q('DELETE FROM pj_comps WHERE id = ?', [$cid]);
                flash('Đã bỏ ' . $c['domain'] . '.');
            }
            break;
        case 'rescan':
            if ($c) {
                session_release();
                [$new, $err] = pj_comp_scan($c);
                flash($err === '' ? 'Đã đọc lại sitemap của ' . $c['domain'] . ($new ? ': ' . $new . ' trang mới.' : '.') : 'Không đọc được sitemap của ' . $c['domain'] . '.', $err === '' ? 'ok' : 'err');
            }
            break;
        case 'month':
            $err = pj_comp_month($p, true);
            flash($err === '' ? 'Đã tạo lô SE Ranking cho website và đối thủ. Cron lấy dần (khoảng 1 yêu cầu mỗi giây); xong thì số liệu hiện ở bảng.' : $err, $err === '' ? 'ok' : 'err');
            break;
        case 'pick':
            $n = 0;
            foreach ((array) ($_POST['pick'] ?? []) as $v) {
                $ids = array_values(array_filter(array_map('intval', explode(',', (string) $v))));
                if (!$ids) {
                    continue;
                }
                $pgs = rows('SELECT g.* FROM pj_comp_pages g JOIN pj_comps c ON c.id = g.comp_id WHERE c.project_id = ? AND g.id IN (' . implode(',', $ids) . ')', [$id]);
                if (!$pgs) {
                    continue;
                }
                $first = $pgs[0];
                $title = (string) ($first['title'] ?: ucfirst((string) $first['topic']));
                q('INSERT INTO pj_content (project_id, title, keyword, url, status, owner, due_on, published_on, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$id, short($title, 240), '', '', 'idea', '', null, null, short('Đối thủ đã viết: ' . implode(' ; ', array_column($pgs, 'url')), 1900), now(), now()]);
                q('UPDATE pj_comp_pages SET picked = 1 WHERE id IN (' . implode(',', array_map(fn($x) => (int) $x['id'], $pgs)) . ')');
                $n++;
            }
            flash($n ? 'Đã đưa ' . $n . ' chủ đề vào tab Content (trạng thái Ý tưởng, ghi chú có link bài của đối thủ).' : 'Chưa chọn chủ đề nào.', $n ? 'ok' : 'err');
            $back .= '?v=gap';
            break;
    }
    pj_redirect($back);
}

/* ---------- Cảnh báo Telegram (v0.33.0) ---------- */

function page_tg_settings(): void
{
    $user = require_login();
    if (!$user['is_admin']) {
        render('Cài đặt Telegram', '<section class="panel empty"><h2>Chỉ quản trị viên xem được trang này</h2></section>', ['nav' => 'settings']);
        return;
    }
    $on    = tg_enabled();
    $chats = $on && isset($_GET['find']) ? tg_recent_chats() : null;
    $h     = cron_note();
    if (setting('tg_error') !== '') {
        $h .= '<div class="flash err" role="status">Lần gửi gần nhất có lỗi: ' . e(setting('tg_error')) . '</div>';
    }
    $h .= '<section class="panel"><h2>Bot Telegram</h2><ol class="howto"><li>Trong Telegram, nhắn cho <b>@BotFather</b> lệnh <code>/newbot</code>, đặt tên bot (ví dụ: BacklinkAZ SEO Alert). BotFather trả về một khóa dạng <code>123456789:AA…</code>.</li>'
        . '<li>Dán khóa vào ô dưới đây rồi Lưu. Khóa được mã hóa khi lưu và không hiển thị lại.</li><li>Mở bot vừa tạo trong Telegram, bấm <b>Start</b> (hoặc thêm bot vào nhóm Telegram rồi nhắn một tin trong nhóm), rồi bấm "Tìm chat id" ở dưới để chọn nơi nhận tin.</li></ol>'
        . '<form method="post" action="' . e(url('/settings/telegram')) . '">' . csrf_field() . '<input type="hidden" name="action" value="save">'
        . '<label>Khóa bot (token)<input type="password" name="tg_token" autocomplete="new-password" placeholder="' . ($on ? 'Đã lưu. Để trống nếu không đổi' : '123456789:AA…') . '"></label>'
        . ($on ? '<label class="chk"><input type="checkbox" name="clear" value="1"> Xóa khóa bot (tắt cảnh báo Telegram)</label>' : '')
        . '<div class="pj-grid2"><label>Chat id nhận tin mặc định<input name="tg_chat" value="' . e(setting('tg_chat')) . '" placeholder="Ví dụ: 123456789 hoặc -100123… (nhóm)" spellcheck="false"><span class="hint">Mỗi dự án có thể đặt chat riêng ở tab Thông tin.</span></label>'
        . '<label>Giờ gửi bản tóm tắt mỗi ngày (giờ Việt Nam)<input type="time" name="tg_time" value="' . e(setting('tg_time', '07:30')) . '"></label></div>'
        . '<p class="lc-actions"><button class="btn">Lưu</button> ' . ($on ? '<a class="btn quiet" href="' . e(url('/settings/telegram', ['find' => 1])) . '">Tìm chat id</a> <button class="btn quiet" name="action" value="test">Gửi tin thử</button>' : '') . '</p></form>';
    if ($chats !== null) {
        $h .= '<div class="pj-editbox"><p class="paneltitle">Các cuộc trò chuyện gần đây của bot</p>';
        if ($chats) {
            $h .= '<ul class="pj-plain">';
            foreach ($chats as $cid => $name) {
                $h .= '<li><code>' . e($cid) . '</code> · ' . e($name) . ' <form method="post" action="' . e(url('/settings/telegram')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="action" value="pick"><input type="hidden" name="chat" value="' . e($cid) . '"><button class="textbtn">Dùng chat này</button></form></li>';
            }
            $h .= '</ul>';
        } else {
            $h .= '<p class="muted">Chưa thấy ai nhắn cho bot. Mở bot trong Telegram, bấm Start (hoặc nhắn một tin trong nhóm có bot), rồi bấm "Tìm chat id" lần nữa.</p>';
        }
        $h .= '</div>';
    }
    $h .= '<p class="hint pj-gap">' . (setting('tg_last') !== '' ? 'Lần gửi bản tóm tắt gần nhất: ngày ' . e(pj_d(setting('tg_last'))) . '. ' : '') . 'Mỗi dự án chỉ gửi khi có việc cần chú ý; dự án Tạm dừng hoặc Đã kết thúc không gửi.</p></section>';
    $h .= '<section class="panel"><h2>Bản tóm tắt mỗi sáng gồm</h2><ul class="plain">';
    foreach (TG_TYPES as $label) {
        $h .= '<li>' . e($label) . '</li>';
    }
    $h .= '</ul><p class="hint">Bài chưa index, backlink hỏng và bài mới của đối thủ chỉ báo một lần (khi hết rồi bị lại thì báo lại). Bật / tắt từng loại cho từng dự án ở tab Thông tin của dự án.</p></section>';
    render('Cài đặt Telegram', $h, ['nav' => 'settings', 'crumbs' => [['Cài đặt', '/settings']], 'sub' => '<p class="sub">Bot riêng của công cụ gửi cảnh báo Dự án SEO mỗi sáng.</p>']);
}

function do_tg_settings(): never
{
    $user = require_login();
    if (!$user['is_admin']) {
        http_response_code(403);
        exit('Chỉ quản trị viên được đổi cài đặt.');
    }
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'save' || $action === 'test') {
        if (!empty($_POST['clear'])) {
            setting_save('tg_token', '');
            flash('Đã xóa khóa bot. Cảnh báo Telegram đã tắt.');
            redirect('/settings/telegram');
        }
        $tok = trim((string) ($_POST['tg_token'] ?? ''));
        if ($tok !== '') {
            if (!preg_match('/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/', $tok)) {
                flash('Khóa bot không đúng dạng (số:chuỗi, ví dụ 123456789:AAH…). Hãy chép nguyên dòng BotFather gửi.', 'err');
                redirect('/settings/telegram');
            }
            setting_save('tg_token', secret_box($tok));
        }
        $chat = trim((string) ($_POST['tg_chat'] ?? ''));
        setting_save('tg_chat', preg_match('/^-?\d{3,20}$|^@[A-Za-z0-9_]{4,40}$/', $chat) ? $chat : '');
        $time = (string) ($_POST['tg_time'] ?? '07:30');
        setting_save('tg_time', preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : '07:30');
        if ($action === 'test') {
            $err = tg_send(setting('tg_chat'), '<b>BacklinkAZ SEO Tool</b>' . "\nTin thử: bot đã kết nối. Bản tóm tắt Dự án SEO gửi lúc " . tg_e(setting('tg_time', '07:30')) . ' mỗi ngày.');
            flash($err === '' ? 'Đã gửi tin thử. Kiểm tra Telegram.' : $err, $err === '' ? 'ok' : 'err');
        } else {
            flash($tok !== '' ? 'Đã lưu khóa bot. Mở bot trong Telegram, bấm Start, rồi bấm "Tìm chat id".' : 'Đã lưu.');
        }
    } elseif ($action === 'pick') {
        $chat = (string) ($_POST['chat'] ?? '');
        if (preg_match('/^-?\d{3,20}$/', $chat)) {
            setting_save('tg_chat', $chat);
            flash('Đã chọn chat ' . $chat . '. Bấm "Gửi tin thử" để kiểm tra.');
        }
    }
    redirect('/settings/telegram');
}

/** Khung Telegram ở tab Thông tin của dự án. */
function pj_tg_panel(array $p): string
{
    $id    = (int) $p['id'];
    $types = array_flip(tg_types_for($p));
    $box   = '';
    foreach (TG_TYPES as $k => $label) {
        $box .= '<label class="chk"><input type="checkbox" name="tg_types[]" value="' . $k . '"' . (isset($types[$k]) ? ' checked' : '') . '> ' . e($label) . '</label>';
    }
    $h = '<section class="panel" id="telegram"><h2>Cảnh báo Telegram</h2>';
    if (!tg_enabled()) {
        return $h . '<p class="muted">Chưa có bot Telegram. ' . (current_user()['is_admin'] ? '<a href="' . e(url('/settings/telegram')) . '">Cài đặt bot</a>' : 'Quản trị viên cài đặt ở Cài đặt Telegram') . '.</p></section>';
    }
    $preview = isset($_GET['tgpreview']) ? tg_digest($p, false) : null;
    $h .= '<form method="post" action="' . e(pj_url($id, 'edit')) . '">' . csrf_field()
        . '<label class="chk"><input type="checkbox" name="tg_on" value="1"' . ((int) ($p['tg_on'] ?? 1) ? ' checked' : '') . '> Gửi bản tóm tắt của dự án này lúc ' . e(setting('tg_time', '07:30')) . ' mỗi sáng</label>'
        . '<fieldset class="radios pj-tpl"><legend>Gồm</legend>' . $box . '</fieldset>'
        . '<div class="pj-grid2"><label>Chat id riêng cho dự án (không bắt buộc)<input name="tg_chat" value="' . e((string) ($p['tg_chat'] ?? '')) . '" placeholder="Để trống: dùng chat mặc định ' . e(setting('tg_chat')) . '" spellcheck="false"></label></div>'
        . '<p class="lc-actions"><button class="btn quiet" name="act" value="tg_save">Lưu</button> <a class="btn quiet" href="' . e(pj_url($id, 'edit', ['tgpreview' => 1])) . '#telegram">Xem trước</a> <button class="btn quiet" name="act" value="tg_send">Gửi ngay</button></p></form>';
    if ($preview !== null) {
        $h .= '<div class="pj-editbox"><p class="paneltitle">Xem trước (chưa gửi)</p>' . ($preview === '' ? '<p class="muted">Hôm nay dự án không có gì cần báo.</p>' : '<pre class="pj-tgpre">' . e(strip_tags(str_replace(['<b>', '</b>'], ['', ''], $preview))) . '</pre>') . '</div>';
    }
    return $h . '</section>';
}

/** Lưu cài đặt Telegram của dự án, hoặc gửi ngay bản tóm tắt. */
function do_pj_tg(array $p, string $act): never
{
    $id = (int) $p['id'];
    if ($act === 'tg_save') {
        $types = array_values(array_intersect((array) ($_POST['tg_types'] ?? []), array_keys(TG_TYPES)));
        $chat  = trim((string) ($_POST['tg_chat'] ?? ''));
        q('UPDATE pj_projects SET tg_on = ?, tg_types = ?, tg_chat = ? WHERE id = ?', [!empty($_POST['tg_on']) ? 1 : 0, implode(',', $types), preg_match('/^-?\d{3,20}$|^@[A-Za-z0-9_]{4,40}$/', $chat) ? $chat : null, $id]);
        flash('Đã lưu cài đặt Telegram của dự án.');
    } else {
        $msg = tg_digest($p, false);
        $err = $msg === '' ? '' : tg_send(tg_chat_for($p), $msg);
        flash($msg === '' ? 'Hôm nay dự án không có gì cần báo, chưa gửi tin nào.' : ($err === '' ? 'Đã gửi bản tóm tắt qua Telegram.' : $err), $msg !== '' && $err !== '' ? 'err' : 'ok');
    }
    redirect('/projects/' . $id . '/edit#telegram');
}

/* ---------- Thứ hạng thật qua Serper (v0.34.0) ---------- */

/** Ô "Google" của bảng từ khóa: vị trí thật lần check gần nhất, thay đổi so với lần trước. */
function pj_serp_cell(array $k, int $depth): string
{
    if (!$k['serp_at']) {
        return '<td class="num"><span class="muted">' . ((int) $k['important'] ? 'Chờ check' : '–') . '</span></td>';
    }
    $pos  = $k['serp_pos'] === null ? null : (int) $k['serp_pos'];
    $prev = $k['serp_prev'] === null ? null : (int) $k['serp_prev'];
    $chg  = $pos !== null && $prev !== null && $pos !== $prev ? ' <span class="gd ' . ($pos < $prev ? 'gd-up">▲ ' : 'gd-down">▼ ') . abs($pos - $prev) . '</span>' : '';
    return '<td class="num"><b>' . ($pos === null ? '&gt;' . $depth : '#' . $pos) . '</b>' . $chg . '<small class="cellnote">' . e(lc_dt($k['serp_at'], 'd/m')) . '</small></td>';
}

/** Khung cài đặt thứ hạng thật ở tab Từ khóa. */
function pj_serp_panel(array $p): string
{
    $user = current_user();
    $id   = (int) $p['id'];
    $imp  = (int) val('SELECT COUNT(*) FROM pj_keywords WHERE project_id = ? AND important = 1', [$id]);
    $per  = (int) $p['serp_depth'] >= 20 ? 2 : 1;
    $h    = '<section class="panel" id="serp"><div class="panelhead pj-wrap"><h2>Thứ hạng thật trên Google (Serper)</h2><span class="hint">' . lc_n($imp) . ' từ khóa ★ · tháng này đã dùng ' . lc_n(pj_serp_used($id)) . '/' . lc_n((int) $p['serp_cap']) . ' credit</span></div>'
        . '<p class="hint">Search Console chỉ cho vị trí trung bình của từ khóa đã có hiển thị. Thứ hạng thật hỏi thẳng Google qua Serper (dùng API key ở Cài đặt Serper, chung với Check link &amp; index): vị trí chính xác, cả khi website chưa lên, và 10 website đang đứng đầu (xem ở trang từng từ khóa và tab Đối thủ). Chỉ check từ khóa ★, mỗi tuần một lần.</p>';
    if (!lc_allowed($user)) {
        return $h . '<p class="muted">Tài khoản chưa được dùng Serper (quản trị viên bật ở Cài đặt Serper).</p></section>';
    }
    if (lc_cfg()['api_key'] === '') {
        return $h . '<p class="muted">Chưa có API key Serper. ' . ($user['is_admin'] ? '<a href="' . e(url('/settings/serper')) . '">Nhập API key</a>' : '') . '</p></section>';
    }
    $h .= '<form method="post" action="' . e(pj_url($id, 'keywords')) . '">' . csrf_field()
        . '<label class="chk"><input type="checkbox" name="serp_on" value="1"' . ((int) $p['serp_on'] ? ' checked' : '') . '> Tự check thứ hạng thật mỗi tuần cho từ khóa ★ của dự án này</label>'
        . '<div class="pj-grid3"><label>Độ sâu<select name="serp_depth"><option value="10"' . ($per === 1 ? ' selected' : '') . '>Top 10 (1 credit mỗi từ khóa)</option><option value="20"' . ($per === 2 ? ' selected' : '') . '>Top 20 (thêm 1 credit khi không thấy ở trang 1)</option></select></label>'
        . '<label>Trần credit mỗi tháng của dự án<input type="number" name="serp_cap" min="0" max="100000" value="' . (int) $p['serp_cap'] . '"></label></div>'
        . '<p class="hint">Ước tính: ' . lc_n($imp) . ' từ khóa ★ × 4–5 tuần × ' . $per . ' credit ≈ ' . lc_n($imp * 5 * $per) . ' credit mỗi tháng. Tới trần thì dừng tới tháng sau.</p>'
        . '<p class="lc-actions"><button class="btn quiet" name="act" value="serp_save">Lưu</button> <button class="btn quiet" name="act" value="serp_now"' . ($imp ? '' : ' disabled') . ' data-pj-confirm="Check ngay ' . $imp . ' từ khóa ★ (tối đa khoảng ' . ($imp * $per) . ' credit Serper)?">Check ngay các từ khóa ★</button></p></form>';
    return $h . '</section>';
}

/** Top 10 Google của một từ khóa (lần check gần nhất) và lịch sử thứ hạng thật. */
function pj_serp_detail(array $p, array $k): string
{
    if (!$k['serp_at']) {
        return (int) $k['important'] ? '<section class="panel"><h2>Thứ hạng thật trên Google</h2><p class="muted">Chưa check. Từ khóa ★ được check mỗi tuần khi đã bật ở tab Từ khóa, hoặc bấm "Check ngay".</p></section>' : '';
    }
    $site = pj_site($p);
    $top  = (array) json_decode((string) $k['serp_top'], true);
    $h    = '<section class="panel"><div class="panelhead"><h2>Top 10 Google (Serper, ' . e(lc_dt($k['serp_at'], 'd/m/Y')) . ')</h2><span class="hint">Website: ' . ($k['serp_pos'] === null ? 'không có trong top ' . (int) $p['serp_depth'] : '<b>#' . (int) $k['serp_pos'] . '</b>') . '</span></div><table class="pj-mini"><tbody>';
    foreach ($top as $r) {
        $mine = $site && pj_is_site((string) ($r[3] ?? ''), (string) $site['domain']);
        $h   .= '<tr' . ($mine ? ' class="pj-self"' : '') . '><td class="num">' . (int) $r[0] . '</td><td><b>' . e((string) $r[1]) . '</b><small class="cellnote"><a href="' . e((string) ($r[3] ?? '')) . '" target="_blank" rel="noopener noreferrer">' . e(short((string) $r[2], 100)) . ' ↗</a></small></td></tr>';
    }
    $h   .= '</tbody></table>';
    $hist = rows('SELECT day, pos FROM pj_serp WHERE kw_id = ? ORDER BY day DESC LIMIT 12', [$k['id']]);
    if (count($hist) > 1) {
        $h .= '<p class="paneltitle pj-gap">Các lần check</p><p class="pj-serphist">' . implode(' · ', array_map(fn($x) => e(pj_d($x['day'], 'd/m')) . ': <b>' . ($x['pos'] === null ? '&gt;' . (int) $p['serp_depth'] : '#' . (int) $x['pos']) . '</b>', $hist)) . '</p>';
    }
    return $h . '</section>';
}

/** Khung "Ai đang ở top 10" ở tab Đối thủ. */
function pj_rivals_panel(array $p): string
{
    $riv = pj_serp_rivals($p);
    if (!$riv) {
        return '';
    }
    $id   = (int) $p['id'];
    $have = array_flip(array_column(rows('SELECT domain FROM pj_comps WHERE project_id = ?', [$id]), 'domain'));
    $h    = '<section class="panel flush"><div class="panelhead pad"><h2>Ai đang ở top 10 các từ khóa ★</h2><span class="hint">Theo lần check thứ hạng thật gần nhất (Serper)</span></div><table class="pj-table"><thead><tr><th>Tên miền</th><th class="num">Số từ khóa có mặt</th><th class="num">Vị trí TB</th><th>Từ khóa</th><th></th></tr></thead><tbody>';
    foreach (array_slice($riv, 0, 15, true) as $d => [$n, $avg, $kws]) {
        $h .= '<tr><td><b>' . e($d) . '</b></td><td class="num">' . $n . '</td><td class="num">' . number_format($avg, 1, ',', '') . '</td><td><small class="cellnote">' . e(short(implode(', ', array_unique($kws)), 140)) . '</small></td><td class="pj-acts">'
            . (isset($have[$d]) ? '<span class="muted">Đang theo dõi</span>' : '<form method="post" action="' . e(pj_url($id, 'competitors')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="act" value="add"><input type="hidden" name="lines" value="' . e($d . ' | Ở top 10 của ' . $n . ' từ khóa ★') . '"><button class="textbtn">+ Theo dõi</button></form>') . '</td></tr>';
    }
    return $h . '</tbody></table></section>';
}

/* ---------- Trợ lý AI (v0.35.0) ---------- */

function page_pj_ai(int $id): void
{
    $p    = own_project($id);
    $user = current_user();
    $h    = '<p class="hint lc-intro">Claude đọc số liệu đã tổng hợp của dự án (chỉ số Search Console, từ khóa, content, việc, backlink, khoảng trống so với đối thủ) rồi viết nhận xét, gợi ý việc nên làm và dàn ý bài. Chỉ chạy khi bạn bấm; mỗi lần mất khoảng 10–60 giây. Kết quả do AI viết: đọc lại trước khi gửi khách.</p>';
    if (!ai_enabled()) {
        pj_render('Trợ lý AI', $h . '<section class="panel empty"><h2>Chưa có API key của Claude</h2><p>' . ($user['is_admin'] ? '<a class="btn" href="' . e(url('/settings/ai')) . '">Mở Cài đặt AI</a>' : 'Quản trị viên nhập API key ở Cài đặt AI.') . '</p></section>', $p, 'ai');
        return;
    }
    $h .= '<p class="hint">Mô hình: <b>' . e(AI_MODELS[ai_model()]) . '</b> · tháng này đã dùng ' . lc_n(ai_used()) . ' / ' . lc_n(ai_cap()) . ' token.</p>';

    // 1. Gợi ý việc
    $last = row("SELECT * FROM pj_ai WHERE project_id = ? AND kind = 'next' ORDER BY id DESC LIMIT 1", [$id]);
    $h   .= '<section class="panel"><div class="panelhead pj-wrap"><h2>Việc nên làm tiếp</h2><form method="post" action="' . e(pj_url($id, 'ai')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="act" value="next"><button class="btn quiet">' . ($last ? 'Gợi ý lại' : 'Nhờ AI gợi ý') . '</button></form></div>';
    if ($last) {
        $steps = ai_parse_steps((string) $last['body']);
        $h    .= '<p class="hint">Tạo lúc ' . e(lc_dt($last['created_at'])) . '.</p>';
        if ($steps) {
            $h .= '<form method="post" action="' . e(pj_url($id, 'ai')) . '">' . csrf_field() . '<input type="hidden" name="act" value="add_tasks"><input type="hidden" name="aid" value="' . (int) $last['id'] . '"><table class="pj-table"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả"></th><th>Việc</th><th>Vì sao</th><th>Nhóm</th></tr></thead><tbody>';
            foreach ($steps as $i => $s) {
                $h .= '<tr><td class="tick"><input type="checkbox" name="pick[]" value="' . $i . '" aria-label="Chọn ' . e($s['title']) . '"></td><td><b>' . e($s['title']) . '</b>' . ($s['prio'] === 1 ? ' ' . lc_badge('Ưu tiên cao', 'critical') : '') . '</td><td><small class="cellnote">' . e($s['why']) . '</small></td><td>' . e(PJ_TASK_CATS[$s['cat']]) . '</td></tr>';
            }
            $h .= '</tbody></table><p class="lc-actions"><button class="btn quiet">Thêm các việc đã chọn vào Việc cần làm</button> <span class="hint">Hạn mặc định 7 ngày sau, sửa được ở tab Việc.</span></p></form>';
        } else {
            $h .= ai_html((string) $last['body']);
        }
    }
    $h .= '</section>';

    // 2. Nhận xét giai đoạn
    $phases = pj_phases($id);
    $h     .= '<section class="panel" id="phase"><div class="panelhead pj-wrap"><h2>Nhận xét kết quả giai đoạn</h2></div>';
    if ($phases) {
        $opt = '';
        $now = pj_phase_now($phases);
        foreach ($phases as $ph) {
            $opt .= '<option value="' . (int) $ph['id'] . '"' . ($now && (int) $now['id'] === (int) $ph['id'] ? ' selected' : '') . '>' . e($ph['name']) . '</option>';
        }
        $h .= '<form method="post" action="' . e(pj_url($id, 'ai')) . '" class="pj-filter">' . csrf_field() . '<input type="hidden" name="act" value="phase"><select name="phase_id" aria-label="Giai đoạn">' . $opt . '</select><button class="btn quiet">Viết nhận xét</button></form>';
        foreach (rows("SELECT a.*, ph.name FROM pj_ai a JOIN pj_phases ph ON ph.id = a.ref_id WHERE a.project_id = ? AND a.kind = 'phase' ORDER BY a.id DESC LIMIT 6", [$id]) as $a) {
            $h .= '<div class="pj-editbox"><p class="paneltitle"><b>' . e($a['name']) . '</b> · ' . e(lc_dt($a['created_at'])) . ((int) $a['public'] ? ' · ' . lc_badge('Có trong báo cáo khách', 'good') : '') . '</p>' . ai_html((string) $a['body'])
                . '<form method="post" action="' . e(pj_url($id, 'ai')) . '" class="pj-gap">' . csrf_field() . '<input type="hidden" name="aid" value="' . (int) $a['id'] . '">'
                . '<button class="btn quiet" name="act" value="' . ((int) $a['public'] ? 'unpublic' : 'public') . '">' . ((int) $a['public'] ? 'Bỏ khỏi báo cáo khách' : 'Đưa vào báo cáo khách') . '</button> <button class="textbtn danger" name="act" value="delete" data-pj-confirm="Xóa nhận xét này?">Xóa</button></form></div>';
        }
    } else {
        $h .= '<p class="muted">Cần chia giai đoạn trước (tab Giai đoạn).</p>';
    }
    $h .= '</section>';

    // 3. Dàn ý bài
    $items = rows("SELECT id, title FROM pj_content WHERE project_id = ? AND status IN ('idea','brief','writing','refresh') ORDER BY id DESC LIMIT 200", [$id]);
    $pre   = (int) ($_GET['outline'] ?? 0);
    $h    .= '<section class="panel" id="outline"><div class="panelhead pj-wrap"><h2>Dàn ý bài</h2></div>';
    if ($items) {
        $opt = '';
        foreach ($items as $c) {
            $opt .= '<option value="' . (int) $c['id'] . '"' . ((int) $c['id'] === $pre ? ' selected' : '') . '>' . e(short((string) $c['title'], 90)) . '</option>';
        }
        $h .= '<form method="post" action="' . e(pj_url($id, 'ai')) . '" class="pj-filter">' . csrf_field() . '<input type="hidden" name="act" value="outline"><select name="cid" aria-label="Bài">' . $opt . '</select><button class="btn quiet">Lập dàn ý</button></form>';
    } else {
        $h .= '<p class="muted">Chưa có bài nào ở trạng thái Ý tưởng, Dàn ý, Đang viết hay Cần tối ưu lại.</p>';
    }
    foreach (rows("SELECT a.*, c.title FROM pj_ai a JOIN pj_content c ON c.id = a.ref_id WHERE a.project_id = ? AND a.kind = 'outline' ORDER BY a.id DESC LIMIT 10", [$id]) as $i => $a) {
        $h .= '<details class="pj-editbox"' . ($i === 0 ? ' open' : '') . '><summary><b>' . e($a['title']) . '</b> · ' . e(lc_dt($a['created_at'])) . '</summary>' . ai_html((string) $a['body'])
            . '<form method="post" action="' . e(pj_url($id, 'ai')) . '" class="pj-gap">' . csrf_field() . '<input type="hidden" name="aid" value="' . (int) $a['id'] . '"><button class="btn quiet" name="act" value="to_note">Chép dàn ý vào ghi chú của bài</button> <button class="textbtn danger" name="act" value="delete" data-pj-confirm="Xóa dàn ý này?">Xóa</button></form></details>';
    }
    $h .= '</section>';
    pj_render('Trợ lý AI', $h, $p, 'ai');
}

function do_pj_ai(int $id): never
{
    $p    = own_project($id);
    $act  = (string) ($_POST['act'] ?? '');
    $aid  = (int) ($_POST['aid'] ?? 0);
    $a    = $aid ? row('SELECT * FROM pj_ai WHERE id = ? AND project_id = ?', [$aid, $id]) : null;
    $back = '/projects/' . $id . '/ai';
    $run  = function (array $res, string $ok) {
        [$rid, $err] = $res;
        flash($err === '' ? $ok : $err, $err === '' ? 'ok' : 'err');
    };
    switch ($act) {
        case 'next':
            session_release();
            $run(ai_next_steps($p), 'AI đã gợi ý xong. Tích các việc muốn làm rồi thêm vào Việc cần làm.');
            break;
        case 'phase':
            $ph = row('SELECT * FROM pj_phases WHERE id = ? AND project_id = ?', [(int) ($_POST['phase_id'] ?? 0), $id]);
            if ($ph) {
                session_release();
                $run(ai_phase_comment($p, $ph), 'AI đã viết nhận xét. Đọc lại rồi bấm "Đưa vào báo cáo khách" nếu muốn khách thấy.');
            }
            $back .= '#phase';
            break;
        case 'outline':
            $c = row('SELECT * FROM pj_content WHERE id = ? AND project_id = ?', [(int) ($_POST['cid'] ?? 0), $id]);
            if ($c) {
                session_release();
                $run(ai_outline($p, $c), 'AI đã lập dàn ý.');
            }
            $back .= '#outline';
            break;
        case 'add_tasks':
            if ($a && $a['kind'] === 'next') {
                $steps = ai_parse_steps((string) $a['body']);
                $now   = pj_phase_now(pj_phases($id));
                $n     = 0;
                foreach ((array) ($_POST['pick'] ?? []) as $i) {
                    $s = $steps[(int) $i] ?? null;
                    if ($s) {
                        q('INSERT INTO pj_tasks (project_id, title, note, cat, status, prio, due_on, recur, phase_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                            [$id, $s['title'], 'Gợi ý của AI: ' . $s['why'], $s['cat'], 'todo', $s['prio'], pj_day_add(pj_today(), 7), '', $now['id'] ?? null, now()]);
                        $n++;
                    }
                }
                flash($n ? 'Đã thêm ' . $n . ' việc vào tab Việc.' : 'Chưa chọn việc nào.', $n ? 'ok' : 'err');
            }
            break;
        case 'public':
        case 'unpublic':
            if ($a && $a['kind'] === 'phase') {
                if ($act === 'public') {
                    q("UPDATE pj_ai SET public = 0 WHERE project_id = ? AND kind = 'phase' AND ref_id = ?", [$id, $a['ref_id']]); // mỗi giai đoạn một nhận xét trong báo cáo
                }
                q('UPDATE pj_ai SET public = ? WHERE id = ?', [$act === 'public' ? 1 : 0, $aid]);
                flash($act === 'public' ? 'Nhận xét này hiện trong báo cáo khách của giai đoạn.' : 'Đã bỏ khỏi báo cáo khách.');
            }
            $back .= '#phase';
            break;
        case 'to_note':
            if ($a && $a['kind'] === 'outline') {
                $c = row('SELECT * FROM pj_content WHERE id = ? AND project_id = ?', [$a['ref_id'], $id]);
                if ($c) {
                    q('UPDATE pj_content SET note = ?, status = CASE WHEN status = \'idea\' THEN \'brief\' ELSE status END, updated_at = ? WHERE id = ?', [mb_substr(trim((string) $c['note'] . "\n\nDàn ý (AI):\n" . $a['body']), 0, 60000), now(), $c['id']]);
                    flash('Đã chép dàn ý vào ghi chú của bài (bài ở trạng thái Ý tưởng chuyển sang Dàn ý).');
                }
            }
            $back .= '#outline';
            break;
        case 'delete':
            if ($a) {
                q('DELETE FROM pj_ai WHERE id = ?', [$aid]);
                flash('Đã xóa.');
            }
            break;
    }
    pj_redirect($back);
}

function page_ai_settings(): void
{
    $user = require_login();
    if (!$user['is_admin']) {
        render('Cài đặt AI', '<section class="panel empty"><h2>Chỉ quản trị viên xem được trang này</h2></section>', ['nav' => 'settings']);
        return;
    }
    $on  = ai_enabled();
    $opt = '';
    foreach (AI_MODELS as $k => $label) {
        $opt .= '<option value="' . e($k) . '"' . (ai_model() === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $h = '<section class="panel"><h2>Claude API</h2><ol class="howto"><li>Đăng nhập <b>console.anthropic.com</b>, nạp credit (trả theo lượng dùng), vào API Keys, tạo khóa mới.</li><li>Dán khóa vào ô dưới đây. Khóa được mã hóa khi lưu và không hiển thị lại.</li></ol>'
        . '<form method="post" action="' . e(url('/settings/ai')) . '">' . csrf_field() . '<input type="hidden" name="action" value="save">'
        . '<label>API key<input type="password" name="ai_key" autocomplete="new-password" placeholder="' . ($on ? 'Đã lưu. Để trống nếu không đổi' : 'sk-ant-…') . '"></label>'
        . ($on ? '<label class="chk"><input type="checkbox" name="clear" value="1"> Xóa API key (tắt Trợ lý AI)</label>' : '')
        . '<div class="pj-grid2"><label>Mô hình<select name="ai_model">' . $opt . '</select></label><label>Trần token mỗi tháng<input type="number" name="ai_cap" min="0" max="1000000000" value="' . ai_cap() . '"><span class="hint">Tính cả token gửi đi và token trả về. Tới trần thì Trợ lý AI dừng tới tháng sau. Giá theo bảng giá của Anthropic cho mô hình đã chọn.</span></label></div>'
        . '<p class="hint">Tháng này đã dùng ' . lc_n(ai_used()) . ' token. Một lần gợi ý việc hay nhận xét giai đoạn thường dùng vài nghìn token.</p>'
        . '<p class="lc-actions"><button class="btn">Lưu</button>' . ($on ? ' <button class="btn quiet" name="action" value="test">Thử kết nối</button>' : '') . '</p></form></section>'
        . '<section class="panel"><h2>Dữ liệu gửi cho Claude</h2><p>Chỉ số Search Console đã tổng hợp, từ khóa và vị trí, tiêu đề và trạng thái content, tên việc cần làm, số backlink, tiêu đề trang của đối thủ. Không gửi API key, mật khẩu hay ghi chú của mục Tài sản. Cách Anthropic xử lý dữ liệu gửi qua API: xem chính sách dữ liệu trên trang của Anthropic.</p></section>';
    render('Cài đặt AI', $h, ['nav' => 'settings', 'crumbs' => [['Cài đặt', '/settings']], 'sub' => '<p class="sub">API key Claude cho Trợ lý AI của Dự án SEO.</p>']);
}

function do_ai_settings(): never
{
    $user = require_login();
    if (!$user['is_admin']) {
        http_response_code(403);
        exit('Chỉ quản trị viên được đổi cài đặt.');
    }
    if (!empty($_POST['clear'])) {
        setting_save('ai_key', '');
        flash('Đã xóa API key. Trợ lý AI đã tắt.');
        redirect('/settings/ai');
    }
    $key = trim((string) ($_POST['ai_key'] ?? ''));
    if ($key !== '') {
        setting_save('ai_key', secret_box($key));
    }
    $m = (string) ($_POST['ai_model'] ?? '');
    setting_save('ai_model', isset(AI_MODELS[$m]) ? $m : 'claude-sonnet-5-5');
    setting_save('ai_cap', (string) max(0, min(1_000_000_000, (int) ($_POST['ai_cap'] ?? 2000000))));
    if (($_POST['action'] ?? '') === 'test') {
        session_release();
        [$text, , , $err] = ai_call('Trả lời đúng một từ.', 'Nói "OK".', 10);
        flash($err === '' ? 'Claude trả lời: ' . short($text, 60) : $err, $err === '' ? 'ok' : 'err');
    } else {
        flash('Đã lưu cài đặt AI.');
    }
    redirect('/settings/ai');
}
