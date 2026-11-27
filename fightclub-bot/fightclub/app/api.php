<?php
declare(strict_types=1);

// Mini App API. Har bir so'rov Telegram initData imzosi bilan tekshiriladi.
require dirname(__DIR__) . '/bootstrap.php';

$in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
// initData ham tanada, ham sarlavhada keladi (ba'zi hostinglar biri ni kesadi)
$initData = (string)($in['initData'] ?? '');
if ($initData === '') {
    $initData = (string)($_SERVER['HTTP_X_TG_INIT'] ?? '');
}
$why = null;
$from = tg_check_init_data($initData, 86400, $why);
$WEB = false;
// Admin web-ilova (brauzer, login-parol): sessiya + CSRF sarlavha
if (!$from && $initData === '') {
    session_start_safe();
    if (!empty($_SESSION['admin_id']) && hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
        $WEB = true;
    }
}
if (!$from && !$WEB) {
    log_msg('auth', 'rad: ' . $why . ', uzunlik ' . strlen($initData) . ', ' . substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 80));
    json_out(['ok' => false, 'code' => 'auth_' . $why, 'error' => $why === 'empty' ? t('e_open_from_menu') : t('e_auth')], 401);
}
try {
    $U = $WEB ? admin_web_user() : user_upsert($from);
} catch (Throwable $ex) {
    log_msg('api', 'baza: ' . $ex->getMessage());
    json_out(['ok' => false, 'error' => t('e_server')], 503);
}
lang_set($U['lang'] ?: (in_array($from['language_code'] ?? '', ['ru', 'uk', 'be', 'kk'], true) ? 'ru' : 'uz'));
$action = (string)($in['action'] ?? '');
// Hostingda cron bo'lmasa ham avtomatik vazifalar javobdan keyin bajariladi
register_shutdown_function('cron_maybe_background');

function fail(string $msg, int $code = 200): void
{
    json_out(['ok' => false, 'error' => $msg], $code);
}

function need(string $role): void
{
    global $U;
    if (!role_at_least($U, $role)) {
        fail(t('e_denied'), 403);
    }
}

function need_perm(string $perm): void
{
    global $U;
    if (!can($U, $perm)) {
        fail(t('e_denied'), 403);
    }
}

function need_feature(string $k): void
{
    if (!feature_on($k)) {
        fail(t('e_feature_off'));
    }
}

function s_in(string $k, int $max = 255): string
{
    global $in;
    return clip((string)($in[$k] ?? ''), $max);
}

function i_in(string $k): int
{
    global $in;
    return (int)($in[$k] ?? 0);
}

function athlete_summary(array $a, bool $withSecret): array
{
    $shifts = array_map(fn($s) => ['id' => (int)$s['id'], 'name' => $s['name'], 'start' => substr($s['start_time'], 0, 5), 'end' => substr($s['end_time'], 0, 5), 'days' => array_map('intval', explode(',', $s['days']))], athlete_shift_rows((int)$a['id']));
    $out = [
        'id' => (int)$a['id'], 'code' => $a['code'], 'last_name' => $a['last_name'], 'first_name' => $a['first_name'], 'middle_name' => $a['middle_name'],
        'photo' => photo_url($a['photo']), 'paid_until' => $a['paid_until'], 'paid' => athlete_is_paid($a),
        'days_left' => $a['paid_until'] ? max(0, (int)(new DateTime('today'))->diff(new DateTime($a['paid_until']))->format('%r%a') + 1) : 0, 'shifts_count' => (int)$a['shifts_count'],
        'shifts' => $shifts, 'birth_date' => $a['birth_date'], 'age' => age_of($a['birth_date']),
        'month' => (int)q("SELECT COUNT(*) FROM attendance WHERE athlete_id = ? AND day >= DATE_FORMAT(CURDATE(), '%Y-%m-01')", [$a['id']])->fetchColumn(),
        'streak' => feature_on('streak') ? athlete_streak((int)$a['id']) : 0,
        'balance' => (int)$a['balance'], 'price' => price_for((int)$a['shifts_count']), 'relation' => $a['relation'] ?? null,
        'card' => feature_on('plastic_card') ? card_state((int)$a['id']) : 'none',
    ];
    if ($withSecret) {
        $out += [
            'qr' => 'FC:' . $a['qr_token'], 'doc_type' => $a['doc_type'], 'doc_number' => $a['doc_number'], 'phone' => $a['phone'], 'address' => $a['address'],
            'health' => $a['health'], 'level' => $a['level'],
        ];
    }
    return $out;
}

function save_upload(string $b64, string $dir, int $maxBytes, array $allow): array
{
    $b64 = preg_replace('~^data:[^,]+,~', '', $b64);
    $bin = base64_decode($b64, true);
    if ($bin === false || $bin === '') {
        fail(t('e_file'));
    }
    if (strlen($bin) > $maxBytes) {
        fail(t('e_file_big'));
    }
    $ext = null;
    if (strncmp($bin, "\xFF\xD8\xFF", 3) === 0) {
        $ext = 'jpg';
    } elseif (strncmp($bin, "\x89PNG", 4) === 0) {
        $ext = 'png';
    } elseif (substr($bin, 0, 4) === 'RIFF' && substr($bin, 8, 4) === 'WEBP') {
        $ext = 'webp';
    } elseif (strncmp($bin, '%PDF', 4) === 0) {
        $ext = 'pdf';
    }
    if (!$ext || !in_array($ext, $allow, true)) {
        fail(t('e_file'));
    }
    if ($ext !== 'pdf' && @getimagesizefromstring($bin) === false) {
        fail(t('e_file'));
    }
    $name = rand_token(16) . '.' . $ext;
    if (@file_put_contents(ROOT . '/uploads/' . $dir . '/' . $name, $bin, LOCK_EX) === false) {
        fail(t('e_server'));
    }
    return ['name' => $name, 'hash' => sha1($bin), 'ext' => $ext, 'path' => ROOT . '/uploads/' . $dir . '/' . $name];
}

