<?php
declare(strict_types=1);

// Telegram Bot API chaqiruvi. Xatoda null qaytaradi va logga yozadi.
function tg(string $method, array $params = []): ?array
{
    $token = cfg('bot.token');
    if (!$token) {
        return null;
    }
    foreach ($params as $k => $v) {
        if (is_array($v)) {
            $params[$k] = json_encode($v, JSON_UNESCAPED_UNICODE);
        }
    }
    $ch = curl_init((getenv('FC_TG_API') ?: 'https://api.telegram.org') . "/bot{$token}/{$method}");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $params,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $data = $res ? json_decode($res, true) : null;
    if (!$data || empty($data['ok'])) {
        log_msg('telegram', ['method' => $method, 'error' => $err ?: ($data['description'] ?? 'nomalum')]);
        return null;
    }
    return $data;
}

function tg_send(int $chatId, string $text, ?array $keyboard = null): ?array
{
    $p = ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true'];
    if ($keyboard) {
        $p['reply_markup'] = $keyboard;
    }
    return tg('sendMessage', $p);
}

// Mini App initData tekshiruvi. To'g'ri bo'lsa user massivini qaytaradi.
function tg_check_init_data(string $initData, int $maxAge = 86400): ?array
{
    parse_str($initData, $data);
    $hash = $data['hash'] ?? '';
    unset($data['hash']);
    if (!$hash || empty($data['auth_date']) || time() - (int)$data['auth_date'] > $maxAge) {
        return null;
    }
    ksort($data);
    $pairs = [];
    foreach ($data as $k => $v) {
        $pairs[] = $k . '=' . $v;
    }
    $secret = hash_hmac('sha256', (string)cfg('bot.token'), 'WebAppData', true);
    $check = hash_hmac('sha256', implode("\n", $pairs), $secret);
    if (!hash_equals($check, $hash)) {
        return null;
    }
    return json_decode($data['user'] ?? '{}', true) ?: null;
}

function tg_document(int $chatId, string $path, string $caption = '', string $name = ''): ?array
{
    if (!is_file($path)) {
        return null;
    }
    return tg('sendDocument', [
        'chat_id' => $chatId,
        'document' => new CURLFile($path, 'application/octet-stream', $name ?: basename($path)),
        'caption' => $caption,
        'parse_mode' => 'HTML',
    ]);
}

function tg_answer_cb(string $id, string $text = ''): void
{
    tg('answerCallbackQuery', ['callback_query_id' => $id, 'text' => $text]);
}

function webhook_url(): string
{
    return base_dir() . '/bot/webhook.php';
}

function tg_set_webhook(): ?array
{
    return tg('setWebhook', [
        'url' => webhook_url(),
        'secret_token' => (string)cfg('bot.secret'),
        'allowed_updates' => ['message', 'callback_query', 'my_chat_member'],
    ]);
}
