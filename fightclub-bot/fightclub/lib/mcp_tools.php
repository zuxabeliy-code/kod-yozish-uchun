<?php
declare(strict_types=1);

// MCP: bot ma'lumotlari va sozlamalarini boshqarish asboblari.
// Har bir amal "MCP (Claude)" nomidan tizim admini huquqi bilan bajariladi va jurnalga yoziladi.

function mcp_actor(): array
{
    return ['id' => null, 'tg_id' => 0, 'first_name' => 'MCP (Claude)', 'last_name' => '', 'role' => 'admin', 'lang' => 'uz'];
}

function mcp_obj(array $props, array $required = []): array
{
    $s = ['type' => 'object', 'properties' => $props ?: new stdClass()];
    if ($required) {
        $s['required'] = $required;
    }
    return $s;
}

function mcp_athlete_row(array $a): array
{
    return ['id' => (int)$a['id'], 'kod' => $a['code'], 'ism' => athlete_full($a), 'otasining_ismi' => $a['middle_name'], 'tugilgan' => $a['birth_date'],
        'balans' => (int)$a['balance'], 'abonement_gacha' => $a['paid_until'], 'tolangan' => athlete_is_paid($a), 'smenlar_soni' => (int)$a['shifts_count'], 'holat' => $a['status']];
}

const MCP_SETTING_KEYS = ['brand_name', 'brand_sub', 'accent', 'custom_css', 'code_prefix', 'price_1', 'price_2', 'price_3', 'card_price', 'card_number', 'card_holder',
    'checkout_mode', 'checkout_hours', 'remind_before_min', 'rules', 'items_catalog', 'safe_mode'];

