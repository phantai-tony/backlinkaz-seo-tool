<?php
/**
 * Trợ lý AI cho Dự án SEO (v0.35.0): gọi Claude (Messages API của Anthropic) bằng API key quản trị viên dán ở
 * Cài đặt AI. Ba việc, chỉ chạy khi người dùng bấm: nhận xét kết quả một giai đoạn (đưa được vào báo cáo khách),
 * gợi ý việc nên làm tiếp (thêm thẳng vào Việc cần làm), dàn ý bài từ một mục content.
 * Chỉ gửi số liệu đã tổng hợp của dự án (chỉ số, từ khóa, tiêu đề bài, tiêu đề trang của đối thủ), không gửi khóa hay mật khẩu.
 * Có trần số token mỗi tháng; tới trần thì không gọi nữa tới tháng sau.
 * Bảng (APP_SCHEMA 37): pj_ai.
 */
declare(strict_types=1);

const AI_MODELS = [
    'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (cân bằng, mặc định)',
    'claude-haiku-5-5'  => 'Claude Haiku 5.5 (nhanh, rẻ nhất)',
    'claude-opus-5-5'   => 'Claude Opus 5.5 (mạnh nhất, đắt nhất)',
];

function ai_schema(string $pk, string $tail): array
{
    $big = str_contains($tail, 'InnoDB') ? 'MEDIUMTEXT' : 'TEXT';
    return ["CREATE TABLE IF NOT EXISTS pj_ai (
        id $pk, project_id BIGINT NOT NULL, kind VARCHAR(10) NOT NULL, ref_id BIGINT NULL, model VARCHAR(60) NOT NULL DEFAULT '',
        tokens_in INT NOT NULL DEFAULT 0, tokens_out INT NOT NULL DEFAULT 0, body $big, public TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL)$tail"];
}

function ai_indexes(): array
{
    return ['pj_ai_proj' => 'CREATE INDEX pj_ai_proj ON pj_ai (project_id, kind, id)'];
}

function ai_key(): string
{
    $v = setting('ai_key');
    return $v !== '' ? secret_open($v) : '';
}

function ai_enabled(): bool
{
    return ai_key() !== '';
}

function ai_model(): string
{
    $m = setting('ai_model', 'claude-sonnet-5-5');
    return isset(AI_MODELS[$m]) ? $m : 'claude-sonnet-5-5';
}

function ai_cap(): int
{
    return max(0, (int) setting('ai_cap', '2000000'));
}

function ai_used(): int
{
    return (int) gm_meta('ai:tokens:' . substr(pj_today(), 0, 7));
}

/**
 * Một lần gọi Messages API. Trả về [chữ trả lời, token vào, token ra, lỗi].
 * Khóa chỉ nằm trong header; câu lỗi không chứa khóa.
 */
function ai_call(string $system, string $user, int $maxTokens = 1800): array
{
    if (!ai_enabled()) {
        return ['', 0, 0, 'Chưa có API key của Claude (Cài đặt AI).'];
    }
    if (ai_used() >= ai_cap()) {
        return ['', 0, 0, 'Đã dùng hết ' . lc_n(ai_cap()) . ' token của tháng (Cài đặt AI).'];
    }
    @set_time_limit(180);
    $ch = curl_init(rtrim((string) cfg('anthropic_base', 'https://api.anthropic.com'), '/') . '/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 150,
        CURLOPT_HTTPHEADER     => ['x-api-key: ' . ai_key(), 'anthropic-version: 2023-06-01', 'content-type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode(['model' => ai_model(), 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $user]]], JSON_UNESCAPED_UNICODE),
    ]);
    $res  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $j = is_string($res) ? json_decode($res, true) : null;
    if ($code !== 200 || !is_array($j)) {
        $msg = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
        return ['', 0, 0, $code ? 'Claude API trả HTTP ' . $code . ($msg !== '' ? ': ' . short($msg, 200) : '') : 'Không kết nối được Claude API.'];
    }
    $text = '';
    foreach ((array) ($j['content'] ?? []) as $c) {
        if (($c['type'] ?? '') === 'text') {
            $text .= (string) $c['text'];
        }
    }
    $in  = (int) ($j['usage']['input_tokens'] ?? 0);
    $out = (int) ($j['usage']['output_tokens'] ?? 0);
    $k   = 'ai:tokens:' . substr(pj_today(), 0, 7);
    gm_meta_set($k, (string) ((int) gm_meta($k) + $in + $out));
    return [trim($text), $in, $out, ''];
}

