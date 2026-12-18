<?php
/**
 * Dự án SEO giai đoạn 2 (v0.31.0): giai đoạn & KPI, chi phí, backlink & tài sản, kho site đặt link, báo cáo gửi khách.
 * Phần dữ liệu ở cuối app/Projects.php.
 */
declare(strict_types=1);

/* ---------- Mảnh dùng chung ---------- */

/** Biểu đồ lượt nhấp / hiển thị (gx_chart) với nhãn riêng cho các vạch dọc. */
function pj_chart(array $pts, array $marks, string $title, string $markLabel): string
{
    return str_replace('Ngày sửa bài', e($markLabel), gx_chart($pts, $marks, $title));
}

/** Một chỉ số của giai đoạn dạng số dễ đọc. */
function pj_metric_val(array $m, int|float|null $v): string
{
    if ($v === null) {
        return '<span class="muted">–</span>';
    }
    return match ($m[4]) {
        'down'  => e(number_format((float) $v, 1, ',', '.')),
        'money' => e(pj_money_short($v)),
        default => e(lc_n((int) $v)),
    };
}

/** Bảng kết quả một giai đoạn: đầu kỳ, hiện tại / cuối kỳ, mục tiêu, mức đạt. */
function pj_phase_table(array $metrics, array $ph, bool $public = false): string
{
    $state = pj_phase_state($ph);
    $h     = '<table class="pj-kpi"><thead><tr><th>Chỉ số</th><th class="num">Đầu kỳ</th><th class="num">' . ($state === 'done' ? 'Cuối kỳ' : 'Hiện tại') . '</th><th class="num">Mục tiêu</th><th class="pj-kpi-bar">Mức đạt</th></tr></thead><tbody>';
    foreach ($metrics as $key => $m) {
        if ($public && $key === 'spend') {
            continue;
        }
        [$label, $a, $b, $t, $kind] = $m;
        if ($a === null && $b === null && $t === null && in_array($kind, ['up', 'down'], true)) {
            continue;
        }
        $pct  = pj_goal_pct($m);
        $chg  = '';
        if ($a !== null && $b !== null && in_array($kind, ['up', 'down'], true)) {
            $chg = $kind === 'down' ? pj_pos_change((float) $b, (float) $a) : (in_array($key, ['clicks', 'impr'], true) ? gx_delta($b, $a) : pj_count_change((int) $b, (int) $a));
        }
        $bar = $pct === null ? '<span class="muted">' . ($t === null ? 'Chưa đặt mục tiêu' : '–') . '</span>'
            : '<span class="pj-goal' . ($kind === 'money' ? ($pct > 100 ? ' over' : '') : ($pct >= 100 ? ' ok' : '')) . '"><i style="width:' . min(100, max(2, $pct)) . '%"></i></span><b>' . $pct . '%</b>';
        $h .= '<tr><td>' . e($label) . '</td><td class="num">' . pj_metric_val($m, $a) . '</td><td class="num"><b>' . pj_metric_val($m, $b) . '</b>' . ($chg !== '' ? '<small class="cellnote">' . $chg . '</small>' : '') . '</td>'
            . '<td class="num">' . pj_metric_val($m, $t) . '</td><td class="pj-kpi-bar">' . $bar . '</td></tr>';
    }
    return $h . '</tbody></table>';
}

/** Thay đổi của một số đếm: ▲ 3, ▼ 1, = 0. */
function pj_count_change(int $now, int $before): string
{
    $d = $now - $before;
    return $d === 0 ? '<span class="gd gd-eq">= 0</span>' : '<span class="gd ' . ($d > 0 ? 'gd-up' : 'gd-down') . '">' . ($d > 0 ? '▲ ' : '▼ ') . lc_n(abs($d)) . '</span>';
}

/** Mục tiêu của một giai đoạn chưa bắt đầu, viết gọn trên một dòng. */
function pj_phase_targets(array $ph): string
{
    $t = array_filter([
        $ph['t_clicks'] !== null ? lc_n((int) $ph['t_clicks']) . ' lượt nhấp / 28 ngày' : '',
        $ph['t_top10'] !== null ? lc_n((int) $ph['t_top10']) . ' từ khóa top 10' : '',
        $ph['t_indexed'] !== null ? lc_n((int) $ph['t_indexed']) . ' trang index' : '',
        $ph['t_content'] !== null ? lc_n((int) $ph['t_content']) . ' bài đăng' : '',
        $ph['t_links'] !== null ? lc_n((int) $ph['t_links']) . ' backlink' : '',
        $ph['budget'] !== null ? 'ngân sách ' . pj_money_short((int) $ph['budget']) : '',
    ]);
    return '<p class="pj-phtargets">' . ($t ? '<b>Mục tiêu:</b> ' . e(implode(' · ', $t)) : '<span class="muted">Chưa đặt mục tiêu. Bấm Sửa để đặt.</span>') . ' <span class="muted">Kết quả hiện khi giai đoạn bắt đầu.</span></p>';
}

function pj_phase_badge(array $ph): string
{
    return match (pj_phase_state($ph)) {
        'now'  => lc_badge('Đang chạy', 'good'),
        'next' => lc_badge('Sắp tới', 'info'),
        default => lc_badge('Đã xong', 'muted'),
    };
}

function pj_phase_range(array $ph): string
{
    $days = pj_days_between((string) $ph['start_on'], (string) $ph['end_on']) + 1;
    $st   = pj_phase_state($ph);
    $tail = $st === 'now' ? ' · còn ' . pj_days_between(pj_today(), (string) $ph['end_on']) . ' ngày' : ($st === 'next' ? ' · bắt đầu sau ' . pj_days_between(pj_today(), (string) $ph['start_on']) . ' ngày' : '');
    return e(pj_d($ph['start_on']) . ' – ' . pj_d($ph['end_on']) . ' (' . $days . ' ngày' . $tail . ')');
}

/* ---------- Giai đoạn & KPI ---------- */

function pj_phase_fields(?array $ph, string $defStart, string $defEnd): string
{
    $n = fn(string $k) => $ph && $ph[$k] !== null ? (string) $ph[$k] : '';
    return '<label>Tên giai đoạn<input name="name" required maxlength="150" value="' . e($ph['name'] ?? '') . '" placeholder="Ví dụ: Tháng 1: audit + onpage"></label>'
        . '<div class="pj-grid3"><label>Bắt đầu<input type="date" name="start_on" required value="' . e($ph['start_on'] ?? $defStart) . '"></label><label>Kết thúc<input type="date" name="end_on" required value="' . e($ph['end_on'] ?? $defEnd) . '"></label>'
        . '<label>Ngân sách (không bắt buộc)<input name="budget" inputmode="numeric" value="' . e($ph && $ph['budget'] !== null ? pj_money((int) $ph['budget'], false) : '') . '" placeholder="Ví dụ: 15tr hoặc 15.000.000"></label></div>'
        . '<p class="paneltitle pj-gap">Mục tiêu cuối giai đoạn (để trống mục nào không cần)</p>'
        . '<div class="pj-grid5"><label>Lượt nhấp / 28 ngày<input type="number" min="0" name="t_clicks" value="' . e($n('t_clicks')) . '"></label><label>Từ khóa top 10<input type="number" min="0" name="t_top10" value="' . e($n('t_top10')) . '"></label>'
        . '<label>Trang đã index<input type="number" min="0" name="t_indexed" value="' . e($n('t_indexed')) . '"></label><label>Bài đăng trong kỳ<input type="number" min="0" name="t_content" value="' . e($n('t_content')) . '"></label>'
        . '<label>Backlink trong kỳ<input type="number" min="0" name="t_links" value="' . e($n('t_links')) . '"></label></div>'
        . '<label>Ghi chú (trọng tâm của giai đoạn)<textarea name="note" rows="2" maxlength="2000">' . e($ph['note'] ?? '') . '</textarea></label>';
}

