<?php
/**
 * Cảnh báo qua Telegram (v0.33.0): một bot riêng của công cụ gửi bản tóm tắt mỗi sáng cho từng dự án SEO:
 * việc quá hạn / hôm nay, từ khóa tụt hạng hoặc rơi khỏi top 10, bài đã đăng chưa index, backlink chết hoặc mất link,
 * lượt nhấp giảm mạnh. Khóa bot (token) do quản trị viên dán ở Cài đặt Telegram, mã hóa khi lưu.
 * Không dùng webhook: công cụ chỉ gửi tin (sendMessage) và đọc tin nhắn gần đây của bot (getUpdates) để tìm chat id.
 */
declare(strict_types=1);

const TG_TYPES = [
    'tasks'  => 'Việc quá hạn và việc hôm nay',
    'rank'   => 'Từ khóa rơi khỏi top 10, tụt từ 5 bậc, mới vào top 10',
    'index'  => 'Bài đã đăng mà Google chưa index',
    'links'  => 'Backlink chết, chuyển hướng hoặc mất link về website',
    'clicks' => 'Lượt nhấp 7 ngày giảm từ 30% so với 7 ngày trước',
    'comps'  => 'Đối thủ đăng bài mới',
];

function tg_base(): string
{
    return rtrim((string) cfg('telegram_base', 'https://api.telegram.org'), '/');
}

function tg_token(): string
{
    $v = setting('tg_token');
    return $v !== '' ? secret_open($v) : '';
}

function tg_enabled(): bool
{
    return tg_token() !== '';
}