const AI_SYSTEM = 'Bạn là chuyên gia SEO làm việc cho công ty dịch vụ SEO BacklinkAZ ở Việt Nam. Trả lời bằng tiếng Việt, ngắn gọn, cụ thể, '
    . 'chỉ dựa trên số liệu được cung cấp. Không bịa số liệu, không đoán số không có trong dữ liệu; số nào thiếu thì nói là chưa có. '
    . 'Không dùng markdown phức tạp: chỉ dùng đoạn văn ngắn và gạch đầu dòng bắt đầu bằng "- ".';

/** Số liệu tóm tắt của dự án gửi cho Claude (chữ thường, không có khóa hay thông tin đăng nhập). */
function ai_context(array $p, ?array $ph = null): string
{
    $site = pj_site($p);
    $id   = (int) $p['id'];
    $L    = ['Dự án: ' . $p['name'] . ($site ? ' · website ' . $site['domain'] : '') . ($p['customer'] !== '' ? ' · khách ' . $p['customer'] : '')];
    if ((string) $p['goal'] !== '') {
        $L[] = 'Mục tiêu dự án: ' . $p['goal'];
    }
    if ($site && ($g = pj_gsc_totals((int) $site['id']))) {
        $L[] = sprintf('Search Console 28 ngày tới %s: %d lượt nhấp (28 ngày trước: %d), %d lượt hiển thị (trước: %d), vị trí TB %.1f (trước: %s).',
            pj_d($g['last']), $g['cur']['clicks'], $g['prev']['clicks'], $g['cur']['impressions'], $g['prev']['impressions'], (float) $g['cur']['position'], $g['prev']['position'] === null ? 'chưa có' : number_format((float) $g['prev']['position'], 1));
    }
    if ($ph) {
        $L[] = 'Giai đoạn: ' . $ph['name'] . ' (' . pj_d($ph['start_on']) . ' – ' . pj_d($ph['end_on']) . ')' . ((string) $ph['note'] !== '' ? '. Trọng tâm: ' . $ph['note'] : '');
        foreach (pj_phase_metrics($p, $site, $ph) as $m) {
            [$label, $a, $b, $t] = $m;
            $L[] = '- ' . $label . ': đầu kỳ ' . ($a === null ? '–' : (is_float($a) ? number_format($a, 1) : $a)) . ', hiện tại ' . ($b === null ? '–' : (is_float($b) ? number_format($b, 1) : $b)) . ', mục tiêu ' . ($t ?? 'chưa đặt');
        }
    }
    $kws = rows('SELECT keyword, pos, pos_prev, impr28, clicks28, serp_pos FROM pj_keywords WHERE project_id = ? ORDER BY impr28 DESC LIMIT 40', [$id]);
    if ($kws) {
        $L[] = 'Từ khóa theo dõi (vị trí TB 7 ngày / 7 ngày trước / hiển thị 28 ngày / nhấp 28 ngày / vị trí thật Google nếu có):';
        foreach ($kws as $k) {
            $L[] = '- ' . $k['keyword'] . ': ' . ($k['pos'] === null ? 'chưa có hiển thị' : number_format((float) $k['pos'], 1)) . ' / ' . ($k['pos_prev'] === null ? '–' : number_format((float) $k['pos_prev'], 1)) . ' / ' . (int) $k['impr28'] . ' / ' . (int) $k['clicks28'] . ($k['serp_pos'] !== null ? ' / #' . (int) $k['serp_pos'] : '');
        }
    }
    $items = rows("SELECT title, keyword, url, status, published_on FROM pj_content WHERE project_id = ? ORDER BY id DESC LIMIT 40", [$id]);
    if ($items) {
        $m   = pj_content_metrics($site, $items);
        $L[] = 'Content (tiêu đề | trạng thái | lượt nhấp 28 ngày so với 28 ngày trước):';
        foreach ($items as $c) {
            $gs  = $c['url'] !== '' ? ($m[gd_hash((string) $c['url'])]['gsc'] ?? null) : null;
            $L[] = '- ' . $c['title'] . ' | ' . (PJ_CONTENT[$c['status']][0] ?? $c['status']) . ($gs ? ' | ' . (int) $gs['clicks'] . ' (trước ' . (int) $gs['clicks_prev'] . ')' : '');
        }
    }
    $tasks = rows("SELECT title, status, due_on FROM pj_tasks WHERE project_id = ? AND (status <> 'done' OR done_at >= ?) ORDER BY id DESC LIMIT 30", [$id, gmdate('Y-m-d H:i:s', time() - 45 * 86400)]);
    if ($tasks) {
        $L[] = 'Việc (45 ngày gần đây và việc chưa xong):';
        foreach ($tasks as $t) {
            $L[] = '- ' . $t['title'] . ' [' . (PJ_TASK_STATUS[$t['status']] ?? $t['status']) . ($t['due_on'] ? ', hạn ' . pj_d($t['due_on']) : '') . ']';
        }
    }
    $links = (int) val('SELECT COUNT(*) FROM pj_links WHERE project_id = ?', [$id]);
    if ($links) {
        $L[] = 'Backlink đã đặt: ' . $links . ' link từ ' . (int) val('SELECT COUNT(DISTINCT source) FROM pj_links WHERE project_id = ?', [$id]) . ' tên miền.';
    }
    $gap = pj_content_gap($p, 15);
    if ($gap) {
        $L[] = 'Chủ đề đối thủ có mà website chưa có:';
        foreach ($gap as $g) {
            $L[] = '- ' . $g['topic'] . ' (' . count($g['comps']) . ' đối thủ)';
        }
    }
    return implode("\n", $L);
}