function page_pj_phases(int $id): void
{
    $p      = own_project($id);
    $site   = pj_site($p);
    $phases = pj_phases($id);
    $h      = '<p class="hint lc-intro">Chia dự án thành từng giai đoạn (thường mỗi tháng một giai đoạn) và đặt mục tiêu bằng số. Tool tự lấy số đầu kỳ (28 ngày trước ngày bắt đầu) và cuối kỳ (28 ngày tới ngày kết thúc, hoặc tới hôm nay khi giai đoạn đang chạy) từ Search Console, thứ hạng từ khóa, lịch sử quét, content, backlink, việc và chi phí của dự án.</p>';
    if (!$phases) {
        $h .= '<section class="panel empty"><h2>Chưa có giai đoạn nào</h2><p>Tạo giai đoạn đầu tiên ở dưới, hoặc tạo nhanh 3 giai đoạn theo tháng từ ngày bắt đầu dự án.</p>'
            . '<form method="post" action="' . e(pj_url($id, 'phases')) . '">' . csrf_field() . '<input type="hidden" name="act" value="months"><p><button class="btn quiet">Tạo 3 giai đoạn theo tháng</button></p></form></section>';
    }
    $order = array_merge(
        array_filter($phases, fn($x) => pj_phase_state($x) === 'now'),
        array_filter($phases, fn($x) => pj_phase_state($x) === 'next'),
        array_reverse(array_filter($phases, fn($x) => pj_phase_state($x) === 'done'))
    );
    foreach ($order as $ph) {
        $next = pj_phase_state($ph) === 'next';
        $m  = $next ? [] : pj_phase_metrics($p, $site, $ph);
        $tk = rows('SELECT * FROM pj_tasks WHERE project_id = ? AND phase_id = ? ORDER BY CASE WHEN status = \'done\' THEN 1 ELSE 0 END, due_on, id LIMIT 40', [$id, $ph['id']]);
        $h .= '<section class="panel pj-phase" id="ph-' . (int) $ph['id'] . '"><div class="panelhead pj-wrap"><div><h2>' . e($ph['name']) . ' ' . pj_phase_badge($ph) . '</h2><p class="hint">' . pj_phase_range($ph) . '</p></div>'
            . '<a class="textbtn" href="' . e(pj_url($id, 'phases', ['edit' => (int) $ph['id']])) . '#phedit-' . (int) $ph['id'] . '" data-pj-toggle="phedit-' . (int) $ph['id'] . '">Sửa</a></div>'
            . ((string) $ph['note'] !== '' ? '<p class="pj-phnote">' . nl2br(e((string) $ph['note'])) . '</p>' : '')
            . ($next ? pj_phase_targets($ph) : pj_phase_table($m, $ph));
        $aic = row("SELECT * FROM pj_ai WHERE project_id = ? AND kind = 'phase' AND ref_id = ? ORDER BY public DESC, id DESC LIMIT 1", [$id, $ph['id']]);
        if ($aic) {
            $h .= '<details class="pj-phtasks"><summary>Nhận xét của AI (' . e(lc_dt($aic['created_at'], 'd/m')) . ((int) $aic['public'] ? ', có trong báo cáo khách' : '') . ')</summary>' . ai_html((string) $aic['body']) . '</details>';
        }
        if ($tk) {
            $done = count(array_filter($tk, fn($t) => $t['status'] === 'done'));
            $h   .= '<details class="pj-phtasks"><summary>Việc của giai đoạn: ' . $done . '/' . count($tk) . ' đã xong</summary><ul class="pj-tasks">';
            foreach ($tk as $t) {
                $h .= pj_task_row($t, '/projects/' . $id . '/phases', null, false);
            }
            $h .= '</ul></details>';
        }
        $h .= '<div class="pj-editbox" id="phedit-' . (int) $ph['id'] . '"' . ((int) ($_GET['edit'] ?? 0) === (int) $ph['id'] ? '' : ' hidden') . '><form method="post" action="' . e(pj_url($id, 'phases')) . '">' . csrf_field()
            . '<input type="hidden" name="act" value="edit"><input type="hidden" name="id" value="' . (int) $ph['id'] . '">' . pj_phase_fields($ph, '', '')
            . '<p class="lc-actions"><button class="btn">Lưu</button> <button class="textbtn danger" name="act" value="delete" formnovalidate data-pj-confirm="Xóa giai đoạn “' . e($ph['name']) . '”? Việc đã gắn vào giai đoạn này vẫn giữ, chỉ bỏ gắn.">Xóa giai đoạn</button></p></form></div></section>';
    }
    $last  = $phases ? (string) end($phases)['end_on'] : ((string) $p['start_on'] ?: pj_today());
    $start = $phases ? pj_day_add($last, 1) : $last;
    $end   = pj_day_add(gmdate('Y-m-d', (int) strtotime($start . ' UTC +1 month')), -1);
    $h    .= '<details class="panel lc-add" id="new"' . ($phases ? '' : ' open') . '><summary><b>Thêm giai đoạn</b></summary><form method="post" action="' . e(pj_url($id, 'phases')) . '">' . csrf_field()
        . '<input type="hidden" name="act" value="add">' . pj_phase_fields(null, $start, $end) . '<p class="lc-actions"><button class="btn">Thêm giai đoạn</button></p></form></details>';
    pj_render('Giai đoạn & KPI', $h, $p, 'phases');
}

function do_pj_phases(int $id): never
{
    $p   = own_project($id);
    $act = (string) ($_POST['act'] ?? '');
    $pid = (int) ($_POST['id'] ?? 0);
    $ph  = $pid ? row('SELECT * FROM pj_phases WHERE id = ? AND project_id = ?', [$pid, $id]) : null;
    $num = fn(string $k) => trim((string) ($_POST[$k] ?? '')) === '' ? null : max(0, (int) $_POST[$k]);
    if ($act === 'add' || ($act === 'edit' && $ph)) {
        $name = short(trim((string) ($_POST['name'] ?? '')), 150);
        $s    = pj_date_in($_POST['start_on'] ?? '');
        $e    = pj_date_in($_POST['end_on'] ?? '');
        if ($name === '' || !$s || !$e || $e < $s) {
            flash('Cần tên giai đoạn, ngày bắt đầu và ngày kết thúc (kết thúc không trước bắt đầu).', 'err');
            redirect('/projects/' . $id . '/phases');
        }
        $vals = [$name, $s, $e, pj_money_in($_POST['budget'] ?? ''), $num('t_clicks'), $num('t_top10'), $num('t_indexed'), $num('t_content'), $num('t_links'), mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 2000)];
        if ($act === 'add') {
            q('INSERT INTO pj_phases (name, start_on, end_on, budget, t_clicks, t_top10, t_indexed, t_content, t_links, note, project_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', array_merge($vals, [$id, now()]));
            flash('Đã thêm giai đoạn.');
        } else {
            q('UPDATE pj_phases SET name = ?, start_on = ?, end_on = ?, budget = ?, t_clicks = ?, t_top10 = ?, t_indexed = ?, t_content = ?, t_links = ?, note = ? WHERE id = ?', array_merge($vals, [$pid]));
            flash('Đã lưu giai đoạn.');
        }
    } elseif ($act === 'delete' && $ph) {
        q('UPDATE pj_tasks SET phase_id = NULL WHERE phase_id = ?', [$pid]);
        q('DELETE FROM pj_phases WHERE id = ?', [$pid]);
        flash('Đã xóa giai đoạn.');
    } elseif ($act === 'months') {
        $start = (string) ($p['start_on'] ?: pj_today());
        for ($i = 1; $i <= 3; $i++) {
            $end = pj_day_add(gmdate('Y-m-d', (int) strtotime($start . ' UTC +1 month')), -1);
            q('INSERT INTO pj_phases (project_id, name, start_on, end_on, note, created_at) VALUES (?,?,?,?,?,?)', [$id, 'Tháng ' . $i . ' (' . pj_d($start, 'd/m') . ' – ' . pj_d($end, 'd/m') . ')', $start, $end, '', now()]);
            $start = pj_day_add($end, 1);
        }
        flash('Đã tạo 3 giai đoạn theo tháng. Bấm Sửa ở từng giai đoạn để đặt tên và mục tiêu.');
    }
    redirect('/projects/' . $id . '/phases');
}