function presence_of(array $U): array
{
    $out = [];
    foreach (athletes_of($U) as $a) {
        $r = row('SELECT t.*, s.end_time FROM attendance t LEFT JOIN shifts s ON s.id = t.shift_id
                  WHERE t.athlete_id = ? AND t.day = CURDATE() AND t.check_out IS NULL ORDER BY t.id DESC LIMIT 1', [$a['id']]);
        $until = $r ? auto_out_at($r) : null;
        $in = $r && strtotime($until) > time();
        $out[] = ['id' => (int)$a['id'], 'in_gym' => $in, 'since' => $in ? date('H:i', strtotime($r['check_in'])) : null, 'until' => $in ? date('H:i', strtotime($until)) : null,
            'left' => $in ? strtotime($until) - time() : null];
    }
    return $out;
}

function today_of(array $U): array
{
    $out = [];
    foreach (athletes_of($U) as $a) {
        $row = ['id' => (int)$a['id'], 'name' => athlete_full($a), 'items' => today_block($a)];
        if (feature_on('streak')) {
            $row['cal'] = athlete_calendar((int)$a['id'], (string)$a['created_at']);
            $row['best'] = athlete_best_streak((int)$a['id'], (string)$a['created_at']);
        }
        $out[] = $row;
    }
    return $out;
}

function today_block(array $a): array
{
    $wd = weekday_today();
    $out = [];
    foreach (athlete_shift_rows((int)$a['id']) as $s) {
        if (!shift_has_day($s, $wd)) {
            continue;
        }
        $p = feature_on('day_plan') ? day_plan_for($wd, (int)$s['id']) : null;
        $att = row('SELECT check_in, check_out FROM attendance WHERE athlete_id = ? AND day = CURDATE() AND shift_id = ?', [$a['id'], $s['id']]);
        $out[] = ['shift' => $s['name'], 'start' => substr($s['start_time'], 0, 5), 'end' => substr($s['end_time'], 0, 5),
            'plan' => $p ? ['title' => $p['title'], 'note' => $p['note'], 'items' => $p['items']] : null,
            'in' => $att ? date('H:i', strtotime($att['check_in'])) : null, 'out' => ($att && $att['check_out']) ? date('H:i', strtotime($att['check_out'])) : null];
    }
    return $out;
}

try {
    switch ($action) {
        // ===================== Umumiy =====================
        case 'boot':
            $feat = [];
            foreach (FEATURES as $k => $f) {
                $feat[$k] = feature_on($k);
            }
            $list = array_map(fn($a) => athlete_summary($a, true), athletes_of($U));
            // Bosh sahifa ma'lumoti ham shu javobda: ochilishda bitta so'rov kam
            $home = $list && !$WEB ? ['today' => today_of($U), 'presence' => presence_of($U)] : null;
            json_out(['ok' => true,
                'me' => ['id' => (int)$U['id'], 'name' => user_name($U), 'role' => $U['role'], 'lang' => lang_cur(), 'lang_set' => (bool)$U['lang']], 'web' => $WEB,
                'perms' => ['payments' => can($U, 'payments'), 'settings' => can($U, 'settings'), 'broadcast' => can($U, 'broadcast')],
                'brand' => ['name' => setting('brand_name'), 'sub' => setting('brand_sub'), 'accent' => setting('accent'), 'css' => setting('custom_css')],
                'features' => $feat, 'safe_mode' => setting('safe_mode') === '1', 't' => (($in['t_lang'] ?? '') === lang_cur() && ($in['t_hash'] ?? '') === strings_hash(lang_cur())) ? null : strings_for(lang_cur()), 't_hash' => strings_hash(lang_cur()), 'home' => $home,
                'athletes' => $list, 'weekday' => weekday_today(), 'bot' => (string)cfg('bot.username'),
                'rules' => setting('rules'), 'items_catalog' => array_values(array_filter(array_map('trim', explode("\n", setting('items_catalog'))))),
                'shifts' => array_map(fn($s) => ['id' => (int)$s['id'], 'name' => $s['name'], 'start' => substr($s['start_time'], 0, 5), 'end' => substr($s['end_time'], 0, 5),
                    'days' => array_map('intval', explode(',', $s['days'])), 'capacity' => (int)$s['capacity'], 'taken' => shift_taken((int)$s['id'])],
                    q('SELECT * FROM shifts WHERE active = 1 ORDER BY sort, start_time')->fetchAll()),
                'prices' => [1 => price_for(1), 2 => price_for(2), 3 => price_for(3)], 'card_price' => (int)setting('card_price'),
            ]);

        case 'lang':
            $l = s_in('lang', 4);
            if (!isset(LANGS[$l])) {
                fail('lang');
            }
            q('UPDATE users SET lang = ? WHERE id = ?', [$l, $U['id']]);
            json_out(['ok' => true, 't' => strings_for($l), 't_hash' => strings_hash($l)]);

        // ===================== Sportchi / ota-ona =====================
        case 'athlete_save':
            $id = i_in('id');
            $staff = role_at_least($U, 'coach') && !empty($in['staff']);
            $a = $id ? ($staff ? athlete_get($id) : athlete_owned($U, $id)) : null;
            if ($id && !$a) {
                fail(t('e_not_found'));
            }
            // Bitta sportchi = bitta profil. Ota-ona va boshqalar ulash havolasi orqali shu profilga qo'shiladi.
            $rel = 'member';
            if (!$id && !$staff && athletes_of($U)) {
                fail(t('e_already_registered'));
            }
            $f = [
                'last_name' => s_in('last_name', 64), 'first_name' => s_in('first_name', 64), 'middle_name' => s_in('middle_name', 64),
                'birth_date' => s_in('birth_date', 10), 'doc_type' => s_in('doc_type', 16), 'doc_number' => strtoupper(str_replace(' ', '', s_in('doc_number', 32))),
                'phone' => s_in('phone', 32), 'address' => s_in('address', 255),
                'health' => feature_on('health') ? s_in('health', 500) : null,
                'level' => feature_on('level') && in_array($in['level'] ?? '', ['new', 'mid', 'pro'], true) ? $in['level'] : null,
            ];
            if (mb_strlen($f['last_name']) < 2 || mb_strlen($f['first_name']) < 2) {
                fail(t('e_name'));
            }
            if (!valid_date($f['birth_date']) || $f['birth_date'] > date('Y-m-d', strtotime('-3 years')) || $f['birth_date'] < '1940-01-01') {
                fail(t('e_birth'));
            }
            if (!in_array($f['doc_type'], ['metrika', 'passport', 'idcard'], true)) {
                fail(t('e_doc'));
            }
            if (!preg_match('~^[A-ZА-ЯЁ]{1,5}-?[A-ZА-ЯЁ]{0,3}\d{5,9}$~u', $f['doc_number'])) {
                fail(t('e_doc_num'));
            }
            if (!preg_match('~^\+?[\d\s()-]{9,20}$~', $f['phone'])) {
                fail(t('e_phone'));
            }
            if (!$a && empty($in['consent'])) {
                fail(t('e_consent'));
            }
            $shiftIds = array_values(array_unique(array_map('intval', (array)($in['shifts'] ?? []))));
            if (count($shiftIds) < 1 || count($shiftIds) > 3) {
                fail(t('e_shifts'));
            }
            foreach ($shiftIds as $sid) {
                $s = row('SELECT * FROM shifts WHERE id = ? AND active = 1', [$sid]);
                if (!$s) {
                    fail(t('e_shifts'));
                }
                $mine = $a ? (bool)row('SELECT 1 FROM athlete_shifts WHERE athlete_id = ? AND shift_id = ?', [$a['id'], $sid]) : false;
                if (!$mine && shift_taken($sid) >= (int)$s['capacity']) {
                    fail(t('e_full', ['shift' => $s['name']]));
                }
            }
            $pdo = db();
            $pdo->beginTransaction();
            if ($a) {
                q('UPDATE athletes SET last_name=?, first_name=?, middle_name=?, birth_date=?, doc_type=?, doc_number=?, phone=?, address=?, health=?, level=? WHERE id = ?',
                    [$f['last_name'], $f['first_name'], $f['middle_name'] ?: null, $f['birth_date'], $f['doc_type'], $f['doc_number'], $f['phone'], $f['address'] ?: null, $f['health'] ?: null, $f['level'], $a['id']]);
                $aid = (int)$a['id'];
            } else {
                q('INSERT INTO athletes (parent_user_id, last_name, first_name, middle_name, birth_date, doc_type, doc_number, phone, address, health, level, qr_token, shifts_count, consent_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())',
                    [$staff ? null : $U['id'], $f['last_name'], $f['first_name'], $f['middle_name'] ?: null, $f['birth_date'], $f['doc_type'], $f['doc_number'], $f['phone'], $f['address'] ?: null, $f['health'] ?: null, $f['level'], rand_token(18), count($shiftIds)]);
                $aid = (int)$pdo->lastInsertId();
                q('UPDATE athletes SET code = ? WHERE id = ?', [setting('code_prefix') . '-' . str_pad((string)$aid, 4, '0', STR_PAD_LEFT), $aid]);
                if (!$staff) {
                    athlete_link_user($aid, (int)$U['id'], $rel);
                }
            }
            q('DELETE FROM athlete_shifts WHERE athlete_id = ?', [$aid]);
            foreach ($shiftIds as $sid) {
                q('INSERT INTO athlete_shifts (athlete_id, shift_id) VALUES (?, ?)', [$aid, $sid]);
            }
            q('UPDATE athletes SET shifts_count = ? WHERE id = ?', [count($shiftIds), $aid]);
            $pdo->commit();
            $na = athlete_get($aid);
            $link = null;
            if (!$a) {
                log_action($U, ($staff ? 'Xodim qo\'shdi: ' : 'Yangi sportchi: ') . athlete_full($na));
                if ($staff) {
                    $link = link_create($aid, $rel, $U);
                } else {
                    notify_staff('coach', t('n_new_athlete', ['name' => e(athlete_full($na)), 'code' => e($na['code'])], 'uz'));
                }
            }
            json_out(['ok' => true, 'athlete' => athlete_summary($na, true), 'link' => $link]);

        case 'photo':
            need_feature('photo');
            $a = athlete_owned($U, i_in('athlete_id'));
            if (!$a && role_at_least($U, 'coach')) {
                $a = athlete_get(i_in('athlete_id'));
            }
            if (!$a) {
                fail(t('e_not_found'));
            }
            $up = save_upload((string)($in['data'] ?? ''), 'photos', 3 * 1048576, ['jpg', 'png', 'webp']);
            if ($a['photo']) {
                @unlink(ROOT . '/uploads/photos/' . basename($a['photo']));
            }
            q('UPDATE athletes SET photo = ? WHERE id = ?', [$up['name'], $a['id']]);
            json_out(['ok' => true, 'photo' => photo_url($up['name'])]);

        case 'presence':
            // Sportchi hozir zaldami: QR o'rniga ✓ ko'rsatish uchun (ilova har 5 soniyada so'raydi)
            json_out(['ok' => true, 'presence' => presence_of($U)]);

        case 'today':
            json_out(['ok' => true, 'today' => today_of($U)]);

        case 'week':
            // Hafta rejasi (sportchi o'z smenlari bo'yicha)
            $out = [];
            foreach (athletes_of($U) as $a) {
                $days = [];
                $shifts = athlete_shift_rows((int)$a['id']);
                for ($wd = 1; $wd <= 7; $wd++) {
                    foreach ($shifts as $s) {
                        if (shift_has_day($s, $wd)) {
                            $p = feature_on('day_plan') ? day_plan_for($wd, (int)$s['id']) : null;
                            $days[] = ['wd' => $wd, 'shift' => $s['name'], 'start' => substr($s['start_time'], 0, 5), 'title' => $p['title'] ?? null];
                        }
                    }
                }
                $att = q('SELECT day, check_in FROM attendance WHERE athlete_id = ? AND day >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) ORDER BY day DESC', [$a['id']])->fetchAll();
                $out[] = ['id' => (int)$a['id'], 'days' => $days, 'attended' => array_map(fn($r) => ['day' => $r['day'], 'time' => date('H:i', strtotime($r['check_in']))], $att)];
            }
            json_out(['ok' => true, 'week' => $out]);

        case 'pay_info':
            $a = athlete_owned($U, i_in('athlete_id'));
            if (!$a) {
                fail(t('e_not_found'));
            }
            json_out(['ok' => true, 'card_number' => setting('card_number'), 'card_holder' => setting('card_holder'),
                'balance' => (int)$a['balance'], 'price' => price_for((int)$a['shifts_count']),
                'pending' => q("SELECT id, amount, created_at FROM payments WHERE athlete_id = ? AND status = 'pending'", [$a['id']])->fetchAll(),
                'history' => q('SELECT amount, type, note, balance_after, created_at FROM transactions WHERE athlete_id = ? ORDER BY id DESC LIMIT 30', [$a['id']])->fetchAll(),
                'rejected' => q("SELECT amount, reason, created_at FROM payments WHERE athlete_id = ? AND status = 'rejected' AND reviewed_at > DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY id DESC LIMIT 3", [$a['id']])->fetchAll(),
                'products' => feature_on('bar') ? array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name'], 'price' => (int)$p['price'], 'stock' => $p['stock'] === null ? null : (int)$p['stock']], products_list()) : [],
                'bar_pending' => feature_on('bar') ? q("SELECT id, name, qty, amount, created_at FROM bar_orders WHERE athlete_id = ? AND status = 'pending' ORDER BY id DESC", [$a['id']])->fetchAll() : [],
            ]);

        case 'pay_upload':
            // Balansni to'ldirish: kartaga o'tkazib, chek yuklanadi
            $a = athlete_owned($U, i_in('athlete_id'));
            if (!$a) {
                fail(t('e_not_found'));
            }
            if (setting('card_number') === '') {
                fail(t('e_no_card'));
            }
            $amount = i_in('amount');
            if ($amount < 1000 || $amount > 50000000) {
                fail(t('e_amount'));
            }
            if ((int)q("SELECT COUNT(*) FROM payments WHERE athlete_id = ? AND status = 'pending'", [$a['id']])->fetchColumn() >= 2) {
                fail(t('e_pending'));
            }
            $up = save_upload((string)($in['data'] ?? ''), 'receipts', 6 * 1048576, ['jpg', 'png', 'webp', 'pdf']);
            if (row('SELECT 1 FROM payments WHERE file_hash = ?', [$up['hash']])) {
                @unlink($up['path']);
                fail(t('e_dup_receipt'));
            }
            q("INSERT INTO payments (athlete_id, user_id, kind, shifts_count, amount, file, file_hash) VALUES (?,?,'topup',?,?,?,?)", [$a['id'], $U['id'], (int)$a['shifts_count'], $amount, $up['name'], $up['hash']]);
            $pid = (int)db()->lastInsertId();
            // Trenerlarga chek rasmi va tasdiqlash tugmalari
            $cap = t('n_new_payment', ['name' => e(athlete_full($a)), 'code' => e($a['code']), 'sum' => money($amount), 'kind' => t('topup', [], 'uz')], 'uz');
            $kb = json_encode(['inline_keyboard' => [[['text' => '✅ Tasdiqlash', 'callback_data' => 'pay:ok:' . $pid], ['text' => '❌ Rad etish', 'callback_data' => 'pay:no:' . $pid]]]]);
            foreach (staff_users('coach') as $s) {
                tg($up['ext'] === 'pdf' ? 'sendDocument' : 'sendPhoto', ['chat_id' => (int)$s['tg_id'], ($up['ext'] === 'pdf' ? 'document' : 'photo') => new CURLFile($up['path']), 'caption' => $cap, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
            }
            log_action($U, "Chek yukladi: " . athlete_full($a) . ', ' . money($amount));
            json_out(['ok' => true]);

        case 'card_order':
            $a = athlete_owned($U, i_in('athlete_id'));
            if (!$a) {
                fail(t('e_not_found'));
            }
            card_order($U, $a);
            json_out(['ok' => true, 'balance' => (int)athlete_get((int)$a['id'])['balance']]);

        case 'bar_order':
            $a = athlete_owned($U, i_in('athlete_id'));
            if (!$a) {
                fail(t('e_not_found'));
            }
            $r = bar_buy($U, $a, i_in('product_id'), max(1, i_in('qty')), false);
            json_out(['ok' => true, 'balance' => $r['balance']]);

        case 'coaches':
            need_feature('coaches');
            $list = q("SELECT first_name, last_name, username, bio, role FROM users WHERE role = 'coach' AND is_blocked = 0 ORDER BY first_name")->fetchAll();
            json_out(['ok' => true, 'coaches' => array_map(fn($c) => ['name' => trim($c['first_name'] . ' ' . $c['last_name']), 'bio' => $c['bio'], 'role' => $c['role']], $list)]);

        case 'rating':
            need_feature('rating');
            $list = q("SELECT a.id, a.last_name, a.first_name, a.photo, COUNT(t.id) n FROM athletes a JOIN attendance t ON t.athlete_id = a.id AND t.day >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                       WHERE a.status = 'active' GROUP BY a.id ORDER BY n DESC, a.last_name LIMIT 10")->fetchAll();
            json_out(['ok' => true, 'rating' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['last_name'] . ' ' . mb_substr($r['first_name'], 0, 1) . '.', 'photo' => photo_url($r['photo']), 'n' => (int)$r['n']], $list)]);

        // ===================== Trener / zal egasi =====================
        case 'dash':
            need('coach');
            $wd = weekday_today();
            $expected = 0;
            foreach (q('SELECT * FROM shifts WHERE active = 1')->fetchAll() as $s) {
                if (shift_has_day($s, $wd)) {
                    $expected += shift_taken((int)$s['id']);
                }
            }
            $days = [];
            foreach (q('SELECT day, COUNT(*) n FROM attendance WHERE day >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY day')->fetchAll() as $r) {
                $days[$r['day']] = (int)$r['n'];
            }
            $chart = [];
            for ($i = 6; $i >= 0; $i--) {
                $d = date('Y-m-d', strtotime("-$i day"));
                $chart[] = ['day' => $d, 'wd' => (int)date('N', strtotime($d)), 'n' => $days[$d] ?? 0];
            }
            $res = ['ok' => true, 'expected' => $expected,
                'came' => (int)q('SELECT COUNT(DISTINCT athlete_id) FROM attendance WHERE day = CURDATE()')->fetchColumn(),
                'active' => (int)q("SELECT COUNT(*) FROM athletes WHERE status = 'active'")->fetchColumn(),
                'pending' => (int)q("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn(),
                'debtors' => feature_on('debtors') ? (int)q("SELECT COUNT(*) FROM athletes WHERE status = 'active' AND (paid_until IS NULL OR paid_until < CURDATE())")->fetchColumn() : null,
                'chart' => $chart,
                'churn' => feature_on('churn') ? array_map(fn($a) => ['id' => (int)$a['id'], 'name' => athlete_full($a), 'last' => $a['last_day']], array_slice(churn_list(), 0, 10)) : [],
            ];
            if (can($U, 'payments') && feature_on('stats')) {
                $res['revenue'] = (int)q("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'approved' AND reviewed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();
            }
            json_out($res);

        case 'scan':
            need('coach');
            need_feature('qr');
            $tok = preg_replace('~^FC:~', '', trim((string)($in['token'] ?? '')));
            $a = preg_match('~^[a-f0-9]{36}$~', $tok) ? row("SELECT * FROM athletes WHERE qr_token = ? AND status = 'active'", [$tok]) : null;
            if (!$a) {
                fail(t('e_qr'));
            }
            $sum = athlete_summary($a, false);
            $sum['today'] = today_block($a);
            $sum['came_today'] = (bool)row('SELECT 1 FROM attendance WHERE athlete_id = ? AND day = CURDATE()', [$a['id']]);
            json_out(['ok' => true, 'athlete' => $sum]);

        case 'checkin':
            need('coach');
            $a = athlete_get(i_in('athlete_id'));
            if (!$a || $a['status'] !== 'active') {
                fail(t('e_not_found'));
            }
            $r = attendance_checkin($U, $a, i_in('shift_id'));
            json_out(['ok' => true] + $r);

        case 'checkout':
            need('coach');
            $r = row('SELECT * FROM attendance WHERE athlete_id = ? AND day = CURDATE() AND check_out IS NULL ORDER BY id DESC LIMIT 1', [i_in('athlete_id')]);
            if (!$r) {
                fail(t('e_not_found'));
            }
            q('UPDATE attendance SET check_out = NOW() WHERE id = ?', [$r['id']]);
            $a = athlete_get((int)$r['athlete_id']);
            if ($a && feature_on('checkin_notify')) {
                $mins = (int)round((time() - strtotime($r['check_in'])) / 60);
                notify_athlete($a, 'n_checkout', ['time' => date('H:i'), 'dur' => intdiv($mins, 60) . ':' . str_pad((string)($mins % 60), 2, '0', STR_PAD_LEFT)]);
            }
            json_out(['ok' => true]);

        case 'checkout_all':
            need('coach');
            json_out(['ok' => true, 'n' => attendance_checkout_all($U, i_in('shift_id'))]);

        case 'roster':
            // Bugungi smen ro'yxati: kartasiz qo'lda belgilash uchun
            need('coach');
            $wd = weekday_today();
            $out = [];
            foreach (q('SELECT * FROM shifts WHERE active = 1 ORDER BY start_time')->fetchAll() as $s) {
                if (!shift_has_day($s, $wd)) {
                    continue;
                }
                $list = q("SELECT a.id, a.last_name, a.first_name, a.photo, a.paid_until, t.check_in, t.check_out FROM athletes a JOIN athlete_shifts x ON x.athlete_id = a.id AND x.shift_id = ?
                           LEFT JOIN attendance t ON t.athlete_id = a.id AND t.day = CURDATE() AND t.shift_id = ? WHERE a.status = 'active' ORDER BY a.last_name", [$s['id'], $s['id']])->fetchAll();
                $out[] = ['id' => (int)$s['id'], 'name' => $s['name'], 'start' => substr($s['start_time'], 0, 5), 'end' => substr($s['end_time'], 0, 5),
                    'list' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['last_name'] . ' ' . $r['first_name'], 'photo' => photo_url($r['photo']),
                        'paid' => $r['paid_until'] !== null && $r['paid_until'] >= date('Y-m-d'), 'in' => $r['check_in'] ? date('H:i', strtotime($r['check_in'])) : null,
                        'out' => $r['check_out'] ? date('H:i', strtotime($r['check_out'])) : null], $list)];
            }
            json_out(['ok' => true, 'roster' => $out]);

        case 'athletes':
            need('coach');
            $f = s_in('filter', 16);
            $where = "a.status = 'active'";
            $args = [];
            if (preg_match('~^s(\d+)$~', $f, $m)) {
                $where .= ' AND EXISTS (SELECT 1 FROM athlete_shifts x WHERE x.athlete_id = a.id AND x.shift_id = ?)';
                $args[] = (int)$m[1];
            } elseif ($f === 'debt') {
                $where .= ' AND (a.paid_until IS NULL OR a.paid_until < CURDATE())';
            }
            $qs = s_in('q', 40);
            if ($qs !== '') {
                $where .= ' AND (a.last_name LIKE ? OR a.first_name LIKE ? OR a.code LIKE ?)';
                array_push($args, "%$qs%", "%$qs%", "%$qs%");
            }
            $list = q("SELECT a.* FROM athletes a WHERE $where ORDER BY a.last_name, a.first_name LIMIT 500", $args)->fetchAll();
            json_out(['ok' => true, 'list' => array_map(fn($a) => ['id' => (int)$a['id'], 'code' => $a['code'], 'name' => athlete_full($a), 'photo' => photo_url($a['photo']),
                'paid' => athlete_is_paid($a), 'paid_until' => $a['paid_until'], 'shifts_count' => (int)$a['shifts_count'], 'balance' => (int)$a['balance']], $list)]);

        case 'athlete':
            need('coach');
            $a = athlete_get(i_in('id'));
            if (!$a) {
                fail(t('e_not_found'));
            }
            $sum = athlete_summary($a, true);
            unset($sum['qr']);
            $sum['linked'] = array_map(fn($u) => ['user_id' => (int)$u['id'], 'name' => trim($u['first_name'] . ' ' . $u['last_name']) . ($u['username'] ? ' @' . $u['username'] : ''), 'blocked' => (bool)$u['is_blocked']], athlete_linked_users((int)$a['id']));
            $sum['visits'] = array_map(fn($r) => ['day' => $r['day'], 'in' => date('H:i', strtotime($r['check_in'])), 'out' => $r['check_out'] ? date('H:i', strtotime($r['check_out'])) : null],
                q('SELECT * FROM attendance WHERE athlete_id = ? ORDER BY day DESC LIMIT 20', [$a['id']])->fetchAll());
            // Tahlil: jami kelishlar, oxirgi 30 kun, rejadagi mashg'ulotlarga nisbatan davomat foizi
            $planned = 0;
            $shiftsA = athlete_shift_rows((int)$a['id']);
            $daysSince = (int)(new DateTime(substr((string)$a['created_at'], 0, 10)))->diff(new DateTime('today'))->days;
            for ($i = 0; $i < min(30, $daysSince + 1); $i++) {
                $wd = (int)date('N', strtotime("-$i day"));
                foreach ($shiftsA as $sh) {
                    if (shift_has_day($sh, $wd)) {
                        $planned++;
                        break;
                    }
                }
            }
            $came30 = (int)q('SELECT COUNT(DISTINCT day) FROM attendance WHERE athlete_id = ? AND day > DATE_SUB(CURDATE(), INTERVAL 30 DAY)', [$a['id']])->fetchColumn();
            $sum['stats'] = [
                'total' => (int)q('SELECT COUNT(*) FROM attendance WHERE athlete_id = ?', [$a['id']])->fetchColumn(),
                'came30' => $came30, 'rate30' => $planned ? min(100, (int)round($came30 / $planned * 100)) : null,
                'last' => q('SELECT MAX(day) FROM attendance WHERE athlete_id = ?', [$a['id']])->fetchColumn() ?: null,
                'since' => substr((string)$a['created_at'], 0, 10),
                'spent_bar' => (int)q("SELECT COALESCE(SUM(amount),0) FROM bar_orders WHERE athlete_id = ? AND status <> 'cancelled'", [$a['id']])->fetchColumn(),
                'paid_total' => (int)q("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE athlete_id = ? AND type IN ('topup','cash')", [$a['id']])->fetchColumn(),
            ];
            $sum['tx'] = can($U, 'payments') ? q('SELECT amount, type, note, balance_after, created_at FROM transactions WHERE athlete_id = ? ORDER BY id DESC LIMIT 15', [$a['id']])->fetchAll() : [];
            json_out(['ok' => true, 'athlete' => $sum]);

        case 'qr_reissue':
            need('coach');
            $a = athlete_get(i_in('id'));
            if (!$a) {
                fail(t('e_not_found'));
            }
            q('UPDATE athletes SET qr_token = ? WHERE id = ?', [rand_token(18), $a['id']]);
            log_action($U, 'QR qayta chiqarildi (eskisi bekor): ' . athlete_full($a));
            json_out(['ok' => true]);

        case 'link_create':
            // Telegramga ulash havolasi: ota-ona, ikkinchi ota-ona yoki sportchining o'zi
            need('coach');
            $a = athlete_get(i_in('id'));
            if (!$a) {
                fail(t('e_not_found'));
            }
            json_out(['ok' => true, 'link' => link_create((int)$a['id'], 'member', $U)]);

        case 'unlink':
            need('admin');
            q('DELETE FROM athlete_users WHERE athlete_id = ? AND user_id = ?', [i_in('id'), i_in('user_id')]);
            log_action($U, 'Telegram uzildi: sportchi #' . i_in('id') . ', foydalanuvchi #' . i_in('user_id'));
            json_out(['ok' => true]);

        case 'cash':
            need_perm('payments');
            json_out(['ok' => true, 'balance' => balance_cash($U, i_in('id'), i_in('amount'), s_in('note', 120))]);

        case 'adjust':
            need('admin');
            json_out(['ok' => true, 'balance' => balance_adjust($U, i_in('id'), i_in('amount'), s_in('note', 120))]);

        case 'athlete_archive':
            need('admin');
            $a = athlete_get(i_in('id'));
            if (!$a) {
                fail(t('e_not_found'));
            }
            q("UPDATE athletes SET status = 'archived' WHERE id = ?", [$a['id']]);
            q('DELETE FROM athlete_shifts WHERE athlete_id = ?', [$a['id']]);
            log_action($U, 'Arxivga olindi: ' . athlete_full($a));
            json_out(['ok' => true]);

        case 'card_link':
            need('admin');
            need_feature('plastic_card');
            $id = i_in('id');
            if (!athlete_get($id)) {
                fail(t('e_not_found'));
            }
            json_out(['ok' => true, 'url' => base_dir() . '/card/?id=' . $id . '&s=' . card_sign($id)]);

        case 'card_orders':
            need('admin');
            $list = q("SELECT c.id, c.status, c.created_at, a.id athlete_id, a.last_name, a.first_name, a.code, EXISTS(SELECT 1 FROM card_orders o WHERE o.athlete_id = c.athlete_id AND o.id < c.id) reissue FROM card_orders c JOIN athletes a ON a.id = c.athlete_id WHERE c.status = 'paid' ORDER BY c.id DESC LIMIT 100")->fetchAll();
            json_out(['ok' => true, 'list' => $list]);

        case 'card_order_done':
            need('admin');
            q("UPDATE card_orders SET status = 'printed' WHERE id = ? AND status = 'paid'", [i_in('id')]);
            json_out(['ok' => true]);

        case 'payments':
            need_perm('payments');
            $st = in_array($in['status'] ?? '', ['pending', 'approved', 'rejected'], true) ? $in['status'] : 'pending';
            $list = q('SELECT p.*, a.last_name, a.first_name, a.code FROM payments p JOIN athletes a ON a.id = p.athlete_id WHERE p.status = ? ORDER BY p.id DESC LIMIT 100', [$st])->fetchAll();
            json_out(['ok' => true, 'list' => array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['last_name'] . ' ' . $p['first_name'], 'code' => $p['code'], 'kind' => $p['kind'],
                'shifts' => (int)$p['shifts_count'], 'amount' => (int)$p['amount'], 'file' => base_dir() . '/uploads/receipts/' . rawurlencode($p['file']), 'pdf' => substr($p['file'], -4) === '.pdf',
                'status' => $p['status'], 'reason' => $p['reason'], 'created_at' => $p['created_at']], $list)]);

        case 'pay_review':
            need_perm('payments');
            payment_review($U, i_in('id'), !empty($in['ok']), s_in('reason', 255), i_in('amount'));
            json_out(['ok' => true]);

        case 'debtors':
            need('coach');
            need_feature('debtors');
            $list = q("SELECT * FROM athletes WHERE status = 'active' AND (paid_until IS NULL OR paid_until < CURDATE()) ORDER BY paid_until")->fetchAll();
            json_out(['ok' => true, 'list' => array_map(fn($a) => ['id' => (int)$a['id'], 'name' => athlete_full($a), 'paid_until' => $a['paid_until']], $list)]);

        case 'shift_save':
            need('admin');
            $id = i_in('id');
            $days = array_values(array_unique(array_filter(array_map('intval', (array)($in['days'] ?? [])), fn($d) => $d >= 1 && $d <= 7)));
            sort($days);
            $name = s_in('name', 64);
            $st = s_in('start', 5);
            $en = s_in('end', 5);
            $cap = max(1, min(500, i_in('capacity')));
            if ($name === '' || !$days || !preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', $st) || !preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', $en) || $en <= $st) {
                fail(t('e_shift_form'));
            }
            if ($id) {
                q('UPDATE shifts SET name=?, days=?, start_time=?, end_time=?, capacity=? WHERE id = ?', [$name, implode(',', $days), $st, $en, $cap, $id]);
                // Smen vaqti o'zgarsa yozilganlarga xabar
                if (!empty($in['notify'])) {
                    foreach (q("SELECT a.* FROM athletes a JOIN athlete_shifts x ON x.athlete_id = a.id WHERE x.shift_id = ? AND a.status = 'active'", [$id])->fetchAll() as $a) {
                        notify_athlete($a, 'n_shift_changed', ['shift' => e($name), 'time' => $st . '–' . $en]);
                    }
                }
            } else {
                q('INSERT INTO shifts (name, days, start_time, end_time, capacity) VALUES (?,?,?,?,?)', [$name, implode(',', $days), $st, $en, $cap]);
            }
            log_action($U, 'Smen saqlandi: ' . $name);
            json_out(['ok' => true]);

        case 'shift_delete':
            need('admin');
            q('UPDATE shifts SET active = 0 WHERE id = ?', [i_in('id')]);
            q('DELETE FROM athlete_shifts WHERE shift_id = ?', [i_in('id')]);
            log_action($U, 'Smen o\'chirildi #' . i_in('id'));
            json_out(['ok' => true]);

        case 'shift_cancel_today':
            // Mashg'ulot bekor bo'lsa hammaga xabar
            need('coach');
            $s = row('SELECT * FROM shifts WHERE id = ?', [i_in('id')]);
            if (!$s) {
                fail(t('e_not_found'));
            }
            $reason = s_in('reason', 200);
            $n = 0;
            foreach (q("SELECT a.* FROM athletes a JOIN athlete_shifts x ON x.athlete_id = a.id WHERE x.shift_id = ? AND a.status = 'active'", [$s['id']])->fetchAll() as $a) {
                notify_athlete($a, 'n_cancelled', ['shift' => e($s['name']), 'time' => substr($s['start_time'], 0, 5), 'reason' => e($reason ?: '—')]);
                $n++;
            }
            log_action($U, "Mashg'ulot bekor: " . $s['name']);
            json_out(['ok' => true, 'n' => $n]);

        case 'gym_info':
            need('admin');
            json_out(['ok' => true, 'card_number' => setting('card_number'), 'card_holder' => setting('card_holder'), 'checkout_mode' => setting('checkout_mode'),
                'checkout_hours' => setting('checkout_hours'), 'remind_before_min' => setting('remind_before_min')]);

        case 'gym_save':
            need('admin');
            $map = ['price_1' => 'int', 'price_2' => 'int', 'price_3' => 'int', 'card_price' => 'int', 'card_number' => 'card', 'card_holder' => 's80',
                'checkout_mode' => 'mode', 'checkout_hours' => 'int', 'remind_before_min' => 'int', 'rules' => 's2000', 'items_catalog' => 's2000'];
            foreach ($map as $k => $type) {
                if (!array_key_exists($k, $in)) {
                    continue;
                }
                $v = (string)$in[$k];
                if ($type === 'int') {
                    $v = (string)max(0, min(100000000, (int)$v));
                } elseif ($type === 'card') {
                    $v = preg_replace('~\D~', '', $v);
                    if ($v !== '' && strlen($v) !== 16) {
                        fail(t('e_card_num'));
                    }
                } elseif ($type === 'mode') {
                    $v = $v === 'hours' ? 'hours' : 'shift_end';
                } else {
                    $v = mb_substr(trim($v), 0, (int)substr($type, 1));
                }
                if (in_array($k, ['price_1', 'price_2', 'price_3', 'card_number', 'card_holder', 'card_price'], true) && !can($U, 'payments')) {
                    continue;
                }
                setting_set($k, $v);
            }
            log_action($U, 'Zal sozlamalari saqlandi');
            json_out(['ok' => true]);

        case 'plans':
            need('coach');
            json_out(['ok' => true, 'plans' => array_map(function ($p) {
                $p['items'] = array_values(array_filter(array_map('trim', explode("\n", (string)$p['items']))));
                return $p;
            }, q('SELECT * FROM day_plans ORDER BY weekday, shift_id')->fetchAll()), 'catalog' => array_values(array_filter(array_map('trim', explode("\n", setting('items_catalog')))))]);

        case 'plan_save':
            need('coach');
            $wd = i_in('weekday');
            $title = s_in('title', 80);
            if ($wd < 1 || $wd > 7 || $title === '') {
                fail(t('e_plan'));
            }
            $items = array_slice(array_values(array_unique(array_filter(array_map(fn($x) => clip((string)$x, 40), (array)($in['items'] ?? []))))), 0, 25);
            q('INSERT INTO day_plans (weekday, shift_id, title, note, items) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE title = VALUES(title), note = VALUES(note), items = VALUES(items)',
                [$wd, i_in('shift_id'), $title, s_in('note', 500) ?: null, implode("\n", $items)]);
            // Yangi narsa katalogga ham qo'shiladi
            $cat = array_values(array_filter(array_map('trim', explode("\n", setting('items_catalog')))));
            $new = array_diff($items, $cat);
            if ($new) {
                setting_set('items_catalog', implode("\n", array_merge($cat, $new)));
            }
            json_out(['ok' => true]);

        case 'plan_delete':
            need('coach');
            q('DELETE FROM day_plans WHERE weekday = ? AND shift_id = ?', [i_in('weekday'), i_in('shift_id')]);
            json_out(['ok' => true]);

        case 'export':
            need_perm('payments');
            need_feature('export');
            $file = ROOT . '/storage/cache/sportchilar-' . date('Ymd-His') . '-' . rand_token(4) . '.csv';
            $fh = fopen($file, 'w');
            fwrite($fh, "\xEF\xBB\xBF");
            fputcsv($fh, ['ID', 'Familiya', 'Ism', 'Otasining ismi', "Tug'ilgan", 'Hujjat', 'Raqam', 'Telefon', 'Manzil', 'Smenlar', "To'langan sanagacha", 'Bu oy keldi'], ';');
            foreach (q("SELECT * FROM athletes WHERE status = 'active' ORDER BY last_name")->fetchAll() as $a) {
                $sh = implode(', ', array_map(fn($s) => $s['name'], athlete_shift_rows((int)$a['id'])));
                $m = (int)q("SELECT COUNT(*) FROM attendance WHERE athlete_id = ? AND day >= DATE_FORMAT(CURDATE(), '%Y-%m-01')", [$a['id']])->fetchColumn();
                fputcsv($fh, [$a['code'], $a['last_name'], $a['first_name'], $a['middle_name'], $a['birth_date'], $a['doc_type'], $a['doc_number'], $a['phone'], $a['address'], $sh, $a['paid_until'], $m], ';');
            }
            fclose($fh);
            $ok = tg_document((int)$U['tg_id'], $file, '📊 Sportchilar ro\'yxati · ' . date('d.m.Y'), 'sportchilar-' . date('Y-m-d') . '.csv');
            @unlink($file);
            log_action($U, 'Excel hisobot yuklab oldi');
            $ok ? json_out(['ok' => true]) : fail(t('e_server'));

        case 'broadcast':
            need_perm('broadcast');
            need_feature('broadcast');
            $text = trim((string)($in['text'] ?? ''));
            if ($text === '' || mb_strlen($text) > 3500) {
                fail(t('e_text'));
            }
            $sid = i_in('shift_id');
            $targets = $sid
                ? q("SELECT DISTINCT us.tg_id FROM athlete_shifts x JOIN athletes a ON a.id = x.athlete_id AND a.status = 'active' JOIN athlete_users l ON l.athlete_id = a.id JOIN users us ON us.id = l.user_id AND us.is_blocked = 0 WHERE x.shift_id = ?", [$sid])->fetchAll(PDO::FETCH_COLUMN)
                : q('SELECT tg_id FROM users WHERE is_blocked = 0')->fetchAll(PDO::FETCH_COLUMN);
            @set_time_limit(0);
            $sent = 0;
            foreach ($targets as $tgId) {
                if (tg_send((int)$tgId, '📢 ' . e($text))) {
                    $sent++;
                }
                usleep(40000);
            }
            log_action($U, "Ommaviy xabar (ilova): {$sent} ta");
            json_out(['ok' => true, 'n' => $sent]);

        // ===================== Bar (trener) =====================
        case 'bar':
            need('coach');
            need_feature('bar');
            json_out(['ok' => true,
                'products' => array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name'], 'price' => (int)$p['price'], 'stock' => $p['stock'] === null ? null : (int)$p['stock'], 'active' => (bool)$p['active']], products_list(role_at_least($U, 'admin'))),
                'pending' => q("SELECT o.id, o.name, o.qty, o.amount, o.created_at, a.id athlete_id, a.last_name, a.first_name, a.photo FROM bar_orders o JOIN athletes a ON a.id = o.athlete_id WHERE o.status = 'pending' ORDER BY o.id")->fetchAll(),
                'today' => (int)q("SELECT COALESCE(SUM(amount),0) FROM bar_orders WHERE status = 'given' AND DATE(created_at) = CURDATE()")->fetchColumn(),
                'recent' => q("SELECT o.name, o.qty, o.amount, o.status, o.created_at, a.last_name, a.first_name FROM bar_orders o JOIN athletes a ON a.id = o.athlete_id ORDER BY o.id DESC LIMIT 15")->fetchAll(),
            ]);

        case 'bar_handle':
            need('coach');
            bar_handle($U, i_in('id'), !empty($in['give']));
            json_out(['ok' => true]);

        case 'product_save':
            need('admin');
            $name = s_in('name', 80);
            $price = i_in('price');
            $stock = ($in['stock'] ?? '') === '' || $in['stock'] === null ? null : max(0, (int)$in['stock']);
            if ($name === '' || $price <= 0) {
                fail(t('e_product'));
            }
            if (i_in('id')) {
                q('UPDATE products SET name = ?, price = ?, stock = ?, active = ? WHERE id = ?', [$name, $price, $stock, empty($in['inactive']) ? 1 : 0, i_in('id')]);
            } else {
                q('INSERT INTO products (name, price, stock) VALUES (?, ?, ?)', [$name, $price, $stock]);
            }
            log_action($U, 'Bar mahsuloti: ' . $name);
            json_out(['ok' => true]);

        case 'product_delete':
            need('admin');
            q('UPDATE products SET active = 0 WHERE id = ?', [i_in('id')]);
            json_out(['ok' => true]);

        // ===================== Rejali xabarlar (admin) =====================
        case 'sched_list':
            need('admin');
            json_out(['ok' => true, 'list' => q('SELECT * FROM scheduled_msgs ORDER BY active DESC, time')->fetchAll(),
                'cron_last' => (int)setting('cron_last_run'), 'cron_cmd' => 'php ' . ROOT . '/cron.php', 'cron_url' => base_dir() . '/cron.php?key=' . cron_key(), 'now' => date('H:i')]);

        case 'sched_save':
            need('admin');
            $text = trim((string)($in['text'] ?? ''));
            $kind = in_array($in['kind'] ?? '', ['once', 'daily', 'weekly'], true) ? $in['kind'] : 'weekly';
            $time = s_in('time', 5);
            $target = s_in('target', 32);
            $days = array_values(array_unique(array_filter(array_map('intval', (array)($in['days'] ?? [])), fn($d) => $d >= 1 && $d <= 7)));
            sort($days);
            $date = s_in('run_date', 10);
            if ($text === '' || mb_strlen($text) > 3500 || !preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', $time)
                || (!in_array($target, SCHED_TARGETS, true) && !preg_match('~^shift:\d+$~', $target))
                || ($kind === 'weekly' && !$days) || ($kind === 'once' && !valid_date($date))) {
                fail(t('e_sched'));
            }
            $vals = [$text, $target, $kind, implode(',', $days ?: [1, 2, 3, 4, 5, 6, 7]), $time, $kind === 'once' ? $date : null];
            if (i_in('id')) {
                q('UPDATE scheduled_msgs SET text = ?, target = ?, kind = ?, days = ?, time = ?, run_date = ?, active = 1, last_sent = IF(kind = \'once\', NULL, last_sent) WHERE id = ?', array_merge($vals, [i_in('id')]));
            } else {
                q('INSERT INTO scheduled_msgs (text, target, kind, days, time, run_date, created_by) VALUES (?,?,?,?,?,?,?)', array_merge($vals, [$U['id']]));
            }
            log_action($U, 'Rejali xabar saqlandi');
            json_out(['ok' => true]);

        case 'sched_toggle':
            need('admin');
            q('UPDATE scheduled_msgs SET active = ? WHERE id = ?', [empty($in['on']) ? 0 : 1, i_in('id')]);
            json_out(['ok' => true]);

        case 'sched_delete':
            need('admin');
            q('DELETE FROM scheduled_msgs WHERE id = ?', [i_in('id')]);
            json_out(['ok' => true]);

        case 'sched_test':
            // Xabarni avval o'ziga sinab ko'rish
            need('admin');
            $text = trim((string)($in['text'] ?? ''));
            if ($text === '') {
                fail(t('e_sched'));
            }
            tg_send((int)$U['tg_id'], e($text));
            json_out(['ok' => true]);

        case 'cron_run':
            need('admin');
            @set_time_limit(120);
            json_out(['ok' => true, 'res' => cron_run(true)]);

        // ===================== Tizim admini =====================
        case 'features':
            need('admin');
            json_out(['ok' => true, 'list' => features_state(), 'safe_mode' => setting('safe_mode') === '1']);

        case 'feature_set':
            need('admin');
            $k = s_in('k', 64);
            if (!isset(FEATURES[$k])) {
                fail(t('e_not_found'));
            }
            q('INSERT INTO features (k, enabled) VALUES (?, ?) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)', [$k, empty($in['on']) ? 0 : 1]);
            log_action($U, FEATURES[$k][1] . ': ' . (empty($in['on']) ? "o'chirildi" : 'yoqildi'));
            json_out(['ok' => true]);

        case 'brand_save':
            need('admin');
            $name = s_in('name', 40);
            $accent = s_in('accent', 7);
            $css = mb_substr((string)($in['css'] ?? ''), 0, 20000);
            if ($name === '' || !preg_match('~^#[0-9a-fA-F]{6}$~', $accent)) {
                fail(t('e_brand'));
            }
            // Faqat CSS: teglar, skript, tashqi yuklash taqiqlanadi
            if (preg_match('~<|>|javascript:|expression\s*\(|@import|url\s*\(|behavior\s*:|-moz-binding~i', $css)) {
                fail(t('e_css'));
            }
            setting_set('brand_name', $name);
            setting_set('brand_sub', s_in('sub', 40));
            setting_set('accent', strtoupper($accent));
            setting_set('custom_css', $css);
            log_action($U, 'Brend yangilandi');
            json_out(['ok' => true]);

        case 'staff':
            need('admin');
            $list = q("SELECT id, first_name, last_name, username, role FROM users WHERE role IN ('coach','admin') ORDER BY FIELD(role,'admin','coach'), first_name")->fetchAll();
            json_out(['ok' => true, 'list' => $list]);

        case 'invite':
            need('admin');
            $role = s_in('role', 16);
            if (!in_array($role, ['coach', 'admin'], true)) {
                fail(t('e_denied'));
            }
            $code = rand_token(8);
            q('INSERT INTO invites (code, role, created_by) VALUES (?, ?, ?)', [$code, $role, $U['id']]);
            json_out(['ok' => true, 'link' => 'https://t.me/' . cfg('bot.username') . '?start=inv_' . $code]);

        case 'role_set':
            need('admin');
            $target = row('SELECT * FROM users WHERE id = ?', [i_in('user_id')]);
            $role = s_in('role', 16);
            if (!$target || !isset(ROLE_RANK[$role]) || (int)$target['id'] === (int)$U['id']) {
                fail(t('e_denied'));
            }
            if (in_array((int)$target['tg_id'], array_map('intval', (array)cfg('bot.admin_ids', [])), true)) {
                fail(t('e_main_admin'));
            }
            q('UPDATE users SET role = ? WHERE id = ?', [$role, $target['id']]);
            log_action($U, user_name($target) . ' roli: ' . $role);
            json_out(['ok' => true]);

        case 'mcp_info':
            need('admin');
            if (!empty($in['regen'])) {
                setting_set('mcp_key', rand_token(20));
                log_action($U, 'MCP kaliti almashtirildi');
            }
            json_out(['ok' => true, 'url' => base_dir() . '/mcp.php?key=' . setting('mcp_key'), 'on' => feature_on('mcp')]);

        case 'health':
            need('admin');
            $c = health_checks();
            json_out(['ok' => true, 'checks' => $c, 'summary' => health_summary($c), 'backups' => array_slice(backups_list(), 0, 8), 'safe_mode' => setting('safe_mode') === '1',
                'mcp_url' => base_dir() . '/mcp.php?key=' . setting('mcp_key'),
                'log' => q('SELECT who, action, created_at FROM activity_log ORDER BY id DESC LIMIT 30')->fetchAll()]);

        case 'fix':
            need('admin');
            @set_time_limit(120);
            $r = health_fix_all($U);
            json_out(['ok' => true, 'done' => $r['done'], 'checks' => $r['checks'], 'summary' => health_summary($r['checks'])]);

        case 'backup_now':
            need('admin');
            $f = backup_create('qolda');
            if (!empty($in['send'])) {
                tg_document((int)$U['tg_id'], $f, '🗄 Zaxira nusxa · ' . date('d.m.Y H:i'));
            }
            json_out(['ok' => true, 'file' => basename($f)]);

        case 'restore':
            need('admin');
            if (($in['confirm'] ?? '') !== 'TIKLASH') {
                fail(t('e_confirm'));
            }
            backup_restore(s_in('file', 120), $U);
            json_out(['ok' => true]);

        case 'safe_mode':
            need('admin');
            setting_set('safe_mode', empty($in['on']) ? '0' : '1');
            log_action($U, 'Xavfsiz rejim: ' . (empty($in['on']) ? "o'chirildi" : 'yoqildi'));
            json_out(['ok' => true]);

        default:
            fail('Noma\'lum amal', 400);
    }
} catch (Throwable $ex) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    log_msg('api', $action . ': ' . $ex->getMessage() . ' ' . $ex->getFile() . ':' . $ex->getLine());
    $msg = $ex instanceof RuntimeException ? $ex->getMessage() : t('e_server');
    json_out(['ok' => false, 'error' => $msg]);
}
