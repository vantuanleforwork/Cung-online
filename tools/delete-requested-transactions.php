<?php
// One-time deployment task: remove only the explicitly requested transactions.
declare(strict_types=1);

$config = $argv[1] ?? '';
if ($config === '' || !is_file($config)) {
    fwrite(STDERR, "Missing config path\n");
    exit(2);
}
require $config;

$codes = ['DNTVTL5W7RQ6', 'DNTVTL7W7SFN'];
$db = db();
$db->beginTransaction();
try {
    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $s = $db->prepare("SELECT id, tx_id FROM donations WHERE code IN ($placeholders) FOR UPDATE");
    $s->execute($codes);
    $donations = $s->fetchAll(PDO::FETCH_ASSOC);
    $donationIds = array_map(static fn(array $row): int => (int)$row['id'], $donations);
    $txIds = array_values(array_filter(array_map(static fn(array $row): ?string =>
        $row['tx_id'] === null ? null : (string)$row['tx_id'], $donations)));
    $payments = [];
    if ($txIds) {
        $tp = implode(',', array_fill(0, count($txIds), '?'));
        $t = $db->prepare("SELECT tx_id FROM payment_transactions WHERE tx_id IN ($tp) FOR UPDATE");
        $t->execute($txIds);
        $payments = $t->fetchAll(PDO::FETCH_ASSOC);
    }

    $deletedDonations = 0;
    if ($donationIds) {
        $dp = implode(',', array_fill(0, count($donationIds), '?'));
        $d = $db->prepare("DELETE FROM donations WHERE id IN ($dp)");
        $d->execute($donationIds);
        $deletedDonations = $d->rowCount();
    }
    $deletedPayments = 0;
    if ($txIds) {
        $tp = implode(',', array_fill(0, count($txIds), '?'));
        $p = $db->prepare("DELETE FROM payment_transactions WHERE tx_id IN ($tp)");
        $p->execute($txIds);
        $deletedPayments = $p->rowCount();
    }
    $db->commit();
    $result = [
        'requested_codes' => $codes,
        'matched_donations' => count($donations),
        'matched_payments' => count($payments),
        'deleted_payments' => $deletedPayments,
        'deleted_donations' => $deletedDonations,
    ];
    $resultPath = dirname($config) . DIRECTORY_SEPARATOR . 'transaction-delete-result.json';
    file_put_contents($resultPath, json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL, LOCK_EX);
    echo json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