/** Khung "Giai đoạn hiện tại" trên trang Tổng quan dự án. */
function pj_phase_panel(array $p, ?array $site): string
{
    $phases = pj_phases((int) $p['id']);
    $now    = pj_phase_now($phases);
    if (!$phases) {
        return '<section class="panel pj-phase-empty"><div class="panelhead"><h2>Giai đoạn & KPI</h2><a href="' . e(pj_url((int) $p['id'], 'phases')) . '">Thiết lập →</a></div><p class="muted">Chưa chia giai đoạn. Đặt mục tiêu theo từng tháng để tool tự so kết quả đầu kỳ, cuối kỳ với mục tiêu.</p></section>';
    }
    if (!$now) {
        $next = array_values(array_filter($phases, fn($x) => pj_phase_state($x) === 'next'));
        $now  = $next[0] ?? end($phases);
    }
    return '<section class="panel"><div class="panelhead pj-wrap"><div><h2>' . e($now['name']) . ' ' . pj_phase_badge($now) . '</h2><p class="hint">' . pj_phase_range($now) . '</p></div><a href="' . e(pj_url((int) $p['id'], 'phases')) . '#ph-' . (int) $now['id'] . '">Mọi giai đoạn →</a></div>'
        . (pj_phase_state($now) === 'next' ? pj_phase_targets($now) : pj_phase_table(pj_phase_metrics($p, $site, $now), $now)) . '</section>';
}

/* ---------- Chi phí ---------- */