/** Gọi Bot API. Trả về [mã HTTP, câu trả lời JSON]. Khóa bot chỉ nằm trong địa chỉ gọi, không ghi vào nhật ký. */
function tg_call(string $method, array $params = []): array
{
    $ch = curl_init(tg_base() . '/bot' . tg_token() . '/' . $method);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($params, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $res    = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $json = is_string($res) ? json_decode($res, true) : null;
    return [$status, is_array($json) ? $json : []];
}

/** Gửi một tin (HTML của Telegram, tối đa 4.000 ký tự). Trả về chuỗi rỗng khi được, câu lỗi khi không. */
function tg_send(string $chat, string $html): string
{
    if (!tg_enabled() || $chat === '') {
        return 'Chưa có bot hoặc chat id.';
    }
    if (mb_strlen($html) > 4000) {
        $html = mb_substr($html, 0, 3990) . "\n…";
        $html = (string) preg_replace('/<[^>]*$/u', '', $html); // không để thẻ bị cắt dở
    }
    [$st, $j] = tg_call('sendMessage', ['chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]);
    return $st === 200 && !empty($j['ok']) ? '' : 'Telegram trả HTTP ' . $st . (isset($j['description']) ? ': ' . short((string) $j['description'], 160) : '');
}

/** Các cuộc trò chuyện gần đây của bot (người, nhóm đã nhắn cho bot): [chat id => tên]. */
function tg_recent_chats(): array
{
    [$st, $j] = tg_call('getUpdates', ['limit' => 100, 'allowed_updates' => ['message', 'my_chat_member', 'channel_post']]);
    $out = [];
    foreach (($st === 200 ? ($j['result'] ?? []) : []) as $u) {
        $c = $u['message']['chat'] ?? $u['my_chat_member']['chat'] ?? $u['channel_post']['chat'] ?? null;
        if (is_array($c) && isset($c['id'])) {
            $name = trim((string) ($c['title'] ?? (($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')))) ?: (string) ($c['username'] ?? '');
            $out[(string) $c['id']] = $name . ' (' . ($c['type'] ?? '') . ')';
        }
    }
    return $out;
}

/** Chat nhận tin của một dự án: chat riêng của dự án, hoặc chat mặc định ở Cài đặt Telegram. */
function tg_chat_for(array $p): string
{
    $c = trim((string) ($p['tg_chat'] ?? ''));
    return $c !== '' ? $c : trim(setting('tg_chat'));
}

function tg_types_for(array $p): array
{
    $t = (string) ($p['tg_types'] ?? '');
    return $t === '' ? array_keys(TG_TYPES) : array_values(array_intersect(explode(',', $t), array_keys(TG_TYPES)));
}

function tg_e(string $s): string
{
    return htmlspecialchars($s, ENT_NOQUOTES, 'UTF-8');
}

/**
 * Bản tóm tắt của một dự án, hoặc chuỗi rỗng khi không có gì cần chú ý. $mark: ghi nhận những mục đã báo
 * (bài chưa index, backlink hỏng, bài mới của đối thủ chỉ báo một lần).
 */
function tg_digest(array $p, bool $mark = true): string
{
    $id    = (int) $p['id'];
    $types = array_flip(tg_types_for($p));
    $today = pj_today();
    $parts = [];
    $seenK = 'tg:seen:' . $id;
    $seen  = json_decode((string) gm_meta($seenK), true);
    $seen  = is_array($seen) ? $seen : [];
    $now   = [];

    if (isset($types['tasks'])) {
        $late = rows("SELECT title, due_on FROM pj_tasks WHERE project_id = ? AND status <> 'done' AND due_on < ? ORDER BY due_on LIMIT 8", [$id, $today]);
        $tday = rows("SELECT title FROM pj_tasks WHERE project_id = ? AND status <> 'done' AND due_on = ? ORDER BY prio LIMIT 8", [$id, $today]);
        if ($late || $tday) {
            $s = '<b>Việc</b>';
            foreach ($late as $t) {
                $s .= "\n• Quá hạn " . pj_days_between((string) $t['due_on'], $today) . ' ngày: ' . tg_e((string) $t['title']);
            }
            foreach ($tday as $t) {
                $s .= "\n• Hôm nay: " . tg_e((string) $t['title']);
            }
            $parts[] = $s;
        }
    }
    if (isset($types['rank'])) {
        $out = $drop = $in = [];
        foreach (rows('SELECT keyword, pos, pos_prev FROM pj_keywords WHERE project_id = ? AND pos IS NOT NULL AND pos_prev IS NOT NULL', [$id]) as $k) {
            [$a, $b] = [(float) $k['pos_prev'], (float) $k['pos']];
            $line = tg_e((string) $k['keyword']) . ' (' . number_format($a, 1, ',', '') . ' → ' . number_format($b, 1, ',', '') . ')';
            if ($a <= 10.5 && $b > 10.5) {
                $out[] = $line;
            } elseif ($b - $a >= 5) {
                $drop[] = $line;
            } elseif ($a > 10.5 && $b <= 10.5) {
                $in[] = $line;
            }
        }
        if ($out || $drop || $in) {
            $s = '<b>Từ khóa</b> (7 ngày so với 7 ngày trước)';
            $s .= $out ? "\n• Rơi khỏi top 10: " . implode('; ', array_slice($out, 0, 8)) : '';
            $s .= $drop ? "\n• Tụt từ 5 bậc: " . implode('; ', array_slice($drop, 0, 8)) : '';
            $s .= $in ? "\n• Mới vào top 10: " . implode('; ', array_slice($in, 0, 8)) : '';
            $parts[] = $s;
        }
    }
    $site = pj_site($p);
    if (isset($types['index']) && $site) {
        $items = rows("SELECT title, url FROM pj_content WHERE project_id = ? AND status IN ('published','refresh') AND url <> ''", [$id]);
        $m     = pj_content_metrics($site, $items);
        $list  = [];
        foreach ($items as $c) {
            $u = $m[gd_hash((string) $c['url'])]['url'] ?? null;
            if ($u && $u['gsc_checked_at'] && $u['gsc_verdict'] !== 'PASS') {
                $key       = 'i:' . sha1((string) $c['url']);
                $now[$key] = 1;
                if (!isset($seen[$key])) {
                    $list[] = tg_e((string) $c['title']);
                }
            }
        }
        if ($list) {
            $parts[] = "<b>Bài chưa index</b>\n• " . implode("\n• ", array_slice($list, 0, 8));
        }
    }
    if (isset($types['links'])) {
        $links = rows('SELECT url FROM pj_links WHERE project_id = ?', [$id]);
        $chk   = $links ? pj_link_checks((int) $p['user_id'], array_column($links, 'url')) : [];
        $bad   = [];
        foreach ($links as $l) {
            $n = lc_norm((string) $l['url']);
            $c = $n ? ($chk[$n['hash']] ?? null) : null;
            if ($c && (in_array($c['verdict'], ['dead', 'redirect'], true) || ($c['link_found'] !== null && (int) $c['link_found'] === 0))) {
                $key       = 'l:' . $n['hash'] . ':' . $c['verdict'] . ':' . (string) $c['link_found'];
                $now[$key] = 1;
                if (!isset($seen[$key])) {
                    $bad[] = tg_e(short((string) $l['url'], 70)) . ' (' . ((int) $c['link_found'] === 0 && !in_array($c['verdict'], ['dead', 'redirect'], true) ? 'không thấy link về site' : (LC_VERDICTS[$c['verdict']][0] ?? $c['verdict'])) . ')';
                }
            }
        }
        if ($bad) {
            $parts[] = "<b>Backlink cần xem</b>\n• " . implode("\n• ", array_slice($bad, 0, 8));
        }
    }
    if (isset($types['clicks']) && $site && pj_has_gsc($site)) {
        $g = pj_gsc_totals((int) $site['id'], 7);
        if ($g && $g['prev']['clicks'] >= 20 && $g['cur']['clicks'] <= 0.7 * $g['prev']['clicks']) {
            $parts[] = '<b>Lượt nhấp giảm</b>' . "\n• 7 ngày tới " . pj_d($g['last'], 'd/m') . ': ' . lc_n($g['cur']['clicks']) . ' (7 ngày trước: ' . lc_n($g['prev']['clicks']) . ', giảm ' . (int) round(100 * (1 - $g['cur']['clicks'] / $g['prev']['clicks'])) . '%)';
        }
    }
    if (isset($types['comps'])) {
        $new = rows('SELECT g.id, g.url, g.title, g.topic, c.domain FROM pj_comp_pages g JOIN pj_comps c ON c.id = g.comp_id WHERE c.project_id = ? AND g.baseline = 0 AND g.gone = 0 AND g.first_seen >= ? ORDER BY g.first_seen DESC LIMIT 30', [$id, gmdate('Y-m-d H:i:s', time() - 8 * 86400)]);
        $list = [];
        foreach ($new as $g) {
            $key       = 'c:' . $g['id'];
            $now[$key] = 1;
            if (!isset($seen[$key])) {
                $list[] = tg_e((string) $g['domain']) . ': ' . tg_e(short((string) ($g['title'] ?: $g['topic'] ?: $g['url']), 90));
            }
        }
        if ($list) {
            $parts[] = "<b>Đối thủ đăng bài mới</b>\n• " . implode("\n• ", array_slice($list, 0, 8));
        }
    }
    if ($mark) {
        // Giữ dấu cho những mục vẫn còn (khi hết lỗi rồi bị lại thì báo lại)
        gm_meta_set($seenK, $now ? json_encode($now) : null);
    }
    if (!$parts) {
        return '';
    }
    return '<b>' . tg_e((string) $p['name']) . '</b> · ' . pj_d($today, 'd/m') . ($site ? ' · ' . tg_e((string) $site['domain']) : '') . "\n\n" . implode("\n\n", $parts)
        . "\n\n" . '<a href="' . tg_e(url('/projects/' . $id)) . '">Mở dự án</a>';
}

/** Cron: gửi bản tóm tắt mỗi ngày một lần, sau giờ đã đặt (giờ Việt Nam). Trả về số tin đã gửi. */
function tg_run(): int
{
    if (!tg_enabled()) {
        return 0;
    }
    $at    = setting('tg_time', '07:30');
    $nowVn = gmdate('H:i', time() + 7 * 3600);
    $today = pj_today();
    if ($nowVn < $at || setting('tg_last') === $today) {
        return 0;
    }
    setting_save('tg_last', $today);
    $n    = 0;
    $errs = [];
    foreach (rows("SELECT * FROM pj_projects WHERE status = 'active' AND tg_on = 1") as $p) {
        $chat = tg_chat_for($p);
        $msg  = $chat !== '' ? tg_digest($p) : '';
        if ($msg === '') {
            continue;
        }
        $err = tg_send($chat, $msg);
        $err === '' ? $n++ : $errs[] = $p['name'] . ': ' . $err;
        usleep(400_000);
    }
    setting_save('tg_error', implode(' | ', array_slice($errs, 0, 3)));
    return $n;
}

function tg_columns(): array
{
    return [
        'ALTER TABLE pj_projects ADD COLUMN tg_on TINYINT NOT NULL DEFAULT 1',
        'ALTER TABLE pj_projects ADD COLUMN tg_chat VARCHAR(64) NULL',
        'ALTER TABLE pj_projects ADD COLUMN tg_types VARCHAR(120) NULL',
    ];
}
