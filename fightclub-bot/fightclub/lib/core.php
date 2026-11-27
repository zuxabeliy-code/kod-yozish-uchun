<?php
declare(strict_types=1);

// ===== Sozlamalar =====
const DEFAULT_SETTINGS = [
    'brand_name' => 'FIGHT CLUB',
    'brand_sub' => 'KIKBOKS',
    'accent' => '#D4FF00',
    'custom_css' => '',
    'code_prefix' => 'FC',
    'price_1' => '250000',
    'price_2' => '400000',
    'price_3' => '520000',
    'card_price' => '10000',
    'card_number' => '',
    'card_holder' => '',
    'checkout_mode' => 'shift_end',   // shift_end | hours
    'checkout_hours' => '2',
    'remind_before_min' => '60',
    'rules' => "Mashg'ulotga 10 daqiqa oldin keling.\nKartani yo'qotsangiz, qayta chiqarish pullik va eski QR bekor qilinadi.\nAbonement to'langan kundan 30 kun amal qiladi.",
    'items_catalog' => "Perchatka\nShlem\nSkakalka\nFutbolka\nBint\nKapa\nKrossovka\nSuv\nSochiq\nShin himoya",
    'safe_mode' => '0',
    'schema_version' => '1',
    'mcp_key' => '',
];

// Baza versiyasi: yangi ZIP yuklanganda migratsiya avtomatik ishlaydi
const DB_VERSION = 2;

function setting(string $k): string
{
    $all = settings_all();
    return array_key_exists($k, $all) ? (string)$all[$k] : (string)(DEFAULT_SETTINGS[$k] ?? '');
}

function settings_all(bool $fresh = false): array
{
    static $cache = null;
    if ($cache === null || $fresh) {
        $cache = [];
        try {
            foreach (q('SELECT k, v FROM settings')->fetchAll() as $r) {
                $cache[$r['k']] = $r['v'];
            }
        } catch (Throwable $ex) {
            $cache = [];
        }
    }
    return $cache;
}

function setting_set(string $k, string $v): void
{
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
    settings_all(true);
}

// ===== Funksiyalar (yoqish / o'chirish) =====
// kalit => [guruh, nomi, tayyor (1) yoki keyingi bosqich (0), yadro (xavfsiz rejimda ham ishlaydi)]
const FEATURES = [
    'photo' => ['Anketa', 'Rasm 3x4', 1, 1],
    'health' => ['Anketa', "Sog'liq holati", 1, 0],
    'level' => ['Anketa', 'Tajriba darajasi', 1, 0],
    'qr' => ['Davomat', 'QR davomat', 1, 1],
    'checkin_notify' => ['Davomat', "Ota-onaga keldi/ketdi xabari", 1, 1],
    'reminders' => ['Davomat', 'Eslatmalar', 1, 0],
    'schedule' => ['Davomat', 'Jadval', 1, 1],
    'day_plan' => ['Davomat', "Bugungi mashg'ulot", 1, 0],
    'coaches' => ['Davomat', 'Trenerlar ro\'yxati', 1, 0],
    'debtors' => ["To'lov", "Qarzdorlar ro'yxati", 1, 0],
    'plastic_card' => ["To'lov", 'Plastik karta', 1, 0],
    'auto_vznos' => ["To'lov", 'Vznosni balansdan avtomatik yechish', 1, 1],
    'promo' => ["To'lov", 'Chegirma va promo', 0, 0],
    'freeze' => ["To'lov", 'Abonement muzlatish', 0, 0],
    'streak' => ['Rivojlanish', 'Streak (ketma-ket)', 1, 0],
    'rating' => ['Rivojlanish', 'Reyting', 1, 0],
    'progress' => ['Rivojlanish', 'Progress kartasi', 0, 0],
    'contests' => ['Rivojlanish', 'Musobaqalar', 0, 0],
    'certificate' => ['Rivojlanish', 'Oylik sertifikat', 0, 0],
    'broadcast' => ['Marketing', 'Ommaviy xabar (matn, rasm, ovoz)', 1, 0],
    'stats' => ['Marketing', 'Statistika', 1, 0],
    'export' => ['Marketing', 'Excel hisobot', 1, 0],
    'birthday' => ['Marketing', "Tug'ilgan kun tabrigi", 1, 0],
    'referral' => ['Marketing', "Do'stni taklif qilish", 0, 0],
    'trial' => ['Marketing', "Sinov mashg'uloti", 0, 0],
    'feedback' => ['Marketing', 'Fikr va baho', 0, 0],
    'gallery' => ['Marketing', 'Galereya', 0, 0],
    'churn' => ['Zal', 'Ketib qolish xavfi', 1, 0],
    'waitlist' => ['Zal', 'Kutish navbati', 0, 0],
    'bar' => ['Zal', 'Bar (mahsulotlar)', 1, 0],
    'scheduled' => ['Zal', 'Rejali xabarlar', 1, 0],
    'mcp' => ['Zal', 'MCP (Claude orqali boshqarish)', 1, 0],
    'monthly_report' => ['Zal', 'Oylik hisobot ota-onaga', 0, 0],
    'backup' => ['Zal', 'Kunlik zaxira nusxa', 1, 1],
    'animations' => ['Zal', 'Animatsiyalar', 1, 0],
];

