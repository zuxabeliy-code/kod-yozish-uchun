<?php
declare(strict_types=1);

// ===== Tizim holati, avtomatik tuzatish, zaxira va cron =====

const APP_TABLES = ['admins', 'settings', 'features', 'users', 'athletes', 'shifts', 'athlete_shifts', 'payments', 'attendance', 'day_plans', 'card_orders', 'notif_sent', 'activity_log', 'invites',
    'athlete_users', 'link_tokens', 'transactions', 'products', 'bar_orders', 'scheduled_msgs'];
const APP_DIRS = ['storage/logs', 'storage/backups', 'storage/cache', 'storage/code_backups', 'uploads/photos', 'uploads/receipts'];

// Har bir tekshiruv: key, nomi, holat (ok | warn | fail), izoh, tuzatsa bo'ladimi
function health_checks(): array
{
    $out = [];
    $add = function (string $k, string $name, string $st, string $msg, bool $fixable = false) use (&$out) {
        $out[] = ['k' => $k, 'name' => $name, 'status' => $st, 'msg' => $msg, 'fixable' => $fixable];
    };

    $add('php', 'PHP versiyasi', version_compare(PHP_VERSION, '7.4.0', '>=') ? 'ok' : 'fail', 'PHP ' . PHP_VERSION);
    $miss = array_filter(['pdo_mysql', 'curl', 'json', 'mbstring'], fn($e) => !extension_loaded($e));
    $add('ext', 'PHP kengaytmalari', $miss ? 'fail' : 'ok', $miss ? 'Yetishmaydi: ' . implode(', ', $miss) . '. Hosting panelida yoqing.' : 'Hammasi bor');

    $dbOk = false;
    try {
        db()->query('SELECT 1');
        $dbOk = true;
        $add('db', "Ma'lumotlar bazasi", 'ok', 'Ulangan');
    } catch (Throwable $ex) {
        $add('db', "Ma'lumotlar bazasi", 'fail', "Ulanib bo'lmadi: " . $ex->getMessage());
    }

    if ($dbOk) {
        $have = array_map('strtolower', q('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        $missing = array_diff(APP_TABLES, $have);
        $add('tables', 'Jadvallar', $missing ? 'fail' : 'ok', $missing ? "Yo'q: " . implode(', ', $missing) : count(APP_TABLES) . ' ta jadval joyida', (bool)$missing);
    }

    $bad = array_filter(APP_DIRS, fn($d) => !is_dir(ROOT . '/' . $d) || !is_writable(ROOT . '/' . $d));
    $add('dirs', 'Papkalar', $bad ? 'fail' : 'ok', $bad ? 'Yozib bo\'lmaydi: ' . implode(', ', $bad) : 'Yozish mumkin', (bool)$bad);

    $free = @disk_free_space(ROOT);
    if ($free !== false) {
        $mb = (int)($free / 1048576);
        $add('disk', "Diskdagi bo'sh joy", $mb < 50 ? 'fail' : ($mb < 300 ? 'warn' : 'ok'), $mb . ' MB', $mb < 300);
    }

    $me = cfg('bot.token') ? tg('getMe') : null;
    $add('bot', 'Telegram bot', $me ? 'ok' : 'fail', $me ? '@' . ($me['result']['username'] ?? '') : 'Token ishlamayapti yoki Telegram bilan aloqa yo\'q');

    if ($me) {
        $wh = tg('getWebhookInfo');
        $w = $wh['result'] ?? [];
        $url = (string)($w['url'] ?? '');
        $lastErr = (int)($w['last_error_date'] ?? 0);
        $pending = (int)($w['pending_update_count'] ?? 0);
        if ($url !== webhook_url()) {
            $add('webhook', 'Webhook', 'fail', $url === '' ? 'Ulanmagan' : 'Boshqa manzilga ulangan', true);
        } elseif ($lastErr > time() - 900) {
            $add('webhook', 'Webhook', 'warn', 'Oxirgi xato: ' . ($w['last_error_message'] ?? '') . " ({$pending} ta kutilmoqda)", true);
        } else {
            $add('webhook', 'Webhook', 'ok', 'Ishlayapti' . ($pending ? ", {$pending} ta navbatda" : ''));
        }
    }

    if ($dbOk) {
        $last = (int)setting('cron_last_run');
        $ago = time() - $last;
        $add('cron', 'Avtomatik vazifalar (cron)', $last === 0 ? 'warn' : ($ago > 1800 ? 'fail' : ($ago > 600 ? 'warn' : 'ok')),
            $last === 0 ? 'Hali ishlamagan' : 'Oxirgi marta ' . human_ago($ago) . ' oldin', true);

        $b = backups_list();
        $bt = $b ? $b[0]['time'] : 0;
        $add('backup', 'Zaxira nusxa', !$b ? 'warn' : (time() - $bt > 2 * 86400 ? 'warn' : 'ok'),
            $b ? 'Oxirgisi ' . human_ago(time() - $bt) . ' oldin, jami ' . count($b) . ' ta' : 'Hali zaxira yo\'q', true);

        $add('safe', 'Xavfsiz rejim', setting('safe_mode') === '1' ? 'warn' : 'ok',
            setting('safe_mode') === '1' ? "Yoqilgan: faqat asosiy funksiyalar ishlayapti" : "O'chiq, hamma funksiyalar ishlayapti", setting('safe_mode') === '1');
    }

    $log = ROOT . '/storage/logs/php-error.log';
    $n = 0;
    if (is_file($log) && filemtime($log) > time() - 86400) {
        $tail = (string)@file_get_contents($log, false, null, max(0, filesize($log) - 65536));
        $since = time() - 86400;
        foreach (explode("\n", $tail) as $line) {
            if (preg_match('~^\[(\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2})~', $line, $m) && strtotime($m[1]) >= $since) {
                $n++;
            }
        }
    }
    $add('errors', 'Xatolar (24 soat)', $n > 20 ? 'warn' : 'ok', $n . ' ta yozuv', $n > 0);

    return $out;
}

function human_ago(int $sec): string
{
    if ($sec < 90) {
        return $sec . ' soniya';
    }
    if ($sec < 5400) {
        return (int)round($sec / 60) . ' daqiqa';
    }
    if ($sec < 172800) {
        return (int)round($sec / 3600) . ' soat';
    }
    return (int)round($sec / 86400) . ' kun';
}

function health_summary(array $checks): string
{
    $st = array_column($checks, 'status');
    return in_array('fail', $st, true) ? 'fail' : (in_array('warn', $st, true) ? 'warn' : 'ok');
}

// Bir tugma bilan tuzatish. Avval zaxira oladi, keyin muammolarni tuzatadi.
function health_fix_all(?array $by = null): array
{
    $done = [];
    $before = health_checks();
    $failing = array_filter($before, fn($c) => $c['status'] !== 'ok');
    if (!$failing) {
        return ['done' => ['Hamma narsa joyida, tuzatish shart emas.'], 'checks' => $before];
    }
    $dbOk = !in_array('db', array_column(array_filter($before, fn($c) => $c['status'] === 'fail'), 'k'), true);

    if ($dbOk) {
        try {
            backup_create('tuzatishdan-oldin');
            $done[] = 'Tuzatishdan oldin zaxira olindi';
        } catch (Throwable $ex) {
            $done[] = 'Zaxira olinmadi: ' . $ex->getMessage();
        }
    }
    foreach ($failing as $c) {
        try {
            $r = health_fix_one($c['k']);
            if ($r !== null) {
                $done[] = $r;
            }
        } catch (Throwable $ex) {
            $done[] = $c['name'] . ': tuzatib bo\'lmadi (' . $ex->getMessage() . ')';
        }
    }
    $after = health_checks();
    log_action($by, 'Tizimni tuzatish bosildi: ' . health_summary($after));
    return ['done' => $done, 'checks' => $after];
}

function health_fix_one(string $k): ?string
{
    switch ($k) {
        case 'tables':
            schema_apply();
            return "Yetishmagan jadvallar qayta yaratildi";
        case 'dirs':
            foreach (APP_DIRS as $d) {
                @mkdir(ROOT . '/' . $d, 0755, true);
            }
            return 'Papkalar yaratildi';
        case 'webhook':
            return tg_set_webhook() ? 'Webhook qayta ulandi' : "Webhook ulanmadi: sayt HTTPS ekanini tekshiring";
        case 'cron':
            cron_run(true);
            return 'Avtomatik vazifalar ishga tushirildi';
        case 'backup':
            backup_create('qolda');
            return 'Yangi zaxira olindi';
        case 'disk':
            $n = backups_prune(5);
            log_rotate(true);
            return "Eski zaxiralar ({$n} ta) va loglar tozalandi";
        case 'errors':
            log_rotate(true);
            return 'Xatolar logi arxivlandi';
        case 'safe':
            setting_set('safe_mode', '0');
            return "Xavfsiz rejim o'chirildi";
    }
    return null;
}

function schema_apply(): void
{
    $sql = (string)file_get_contents(ROOT . '/database/schema.sql');
    $sql = preg_replace('~^\s*--.*$~m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        db()->exec($stmt);
    }
    foreach (DEFAULT_SETTINGS as $k => $v) {
        q('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
    }
    foreach (FEATURES as $k => $f) {
        q('INSERT IGNORE INTO features (k, enabled) VALUES (?, 1)', [$k]);
    }
    settings_all(true);
}

function column_exists(string $table, string $col): bool
{
    return (bool)row('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $col]);
}

// Eski versiyadan yangisiga o'tish. Takror ishga tushsa ham zarar qilmaydi.
function db_migrate(): void
{
    $lock = ROOT . '/storage/cache/migrate.lock';
    @mkdir(dirname($lock), 0755, true);
    $fh = @fopen($lock, 'c');
    if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) {
        return;
    }
    $from = (int)setting('schema_version');
    if ($from >= 1 && $from < DB_VERSION) {
        try {
            backup_create('yangilashdan-oldin');
        } catch (Throwable $ex) {
            log_msg('migrate', 'zaxira: ' . $ex->getMessage());
        }
    }
    schema_apply();
    if (!column_exists('athletes', 'balance')) {
        db()->exec('ALTER TABLE athletes ADD COLUMN balance INT NOT NULL DEFAULT 0 AFTER paid_until');
    }
    db()->exec('ALTER TABLE athletes MODIFY parent_user_id INT NULL');
    // v1: ota-ona va o'z akkaunti endi athlete_users jadvalida
    db()->exec("INSERT IGNORE INTO athlete_users (athlete_id, user_id, relation) SELECT id, parent_user_id, 'parent' FROM athletes WHERE parent_user_id IS NOT NULL");
    db()->exec("INSERT IGNORE INTO athlete_users (athlete_id, user_id, relation) SELECT id, own_user_id, 'self' FROM athletes WHERE own_user_id IS NOT NULL");
    // v1: zal egasi va trener endi bitta rol
    db()->exec("UPDATE users SET role = 'coach' WHERE role = 'owner'");
    db()->exec("UPDATE invites SET role = 'coach' WHERE role = 'owner'");
    db()->exec("DELETE FROM settings WHERE k = 'coach_perms'");
    if (setting('mcp_key') === '') {
        setting_set('mcp_key', rand_token(20));
    }
    setting_set('schema_version', (string)DB_VERSION);
    // Menyu tugmasi (ilova) qayta o'rnatiladi
    if (cfg('bot.token')) {
        tg('setChatMenuButton', ['menu_button' => ['type' => 'web_app', 'text' => 'Ilova', 'web_app' => ['url' => app_url()]]]);
    }
    log_action(null, 'Baza yangilandi: v' . $from . ' → v' . DB_VERSION);
    flock($fh, LOCK_UN);
}

function log_rotate(bool $force = false): void
{
    foreach (glob(ROOT . '/storage/logs/*.log') ?: [] as $f) {
        if ($force || filesize($f) > 2 * 1048576) {
            @rename($f, $f . '.' . date('Ymd-His') . '.old');
        }
    }
    $old = glob(ROOT . '/storage/logs/*.old') ?: [];
    rsort($old);
    foreach (array_slice($old, 10) as $f) {
        @unlink($f);
    }
}

// ===== Zaxira nusxa =====
function backup_dir(): string
{
    return ROOT . '/storage/backups';
}

function backup_create(string $label = 'auto'): string
{
    @mkdir(backup_dir(), 0755, true);
    $pdo = db();
    $lines = ['-- FIGHT CLUB zaxira ' . date('Y-m-d H:i:s'), 'SET FOREIGN_KEY_CHECKS=0;'];
    $have = array_map('strtolower', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
    foreach (APP_TABLES as $t) {
        if (!in_array($t, $have, true)) {
            continue; // yo'qolgan jadvalni o'tkazib yuboramiz, qolganlari saqlanadi
        }
        $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM); // tekshir:ok ($t qat'iy ro'yxatdan)
        if (!$create) {
            continue;
        }
        $lines[] = "DROP TABLE IF EXISTS `$t`;";
        $lines[] = str_replace("\n", ' ', $create[1]) . ';';
        $st = $pdo->query("SELECT * FROM `$t`"); // tekshir:ok
        $batch = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r);
            $batch[] = '(' . implode(',', $vals) . ')';
            if (count($batch) >= 200) {
                $lines[] = "INSERT INTO `$t` VALUES " . implode(',', $batch) . ';';
                $batch = [];
            }
        }
        if ($batch) {
            $lines[] = "INSERT INTO `$t` VALUES " . implode(',', $batch) . ';';
        }
    }
    $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';
    $label = preg_replace('~[^a-z0-9-]~', '', strtolower($label)) ?: 'auto';
    $file = backup_dir() . '/zaxira-' . date('Ymd-His') . '-' . $label . '.sql.gz';
    if (file_put_contents($file, gzencode(implode("\n", $lines) . "\n", 6), LOCK_EX) === false) {
        throw new RuntimeException('Zaxira faylini yozib bo\'lmadi');
    }
    @chmod($file, 0640);
    backups_prune(14);
    return $file;
}

function backups_list(): array
{
    $out = [];
    foreach (glob(backup_dir() . '/zaxira-*.sql.gz') ?: [] as $f) {
        $out[] = ['file' => basename($f), 'time' => filemtime($f), 'size' => filesize($f)];
    }
    usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}

function backups_prune(int $keep): int
{
    $n = 0;
    foreach (array_slice(backups_list(), $keep) as $b) {
        if (@unlink(backup_dir() . '/' . $b['file'])) {
            $n++;
        }
    }
    return $n;
}

// Zaxiradan tiklash. Oldin hozirgi holatning ham zaxirasini oladi.
function backup_restore(string $file, ?array $by = null): void
{
    $file = basename($file);
    $path = backup_dir() . '/' . $file;
    if (!preg_match('~^zaxira-[0-9-]+-[a-z0-9-]+\.sql\.gz$~', $file) || !is_file($path)) {
        throw new RuntimeException('Zaxira fayli topilmadi');
    }
    $sql = gzdecode((string)file_get_contents($path));
    if ($sql === false || strpos($sql, '-- FIGHT CLUB zaxira') !== 0) {
        throw new RuntimeException('Zaxira fayli buzilgan');
    }
    try {
        backup_create('tiklashdan-oldin');
    } catch (Throwable $ex) {
        // Baza butunlay ishlamasa ham tiklashni davom ettiramiz
    }
    foreach (explode("\n", $sql) as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '--') === 0) {
            continue;
        }
        db()->exec($line);
    }
    settings_all(true);
    log_action($by, 'Zaxiradan tiklandi: ' . $file);
}