/** Nhận xét kết quả một giai đoạn. Trả về [id bản ghi, lỗi]. */
function ai_phase_comment(array $p, array $ph): array
{
    $prompt = ai_context($p, $ph) . "\n\nViết nhận xét kết quả giai đoạn trên để gửi khách hàng (khoảng 150–250 chữ): 1 đoạn tóm tắt kết quả so với mục tiêu, "
        . "rồi 3–5 gạch đầu dòng: điểm tốt, điểm chưa đạt và lý do có thể (chỉ nêu lý do có cơ sở trong số liệu), việc sẽ làm ở giai đoạn sau. Giọng chuyên nghiệp, dễ hiểu với chủ doanh nghiệp.";
    return ai_store($p, 'phase', (int) $ph['id'], AI_SYSTEM, $prompt, 1200);
}

/** Gợi ý việc nên làm tiếp (JSON để thêm vào Việc cần làm). Trả về [id bản ghi, lỗi]. */
function ai_next_steps(array $p): array
{
    $prompt = ai_context($p) . "\n\nĐề xuất tối đa 8 việc SEO nên làm tiếp cho dự án này, ưu tiên việc tác động nhanh nhất tới lượt nhấp và thứ hạng "
        . '(ví dụ: từ khóa ở vị trí 8–20, bài đang giảm lượt nhấp, chủ đề đối thủ có mà website chưa có, việc đang trễ). '
        . 'Chỉ trả về một mảng JSON, không thêm chữ nào khác, mỗi phần tử có dạng {"title": "việc cần làm, tối đa 120 ký tự", "why": "lý do dựa trên số liệu, tối đa 200 ký tự", "cat": "tech|onpage|content|backlink|report|other", "prio": 1|2|3}.';
    return ai_store($p, 'next', null, AI_SYSTEM, $prompt, 1800);
}

