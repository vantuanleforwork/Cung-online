<?php
require __DIR__ . '/common.php';
require_once __DIR__ . '/speech-schema.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function fail(int $code, string $msg) {
    // Luôn trả về 400 hoặc 200 để tránh các hosting LiteSpeed / Apache / cPanel chặn và thay thế bằng trang HTML lỗi
    http_response_code($code >= 400 && $code < 500 ? 400 : 500);
    exit(json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE));
}

function send_payment_code(string $code, string $statusToken, int $amount, ?PDO $db = null): void {
    $bank = active_bank_account($db);
    $qr = 'https://img.vietqr.io/image/' . rawurlencode($bank['bank_id']) . '-' . rawurlencode($bank['account_no']) . '-compact2.png'
        . '?amount=' . $amount . '&addInfo=' . $code . '&accountName=' . rawurlencode($bank['account_name']);
    respond(200, ['code'=>$code, 'qr'=>$qr, 'status_token'=>$statusToken, 'test_paid'=>false]);
}

function send_nowpayments_invoice(PDO $db, int $donationId, string $code, string $statusToken, int $amount, float $cryptoAmount, string $payCurrency): void {
    $data = nowpayments_request('invoice', [
        'price_amount' => $cryptoAmount,
        'price_currency' => 'usd',
        'pay_currency' => $payCurrency,
        'is_fixed_rate' => true,
        'order_id' => $code,
        'order_description' => 'Donate Cung-online #' . $code,
        'ipn_callback_url' => NOWPAYMENTS_WEBHOOK_URL,
        'success_url' => 'https://donate.vantuanle.com/',
        'cancel_url' => 'https://donate.vantuanle.com/',
    ]);
    $url = (string)($data['invoice_url'] ?? '');
    $paymentId = (string)($data['id'] ?? $data['payment_id'] ?? '');
    if ($url === '' || !preg_match('~^https://(account\.)?nowpayments\.io/~i', $url)) {
        throw new RuntimeException('NOWPayments không trả về link thanh toán hợp lệ.');
    }
    $networkMethod = strtolower($payCurrency) === 'usdtsol' ? 'nowpayments_sol' : 'nowpayments_bsc';
    $db->prepare('UPDATE donations SET payment_method=?,provider_payment_id=? WHERE id=?')
       ->execute([$networkMethod, $paymentId !== '' ? $paymentId : null, $donationId]);
    respond(200, ['code'=>$code, 'status_token'=>$statusToken, 'checkout_url'=>$url,
        'payment_method'=>'nowpayments', 'payment_network'=>$networkMethod === 'nowpayments_sol' ? 'sol' : 'bsc', 'test_paid'=>false]);
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'Chỉ hỗ trợ POST.');
    donor_session();
    if (!is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) || !hash_equals($_SESSION['donor_csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'])) {
        fail(403, 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang (F5).');
    }
    
    $in = input_json(8192);
    $paymentMethod = $in['payment_method'] ?? 'bank';
    if (!is_string($paymentMethod) || !in_array($paymentMethod, ['bank','token','nowpayments'], true)) fail(400, 'Phương thức thanh toán không hợp lệ.');
    if ($paymentMethod === 'nowpayments' && !nowpayments_enabled()) fail(503, 'Cổng USDT chưa được cấu hình.');
    $paymentNetwork = strtolower(trim((string)($in['payment_network'] ?? 'sol')));
    if ($paymentMethod === 'nowpayments' && !in_array($paymentNetwork, ['sol','bsc'], true)) fail(400, 'Mạng USDT không hợp lệ.');
    $payCurrency = $paymentNetwork === 'bsc' ? 'usdtbsc' : 'usdtsol';
    if (!is_string($in['message'] ?? '') || (!is_int($in['amount'] ?? null) && !is_string($in['amount'] ?? null))) {
        fail(400, 'Dữ liệu số tiền không hợp lệ.');
    }
    $cryptoAmount = null;
    if ($paymentMethod === 'nowpayments') {
        $rawCrypto = trim((string)$in['amount']);
        if (!preg_match('/^\d+(?:\.\d)?$/D', $rawCrypto)) fail(400, 'USDT chỉ nhận số tiền có tối đa 1 chữ số thập phân.');
        $cryptoAmount = round((float)$rawCrypto, 1);
        $minUsdt = (float)(defined('NOWPAYMENTS_MIN_USDT') ? NOWPAYMENTS_MIN_USDT : 7.5);
        if ($cryptoAmount < $minUsdt) fail(400, 'Donate USDT tối thiểu là ' . rtrim(rtrim(number_format($minUsdt, 1, '.', ''), '0'), '.') . ' USDT.');
        $rate = (float)(defined('NOWPAYMENTS_USDT_VND_RATE') ? NOWPAYMENTS_USDT_VND_RATE : 26000);
        if ($rate <= 0) fail(500, 'Chưa cấu hình tỷ giá USDT/VNĐ.');
        $amount = (int)round($cryptoAmount * $rate);
    } else {
        if (filter_var($in['amount'], FILTER_VALIDATE_INT) === false) fail(400, 'Dữ liệu số tiền không hợp lệ.');
        $amount = (int)$in['amount'];
    }
    if ($amount < 1000 || $amount > 50000000) {
        fail(400, 'Số tiền tối thiểu là ' . number_format(MIN_AMOUNT, 0, ',', '.') . 'đ');
    }
    if ($paymentMethod === 'nowpayments' && $cryptoAmount === null) fail(400, 'Dữ liệu USDT không hợp lệ.');

    $db = db();
    $context = donor_context();
    $ip = $context['ip'];
    $deviceHash = $context['device_hash'];

    $user = null;
    if (!empty($_SESSION['donor_id'])) {
        ensure_donor_privilege_schema($db);
        $userStmt = $db->prepare('SELECT id,email,email_hash,display_name,google_avatar_url,custom_avatar_path,is_test_account,level_override FROM donor_users WHERE id=?');
        $userStmt->execute([$_SESSION['donor_id']]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) fail(401, 'Phiên đăng nhập hết hạn. Hãy đăng nhập lại Google.');
    }
    if ($paymentMethod === 'nowpayments' && !$user) {
        fail(401, 'Đăng nhập để donate bằng USDT.');
    }
    if ($paymentMethod === 'token' && !$user) {
        fail(401, 'Đăng nhập để donate bằng Tokens.');
    }
    if ($paymentMethod === 'token' && !$isTestAccount && !token_schema_ready($db)) {
        fail(503, 'Tính năng donate bằng Tokens đang chờ hoàn tất nâng cấp database.');
    }
    $emailHash = $user ? donor_hash(mb_strtolower(trim($user['email']))) : '';
    if (($user && !hash_equals($emailHash, $user['email_hash'])) || donor_blocked($db, $emailHash, $ip, $deviceHash)) {
        fail(403, 'Tài khoản hoặc địa chỉ mạng này đang bị tạm khóa tạo lượt donate.');
    }

    ensure_speech_schema($db);
    $donateSettings = donation_settings($db);
    $kind = $in['kind'] ?? 'message';
    if (!is_string($kind) || !in_array($kind, ['message','music','roulette','pk'], true)) fail(400, 'Loại donate không hợp lệ.');
    $minimum = (int)$donateSettings[$kind === 'music' ? 'music_min' : 'message_min'];
    $spin = null;
    $pkOptionId = null;
    $voiceToken = '';
    $voiceNotePath = null;
    $voiceNoteSeconds = null;
    $isTestAccount = !empty($user['is_test_account']);
    $messageMode = ($kind === 'message' && ($in['message_mode'] ?? 'text') === 'voice') ? 'voice' : 'text';
    if ($messageMode === 'voice') {
        if (empty($donateSettings['voice_enabled']) && !$isTestAccount) fail(400, 'Donate ghi âm đang tạm đóng.');
        $minimum = (int)($donateSettings['voice_min'] ?? 50000);
        $voiceToken = trim((string)($in['voice_token'] ?? ''));
        $pendingVoice = ($voiceToken !== '' && isset($_SESSION['pending_voice_notes'][$voiceToken]) && is_array($_SESSION['pending_voice_notes'][$voiceToken]))
            ? $_SESSION['pending_voice_notes'][$voiceToken] : null;
        if (!$pendingVoice || empty($pendingVoice['path']) || !is_string($pendingVoice['path'])
            || !preg_match('~^uploads/voice-notes/vn-[a-f0-9]{32}\.(?:webm|ogg|m4a|mp3|wav)$~D', $pendingVoice['path'])
            || !is_file(__DIR__ . '/' . $pendingVoice['path'])) {
            fail(400, 'Hãy ghi âm lời nhắn trước khi tạo lượt donate.');
        }
        $voiceNotePath = $pendingVoice['path'];
        $voiceNoteSeconds = max(1, min((int)($donateSettings['voice_max_seconds'] ?? 15), (int)($pendingVoice['seconds'] ?? 1)));
    }
    if ($kind === 'roulette') {
        $wheelId = filter_var($in['wheel_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$wheelId) fail(400, 'Hãy chọn một vòng quay.');
        ensure_roulette_schema($db);
        $wheelQuery = $db->prepare('SELECT * FROM roulette_wheels WHERE id=?' . ($isTestAccount ? '' : ' AND active=1'));
        $wheelQuery->execute([$wheelId]);
        $wheel = $wheelQuery->fetch(PDO::FETCH_ASSOC);
        if (!$wheel) fail(400, 'Vòng quay này đã đóng. Hãy tải lại trang.');
        $minimum = (int)$wheel['minimum'];
        $spin = roulette_snapshot($wheel);
        $spin['wheel_id'] = (int)$wheelId;
    }
    if ($kind === 'pk') {
        if (empty($donateSettings['pk_enabled']) && !$isTestAccount) fail(400, 'Donate PK đang tạm đóng.');
        $pkOptionId = filter_var($in['pk_option_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$pkOptionId) fail(400, 'Hãy chọn một option PK.');
        ensure_pk_schema($db);
        $optionQuery = $db->prepare('SELECT id FROM pk_options WHERE id=? AND active=1');
        $optionQuery->execute([$pkOptionId]);
        if (!$optionQuery->fetchColumn()) fail(400, 'Option PK này đã đóng. Hãy tải lại trang.');
        $minimum = (int)$donateSettings['pk_min'];
    }
    if ($amount < $minimum) fail(400, 'Số tiền tối thiểu là ' . number_format($minimum,0,',','.') . 'đ.');
    $youtubeId = null;
    if ($kind === 'music') {
        if (!$donateSettings['music_enabled'] && !$isTestAccount) fail(400, 'Donate phát nhạc đang tạm đóng.');
        if (!is_string($in['music_url'] ?? null)) fail(400, 'Chỉ nhận link YouTube.');
        try { $youtubeId = youtube_video_id($in['music_url']); }
        catch (InvalidArgumentException $error) { fail(400, $error->getMessage()); }
    }


    $name = $user ? (clean($user['display_name'], 40) ?: 'Người gửi donate') : 'Giấu tên';
    $avatar = $user ? ($user['custom_avatar_path'] ?: $user['google_avatar_url']) : null;
    $msg  = $voiceNotePath !== null ? '' : clean($in['message'] ?? '', donation_message_limit($amount));

    $selectedVoiceId = null;
    $voiceName = null;
    $requestedVoice = trim((string)($in['voice_id'] ?? ''));
    if ($kind === 'message' && $voiceNotePath === null && $requestedVoice !== '' && donation_tier($amount) >= 2) {
        try {
            $currentTier = donation_tier($amount);
            $s = $db->prepare('SELECT name, voice_id FROM custom_voice_options WHERE voice_id=? AND tier_min <= ? LIMIT 1');
            $s->execute([$requestedVoice, $currentTier]);
            $vRow = $s->fetch(PDO::FETCH_ASSOC);
            if ($vRow) {
                $selectedVoiceId = $vRow['voice_id'];
                $voiceName = $vRow['name'];
            }
        } catch (Throwable $e) {}
    }

    $selectedEffect = null;
    $effectName = null;
    $requestedEffect = trim((string)($in['effect_key'] ?? ''));
    if ($kind === 'message' && $requestedEffect !== '' && donation_tier($amount) >= 2) {
        try {
            $currentTier = donation_tier($amount);
            $activeFx = active_tier_effects($db, $donateSettings);
            $allowedFx = $currentTier === 3 ? $activeFx['tier3_effects'] : $activeFx['tier2_effects'];
            if (in_array($requestedEffect, $allowedFx, true) && isset($activeFx['catalog'][$requestedEffect])) {
                $selectedEffect = $requestedEffect;
                $effectName = (string)$activeFx['catalog'][$requestedEffect]['name'];
            }
        } catch (Throwable $e) {}
    }

    $donationCols = [];
    try {
        $donationCols = array_column($db->query('SHOW COLUMNS FROM donations')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    } catch (Throwable $e) {}
    $hasVoiceCols = in_array('selected_voice_id', $donationCols, true) && in_array('voice_name', $donationCols, true);
    $hasEffectCols = in_array('selected_effect', $donationCols, true) && in_array('effect_name', $donationCols, true);
    $hasVoiceNoteCols = in_array('voice_note_path', $donationCols, true) && in_array('voice_note_seconds', $donationCols, true);
    $hasPaymentCol = in_array('payment_method', $donationCols, true);
    $hasPkCol = in_array('pk_option_id', $donationCols, true);
    if ($voiceNotePath !== null && !$hasVoiceNoteCols) fail(503, 'Tính năng ghi âm chưa hoàn tất nâng cấp database.');

    $tokenNewBalance = null;
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $statusToken = $isTestAccount ? null : bin2hex(random_bytes(32));
    if (!$user) {
        $ipHash = donor_hash($ip);
        require_schema($db, ['anonymous_qr_limits'=>['ip_hash','first_id','second_id','cooldown_until']]);
        $db->prepare('INSERT IGNORE INTO anonymous_qr_limits(ip_hash) VALUES(?)')->execute([$ipHash]);
    }
    for ($t = 0; $t < 5; $t++) {
        $code = null;
        if (!$isTestAccount) {
            $code = PREFIX;
            for ($i = 0; $i < 6; $i++) $code .= $chars[random_int(0, 31)];
        }
        try {
            $db->beginTransaction();
            if (!$user) {
                $lock = $db->prepare('SELECT first_id,cooldown_until FROM anonymous_qr_limits WHERE ip_hash=? FOR UPDATE');
                $lock->execute([$ipHash]);
                $limit = $lock->fetch(PDO::FETCH_ASSOC);
                $anonymousFirstId = $limit['first_id'] ? (int)$limit['first_id'] : null;
                $pendingCount = 0;
                if ($anonymousFirstId) {
                    $cntStmt = $db->prepare("SELECT COUNT(*), MIN(id) FROM donations WHERE user_id IS NULL AND ip=? AND status='pending' AND id>=?");
                    $cntStmt->execute([$ip, $anonymousFirstId]);
                    [$pendingCount, $minPendingId] = $cntStmt->fetch(PDO::FETCH_NUM);
                    $pendingCount = (int)$pendingCount;
                    $anonymousFirstId = $pendingCount > 0 ? (int)$minPendingId : null;
                }
                if ($pendingCount >= 4 && $limit['cooldown_until']) {
                    $wait = $db->prepare('SELECT GREATEST(0,TIMESTAMPDIFF(SECOND,NOW(),?))');
                    $wait->execute([$limit['cooldown_until']]);
                    $retryAfter = (int)$wait->fetchColumn();
                    if ($retryAfter > 0) {
                        $db->rollBack();
                        header('Retry-After: '.$retryAfter);
                        fail(429, 'IP này đã tạo 4 mã QR giấu tên chưa donate. Vui lòng chờ '.ceil($retryAfter/60).' phút hoặc đăng nhập Google.');
                    }
                    // Cooldown expired: start a fresh 4-QR window.
                    $anonymousFirstId = null;
                    $pendingCount = 0;
                }
            }
            if (!$isTestAccount && $user) {
                // Serialize requests for the same verified account, including requests from different sessions.
                $lock = $db->prepare(token_schema_ready($db) ? 'SELECT id, token_balance FROM donor_users WHERE id=? FOR UPDATE' : 'SELECT id FROM donor_users WHERE id=? FOR UPDATE');
                $lock->execute([$user['id']]);
                $lockedUser = $lock->fetch(PDO::FETCH_ASSOC);
                if ($paymentMethod === 'token') {
                    $availableTokens = (int)($lockedUser['token_balance'] ?? 0);
                    if ($availableTokens < $amount) {
                        $db->rollBack();
                        fail(400, 'Số dư Tokens không đủ (hiện có ' . number_format($availableTokens, 0, ',', '.') . ' Tokens). Vui lòng nạp thêm Tokens.');
                    }
                }
                $voiceColumn = $hasVoiceCols ? 'selected_voice_id' : 'NULL AS selected_voice_id';
                $effectColumn = $hasEffectCols ? 'selected_effect' : 'NULL AS selected_effect';
                $paymentColumn = $hasPaymentCol ? 'payment_method' : "'bank' AS payment_method";
                $pkColumn = $hasPkCol ? 'pk_option_id' : 'NULL AS pk_option_id';
                $pending = $db->prepare("SELECT id,code,status_token,expected_amount,required_amount,message,donation_kind,youtube_id,$voiceColumn,$effectColumn,$paymentColumn,$pkColumn
                    FROM donations WHERE user_id=? AND status='pending' AND created_at > NOW() - INTERVAL 10 MINUTE
                    ORDER BY id DESC FOR UPDATE");
                $pending->execute([$user['id']]);
                $orders = $pending->fetchAll(PDO::FETCH_ASSOC);
                if ($paymentMethod === 'bank' && $voiceNotePath === null) {
                    foreach ($orders as $order) {
                        if (!$order['code'] || !$order['status_token'] || ($order['payment_method'] ?? 'bank') !== 'bank'
                            || (int)$order['expected_amount'] !== $amount
                            || (int)$order['required_amount'] !== $minimum || $order['message'] !== $msg
                            || $order['donation_kind'] !== $kind || $order['youtube_id'] !== $youtubeId
                            || (int)($order['pk_option_id'] ?? 0) !== (int)($pkOptionId ?? 0)
                            || $order['selected_voice_id'] !== $selectedVoiceId
                            || ($order['selected_effect'] ?? null) !== $selectedEffect) continue;
                        if ($spin !== null && (roulette_spin($db, (int)$order['id'])['wheel_id'] ?? null) !== $spin['wheel_id']) continue;
                        $db->commit();
                        send_payment_code($order['code'], $order['status_token'], $amount, $db);
                    }
                }
                $lastPaidStmt = $db->prepare("SELECT COALESCE(MAX(id), 0) AS last_paid_id,
                    SUM(CASE WHEN created_at > NOW() - INTERVAL 15 MINUTE THEN 1 ELSE 0 END) AS recent_paid
                    FROM donations WHERE user_id=? AND status='paid' AND is_test=0");
                $lastPaidStmt->execute([$user['id']]);
                $paidStats = $lastPaidStmt->fetch(PDO::FETCH_ASSOC);
                $lastPaidId = (int)($paidStats['last_paid_id'] ?? 0);
                $recentPaidCount = (int)($paidStats['recent_paid'] ?? 0);
                $unpaidSinceLastPaid = 0;
                foreach ($orders as $order) {
                    if ((int)$order['id'] > $lastPaidId) $unpaidSinceLastPaid++;
                }
                $maxPending = $recentPaidCount > 0 ? 10 : 3;
                $network = $db->prepare("SELECT COUNT(*) FROM donations WHERE ip=? AND status='pending' AND created_at > NOW() - INTERVAL 5 MINUTE");
                $network->execute([$ip]);
                if ($unpaidSinceLastPaid >= $maxPending || $network->fetchColumn() >= 30) {
                    $db->rollBack();
                    fail(429, 'Bạn đã tạo nhiều mã đang chờ. Hãy dùng mã hiện có hoặc thử lại sau vài phút.');
                }
            }
            if ($hasVoiceCols) {
                $db->prepare('INSERT INTO donations(code,name,message,expected_amount,ip,status_token,user_id,device_hash,donor_avatar,selected_voice_id,voice_name) VALUES(?,?,?,?,?,?,?,?,?,?,?)')
                   ->execute([$code, $name, $msg, $amount, $ip, $statusToken, $user['id'] ?? null, $deviceHash, $avatar, $selectedVoiceId, $voiceName]);
            } else {
                $db->prepare('INSERT INTO donations(code,name,message,expected_amount,ip,status_token,user_id,device_hash,donor_avatar) VALUES(?,?,?,?,?,?,?,?,?)')
                   ->execute([$code, $name, $msg, $amount, $ip, $statusToken, $user['id'] ?? null, $deviceHash, $avatar]);
            }
            $donationId = (int)$db->lastInsertId();
            if (!$user) {
                $newFirstId = $anonymousFirstId ?: $donationId;
                $newCount = $pendingCount + 1;
                if ($newCount >= 4) {
                    $db->prepare('UPDATE anonymous_qr_limits SET first_id=?,second_id=?,cooldown_until=DATE_ADD(NOW(),INTERVAL 5 MINUTE) WHERE ip_hash=?')
                       ->execute([$newFirstId,$donationId,$ipHash]);
                } else {
                    $db->prepare('UPDATE anonymous_qr_limits SET first_id=?,second_id=NULL,cooldown_until=NULL WHERE ip_hash=?')
                       ->execute([$newFirstId,$ipHash]);
                }
            }
            $db->prepare('UPDATE donations SET donation_kind=?,youtube_id=?,music_min_amount=?,required_amount=?,payment_method=?,pk_option_id=? WHERE id=?')->execute([$kind,$youtubeId,$kind === 'music' ? $minimum : null,$minimum,$paymentMethod,$pkOptionId,$donationId]);
            if ($selectedEffect !== null && $hasEffectCols) {
                $db->prepare('UPDATE donations SET selected_effect=?,effect_name=? WHERE id=?')->execute([$selectedEffect,$effectName,$donationId]);
            }
            if ($voiceNotePath !== null && $hasVoiceNoteCols) {
                $db->prepare('UPDATE donations SET voice_note_path=?,voice_note_seconds=? WHERE id=?')->execute([$voiceNotePath,$voiceNoteSeconds,$donationId]);
            }
            if ($spin !== null) {
                $db->prepare('INSERT INTO roulette_spins(donation_id,snapshot) VALUES(?,?)')
                   ->execute([$donationId,json_encode($spin, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
            if ($paymentMethod === 'token' && !$isTestAccount) {
                $tokenTx = 'TOKEN_' . $donationId . '_' . strtoupper(bin2hex(random_bytes(4)));
                $db->prepare("UPDATE donations SET paid_amount=?,status='paid',tx_id=?,queue_state=? WHERE id=?")
                   ->execute([$amount, $tokenTx, review_state(), $donationId]);
                $tokenNewBalance = debit_tokens_for_donation($db, (int)$user['id'], $donationId, $amount);
                $donationRow = [
                    'id' => $donationId,
                    'donation_kind' => $kind,
                    'youtube_id' => $youtubeId,
                    'pk_option_id' => $pkOptionId,
                    'required_amount' => $minimum,
                ];
                enqueue_paid_music($db, $donationRow, $amount);
                if (function_exists('pk_assign_paid')) pk_assign_paid($db, $donationRow, $amount);
                record_kpi_payment($db, $amount);
            }
            if ($isTestAccount) {
                $testTx = 'TEST_ACCOUNT_' . $donationId . '_' . strtoupper(bin2hex(random_bytes(4)));
                $db->prepare("UPDATE donations SET paid_amount=expected_amount,status='paid',tx_id=?,is_test=1,queue_state='queued' WHERE id=?")
                   ->execute([$testTx,$donationId]);
                if ($kind === 'music' && $youtubeId) {
                    $db->prepare('INSERT IGNORE INTO music_requests(donation_id,video_id) VALUES(?,?)')->execute([$donationId,$youtubeId]);
                }
                if ($kind === 'pk') {
                    pk_assign_paid($db, ['id'=>$donationId,'donation_kind'=>'pk','pk_option_id'=>$pkOptionId,'required_amount'=>$minimum], $amount);
                }
            }
            $db->commit();
            if ($voiceToken !== '') unset($_SESSION['pending_voice_notes'][$voiceToken]);
            break;
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($t === 4 || !in_array((int)($e->errorInfo[1] ?? 0), [1062,1205,1213], true)) throw $e;
        }
    }

    if ($isTestAccount) respond(200, ['test_paid' => true]);

    if ($paymentMethod === 'token') {
        respond(200, [
            'token_paid' => true,
            'code' => $code,
            'status_token' => $statusToken,
            'paid_amount' => $amount,
            'token_balance' => $tokenNewBalance,
            'payment_method' => 'token',
        ]);
    }

    if ($paymentMethod === 'nowpayments') {
        try {
            send_nowpayments_invoice($db, $donationId, $code, $statusToken, $amount, (float)$cryptoAmount, $payCurrency);
        } catch (Throwable $invoiceError) {
            try { $db->prepare("DELETE FROM donations WHERE id=? AND status='pending'")->execute([$donationId]); } catch (Throwable $ignore) {}
            throw $invoiceError;
        }
    }
    send_payment_code($code, $statusToken, $amount, $db);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Create donation error: ' . $e->getMessage());
    fail(500, 'Không thể tạo mã ủng hộ lúc này. Vui lòng tải lại trang và thử lại.');
}