function backup_send_to_admins(string $file): void
{
    foreach ((array)cfg('bot.admin_ids', []) as $id) {
        tg_document((int)$id, $file, '🗄 Kunlik zaxira nusxa · ' . date('d.m.Y H:i'));
    }
}

// ===== Cron: har 5 daqiqada (yoki webhook/ilova orqali o'zi) =====
function cron_due(): bool
{
    try {
        db()->query('SELECT 1');
        return time() - (int)setting('cron_last_run') >= 300;
    } catch (Throwable $ex) {
        return false;
    }
}

function cron_run(bool $force = false): array
{
    $lock = ROOT . '/storage/cache/cron.lock';
    $fh = @fopen($lock, 'c');
    if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) {
        return ['skipped' => 'boshqa cron ishlayapti'];
    }
    if (!$force && !cron_due()) {
        flock($fh, LOCK_UN);
        return ['skipped' => 'vaqti emas'];
    }
    setting_set('cron_last_run', (string)time());
    $res = [];
    $tasks = [
        'auto_checkout' => 'cron_auto_checkout',
        'reminders' => 'cron_reminders',
        'vznos' => 'cron_vznos',
        'payments_due' => 'cron_payment_due',
        'scheduled' => 'cron_scheduled',
        'birthday' => 'cron_birthday',
        'churn' => 'cron_churn',
        'backup' => 'cron_backup',
        'self_heal' => 'cron_self_heal',
    ];
    foreach ($tasks as $name => $fn) {
        try {
            $res[$name] = $fn();
        } catch (Throwable $ex) {
            $res[$name] = 'XATO: ' . $ex->getMessage();
            log_msg('cron', $name . ': ' . $ex->getMessage());
        }
    }
    log_rotate();
    flock($fh, LOCK_UN);
    return $res;
}

