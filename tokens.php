<?php
// Token wallet helpers (1 VND = 1 Token). All balance mutations run inside InnoDB transactions.

function token_schema_ready(PDO $db): bool {
    static $cache = [];
    $id = spl_object_id($db);
    if (array_key_exists($id, $cache)) return $cache[$id];
    try {
        $cols = array_column($db->query('SHOW COLUMNS FROM donor_users')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        $hasCol = in_array('token_balance', $cols, true);
        $hasTopups = (bool)$db->query("SHOW TABLES LIKE 'token_topups'")->fetchColumn();
        $hasLedger = (bool)$db->query("SHOW TABLES LIKE 'token_ledger'")->fetchColumn();
        return $cache[$id] = ($hasCol && $hasTopups && $hasLedger);
    } catch (Throwable $e) {
        return $cache[$id] = false;
    }
}

function token_balance(PDO $db, int $userId): int {
    if ($userId <= 0 || !token_schema_ready($db)) return 0;
    $s = $db->prepare('SELECT token_balance FROM donor_users WHERE id=?');
    $s->execute([$userId]);
    return max(0, (int)$s->fetchColumn());
}

function token_extract_topup_code(string $content): ?string {
    $upper = strtoupper($content);
    $clean = preg_replace('/[\s\-_]+/', '', $upper);
    $pattern = '/' . preg_quote(PREFIX, '/') . 'TK[A-Z0-9]{6}/';
    if (preg_match($pattern, $upper, $m)) return $m[0];
    if (is_string($clean) && preg_match($pattern, $clean, $m)) return $m[0];
    return null;
}

// Caller must hold an InnoDB transaction and FOR UPDATE lock on $topup (status = 'pending').
function credit_token_topup(PDO $db, array $payment, array $topup): int {
    $credit = (int)$payment['paid_amount'];
    $userId = (int)$topup['user_id'];
    if ($credit <= 0 || $userId <= 0) {
        throw new InvalidArgumentException('Invalid token top-up credit parameters.');
    }
    $lockUser = $db->prepare('SELECT token_balance FROM donor_users WHERE id=? FOR UPDATE');
    $lockUser->execute([$userId]);
    $current = $lockUser->fetchColumn();
    if ($current === false) {
        throw new RuntimeException('Donor account not found for token top-up.');
    }
    $newBalance = (int)$current + $credit;

    $updTopup = $db->prepare("UPDATE token_topups SET status='paid', credited_amount=?, tx_id=?, paid_at=NOW() WHERE id=? AND status='pending'");
    $updTopup->execute([$credit, $payment['tx_id'], (int)$topup['id']]);
    if ($updTopup->rowCount() !== 1) {
        return (int)$current;
    }

    $db->prepare('UPDATE donor_users SET token_balance=? WHERE id=?')
       ->execute([$newBalance, $userId]);

    $db->prepare("INSERT INTO token_ledger(user_id,delta,balance_after,kind,ref_id,note) VALUES(?,?,?,'topup',?,?)")
       ->execute([$userId, $credit, $newBalance, (string)$payment['tx_id'], 'Nạp Tokens #' . $topup['code']]);

    $db->prepare("UPDATE payment_transactions SET decision='matched' WHERE tx_id=?")
       ->execute([$payment['tx_id']]);

    return $newBalance;
}

// Caller must hold an InnoDB transaction and FOR UPDATE lock on donor_users row.
function debit_tokens_for_donation(PDO $db, int $userId, int $donationId, int $amount): int {
    if ($amount <= 0 || $userId <= 0) {
        throw new InvalidArgumentException('Số lượng Tokens không hợp lệ.');
    }
    $upd = $db->prepare('UPDATE donor_users SET token_balance = token_balance - ? WHERE id=? AND token_balance >= ?');
    $upd->execute([$amount, $userId, $amount]);
    if ($upd->rowCount() !== 1) {
        throw new InvalidArgumentException('Số dư Tokens không đủ để thực hiện lượt donate này.');
    }
    $balStmt = $db->prepare('SELECT token_balance FROM donor_users WHERE id=?');
    $balStmt->execute([$userId]);
    $newBalance = (int)$balStmt->fetchColumn();

    $db->prepare("INSERT INTO token_ledger(user_id,delta,balance_after,kind,ref_id,note) VALUES(?,?,?,'donate',?,?)")
       ->execute([$userId, -$amount, $newBalance, 'donation_' . $donationId, 'Donate #' . $donationId]);

    return $newBalance;
}
