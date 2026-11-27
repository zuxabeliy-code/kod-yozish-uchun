<?php
declare(strict_types=1);

// Zaxira web panel: bot yoki ilova ishlamay qolsa ham tizimni shu yerdan tuzatasiz.
require dirname(__DIR__) . '/bootstrap.php';
session_start_safe();
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

$page = (string)($_GET['p'] ?? 'app');
$flash = [];

if ($page === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: ./');
    exit;
}

// iPhone/Android bosh ekraniga "ilova" bo'lib qo'shilishi uchun
function pwa_meta(): string
{
    return '<link rel="manifest" href="manifest.php"><meta name="theme-color" content="#0b0b0c">'
        . '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">'
        . '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><meta name="apple-mobile-web-app-title" content="FC Admin">'
        . '<link rel="apple-touch-icon" href="icon-180.png"><link rel="icon" href="icon-192.png">';
}

function head(string $title): void
{
    $accent = '#D4FF00';
    try {
        $a = setting('accent');
        if (preg_match('~^#[0-9a-fA-F]{6}$~', $a)) {
            $accent = $a;
        }
    } catch (Throwable $ex) {
    }
    echo '<!doctype html><html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . pwa_meta() . '<title>' . e($title) . '</title><style>
:root{--acc:' . $accent . ';--bg:#0b0b0c;--card:#151618;--line:#2a2b2e;--fg:#f2f2f0;--mute:#8d9094;--ok:#3ddc84;--warn:#ffb020;--bad:#ff4d5e}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--fg);font:15px/1.5 Inter,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
nav{display:flex;flex-wrap:wrap;gap:4px;padding:10px 16px;background:#101113;border-bottom:1px solid var(--line);align-items:center}
nav b{font:800 italic 20px/1 system-ui;margin-right:10px;letter-spacing:.5px}
nav a{padding:7px 12px;border-radius:9px;color:var(--mute);text-decoration:none;font-weight:600}nav a.on{background:var(--acc);color:#0b0b0b}nav .sp{flex:1}
main{max-width:900px;margin:0 auto;padding:22px 16px 60px}main.narrow{max-width:380px;padding-top:14vh}
h1{font-size:24px;margin:0 0 4px}h2{font-size:17px;margin:0 0 10px}.sub{color:var(--mute);margin:0 0 18px}
.card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:16px;margin-bottom:14px}
.chk{display:flex;gap:12px;align-items:center;padding:12px 0;border-bottom:1px solid var(--line)}.chk:last-child{border:0}
.dot{width:12px;height:12px;border-radius:50%;flex:none}.ok .dot{background:var(--ok)}.warn .dot{background:var(--warn)}.fail .dot{background:var(--bad);box-shadow:0 0 0 4px rgba(255,77,94,.18)}
.chk .t{flex:1;min-width:0}.chk .t span{display:block;color:var(--mute);font-size:13px;word-break:break-word}
.big{display:flex;align-items:center;gap:16px}.big .st{font-size:30px;font-weight:800}
label{display:block;font-weight:600;margin:10px 0 4px;font-size:13px;color:var(--mute)}
input,select{width:100%;padding:11px 12px;border:1px solid var(--line);border-radius:10px;font:inherit;background:#1c1d20;color:var(--fg)}
button,.btn{display:inline-block;margin-top:12px;padding:12px 18px;border:0;border-radius:11px;background:var(--acc);color:#0b0b0b;font:700 15px system-ui,sans-serif;cursor:pointer;text-decoration:none}
button.ghost{background:#222327;color:var(--fg);border:1px solid var(--line)}button.sm{margin:0;padding:8px 12px;font-size:13px}button.red{background:rgba(255,77,94,.16);color:var(--bad)}
.flash{background:var(--card);border-left:4px solid var(--acc);padding:10px 14px;margin-bottom:8px;border-radius:8px}
.tbl{overflow-x:auto}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:9px 8px;border-bottom:1px solid var(--line);white-space:nowrap;font-size:14px}th{color:var(--mute);font-weight:600}
code{background:#1c1d20;padding:2px 6px;border-radius:6px;word-break:break-all;font-size:13px}.bad{color:var(--bad)}.okc{color:var(--ok)}.mute{color:var(--mute)}
form.inline{display:inline}
</style></head><body>';
}

// ===== Kirish =====
if (empty($_SESSION['admin_id'])) {
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $_SESSION['fails'] = $_SESSION['fails'] ?? 0;
        if ($_SESSION['fails'] >= 5 && time() - ($_SESSION['fail_time'] ?? 0) < 300) {
            $error = "Ko'p urinish. 5 daqiqadan keyin qayta urinib ko'ring.";
        } else {
            $login = trim((string)($_POST['login'] ?? ''));
            try {
                $a = row('SELECT * FROM admins WHERE login = ?', [$login]);
            } catch (Throwable $ex) {
                // Baza ishlamasa: config'dagi favqulodda kirish
                $p = (array)cfg('panel', []);
                $a = ($p && hash_equals((string)$p['login'], $login)) ? ['id' => 0, 'password_hash' => (string)$p['hash']] : null;
            }
            if ($a && password_verify((string)($_POST['password'] ?? ''), $a['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int)$a['id'] ?: -1;
                $_SESSION['fails'] = 0;
                header('Location: ./');
                exit;
            }
            if (!$error) {
                $_SESSION['fails']++;
                $_SESSION['fail_time'] = time();
                $error = "Login yoki parol noto'g'ri.";
            }
        }
    }
    head('FC Admin');
    echo '<main class="narrow"><div style="text-align:center;margin-bottom:18px"><img src="icon-192.png" alt="" width="84" height="84" style="border-radius:20px"></div><h1 style="text-align:center">Admin panel</h1><p class="sub" style="text-align:center">' . e(setting('brand_name')) . '</p>';
    if ($error) {
        echo '<p class="bad">' . e($error) . '</p>';
    }
    echo '<form method="post" class="card">' . csrf_field()
        . '<label>Login</label><input name="login" required autofocus autocomplete="username">'
        . '<label>Parol</label><input name="password" type="password" required autocomplete="current-password">'
        . '<button style="width:100%">Kirish</button></form>'
        . '<p class="mute" style="font-size:13px;text-align:center">iPhone: Safari → Ulashish → «Bosh ekranga qo\'shish».<br>Android: Chrome → ⋮ → «Bosh ekranga qo\'shish».</p></main></body></html>';
    exit;
}

// ===== Asosiy admin ilova (bitta sahifa) =====
if ($page === 'app') {
    $v = static fn(string $f): string => (string)@filemtime(ROOT . '/app/' . $f);
    $accent = preg_match('~^#[0-9a-fA-F]{6}$~', setting('accent')) ? setting('accent') : '#D4FF00';
    echo '<!doctype html><html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">'
        . pwa_meta() . '<title>FC Admin</title>'
        . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,700;1,700;1,800&family=Inter:wght@400;500;600;700;800&display=swap" media="print" onload="this.media=\'all\'">'
        . '<link rel="stylesheet" href="../app/asset.php?f=app.css&amp;v=' . $v('app.css') . '"><style id="brand-css"></style>'
        . '<style>body{padding-top:env(safe-area-inset-top,0px)}.top{top:env(safe-area-inset-top,0px)}</style></head><body>'
        . '<div class="boot" id="boot"><svg class="hex" viewBox="0 0 100 100"><polygon points="50,4 92,27 92,73 50,96 8,73 8,27" fill="none" stroke="' . e($accent) . '" stroke-width="7"/></svg></div>'
        . '<header class="top" id="top"></header><div id="modes"></div><div id="safe"></div><main id="main" class="anim"></main><nav class="nav" id="nav"></nav>'
        . '<div class="toast" id="toast"><div class="ic" id="toastIc">✓</div><div id="toastText"></div></div><canvas class="confetti" id="confetti"></canvas><div id="sheetRoot"></div>'
        . '<script>window.FC_WEB = ' . json_encode(['csrf' => csrf_token(), 'api' => '../app/api.php', 'rescue' => './?p=health', 'logout' => './?p=logout']) . ';</script>'
        . '<script src="../app/asset.php?f=vendor/qrcode.js&amp;v=' . $v('vendor/qrcode.js') . '"></script><script src="../app/asset.php?f=app.js&amp;v=' . $v('app.js') . '"></script></body></html>';
    exit;
}
$admin = ['id' => null, 'first_name' => 'Web admin', 'last_name' => '', 'tg_id' => 0];

// ===== Amallar =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = (string)($_POST['act'] ?? '');
    try {
        switch ($act) {
            case 'fix_all':
                $r = health_fix_all($admin);
                $flash = array_merge(['🛠 Tuzatish tugadi'], $r['done']);
                break;
            case 'fix_one':
                $flash[] = health_fix_one((string)($_POST['k'] ?? '')) ?? 'Bu bandni avtomatik tuzatib bo\'lmaydi';
                break;
            case 'backup':
                $f = backup_create('qolda');
                $flash[] = '✅ Zaxira olindi: ' . basename($f);
                break;
            case 'backup_send':
                $b = backups_list();
                if ($b) {
                    backup_send_to_admins(backup_dir() . '/' . $b[0]['file']);
                    $flash[] = '✅ Oxirgi zaxira adminlarning Telegramiga yuborildi';
                }
                break;
            case 'restore':
                if (trim((string)($_POST['confirm'] ?? '')) !== 'TIKLASH') {
                    $flash[] = "❌ Tasdiqlash uchun TIKLASH deb yozing.";
                    break;
                }
                backup_restore((string)($_POST['file'] ?? ''), $admin);
                $flash[] = '✅ Baza zaxiradan tiklandi. Tiklashdan oldingi holat ham zaxiraga saqlandi.';
                break;
            case 'safe_on':
                setting_set('safe_mode', '1');
                log_action($admin, 'Xavfsiz rejim yoqildi');
                $flash[] = "🛡 Xavfsiz rejim yoqildi: faqat asosiy funksiyalar (anketa, karta, davomat, to'lov) ishlaydi.";
                break;
            case 'safe_off':
                setting_set('safe_mode', '0');
                log_action($admin, "Xavfsiz rejim o'chirildi");
                $flash[] = "✅ Xavfsiz rejim o'chirildi.";
                break;
            case 'cron':
                $r = cron_run(true);
                $flash[] = '✅ Avtomatik vazifalar bajarildi: ' . json_encode($r, JSON_UNESCAPED_UNICODE);
                break;
            case 'token':
                $tok = trim((string)($_POST['token'] ?? ''));
                $GLOBALS['CONFIG']['bot']['token'] = $tok;
                $me = tg('getMe');
                if (!$me) {
                    $flash[] = '❌ Bu token ishlamadi. @BotFather dan qayta nusxalang.';
                    break;
                }
                $GLOBALS['CONFIG']['bot']['username'] = $me['result']['username'] ?? '';
                config_save($GLOBALS['CONFIG']);
                tg_set_webhook();
                $flash[] = '✅ Token yangilandi va webhook ulandi: @' . e($GLOBALS['CONFIG']['bot']['username']);
                break;
            case 'admin_ids':
                $ids = array_values(array_filter(array_map('intval', preg_split('~[\s,]+~', (string)($_POST['ids'] ?? '')))));
                if (!$ids) {
                    $flash[] = '❌ Kamida bitta ID kiriting.';
                    break;
                }
                $GLOBALS['CONFIG']['bot']['admin_ids'] = $ids;
                config_save($GLOBALS['CONFIG']);
                $flash[] = '✅ Tizim adminlari saqlandi.';
                break;
            case 'password':
                $new = (string)($_POST['new'] ?? '');
                if (strlen($new) < 8) {
                    $flash[] = "❌ Parol kamida 8 ta belgi bo'lsin.";
                } else {
                    $hash = password_hash($new, PASSWORD_DEFAULT);
                    q('UPDATE admins SET password_hash = ? WHERE id = ?', [$hash, $_SESSION['admin_id']]);
                    $GLOBALS['CONFIG']['panel']['hash'] = $hash;
                    config_save($GLOBALS['CONFIG']);
                    $flash[] = '✅ Parol yangilandi.';
                }
                break;
        }
    } catch (Throwable $ex) {
        $flash[] = '❌ Xato: ' . $ex->getMessage();
        log_msg('admin', $act . ': ' . $ex->getMessage());
    }
}

function config_save(array $c): void
{
    $php = "<?php\n// Installer yaratgan. Bu faylni hech kimga bermang.\nreturn " . var_export($c, true) . ";\n";
    if (@file_put_contents(CONFIG_FILE, $php, LOCK_EX) === false) {
        throw new RuntimeException("config/config.php ga yozib bo'lmadi");
    }
}

head('Zaxira panel');
$tabs = ['health' => 'Tizim holati', 'backups' => 'Zaxiralar', 'settings' => 'Sozlamalar', 'log' => 'Jurnal'];
echo '<nav><a href="./" style="padding-left:0">← Admin</a><b>Favqulodda</b>';
foreach ($tabs as $k => $label) {
    echo '<a href="?p=' . $k . '"' . ($page === $k ? ' class="on"' : '') . '>' . $label . '</a>';
}
echo '<span class="sp"></span><a href="?p=logout">Chiqish</a></nav><main>';
foreach ($flash as $f) {
    echo '<div class="flash">' . e($f) . '</div>';
}

switch ($page) {
    case 'backups':
        echo '<h1>Zaxiralar</h1><p class="sub">Har kuni 03:00 dan keyin avtomatik olinadi va Telegramga yuboriladi. Oxirgi 14 tasi saqlanadi.</p>';
        echo '<div class="card"><form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="act" value="backup"><button>Hozir zaxira olish</button></form> '
            . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="act" value="backup_send"><button class="ghost">Oxirgisini Telegramga yuborish</button></form></div>';
        $list = backups_list();
        echo '<div class="card"><h2>Zaxiradan tiklash</h2><p class="mute">Tiklashdan oldin hozirgi holat ham avtomatik saqlanadi, ya\'ni bu amalni ortga qaytarsa bo\'ladi.</p>';
        if ($list) {
            echo '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="restore"><label>Zaxira</label><select name="file">';
            foreach ($list as $b) {
                echo '<option value="' . e($b['file']) . '">' . date('d.m.Y H:i', $b['time']) . ' · ' . e(preg_replace('~^zaxira-[0-9-]+-|\.sql\.gz$~', '', $b['file'])) . ' · ' . round($b['size'] / 1024) . ' KB</option>';
            }
            echo '</select><label>Tasdiqlash uchun <b>TIKLASH</b> deb yozing</label><input name="confirm" autocomplete="off"><button class="red">Tiklash</button></form>';
        } else {
            echo '<p class="mute">Hali zaxira yo\'q.</p>';
        }
        echo '</div>';
        break;

    case 'settings':
        $cron = base_dir() . '/cron.php?key=' . cron_key();
        echo '<h1>Sozlamalar</h1><p class="sub">Favqulodda holatlar uchun</p>'
            . '<div class="card"><h2>Bot tokeni</h2><p class="mute">Token o\'g\'irlansa yoki @BotFather\'da yangilansa, yangisini shu yerga kiriting.</p><form method="post">' . csrf_field()
            . '<input type="hidden" name="act" value="token"><input name="token" placeholder="123456:ABC..." autocomplete="off" required><button>Saqlash va ulash</button></form></div>'
            . '<div class="card"><h2>Tizim adminlari (Telegram ID)</h2><form method="post">' . csrf_field()
            . '<input type="hidden" name="act" value="admin_ids"><input name="ids" value="' . e(implode(', ', (array)cfg('bot.admin_ids', []))) . '"><button>Saqlash</button></form></div>'
            . '<div class="card"><h2>Cron</h2><p class="mute">cPanel → Cron Jobs, har 5 daqiqada:</p><p><code>php ' . e(ROOT) . '/cron.php</code></p>'
            . '<p class="mute">yoki URL orqali:</p><p><code>' . e($cron) . '</code></p></div>'
            . '<div class="card"><h2>Panel paroli</h2><form method="post">' . csrf_field()
            . '<input type="hidden" name="act" value="password"><input name="new" type="password" minlength="8" required autocomplete="new-password"><button>Saqlash</button></form></div>';
        break;

    case 'log':
        try { q('SELECT 1'); } catch (Throwable $ex) { echo '<p class="bad">Baza ishlamayapti.</p>'; break; }
        echo '<h1>Faollik jurnali</h1><p class="sub">Kim nima qilgani, oxirgi 200 ta</p><div class="card tbl"><table><tr><th>Vaqt</th><th>Kim</th><th>Amal</th></tr>';
        foreach (q('SELECT * FROM activity_log ORDER BY id DESC LIMIT 200')->fetchAll() as $r) {
            echo '<tr><td>' . e(date('d.m H:i', strtotime($r['created_at']))) . '</td><td>' . e($r['who']) . '</td><td>' . e($r['action']) . '</td></tr>';
        }
        echo '</table></div>';
        break;

    default:
        $checks = health_checks();
        $sum = health_summary($checks);
        $label = ['ok' => ['Hammasi ishlayapti', 'okc'], 'warn' => ["E'tibor kerak", ''], 'fail' => ['Muammo bor', 'bad']][$sum];
        echo '<h1>Tizim holati</h1><p class="sub">Har bir qism tekshiriladi. Muammo bo\'lsa bir tugma bilan tuzating.</p>';
        echo '<div class="card big ' . $sum . '"><span class="dot" style="width:18px;height:18px"></span><div style="flex:1"><div class="st ' . $label[1] . '">' . $label[0] . '</div><span class="mute">Tekshirildi: ' . date('H:i:s') . '</span></div>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="fix_all"><button>🛠 Hammasini tuzatish</button></form></div>';
        echo '<div class="card">';
        foreach ($checks as $c) {
            echo '<div class="chk ' . $c['status'] . '"><span class="dot"></span><div class="t"><b>' . e($c['name']) . '</b><span>' . e($c['msg']) . '</span></div>';
            if ($c['status'] !== 'ok' && $c['fixable']) {
                echo '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="fix_one"><input type="hidden" name="k" value="' . e($c['k']) . '"><button class="sm">Tuzatish</button></form>';
            }
            echo '</div>';
        }
        echo '</div>';
        $safe = setting('safe_mode') === '1';
        echo '<div class="card"><h2>🛡 Xavfsiz rejim</h2><p class="mute">Biror funksiya xato bersa, xavfsiz rejimni yoqing: faqat asosiy qism (anketa, karta, davomat, to\'lov) ishlaydi, qolganlari vaqtincha o\'chadi. Ma\'lumotlar o\'chmaydi.</p>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="' . ($safe ? 'safe_off' : 'safe_on') . '"><button class="' . ($safe ? '' : 'ghost') . '">' . ($safe ? 'Xavfsiz rejimni o\'chirish' : 'Xavfsiz rejimni yoqish') . '</button></form></div>';
        echo '<div class="card"><h2>⏱ Avtomatik vazifalar</h2><p class="mute">Avto "chiqdi", eslatmalar, tabriklar, zaxira.</p><form method="post">' . csrf_field() . '<input type="hidden" name="act" value="cron"><button class="ghost">Hozir ishga tushirish</button></form></div>';
}
echo '</main></body></html>';
