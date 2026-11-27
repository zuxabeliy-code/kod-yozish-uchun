<?php
declare(strict_types=1);

function cfg(string $path, $default = null)
{
    global $CONFIG;
    $v = $CONFIG;
    foreach (explode('.', $path) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) {
            return $default;
        }
        $v = $v[$k];
    }
    return $v;
}

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $json = (string)json_encode($data, JSON_UNESCAPED_UNICODE);
    // Katta javoblar siqib yuboriladi (sekin mobil internet uchun)
    if (strlen($json) > 1400 && function_exists('gzencode') && !ini_get('zlib.output_compression') && !headers_sent()
        && stripos((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') !== false) {
        $json = gzencode($json, 5);
        header('Content-Encoding: gzip');
        header('Vary: Accept-Encoding');
    }
    header('Content-Length: ' . strlen($json));
    echo $json;
    exit;
}

function log_msg(string $file, $data): void
{
    $line = date('Y-m-d H:i:s') . ' ' . (is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE)) . "\n";
    @file_put_contents(ROOT . '/storage/logs/' . basename($file) . '.log', $line, FILE_APPEND | LOCK_EX);
}

function session_start_safe(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        // Admin web-ilovasi telefon ekranidan ochilganda har safar login so'ramasligi uchun: 30 kun
        ini_set('session.gc_maxlifetime', '2592000');
        @mkdir(ROOT . '/storage/sessions', 0700, true);
        if (is_dir(ROOT . '/storage/sessions') && is_writable(ROOT . '/storage/sessions')) {
            session_save_path(ROOT . '/storage/sessions');
        }
        session_set_cookie_params([
            'lifetime' => 2592000,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_start();
    }
}

function csrf_token(): string
{
    session_start_safe();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    session_start_safe();
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sessiya eskirgan. Sahifani yangilab, qayta urinib ko\'ring.');
    }
}

function money(int $sum): string
{
    return number_format($sum, 0, '.', ' ') . ' so\'m';
}

function base_dir(): string
{
    return rtrim((string)cfg('app.url'), '/');
}

function rand_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

// Kirill/lotin harflar bilan ishlaydigan qisqa matn
function clip(string $s, int $len): string
{
    $s = trim(preg_replace('~\s+~u', ' ', $s) ?? '');
    return mb_substr($s, 0, $len);
}

function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

function weekday_today(): int
{
    return (int)date('N'); // 1 = Dushanba ... 7 = Yakshanba
}

function age_of(string $birth): int
{
    return (int)(new DateTime($birth))->diff(new DateTime('today'))->y;
}
