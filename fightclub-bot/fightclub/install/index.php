<?php
declare(strict_types=1);

// Brauzer orqali o'rnatish. Muvaffaqiyatdan keyin o'zini o'chiradi.
define('ROOT', dirname(__DIR__));
define('CONFIG_FILE', ROOT . '/config/config.php');

session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $dir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

function tg_call(string $token, string $method, array $params = []): array
{
    $ch = curl_init((getenv('FC_TG_API') ?: 'https://api.telegram.org') . "/bot{$token}/{$method}");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $params, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $data = $res ? json_decode($res, true) : null;
    return is_array($data) ? $data : ['ok' => false, 'description' => $err ?: 'Telegram bilan ulanib bo\'lmadi'];
}

$checks = [
    'PHP 7.4 yoki yangiroq (hozir ' . PHP_VERSION . ')' => version_compare(PHP_VERSION, '7.4.0', '>='),
    'PDO MySQL kengaytmasi' => extension_loaded('pdo_mysql'),
    'cURL kengaytmasi' => extension_loaded('curl'),
    'JSON kengaytmasi' => extension_loaded('json'),
    'mbstring kengaytmasi' => extension_loaded('mbstring'),
    'config/ papkasiga yozish mumkin' => is_writable(ROOT . '/config'),
    'storage/ papkasiga yozish mumkin' => is_writable(ROOT . '/storage') && is_writable(ROOT . '/storage/logs'),
    'uploads/ papkasiga yozish mumkin' => is_writable(ROOT . '/uploads'),
];
$checksOk = !in_array(false, $checks, true);

$installed = is_file(CONFIG_FILE);
$errors = [];
$done = null;
$v = array_map(fn($x) => is_string($x) ? $x : '', $_POST) + [
    'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'db_pass' => '',
    'app_url' => base_url(), 'app_name' => 'FIGHT CLUB', 'app_sub' => 'KIKBOKS',
    'admin_login' => 'admin', 'admin_pass' => '',
    'bot_token' => '', 'admin_ids' => '', 'card_number' => '', 'card_holder' => '',
];