function feature_on(string $k): bool
{
    if (!isset(FEATURES[$k])) {
        return false;
    }
    if (setting('safe_mode') === '1' && !FEATURES[$k][3]) {
        return false;
    }
    static $map = null;
    if ($map === null) {
        $map = [];
        try {
            foreach (q('SELECT k, enabled FROM features')->fetchAll() as $r) {
                $map[$r['k']] = (int)$r['enabled'];
            }
        } catch (Throwable $ex) {
        }
    }
    return ($map[$k] ?? 1) === 1 && FEATURES[$k][2] === 1;
}

function features_state(): array
{
    $map = [];
    foreach (q('SELECT k, enabled FROM features')->fetchAll() as $r) {
        $map[$r['k']] = (int)$r['enabled'];
    }
    $out = [];
    foreach (FEATURES as $k => $f) {
        $out[] = ['k' => $k, 'group' => $f[0], 'name' => $f[1], 'ready' => (bool)$f[2], 'core' => (bool)$f[3], 'on' => ($map[$k] ?? 1) === 1];
    }
    return $out;
}

// ===== Foydalanuvchilar va rollar =====
const ROLE_RANK = ['user' => 0, 'coach' => 1, 'admin' => 3];

function user_upsert(array $from): array
{
    $tgId = (int)$from['id'];
    q('INSERT INTO users (tg_id, first_name, last_name, username, last_seen) VALUES (?, ?, ?, ?, NOW())
       ON DUPLICATE KEY UPDATE first_name = VALUES(first_name), last_name = VALUES(last_name), username = VALUES(username), last_seen = NOW(), is_blocked = 0',
        [$tgId, clip((string)($from['first_name'] ?? ''), 128), clip((string)($from['last_name'] ?? ''), 128), clip((string)($from['username'] ?? ''), 64) ?: null]);
    $u = row('SELECT * FROM users WHERE tg_id = ?', [$tgId]);
    if (in_array($tgId, array_map('intval', (array)cfg('bot.admin_ids', [])), true) && $u['role'] !== 'admin') {
        q("UPDATE users SET role = 'admin' WHERE id = ?", [$u['id']]);
        $u['role'] = 'admin';
    }
    if (!isset(ROLE_RANK[$u['role']])) {
        $u['role'] = 'coach'; // eski 'owner' roli
    }
    return $u;
}

// Admin web-ilovasi (login-parol) uchun foydalanuvchi: config'dagi birinchi admin Telegram akkaunti yoki virtual admin
function admin_web_user(): array
{
    $ids = array_map('intval', (array)cfg('bot.admin_ids', []));
    if ($ids) {
        $u = row('SELECT * FROM users WHERE tg_id = ?', [$ids[0]]);
        if ($u) {
            $u['role'] = 'admin';
            return $u;
        }
    }
    return ['id' => null, 'tg_id' => $ids[0] ?? 0, 'first_name' => 'Admin', 'last_name' => '', 'username' => null, 'role' => 'admin', 'lang' => 'uz'];
}

function role_at_least(array $u, string $role): bool
{
    return (ROLE_RANK[$u['role']] ?? 0) >= ROLE_RANK[$role];
}

// Trener: to'lov, balans, davomat, bar, ommaviy xabar. Admin: hammasi + sozlamalar.
function can(array $u, string $perm): bool
{
    if ($perm === 'settings') {
        return role_at_least($u, 'admin');
    }
    return role_at_least($u, 'coach');
}

