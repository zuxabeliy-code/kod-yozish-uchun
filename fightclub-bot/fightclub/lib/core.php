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
    'coach_perms' => '{"payments":false,"shifts":false,"broadcast":false}',
    'schema_version' => '1',
];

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
    'body' => ['Anketa', "Bo'y va vazn", 1, 0],
    'health' => ['Anketa', "Sog'liq holati", 1, 0],
    'level' => ['Anketa', 'Tajriba darajasi', 1, 0],
    'qr' => ['Davomat', 'QR davomat', 1, 1],
    'checkin_notify' => ['Davomat', "Ota-onaga keldi/ketdi xabari", 1, 1],
    'reminders' => ['Davomat', 'Eslatmalar', 1, 0],
    'schedule' => ['Davomat', 'Jadval', 1, 1],
    'day_plan' => ['Davomat', "Bugungi mashg'ulot", 1, 0],
    'coaches' => ['Davomat', 'Murabbiylar', 1, 0],
    'debtors' => ["To'lov", "Qarzdorlar ro'yxati", 1, 0],
    'plastic_card' => ["To'lov", 'Plastik karta', 1, 0],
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
    'shop' => ['Zal', "Do'kon", 0, 0],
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
const ROLE_RANK = ['user' => 0, 'coach' => 1, 'owner' => 2, 'admin' => 3];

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
    return $u;
}

function role_at_least(array $u, string $role): bool
{
    return (ROLE_RANK[$u['role']] ?? 0) >= ROLE_RANK[$role];
}

// Trener uchun qo'shimcha ruxsatlar: payments, shifts, broadcast
function can(array $u, string $perm): bool
{
    if (role_at_least($u, 'owner')) {
        return true;
    }
    if ($u['role'] !== 'coach') {
        return false;
    }
    $p = json_decode(setting('coach_perms'), true) ?: [];
    return !empty($p[$perm]);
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
    return row("SELECT * FROM athletes WHERE id = ? AND (parent_user_id = ? OR own_user_id = ?) AND status = 'active'", [$id, $u['id'], $u['id']]);
}

function athletes_of(array $u): array
{
    return q("SELECT * FROM athletes WHERE (parent_user_id = ? OR own_user_id = ?) AND status = 'active' ORDER BY id", [$u['id'], $u['id']])->fetchAll();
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
    $ids = array_unique(array_filter([(int)$a['parent_user_id'], (int)($a['own_user_id'] ?? 0)]));
    if (!$ids) {
        return;
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (q("SELECT * FROM users WHERE id IN ($in) AND is_blocked = 0", array_values($ids))->fetchAll() as $u) {
        tg_send((int)$u['tg_id'], t($key, $vars + ['name' => e(athlete_full($a))], $u['lang'] ?: 'uz'));
    }
}

function notify_staff(string $minRole, string $text, ?string $perm = null): void
{
    foreach (q('SELECT * FROM users WHERE is_blocked = 0 AND role IN (' . implode(',', array_map(fn($r) => db()->quote($r), array_keys(array_filter(ROLE_RANK, fn($v) => $v >= ROLE_RANK[$minRole])))) . ')')->fetchAll() as $u) {
        if ($perm === null || can($u, $perm)) {
            tg_send((int)$u['tg_id'], $text);
        }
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

// ===== To'lovni ko'rib chiqish (ilova va bot ishlatadi) =====
function payment_review(array $by, int $id, bool $ok, string $reason = ''): array
{
    if (!can($by, 'payments')) {
        throw new RuntimeException("Ruxsat yo'q");
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = row("SELECT * FROM payments WHERE id = ? FOR UPDATE", [$id]);
        if (!$p) {
            throw new RuntimeException("To'lov topilmadi");
        }
        if ($p['status'] !== 'pending') {
            throw new RuntimeException("Bu to'lov allaqachon ko'rib chiqilgan");
        }
        $a = athlete_get((int)$p['athlete_id']);
        q('UPDATE payments SET status = ?, reason = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?', [$ok ? 'approved' : 'rejected', $ok ? null : clip($reason, 255), $by['id'], $id]);
        if ($ok && $a) {
            if ($p['kind'] === 'card') {
                q("UPDATE card_orders SET status = 'paid' WHERE payment_id = ?", [$id]);
            } else {
                $from = ($a['paid_until'] && $a['paid_until'] >= date('Y-m-d')) ? $a['paid_until'] : date('Y-m-d', strtotime('-1 day'));
                $until = date('Y-m-d', strtotime($from . ' +30 days'));
                q('UPDATE athletes SET paid_until = ?, shifts_count = ? WHERE id = ?', [$until, (int)$p['shifts_count'], $a['id']]);
                $a['paid_until'] = $until;
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    if ($a) {
        if ($ok) {
            notify_athlete($a, $p['kind'] === 'card' ? 'n_card_ok' : 'n_pay_ok', ['date' => $a['paid_until'] ? date('d.m.Y', strtotime($a['paid_until'])) : '']);
        } else {
            notify_athlete($a, 'n_pay_bad', ['reason' => e($reason ?: '—')]);
        }
        log_action($by, ($ok ? 'Tasdiqladi' : 'Rad etdi') . ": to'lov #{$id}, " . athlete_full($a) . ', ' . money((int)$p['amount']));
    }
    return $p;
}

// ===== Davomat =====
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
