<?php
declare(strict_types=1);

// ===== Balans (hisob): to'ldirish, vznos, bar, plastik karta =====
// Har bir pul harakati transactions jadvaliga yoziladi. Balans hech qachon manfiy bo'lmaydi.

const TX_TYPES = ['topup', 'cash', 'vznos', 'bar', 'card', 'refund', 'adjust'];

// Atomik o'zgartirish. Ichki tranzaksiya ichida ham, tashqarisida ham ishlaydi.
function balance_change(int $athleteId, int $amount, string $type, string $note = '', ?array $by = null, ?int $refId = null): int
{
    if ($amount === 0) {
        throw new RuntimeException(t('e_amount'));
    }
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        $a = row('SELECT id, balance FROM athletes WHERE id = ? FOR UPDATE', [$athleteId]);
        if (!$a) {
            throw new RuntimeException(t('e_not_found'));
        }
        $new = (int)$a['balance'] + $amount;
        if ($new < 0) {
            throw new RuntimeException(t('e_low_balance', ['need' => money(-$amount), 'have' => money((int)$a['balance'])]));
        }
        q('UPDATE athletes SET balance = ? WHERE id = ?', [$new, $athleteId]);
        q('INSERT INTO transactions (athlete_id, amount, type, note, ref_id, by_user, balance_after) VALUES (?,?,?,?,?,?,?)',
            [$athleteId, $amount, $type, clip($note, 255) ?: null, $refId, $by['id'] ?? null, $new]);
        if ($own) {
            $pdo->commit();
        }
        return $new;
    } catch (Throwable $ex) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