function mcp_data_tools(): array
{
    $U = mcp_actor();
    $t = [];
    $str = ['type' => 'string'];
    $int = ['type' => 'integer'];
    $bool = ['type' => 'boolean'];

    // ---- Tizim ----
    $t['tizim_holati'] = ['ro' => true, 'description' => "Bot holati: baza, webhook, cron, zaxira, xatolar.", 'schema' => mcp_obj([]),
        'fn' => fn() => ['umumiy' => health_summary($c = health_checks()), 'tekshiruvlar' => $c]];
    $t['tizimni_tuzatish'] = ['ro' => false, 'description' => "Bir tugma bilan tuzatish: zaxira oladi, jadvallar, papkalar, webhook, cron va boshqalarni tuzatadi.", 'schema' => mcp_obj([]),
        'fn' => fn() => health_fix_all($U)];
    $t['xavfsiz_rejim'] = ['ro' => false, 'description' => "Xavfsiz rejimni yoqish/o'chirish (faqat asosiy funksiyalar ishlaydi).", 'schema' => mcp_obj(['yoqish' => $bool], ['yoqish']),
        'fn' => function ($a) use ($U) {
            setting_set('safe_mode', !empty($a['yoqish']) ? '1' : '0');
            return 'OK';
        }];
    $t['zaxiralar'] = ['ro' => true, 'description' => "Baza zaxira nusxalari ro'yxati.", 'schema' => mcp_obj([]), 'fn' => fn() => backups_list()];
    $t['zaxira_olish'] = ['ro' => false, 'description' => "Hozir baza zaxirasini olish.", 'schema' => mcp_obj([]), 'fn' => fn() => basename(backup_create('mcp'))];
    $t['zaxiradan_tiklash'] = ['ro' => false, 'description' => "Bazani zaxiradan tiklash. Faqat foydalanuvchi aniq so'raganda. tasdiq = 'TIKLASH'.",
        'schema' => mcp_obj(['fayl' => $str, 'tasdiq' => $str], ['fayl', 'tasdiq']),
        'fn' => function ($a) use ($U) {
            if (($a['tasdiq'] ?? '') !== 'TIKLASH') {
                throw new RuntimeException("tasdiq = 'TIKLASH' bo'lishi kerak");
            }
            backup_restore((string)$a['fayl'], $U);
            return 'Tiklandi';
        }];
    $t['cron_ishga_tushirish'] = ['ro' => false, 'description' => "Avtomatik vazifalarni hozir bajarish (avto chiqdi, vznos, eslatma, rejali xabarlar, zaxira).", 'schema' => mcp_obj([]), 'fn' => fn() => cron_run(true)];
    $t['jurnal'] = ['ro' => true, 'description' => "Faollik jurnali: kim nima qilgan.", 'schema' => mcp_obj(['soni' => $int]),
        'fn' => fn($a) => q('SELECT who, action, created_at FROM activity_log ORDER BY id DESC LIMIT ' . max(1, min(300, (int)($a['soni'] ?? 50))))->fetchAll()];

    // ---- Statistika ----
    $t['statistika'] = ['ro' => true, 'description' => "Umumiy raqamlar: sportchilar, bugungi davomat, qarzdorlar, oy tushumi, bar.", 'schema' => mcp_obj([]),
        'fn' => fn() => [
            'faol_sportchilar' => (int)q("SELECT COUNT(*) FROM athletes WHERE status = 'active'")->fetchColumn(),
            'bugun_keldi' => (int)q('SELECT COUNT(DISTINCT athlete_id) FROM attendance WHERE day = CURDATE()')->fetchColumn(),
            'qarzdorlar' => (int)q("SELECT COUNT(*) FROM athletes WHERE status = 'active' AND (paid_until IS NULL OR paid_until < CURDATE())")->fetchColumn(),
            'kutilayotgan_cheklar' => (int)q("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn(),
            'oy_tushumi' => (int)q("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type IN ('topup','cash') AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn(),
            'oy_vznos' => (int)q("SELECT COALESCE(-SUM(amount),0) FROM transactions WHERE type = 'vznos' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn(),
            'oy_bar' => (int)q("SELECT COALESCE(SUM(amount),0) FROM bar_orders WHERE status = 'given' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn(),
            'jami_balanslar' => (int)q("SELECT COALESCE(SUM(balance),0) FROM athletes WHERE status = 'active'")->fetchColumn(),
        ]];

    // ---- Sportchilar ----
    $t['sportchilar'] = ['ro' => true, 'description' => "Sportchilar ro'yxati. filtr: '' | 'qarzdor' | 'arxiv' | 'smen:ID'.", 'schema' => mcp_obj(['qidiruv' => $str, 'filtr' => $str]),
        'fn' => function ($a) {
            $where = "status = 'active'";
            $args = [];
            $f = (string)($a['filtr'] ?? '');
            if ($f === 'qarzdor') {
                $where .= ' AND (paid_until IS NULL OR paid_until < CURDATE())';
            } elseif ($f === 'arxiv') {
                $where = "status = 'archived'";
            } elseif (preg_match('~^smen:(\d+)$~', $f, $m)) {
                $where .= ' AND id IN (SELECT athlete_id FROM athlete_shifts WHERE shift_id = ?)';
                $args[] = (int)$m[1];
            }
            if (($qq = trim((string)($a['qidiruv'] ?? ''))) !== '') {
                $where .= ' AND (last_name LIKE ? OR first_name LIKE ? OR code LIKE ? OR phone LIKE ? OR parent_phone LIKE ?)';
                array_push($args, "%$qq%", "%$qq%", "%$qq%", "%$qq%", "%$qq%");
            }
            return array_map('mcp_athlete_row', q("SELECT * FROM athletes WHERE $where ORDER BY last_name LIMIT 500", $args)->fetchAll());
        }];
    $t['sportchi'] = ['ro' => true, 'description' => "Bitta sportchining to'liq ma'lumoti: anketa, smenlar, ulangan Telegramlar, davomat, pul harakatlari.", 'schema' => mcp_obj(['id' => $int], ['id']),
        'fn' => function ($a) {
            $x = athlete_get((int)$a['id']);
            if (!$x) {
                throw new RuntimeException('Topilmadi');
            }
            unset($x['qr_token']);
            return ['anketa' => $x, 'smenlar' => array_column(athlete_shift_rows((int)$x['id']), 'name'),
                'telegram' => array_map(fn($u) => ['ism' => trim($u['first_name'] . ' ' . $u['last_name']), 'username' => $u['username'], 'kim' => $u['relation']], athlete_linked_users((int)$x['id'])),
                'davomat' => q('SELECT day, check_in, check_out FROM attendance WHERE athlete_id = ? ORDER BY day DESC LIMIT 30', [$x['id']])->fetchAll(),
                'pul' => q('SELECT amount, type, note, balance_after, created_at FROM transactions WHERE athlete_id = ? ORDER BY id DESC LIMIT 30', [$x['id']])->fetchAll()];
        }];
    $t['sportchi_tahrirlash'] = ['ro' => false, 'description' => "Sportchi maydonlarini o'zgartirish. maydonlar: last_name, first_name, middle_name, birth_date (YYYY-MM-DD), doc_type, doc_number, phone, address, parent_name, parent_phone, height, weight, health, level, status (active|archived). smenlar: smen ID lari ro'yxati.",
        'schema' => mcp_obj(['id' => $int, 'maydonlar' => ['type' => 'object'], 'smenlar' => ['type' => 'array', 'items' => $int]], ['id']),
        'fn' => function ($a) use ($U) {
            $x = athlete_get((int)$a['id']);
            if (!$x) {
                throw new RuntimeException('Topilmadi');
            }
            $allow = ['last_name', 'first_name', 'middle_name', 'birth_date', 'doc_type', 'doc_number', 'phone', 'address', 'parent_name', 'parent_phone', 'height', 'weight', 'health', 'level', 'status'];
            $set = [];
            $vals = [];
            foreach ((array)($a['maydonlar'] ?? []) as $k => $v) {
                if (!in_array($k, $allow, true)) {
                    throw new RuntimeException("Maydon ruxsat etilmagan: $k");
                }
                if ($k === 'birth_date' && !valid_date((string)$v)) {
                    throw new RuntimeException('Sana YYYY-MM-DD bo\'lsin');
                }
                if ($k === 'status' && !in_array($v, ['active', 'archived'], true)) {
                    throw new RuntimeException('status: active yoki archived');
                }
                $set[] = "`$k` = ?";
                $vals[] = $v === '' ? null : $v;
            }
            if ($set) {
                $vals[] = $x['id'];
                q('UPDATE athletes SET ' . implode(', ', $set) . ' WHERE id = ?', $vals);
            }
            if (isset($a['smenlar'])) {
                $ids = array_slice(array_values(array_unique(array_map('intval', (array)$a['smenlar']))), 0, 3);
                q('DELETE FROM athlete_shifts WHERE athlete_id = ?', [$x['id']]);
                foreach ($ids as $sid) {
                    q('INSERT INTO athlete_shifts (athlete_id, shift_id) VALUES (?, ?)', [$x['id'], $sid]);
                }
                q('UPDATE athletes SET shifts_count = ? WHERE id = ?', [max(1, count($ids)), $x['id']]);
            }
            log_action($U, 'MCP: sportchi tahrirlandi ' . athlete_full($x));
            return mcp_athlete_row(athlete_get((int)$x['id']));
        }];
    $t['ulash_havolasi'] = ['ro' => false, 'description' => "Sportchini Telegramga ulash havolasi. kim: parent (ota-ona), parent2 (ikkinchi ota-ona), self (sportchining o'zi).",
        'schema' => mcp_obj(['id' => $int, 'kim' => ['type' => 'string', 'enum' => ['parent', 'parent2', 'self']]], ['id', 'kim']),
        'fn' => function ($a) use ($U) {
            if (!athlete_get((int)$a['id'])) {
                throw new RuntimeException('Topilmadi');
            }
            return link_create((int)$a['id'], (string)$a['kim'], $U);
        }];
    $t['balans_ozgartirish'] = ['ro' => false, 'description' => "Sportchi balansiga pul qo'shish (turi=naqd, musbat summa) yoki tuzatish (turi=tuzatish, + yoki -). Foydalanuvchi tasdiqlagandan keyin chaqiring.",
        'schema' => mcp_obj(['id' => $int, 'summa' => $int, 'turi' => ['type' => 'string', 'enum' => ['naqd', 'tuzatish']], 'izoh' => $str], ['id', 'summa', 'turi']),
        'fn' => function ($a) use ($U) {
            $bal = ($a['turi'] === 'naqd') ? balance_cash($U, (int)$a['id'], (int)$a['summa'], (string)($a['izoh'] ?? 'MCP'))
                : balance_adjust($U, (int)$a['id'], (int)$a['summa'], (string)($a['izoh'] ?? 'MCP'));
            return ['yangi_balans' => $bal];
        }];
    $t['cheklar'] = ['ro' => true, 'description' => "Balansni to'ldirish cheklari. holat: pending | approved | rejected.", 'schema' => mcp_obj(['holat' => $str]),
        'fn' => fn($a) => q("SELECT p.id, p.amount, p.status, p.reason, p.created_at, a.code, CONCAT(a.last_name,' ',a.first_name) ism FROM payments p JOIN athletes a ON a.id = p.athlete_id WHERE p.status = ? ORDER BY p.id DESC LIMIT 100",
            [in_array($a['holat'] ?? '', ['approved', 'rejected'], true) ? $a['holat'] : 'pending'])->fetchAll()];
    $t['chek_korib_chiqish'] = ['ro' => false, 'description' => "Chekni tasdiqlash (balansga pul tushadi) yoki rad etish.", 'schema' => mcp_obj(['id' => $int, 'tasdiq' => $bool, 'summa' => $int, 'sabab' => $str], ['id', 'tasdiq']),
        'fn' => function ($a) use ($U) {
            payment_review($U, (int)$a['id'], !empty($a['tasdiq']), (string)($a['sabab'] ?? ''), (int)($a['summa'] ?? 0));
            return 'OK';
        }];

    // ---- Smenlar, reja, bar ----
    $t['smenlar'] = ['ro' => true, 'description' => "Smenlar: kunlar (1=Du..7=Ya), vaqt, limit, band joylar.", 'schema' => mcp_obj([]),
        'fn' => fn() => array_map(fn($s) => $s + ['band' => shift_taken((int)$s['id'])], q('SELECT * FROM shifts WHERE active = 1 ORDER BY start_time')->fetchAll())];
    $t['smen_saqlash'] = ['ro' => false, 'description' => "Smen qo'shish yoki o'zgartirish (id bo'lsa o'zgartiradi).",
        'schema' => mcp_obj(['id' => $int, 'nomi' => $str, 'kunlar' => ['type' => 'array', 'items' => $int], 'boshlanish' => $str, 'tugash' => $str, 'limit' => $int], ['nomi', 'kunlar', 'boshlanish', 'tugash', 'limit']),
        'fn' => function ($a) use ($U) {
            $days = array_values(array_unique(array_filter(array_map('intval', (array)$a['kunlar']), fn($d) => $d >= 1 && $d <= 7)));
            sort($days);
            if (!$days || !preg_match('~^\d\d:\d\d$~', (string)$a['boshlanish']) || !preg_match('~^\d\d:\d\d$~', (string)$a['tugash']) || $a['tugash'] <= $a['boshlanish']) {
                throw new RuntimeException('Kun yoki vaqt noto\'g\'ri');
            }
            $v = [clip((string)$a['nomi'], 64), implode(',', $days), $a['boshlanish'], $a['tugash'], max(1, (int)$a['limit'])];
            if (!empty($a['id'])) {
                q('UPDATE shifts SET name=?, days=?, start_time=?, end_time=?, capacity=? WHERE id = ?', array_merge($v, [(int)$a['id']]));
            } else {
                q('INSERT INTO shifts (name, days, start_time, end_time, capacity) VALUES (?,?,?,?,?)', $v);
            }
            log_action($U, 'MCP: smen saqlandi ' . $v[0]);
            return 'OK';
        }];
    $t['kunlik_reja'] = ['ro' => false, 'description' => "Hafta kuni uchun mashg'ulot rejasi va olib kelinadigan narsalar (kun: 1=Du..7=Ya).",
        'schema' => mcp_obj(['kun' => $int, 'turi' => $str, 'izoh' => $str, 'narsalar' => ['type' => 'array', 'items' => $str]], ['kun', 'turi']),
        'fn' => function ($a) {
            $wd = (int)$a['kun'];
            if ($wd < 1 || $wd > 7) {
                throw new RuntimeException('kun 1..7');
            }
            q('INSERT INTO day_plans (weekday, shift_id, title, note, items) VALUES (?,0,?,?,?) ON DUPLICATE KEY UPDATE title = VALUES(title), note = VALUES(note), items = VALUES(items)',
                [$wd, clip((string)$a['turi'], 80), clip((string)($a['izoh'] ?? ''), 500) ?: null, implode("\n", array_map(fn($x) => clip((string)$x, 40), (array)($a['narsalar'] ?? [])))]);
            return 'OK';
        }];
    $t['bar_mahsulotlar'] = ['ro' => true, 'description' => "Bar mahsulotlari.", 'schema' => mcp_obj([]), 'fn' => fn() => products_list(true)];
    $t['bar_mahsulot_saqlash'] = ['ro' => false, 'description' => "Bar mahsulotini qo'shish/o'zgartirish. qoldiq bo'sh = cheksiz.",
        'schema' => mcp_obj(['id' => $int, 'nomi' => $str, 'narx' => $int, 'qoldiq' => ['type' => ['integer', 'null']], 'yashirish' => $bool], ['nomi', 'narx']),
        'fn' => function ($a) {
            $v = [clip((string)$a['nomi'], 80), max(1, (int)$a['narx']), isset($a['qoldiq']) && $a['qoldiq'] !== null ? max(0, (int)$a['qoldiq']) : null];
            if (!empty($a['id'])) {
                q('UPDATE products SET name=?, price=?, stock=?, active=? WHERE id = ?', array_merge($v, [empty($a['yashirish']) ? 1 : 0, (int)$a['id']]));
            } else {
                q('INSERT INTO products (name, price, stock) VALUES (?,?,?)', $v);
            }
            return 'OK';
        }];

    // ---- Sozlamalar va funksiyalar ----
    $t['sozlamalar'] = ['ro' => true, 'description' => "Barcha sozlamalar (narxlar, karta, brend, qoidalar...).", 'schema' => mcp_obj([]),
        'fn' => fn() => array_intersect_key(settings_all() + DEFAULT_SETTINGS, array_flip(MCP_SETTING_KEYS))];
    $t['sozlama_ozgartirish'] = ['ro' => false, 'description' => "Bitta sozlamani o'zgartirish. Kalitlar: " . implode(', ', MCP_SETTING_KEYS),
        'schema' => mcp_obj(['kalit' => ['type' => 'string', 'enum' => MCP_SETTING_KEYS], 'qiymat' => $str], ['kalit', 'qiymat']),
        'fn' => function ($a) use ($U) {
            $k = (string)$a['kalit'];
            $v = (string)$a['qiymat'];
            if (!in_array($k, MCP_SETTING_KEYS, true)) {
                throw new RuntimeException('Kalit ruxsat etilmagan');
            }
            if ($k === 'accent' && !preg_match('~^#[0-9a-fA-F]{6}$~', $v)) {
                throw new RuntimeException('Rang #RRGGBB bo\'lsin');
            }
            if ($k === 'custom_css' && preg_match('~<|>|javascript:|expression\s*\(|@import|url\s*\(~i', $v)) {
                throw new RuntimeException('CSS da ruxsat etilmagan narsa bor');
            }
            if (in_array($k, ['price_1', 'price_2', 'price_3', 'card_price', 'checkout_hours', 'remind_before_min'], true)) {
                $v = (string)max(0, (int)$v);
            }
            if ($k === 'card_number') {
                $v = preg_replace('~\D~', '', $v);
            }
            setting_set($k, $v);
            log_action($U, "MCP: sozlama $k");
            return 'OK';
        }];
    $t['funksiyalar'] = ['ro' => true, 'description' => "Funksiyalar ro'yxati va holati.", 'schema' => mcp_obj([]), 'fn' => fn() => features_state()];
    $t['funksiya'] = ['ro' => false, 'description' => "Funksiyani yoqish yoki o'chirish (kalit funksiyalar ro'yxatidan).", 'schema' => mcp_obj(['kalit' => $str, 'yoqish' => $bool], ['kalit', 'yoqish']),
        'fn' => function ($a) use ($U) {
            if (!isset(FEATURES[$a['kalit']])) {
                throw new RuntimeException('Bunday funksiya yo\'q');
            }
            if ($a['kalit'] === 'mcp' && empty($a['yoqish'])) {
                throw new RuntimeException('MCP ni MCP orqali o\'chirib bo\'lmaydi: ilovadan o\'chiring');
            }
            q('INSERT INTO features (k, enabled) VALUES (?, ?) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)', [$a['kalit'], empty($a['yoqish']) ? 0 : 1]);
            log_action($U, 'MCP: funksiya ' . $a['kalit'] . (empty($a['yoqish']) ? ' off' : ' on'));
            return 'OK';
        }];

    // ---- Xabarlar ----
    $t['xabar_yuborish'] = ['ro' => false, 'description' => "Hozir ommaviy xabar yuborish. kimga: athletes (sportchilar oilalari), all (hamma), debtors (qarzdorlar), staff (trenerlar), shift:ID. Foydalanuvchi tasdiqlagach chaqiring.",
        'schema' => mcp_obj(['matn' => $str, 'kimga' => $str], ['matn', 'kimga']),
        'fn' => function ($a) use ($U) {
            $text = trim((string)$a['matn']);
            if ($text === '' || mb_strlen($text) > 3500) {
                throw new RuntimeException('Matn bo\'sh yoki juda uzun');
            }
            @set_time_limit(0);
            $n = 0;
            foreach (sched_recipients((string)$a['kimga']) as $tg) {
                if (tg_send($tg, e($text))) {
                    $n++;
                }
                usleep(40000);
            }
            log_action($U, "MCP: ommaviy xabar {$n} ta");
            return "Yuborildi: {$n}";
        }];
    $t['rejali_xabarlar'] = ['ro' => true, 'description' => "Rejali (vaqti kelganda avtomatik) xabarlar.", 'schema' => mcp_obj([]), 'fn' => fn() => q('SELECT * FROM scheduled_msgs ORDER BY id')->fetchAll()];
    $t['rejali_xabar_saqlash'] = ['ro' => false, 'description' => "Rejali xabar qo'shish/o'zgartirish. turi: weekly (kunlar 1..7), daily, once (sana YYYY-MM-DD). vaqt HH:MM. kimga: athletes|all|debtors|staff|shift:ID.",
        'schema' => mcp_obj(['id' => $int, 'matn' => $str, 'kimga' => $str, 'turi' => ['type' => 'string', 'enum' => ['weekly', 'daily', 'once']], 'kunlar' => ['type' => 'array', 'items' => $int], 'vaqt' => $str, 'sana' => $str, 'faol' => $bool], ['matn', 'kimga', 'turi', 'vaqt']),
        'fn' => function ($a) use ($U) {
            if (!preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', (string)$a['vaqt']) || ($a['turi'] === 'once' && !valid_date((string)($a['sana'] ?? '')))) {
                throw new RuntimeException('Vaqt yoki sana noto\'g\'ri');
            }
            $days = implode(',', array_values(array_filter(array_map('intval', (array)($a['kunlar'] ?? [1, 2, 3, 4, 5, 6, 7])), fn($d) => $d >= 1 && $d <= 7)) ?: [1, 2, 3, 4, 5, 6, 7]);
            $v = [(string)$a['matn'], (string)$a['kimga'], (string)$a['turi'], $days, (string)$a['vaqt'], $a['turi'] === 'once' ? $a['sana'] : null, !isset($a['faol']) || $a['faol'] ? 1 : 0];
            if (!empty($a['id'])) {
                q('UPDATE scheduled_msgs SET text=?, target=?, kind=?, days=?, time=?, run_date=?, active=? WHERE id = ?', array_merge($v, [(int)$a['id']]));
            } else {
                q('INSERT INTO scheduled_msgs (text, target, kind, days, time, run_date, active) VALUES (?,?,?,?,?,?,?)', $v);
            }
            return 'OK';
        }];
    $t['rejali_xabar_ochirish'] = ['ro' => false, 'description' => "Rejali xabarni o'chirish.", 'schema' => mcp_obj(['id' => $int], ['id']),
        'fn' => fn($a) => q('DELETE FROM scheduled_msgs WHERE id = ?', [(int)$a['id']])->rowCount() ? 'O\'chirildi' : 'Topilmadi'];

    // ---- SQL ----
    $t['sql_oqish'] = ['ro' => true, 'description' => "Bazadan o'qish: faqat SELECT / SHOW / DESCRIBE (ko'pi bilan 300 qator).", 'schema' => mcp_obj(['sql' => $str], ['sql']),
        'fn' => function ($a) {
            $sql = trim((string)$a['sql']);
            if (!preg_match('~^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN)\b~i', $sql) || preg_match('~;\s*\S~', $sql) || preg_match('~\b(INTO\s+OUTFILE|LOAD_FILE|SLEEP|BENCHMARK)\b~i', $sql)) {
                throw new RuntimeException('Faqat bitta SELECT/SHOW/DESCRIBE so\'rovi');
            }
            return array_slice(db()->query($sql)->fetchAll(), 0, 300);
        }];
    $t['sql_yozish'] = ['ro' => false, 'description' => "Bazaga yozish (INSERT/UPDATE/DELETE/ALTER). Bajarishdan oldin avtomatik zaxira olinadi. Faqat foydalanuvchi so'raganda va tasdiqlaganda.",
        'schema' => mcp_obj(['sql' => $str], ['sql']),
        'fn' => function ($a) use ($U) {
            $sql = trim((string)$a['sql']);
            if (preg_match('~;\s*\S~', $sql) || preg_match('~\b(DROP\s+DATABASE|GRANT|REVOKE|CREATE\s+USER|INTO\s+OUTFILE|LOAD\s+DATA|SHUTDOWN)\b~i', $sql)
                || !preg_match('~^(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE\s+TABLE|CREATE\s+INDEX|DROP\s+TABLE|TRUNCATE)\b~i', $sql)) {
                throw new RuntimeException('Bu so\'rov turi ruxsat etilmagan (bitta yozuvchi so\'rov bo\'lsin)');
            }
            $b = basename(backup_create('mcp-sql'));
            $n = db()->exec($sql);
            log_action($U, 'MCP SQL: ' . mb_substr($sql, 0, 200));
            return "Bajarildi, {$n} qator. Oldingi holat zaxirasi: {$b}";
        }];
    return $t;
}