function page_pj_costs(int $id): void
{
    $p      = own_project($id);
    $site   = pj_site($p);
    $phases = pj_phases($id);
    [$total, $byCat] = pj_spend($id);
    $month  = substr(pj_today(), 0, 7) . '-01';
    [$mTotal] = pj_spend($id, $month, pj_today());
    $fee    = $p['fee'] === null ? null : (int) $p['fee'];
    $top10  = (int) val('SELECT COUNT(*) FROM pj_keywords WHERE project_id = ? AND pos IS NOT NULL AND pos <= 10.5', [$id]);
    $g      = $site ? pj_gsc_totals((int) $site['id']) : null;
    // Lượt nhấp tăng thêm so với 28 ngày trước khi dự án bắt đầu
    $base   = null;
    if ($site && $p['start_on']) {
        $base = (int) val('SELECT SUM(clicks) FROM gsc_days WHERE site_id = ? AND day BETWEEN ? AND ?', [$site['id'], pj_day_add((string) $p['start_on'], -28), pj_day_add((string) $p['start_on'], -1)]);
    }
    $gain = $g && $base !== null ? $g['cur']['clicks'] - $base : null;

    $h = '<div class="kpis kpis-big"><div><span>Tổng chi</span><b>' . e(pj_money_short($total)) . '</b><small>' . e(pj_money($total)) . '</small></div>'
        . '<div><span>Chi tháng này</span><b>' . e(pj_money_short($mTotal)) . '</b><small>từ ' . e(pj_d($month, 'd/m')) . '</small></div>'
        . ($fee !== null ? '<div><span>Khách trả · còn lại</span><b' . ($fee - $total < 0 ? ' class="badnum"' : '') . '>' . e(pj_money_short($fee - $total)) . '</b><small>phí dự án ' . e(pj_money_short($fee)) . ($fee > 0 ? ' · đã chi ' . round(100 * $total / $fee) . '%' : '') . '</small></div>'
            : '<div><span>Khách trả</span><b class="muted">–</b><small><a href="' . e(pj_url($id, 'edit')) . '">Nhập phí dự án</a> để xem lãi / lỗ</small></div>')
        . '<div><span>Chi cho mỗi từ khóa top 10</span><b>' . ($top10 ? e(pj_money_short($total / $top10)) : '<span class="muted">–</span>') . '</b><small>' . lc_n($top10) . ' từ khóa đang ở top 10</small></div>'
        . '<div><span>Chi cho mỗi lượt nhấp tăng thêm</span><b>' . ($gain !== null && $gain > 0 ? e(pj_money_short($total / $gain)) : '<span class="muted">–</span>') . '</b><small>' . ($gain === null ? 'cần Search Console và ngày bắt đầu' : ($gain > 0 ? '+' . lc_n($gain) . ' lượt nhấp / 28 ngày so với trước dự án' : 'lượt nhấp chưa tăng so với trước dự án')) . '</small></div></div>';

    $h .= '<div class="cols2"><section class="panel grow2"><h2>Theo hạng mục</h2>';
    if ($byCat) {
        $h .= '<table class="gbars"><tbody>';
        foreach ($byCat as $cat => $sum) {
            $h .= '<tr><td><span class="gbar-l">' . e(PJ_COST_CATS[$cat] ?? $cat) . '</span><span class="gbar"><i style="width:' . max(1, (int) round(100 * $sum / max(1, $total))) . '%"></i></span></td><td class="num">' . e(pj_money_short($sum)) . ' <small class="muted">' . round(100 * $sum / max(1, $total)) . '%</small></td></tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<p class="muted">Chưa có khoản chi nào.</p>';
    }
    $h .= '</section><section class="panel grow3"><h2>Theo giai đoạn</h2>';
    if ($phases) {
        $h .= '<table class="pj-mini"><thead><tr><th>Giai đoạn</th><th class="num">Đã chi</th><th class="num">Ngân sách</th><th class="pj-kpi-bar">Đã dùng</th></tr></thead><tbody>';
        foreach ($phases as $ph) {
            [$s] = pj_spend($id, (string) $ph['start_on'], (string) $ph['end_on']);
            $bud = $ph['budget'] === null ? null : (int) $ph['budget'];
            $pct = $bud ? (int) round(100 * $s / $bud) : null;
            $h  .= '<tr><td>' . e($ph['name']) . '</td><td class="num">' . e(pj_money_short($s)) . '</td><td class="num">' . e(pj_money_short($bud)) . '</td><td class="pj-kpi-bar">'
                . ($pct === null ? '<span class="muted">Chưa đặt ngân sách</span>' : '<span class="pj-goal' . ($pct > 100 ? ' over' : '') . '"><i style="width:' . min(100, max(2, $pct)) . '%"></i></span><b>' . $pct . '%</b>') . '</td></tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<p class="muted">Chưa chia giai đoạn. <a href="' . e(pj_url($id, 'phases')) . '">Tạo giai đoạn</a> để so chi phí với ngân sách từng kỳ.</p>';
    }
    $h .= '</section></div>';

    // Danh sách khoản chi: nhập tay + giá của backlink
    $costs = rows('SELECT * FROM pj_costs WHERE project_id = ? ORDER BY spent_on DESC, id DESC LIMIT 500', [$id]);
    $links = rows('SELECT id, url, kind, cost, placed_on, created_at FROM pj_links WHERE project_id = ? AND cost > 0 ORDER BY COALESCE(placed_on, created_at) DESC LIMIT 500', [$id]);
    $list  = [];
    foreach ($costs as $c) {
        $list[] = ['day' => (string) $c['spent_on'], 'cat' => (string) $c['cat'], 'amount' => (int) $c['amount'], 'note' => (string) $c['note'], 'id' => (int) $c['id'], 'link' => null];
    }
    foreach ($links as $l) {
        $list[] = ['day' => substr((string) ($l['placed_on'] ?: $l['created_at']), 0, 10), 'cat' => PJ_LINK_KINDS[$l['kind']][1] ?? 'other', 'amount' => (int) $l['cost'], 'note' => (string) $l['url'], 'id' => 0, 'link' => $l];
    }
    usort($list, fn($a, $b) => strcmp($b['day'], $a['day']));
    $cats = '';
    foreach (PJ_COST_CATS as $k => $label) {
        $cats .= '<option value="' . $k . '">' . e($label) . '</option>';
    }
    $h .= '<details class="panel lc-add" id="new"' . ($list ? '' : ' open') . '><summary><b>Thêm khoản chi</b></summary><form method="post" action="' . e(pj_url($id, 'costs')) . '">' . csrf_field() . '<input type="hidden" name="act" value="add">'
        . '<div class="pj-grid4"><label>Ngày chi<input type="date" name="spent_on" required value="' . e(pj_today()) . '"></label><label>Hạng mục<select name="cat">' . $cats . '</select></label>'
        . '<label>Số tiền<input name="amount" required inputmode="numeric" placeholder="1.500.000 hoặc 1,5tr"></label><label>Ghi chú<input name="note" maxlength="240" placeholder="Ví dụ: 5 bài content tháng 1"></label></div>'
        . '<p class="hint">Giá của từng backlink nhập ở tab Backlink &amp; tài sản, tự cộng vào đây; không cần nhập lại.</p><p class="lc-actions"><button class="btn">Thêm khoản chi</button></p></form></details>';
    $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Các khoản chi</h2><span class="hint">' . lc_n(count($list)) . ' khoản</span></div>';
    if ($list) {
        $h .= '<table class="pj-table"><thead><tr><th>Ngày</th><th>Hạng mục</th><th>Ghi chú</th><th class="num">Số tiền</th><th><span class="sr-only">Xóa</span></th></tr></thead><tbody>';
        foreach ($list as $c) {
            $h .= '<tr><td class="nowrap">' . e(pj_d($c['day'])) . '</td><td>' . e(PJ_COST_CATS[$c['cat']] ?? $c['cat']) . '</td>'
                . '<td class="urlcell">' . ($c['link'] ? '<span class="muted">Backlink:</span> <a href="' . e($c['note']) . '" target="_blank" rel="noopener noreferrer">' . e(short($c['note'], 70)) . ' ↗</a>' : e($c['note'])) . '</td>'
                . '<td class="num">' . e(pj_money($c['amount'])) . '</td><td>' . ($c['id'] ? '<form method="post" action="' . e(pj_url($id, 'costs')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="' . $c['id'] . '"><button class="textbtn danger" data-pj-confirm="Xóa khoản chi ' . e(pj_money($c['amount'])) . '?">Xóa</button></form>' : '<a class="textbtn" href="' . e(pj_url($id, 'links')) . '">Sửa ở Backlink</a>') . '</td></tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<p class="emptyline">Chưa có khoản chi nào.</p>';
    }
    $h .= '</section>';
    pj_render('Chi phí', $h, $p, 'costs');
}

function do_pj_costs(int $id): never
{
    own_project($id);
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'add') {
        $amt = pj_money_in($_POST['amount'] ?? '');
        $day = pj_date_in($_POST['spent_on'] ?? '');
        $cat = (string) ($_POST['cat'] ?? 'other');
        if (!$amt || !$day) {
            flash('Cần ngày chi và số tiền.', 'err');
        } else {
            q('INSERT INTO pj_costs (project_id, spent_on, cat, amount, note, created_at) VALUES (?,?,?,?,?,?)', [$id, $day, isset(PJ_COST_CATS[$cat]) ? $cat : 'other', $amt, short(trim((string) ($_POST['note'] ?? '')), 240), now()]);
            flash('Đã thêm khoản chi ' . pj_money($amt) . '.');
        }
    } elseif ($act === 'delete') {
        q('DELETE FROM pj_costs WHERE id = ? AND project_id = ?', [(int) ($_POST['id'] ?? 0), $id]);
        flash('Đã xóa khoản chi.');
    }
    redirect('/projects/' . $id . '/costs');
}

/* ---------- Backlink & tài sản ---------- */

function page_pj_links(int $id): void
{
    $p     = own_project($id);
    $site  = pj_site($p);
    $user  = require_login();
    $kind  = (string) ($_GET['k'] ?? '');
    $links = rows('SELECT * FROM pj_links WHERE project_id = ?' . (isset(PJ_LINK_KINDS[$kind]) ? ' AND kind = ?' : '') . ' ORDER BY COALESCE(placed_on, created_at) DESC, id DESC', isset(PJ_LINK_KINDS[$kind]) ? [$id, $kind] : [$id]);
    $all   = rows('SELECT kind, source FROM pj_links WHERE project_id = ?', [$id]);
    $chk   = pj_link_checks((int) $user['id'], array_column($links, 'url'));
    $vend  = [];
    foreach (rows('SELECT domain, price, metrics FROM pj_vendors WHERE user_id = ?', [$user['id']]) as $v) {
        $vend[$v['domain']] = $v;
    }
    $dupSrc = array_filter(array_count_values(array_column($all, 'source')), fn($n) => $n > 1);
    $kc     = array_count_values(array_column($all, 'kind'));
    $vc     = ['indexed' => 0, 'not' => 0, 'dead' => 0, 'none' => 0];
    foreach ($links as $l) {
        $v = $chk[$l['url_hash']]['verdict'] ?? '';
        $vc[$v === 'indexed' ? 'indexed' : ($v === '' || $v === 'pending' ? 'none' : (in_array($v, ['dead', 'redirect'], true) ? 'dead' : 'not'))]++;
    }
    [$spent] = pj_spend($id);
    $h = '<div class="kpis kpis-big"><div><span>Backlink của dự án</span><b>' . lc_n(count($all)) . '</b><small>' . lc_n(count(array_unique(array_column($all, 'source')))) . ' tên miền nguồn</small></div>'
        . '<div><span>Đã index</span><b class="goodnum">' . lc_n($vc['indexed']) . '</b><small>theo lần check gần nhất</small></div>'
        . '<div><span>Chưa index</span><b>' . lc_n($vc['not']) . '</b><small>' . lc_n($vc['dead']) . ' link chết hoặc chuyển hướng</small></div>'
        . '<div><span>Chưa check</span><b>' . lc_n($vc['none']) . '</b><small>tích chọn rồi bấm Check index</small></div>'
        . '<div><span>Chi cho backlink</span><b>' . e(pj_money_short((int) val('SELECT SUM(cost) FROM pj_links WHERE project_id = ?', [$id]))) . '</b><small>trên tổng chi ' . e(pj_money_short($spent)) . '</small></div></div>';
    if ($dupSrc) {
        $h .= '<div class="flash warn" role="status">Có ' . count($dupSrc) . ' tên miền nguồn đặt từ 2 link trở lên cho dự án này: ' . e(implode(', ', array_slice(array_keys($dupSrc), 0, 8))) . (count($dupSrc) > 8 ? '…' : '') . '. Nhiều link từ cùng một website thường kém hiệu quả hơn link từ website mới.</div>';
    }
    $seg = '<a href="' . e(pj_url($id, 'links')) . '"' . ($kind === '' ? ' class="on"' : '') . '>Tất cả <span>' . lc_n(count($all)) . '</span></a>';
    foreach (PJ_LINK_KINDS as $k => [$label]) {
        if (($kc[$k] ?? 0) > 0) {
            $seg .= '<a href="' . e(pj_url($id, 'links', ['k' => $k])) . '"' . ($kind === $k ? ' class="on"' : '') . '>' . e($label) . ' <span>' . lc_n($kc[$k]) . '</span></a>';
        }
    }
    $h .= '<div class="toolbar"><div class="seg-control">' . $seg . '</div><a class="btn quiet" href="' . e(pj_url(0, 'vendors')) . '">Kho site đặt link</a></div>';
    if ($links) {
        $h .= '<form method="post" action="' . e(pj_url($id, 'links')) . '">' . csrf_field() . '<div class="bulkbar"><span class="muted">Link đã chọn:</span>'
            . (lc_allowed($user) ? '<button class="btn quiet" name="act" value="check">' . icon('indexcheck') . 'Tạo lô Check link &amp; index</button>' : '')
            . '<button class="btn quiet" name="act" value="delete" data-pj-confirm="Xóa các link đã chọn khỏi dự án? Giá của chúng cũng bị trừ khỏi chi phí.">Xóa khỏi dự án</button></div>'
            . '<section class="panel flush"><table class="pj-table pj-ltable"><thead><tr><th class="tick"><input type="checkbox" data-checkall aria-label="Chọn tất cả"></th><th>Link</th><th>Loại</th><th>Anchor → trang đích</th><th class="num">Giá</th><th>Ngày đặt</th><th>Index</th></tr></thead><tbody>';
        foreach ($links as $l) {
            $c  = $chk[$l['url_hash']] ?? null;
            $vd = $vend[$l['source']] ?? null;
            $h .= '<tr><td class="tick"><input type="checkbox" name="ids[]" value="' . (int) $l['id'] . '" aria-label="Chọn ' . e($l['url']) . '"></td>'
                . '<td class="urlcell"><a href="' . e($l['url']) . '" target="_blank" rel="noopener noreferrer">' . e(short((string) $l['url'], 64)) . ' ↗</a><span>' . e($l['source']) . (isset($dupSrc[$l['source']]) ? ' · <b class="warn-text">' . $dupSrc[$l['source']] . ' link cùng nguồn</b>' : '') . ($vd && $vd['metrics'] !== '' ? ' · ' . e($vd['metrics']) : '') . '</span>'
                . ((string) $l['note'] !== '' ? '<span>' . e($l['note']) . '</span>' : '') . '</td>'
                . '<td>' . e(PJ_LINK_KINDS[$l['kind']][0] ?? $l['kind']) . '</td>'
                . '<td>' . ($l['anchor'] !== '' ? '<b>' . e($l['anchor']) . '</b>' : '<span class="muted">–</span>') . ($l['target_url'] !== '' ? '<small class="cellnote">→ ' . e(url_label((string) $l['target_url'], 50)) . '</small>' : '') . '</td>'
                . '<td class="num">' . ((int) $l['cost'] ? e(pj_money_short((int) $l['cost'])) : '<span class="muted">–</span>') . '</td>'
                . '<td class="nowrap">' . ($l['placed_on'] ? e(pj_d($l['placed_on'])) : '<span class="muted">–</span>') . '</td>'
                . '<td>' . ($c ? lc_vbadge((string) $c['verdict']) . '<small class="cellnote"><a href="' . e(url('/batches/' . $c['batch_id'])) . '">' . ($c['last_checked_at'] ? 'check ' . e(lc_dt($c['last_checked_at'], 'd/m')) : 'mở lô check') . '</a>' . ($c['link_found'] === null ? '' : ((int) $c['link_found'] === 1 ? ' · có link về site' : ' · <span class="pj-late">không thấy link về site</span>')) . '</small>' : '<span class="muted">Chưa check</span>') . '</td></tr>';
        }
        $h .= '</tbody></table></section></form>';
    }
    $kinds = '';
    foreach (PJ_LINK_KINDS as $k => [$label]) {
        $kinds .= '<option value="' . $k . '">' . e($label) . '</option>';
    }
    $h .= '<details class="panel lc-add" id="new"' . ($all ? '' : ' open') . '><summary><b>Thêm backlink đã đặt</b></summary><form method="post" action="' . e(pj_url($id, 'links')) . '">' . csrf_field() . '<input type="hidden" name="act" value="add">'
        . '<label>Mỗi dòng một link: <code>link bài | anchor | trang đích | giá</code> (chỉ link là bắt buộc)<textarea name="lines" rows="6" required spellcheck="false" placeholder="https://baonghean.vn/bai-viet.html | hút bể phốt nghệ an | ' . e($site ? 'https://' . $site['domain'] . '/' : 'https://…') . ' | 1,5tr"></textarea></label>'
        . '<div class="pj-grid3"><label>Loại<select name="kind">' . $kinds . '</select></label><label>Ngày đặt<input type="date" name="placed_on" value="' . e(pj_today()) . '"></label><label>Giá chung (dòng không ghi giá)<input name="cost" inputmode="numeric" placeholder="Để trống nếu dùng giá ở kho site"></label></div>'
        . '<p class="hint">Dòng không ghi giá thì lấy giá của tên miền nguồn trong Kho site đặt link (nếu có). Giá tự cộng vào tab Chi phí. Dán thẳng được từ Google Sheets (cột cách nhau bằng tab).</p><p class="lc-actions"><button class="btn">Thêm vào dự án</button></p></form></details>';

    // Tài sản của dự án
    $assets = rows('SELECT * FROM pj_assets WHERE project_id = ? ORDER BY kind, name', [$id]);
    $ak     = '';
    foreach (PJ_ASSET_KINDS as $k => $label) {
        $ak .= '<option value="' . $k . '">' . e($label) . '</option>';
    }
    $h .= '<section class="panel"><div class="panelhead"><h2>Tài sản của dự án</h2><span class="hint">Tài khoản social / entity, tên miền, hosting, tài liệu</span></div>';
    if ($assets) {
        $h .= '<table class="pj-mini"><tbody>';
        foreach ($assets as $a) {
            $h .= '<tr><td class="nowrap"><span class="badge muted">' . e(PJ_ASSET_KINDS[$a['kind']] ?? $a['kind']) . '</span></td><td><b>' . e($a['name']) . '</b>' . ($a['url'] !== '' ? '<small class="cellnote"><a href="' . e($a['url']) . '" target="_blank" rel="noopener noreferrer">' . e(short((string) $a['url'], 70)) . ' ↗</a></small>' : '') . ($a['note'] !== '' ? '<small class="cellnote">' . e($a['note']) . '</small>' : '') . '</td>'
                . '<td class="num"><form method="post" action="' . e(pj_url($id, 'links')) . '" class="pj-inline">' . csrf_field() . '<input type="hidden" name="act" value="asset_delete"><input type="hidden" name="id" value="' . (int) $a['id'] . '"><button class="textbtn danger" data-pj-confirm="Xóa “' . e($a['name']) . '” khỏi danh sách?">Xóa</button></form></td></tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<p class="muted">Chưa có tài sản nào.</p>';
    }
    $h .= '<details class="pj-gap"><summary class="textbtn">+ Thêm tài sản</summary><form method="post" action="' . e(pj_url($id, 'links')) . '">' . csrf_field() . '<input type="hidden" name="act" value="asset_add">'
        . '<div class="pj-grid3"><label>Loại<select name="kind">' . $ak . '</select></label><label>Tên<input name="name" required maxlength="180" placeholder="Ví dụ: Fanpage Hút bể phốt Nghệ An"></label><label>Link<input name="url" maxlength="690" placeholder="https://…" spellcheck="false"></label></div>'
        . '<label>Ghi chú<input name="note" maxlength="480" placeholder="Email quản lý, ngày gia hạn…"></label><p class="hint">Không ghi mật khẩu ở đây.</p><p class="lc-actions"><button class="btn quiet">Thêm</button></p></form></details></section>';
    pj_render('Backlink & tài sản', $h, $p, 'links');
}

/** Dòng "link | anchor | trang đích | giá" (cột cách nhau bằng | hoặc tab). */
function pj_link_line(string $line): ?array
{
    $parts = array_map('trim', preg_split('/\s*[|\t]\s*/u', trim($line)) ?: []);
    $url   = $parts[0] ?? '';
    $n     = $url !== '' ? lc_norm($url) : null;
    if (!$n) {
        return null;
    }
    $target = '';
    $anchor = '';
    $cost   = null;
    foreach (array_slice($parts, 1) as $x) {
        if ($x === '') {
            continue;
        }
        if (preg_match('#^https?://#i', $x)) {
            $target = short($x, 690);
        } elseif ($cost === null && preg_match('/^[\d.,\s]+(k|tr|triệu|m|đ|vnd)?$/iu', $x)) {
            $cost = pj_money_in($x);
        } elseif ($anchor === '') {
            $anchor = short($x, 240);
        }
    }
    return ['url' => short($n['url'], 690), 'hash' => $n['hash'], 'source' => pj_source($n['url']), 'anchor' => $anchor, 'target' => $target, 'cost' => $cost];
}

function do_pj_links(int $id): never
{
    $p    = own_project($id);
    $user = require_login();
    $act  = (string) ($_POST['act'] ?? '');
    switch ($act) {
        case 'add':
            $kind = (string) ($_POST['kind'] ?? 'other');
            $kind = isset(PJ_LINK_KINDS[$kind]) ? $kind : 'other';
            $day  = pj_date_in($_POST['placed_on'] ?? '');
            $def  = pj_money_in($_POST['cost'] ?? '');
            $have = array_flip(array_column(rows('SELECT url_hash FROM pj_links WHERE project_id = ?', [$id]), 'url_hash'));
            $vend = array_column(rows('SELECT domain, price FROM pj_vendors WHERE user_id = ?', [$user['id']]), 'price', 'domain');
            $add  = $dup = $bad = 0;
            foreach (preg_split('/\R/u', (string) ($_POST['lines'] ?? '')) ?: [] as $line) {
                if (trim($line) === '') {
                    continue;
                }
                $l = pj_link_line($line);
                if (!$l) {
                    $bad++;
                    continue;
                }
                if (isset($have[$l['hash']]) || count($have) >= PJ_MAX_LINKS) {
                    $dup++;
                    continue;
                }
                $cost = $l['cost'] ?? $def ?? (isset($vend[$l['source']]) ? (int) $vend[$l['source']] : 0);
                q('INSERT INTO pj_links (project_id, url, url_hash, source, kind, anchor, target_url, cost, placed_on, note, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$id, $l['url'], $l['hash'], $l['source'], $kind, $l['anchor'], $l['target'], (int) $cost, $day, '', now()]);
                $have[$l['hash']] = 1;
                $add++;
            }
            flash('Đã thêm ' . $add . ' link.' . ($dup ? ' ' . $dup . ' link đã có trong dự án.' : '') . ($bad ? ' Bỏ ' . $bad . ' dòng không có link hợp lệ.' : ''), $add ? 'ok' : 'err');
            break;
        case 'delete':
            $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
            if ($ids) {
                q('DELETE FROM pj_links WHERE project_id = ? AND id IN (' . implode(',', $ids) . ')', [$id]);
                flash('Đã xóa ' . count($ids) . ' link khỏi dự án.');
            }
            break;
        case 'check':
            if (!lc_allowed($user)) {
                flash('Tài khoản chưa được dùng Check link & index.', 'err');
                break;
            }
            $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
            $urls = $ids ? array_column(rows('SELECT url FROM pj_links WHERE project_id = ? AND id IN (' . implode(',', $ids) . ')', [$id]), 'url') : [];
            if (!$urls) {
                flash('Chưa chọn link nào.', 'err');
                break;
            }
            $site = pj_site($p);
            $mode = lc_cfg()['api_key'] !== '' ? 'ok' : 'none';
            [$parsed] = lc_parse_links(implode("\n", $urls));
            db()->beginTransaction();
            q('INSERT INTO lc_batches (user_id, kind, index_mode, name, client, target_domain, check_live, auto_recheck, created_at) VALUES (?,?,?,?,?,?,?,?,?)', [
                $user['id'], 'link', $mode, short('Dự án ' . $p['name'] . ' – backlink ' . lc_dt(now(), 'd/m/Y'), 150), short((string) $p['customer'], 110), $site ? $site['domain'] : null, 1, 0, now(),
            ]);
            $bid = (int) db()->lastInsertId();
            $n   = lc_add_links($bid, array_slice($parsed, 0, LC_MAX_LINKS));
            db()->commit();
            flash('Đã tạo lô check ' . $n . ' link' . ($mode === 'none' ? ' (chỉ check tình trạng link vì chưa có API key Serper)' : '') . '. Kết quả index tự hiện ở tab Backlink & tài sản của dự án.');
            redirect('/batches/' . $bid);
        case 'asset_add':
            $name = short(trim((string) ($_POST['name'] ?? '')), 180);
            $kind = (string) ($_POST['kind'] ?? 'other');
            $u    = trim((string) ($_POST['url'] ?? ''));
            if ($name !== '') {
                q('INSERT INTO pj_assets (project_id, kind, name, url, note, created_at) VALUES (?,?,?,?,?,?)', [$id, isset(PJ_ASSET_KINDS[$kind]) ? $kind : 'other', $name, preg_match('#^https?://#i', $u) ? short($u, 690) : '', short(trim((string) ($_POST['note'] ?? '')), 480), now()]);
                flash('Đã thêm tài sản.');
            }
            break;
        case 'asset_delete':
            q('DELETE FROM pj_assets WHERE id = ? AND project_id = ?', [(int) ($_POST['id'] ?? 0), $id]);
            flash('Đã xóa.');
            break;
    }
    redirect('/projects/' . $id . '/links');
}

/* ---------- Kho site đặt link (dùng chung mọi dự án) ---------- */

function page_pj_vendors(): void
{
    $user = require_login();
    $q    = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 80));
    $all  = rows('SELECT * FROM pj_vendors WHERE user_id = ? ORDER BY domain', [$user['id']]);
    if ($q !== '') {
        $fq  = fold($q);
        $all = array_filter($all, fn($v) => str_contains(fold($v['domain'] . ' ' . $v['note'] . ' ' . $v['metrics'] . ' ' . $v['contact']), $fq));
    }
    // Đã dùng cho dự án nào
    $used = [];
    foreach (rows('SELECT l.source, p.id, p.name, COUNT(*) n FROM pj_links l JOIN pj_projects p ON p.id = l.project_id WHERE p.user_id = ? GROUP BY l.source, p.id, p.name', [$user['id']]) as $r) {
        $used[$r['source']][] = $r;
    }
    $kinds = '';
    foreach (PJ_LINK_KINDS as $k => [$label]) {
        $kinds .= '<option value="' . $k . '">' . e($label) . '</option>';
    }
    $h = '<p class="hint lc-intro">Danh sách website bạn hay đặt link (báo, guest post, textlink…): giá, chỉ số, người liên hệ. Dùng chung cho mọi dự án; mỗi tên miền ghi rõ đã đặt link cho dự án nào để tránh đặt trùng. Khi thêm backlink vào dự án mà không ghi giá, tool lấy giá ở đây.</p>';
    $h .= '<div class="toolbar"><form method="get" action="' . e(pj_url(0, 'vendors')) . '" class="search" role="search"><input type="search" name="q" value="' . e($q) . '" placeholder="Tìm tên miền, ghi chú, chỉ số…" aria-label="Tìm trong kho"></form><span class="hint">' . lc_n(count($all)) . ' website</span></div>';
    $h .= '<section class="panel flush">';
    if ($all) {
        $h .= '<table class="pj-table"><thead><tr><th>Tên miền</th><th>Loại</th><th class="num">Giá</th><th>Chỉ số</th><th>Liên hệ · ghi chú</th><th>Đã dùng cho</th><th><span class="sr-only">Sửa</span></th></tr></thead><tbody>';
        foreach ($all as $v) {
            $u   = $used[$v['domain']] ?? [];
            $vid = (int) $v['id'];
            $h  .= '<tr><td><b>' . e($v['domain']) . '</b></td><td>' . e(PJ_LINK_KINDS[$v['kind']][0] ?? $v['kind']) . '</td><td class="num">' . e(pj_money_short($v['price'] === null ? null : (int) $v['price'])) . '</td>'
                . '<td>' . ($v['metrics'] !== '' ? e($v['metrics']) : '<span class="muted">–</span>') . '</td><td>' . e($v['contact']) . ($v['note'] !== '' ? '<small class="cellnote">' . e($v['note']) . '</small>' : '') . '</td>'
                . '<td>' . ($u ? implode('', array_map(fn($r) => '<small class="cellnote"><a href="' . e(pj_url((int) $r['id'], 'links')) . '">' . e($r['name']) . '</a> · ' . (int) $r['n'] . ' link</small>', $u)) : '<span class="muted">Chưa dùng</span>') . '</td>'
                . '<td><a class="textbtn" href="' . e(pj_url(0, 'vendors', ['edit' => $vid])) . '#ve-' . $vid . '" data-pj-toggle="ve-' . $vid . '">Sửa</a></td></tr>'
                . '<tr class="pj-editrow" id="ve-' . $vid . '"' . ((int) ($_GET['edit'] ?? 0) === $vid ? '' : ' hidden') . '><td colspan="7"><form method="post" action="' . e(pj_url(0, 'vendors')) . '">' . csrf_field() . '<input type="hidden" name="act" value="edit"><input type="hidden" name="id" value="' . $vid . '">'
                . '<div class="pj-grid4"><label>Loại<select name="kind">' . str_replace('value="' . $v['kind'] . '"', 'value="' . $v['kind'] . '" selected', $kinds) . '</select></label><label>Giá<input name="price" value="' . e($v['price'] === null ? '' : pj_money((int) $v['price'], false)) . '"></label>'
                . '<label>Chỉ số<input name="metrics" maxlength="180" value="' . e($v['metrics']) . '" placeholder="DR 45, traffic 20k"></label><label>Liên hệ<input name="contact" maxlength="180" value="' . e($v['contact']) . '"></label></div>'
                . '<label>Ghi chú<input name="note" maxlength="480" value="' . e($v['note']) . '"></label><p class="lc-actions"><button class="btn">Lưu</button> <button class="textbtn danger" name="act" value="delete" formnovalidate data-pj-confirm="Xóa ' . e($v['domain']) . ' khỏi kho?">Xóa khỏi kho</button></p></form></td></tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<p class="emptyline">' . ($q !== '' ? 'Không có website nào khớp “' . e($q) . '”.' : 'Kho đang trống. Dán danh sách ở dưới.') . '</p>';
    }
    $h .= '</section><details class="panel lc-add" id="new"' . ($all || $q !== '' ? '' : ' open') . '><summary><b>Thêm website vào kho</b></summary><form method="post" action="' . e(pj_url(0, 'vendors')) . '">' . csrf_field() . '<input type="hidden" name="act" value="add">'
        . '<label>Mỗi dòng một website: <code>tên miền | giá | chỉ số | liên hệ</code> (chỉ tên miền là bắt buộc)<textarea name="lines" rows="6" required spellcheck="false" placeholder="baonghean.vn | 3tr | DR 60 | anh Nam 09xx&#10;vnexpress.net | 25tr"></textarea></label>'
        . '<div class="pj-grid2"><label>Loại<select name="kind">' . $kinds . '</select></label></div><p class="hint">Tên miền đã có trong kho thì được cập nhật giá, chỉ số, liên hệ theo dòng mới (ô trống giữ nguyên).</p><p class="lc-actions"><button class="btn">Thêm vào kho</button></p></form></details>';
    render('Kho site đặt link', $h, ['nav' => 'projects', 'tool' => 'projects', 'crumbs' => [['Dự án SEO', '/projects']]]);
}

function do_pj_vendors(): never
{
    $user = require_login();
    $act  = (string) ($_POST['act'] ?? '');
    $kind = (string) ($_POST['kind'] ?? 'other');
    $kind = isset(PJ_LINK_KINDS[$kind]) ? $kind : 'other';
    if ($act === 'add') {
        $add = $upd = 0;
        foreach (preg_split('/\R/u', (string) ($_POST['lines'] ?? '')) ?: [] as $line) {
            $parts  = array_map('trim', preg_split('/\s*[|\t]\s*/u', trim($line)) ?: []);
            $domain = norm_domain($parts[0] ?? '');
            if ($domain === '') {
                continue;
            }
            $price = pj_money_in($parts[1] ?? '');
            $met   = short($parts[2] ?? '', 180);
            $con   = short($parts[3] ?? '', 180);
            $old   = row('SELECT * FROM pj_vendors WHERE user_id = ? AND domain = ?', [$user['id'], $domain]);
            if ($old) {
                q('UPDATE pj_vendors SET price = ?, metrics = ?, contact = ?, updated_at = ? WHERE id = ?', [$price ?? $old['price'], $met !== '' ? $met : $old['metrics'], $con !== '' ? $con : $old['contact'], now(), $old['id']]);
                $upd++;
            } else {
                q('INSERT INTO pj_vendors (user_id, domain, kind, price, contact, metrics, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)', [$user['id'], $domain, $kind, $price, $con, $met, '', now(), now()]);
                $add++;
            }
        }
        flash('Đã thêm ' . $add . ' website' . ($upd ? ', cập nhật ' . $upd . ' website đã có' : '') . '.', $add + $upd ? 'ok' : 'err');
    } elseif ($act === 'edit' || $act === 'delete') {
        $vid = (int) ($_POST['id'] ?? 0);
        if ($act === 'delete') {
            q('DELETE FROM pj_vendors WHERE id = ? AND user_id = ?', [$vid, $user['id']]);
            flash('Đã xóa khỏi kho.');
        } else {
            q('UPDATE pj_vendors SET kind = ?, price = ?, metrics = ?, contact = ?, note = ?, updated_at = ? WHERE id = ? AND user_id = ?', [$kind, pj_money_in($_POST['price'] ?? ''), short(trim((string) ($_POST['metrics'] ?? '')), 180),
                short(trim((string) ($_POST['contact'] ?? '')), 180), short(trim((string) ($_POST['note'] ?? '')), 480), now(), $vid, $user['id']]);
            flash('Đã lưu.');
        }
    }
    redirect('/projects/vendors');
}

/* ---------- Báo cáo gửi khách ---------- */

/** Khung bật / tắt link báo cáo (trang Thông tin dự án). */
function pj_report_panel(array $p): string
{
    $id  = (int) $p['id'];
    $tok = (string) ($p['report_token'] ?? '');
    $h   = '<section class="panel" id="report"><h2>Báo cáo gửi khách</h2><p class="hint">Link chỉ xem, không cần đăng nhập: kết quả từng giai đoạn so với mục tiêu, biểu đồ lượt nhấp, từ khóa, việc đã làm, content đã đăng, backlink đã đặt. <b>Không có chi phí.</b> Khách in ra PDF được.</p>';
    if ($tok !== '') {
        $link = url('/pr/' . $tok);
        $h   .= '<label>Link báo cáo<div class="copyrow"><input readonly id="pjrep" value="' . e($link) . '"><button type="button" class="btn quiet" data-copy="pjrep">Chép</button> <a class="btn quiet" href="' . e($link) . '" target="_blank" rel="noopener">Mở ↗</a></div></label>'
            . '<form method="post" action="' . e(pj_url($id, 'edit')) . '" class="pj-gap">' . csrf_field() . '<button class="btn quiet" name="act" value="report_new" data-pj-confirm="Tạo link mới? Link cũ đã gửi khách sẽ không mở được nữa.">Tạo link mới (thu hồi link cũ)</button> <button class="textbtn danger" name="act" value="report_off" data-pj-confirm="Tắt link báo cáo? Khách sẽ không mở được nữa.">Tắt link</button></form>';
    } else {
        $h .= '<form method="post" action="' . e(pj_url($id, 'edit')) . '" class="pj-gap">' . csrf_field() . '<button class="btn quiet" name="act" value="report_new">Tạo link báo cáo</button></form>';
    }
    return $h . '</section>';
}

function page_pj_report(string $token): void
{
    $p = row('SELECT * FROM pj_projects WHERE report_token = ?', [$token]);
    if (!$p) {
        http_response_code(404);
        render('Báo cáo không tồn tại', '<section class="panel empty"><h1>Báo cáo không tồn tại hoặc link đã bị thu hồi</h1><p>Hãy xin link mới từ người gửi báo cáo.</p></section>', ['public' => true]);
        return;
    }
    $id     = (int) $p['id'];
    $site   = pj_site($p);
    $phases = pj_phases($id);
    $sel    = (int) ($_GET['ph'] ?? 0);
    $ph     = null;
    foreach ($phases as $x) {
        if ((int) $x['id'] === $sel) {
            $ph = $x;
        }
    }
    $ph ??= pj_phase_now($phases) ?? ($phases ? end($phases) : null);
    $from = $ph ? (string) $ph['start_on'] : (string) ($p['start_on'] ?: pj_day_add(pj_today(), -90));
    $to   = $ph ? min((string) $ph['end_on'], pj_today()) : pj_today();

    $h = '<div class="reporthead"><div><h1>Báo cáo: ' . e($p['name']) . '</h1><p class="sub">' . ($site ? e($site['domain']) . ' · ' : '') . ($ph ? e($ph['name']) . ', ' . pj_phase_range($ph) : e(pj_d($from) . ' – ' . pj_d($to))) . '</p></div><button type="button" class="btn quiet noprint" onclick="window.print()">In hoặc lưu PDF</button></div>';
    if (count($phases) > 1) {
        $h .= '<nav class="seg-control noprint pj-repnav" aria-label="Giai đoạn">';
        foreach ($phases as $x) {
            $h .= '<a href="' . e(url('/pr/' . $token, ['ph' => (int) $x['id']])) . '"' . ($ph && (int) $x['id'] === (int) $ph['id'] ? ' class="on"' : '') . '>' . e($x['name']) . '</a>';
        }
        $h .= '</nav>';
    }
    if ($ph) {
        $h .= '<section class="panel"><h2>Kết quả so với mục tiêu</h2>' . ((string) $ph['note'] !== '' ? '<p class="pj-phnote">' . nl2br(e((string) $ph['note'])) . '</p>' : '') . (pj_phase_state($ph) === 'next' ? pj_phase_targets($ph) : pj_phase_table(pj_phase_metrics($p, $site, $ph), $ph, true))
            . (($aic = row("SELECT body FROM pj_ai WHERE project_id = ? AND kind = 'phase' AND ref_id = ? AND public = 1 ORDER BY id DESC LIMIT 1", [$id, $ph['id']])) ? '<div class="pj-repnote"><p class="paneltitle"><b>Nhận xét</b></p>' . ai_html((string) $aic['body']) . '</div>' : '')
            . '<p class="hint">Đầu kỳ: 28 ngày trước ngày bắt đầu (vị trí từ khóa: 7 ngày). ' . (pj_phase_state($ph) === 'done' ? 'Cuối kỳ: 28 ngày tới ngày kết thúc.' : 'Hiện tại: 28 ngày gần nhất có số liệu.') . ' Nguồn: Google Search Console.</p></section>';
    }
    if ($site && pj_has_gsc($site)) {
        $days = rows('SELECT day, clicks, impressions FROM gsc_days WHERE site_id = ? AND day BETWEEN ? AND ? ORDER BY day', [$site['id'], pj_day_add($from, -28), $to]);
        if (count($days) > 1) {
            $marks = [$from => 'Bắt đầu giai đoạn'];
            $h    .= '<section class="panel"><h2>Lượt nhấp và hiển thị từ Google</h2>' . pj_chart(array_map(fn($r) => [(string) $r['day'], (int) $r['clicks'], (int) $r['impressions']], $days), $marks, 'Lượt nhấp và hiển thị', 'Ngày bắt đầu giai đoạn') . '</section>';
        }
    }
    $kws = rows('SELECT * FROM pj_keywords WHERE project_id = ? AND pos IS NOT NULL ORDER BY pos LIMIT 50', [$id]);
    if ($kws) {
        $h .= '<section class="panel flush"><div class="panelhead pad"><h2>Từ khóa chính</h2><span class="hint">Vị trí trung bình 7 ngày gần nhất</span></div><table class="pj-table"><thead><tr><th>Từ khóa</th><th class="num">Vị trí</th><th class="num">Thay đổi 7 ngày</th><th class="num">Lượt nhấp 28 ngày</th></tr></thead><tbody>';
        foreach ($kws as $k) {
            $h .= '<tr><td>' . e($k['keyword']) . '</td><td class="num"><b>' . pj_pos_txt((float) $k['pos']) . '</b></td><td class="num">' . pj_pos_change((float) $k['pos'], $k['pos_prev'] === null ? null : (float) $k['pos_prev']) . '</td><td class="num">' . lc_n((int) $k['clicks28']) . '</td></tr>';
        }
        $h .= '</tbody></table></section>';
    }
    $done = rows("SELECT title, cat, done_at FROM pj_tasks WHERE project_id = ? AND status = 'done' AND done_at BETWEEN ? AND ? ORDER BY done_at", [$id, $from . ' 00:00:00', $to . ' 23:59:59']);
    $pub  = rows('SELECT title, url, published_on FROM pj_content WHERE project_id = ? AND published_on BETWEEN ? AND ? ORDER BY published_on', [$id, $from, $to]);
    $lnk  = rows('SELECT url, kind, anchor, placed_on FROM pj_links WHERE project_id = ? AND COALESCE(placed_on, created_at) BETWEEN ? AND ? ORDER BY COALESCE(placed_on, created_at)', [$id, $from, $to . ' 23:59:59']);
    $h   .= '<div class="cols2"><section class="panel grow2"><h2>Việc đã làm (' . count($done) . ')</h2>' . ($done ? '<ul class="pj-plain">' . implode('', array_map(fn($t) => '<li>' . e($t['title']) . ' <span class="muted">· ' . e(lc_dt($t['done_at'], 'd/m')) . '</span></li>', $done)) . '</ul>' : '<p class="muted">Chưa có.</p>') . '</section>'
        . '<section class="panel grow2"><h2>Bài đã đăng (' . count($pub) . ')</h2>' . ($pub ? '<ul class="pj-plain">' . implode('', array_map(fn($c) => '<li>' . ($c['url'] !== '' ? '<a href="' . e($c['url']) . '" target="_blank" rel="noopener noreferrer">' . e($c['title']) . '</a>' : e($c['title'])) . ' <span class="muted">· ' . e(pj_d($c['published_on'], 'd/m')) . '</span></li>', $pub)) . '</ul>' : '<p class="muted">Chưa có.</p>') . '</section></div>';
    if ($lnk) {
        $h .= '<section class="panel"><h2>Backlink đã đặt (' . count($lnk) . ')</h2><ul class="pj-plain">' . implode('', array_map(fn($l) => '<li><a href="' . e($l['url']) . '" target="_blank" rel="noopener noreferrer">' . e(short((string) $l['url'], 80)) . '</a> <span class="muted">· ' . e(PJ_LINK_KINDS[$l['kind']][0] ?? '') . ($l['anchor'] !== '' ? ' · ' . e($l['anchor']) : '') . '</span></li>', $lnk)) . '</ul></section>';
    }
    $h .= '<p class="hint reportfoot">Số liệu lượt nhấp, hiển thị và vị trí lấy từ Google Search Console của website, trễ 2–3 ngày. Báo cáo tạo lúc ' . e(lc_dt(now())) . ' (giờ Việt Nam).</p>';
    render('Báo cáo ' . $p['name'], $h, ['public' => true]);
}