// Abonement tugagan (yoki hali to'lanmagan) bo'lsa va balans yetsa, vznos yechiladi.
// true qaytsa yechildi.
function charge_vznos(int $athleteId, ?array $by = null): bool
{
    if (!feature_on('auto_vznos')) {
        return false;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $a = row("SELECT * FROM athletes WHERE id = ? AND status = 'active' FOR UPDATE", [$athleteId]);
        if (!$a || athlete_is_paid($a)) {
            $pdo->commit();
            return false;
        }
        $price = price_for((int)$a['shifts_count']);
        if ($price <= 0 || (int)$a['balance'] < $price) {
            $pdo->commit();
            return false;
        }
        // Uzilishsiz davom: kecha tugagan bo'lsa, kechadan boshlab 30 kun
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $from = ($a['paid_until'] && $a['paid_until'] >= $yesterday) ? $a['paid_until'] : $yesterday;
        $until = date('Y-m-d', strtotime($from . ' +30 days'));
        balance_change((int)$a['id'], -$price, 'vznos', $a['shifts_count'] . ' smen, ' . date('d.m', strtotime($from . ' +1 day')) . '–' . date('d.m.Y', strtotime($until)), $by);
        q('UPDATE athletes SET paid_until = ? WHERE id = ?', [$until, $a['id']]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    $a['paid_until'] = $until;
    notify_athlete($a, 'n_vznos', ['sum' => money($price), 'date' => date('d.m.Y', strtotime($until)), 'bal' => money((int)$a['balance'] - $price)]);
    log_action($by, 'Vznos yechildi: ' . athlete_full($a) . ', ' . money($price));
    return true;
}

// Chek (balansni to'ldirish) ko'rib chiqiladi. $amount berilsa, trener summani tuzatgan bo'ladi.
function payment_review(array $by, int $id, bool $ok, string $reason = '', int $amount = 0): array
{
    if (!can($by, 'payments')) {
        throw new RuntimeException(t('e_denied'));
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = row('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$id]);
        if (!$p) {
            throw new RuntimeException(t('e_not_found'));
        }
        if ($p['status'] !== 'pending') {
            throw new RuntimeException(t('e_reviewed'));
        }
        if ($ok && $amount > 0 && $amount !== (int)$p['amount']) {
            $p['amount'] = $amount;
        }
        if ($ok && (int)$p['amount'] <= 0) {
            throw new RuntimeException(t('e_amount'));
        }
        q('UPDATE payments SET status = ?, amount = ?, reason = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?',
            [$ok ? 'approved' : 'rejected', (int)$p['amount'], $ok ? null : clip($reason, 255), $by['id'], $id]);
        $bal = null;
        if ($ok) {
            $bal = balance_change((int)$p['athlete_id'], (int)$p['amount'], 'topup', 'Chek #' . $id, $by, $id);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    $a = athlete_get((int)$p['athlete_id']);
    if ($a) {
        if ($ok) {
            notify_athlete($a, 'n_topup_ok', ['sum' => money((int)$p['amount']), 'bal' => money((int)$bal)]);
            charge_vznos((int)$a['id'], $by);
        } else {
            notify_athlete($a, 'n_pay_bad', ['reason' => e($reason ?: '—')]);
        }
        log_action($by, ($ok ? 'Tasdiqladi' : 'Rad etdi') . ": chek #{$id}, " . athlete_full($a) . ', ' . money((int)$p['amount']));
    }
    return $p;
}

// Trener naqd pul qabul qilib balansga qo'shadi
function balance_cash(array $by, int $athleteId, int $amount, string $note): int
{
    if (!can($by, 'payments') || $amount <= 0 || $amount > 50000000) {
        throw new RuntimeException($amount <= 0 ? t('e_amount') : t('e_denied'));
    }
    $bal = balance_change($athleteId, $amount, 'cash', $note ?: 'Naqd', $by);
    $a = athlete_get($athleteId);
    notify_athlete($a, 'n_topup_ok', ['sum' => money($amount), 'bal' => money($bal)]);
    log_action($by, 'Naqd qo\'shdi: ' . athlete_full($a) . ', ' . money($amount));
    charge_vznos($athleteId, $by);
    return $bal;
}

// Admin balansni to'g'rilaydi (+ yoki -)
function balance_adjust(array $by, int $athleteId, int $amount, string $note): int
{
    if (!role_at_least($by, 'admin')) {
        throw new RuntimeException(t('e_denied'));
    }
    $bal = balance_change($athleteId, $amount, 'adjust', $note ?: 'Tuzatish', $by);
    log_action($by, 'Balans tuzatildi: #' . $athleteId . ', ' . money($amount));
    return $bal;
}

// Plastik karta buyurtmasi: pul yetsa yechiladi va adminga xabar boradi
function card_order(array $by, array $a): int
{
    if (!feature_on('plastic_card')) {
        throw new RuntimeException(t('e_feature_off'));
    }
    if (row("SELECT 1 FROM card_orders WHERE athlete_id = ? AND status = 'paid'", [$a['id']])) {
        throw new RuntimeException(t('e_card_pending'));
    }
    // Oldin karta berilgan bo'lsa, bu yo'qolgan karta o'rniga yangisi: eski kartadagi QR bekor qilinadi
    $reissue = (bool)row("SELECT 1 FROM card_orders WHERE athlete_id = ? AND status = 'printed'", [$a['id']]);
    $price = (int)setting('card_price');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q("INSERT INTO card_orders (athlete_id, status) VALUES (?, 'paid')", [$a['id']]);
        $oid = (int)$pdo->lastInsertId();
        if ($price > 0) {
            balance_change((int)$a['id'], -$price, 'card', 'Plastik karta #' . $oid, $by, $oid);
        }
        if ($reissue) {
            q('UPDATE athletes SET qr_token = ? WHERE id = ?', [rand_token(18), $a['id']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    $url = base_dir() . '/card/?id=' . $a['id'] . '&s=' . card_sign((int)$a['id']);
    $kb = preg_match('~^https://~', $url) ? ['inline_keyboard' => [[['text' => '🖨 Chop etish', 'url' => $url]]]] : null;
    notify_staff('admin', t('n_card_order', ['name' => e(athlete_full($a)), 'code' => e($a['code']), 'sum' => money($price)], 'uz') . ($reissue ? "\n" . t('n_card_reissue', [], 'uz') : ''), $kb);
    log_action($by, 'Plastik karta buyurtma' . ($reissue ? ' (yo\'qolgan karta o\'rniga, eski QR bekor)' : '') . ': ' . athlete_full($a));
    return $oid;
}

// ===== Bar =====
function products_list(bool $all = false): array
{
    return q('SELECT * FROM products' . ($all ? '' : ' WHERE active = 1') . ' ORDER BY sort, name')->fetchAll();
}

// $byStaff = true: trener sotdi (darhol berildi). false: sportchi buyurtma qildi (trener beradi).
function bar_buy(array $by, array $a, int $productId, int $qty, bool $byStaff): array
{
    if (!feature_on('bar')) {
        throw new RuntimeException(t('e_feature_off'));
    }
    $qty = max(1, min(20, $qty));
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = row('SELECT * FROM products WHERE id = ? AND active = 1 FOR UPDATE', [$productId]);
        if (!$p) {
            throw new RuntimeException(t('e_not_found'));
        }
        if ($p['stock'] !== null && (int)$p['stock'] < $qty) {
            throw new RuntimeException(t('e_stock', ['name' => $p['name']]));
        }
        $sum = (int)$p['price'] * $qty;
        q('INSERT INTO bar_orders (athlete_id, product_id, name, qty, amount, status, by_user, handled_by, handled_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$a['id'], $p['id'], $p['name'], $qty, $sum, $byStaff ? 'given' : 'pending', $by['id'], $byStaff ? $by['id'] : null, $byStaff ? date('Y-m-d H:i:s') : null]);
        $oid = (int)$pdo->lastInsertId();
        $bal = balance_change((int)$a['id'], -$sum, 'bar', $p['name'] . ($qty > 1 ? ' ×' . $qty : ''), $by, $oid);
        if ($p['stock'] !== null) {
            q('UPDATE products SET stock = stock - ? WHERE id = ?', [$qty, $p['id']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    $item = e($p['name']) . ($qty > 1 ? ' ×' . $qty : '');
    if ($byStaff) {
        notify_athlete($a, 'n_bar_bought', ['item' => $item, 'sum' => money($sum), 'bal' => money($bal)]);
    } else {
        notify_staff('coach', t('n_bar_order', ['name' => e(athlete_full($a)), 'item' => $item, 'sum' => money($sum)], 'uz'));
    }
    log_action($by, 'Bar: ' . athlete_full($a) . ', ' . $p['name'] . ' ×' . $qty . ', ' . money($sum));
    return ['id' => $oid, 'balance' => $bal];
}

// Buyurtmani berish yoki bekor qilish (bekor qilinsa pul qaytadi)
function bar_handle(array $by, int $orderId, bool $give): void
{
    if (!role_at_least($by, 'coach')) {
        throw new RuntimeException(t('e_denied'));
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $o = row("SELECT * FROM bar_orders WHERE id = ? AND status = 'pending' FOR UPDATE", [$orderId]);
        if (!$o) {
            throw new RuntimeException(t('e_reviewed'));
        }
        q('UPDATE bar_orders SET status = ?, handled_by = ?, handled_at = NOW() WHERE id = ?', [$give ? 'given' : 'cancelled', $by['id'], $orderId]);
        if (!$give) {
            balance_change((int)$o['athlete_id'], (int)$o['amount'], 'refund', 'Bekor: ' . $o['name'], $by, $orderId);
            q('UPDATE products SET stock = stock + ? WHERE id = ? AND stock IS NOT NULL', [$o['qty'], $o['product_id']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    $a = athlete_get((int)$o['athlete_id']);
    if ($a) {
        notify_athlete($a, $give ? 'n_bar_given' : 'n_bar_cancelled', ['item' => e($o['name']), 'sum' => money((int)$o['amount'])]);
    }
}