function user_name(array $u): string
{
    return trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: ('ID ' . $u['tg_id']);
}

function log_action(?array $u, string $action): void
{
    try {
        q('INSERT INTO activity_log (user_id, who, action) VALUES (?, ?, ?)', [$u['id'] ?? null, $u ? user_name($u) : 'Tizim', clip($action, 255)]);
    } catch (Throwable $ex) {
        log_msg('app', 'log_action: ' . $ex->getMessage());
    }
}

// ===== Sportchilar =====
function athlete_full(array $a): string
{
    return trim($a['last_name'] . ' ' . $a['first_name']);
}

function athlete_get(int $id): ?array
{
    return row('SELECT * FROM athletes WHERE id = ?', [$id]);
}

// Foydalanuvchi shu sportchini boshqara oladimi (ota-ona yoki o'zi)
function athlete_owned(array $u, int $id): ?array
{
    return row("SELECT a.* FROM athletes a JOIN athlete_users l ON l.athlete_id = a.id AND l.user_id = ? WHERE a.id = ? AND a.status = 'active'", [$u['id'], $id]);
}

function athletes_of(array $u): array
{
    return q("SELECT a.*, l.relation FROM athletes a JOIN athlete_users l ON l.athlete_id = a.id AND l.user_id = ? WHERE a.status = 'active' ORDER BY a.id", [$u['id']])->fetchAll();
}

function athlete_link_user(int $athleteId, int $userId, string $relation): void
{
    q('INSERT INTO athlete_users (athlete_id, user_id, relation) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE relation = VALUES(relation)', [$athleteId, $userId, $relation]);
}

// Telegramga ulash havolasi (ota-ona, ikkinchi ota-ona yoki sportchining o'zi)
function link_create(int $athleteId, string $relation, ?array $by): string
{
    $tok = rand_token(8);
    q('INSERT INTO link_tokens (token, athlete_id, relation, created_by) VALUES (?, ?, ?, ?)', [$tok, $athleteId, $relation, $by['id'] ?? null]);
    return 'https://t.me/' . cfg('bot.username') . '?start=lnk_' . $tok;
}

function athlete_linked_users(int $athleteId): array
{
    return q('SELECT u.id, u.tg_id, u.first_name, u.last_name, u.username, u.lang, u.is_blocked, l.relation FROM athlete_users l JOIN users u ON u.id = l.user_id WHERE l.athlete_id = ? ORDER BY l.created_at', [$athleteId])->fetchAll();
}

function athlete_shift_rows(int $athleteId): array
{
    return q('SELECT s.* FROM shifts s JOIN athlete_shifts x ON x.shift_id = s.id WHERE x.athlete_id = ? AND s.active = 1 ORDER BY s.start_time', [$athleteId])->fetchAll();
}

function athlete_is_paid(array $a): bool
{
    return $a['paid_until'] !== null && $a['paid_until'] >= date('Y-m-d');
}

function price_for(int $shifts): int
{
    return (int)setting('price_' . max(1, min(3, $shifts)));
}

function shift_has_day(array $s, int $wd): bool
{
    return in_array((string)$wd, explode(',', (string)$s['days']), true);
}

function shift_taken(int $shiftId): int
{
    return (int)q("SELECT COUNT(*) FROM athlete_shifts x JOIN athletes a ON a.id = x.athlete_id WHERE x.shift_id = ? AND a.status = 'active'", [$shiftId])->fetchColumn();
}

function photo_url(?string $file): ?string
{
    return $file ? base_dir() . '/uploads/photos/' . rawurlencode($file) : null;
}

// Seriya kalendari: oxirgi N kun (eskidan yangiga). s: in = keldi, miss = qoldirdi, off = mashg'ulot yo'q, wait = bugun, hali kelmagan
function athlete_calendar(int $athleteId, string $since, int $n = 28): array
{
    $shifts = athlete_shift_rows($athleteId);
    $days = [];
    foreach (q('SELECT DISTINCT day FROM attendance WHERE athlete_id = ? AND day >= DATE_SUB(CURDATE(), INTERVAL ? DAY)', [$athleteId, $n])->fetchAll() as $r) {
        $days[$r['day']] = true;
    }
    $from = substr($since, 0, 10);
    $out = [];
    $d = new DateTime('today');
    $d->modify('-' . ($n - 1) . ' day');
    for ($i = 0; $i < $n; $i++, $d->modify('+1 day')) {
        $key = $d->format('Y-m-d');
        $wd = (int)$d->format('N');
        $planned = false;
        foreach ($shifts as $s) {
            if (shift_has_day($s, $wd)) {
                $planned = true;
                break;
            }
        }
        if (isset($days[$key])) {
            $st = 'in';
        } elseif (!$planned || $key < $from) {
            $st = 'off';
        } elseif ($i === $n - 1) {
            $st = 'wait';
        } else {
            $st = 'miss';
        }
        $out[] = ['d' => $key, 'wd' => $wd, 's' => $st];
    }
    return $out;
}

