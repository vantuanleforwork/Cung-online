<?php
require __DIR__ . '/common.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!has_valid_overlay_key($_GET['k'] ?? null)) { http_response_code(403); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 2048), true);
$id = is_array($in) ? filter_var($in['id'] ?? null, FILTER_VALIDATE_INT) : false;
$token = is_array($in) ? ($in['claim_token'] ?? '') : '';
$clientId = normalize_overlay_client_id(is_array($in) ? ($in['client_id'] ?? null) : null);
if (!$id || !is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
    http_response_code(400); exit('{"success":false}');
}
try {
    $db = db();
    $broadcastReady = ensure_overlay_broadcast_schema($db);
    $db->beginTransaction();
    $db->query('SELECT id FROM app_settings WHERE id=1 FOR UPDATE')->fetchColumn();
    if ($broadcastReady) overlay_touch_client($db, $clientId);

    $s = $db->prepare('SELECT id, status, shown, queue_state, claim_token FROM donations WHERE id=? FOR UPDATE');
    $s->execute([$id]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['status'] !== 'paid' || $row['queue_state'] !== 'queued'
        || !is_string($row['claim_token']) || !hash_equals($row['claim_token'], $token)) {
        $db->commit();
        http_response_code(409);
        exit('{"success":false}');
    }
    if ((int)$row['shown'] === 1) {
        $db->commit();
        echo '{"success":true}';
        exit;
    }

    if ($broadcastReady) {
        $db->prepare('INSERT INTO overlay_claims(donation_id, claim_token, client_id, delivered_at, renewed_at, acked_at)
            VALUES(?, ?, ?, NOW(), NOW(), NOW())
            ON DUPLICATE KEY UPDATE renewed_at=NOW(), acked_at=COALESCE(acked_at, NOW())')
           ->execute([$id, $token, $clientId]);
        if (!overlay_has_pending_clients($db, (int)$id, $token)) {
            $db->prepare('UPDATE donations SET shown=1 WHERE id=? AND claim_token=?')->execute([$id, $token]);
            $db->prepare('DELETE FROM overlay_claims WHERE donation_id=?')->execute([$id]);
        }
    } else {
        $db->prepare('UPDATE donations SET shown=1 WHERE id=? AND claim_token=?')->execute([$id, $token]);
    }
    $db->commit();
    echo '{"success":true}';
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Overlay ack: ' . $e->getMessage());
    http_response_code(500); echo '{"success":false}';
}
