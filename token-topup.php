<?php
require __DIR__ . '/common.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function topup_fail(int $code, string $msg): void {
    http_response_code($code >= 400 && $code < 500 ? 400 : 500);
    exit(json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE));
}

function topup_qr_url(PDO $db, string $code, int $amount): string {
    $bank = active_bank_account($db);
    return 'https://img.vietqr.io/image/' . rawurlencode($bank['bank_id']) . '-' . rawurlencode($bank['account_no']) . '-compact2.png'
        . '?amount=' . $amount . '&addInfo=' . rawurlencode($code) . '&accountName=' . rawurlencode($bank['account_name']);
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') topup_fail(405, 'Chỉ hỗ trợ POST.');
    donor_session();
    if (!is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) || !hash_equals($_SESSION['donor_csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'])) {
        topup_fail(403, 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang (F5).');
    }
    if (empty($_SESSION['donor_id'])) {
        topup_fail(401, 'Hãy đăng nhập Google để nạp Tokens.');
    }

    $db = db();
    if (!token_schema_ready($db)) {
        topup_fail(503, 'Tính năng nạp Tokens đang chờ hoàn tất nâng cấp database.');
    }

    $userId = (int)$_SESSION['donor_id'];
    $userStmt = $db->prepare('SELECT id,email,email_hash,token_balance FROM donor_users WHERE id=?');
    $userStmt->execute([$userId]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) topup_fail(401, 'Phiên đăng nhập hết hạn. Hãy đăng nhập lại Google.');

    $in = input_json(4096);
    $action = is_string($in['action'] ?? null) ? $in['action'] : 'create';

    if ($action === 'status') {
        $token = is_string($in['status_token'] ?? null) ? trim($in['status_token']) : '';
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) topup_fail(400, 'Mã theo dõi nạp Tokens không hợp lệ.');
        $s = $db->prepare('SELECT status,expected_amount,credited_amount FROM token_topups WHERE status_token=? AND user_id=?');
        $s->execute([$token, $userId]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) topup_fail(404, 'Không tìm thấy đơn nạp Tokens.');
        respond(200, [
            'status' => $row['status'],
            'expected_amount' => (int)$row['expected_amount'],
            'credited_amount' => $row['credited_amount'] !== null ? (int)$row['credited_amount'] : null,
            'token_balance' => token_balance($db, $userId),
        ]);
    }

    if ($action !== 'create') topup_fail(400, 'Thao tác không hợp lệ.');

    $context = donor_context();
    $emailHash = donor_hash(mb_strtolower(trim($user['email'])));
    if (!hash_equals($emailHash, $user['email_hash']) || donor_blocked($db, $emailHash, $context['ip'], $context['device_hash'])) {
        topup_fail(403, 'Tài khoản này đang bị tạm khóa nạp Tokens.');
    }

    if ((!is_int($in['amount'] ?? null) && !is_string($in['amount'] ?? null)) || filter_var($in['amount'], FILTER_VALIDATE_INT) === false) {
        topup_fail(400, 'Số tiền nạp không hợp lệ.');
    }
    $amount = (int)$in['amount'];
    if ($amount < 10000 || $amount > 50000000) {
        topup_fail(400, 'Số tiền nạp tối thiểu 10.000đ và tối đa 50.000.000đ (1đ = 1 Token).');
    }

    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $statusToken = bin2hex(random_bytes(32));
    $code = '';
    for ($t = 0; $t < 5; $t++) {
        $code = PREFIX . 'TK';
        for ($i = 0; $i < 6; $i++) $code .= $chars[random_int(0, 31)];
        try {
            $db->beginTransaction();
            $lock = $db->prepare('SELECT token_balance FROM donor_users WHERE id=? FOR UPDATE');
            $lock->execute([$userId]);
            $currentBalance = (int)$lock->fetchColumn();

            $pendingStmt = $db->prepare("SELECT code,status_token,expected_amount FROM token_topups
                WHERE user_id=? AND status='pending' AND created_at > NOW() - INTERVAL 10 MINUTE
                ORDER BY id DESC FOR UPDATE");
            $pendingStmt->execute([$userId]);
            $pendingList = $pendingStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($pendingList as $existing) {
                if ((int)$existing['expected_amount'] === $amount) {
                    $db->commit();
                    respond(200, [
                        'code' => $existing['code'],
                        'status_token' => $existing['status_token'],
                        'amount' => $amount,
                        'qr' => topup_qr_url($db, $existing['code'], $amount),
                        'token_balance' => $currentBalance,
                    ]);
                }
            }
            if (count($pendingList) >= 5) {
                $db->rollBack();
                topup_fail(429, 'Bạn có nhiều mã nạp đang chờ. Hãy dùng mã hiện có hoặc thử lại sau ít phút.');
            }

            $db->prepare('INSERT INTO token_topups(code,user_id,expected_amount,status_token,ip) VALUES(?,?,?,?,?)')
               ->execute([$code, $userId, $amount, $statusToken, $context['ip']]);
            $db->commit();
            respond(200, [
                'code' => $code,
                'status_token' => $statusToken,
                'amount' => $amount,
                'qr' => topup_qr_url($db, $code, $amount),
                'token_balance' => $currentBalance,
            ]);
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($t === 4 || !in_array((int)($e->errorInfo[1] ?? 0), [1062, 1205, 1213], true)) throw $e;
        }
    }
    topup_fail(500, 'Không thể tạo mã nạp Tokens lúc này.');
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Token topup error: ' . $e->getMessage());
    topup_fail(500, 'Không thể xử lý yêu cầu nạp Tokens lúc này. Vui lòng thử lại.');
}