// Eng uzun seriya (oxirgi 1 yil, hozirgi smena jadvali bo'yicha)
function athlete_best_streak(int $athleteId, string $since): int
{
    $shifts = athlete_shift_rows($athleteId);
    if (!$shifts) {
        return 0;
    }
    $days = [];
    foreach (q('SELECT DISTINCT day FROM attendance WHERE athlete_id = ? AND day >= DATE_SUB(CURDATE(), INTERVAL 366 DAY)', [$athleteId])->fetchAll() as $r) {
        $days[$r['day']] = true;
    }
    $from = max(substr($since, 0, 10), date('Y-m-d', strtotime('-365 day')));
    $best = $cur = 0;
    $d = new DateTime($from);
    $today = date('Y-m-d');
    for (; $d->format('Y-m-d') <= $today; $d->modify('+1 day')) {
        $key = $d->format('Y-m-d');
        $planned = isset($days[$key]);
        if (!$planned) {
            foreach ($shifts as $s) {
                if (shift_has_day($s, (int)$d->format('N'))) {
                    $planned = true;
                    break;
                }
            }
        }
        if (!$planned) {
            continue;
        }
        if (isset($days[$key])) {
            $best = max($best, ++$cur);
        } elseif ($key !== $today) {
            $cur = 0;
        }
    }
    return $best;
}

// Plastik karta holati: none = buyurtma yo'q, pending = tayyorlanmoqda, issued = berilgan
function card_state(int $athleteId): string
{
    $st = q('SELECT status FROM card_orders WHERE athlete_id = ? ORDER BY id DESC LIMIT 1', [$athleteId])->fetchColumn();
    return $st === false ? 'none' : ($st === 'printed' ? 'issued' : 'pending');
}

// Ketma-ket qatnashgan rejali mashg'ulotlar soni
function athlete_streak(int $athleteId): int
{
    $shifts = athlete_shift_rows($athleteId);
    if (!$shifts) {
        return 0;
    }
    $days = [];
    foreach (q('SELECT DISTINCT day FROM attendance WHERE athlete_id = ? AND day >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)', [$athleteId])->fetchAll() as $r) {
        $days[$r['day']] = true;
    }
    $streak = 0;
    $d = new DateTime('today');
    for ($i = 0; $i < 90; $i++, $d->modify('-1 day')) {
        $wd = (int)$d->format('N');
        $planned = false;
        foreach ($shifts as $s) {
            if (shift_has_day($s, $wd)) {
                $planned = true;
                break;
            }
        }
        if (!$planned) {
            continue;
        }
        $key = $d->format('Y-m-d');
        if (isset($days[$key])) {
            $streak++;
        } elseif ($i === 0) {
            continue; // bugun hali kelmagan bo'lishi mumkin
        } else {
            break;
        }
    }
    return $streak;
}

// Bugungi (yoki berilgan kun) mashg'ulot rejasi: avval smen uchun, bo'lmasa umumiy
function day_plan_for(int $wd, int $shiftId = 0): ?array
{
    $p = row('SELECT * FROM day_plans WHERE weekday = ? AND shift_id = ?', [$wd, $shiftId]);
    if (!$p && $shiftId !== 0) {
        $p = row('SELECT * FROM day_plans WHERE weekday = ? AND shift_id = 0', [$wd]);
    }
    if (!$p) {
        return null;
    }
    $p['items'] = array_values(array_filter(array_map('trim', explode("\n", (string)$p['items']))));
    return $p;
}

// ===== Xabarnomalar =====
// Sportchining ota-onasi va o'ziga (o'z tilida) xabar yuboradi
function notify_athlete(array $a, string $key, array $vars = []): void
{
    foreach (athlete_linked_users((int)$a['id']) as $u) {
        if (!$u['is_blocked']) {
            tg_send((int)$u['tg_id'], t($key, $vars + ['name' => e(athlete_full($a))], $u['lang'] ?: 'uz'));
        }
    }
}