// Smen tugagach (yoki N soatdan keyin) "chiqdi" belgilanadi
// Sportchi qachon avtomatik "chiqdi" bo'ladi ($r: attendance qatori + shifts.end_time)
function auto_out_at(array $r): string
{
    $hours = max(1, (int)setting('checkout_hours'));
    if (setting('checkout_mode') === 'shift_end' && !empty($r['end_time'])) {
        $out = $r['day'] . ' ' . $r['end_time'];
        if (strtotime($out) >= strtotime($r['check_in'])) {
            return $out;
        }
    }
    return date('Y-m-d H:i:s', strtotime($r['check_in']) + 3600 * $hours);
}

function cron_auto_checkout(): int
{
    $mode = setting('checkout_mode');
    $hours = max(1, (int)setting('checkout_hours'));
    $rows = q("SELECT at.*, s.end_time FROM attendance at LEFT JOIN shifts s ON s.id = at.shift_id
               WHERE at.check_out IS NULL AND at.day >= DATE_SUB(CURDATE(), INTERVAL 2 DAY)")->fetchAll();
    $n = 0;
    foreach ($rows as $r) {
        $out = auto_out_at($r);
        if (strtotime($out) > time()) {
            continue;
        }
        q('UPDATE attendance SET check_out = ?, out_auto = 1 WHERE id = ? AND check_out IS NULL', [$out, $r['id']]);
        $a = athlete_get((int)$r['athlete_id']);
        if ($a && feature_on('checkin_notify')) {
            $mins = (int)round((strtotime($out) - strtotime($r['check_in'])) / 60);
            notify_athlete($a, 'n_checkout', ['time' => date('H:i', strtotime($out)), 'dur' => intdiv($mins, 60) . ':' . str_pad((string)($mins % 60), 2, '0', STR_PAD_LEFT)]);
        }
        $n++;
    }
    return $n;
}

// Mashg'ulotdan oldin eslatma + bugungi reja va kerakli narsalar
function cron_reminders(): int
{
    if (!feature_on('reminders')) {
        return 0;
    }
    $before = max(10, (int)setting('remind_before_min'));
    $wd = weekday_today();
    $n = 0;
    foreach (q('SELECT * FROM shifts WHERE active = 1')->fetchAll() as $s) {
        if (!shift_has_day($s, $wd)) {
            continue;
        }
        $start = strtotime(date('Y-m-d') . ' ' . $s['start_time']);
        $diff = $start - time();
        if ($diff > $before * 60 || $diff < 0) {
            continue;
        }
        $plan = feature_on('day_plan') ? day_plan_for($wd, (int)$s['id']) : null;
        $list = q("SELECT a.* FROM athletes a JOIN athlete_shifts x ON x.athlete_id = a.id WHERE x.shift_id = ? AND a.status = 'active'", [$s['id']])->fetchAll();
        foreach ($list as $a) {
            if (!notif_once('rem:' . date('Ymd') . ':' . $s['id'] . ':' . $a['id'])) {
                continue;
            }
            $extra = $plan ? "\n🥊 <b>" . e($plan['title']) . '</b>' . ($plan['note'] ? "\n" . e($plan['note']) : '') . ($plan['items'] ? "\n🎒 " . e(implode(', ', $plan['items'])) : '') : '';
            notify_athlete($a, 'n_remind', ['time' => substr($s['start_time'], 0, 5), 'shift' => e($s['name']), 'plan' => $extra]);
            $n++;
        }
    }
    return $n;
}

// Abonement tugagan va balansda pul bor sportchilardan vznos yechiladi
function cron_vznos(): int
{
    if (!feature_on('auto_vznos')) {
        return 0;
    }
    $n = 0;
    foreach (q("SELECT id FROM athletes WHERE status = 'active' AND (paid_until IS NULL OR paid_until < CURDATE()) AND balance > 0")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if (charge_vznos((int)$id)) {
            $n++;
        }
    }
    return $n;
}

// Balans yetmasa: tugashidan 3 kun oldin va tugagach (kuniga bir marta) eslatma
function cron_payment_due(): int
{
    if (!feature_on('reminders') || (int)date('G') < 10) {
        return 0;
    }
    $n = 0;
    $rows = q("SELECT * FROM athletes WHERE status = 'active' AND paid_until IS NOT NULL
               AND paid_until BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)")->fetchAll();
    foreach ($rows as $a) {
        $price = price_for((int)$a['shifts_count']);
        if ((int)$a['balance'] >= $price) {
            continue; // pul yetadi, vaqti kelganda o'zi yechiladi
        }
        $need = money($price - (int)$a['balance']);
        $expired = $a['paid_until'] < date('Y-m-d');
        $soon = $a['paid_until'] === date('Y-m-d', strtotime('+3 days')) || $a['paid_until'] === date('Y-m-d');
        if (($expired || $soon) && notif_once('due:' . $a['id'] . ':' . date('Ymd'))) {
            notify_athlete($a, $expired ? 'n_due_expired' : 'n_due_soon', ['date' => date('d.m.Y', strtotime($a['paid_until'])), 'need' => $need]);
            $n++;
        }
    }
    return $n;
}

// ===== Rejali xabarlar =====
const SCHED_TARGETS = ['all', 'athletes', 'debtors', 'staff'];

function sched_recipients(string $target): array
{
    if ($target === 'staff') {
        return array_map(fn($u) => (int)$u['tg_id'], staff_users('coach'));
    }
    if ($target === 'all') {
        return array_map('intval', q('SELECT tg_id FROM users WHERE is_blocked = 0')->fetchAll(PDO::FETCH_COLUMN));
    }
    $where = "a.status = 'active'";
    $args = [];
    if ($target === 'debtors') {
        $where .= ' AND (a.paid_until IS NULL OR a.paid_until < CURDATE())';
    } elseif (preg_match('~^shift:(\d+)$~', $target, $m)) {
        $where .= ' AND EXISTS (SELECT 1 FROM athlete_shifts x WHERE x.athlete_id = a.id AND x.shift_id = ?)';
        $args[] = (int)$m[1];
    }
    return array_map('intval', q("SELECT DISTINCT u.tg_id FROM athletes a JOIN athlete_users l ON l.athlete_id = a.id JOIN users u ON u.id = l.user_id AND u.is_blocked = 0 WHERE $where", $args)->fetchAll(PDO::FETCH_COLUMN));
}

function sched_due(array $m): bool
{
    $now = date('H:i');
    $today = date('Y-m-d');
    if (!$m['active'] || $m['time'] > $now || $m['last_sent'] === $today) {
        return false;
    }
    if ($m['kind'] === 'once') {
        return $m['run_date'] !== null && $m['run_date'] <= $today && $m['last_sent'] === null;
    }
    if ($m['kind'] === 'weekly') {
        return in_array((string)weekday_today(), explode(',', (string)$m['days']), true);
    }
    return true; // daily
}

function cron_scheduled(): int
{
    if (!feature_on('scheduled')) {
        return 0;
    }
    $sent = 0;
    foreach (q('SELECT * FROM scheduled_msgs WHERE active = 1')->fetchAll() as $m) {
        if (!sched_due($m)) {
            continue;
        }
        // Avval belgilaymiz: cron ikki marta ishlasa ham takror yuborilmaydi
        $st = q('UPDATE scheduled_msgs SET last_sent = CURDATE(), active = IF(kind = \'once\', 0, active) WHERE id = ? AND (last_sent IS NULL OR last_sent <> CURDATE())', [$m['id']]);
        if ($st->rowCount() !== 1) {
            continue;
        }
        @set_time_limit(0);
        foreach (sched_recipients((string)$m['target']) as $tgId) {
            if (tg_send($tgId, e((string)$m['text']))) {
                $sent++;
            }
            usleep(40000);
        }
        log_action(null, 'Rejali xabar #' . $m['id'] . ' yuborildi');
    }
    return $sent;
}

function cron_birthday(): int
{
    if (!feature_on('birthday') || (int)date('G') < 9) {
        return 0;
    }
    $n = 0;
    foreach (q("SELECT * FROM athletes WHERE status = 'active' AND DATE_FORMAT(birth_date, '%m-%d') = DATE_FORMAT(CURDATE(), '%m-%d')")->fetchAll() as $a) {
        if (notif_once('bday:' . $a['id'] . ':' . date('Y'))) {
            notify_athlete($a, 'n_birthday', ['age' => age_of($a['birth_date'])]);
            $n++;
        }
    }
    return $n;
}

// 14 kundan beri kelmagan, lekin to'langan sportchilar: ota-onaga bir marta muloyim xabar
function cron_churn(): int
{
    if (!feature_on('churn') || (int)date('G') < 11) {
        return 0;
    }
    $n = 0;
    foreach (churn_list() as $a) {
        if (notif_once('churn:' . $a['id'] . ':' . date('oW'))) {
            notify_athlete($a, 'n_churn');
            $n++;
        }
    }
    return $n;
}

function churn_list(): array
{
    return q("SELECT a.*, (SELECT MAX(day) FROM attendance t WHERE t.athlete_id = a.id) last_day FROM athletes a
              WHERE a.status = 'active' AND a.paid_until >= CURDATE() AND a.created_at < DATE_SUB(NOW(), INTERVAL 14 DAY)
              HAVING last_day IS NULL OR last_day < DATE_SUB(CURDATE(), INTERVAL 14 DAY) ORDER BY last_day")->fetchAll();
}

// Kuniga bir marta zaxira, 03:00 dan keyin
function cron_backup(): string
{
    if ((int)date('G') < 3) {
        return 'vaqti emas';
    }
    $b = backups_list();
    $today = array_filter($b, fn($x) => date('Ymd', $x['time']) === date('Ymd') && strpos($x['file'], '-auto') !== false);
    if ($today) {
        return 'bugun olingan';
    }
    $f = backup_create('auto');
    if (feature_on('backup')) {
        backup_send_to_admins($f);
    }
    return basename($f);
}

// O'zini o'zi tuzatish: webhook va papkalar. Jiddiy muammo bo'lsa adminlarga xabar.
function cron_self_heal(): string
{
    $fixed = [];
    foreach (APP_DIRS as $d) {
        if (!is_dir(ROOT . '/' . $d)) {
            @mkdir(ROOT . '/' . $d, 0755, true);
            $fixed[] = $d;
        }
    }
    if ((int)date('i') % 30 < 5 && cfg('bot.token')) {
        $w = tg('getWebhookInfo');
        if ($w && ($w['result']['url'] ?? '') !== webhook_url()) {
            tg_set_webhook();
            $fixed[] = 'webhook';
            foreach ((array)cfg('bot.admin_ids', []) as $id) {
                tg_send((int)$id, "🛠 Webhook uzilib qolgan edi, avtomatik qayta ulandi.");
            }
        }
    }
    return $fixed ? 'tuzatildi: ' . implode(', ', $fixed) : 'ok';
}

// Hostingda cron bo'lmasa ham ishlashi uchun: javob yuborilgandan keyin fon rejimida
function cron_maybe_background(): void
{
    if (!cron_due()) {
        return;
    }
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    @set_time_limit(120);
    try {
        cron_run();
    } catch (Throwable $ex) {
        // Baza vaqtincha ishlamasa ham bot javobi buzilmasin
        log_msg('cron', 'fon: ' . $ex->getMessage());
    }
}

function cron_key(): string
{
    return substr(hash_hmac('sha256', 'cron', (string)cfg('bot.secret')), 0, 20);
}
