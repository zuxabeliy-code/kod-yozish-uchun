<?php
declare(strict_types=1);

// MCP server (Model Context Protocol, Streamable HTTP, JSON javob).
// Claude (claude.ai → Settings → Connectors → Add custom connector) shu manzil orqali botni boshqaradi:
//   https://SAYT/mcp.php?key=KALIT
// Kod bilan ishlovchi asboblar bot kutubxonalariga bog'liq emas: kod buzilsa ham MCP ishlab, uni qaytara oladi.

define('ROOT', __DIR__);
define('CONFIG_FILE', ROOT . '/config/config.php');
const MCP_VERSION = '2025-06-18';
const MCP_PROTECTED = ['mcp.php', 'lib/mcp_tools.php'];
const MCP_DENY_DIRS = ['config', 'storage', 'uploads', 'install'];
const MCP_EXT = ['php', 'js', 'css', 'md', 'sql', 'txt', 'html', 'json'];

header('Cache-Control: no-store');
if (!is_file(CONFIG_FILE)) {
    http_response_code(503);
    exit('Avval o\'rnating');
}
$CONFIG = require CONFIG_FILE;
date_default_timezone_set($CONFIG['app']['timezone'] ?? 'Asia/Tashkent');
ini_set('display_errors', '0');

function mcp_pdo(): PDO
{
    global $CONFIG;
    static $pdo = null;
    if ($pdo === null) {
        $c = $CONFIG['db'];
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['port'] ?? 3306), $c['name']), $c['user'], $c['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }
    return $pdo;
}

// Kalit: ?key=, /mcp.php/KALIT yoki Authorization: Bearer KALIT
function mcp_auth(): bool
{
    $given = (string)($_GET['key'] ?? '');
    if ($given === '' && !empty($_SERVER['PATH_INFO'])) {
        $given = trim((string)$_SERVER['PATH_INFO'], '/');
    }
    if ($given === '' && preg_match('~^Bearer\s+(\S+)$~', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''), $m)) {
        $given = $m[1];
    }
    if (strlen($given) < 20) {
        return false;
    }
    try {
        $st = mcp_pdo()->prepare("SELECT v FROM settings WHERE k = 'mcp_key'");
        $st->execute();
        $key = (string)$st->fetchColumn();
        $f = mcp_pdo()->prepare("SELECT enabled FROM features WHERE k = 'mcp'");
        $f->execute();
        $on = $f->fetchColumn();
        if ($on !== false && (int)$on === 0) {
            return false;
        }
    } catch (Throwable $ex) {
        // Baza ishlamasa: zaxira kalit config faylida bo'lishi mumkin
        $key = (string)($GLOBALS['CONFIG']['mcp_key'] ?? '');
    }
    return $key !== '' && hash_equals($key, $given);
}

if (!mcp_auth()) {
    http_response_code(401);
    header('Content-Type: application/json');
    exit('{"error":"unauthorized"}');
}

// O'z-o'zini tekshirish: kod o'zgargandan keyin butun bot yuklanayotganini sinash uchun
if (isset($_GET['ping'])) {
    require ROOT . '/bootstrap.php';
    db()->query('SELECT 1');
    exit('pong');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
if ($method === 'DELETE' || $method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
$req = json_decode($raw, true);
if (!is_array($req)) {
    mcp_send(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']]);
}
$batch = array_is_list_compat($req) ? $req : [$req];
$out = [];
foreach ($batch as $r) {
    $res = mcp_handle(is_array($r) ? $r : []);
    if ($res !== null) {
        $out[] = $res;
    }
}
if (!$out) {
    http_response_code(202);
    exit;
}
mcp_send(array_is_list_compat($req) ? $out : $out[0]);

function array_is_list_compat(array $a): bool
{
    return $a === [] || array_keys($a) === range(0, count($a) - 1);
}

function mcp_send(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function mcp_handle(array $r): ?array
{
    $id = $r['id'] ?? null;
    $m = (string)($r['method'] ?? '');
    $p = (array)($r['params'] ?? []);
    if ($id === null && strpos($m, 'notifications/') === 0) {
        return null;
    }
    $ok = fn($result) => ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    switch ($m) {
        case 'initialize':
            return $ok([
                'protocolVersion' => is_string($p['protocolVersion'] ?? null) ? $p['protocolVersion'] : MCP_VERSION,
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'fightclub-bot', 'version' => '2.0'],
                'instructions' => "Fight Club Telegram boti (kikboks zali). Sportchilar, balans, cheklar, smenlar, bar, rejali xabarlar, sozlamalar, tizim holati va bot kodini boshqarish. "
                    . "Kodni o'zgartirishdan oldin fayl_oqish bilan o'qing. fayl_yozish avtomatik zaxira oladi va bot buzilsa o'zi qaytaradi. Pul va o'chirish amallarini foydalanuvchi tasdiqlamaguncha bajarmang.",
            ]);
        case 'ping':
            return $ok(new stdClass());
        case 'tools/list':
            return $ok(['tools' => array_values(array_map(fn($t) => ['name' => $t['name'], 'description' => $t['description'], 'inputSchema' => $t['schema']] + (isset($t['ro']) ? ['annotations' => ['readOnlyHint' => $t['ro']]] : []), mcp_tools()))]);
        case 'tools/call':
            $name = (string)($p['name'] ?? '');
            $args = (array)($p['arguments'] ?? []);
            $tools = mcp_tools();
            if (!isset($tools[$name])) {
                return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32602, 'message' => 'Noma\'lum asbob: ' . $name]];
            }
            try {
                $res = ($tools[$name]['fn'])($args);
                $text = is_string($res) ? $res : json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                mcp_log($name, $args, true);
                return $ok(['content' => [['type' => 'text', 'text' => $text]], 'isError' => false]);
            } catch (Throwable $ex) {
                mcp_log($name, $args, false, $ex->getMessage());
                return $ok(['content' => [['type' => 'text', 'text' => 'Xato: ' . $ex->getMessage()]], 'isError' => true]);
            }
        default:
            return $id === null ? null : ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'Method not found']];
    }
}

