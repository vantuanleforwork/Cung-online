<?php
// Multi-bank receiver profiles with safe fallback to config.php constants.

function bank_config_fallback(): array {
    return [
        'id' => 0,
        'label' => 'Mặc định (config.php)',
        'bank_id' => defined('BANK_ID') ? strtoupper(trim((string)BANK_ID)) : '',
        'account_no' => defined('ACCOUNT_NO') ? trim((string)ACCOUNT_NO) : '',
        'account_name' => defined('ACCOUNT_NAME') ? trim((string)ACCOUNT_NAME) : '',
        'pay2s_secret' => defined('PAY2S_SECRET') ? trim((string)PAY2S_SECRET) : '',
        'is_active' => 1,
    ];
}

function bank_accounts_table_ready(PDO $db): bool {
    static $ready = [];
    $cid = spl_object_id($db);
    if (array_key_exists($cid, $ready)) return $ready[$cid];
    try {
        $cols = array_column($db->query('SHOW COLUMNS FROM bank_accounts')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        $required = ['id', 'label', 'bank_id', 'account_no', 'account_name', 'pay2s_secret', 'is_active'];
        $ready[$cid] = empty(array_diff($required, $cols));
    } catch (PDOException $e) {
        $ready[$cid] = false;
    }
    return $ready[$cid];
}

function seed_default_bank_account(PDO $db): void {
    if (!bank_accounts_table_ready($db)) return;
    $count = (int)$db->query('SELECT COUNT(*) FROM bank_accounts')->fetchColumn();
    if ($count > 0) return;
    $cfg = bank_config_fallback();
    if ($cfg['bank_id'] === '' || $cfg['account_no'] === '') return;
    $db->prepare('INSERT INTO bank_accounts(label,bank_id,account_no,account_name,pay2s_secret,is_active) VALUES(?,?,?,?,?,1)')
       ->execute([$cfg['bank_id'] . ' · ' . $cfg['account_no'], $cfg['bank_id'], $cfg['account_no'], $cfg['account_name'], $cfg['pay2s_secret']]);
}

function bank_accounts_list(PDO $db): array {
    if (!bank_accounts_table_ready($db)) return [];
    seed_default_bank_account($db);
    return $db->query('SELECT id,label,bank_id,account_no,account_name,(pay2s_secret<>\'\') AS has_secret,is_active FROM bank_accounts ORDER BY is_active DESC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
}

function active_bank_account(?PDO $db = null): array {
    $fallback = bank_config_fallback();
    if ($db === null) {
        try { $db = db(); } catch (Throwable $e) { return $fallback; }
    }
    if (!bank_accounts_table_ready($db)) return $fallback;
    try {
        $row = $db->query('SELECT * FROM bank_accounts WHERE is_active=1 ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            seed_default_bank_account($db);
            $row = $db->query('SELECT * FROM bank_accounts WHERE is_active=1 ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        }
        if (!$row) return $fallback;
        return [
            'id' => (int)$row['id'],
            'label' => (string)$row['label'],
            'bank_id' => strtoupper(trim((string)$row['bank_id'])),
            'account_no' => trim((string)$row['account_no']),
            'account_name' => trim((string)$row['account_name']),
            'pay2s_secret' => trim((string)$row['pay2s_secret']) !== '' ? trim((string)$row['pay2s_secret']) : $fallback['pay2s_secret'],
            'is_active' => 1,
        ];
    } catch (Throwable $e) {
        return $fallback;
    }
}

function bank_account_matches_number(string $incoming, string $configured): bool {
    $incoming = trim($incoming);
    $configured = trim($configured);
    if ($incoming === '' || $configured === '') return false;
    if ($incoming === $configured) return true;
    $accIncoming = ltrim($incoming, '0');
    $accConfig = ltrim($configured, '0');
    return $accIncoming !== '' && $accIncoming === $accConfig;
}

function bank_match_webhook_header(PDO $db, string $authHeader): ?array {
    $fallback = bank_config_fallback();
    $candidates = [];
    if ($fallback['pay2s_secret'] !== '') {
        $candidates[] = $fallback;
    }
    if (bank_accounts_table_ready($db)) {
        try {
            $rows = $db->query('SELECT * FROM bank_accounts ORDER BY is_active DESC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $secret = trim((string)$row['pay2s_secret']) !== '' ? trim((string)$row['pay2s_secret']) : $fallback['pay2s_secret'];
                if ($secret === '') continue;
                $candidates[] = [
                    'id' => (int)$row['id'],
                    'label' => (string)$row['label'],
                    'bank_id' => strtoupper(trim((string)$row['bank_id'])),
                    'account_no' => trim((string)$row['account_no']),
                    'account_name' => trim((string)$row['account_name']),
                    'pay2s_secret' => $secret,
                    'is_active' => (int)$row['is_active'],
                ];
            }
        } catch (Throwable $ignore) {}
    }
    $matched = [];
    foreach ($candidates as $cand) {
        if ($cand['pay2s_secret'] !== '' && hash_equals('Bearer ' . $cand['pay2s_secret'], $authHeader)) {
            $matched[] = $cand;
        }
    }
    if (!$matched) return null;
    foreach ($matched as $item) {
        if (!empty($item['is_active'])) return $item;
    }
    return $matched[0];
}

function bank_all_configured_accounts(PDO $db): array {
    $accounts = [];
    $fallback = bank_config_fallback();
    if ($fallback['account_no'] !== '') $accounts[] = $fallback['account_no'];
    if (bank_accounts_table_ready($db)) {
        try {
            $rows = $db->query('SELECT account_no FROM bank_accounts')->fetchAll(PDO::FETCH_COLUMN);
            foreach ($rows as $acc) {
                $acc = trim((string)$acc);
                if ($acc !== '') $accounts[] = $acc;
            }
        } catch (Throwable $ignore) {}
    }
    return array_values(array_unique($accounts));
}

function bank_admin_action(PDO $db, array $in, string $ip): string {
    if (!bank_accounts_table_ready($db)) {
        throw new RuntimeException('Chưa nâng cấp bảng bank_accounts. Hãy chạy migrate hoặc liên hệ kỹ thuật.');
    }
    $action = (string)($in['action'] ?? '');
    if ($action === 'switch_bank_account') {
        $id = filter_var($in['bank_account_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new InvalidArgumentException('Tài khoản ngân hàng không hợp lệ.');
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT id,bank_id,account_no,account_name FROM bank_accounts WHERE id=? FOR UPDATE');
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new InvalidArgumentException('Không tìm thấy tài khoản ngân hàng.');
            $db->exec('UPDATE bank_accounts SET is_active=0');
            $db->prepare('UPDATE bank_accounts SET is_active=1 WHERE id=?')->execute([$id]);
            $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
                $action,
                json_encode(['id' => (int)$id, 'bank_id' => $row['bank_id'], 'account_no' => $row['account_no']], JSON_UNESCAPED_UNICODE),
                $ip,
            ]);
            $db->commit();
            return 'Đã chuyển ngân hàng nhận donate sang ' . $row['bank_id'] . ' · ' . $row['account_no'] . '.';
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    if ($action === 'save_bank_account') {
        $id = filter_var($in['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id < 0) throw new InvalidArgumentException('ID ngân hàng không hợp lệ.');
        $bankId = strtoupper(trim((string)($in['bank_id'] ?? '')));
        $accountNo = trim((string)($in['account_no'] ?? ''));
        $accountName = strtoupper(clean((string)($in['account_name'] ?? ''), 120));
        $label = clean((string)($in['label'] ?? ''), 80);
        $secret = trim((string)($in['pay2s_secret'] ?? ''));
        $activate = !empty($in['activate']);

        if (!preg_match('/^[A-Z0-9]{2,20}$/D', $bankId)) {
            throw new InvalidArgumentException('Mã ngân hàng VietQR không hợp lệ (ví dụ: ACB, VCB, MB, TCB, BIDV).');
        }
        if (!preg_match('/^[A-Za-z0-9]{4,32}$/D', $accountNo)) {
            throw new InvalidArgumentException('Số tài khoản chỉ gồm chữ và số (4–32 ký tự, không chứa khoảng trắng).');
        }
        if ($accountName === '') {
            throw new InvalidArgumentException('Nhập tên chủ tài khoản ngân hàng.');
        }
        if ($label === '') $label = $bankId . ' · ' . $accountNo;
        if (strlen($secret) > 255) throw new InvalidArgumentException('PAY2S_SECRET tối đa 255 ký tự.');

        $db->beginTransaction();
        try {
            seed_default_bank_account($db);
            $hasAny = (int)$db->query('SELECT COUNT(*) FROM bank_accounts')->fetchColumn() > 0;
            if ($id > 0) {
                $cur = $db->prepare('SELECT * FROM bank_accounts WHERE id=? FOR UPDATE');
                $cur->execute([$id]);
                $existing = $cur->fetch(PDO::FETCH_ASSOC);
                if (!$existing) throw new InvalidArgumentException('Không tìm thấy tài khoản ngân hàng cần sửa.');
                $finalSecret = $secret !== '' ? $secret : (string)$existing['pay2s_secret'];
                $db->prepare('UPDATE bank_accounts SET label=?,bank_id=?,account_no=?,account_name=?,pay2s_secret=? WHERE id=?')
                   ->execute([$label, $bankId, $accountNo, $accountName, $finalSecret, $id]);
                if ($activate) {
                    $db->exec('UPDATE bank_accounts SET is_active=0');
                    $db->prepare('UPDATE bank_accounts SET is_active=1 WHERE id=?')->execute([$id]);
                }
                $targetId = $id;
            } else {
                $makeActive = $activate || !$hasAny ? 1 : 0;
                if ($makeActive) $db->exec('UPDATE bank_accounts SET is_active=0');
                $db->prepare('INSERT INTO bank_accounts(label,bank_id,account_no,account_name,pay2s_secret,is_active) VALUES(?,?,?,?,?,?)')
                   ->execute([$label, $bankId, $accountNo, $accountName, $secret, $makeActive]);
                $targetId = (int)$db->lastInsertId();
            }
            $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
                $action,
                json_encode(['id' => $targetId, 'bank_id' => $bankId, 'account_no' => $accountNo, 'secret_updated' => $secret !== ''], JSON_UNESCAPED_UNICODE),
                $ip,
            ]);
            $db->commit();
            return 'Đã lưu thông tin ngân hàng ' . $bankId . ' · ' . $accountNo . '.';
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    if ($action === 'delete_bank_account') {
        $id = filter_var($in['bank_account_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new InvalidArgumentException('Tài khoản ngân hàng không hợp lệ.');
        $db->beginTransaction();
        try {
            $cur = $db->prepare('SELECT id,bank_id,account_no,is_active FROM bank_accounts WHERE id=? FOR UPDATE');
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new InvalidArgumentException('Không tìm thấy tài khoản ngân hàng.');
            if (!empty($row['is_active'])) {
                throw new InvalidArgumentException('Không thể xóa ngân hàng đang hoạt động. Hãy chuyển sang ngân hàng khác trước.');
            }
            $db->prepare('DELETE FROM bank_accounts WHERE id=?')->execute([$id]);
            $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
                $action,
                json_encode(['id' => (int)$id, 'bank_id' => $row['bank_id'], 'account_no' => $row['account_no']], JSON_UNESCAPED_UNICODE),
                $ip,
            ]);
            $db->commit();
            return 'Đã xóa ngân hàng ' . $row['bank_id'] . ' · ' . $row['account_no'] . '.';
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    throw new InvalidArgumentException('Thao tác ngân hàng không hợp lệ.');
}