function staff_users(string $minRole = 'coach'): array
{
    $roles = array_keys(array_filter(ROLE_RANK, fn($v) => $v >= ROLE_RANK[$minRole]));
    return q('SELECT * FROM users WHERE is_blocked = 0 AND role IN (' . implode(',', array_fill(0, count($roles), '?')) . ')', $roles)->fetchAll();
}

function notify_staff(string $minRole, string $text, ?array $kb = null): void
{
    foreach (staff_users($minRole) as $u) {
        tg_send((int)$u['tg_id'], $text, $kb);
    }
}

// Bir martalik xabar kaliti (takror yubormaslik uchun)
function notif_once(string $key): bool
{
    try {
        q('INSERT INTO notif_sent (k) VALUES (?)', [mb_substr($key, 0, 120)]);
        return true;
    } catch (PDOException $ex) {
        return false;
    }
}

function app_url(): string
{
    return base_dir() . '/app/';
}

function card_sign(int $athleteId): string
{
    return substr(hash_hmac('sha256', 'card:' . $athleteId, (string)cfg('bot.secret')), 0, 24);
}

// ===== Davomat =====
// Trener bitta tugma bilan zaldagilarning hammasini "ketdi" qiladi ($shiftId = 0: hamma smenlar)
function attendance_checkout_all(array $by, int $shiftId = 0): int
{
    if (!role_at_least($by, 'coach')) {
        throw new RuntimeException(t('e_denied'));
    }
    $sql = 'SELECT * FROM attendance WHERE day = CURDATE() AND check_out IS NULL' . ($shiftId ? ' AND shift_id = ?' : '');
    $rows = q($sql, $shiftId ? [$shiftId] : [])->fetchAll();
    $n = 0;
    foreach ($rows as $r) {
        if (q('UPDATE attendance SET check_out = NOW() WHERE id = ? AND check_out IS NULL', [$r['id']])->rowCount() !== 1) {
            continue;
        }
        $n++;
        $a = athlete_get((int)$r['athlete_id']);
        if ($a && feature_on('checkin_notify')) {
            $mins = (int)round((time() - strtotime($r['check_in'])) / 60);
            notify_athlete($a, 'n_checkout', ['time' => date('H:i'), 'dur' => intdiv($mins, 60) . ':' . str_pad((string)($mins % 60), 2, '0', STR_PAD_LEFT)]);
        }
    }
    if ($n) {
        log_action($by, "Hammasi ketdi: {$n} ta");
    }
    return $n;
}

function attendance_checkin(array $by, array $a, int $shiftId = 0): array
{
    if (!role_at_least($by, 'coach')) {
        throw new RuntimeException("Ruxsat yo'q");
    }
    if ($shiftId === 0) {
        // Hozirgi vaqtga eng yaqin smen
        $best = null;
        $bestDiff = PHP_INT_MAX;
        foreach (athlete_shift_rows((int)$a['id']) as $s) {
            if (!shift_has_day($s, weekday_today())) {
                continue;
            }
            $diff = abs(strtotime(date('Y-m-d') . ' ' . $s['start_time']) - time());
            if ($diff < $bestDiff) {
                $best = $s;
                $bestDiff = $diff;
            }
        }
        $shiftId = $best ? (int)$best['id'] : 0;
    }
    $exist = row('SELECT * FROM attendance WHERE athlete_id = ? AND day = CURDATE() AND shift_id = ?', [$a['id'], $shiftId]);
    if ($exist) {
        return ['already' => true, 'time' => date('H:i', strtotime($exist['check_in']))];
    }
    q('INSERT INTO attendance (athlete_id, shift_id, day, check_in, marked_by) VALUES (?, ?, CURDATE(), NOW(), ?)', [$a['id'], $shiftId, $by['id']]);
    if (feature_on('checkin_notify')) {
        $s = $shiftId ? row('SELECT name FROM shifts WHERE id = ?', [$shiftId]) : null;
        notify_athlete($a, 'n_checkin', ['time' => date('H:i'), 'shift' => e($s['name'] ?? '—'), 'coach' => e(user_name($by))]);
    }
    log_action($by, 'Keldi: ' . athlete_full($a));
    return ['already' => false, 'time' => date('H:i')];
}