function mcp_log(string $tool, array $args, bool $ok, string $err = ''): void
{
    $line = date('Y-m-d H:i:s') . ' ' . ($ok ? 'OK ' : 'XATO ') . $tool . ' ' . mb_substr(json_encode(array_map(fn($v) => is_string($v) && strlen($v) > 200 ? mb_substr($v, 0, 200) . '…' : $v, $args), JSON_UNESCAPED_UNICODE), 0, 600) . ($err ? ' | ' . $err : '') . "\n";
    @file_put_contents(ROOT . '/storage/logs/mcp.log', $line, FILE_APPEND | LOCK_EX);
    try {
        $readonly = (bool)preg_match('~^(tizim_holati|statistika|sportchilar|sportchi|cheklar|smenlar|sozlamalar|funksiyalar|rejali_xabarlar|bar_mahsulotlar|jurnal|sql_oqish|fayllar|fayl_oqish|kod_tarixi|loglar|zaxiralar)$~', $tool);
        if (!$readonly) {
            mcp_pdo()->prepare('INSERT INTO activity_log (user_id, who, action) VALUES (NULL, ?, ?)')->execute(['MCP (Claude)', mb_substr(($ok ? '' : 'XATO: ') . $tool, 0, 255)]);
        }
    } catch (Throwable $ex) {
    }
}

// ===================== Kod asboblari (kutubxonasiz) =====================
function mcp_path(string $rel, bool $forWrite): string
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if ($rel === '' || strpos($rel, '..') !== false || preg_match('~(^|/)\.~', $rel)) {
        throw new RuntimeException('Yo\'l noto\'g\'ri');
    }
    $top = explode('/', $rel)[0];
    if (in_array($top, MCP_DENY_DIRS, true)) {
        throw new RuntimeException($top . '/ papkasi yopiq');
    }
    if ($forWrite) {
        if (in_array($rel, MCP_PROTECTED, true)) {
            throw new RuntimeException('Bu fayl MCP ning o\'zi: uni faqat ZIP orqali yangilash mumkin');
        }
        if (!in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), MCP_EXT, true)) {
            throw new RuntimeException('Ruxsat etilgan turlar: ' . implode(', ', MCP_EXT));
        }
    }
    return ROOT . '/' . $rel;
}

function mcp_check_code(string $path, string $code): void
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($ext === 'php') {
        try {
            token_get_all($code, TOKEN_PARSE);
        } catch (ParseError $ex) {
            throw new RuntimeException('PHP sintaksis xatosi, ' . $ex->getLine() . '-qator: ' . $ex->getMessage() . '. Fayl yozilmadi.');
        }
        if (strpos(ltrim($code), '<?php') !== 0) {
            throw new RuntimeException('PHP fayl <?php bilan boshlanishi kerak. Fayl yozilmadi.');
        }
    } elseif ($ext === 'json' && json_decode($code) === null && trim($code) !== 'null') {
        throw new RuntimeException('JSON noto\'g\'ri. Fayl yozilmadi.');
    }
}

function mcp_code_backup(string $rel): string
{
    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $dir = ROOT . '/storage/code_backups/' . $id;
    if (!@mkdir($dir, 0755, true)) {
        throw new RuntimeException('Zaxira papkasini yaratib bo\'lmadi');
    }
    $src = ROOT . '/' . $rel;
    $existed = is_file($src);
    if ($existed && !@copy($src, $dir . '/file')) {
        throw new RuntimeException('Zaxira nusxa olinmadi');
    }
    file_put_contents($dir . '/meta.json', json_encode(['path' => $rel, 'existed' => $existed, 'time' => date('c')]));
    return $id;
}