/** Dàn ý bài cho một mục content. Trả về [id bản ghi, lỗi]. */
function ai_outline(array $p, array $c): array
{
    $comp = [];
    foreach (pj_tokens($c['title'] . ' ' . $c['keyword']) ? rows('SELECT g.title, g.topic, g.url FROM pj_comp_pages g JOIN pj_comps x ON x.id = g.comp_id WHERE x.project_id = ? AND g.gone = 0 ORDER BY g.id DESC LIMIT 2000', [$p['id']]) : [] as $g) {
        $t = (string) ($g['title'] ?: $g['topic']);
        if (count(array_intersect(pj_tokens($t), pj_tokens($c['title'] . ' ' . $c['keyword']))) >= 2) {
            $comp[] = '- ' . $t . ' (' . $g['url'] . ')';
        }
    }
    $site   = pj_site($p);
    $prompt = 'Website: ' . ($site['domain'] ?? '') . "\nBài cần viết: " . $c['title'] . "\nTừ khóa chính: " . ($c['keyword'] !== '' ? $c['keyword'] : 'chưa có') . ((string) $c['note'] !== '' ? "\nGhi chú: " . $c['note'] : '')
        . ($comp ? "\nBài cùng chủ đề của đối thủ:\n" . implode("\n", array_slice($comp, 0, 10)) : '')
        . "\n\nLập dàn ý bài chuẩn SEO, hữu ích cho người đọc thật: đề xuất title (dưới 60 ký tự) và meta description (dưới 155 ký tự), H1, các H2/H3 theo ý định tìm kiếm, "
        . 'ý chính cần có ở mỗi phần, câu hỏi thường gặp nên trả lời, gợi ý link nội bộ (dạng mô tả trang nên trỏ tới). Không viết bài hoàn chỉnh.';
    return ai_store($p, 'outline', (int) $c['id'], AI_SYSTEM, $prompt, 2000);
}

function ai_store(array $p, string $kind, ?int $ref, string $system, string $prompt, int $max): array
{
    [$text, $in, $out, $err] = ai_call($system, $prompt, $max);
    if ($err !== '') {
        return [0, $err];
    }
    q('INSERT INTO pj_ai (project_id, kind, ref_id, model, tokens_in, tokens_out, body, created_at) VALUES (?,?,?,?,?,?,?,?)', [$p['id'], $kind, $ref, ai_model(), $in, $out, $text, now()]);
    return [(int) db()->lastInsertId(), ''];
}

/** Các việc gợi ý đọc từ câu trả lời JSON (bỏ qua phần không đọc được). */
function ai_parse_steps(string $body): array
{
    $s = strpos($body, '[');
    $e = strrpos($body, ']');
    $j = $s !== false && $e !== false ? json_decode(substr($body, $s, $e - $s + 1), true) : null;
    $out = [];
    foreach (is_array($j) ? $j : [] as $x) {
        if (is_array($x) && trim((string) ($x['title'] ?? '')) !== '') {
            $cat   = (string) ($x['cat'] ?? 'other');
            $out[] = ['title' => short(trim((string) $x['title']), 240), 'why' => short(trim((string) ($x['why'] ?? '')), 400), 'cat' => isset(PJ_TASK_CATS[$cat]) ? $cat : 'other', 'prio' => in_array((int) ($x['prio'] ?? 2), [1, 2, 3], true) ? (int) $x['prio'] : 2];
        }
    }
    return $out;
}

/** Chữ trả lời của Claude thành HTML an toàn (đoạn văn, gạch đầu dòng, chữ đậm **…**, tiêu đề #). */
function ai_html(string $t): string
{
    $out  = '';
    $list = false;
    foreach (preg_split('/\R/u', trim($t)) ?: [] as $line) {
        $l = trim($line);
        $x = e($l);
        $x = (string) preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', $x);
        if (preg_match('/^[-*•]\s+(.*)$/u', $x, $m)) {
            $out .= ($list ? '' : '<ul class="pj-plain">') . '<li>' . $m[1] . '</li>';
            $list = true;
            continue;
        }
        if ($list) {
            $out .= '</ul>';
            $list = false;
        }
        if ($l === '') {
            continue;
        }
        $out .= preg_match('/^#{1,4}\s+(.*)$/u', $x, $m) ? '<p class="pj-aih"><b>' . $m[1] . '</b></p>' : '<p>' . $x . '</p>';
    }
    return '<div class="pj-ai">' . $out . ($list ? '</ul>' : '') . '</div>';
}
