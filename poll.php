<?php
require __DIR__ . '/speech.php';
require_once __DIR__ . '/speech-schema.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!has_valid_overlay_key($_GET['k'] ?? null)) { http_response_code(403); exit('[]'); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('[]'); }
$rawInput = file_get_contents('php://input', false, null, 0, 1024);
$parsedInput = (is_string($rawInput) && trim($rawInput) !== '') ? json_decode($rawInput, true) : [];
$clientId = normalize_overlay_client_id(is_array($parsedInput) ? ($parsedInput['client_id'] ?? null) : null);
$db = db();
try {
    try { ensure_speech_schema($db); } catch (Throwable $ignore) {}
    $broadcastReady = ensure_overlay_broadcast_schema($db);
    $db->beginTransaction();
    $settings = $db->query('SELECT * FROM app_settings WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
    if (!$settings) throw new RuntimeException('Missing queue settings');
    if ($broadcastReady) {
        overlay_touch_client($db, $clientId);
        $db->exec('DELETE FROM overlay_clients WHERE last_seen_at < NOW() - INTERVAL 5 MINUTE');
    }
    if ($settings['paused']) { $db->commit(); exit('[]'); }

    $seconds = max(30, (int)OVERLAY_LEASE_SECONDS);
    $cols = array_column($db->query('SHOW COLUMNS FROM donations')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    $hasVoiceCols = in_array('selected_voice_id', $cols, true) && in_array('voice_name', $cols, true);
    $hasEffectCol = in_array('selected_effect', $cols, true);
    $hasVoiceNoteCols = in_array('voice_note_path', $cols, true) && in_array('voice_note_seconds', $cols, true);
    $voiceSelect = $hasVoiceCols ? "d.selected_voice_id,d.voice_name," : "NULL AS selected_voice_id,NULL AS voice_name,";
    $effectSelect = $hasEffectCol ? "d.selected_effect," : "NULL AS selected_effect,";
    $voiceNoteSelect = $hasVoiceNoteCols ? "d.voice_note_path,d.voice_note_seconds," : "NULL AS voice_note_path,NULL AS voice_note_seconds,";
    $rowSelectSql = "SELECT d.id,d.name,d.message,d.paid_amount,d.donation_kind,d.youtube_id,d.user_id,d.pk_option_id,d.pk_battle_id,d.claim_token,{$voiceSelect}{$effectSelect}{$voiceNoteSelect}
        (d.paid_amount >= d.required_amount) AS spin_eligible,
        (SELECT q.id FROM music_requests q WHERE q.donation_id=d.id LIMIT 1) AS music_request_id,
        (SELECT q.title FROM music_requests q WHERE q.donation_id=d.id LIMIT 1) AS music_title,
        COALESCE(NULLIF(u.custom_avatar_path,''),NULLIF(u.google_avatar_url,''),NULLIF(d.donor_avatar,'')) AS donor_avatar
        FROM donations d LEFT JOIN donor_users u ON u.id=d.user_id";

    $row = null;
    $token = '';

    if ($broadcastReady) {
        // Finalize any claimed item that at least one screen already ACKed and no active screen still needs.
        $claimedRows = $db->query("SELECT id, claim_token FROM donations
            WHERE status='paid' AND shown=0 AND queue_state='queued' AND claim_token IS NOT NULL
            FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($claimedRows as $claimed) {
            $cId = (int)$claimed['id'];
            $cToken = (string)$claimed['claim_token'];
            $ackStmt = $db->prepare('SELECT COUNT(*) FROM overlay_claims WHERE donation_id=? AND claim_token=? AND acked_at IS NOT NULL');
            $ackStmt->execute([$cId, $cToken]);
            if ((int)$ackStmt->fetchColumn() > 0 && !overlay_has_pending_clients($db, $cId, $cToken)) {
                $db->prepare('UPDATE donations SET shown=1 WHERE id=? AND claim_token=?')->execute([$cId, $cToken]);
                $db->prepare('DELETE FROM overlay_claims WHERE donation_id=?')->execute([$cId]);
            }
        }

        // If a donation is currently playing on another screen (e.g. OBS PC vs PRISM Phone),
        // deliver the same donation and claim_token to any screen that has not received it yet.
        $activeClaim = $db->query("SELECT id, claim_token FROM donations
            WHERE status='paid' AND shown=0 AND queue_state='queued'
              AND claim_token IS NOT NULL AND claimed_until > NOW()
            ORDER BY id ASC LIMIT 1 FOR UPDATE")->fetch(PDO::FETCH_ASSOC);
        if ($activeClaim) {
            $activeId = (int)$activeClaim['id'];
            $activeToken = (string)$activeClaim['claim_token'];
            $seenStmt = $db->prepare('SELECT 1 FROM overlay_claims WHERE donation_id=? AND claim_token=? AND client_id=?');
            $seenStmt->execute([$activeId, $activeToken, $clientId]);
            if ($seenStmt->fetchColumn()) {
                $db->commit();
                exit('[]');
            }
            $rowStmt = $db->prepare("$rowSelectSql WHERE d.id=? FOR UPDATE");
            $rowStmt->execute([$activeId]);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$row) { $db->commit(); exit('[]'); }
            $token = $activeToken;
            $db->prepare("UPDATE donations SET claimed_until=GREATEST(claimed_until, DATE_ADD(NOW(), INTERVAL $seconds SECOND)) WHERE id=?")
               ->execute([$activeId]);
            $db->prepare('INSERT INTO overlay_claims(donation_id, claim_token, client_id, delivered_at, renewed_at, acked_at)
                VALUES(?, ?, ?, NOW(), NOW(), NULL)')
               ->execute([$activeId, $token, $clientId]);
            $db->commit();
        } else {
            $row = $db->query("$rowSelectSql
                WHERE d.status='paid' AND d.shown=0 AND d.queue_state='queued'
                ORDER BY d.id ASC LIMIT 1 FOR UPDATE")->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$row) { $db->commit(); exit('[]'); }
            $token = bin2hex(random_bytes(32));
            $db->prepare("UPDATE donations SET claim_token=?, claimed_until=DATE_ADD(NOW(), INTERVAL $seconds SECOND) WHERE id=?")
               ->execute([$token, $row['id']]);
            $db->prepare('DELETE FROM overlay_claims WHERE donation_id=?')->execute([$row['id']]);
            $db->prepare('INSERT INTO overlay_claims(donation_id, claim_token, client_id, delivered_at, renewed_at, acked_at)
                VALUES(?, ?, ?, NOW(), NOW(), NULL)')
               ->execute([$row['id'], $token, $clientId]);
            $db->commit();
        }
    } else {
        // Legacy fallback if broadcast tables could not be created yet.
        $active = $db->query("SELECT id FROM donations WHERE status='paid' AND shown=0 AND queue_state='queued'
            AND claimed_until>NOW() LIMIT 1 FOR UPDATE")->fetchColumn();
        if ($active !== false) { $db->commit(); exit('[]'); }
        $row = $db->query("$rowSelectSql
            WHERE d.status='paid' AND d.shown=0 AND d.queue_state='queued'
            ORDER BY d.id ASC LIMIT 1 FOR UPDATE")->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) { $db->commit(); exit('[]'); }
        $token = bin2hex(random_bytes(32));
        $db->prepare("UPDATE donations SET claim_token=?, claimed_until=DATE_ADD(NOW(), INTERVAL $seconds SECOND) WHERE id=?")
           ->execute([$token, $row['id']]);
        $db->commit();
    }

    if (empty($row['user_id']) && trim((string)$row['name']) === 'Ẩn danh') $row['name'] = 'Giấu tên';
    $row['donor_level'] = 0;
    if ($row['user_id']) {
        try {
            $userId = (int)$row['user_id'];
            $row['donor_level'] = donor_level($db, $userId);
            if ($row['donor_level'] > 0) {
                $skins = donor_skin_profile($db, $userId, $row['donor_level']);
                $row['donor_skin'] = $skins['catalog'][$skins['selected']] ?? null;
            }
        } catch (Throwable $error) {
            error_log('Overlay donor skin: ' . $error->getMessage());
        }
    }
    unset($row['user_id']);
    $row['claim_token'] = $token;
    $row['tier'] = donation_tier((int)$row['paid_amount']);
    $row['effect'] = resolve_tier_effect($db, (int)$row['tier'], null, null, isset($row['selected_effect']) ? (string)$row['selected_effect'] : null, $token);
    unset($row['selected_effect']);
    $row['lease_seconds'] = $seconds;
    $row['donate_sound_url'] = donate_sound_url();
    $row['donate_sound_volume'] = donate_sound_volume($db);
    if ($row['donation_kind'] === 'roulette' && $row['spin_eligible']) {
        $row['roulette'] = roulette_spin($db, (int)$row['id']);
        unset($row['roulette']['wheel_id']);
    }
    unset($row['spin_eligible']);
    $row['speech'] = speech_options_for_donation($settings, $row);
    $row['speech_text'] = speech_text($row, $settings);
    if (!empty($row['voice_note_path'])) {
        $row['voice_note_url'] = 'voice-note.php?id=' . (int)$row['id'] . '&k=' . rawurlencode(OVERLAY_KEY);
        $row['voice_note_seconds'] = (int)($row['voice_note_seconds'] ?? 0);
    }
    unset($row['voice_note_path']);
    if ($row['donation_kind'] === 'music') $row['message'] = music_donation_message((string)$row['message']);
    if ($row['donation_kind'] === 'pk') $row['pk'] = pk_current($db);
    // Return the claim immediately. External TTS/title requests can outlive the
    // OBS request timeout, leaving an unseen claim blocking the whole queue.
    // The overlay prepares speech via tts.php while it displays the donation.
    echo json_encode([$row], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('Overlay claim: ' . $e->getMessage());
    http_response_code(500); echo '[]';
}