function mcp_code_restore(string $id): string
{
    if (!preg_match('~^\d{8}-\d{6}-[a-f0-9]{6}$~', $id)) {
        throw new RuntimeException('Zaxira ID noto\'g\'ri');
    }
    $dir = ROOT . '/storage/code_backups/' . $id;
    $meta = json_decode((string)@file_get_contents($dir . '/meta.json'), true);
    if (!$meta) {
        throw new RuntimeException('Zaxira topilmadi');
    }
    $dst = ROOT . '/' . $meta['path'];
    if ($meta['existed']) {
        if (!@copy($dir . '/file', $dst)) {
            throw new RuntimeException('Faylni qaytarib bo\'lmadi');
        }
    } elseif (is_file($dst)) {
        @unlink($dst);
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($dst, true);
    }
    return $meta['path'];
}

// Bot to'liq yuklanayaptimi: o'z manziliga ?ping so'rovi (alohida jarayon)
function mcp_smoke(): ?string
{
    global $CONFIG;
    $url = rtrim((string)$CONFIG['app']['url'], '/') . '/mcp.php?ping=1&key=' . urlencode((string)($_GET['key'] ?? trim((string)($_SERVER['PATH_INFO'] ?? ''), '/')));
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 6]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false || $code === 0) {
        return 'skip: ' . $err; // tarmoq: tekshirib bo'lmadi, o'zgarish qoladi
    }
    return trim((string)$body) === 'pong' ? null : 'HTTP ' . $code . ': ' . mb_substr(strip_tags((string)$body), 0, 300);
}

