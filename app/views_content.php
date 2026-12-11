<?php
/** v0.22.0: trang Tối ưu content / Chấm điểm theo từ khóa (app/Content.php). */
declare(strict_types=1);

function co_run_row(int $id): array
{
    $user = require_login();
    $run  = row('SELECT * FROM co_runs WHERE id = ?', [$id]);
    if (!$run || ((int) $run['user_id'] !== (int) $user['id'] && !(int) $user['is_admin'])) {
        not_found();
    }
    return $run;
}

function page_content(): void
{
    $user = require_login();
    if (!lc_allowed($user)) {
        render('Tối ưu content', '<section class="panel empty"><h2>Bạn chưa được dùng công cụ này</h2><p>Công cụ hỏi Google qua Serper; quản trị viên bật quyền ở Cài đặt Serper.</p></section>', ['nav' => 'optimize']);
        return;
    }
    $c    = lc_cfg();
    $kw   = mb_substr(trim((string) ($_GET['kw'] ?? '')), 0, 180);
    $url  = mb_substr(trim((string) ($_GET['url'] ?? '')), 0, 690);
    $site = (int) ($_GET['site'] ?? 0);
    $h    = '<section class="panel"><h2>Phân tích theo top 10 Google</h2><form method="post" action="' . e(url('/content')) . '">' . csrf_field() . '<input type="hidden" name="site" value="' . $site . '">'
        . '<div class="lc-grid"><label>Từ khóa chính<input name="keyword" required maxlength="180" value="' . e($kw) . '" placeholder="vd. hút bể phốt vinh" autocomplete="off"></label>'
        . '<label>URL bài của bạn (để chấm điểm)<input name="url" type="url" maxlength="690" value="' . e($url) . '" placeholder="Để trống nếu đang viết bài mới" autocomplete="off" spellcheck="false"></label></div>'
        . '<div class="lc-grid"><label>Quốc gia (gl)<input name="gl" value="' . e($c['gl']) . '" maxlength="2" pattern="[A-Za-z]{2}"></label><label>Ngôn ngữ (hl)<input name="hl" value="' . e($c['hl']) . '" maxlength="5" pattern="[A-Za-z\-]{2,5}"></label></div>'
        . '<p class="lc-actions"><button class="btn">Phân tích</button> <span class="hint">Tốn 1 credit Serper. Công cụ đọc 10 trang đầu (không tính trang của bạn) trong khoảng 1 phút.</span></p></form>'
        . '<p class="hint">Có URL: chấm điểm 0–100 (từ khóa chính 30, cụm từ liên quan 45, độ dài 15, số mục H2 10) và chỉ ra cụm từ, câu hỏi còn thiếu. Không có URL: gợi ý độ dài, cụm từ, câu hỏi và dàn ý của các trang đầu để viết bài mới.</p></section>';
    $runs = rows('SELECT id, keyword, url, status, score, created_at FROM co_runs WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$user['id']]);
    if ($runs) {
        $h .= '<section class="panel flush"><table class="gi-table" data-sort-table><thead><tr><th data-sort="text">Từ khóa</th><th data-sort="text">URL</th><th class="num" data-sort="num">Điểm</th><th data-sort="text">Lúc</th></tr></thead><tbody>';
        foreach ($runs as $r) {
            $sc = $r['score'] === null ? null : (int) $r['score'];
            $h .= '<tr><td><a href="' . e(url('/content/' . $r['id'])) . '">' . e($r['keyword']) . '</a></td><td class="urlcell">' . ($r['url'] !== '' ? e(url_label($r['url'], 60)) : '<span class="muted">bài mới</span>') . '</td>'
                . '<td class="num" data-v="' . ($sc ?? -1) . '">' . ($r['status'] === 'run' ? '<span class="muted">đang chạy</span>' : ($r['status'] === 'error' ? '<span class="st bad">lỗi</span>' : ($sc === null ? '–' : '<span class="cwv cwv-' . ($sc >= 70 ? 'good' : ($sc >= 45 ? 'needs' : 'poor')) . '">' . $sc . '</span>'))) . '</td><td data-v="' . e($r['created_at']) . '">' . fmt_date($r['created_at']) . '</td></tr>';
        }
        $h .= '</tbody></table></section>';
    }
    render('Tối ưu content', $h, ['nav' => 'optimize', 'sub' => '<p class="sub">So bài với 10 trang đứng đầu Google: từ khóa chính, cụm từ liên quan, độ dài, câu hỏi, dàn ý.</p>']);
}

function do_content_create(): never
{
    $user = require_login();
    if (!lc_allowed($user)) {
        http_response_code(403);
        exit('Chưa được dùng công cụ này.');
    }
    $kw  = mb_substr(trim((string) ($_POST['keyword'] ?? '')), 0, 180);
    $url = trim((string) ($_POST['url'] ?? ''));
    if ($kw === '') {
        flash('Nhập từ khóa chính.', 'err');
        redirect('/content');
    }
    if ($url !== '' && (!preg_match('#^https?://#i', $url) || Http::clean($url) === '')) {
        flash('URL chưa đúng (cần có https://).', 'err');
        redirect('/content', ['kw' => $kw]);
    }
    $gl   = preg_match('/^[A-Za-z]{2}$/', (string) ($_POST['gl'] ?? '')) ? strtolower((string) $_POST['gl']) : 'vn';
    $hl   = preg_match('/^[A-Za-z\-]{2,5}$/', (string) ($_POST['hl'] ?? '')) ? strtolower((string) $_POST['hl']) : 'vi';
    $site = (int) ($_POST['site'] ?? 0);
    $site = $site && val('SELECT id FROM sites WHERE id = ? AND user_id = ?', [$site, $user['id']]) ? $site : null;
    q('INSERT INTO co_runs (user_id, site_id, keyword, url, gl, hl, status, created_at, data) VALUES (?,?,?,?,?,?,?,?,?)', [$user['id'], $site, $kw, $url !== '' ? Http::clean($url) : '', $gl, $hl, 'run', now(), '{}']);
    redirect('/content/' . db()->lastInsertId());
}

/** Một bước phân tích (trang báo cáo gọi lặp lại bằng fetch). */
function do_content_step(int $id): never
{
    $run = co_run_row($id);
    set_time_limit(60);
    [$done, $n, $all] = co_step($run);
    header('Content-Type: application/json');
    echo json_encode(['done' => $done, 'n' => $n, 'all' => $all]);
    exit;
}

function page_content_run(int $id): void
{
    $run = co_run_row($id);
    $d   = co_data($run);
    $h   = '<p class="crumb"><a href="' . e(url('/content')) . '">Tối ưu content</a> / ' . e($run['keyword']) . '</p>';
    if ($run['status'] === 'run') {
        $h .= '<div class="panel scan" id="co-run" data-step="' . e(url('/content/' . $id . '/step')) . '" data-csrf="' . e(csrf_token()) . '"><div class="scanhead"><b>Đang phân tích “' . e($run['keyword']) . '”</b><span id="co-text">Đang hỏi Google…</span></div><div class="bar"><span id="co-bar" style="width:3%"></span></div><p class="hint">Đọc lần lượt từng trang, mỗi trang vài giây. Đừng đóng trang này cho tới khi xong.</p></div>';
        render('Tối ưu content', $h, ['nav' => 'optimize', 'js' => 'content.js']);
        return;
    }
    if ($run['status'] === 'error') {
        $h .= '<section class="panel empty"><h2>Không phân tích được</h2><p>' . e((string) ($d['err'] ?? '')) . '</p><p><a class="btn quiet" href="' . e(url('/content', ['kw' => $run['keyword'], 'url' => $run['url']])) . '">Thử lại</a></p></section>';
        render('Tối ưu content', $h, ['nav' => 'optimize']);
        return;
    }
    $a    = $d['an'] ?? [];
    $mine = $d['mine'] ?? null;
    $head = '<section class="panel"><div class="panelhead"><h2>“' . e($run['keyword']) . '”</h2><span class="hint">' . fmt_date($run['created_at']) . ' · ' . e(strtoupper($run['gl'])) . ' / ' . e($run['hl']) . ' · đọc được ' . (int) ($a['n'] ?? 0) . ' / ' . count($d['serp']) . ' trang đối thủ</span></div>';
    if ($run['url'] !== '') {
        $head .= '<p class="urltitle"><a href="' . e($run['url']) . '" target="_blank" rel="noopener noreferrer">' . e($run['url']) . ' ↗</a>' . (isset($d['mypos']) ? ' <span class="chip ok">đang ở vị trí ' . (int) $d['mypos'] . ' trên Google</span>' : ' <span class="chip">chưa có trong top 10</span>') . '</p>';
    }
    if ($mine && !empty($mine['err'])) {
        $head .= '<p class="flash err">Không đọc được bài của bạn (' . e($mine['err']) . '); chỉ có phần gợi ý.</p>';
    }
    if (isset($a['score'])) {
        $sc    = (int) $a['score'];
        $head .= '<div class="co-score"><div class="big cwv-' . ($sc >= 70 ? 'good' : ($sc >= 45 ? 'needs' : 'poor')) . '"><b>' . $sc . '</b><span>/100</span></div><ul>';
        foreach ($a['parts'] as $label => [$got, $max]) {
            $head .= '<li><span>' . e($label) . '</span><i><em style="width:' . (int) round(100 * $got / max(1, $max)) . '%"></em></i><b>' . $got . '/' . $max . '</b></li>';
        }
        $head .= '</ul></div>';
    }
    $h .= $head . '</section>';
    if (!($a['n'] ?? 0)) {
        $h .= '<section class="panel empty"><p>Không đọc được trang đối thủ nào (có thể bị chặn). Thử lại sau hoặc đổi từ khóa.</p></section>';
        render('Tối ưu content', $h, ['nav' => 'optimize']);
        return;
    }
    // Từ khóa chính + độ dài
    $h .= '<div class="gx-cols2"><section class="panel"><h2>Từ khóa chính</h2>';
    if (isset($a['place'])) {
        $h .= '<ul class="co-checks">';
        foreach ($a['place'] as [$ok, , $label]) {
            $h .= '<li class="' . ($ok ? 'ok' : 'no') . '">' . ($ok ? '✓' : '✗') . ' ' . e($label) . '</li>';
        }
        $h .= '</ul><p class="hint">Từ khóa xuất hiện ' . (int) $a['kwcount'] . ' lần trong bài (trang đối thủ, trung vị: ' . (int) $a['kwcomp'] . ' lần). Viết tự nhiên, không cần nhồi thêm nếu đã có ở title, H1 và đoạn đầu.</p>';
    } else {
        $h .= '<p>Đặt từ khóa trong title, H1, 100 từ đầu, ít nhất một H2, meta description và đường dẫn URL.</p>';
    }
    $w  = $a['words'];
    $h .= '</section><section class="panel"><h2>Độ dài và cấu trúc</h2><ul class="co-checks"><li>Đối thủ: <b>' . gx_n($w['median']) . '</b> từ (trung vị, từ ' . gx_n($w['min']) . ' tới ' . gx_n($w['max']) . ')' . ($w['mine'] !== null ? ' · bài của bạn: <b>' . gx_n((int) $w['mine']) . '</b>' : '') . '</li>'
        . '<li>Số mục H2: đối thủ <b>' . (int) $a['h2']['median'] . '</b>' . ($a['h2']['mine'] !== null ? ' · bài của bạn: <b>' . (int) $a['h2']['mine'] . '</b>' : '') . '</li></ul>'
        . '<p class="hint">Độ dài chỉ để tham khảo: Google không chấm theo số từ; bài cần đủ ý để trả lời người tìm. Nếu bài ngắn hơn nhiều, thường là đang thiếu ý mà đối thủ có (xem cụm từ và câu hỏi bên dưới).</p></section></div>';
    // Cụm từ
    if ($a['terms']) {
        $h .= '<section class="panel flush"><div class="panelhead padded"><h2>Cụm từ đối thủ hay dùng</h2><span class="hint">Cụm xuất hiện ở ít nhất 30% số trang đối thủ; đỏ = bài của bạn chưa có</span></div><table class="gi-table" data-sort-table><thead><tr><th data-sort="text">Cụm từ (bỏ dấu)</th><th class="num" data-sort="num">Số trang đối thủ có</th><th class="num" data-sort="num">Số lần / trang (trung vị)</th>' . ($mine && empty($mine['err']) ? '<th class="num" data-sort="num">Bài của bạn</th>' : '') . '</tr></thead><tbody>';
        foreach ($a['terms'] as $t => $x) {
            $h .= '<tr><td>' . e((string) $t) . '</td><td class="num" data-v="' . $x['df'] . '">' . $x['df'] . '/' . (int) $a['n'] . '</td><td class="num" data-v="' . $x['avg'] . '">' . $x['avg'] . '</td>'
                . ($mine && empty($mine['err']) ? '<td class="num" data-v="' . $x['mine'] . '">' . ($x['mine'] ? $x['mine'] : '<b class="bad-text">0</b>') . '</td>' : '') . '</tr>';
        }
        $h .= '</tbody></table><p class="hint padded">Không cần đưa đủ mọi cụm: chọn cụm đúng ý bài, viết thành đoạn trả lời cụ thể. Cụm hiện không dấu vì công cụ so sánh sau khi bỏ dấu.</p></section>';
    }
    // Câu hỏi
    if ($a['asks']) {
        $h .= '<section class="panel"><h2>Câu hỏi đối thủ đang trả lời</h2><ul class="co-asks">';
        foreach ($a['asks'] as $q) {
            $h .= '<li>' . e($q) . '</li>';
        }
        $h .= '</ul><p class="hint">Lấy từ tiêu đề H2 / H3 dạng câu hỏi của các trang đầu. Câu nào bài của bạn chưa trả lời thì thêm một mục ngắn.</p></section>';
    }
    // Dàn ý
    $h .= '<section class="panel"><h2>Dàn ý của các trang đầu</h2><div class="co-outlines">';
    foreach ($a['outlines'] as $i => $o) {
        $h .= '<details' . ($i === 0 ? ' open' : '') . '><summary><b>' . e(short((string) $o['title'], 90)) . '</b> <span class="muted">' . gx_n((int) $o['words']) . ' từ · ' . e(url_label((string) $o['url'], 50)) . '</span></summary><ul>';
        foreach ($o['heads'] as [$tag, $t]) {
            $h .= '<li class="' . e($tag) . '">' . e($t) . '</li>';
        }
        $h .= '</ul></details>';
    }
    $h .= '</div></section>';
    // Trang đã đọc
    $h .= '<section class="panel"><details><summary>Các trang đã đọc (' . count($d['serp']) . ')</summary><ol class="co-serp">';
    foreach ($d['serp'] as $u) {
        $p  = $d['pages'][$u] ?? null;
        $h .= '<li><a href="' . e($u) . '" target="_blank" rel="noopener noreferrer nofollow">' . e(url_label($u, 80)) . '</a> <span class="muted">' . ($p === null ? 'chưa đọc' : (!empty($p['err']) ? 'không đọc được: ' . e($p['err']) : gx_n((int) $p['words']) . ' từ' . ((int) $p['words'] < 150 ? ' (quá ngắn, không tính)' : ''))) . '</span></li>';
    }
    $h .= '</ol></details></section>';
    render('Tối ưu content', $h, ['nav' => 'optimize', 'actions' => '<a class="btn quiet" href="' . e(url('/content', ['kw' => $run['keyword'], 'url' => $run['url']])) . '">' . icon('refresh') . 'Phân tích lại</a>']);
}
