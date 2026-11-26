<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

// Faqat Telegram'dan kelgan so'rovlar (setWebhook'dagi secret_token)
if (!hash_equals((string)cfg('bot.secret'), (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) {
    http_response_code(403);
    exit;
}

$update = json_decode(file_get_contents('php://input') ?: '', true);
if (is_array($update)) {
    try {
        handle_update($update);
    } catch (Throwable $ex) {
        log_msg('bot', 'XATO: ' . $ex->getMessage() . ' ' . $ex->getFile() . ':' . $ex->getLine());
    }
}
http_response_code(200);
// Hostingda cron bo'lmasa ham avtomatik vazifalar ishlasin
cron_maybe_background();

function main_menu(array $u): array
{
    // Ilova klaviatura tugmasidan emas, inline tugma va menyu tugmasidan ochiladi:
    // klaviatura tugmasi orqali ochilganda Telegram foydalanuvchi ma'lumotini to'liq bermasligi mumkin.
    $kb = [[['text' => t('menu_app')]],
        [['text' => t('menu_card')], ['text' => t('menu_today')]],
        [['text' => t('menu_pay')], ['text' => t('menu_lang')]]];
    if (feature_on('broadcast') && can($u, 'broadcast')) {
        $kb[] = [['text' => t('menu_bc')]];
    }
    return ['keyboard' => $kb, 'resize_keyboard' => true];
}

function lang_keyboard(): array
{
    return ['inline_keyboard' => [[
        ['text' => "🇺🇿 O'zbekcha", 'callback_data' => 'lang:uz'],
        ['text' => '🇺🇿 Ўзбекча', 'callback_data' => 'lang:uzc'],
        ['text' => '🇷🇺 Русский', 'callback_data' => 'lang:ru'],
    ]]];
}

function app_button(string $hash = ''): array
{
    return ['inline_keyboard' => [[['text' => t('open_app'), 'web_app' => ['url' => app_url() . ($hash ? '#' . $hash : '')]]]]];
}

function handle_update(array $update): void
{
    if (isset($update['my_chat_member'])) {
        $m = $update['my_chat_member'];
        if (in_array($m['new_chat_member']['status'] ?? '', ['kicked', 'left'], true)) {
            q('UPDATE users SET is_blocked = 1 WHERE tg_id = ?', [(int)$m['from']['id']]);
        }
        return;
    }
    if (isset($update['callback_query'])) {
        handle_callback($update['callback_query']);
        return;
    }
    $msg = $update['message'] ?? null;
    if (!$msg || ($msg['chat']['type'] ?? '') !== 'private' || empty($msg['from'])) {
        return;
    }
    $u = user_upsert($msg['from']);
    lang_set($u['lang']);
    $chat = (int)$msg['chat']['id'];
    $text = trim((string)($msg['text'] ?? ''));

    // Ommaviy xabar: keyingi istalgan xabar (matn, rasm, ovoz, video) tarqatiladi
    if ($u['state'] && strpos($u['state'], 'bc:') === 0 && strpos($text, '/start') !== 0 && menu_key($text) === null) {
        broadcast_send($u, $msg);
        return;
    }

    if (strpos($text, '/start') === 0) {
        $payload = trim(substr($text, 6));
        if ($payload !== '' && start_payload($u, $payload, $chat)) {
            $u = row('SELECT * FROM users WHERE id = ?', [$u['id']]);
        }
        if (!$u['lang']) {
            tg_send($chat, "Tilni tanlang · Тилни танланг · Выберите язык", lang_keyboard());
            return;
        }
        tg_send($chat, t('welcome', ['brand' => e(setting('brand_name')), 'name' => e($msg['from']['first_name'] ?? '')]), main_menu($u));
        tg_send($chat, t('open_app_hint'), app_button());
        tg('setChatMenuButton', ['chat_id' => $chat, 'menu_button' => ['type' => 'web_app', 'text' => t('menu_btn'), 'web_app' => ['url' => app_url()]]]);
        return;
    }
    if (!$u['lang']) {
        tg_send($chat, "Tilni tanlang · Тилни танланг · Выберите язык", lang_keyboard());
        return;
    }

    switch (menu_key($text)) {
        case 'menu_card':
            $list = athletes_of($u);
            if (!$list) {
                tg_send($chat, t('no_athletes'), app_button('profile'));
                break;
            }
            foreach ($list as $a) {
                $sh = array_map(fn($s) => $s['name'] . ' ' . substr($s['start_time'], 0, 5), athlete_shift_rows((int)$a['id']));
                $paid = athlete_is_paid($a) ? t('paid_until', ['date' => date('d.m.Y', strtotime($a['paid_until']))]) : t('not_paid');
                tg_send($chat, t('card_text', ['name' => e(athlete_full($a)), 'code' => e($a['code']), 'shifts' => e($sh ? implode(', ', $sh) : '—'), 'paid' => $paid]), app_button('card'));
            }
            break;

        case 'menu_app':
            tg_send($chat, t('open_app_hint'), app_button());
            break;

        case 'menu_today':
            tg_send($chat, today_text($u), app_button('home'));
            break;

        case 'menu_pay':
            $list = athletes_of($u);
            $lines = array_map(fn($a) => '• ' . e(athlete_full($a)) . ': ' . (athlete_is_paid($a) ? t('paid_until', ['date' => date('d.m.Y', strtotime($a['paid_until']))]) : t('not_paid')) . "\n   " . t('balance') . ': <b>' . money((int)$a['balance']) . '</b>', $list);
            tg_send($chat, t('pay_text') . ($lines ? "\n\n" . implode("\n", $lines) : ''), app_button('balance'));
            break;

        case 'menu_lang':
            tg_send($chat, t('choose_lang'), lang_keyboard());
            break;

        case 'menu_bc':
            if (!feature_on('broadcast') || !can($u, 'broadcast')) {
                break;
            }
            $kb = [[['text' => t('bc_all'), 'callback_data' => 'bc:all']]];
            foreach (q('SELECT id, name, start_time FROM shifts WHERE active = 1 ORDER BY start_time')->fetchAll() as $s) {
                $kb[] = [['text' => $s['name'] . ' · ' . substr($s['start_time'], 0, 5), 'callback_data' => 'bc:s' . $s['id']]];
            }
            $kb[] = [['text' => t('cancel'), 'callback_data' => 'bc:cancel']];
            tg_send($chat, t('bc_target'), ['inline_keyboard' => $kb]);
            break;

        default:
            tg_send($chat, t('use_menu'), main_menu($u));
    }
}

// Menyu tugmasi matnini istalgan tilda taniydi
function menu_key(string $text): ?string
{
    foreach (['menu_app', 'menu_card', 'menu_today', 'menu_pay', 'menu_lang', 'menu_bc'] as $k) {
        foreach (array_keys(LANGS) as $l) {
            if (t($k, [], $l) === $text) {
                return $k;
            }
        }
    }
    return null;
}

function today_text(array $u): string
{
    $list = athletes_of($u);
    if (!$list) {
        return t('no_athletes');
    }
    $wd = weekday_today();
    $out = [];
    foreach ($list as $a) {
        $line = '👤 <b>' . e(athlete_full($a)) . '</b>';
        $any = false;
        foreach (athlete_shift_rows((int)$a['id']) as $s) {
            if (!shift_has_day($s, $wd)) {
                continue;
            }
            $any = true;
            $line .= "\n⏰ " . e($s['name']) . ' · ' . substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5);
            $p = feature_on('day_plan') ? day_plan_for($wd, (int)$s['id']) : null;
            if ($p) {
                $line .= "\n🥊 <b>" . e($p['title']) . '</b>' . ($p['note'] ? "\n" . e($p['note']) : '');
                if ($p['items']) {
                    $line .= "\n🎒 " . e(implode(', ', $p['items']));
                }
            }
        }
        $out[] = $line . ($any ? '' : "\n" . t('today_rest'));
    }
    return implode("\n\n", $out);
}

// /start parametrlari: xodim taklifi yoki 16+ sportchini o'z akkauntiga bog'lash
function start_payload(array $u, string $payload, int $chat): bool
{
    if (preg_match('~^inv_([a-f0-9]{16})$~', $payload, $m)) {
        $inv = row('SELECT * FROM invites WHERE code = ? AND used_by IS NULL AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)', [$m[1]]);
        if (!$inv) {
            tg_send($chat, t('invite_bad'));
            return false;
        }
        if (ROLE_RANK[$inv['role']] > ROLE_RANK[$u['role']]) {
            q('UPDATE users SET role = ? WHERE id = ?', [$inv['role'], $u['id']]);
        }
        q('UPDATE invites SET used_by = ? WHERE code = ?', [$u['id'], $inv['code']]);
        log_action($u, 'Taklif orqali qo\'shildi: ' . $inv['role']);
        tg_send($chat, t('invite_ok', ['role' => t('role_' . $inv['role'])]));
        return true;
    }
    if (preg_match('~^lnk_([a-f0-9]{16})$~', $payload, $m)) {
        $l = row('SELECT * FROM link_tokens WHERE token = ? AND used_by IS NULL AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)', [$m[1]]);
        $a = $l ? athlete_get((int)$l['athlete_id']) : null;
        if (!$a || $a['status'] !== 'active') {
            tg_send($chat, t('invite_bad'));
            return false;
        }
        athlete_link_user((int)$a['id'], (int)$u['id'], $l['relation']);
        q('UPDATE link_tokens SET used_by = ? WHERE token = ?', [$u['id'], $l['token']]);
        log_action($u, 'Telegram ulandi: ' . athlete_full($a) . ' (' . $l['relation'] . ')');
        tg_send($chat, t('link_ok', ['name' => e(athlete_full($a)), 'rel' => t('rel_' . $l['relation'])]), app_button('card'));
        return true;
    }
    return false;
}

function handle_callback(array $cb): void
{
    $u = user_upsert($cb['from']);
    lang_set($u['lang']);
    $data = (string)($cb['data'] ?? '');
    $chat = (int)($cb['message']['chat']['id'] ?? $cb['from']['id']);

    if (preg_match('~^lang:(uz|uzc|ru)$~', $data, $m)) {
        q('UPDATE users SET lang = ? WHERE id = ?', [$m[1], $u['id']]);
        lang_set($m[1]);
        $u['lang'] = $m[1];
        tg_answer_cb($cb['id'], t('lang_saved'));
        tg_send($chat, t('welcome', ['brand' => e(setting('brand_name')), 'name' => e($cb['from']['first_name'] ?? '')]), main_menu($u));
        tg_send($chat, t('open_app_hint'), app_button());
        tg('setChatMenuButton', ['chat_id' => $chat, 'menu_button' => ['type' => 'web_app', 'text' => t('menu_btn'), 'web_app' => ['url' => app_url()]]]);
        return;
    }

    if (preg_match('~^pay:(ok|no):(\d+)$~', $data, $m)) {
        try {
            payment_review($u, (int)$m[2], $m[1] === 'ok', $m[1] === 'no' ? t('reject_default') : '');
            tg_answer_cb($cb['id'], $m[1] === 'ok' ? '✅' : '❌');
            tg('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $cb['message']['message_id'], 'reply_markup' => ['inline_keyboard' => [[['text' => ($m[1] === 'ok' ? '✅ ' : '❌ ') . user_name($u), 'callback_data' => 'noop']]]]]);
        } catch (Throwable $ex) {
            tg_answer_cb($cb['id'], $ex->getMessage());
        }
        return;
    }

    if (strpos($data, 'bc:') === 0) {
        if (!feature_on('broadcast') || !can($u, 'broadcast')) {
            tg_answer_cb($cb['id']);
            return;
        }
        if ($data === 'bc:cancel') {
            q('UPDATE users SET state = NULL WHERE id = ?', [$u['id']]);
            tg_answer_cb($cb['id']);
            tg_send($chat, t('bc_cancelled'), main_menu($u));
            return;
        }
        q('UPDATE users SET state = ? WHERE id = ?', [$data, $u['id']]);
        tg_answer_cb($cb['id']);
        tg_send($chat, t('bc_prompt'), ['inline_keyboard' => [[['text' => t('cancel'), 'callback_data' => 'bc:cancel']]]]);
        return;
    }
    tg_answer_cb($cb['id']);
}

// Ommaviy xabar: copyMessage bilan istalgan turdagi xabar (matn, rasm, ovoz, video)
function broadcast_send(array $u, array $msg): void
{
    $state = (string)$u['state'];
    q('UPDATE users SET state = NULL WHERE id = ?', [$u['id']]);
    if ($state === 'bc:all') {
        $targets = q("SELECT tg_id FROM users WHERE is_blocked = 0 AND id <> ?", [$u['id']])->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $sid = (int)substr($state, 4);
        $targets = q("SELECT DISTINCT us.tg_id FROM athlete_shifts x JOIN athletes a ON a.id = x.athlete_id AND a.status = 'active'
                      JOIN athlete_users l ON l.athlete_id = a.id JOIN users us ON us.id = l.user_id AND us.is_blocked = 0 WHERE x.shift_id = ?", [$sid])->fetchAll(PDO::FETCH_COLUMN);
    }
    @set_time_limit(0);
    $sent = 0;
    foreach ($targets as $tgId) {
        if (tg('copyMessage', ['chat_id' => (int)$tgId, 'from_chat_id' => (int)$msg['chat']['id'], 'message_id' => (int)$msg['message_id']])) {
            $sent++;
        }
        usleep(40000);
    }
    log_action($u, "Ommaviy xabar: {$sent} ta");
    tg_send((int)$msg['chat']['id'], t('bc_done', ['n' => $sent]), main_menu($u));
}