function mcp_code_tools(): array
{
    $t = [];
    $t['fayllar'] = ['ro' => true, 'description' => "Bot kodidagi fayllar ro'yxati (papka bo'yicha). config, storage, uploads yopiq.",
        'schema' => ['type' => 'object', 'properties' => ['papka' => ['type' => 'string', 'description' => "Masalan: lib, app, bot. Bo'sh bo'lsa ildiz."]]],
        'fn' => function ($a) {
            $rel = trim((string)($a['papka'] ?? ''), '/');
            $dir = $rel === '' ? ROOT : mcp_path($rel, false);
            if (!is_dir($dir)) {
                throw new RuntimeException('Papka topilmadi');
            }
            $out = [];
            foreach (scandir($dir) as $f) {
                if ($f[0] === '.' || ($rel === '' && in_array($f, MCP_DENY_DIRS, true))) {
                    continue;
                }
                $p = $dir . '/' . $f;
                $out[] = is_dir($p) ? $f . '/' : $f . ' (' . filesize($p) . ' bayt)';
            }
            return $out;
        }];
    $t['fayl_oqish'] = ['ro' => true, 'description' => "Fayl matnini o'qish (qator raqamlari bilan).",
        'schema' => ['type' => 'object', 'properties' => ['yol' => ['type' => 'string', 'description' => 'Masalan: lib/core.php'], 'dan' => ['type' => 'integer'], 'gacha' => ['type' => 'integer']], 'required' => ['yol']],
        'fn' => function ($a) {
            $p = mcp_path((string)$a['yol'], false);
            if (!is_file($p) || filesize($p) > 600000) {
                throw new RuntimeException('Fayl topilmadi yoki juda katta');
            }
            $lines = explode("\n", (string)file_get_contents($p));
            $from = max(1, (int)($a['dan'] ?? 1));
            $to = min(count($lines), (int)($a['gacha'] ?? ($from + 799)));
            $out = [];
            for ($i = $from; $i <= $to; $i++) {
                $out[] = str_pad((string)$i, 5, ' ', STR_PAD_LEFT) . '  ' . $lines[$i - 1];
            }
            return "Fayl: {$a['yol']} (jami " . count($lines) . " qator)\n" . implode("\n", $out);
        }];
    $t['fayl_yozish'] = ['ro' => false, 'description' => "Faylni yozish yoki almashtirish. Avval zaxira olinadi, PHP sintaksisi tekshiriladi, keyin bot to'liq yuklanishi sinaladi; xato bo'lsa o'zgarish avtomatik qaytariladi. "
        . "Butun fayl matnini yuboring yoki 'eski'+'yangi' bilan bitta joyni almashtiring.",
        'schema' => ['type' => 'object', 'properties' => [
            'yol' => ['type' => 'string'], 'matn' => ['type' => 'string', 'description' => "Faylning to'liq yangi matni"],
            'eski' => ['type' => 'string', 'description' => "Almashtiriladigan aniq matn (faylda bir marta uchrashi kerak)"], 'yangi' => ['type' => 'string']], 'required' => ['yol']],
        'fn' => function ($a) {
            $rel = ltrim((string)$a['yol'], '/');
            $p = mcp_path($rel, true);
            if (isset($a['eski'])) {
                if (!is_file($p)) {
                    throw new RuntimeException('Fayl topilmadi');
                }
                $cur = (string)file_get_contents($p);
                $n = substr_count($cur, (string)$a['eski']);
                if ($n !== 1) {
                    throw new RuntimeException("'eski' matn faylda {$n} marta uchradi (1 marta bo'lishi kerak)");
                }
                $code = str_replace((string)$a['eski'], (string)($a['yangi'] ?? ''), $cur);
            } elseif (isset($a['matn'])) {
                $code = (string)$a['matn'];
            } else {
                throw new RuntimeException("'matn' yoki 'eski'+'yangi' kerak");
            }
            mcp_check_code($p, $code);
            $bid = mcp_code_backup($rel);
            @mkdir(dirname($p), 0755, true);
            if (file_put_contents($p, $code, LOCK_EX) === false) {
                throw new RuntimeException('Yozib bo\'lmadi (ruxsat)');
            }
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($p, true);
            }
            $smoke = mcp_smoke();
            if ($smoke !== null && strpos($smoke, 'skip') !== 0) {
                mcp_code_restore($bid);
                throw new RuntimeException("O'zgarish botni buzdi, avtomatik qaytarildi. Sabab: " . $smoke);
            }
            return "✅ Yozildi: {$rel}. Zaxira ID: {$bid}" . ($smoke ? " (o'z-o'zini tekshirish bajarilmadi: {$smoke})" : ". Bot yuklanishi tekshirildi: OK");
        }];
    $t['kod_tarixi'] = ['ro' => true, 'description' => "Kod o'zgarishlari zaxiralari (oxirgi 40 ta).", 'schema' => ['type' => 'object', 'properties' => new stdClass()],
        'fn' => function () {
            $out = [];
            $dirs = glob(ROOT . '/storage/code_backups/*', GLOB_ONLYDIR) ?: [];
            rsort($dirs);
            foreach (array_slice($dirs, 0, 40) as $d) {
                $m = json_decode((string)@file_get_contents($d . '/meta.json'), true) ?: [];
                $out[] = basename($d) . ' → ' . ($m['path'] ?? '?') . ($m['existed'] ?? true ? '' : ' (yangi fayl edi)');
            }
            return $out ?: "Hali o'zgarish yo'q";
        }];
    $t['kod_qaytarish'] = ['ro' => false, 'description' => "Kod o'zgarishini zaxiradan qaytarish (kod_tarixi dagi ID).", 'schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string']], 'required' => ['id']],
        'fn' => function ($a) {
            return '✅ Qaytarildi: ' . mcp_code_restore((string)$a['id']);
        }];
    $t['loglar'] = ['ro' => true, 'description' => "Xato loglarining oxiri (php-error, api, bot, cron, auth, mcp va boshqalar).",
        'schema' => ['type' => 'object', 'properties' => ['fayl' => ['type' => 'string', 'description' => "Masalan: php-error, api, auth. Bo'sh bo'lsa ro'yxat."], 'qator' => ['type' => 'integer']]],
        'fn' => function ($a) {
            $f = preg_replace('~[^a-z0-9_-]~', '', (string)($a['fayl'] ?? ''));
            if ($f === '') {
                return array_map('basename', glob(ROOT . '/storage/logs/*.log') ?: []);
            }
            $p = ROOT . '/storage/logs/' . $f . '.log';
            if (!is_file($p)) {
                return 'Log yo\'q (xato bo\'lmagan)';
            }
            $lines = explode("\n", trim((string)file_get_contents($p, false, null, max(0, filesize($p) - 200000))));
            return implode("\n", array_slice($lines, -max(5, min(300, (int)($a['qator'] ?? 60)))));
        }];
    return $t;
}

function mcp_tools(): array
{
    static $all = null;
    if ($all !== null) {
        return $all;
    }
    $all = mcp_code_tools();
    // Ma'lumot asboblari bot kutubxonalarini talab qiladi. Ular buzilgan bo'lsa ham kod asboblari ishlaydi.
    try {
        require_once ROOT . '/bootstrap.php';
        require_once ROOT . '/lib/mcp_tools.php';
        $all += mcp_data_tools();
    } catch (Throwable $ex) {
        $all['bot_xatosi'] = ['ro' => true, 'description' => "Bot kutubxonalari yuklanmadi, faqat kod asboblari ishlaydi. Sababni ko'rish uchun chaqiring.",
            'schema' => ['type' => 'object', 'properties' => new stdClass()], 'fn' => fn() => $ex->getMessage() . ' — ' . $ex->getFile() . ':' . $ex->getLine()];
    }
    foreach ($all as $k => &$v) {
        $v['name'] = $k;
    }
    return $all;
}
