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
    $h .= '<table class="pj-table"><thead><tr><th>Tên miền</th><th class="num">Ref domain</th><th class="num">Backlink</th><th class="num">Điểm uy tín</th><th class="num">Traffic / tháng</th><th class="num">Từ khóa</th><th class="num">Trang trong sitemap</th><th class="num">Bài mới 30 ngày</th><th><span class="sr-only">Thao tác</span></th></tr></thead><tbody>';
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
