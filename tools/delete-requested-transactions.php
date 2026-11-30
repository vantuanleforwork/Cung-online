<?php
// One-time deployment task: remove only the explicitly requested transactions.
declare(strict_types=1);

$config = $argv[1] ?? '';
if ($config === '' || !is_file($config)) {
    fwrite(STDERR, "Missing config path\n");
    exit(2);
}
require $config;

$ids = ['DNTVTL5W7RQ6', 'DNTVTL7W7SFN'];
$db = db();
$db->beginTransaction();
try {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $s = $db->prepare("SELECT tx_id, donation_id FROM payment_transactions WHERE tx_id IN ($placeholders) FOR UPDATE");
    $s->execute($ids);
    $payments = $s->fetchAll(PDO::FETCH_ASSOC);
    $donationIds = array_values(array_filter(array_map(static fn(array $row): ?int =>
        $row['donation_id'] === null ? null : (int)$row['donation_id'], $payments), static fn(?int $id): bool => $id !== null));

    $deletedDonations = 0;
    if ($donationIds) {
        $dp = implode(',', array_fill(0, count($donationIds), '?'));
        $d = $db->prepare("DELETE FROM donations WHERE id IN ($dp)");
        $d->execute($donationIds);
        $deletedDonations = $d->rowCount();
    }
    $p = $db->prepare("DELETE FROM payment_transactions WHERE tx_id IN ($placeholders)");
    $p->execute($ids);
    $deletedPayments = $p->rowCount();
    $db->commit();
    echo json_encode([
        'requested' => $ids,
        'matched_payments' => count($payments),
        'deleted_payments' => $deletedPayments,
        'deleted_donations' => $deletedDonations,
    ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
