<?php
declare(strict_types=1);

$config = $argv[1] ?? '';
if ($config === '' || !is_file($config)) { fwrite(STDERR, "Missing config path\n"); exit(2); }
require $config;

function manual_donor_hash(string $value): string {
    if (strlen(DONOR_ID_HMAC_KEY) < 32) throw new RuntimeException('DONOR_ID_HMAC_KEY is not configured');
    return hash_hmac('sha256', $value, DONOR_ID_HMAC_KEY);
}

$email = 'honganhtrano@gmail.com';
$name = 'Hồng Anh';
$message = 'trả nợ';
$amount = 1200000;
$db = db();
$db->beginTransaction();
try {
    $emailNorm = mb_strtolower(trim($email));
$emailHash = manual_donor_hash($emailNorm);
    $sub = 'manual:' . hash('sha256', $emailNorm);
    $u = $db->prepare('SELECT id FROM donor_users WHERE email_hash=? LIMIT 1 FOR UPDATE');
    $u->execute([$emailHash]);
    $userId = $u->fetchColumn();
    if (!$userId) {
        $db->prepare('INSERT INTO donor_users(google_sub,email,email_hash,display_name) VALUES(?,?,?,?)')
            ->execute([$sub, $emailNorm, $emailHash, $name]);
        $userId = (int)$db->lastInsertId();
    } else {
        $db->prepare('UPDATE donor_users SET email=?,display_name=? WHERE id=?')->execute([$emailNorm, $name, $userId]);
    }
    do {
        $code = PREFIX . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $s = $db->prepare('SELECT 1 FROM donations WHERE code=?');
        $s->execute([$code]);
    } while ($s->fetchColumn());
    $txId = 'MANUAL-' . strtoupper(bin2hex(random_bytes(8)));
    $db->prepare("INSERT INTO donations(code,name,message,expected_amount,paid_amount,status,tx_id,user_id,required_amount,queue_state,status_token) VALUES(?,?,?,?,?,'paid',?,?,?,?,?)")
        ->execute([$code, $name, $message, $amount, $amount, $txId, $userId, $amount, 'queued', bin2hex(random_bytes(32))]);
    $donationId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO payment_transactions(tx_id,paid_amount,content,donation_id,gateway,direction,decision) VALUES(?,?,?,?,?,'IN','matched')")
        ->execute([$txId, $amount, $code . ' ' . $message, $donationId, 'MANUAL']);
    try {
        $kpi = $db->query('SELECT collected FROM donation_kpi_state WHERE id=1 FOR UPDATE')->fetchColumn();
        if ($kpi !== false) $db->prepare('UPDATE donation_kpi_state SET collected=collected+?,event_at=UNIX_TIMESTAMP() WHERE id=1')->execute([$amount]);
    } catch (Throwable $ignored) {
        // Keep the donation creation independent from an optional KPI table.
    }
    $db->commit();
    $result = ['code'=>$code, 'tx_id'=>$txId, 'donation_id'=>$donationId, 'amount'=>$amount, 'name'=>$name, 'email'=>$emailNorm, 'message'=>$message];
    file_put_contents(dirname($config) . DIRECTORY_SEPARATOR . 'manual-donation-result.json', json_encode($result, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . PHP_EOL, LOCK_EX);
    echo json_encode($result, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1);
}