if (!$installed && $checksOk && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'Sessiya eskirgan. Sahifani yangilang.';
    }
    foreach (['db_host' => 'Baza serveri', 'db_name' => 'Baza nomi', 'db_user' => 'Baza foydalanuvchisi', 'admin_login' => 'Admin login', 'app_url' => 'Sayt manzili', 'bot_token' => 'Bot tokeni', 'admin_ids' => 'Admin Telegram ID'] as $k => $label) {
        if (trim((string)$v[$k]) === '') {
            $errors[] = "«{$label}» to'ldirilmagan.";
        }
    }
    if (strlen((string)$v['admin_pass']) < 8) {
        $errors[] = 'Admin paroli kamida 8 ta belgi bo\'lsin.';
    }
    if (!preg_match('~^https?://~', (string)$v['app_url'])) {
        $errors[] = 'Sayt manzili http:// yoki https:// bilan boshlansin.';
    }
    if (trim((string)$v['admin_ids']) !== '' && !preg_match('~^[\d\s,]+$~', (string)$v['admin_ids'])) {
        $errors[] = 'Admin Telegram ID faqat raqamlardan iborat bo\'ladi (@userinfobot ko\'rsatadi).';
    }

    $pdo = null;
    if (!$errors) {
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', trim($v['db_host']), (int)$v['db_port'], trim($v['db_name'])),
                trim($v['db_user']), (string)$v['db_pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (PDOException $ex) {
            $code = (int)$ex->getCode();
            $hint = [1045 => 'Login yoki parol noto\'g\'ri.', 1049 => 'Bunday baza yo\'q. Hosting panelida avval bazani yarating.', 2002 => 'Baza serveriga ulanib bo\'lmadi. Server manzilini tekshiring.'][$code] ?? '';
            $errors[] = 'Bazaga ulanib bo\'lmadi. ' . $hint . ' (' . $ex->getMessage() . ')';
        }
    }

    $bot = null;
    $token = trim((string)$v['bot_token']);
    if (!$errors && $token !== '') {
        $me = tg_call($token, 'getMe');
        if (empty($me['ok'])) {
            $errors[] = 'Bot tokeni ishlamadi: ' . ($me['description'] ?? '') . '. @BotFather\'dan tokenni qayta nusxalang.';
        } else {
            $bot = $me['result'];
        }
    }

    if (!$errors) {
        try {
            $sql = (string)file_get_contents(ROOT . '/database/schema.sql');
            $sql = preg_replace('~^\s*--.*$~m', '', $sql);
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                $pdo->exec($stmt);
            }
            $pdo->prepare('INSERT INTO admins (login, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)')
                ->execute([trim($v['admin_login']), password_hash((string)$v['admin_pass'], PASSWORD_DEFAULT)]);
            require ROOT . '/lib/helpers.php';
            require ROOT . '/lib/core.php';
            $set = ['brand_name' => clip($v['app_name'], 40) ?: 'FIGHT CLUB', 'brand_sub' => clip($v['app_sub'], 40),
                'card_number' => preg_replace('~\D~', '', $v['card_number']), 'card_holder' => clip($v['card_holder'], 80),
                'schema_version' => (string)DB_VERSION, 'mcp_key' => bin2hex(random_bytes(20))] + DEFAULT_SETTINGS;
            $ins = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = v');
            foreach ($set as $k => $val) {
                $ins->execute([$k, (string)$val]);
            }
            $ins = $pdo->prepare('INSERT IGNORE INTO features (k, enabled) VALUES (?, 1)');
            foreach (array_keys(FEATURES) as $k) {
                $ins->execute([$k]);
            }
        } catch (PDOException $ex) {
            $errors[] = 'Jadvallarni yaratishda xato: ' . $ex->getMessage();
        }
    }

    if (!$errors) {
        $appUrl = rtrim(trim($v['app_url']), '/');
        $config = [
            'app' => ['name' => trim($v['app_name']), 'url' => $appUrl, 'timezone' => 'Asia/Tashkent', 'debug' => false],
            // Baza ishlamay qolsa ham zaxira panelga kirish uchun
            'panel' => ['login' => trim($v['admin_login']), 'hash' => password_hash((string)$v['admin_pass'], PASSWORD_DEFAULT)],
            'db' => ['host' => trim($v['db_host']), 'port' => (int)$v['db_port'], 'name' => trim($v['db_name']), 'user' => trim($v['db_user']), 'pass' => (string)$v['db_pass']],
            'bot' => [
                'token' => $token,
                'username' => $bot['username'] ?? '',
                'secret' => bin2hex(random_bytes(24)),
                'admin_ids' => array_values(array_filter(array_map('intval', preg_split('~[\s,]+~', (string)$v['admin_ids'])))),
            ],
        ];
        $php = "<?php\n// Installer yaratgan. Bu faylni hech kimga bermang.\nreturn " . var_export($config, true) . ";\n";
        if (@file_put_contents(CONFIG_FILE, $php, LOCK_EX) === false) {
            $errors[] = 'config/config.php faylini yozib bo\'lmadi. Papka ruxsatlarini tekshiring (755).';
        } else {
            @chmod(CONFIG_FILE, 0640);
            $webhook = null;
            if ($token !== '') {
                $webhook = tg_call($token, 'setWebhook', [
                    'url' => $appUrl . '/bot/webhook.php',
                    'secret_token' => $config['bot']['secret'],
                    'allowed_updates' => json_encode(['message', 'callback_query', 'my_chat_member']),
                    'drop_pending_updates' => 'true',
                ]);
                tg_call($token, 'setChatMenuButton', ['menu_button' => json_encode(['type' => 'web_app', 'text' => 'Ilova', 'web_app' => ['url' => $appUrl . '/app/']])]);
                tg_call($token, 'setMyCommands', ['commands' => json_encode([['command' => 'start', 'description' => 'Boshlash · Начать']])]);
            }
            $deleted = @unlink(__FILE__) && @rmdir(__DIR__);
            $done = ['url' => $appUrl, 'bot' => $bot, 'webhook' => $webhook, 'deleted' => $deleted];
        }
    }
}
?><!doctype html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>FIGHT CLUB · O'rnatish</title>
<style>
  :root { --bg: #f4f6f8; --card: #fff; --text: #1d2327; --hint: #69737b; --line: #dde2e6; --accent: #0b6bcb; --ok: #1f8a4c; --bad: #c62f2f; }
  * { box-sizing: border-box; }
  body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
  main { max-width: 640px; margin: 0 auto; padding: 24px 16px 48px; }
  h1 { font-size: 24px; margin: 0 0 4px; }
  .lead { color: var(--hint); margin: 0 0 20px; }
  section { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 18px; margin-bottom: 14px; }
  h2 { font-size: 16px; margin: 0 0 12px; }
  label { display: block; font-weight: 600; margin: 10px 0 4px; }
  small { display: block; color: var(--hint); font-weight: 400; }
  input { width: 100%; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; font: inherit; }
  input:focus { outline: 2px solid var(--accent); outline-offset: 1px; }
  .row { display: grid; grid-template-columns: 1fr 120px; gap: 10px; }
  .check { display: flex; gap: 8px; align-items: center; font-weight: 400; }
  .check input { width: auto; }
  ul.req { list-style: none; padding: 0; margin: 0; }
  ul.req li { padding: 4px 0; }
  .ok { color: var(--ok); } .bad { color: var(--bad); }
  .errors { background: #fdecec; border-color: #f3c2c2; color: var(--bad); }
  button { width: 100%; padding: 14px; border: 0; border-radius: 10px; background: var(--accent); color: #fff; font: 600 16px system-ui, sans-serif; cursor: pointer; }
  details summary { cursor: pointer; font-weight: 600; }
  a { color: var(--accent); }
  code { background: #eef1f3; padding: 1px 5px; border-radius: 4px; word-break: break-all; }
</style>
</head>
<body>
<main>
<h1>O'rnatish</h1>
<p class="lead">Ma'lumotlarni kiriting. Qolganini tizim o'zi bajaradi.</p>

<?php if ($done): ?>
  <section>
    <h2 class="ok">✅ O'rnatish tugadi</h2>
    <p>Admin panel: <a href="<?= h($done['url']) ?>/admin/"><?= h($done['url']) ?>/admin/</a></p>
    <?php if ($done['bot']): ?>
      <p>Bot: <a href="https://t.me/<?= h($done['bot']['username']) ?>">@<?= h($done['bot']['username']) ?></a> —
        <?= !empty($done['webhook']['ok']) ? '<span class="ok">webhook ulandi</span>' : '<span class="bad">webhook ulanmadi: ' . h($done['webhook']['description'] ?? '') . '. Sayt HTTPS bo\'lishi kerak. Admin paneldan qayta ulang.</span>' ?></p>
    <?php endif; ?>
    <p>Endi botga kirib <b>/start</b> bosing. Siz tizim admini bo'lasiz.</p>
    <p>Cron (cPanel → Cron Jobs, har 5 daqiqada):<br><code>php <?= h(ROOT) ?>/cron.php</code><br>
      <small>Cron qo'ymasangiz ham bot har so'rovda avtomatik vazifalarni bajaradi, lekin cron ishonchliroq.</small></p>
    <p><?= $done['deleted'] ? '<span class="ok">Installer xavfsizlik uchun o\'chirildi.</span>' : '<span class="bad">Installer\'ni o\'chirib bo\'lmadi. <b>install</b> papkasini hostingdan qo\'lda o\'chiring.</span>' ?></p>
  </section>

<?php elseif ($installed): ?>
  <section>
    <h2>Loyiha allaqachon o'rnatilgan</h2>
    <p>Qayta o'rnatish uchun <code>config/config.php</code> faylini o'chiring. Xavfsizlik uchun <b>install</b> papkasini o'chirib qo'ying.</p>
  </section>

<?php else: ?>
  <section>
    <h2>1. Server tekshiruvi</h2>
    <ul class="req">
      <?php foreach ($checks as $label => $ok): ?>
        <li class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? '✔' : '✘' ?> <?= h($label) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if (!$checksOk): ?><p class="bad">Qizil bandlarni hosting panelida tuzating, keyin sahifani yangilang.</p><?php endif; ?>
  </section>

  <?php if ($errors): ?>
    <section class="errors"><?php foreach ($errors as $err): ?><div>• <?= h($err) ?></div><?php endforeach; ?></section>
  <?php endif; ?>

  <?php if ($checksOk): ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
    <section>
      <h2>2. Ma'lumotlar bazasi</h2>
      <small>Hosting panelida (cPanel → MySQL Databases) avval baza va foydalanuvchi yarating.</small>
      <div class="row">
        <div><label>Server</label><input name="db_host" value="<?= h($v['db_host']) ?>" required></div>
        <div><label>Port</label><input name="db_port" value="<?= h($v['db_port']) ?>" inputmode="numeric"></div>
      </div>
      <label>Baza nomi</label><input name="db_name" value="<?= h($v['db_name']) ?>" required>
      <label>Foydalanuvchi</label><input name="db_user" value="<?= h($v['db_user']) ?>" required>
      <label>Parol</label><input name="db_pass" type="password" value="<?= h($v['db_pass']) ?>">
    </section>

    <section>
      <h2>3. Zal va zaxira panel</h2>
      <label>Zal nomi</label><input name="app_name" value="<?= h($v['app_name']) ?>">
      <label>Ostidagi yozuv</label><input name="app_sub" value="<?= h($v['app_sub']) ?>">
      <label>Sayt manzili <small>Bot ishlashi uchun https:// bo'lishi shart</small></label><input name="app_url" value="<?= h($v['app_url']) ?>" required>
      <small>Login va parol zaxira web panel uchun: bot ishlamay qolsa ham /admin orqali tizimni tuzatasiz.</small>
      <label>Admin login</label><input name="admin_login" value="<?= h($v['admin_login']) ?>" required>
      <label>Admin paroli <small>Kamida 8 ta belgi</small></label><input name="admin_pass" type="password" minlength="8" required>
    </section>

    <section>
      <h2>4. Telegram bot</h2>
      <label>Bot tokeni <small>@BotFather → /newbot</small></label>
      <input name="bot_token" value="<?= h($v['bot_token']) ?>" placeholder="123456:ABC-...">
      <label>Tizim admini Telegram ID <small>Sizning ID raqamingiz (@userinfobot). Bir nechta bo'lsa vergul bilan</small></label>
      <input name="admin_ids" value="<?= h($v['admin_ids']) ?>" inputmode="numeric">
    </section>

    <section>
      <h2>5. Vznos uchun karta (ixtiyoriy)</h2>
      <small>Sportchilar shu kartaga o'tkazib, chekni ilovaga yuklaydi. Keyin ilovadan o'zgartirsa bo'ladi.</small>
      <label>Karta raqami</label><input name="card_number" value="<?= h($v['card_number']) ?>" inputmode="numeric" placeholder="8600 0000 0000 0000">
      <label>Karta egasi</label><input name="card_holder" value="<?= h($v['card_holder']) ?>">
    </section>

    <button type="submit">O'rnatish</button>
  </form>
  <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
