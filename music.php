<?php
// Shared helpers loaded by common.php.

function ensure_music_schema(PDO $db): void {
    require_schema($db, ['donations'=>['donation_kind','youtube_id','music_min_amount','required_amount'], 'donation_settings'=>['id','message_min','tier2_min','tier3_min','music_min','music_seconds','music_order','music_volume','music_opacity','music_x','music_y','music_width','music_height','music_enabled','music_require_approval','music_idle_enabled','music_idle_message'], 'music_requests'=>['id','donation_id','video_id','state','position_seconds','title','title_retry_at','approved'], 'music_state'=>['id','current_id','paused','owner','lease_until']]);
}


function donation_settings(?PDO $db = null): array {
    try {
        $settings = ($db ?? db())->query('SELECT * FROM donation_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if (!$settings) throw new RuntimeException('Missing donation settings.');
        return $settings + ['music_require_approval'=>1, 'music_idle_enabled'=>0, 'music_idle_message'=>'Bạn muốn nghe bài gì? Donate phát nhạc để order ngay!', 'pk_x'=>510, 'pk_y'=>70, 'pk_width'=>900, 'pk_height'=>340, 'pk_compact_x'=>700, 'pk_compact_y'=>28, 'pk_compact_width'=>520, 'voice_enabled'=>1, 'voice_min'=>50000, 'voice_max_seconds'=>15];
    } catch (PDOException $error) {
        // Keep legacy bank notifications working while the administrator installs the migration.
        if ((int)($error->errorInfo[1] ?? 0) !== 1146) throw $error;
        return ['message_min'=>MIN_AMOUNT,'tier2_min'=>50000,'tier3_min'=>200000,
            'music_min'=>50000,'music_seconds'=>180,'music_order'=>'time','music_volume'=>50,'music_require_approval'=>1,
            'music_opacity'=>90,'music_x'=>48,'music_y'=>740,'music_width'=>360,'music_height'=>160,'music_enabled'=>1,'music_idle_enabled'=>0,'music_idle_message'=>'Bạn muốn nghe bài gì? Donate phát nhạc để order ngay!','pk_x'=>510,'pk_y'=>70,'pk_width'=>900,'pk_height'=>340,'pk_compact_x'=>700,'pk_compact_y'=>28,'pk_compact_width'=>520,'voice_enabled'=>1,'voice_min'=>50000,'voice_max_seconds'=>15];
    }
}

function youtube_video_id(string $link): string {
    $parts = parse_url(trim($link));
    if (!$parts || ($parts['scheme'] ?? '') !== 'https' || !in_array($parts['host'] ?? '', ['www.youtube.com', 'youtu.be'], true)
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
        throw new InvalidArgumentException('Chỉ nhận link YouTube bắt đầu bằng https://www.youtube.com/ hoặc https://youtu.be/.');
    }
    $path = $parts['path'] ?? '';
    if ($parts['host'] === 'youtu.be') $id = substr($path, 1);
    elseif ($path === '/watch') { parse_str($parts['query'] ?? '', $query); $id = $query['v'] ?? ''; }
    elseif (preg_match('~^/(?:shorts|live|embed)/([A-Za-z0-9_-]{11})/?$~D', $path, $match)) $id = $match[1];
    else $id = '';
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) throw new InvalidArgumentException('Link YouTube phải trỏ đến một video cụ thể.');
    return $id;
}

function donation_tier(int $amount): int {
    static $thresholds;
    if ($thresholds === null) {
        try { $thresholds = donation_settings(); }
        catch (Throwable $error) { $thresholds = ['tier2_min'=>50000, 'tier3_min'=>200000]; }
    }
    return $amount >= (int)$thresholds['tier3_min'] ? 3 : ($amount >= (int)$thresholds['tier2_min'] ? 2 : 1);
}
function donation_message_limit(int $amount): int { return 225; }

function cleanup_expired_voice_notes(PDO $db, bool $force = false): void {
    $dir = __DIR__ . '/uploads/voice-notes';
    if (!is_dir($dir)) return;
    $marker = $dir . '/.last-cleanup';
    $now = time();
    if (!$force && is_file($marker) && ($now - (int)@filemtime($marker)) < 600) return;
    @touch($marker, $now);
    try {
        $cols = array_column($db->query('SHOW COLUMNS FROM donations')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        if (in_array('voice_note_path', $cols, true)) {
            $expired = $db->query("SELECT id, voice_note_path FROM donations
                WHERE voice_note_path IS NOT NULL AND voice_note_path <> ''
                  AND created_at < NOW() - INTERVAL 8 HOUR LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
            if ($expired) {
                $clear = $db->prepare('UPDATE donations SET voice_note_path=NULL WHERE id=?');
                foreach ($expired as $row) {
                    $rel = (string)$row['voice_note_path'];
                    if (preg_match('~^uploads/voice-notes/vn-[a-f0-9]{32}\.(?:webm|ogg|m4a|mp3|wav)$~D', $rel)) {
                        @unlink(__DIR__ . '/' . $rel);
                    }
                    $clear->execute([(int)$row['id']]);
                }
            }
        }
        $cutoff = $now - 28800; // 8 hours
        foreach (@glob($dir . '/vn-*.*') ?: [] as $fullPath) {
            if (!is_file($fullPath) || @filemtime($fullPath) >= $cutoff) continue;
            $base = basename($fullPath);
            if (preg_match('/^vn-[a-f0-9]{32}\.(?:webm|ogg|m4a|mp3|wav)$/D', $base)) {
                @unlink($fullPath);
            }
        }
    } catch (Throwable $e) {
        error_log('Voice note 8h cleanup: ' . $e->getMessage());
    }
}

function enqueue_paid_music(PDO $db, array $donation, int $paid): void {
    if (($donation['donation_kind'] ?? '') !== 'music' || !empty($donation['is_test']) || !$donation['youtube_id'] || $paid < (int)$donation['music_min_amount']) return;
    $db->prepare('INSERT IGNORE INTO music_requests(donation_id,video_id) VALUES(?,?)')->execute([$donation['id'], $donation['youtube_id']]);
}

// Manual requests have no donation row. Paid requests must still pass moderation.
function music_visible_sql(): string {
    return "(q.donation_id IS NULL OR (d.status='paid' AND d.queue_state='queued'))";
}
function music_playable_sql(array $settings): string {
    return (!empty($settings['music_require_approval']) ? 'q.approved=1 AND ' : '') . music_visible_sql();
}
function music_song_columns(array $settings): string {
    return "q.*,COALESCE(d.name,'Quản trị viên') AS name,COALESCE(d.message,'') AS message,
        COALESCE(d.paid_amount,0) AS paid_amount,CASE WHEN " . music_playable_sql($settings) . " THEN 'queued' ELSE 'skipped' END AS queue_state";
}
function music_order_sql(array $settings): string {
    return $settings['music_order'] === 'amount' ? 'COALESCE(d.paid_amount,0) DESC, q.id ASC' : 'q.id ASC';
}
function music_queue(PDO $db, array $settings): array {
    return $db->query("SELECT q.id,q.donation_id,q.video_id,q.title,q.state,q.approved,
        COALESCE(d.name,'Quản trị viên') AS name,COALESCE(d.message,'') AS message,COALESCE(d.paid_amount,0) AS paid_amount
        FROM music_requests q LEFT JOIN donations d ON d.id=q.donation_id
        WHERE q.state IN ('waiting','playing') AND " . music_visible_sql() . "
        ORDER BY (q.state='playing') DESC," . music_order_sql($settings) . ' LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
}
function youtube_song_title(string $videoId): string {
    if (!function_exists('curl_init')) return '';
    $url = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode('https://www.youtube.com/watch?v=' . $videoId);
    $http = curl_init($url);
    $body = '';
    curl_setopt_array($http, [CURLOPT_CONNECTTIMEOUT=>2, CURLOPT_TIMEOUT=>4, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_WRITEFUNCTION=>static function ($handle, $chunk) use (&$body) {
            if (strlen($body) + strlen($chunk) > 65536) return 0;
            $body .= $chunk;
            return strlen($chunk);
        }]);
    $ok = curl_exec($http);
    $status = curl_getinfo($http, CURLINFO_HTTP_CODE);
    curl_close($http);
    $data = $ok && $status === 200 ? json_decode($body, true) : null;
    return is_string($data['title'] ?? null) ? clean($data['title'], 200) : '';
}
function music_untitled_id(PDO $db): int {
    return (int)$db->query("SELECT q.id FROM music_requests q LEFT JOIN donations d ON d.id=q.donation_id
        WHERE q.state IN ('waiting','playing') AND q.title='' AND (q.title_retry_at IS NULL OR q.title_retry_at<=NOW())
        AND " . music_visible_sql() . " ORDER BY (q.state='playing') DESC,q.id LIMIT 1")->fetchColumn();
}
function refresh_music_title(PDO $db, int $id, bool $fromHistory = false, ?bool &$pending = null): ?string {
    $eligible = $fromHistory ? "d.status='paid' AND d.is_test=0" : music_visible_sql();
    $query = $db->prepare("SELECT q.video_id,q.title,(q.title_retry_at>NOW()+INTERVAL 55 SECOND) AS recent_lookup
        FROM music_requests q LEFT JOIN donations d ON d.id=q.donation_id
        WHERE q.id=? AND " . $eligible);
    $query->execute([$id]);
    $song = $query->fetch(PDO::FETCH_ASSOC);
    if (!$song) return null;
    if ($song['title'] !== '') return $song['title'];
    // Claim a retry before making the external request, outside queue/payment transactions.
    $claim = $db->prepare("UPDATE music_requests SET title_retry_at=DATE_ADD(NOW(),INTERVAL 60 SECOND)
        WHERE id=? AND title='' AND (title_retry_at IS NULL OR title_retry_at<=NOW())");
    $claim->execute([$id]);
    if (!$claim->rowCount()) {
        // A concurrent oEmbed request can take up to 4 seconds. Let callers
        // that need the title before playback retry while that lookup settles.
        $query->execute([$id]);
        $song = $query->fetch(PDO::FETCH_ASSOC);
        $pending = $song && $song['title'] === '' && (bool)$song['recent_lookup'];
        return $song['title'] ?? null;
    }
    $title = youtube_song_title($song['video_id']);
    if ($title !== '') $db->prepare("UPDATE music_requests SET title=? WHERE id=? AND title=''")->execute([$title,$id]);
    $query->execute([$id]);
    $song = $query->fetch(PDO::FETCH_ASSOC);
    return $song['title'] ?? null;
}

function music_admin_action(PDO $db, array $in): void {
    $action = $in['action'];
    if ($action === 'save_music_approval') {
        $required = isset($in['music_require_approval']) ? 1 : 0;
        $db->beginTransaction();
        try {
            // Serialize mode changes with the player's next-track selection.
            $db->query('SELECT id FROM music_state WHERE id=1 FOR UPDATE')->fetchColumn();
            $db->prepare('UPDATE donation_settings SET music_require_approval=? WHERE id=1')->execute([$required]);
            $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
                $action,json_encode(['music_require_approval'=>$required]),$_SERVER['REMOTE_ADDR'] ?? ''
            ]);
            $db->commit();
        } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        return;
    }
    if ($action === 'save_donation_settings') {
        $current = donation_settings($db);
        $requiredLimits = [
            'message_min'=>[1000,50000000], 'tier2_min'=>[1000,50000000], 'tier3_min'=>[1000,50000000],
            'music_min'=>[1000,50000000], 'music_seconds'=>[10,3600], 'music_volume'=>[0,100], 'music_opacity'=>[0,100],
            'music_x'=>[0,1680], 'music_y'=>[0,940], 'music_width'=>[240,960], 'music_height'=>[140,700],
        ];
        $optionalLimits = [
            'pk_min'=>[1000,50000000], 'pk_duration'=>[30,86400],
            'pk_x'=>[0,1680], 'pk_y'=>[0,740], 'pk_width'=>[320,1400], 'pk_height'=>[180,800],
            'voice_min'=>[1000,50000000], 'voice_max_seconds'=>[3,60],
        ];
        $values = [];
        foreach ($requiredLimits as $key => [$min,$max]) {
            $value = filter_var($in[$key] ?? null, FILTER_VALIDATE_INT);
            if ($value === false || $value < $min || $value > $max) throw new InvalidArgumentException('Kiểm tra giá trị cài đặt donate: ' . $key);
            $values[$key] = $value;
        }
        foreach ($optionalLimits as $key => [$min,$max]) {
            if (!array_key_exists($key, $in)) continue;
            $value = filter_var($in[$key], FILTER_VALIDATE_INT);
            if ($value === false || $value < $min || $value > $max) throw new InvalidArgumentException('Kiểm tra giá trị cài đặt donate: ' . $key);
            $values[$key] = $value;
        }
        if ($values['tier2_min'] <= $values['message_min'] || $values['tier3_min'] <= $values['tier2_min']) throw new InvalidArgumentException('Mốc 1 phải lớn hơn mức donate tối thiểu, và Mốc 2 phải lớn hơn Mốc 1.');
        if ($values['music_x'] + $values['music_width'] > 1920 || $values['music_y'] + $values['music_height'] > 1080) throw new InvalidArgumentException('Trình phát nhạc phải nằm trong khung OBS.');
        $pkX = $values['pk_x'] ?? (int)($current['pk_x'] ?? 510);
        $pkY = $values['pk_y'] ?? (int)($current['pk_y'] ?? 70);
        $pkW = $values['pk_width'] ?? (int)($current['pk_width'] ?? 900);
        $pkH = $values['pk_height'] ?? (int)($current['pk_height'] ?? 340);
        if ((isset($values['pk_x']) || isset($values['pk_y']) || isset($values['pk_width']) || isset($values['pk_height']))
            && ($pkX + $pkW > 1920 || $pkY + $pkH > 1080)) {
            throw new InvalidArgumentException('Khung PK phải nằm trong khung OBS.');
        }
        if (!in_array($in['music_order'] ?? '', ['time','amount'], true)) throw new InvalidArgumentException('Thứ tự nhạc không hợp lệ.');
        $values['music_order'] = $in['music_order'];
        $values['music_enabled'] = isset($in['music_enabled']) ? 1 : 0;
        if (array_key_exists('pk_min', $in) || array_key_exists('pk_duration', $in) || array_key_exists('pk_enabled', $in)) {
            $values['pk_enabled'] = isset($in['pk_enabled']) ? 1 : 0;
        }
        if (array_key_exists('voice_min', $in) || array_key_exists('voice_max_seconds', $in) || array_key_exists('voice_enabled', $in)) {
            $values['voice_enabled'] = isset($in['voice_enabled']) ? 1 : 0;
        }
        $values['music_idle_enabled'] = isset($in['music_idle_enabled']) ? 1 : 0;
        $idleMessage = $in['music_idle_message'] ?? $current['music_idle_message'];
        if (!is_string($idleMessage) || !mb_check_encoding($idleMessage, 'UTF-8') || mb_strlen($idleMessage, 'UTF-8') > 300) {
            throw new InvalidArgumentException('Nội dung khung nhạc chờ tối đa 300 ký tự.');
        }
        $values['music_idle_message'] = trim($idleMessage);

        $assignments = implode(',', array_map(static fn($key) => "$key=?", array_keys($values)));
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE donation_settings SET $assignments WHERE id=1")->execute(array_values($values));
            $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
                $action, json_encode(['settings'=>$values], JSON_UNESCAPED_UNICODE), $_SERVER['REMOTE_ADDR'] ?? ''
            ]);
            $db->commit();
        } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        if (!empty($in['tier_effects_submitted'])) {
            save_tier_effects($db, $in['tier2_effects'] ?? [], $in['tier3_effects'] ?? []);
        } elseif (array_key_exists('tier2_effect', $in) && array_key_exists('tier3_effect', $in)) {
            save_tier_effects($db, $in['tier2_effect'], $in['tier3_effect']);
        }
        return;
    }
    if ($action === 'music_add') {
        if (!is_string($in['music_url'] ?? null) || strlen($in['music_url']) > 2048) throw new InvalidArgumentException('Nhập link bài nhạc YouTube.');
        $videoId = youtube_video_id($in['music_url']);
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO music_requests(donation_id,video_id) VALUES(NULL,?)')->execute([$videoId]);
            $id = (int)$db->lastInsertId();
            $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
                $action,json_encode(['music_request_id'=>$id,'video_id'=>$videoId]),$_SERVER['REMOTE_ADDR'] ?? ''
            ]);
            $db->commit();
        } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        return;
    }
    $db->beginTransaction();
    try {
        $state = $db->query('SELECT * FROM music_state WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if ($action === 'music_approve') {
            $id = filter_var($in['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) throw new InvalidArgumentException('Bài nhạc không hợp lệ.');
            $approve = $db->prepare("UPDATE music_requests q LEFT JOIN donations d ON d.id=q.donation_id
                SET q.approved=1 WHERE q.id=? AND q.state='waiting' AND q.approved=0
                AND (q.donation_id IS NULL OR (d.status='paid' AND d.queue_state='queued'))");
            $approve->execute([$id]);
            if (!$approve->rowCount()) throw new InvalidArgumentException('Bài nhạc không còn chờ duyệt.');
        } elseif ($action === 'music_pause' || $action === 'music_resume') {
            $db->prepare('UPDATE music_state SET paused=? WHERE id=1')->execute([$action === 'music_pause' ? 1 : 0]);
        } elseif ($action === 'music_next' || $action === 'music_remove') {
            $id = $action === 'music_next' ? (int)$state['current_id'] : filter_var($in['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id && $action === 'music_remove') throw new InvalidArgumentException('Bài nhạc không hợp lệ.');
            if ($id) $db->prepare("UPDATE music_requests SET state='removed' WHERE id=? AND state IN ('waiting','playing')")->execute([$id]);
            if ($id === (int)$state['current_id']) $db->exec('UPDATE music_state SET current_id=NULL WHERE id=1');
        } else throw new InvalidArgumentException('Thao tác nhạc không hợp lệ.');
        $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
            $action, json_encode(['music_request_id'=>$id ?? null], JSON_UNESCAPED_UNICODE), $_SERVER['REMOTE_ADDR'] ?? ''
        ]);
        $db->commit();
    } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
}

function music_heartbeat(PDO $db, array $in): array {
    $owner = $in['owner'] ?? '';
    if (!is_string($owner) || !preg_match('/^[a-f0-9]{32}$/D', $owner)) throw new InvalidArgumentException('Phiên phát nhạc không hợp lệ.');
    $db->beginTransaction();
    try {
        $state = $db->query('SELECT *,lease_until>NOW() AS leased FROM music_state WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        $settings = donation_settings($db);
        if ($state['leased'] && $state['owner'] !== $owner) { $db->commit(); return ['owner'=>false]; }
        $db->prepare('UPDATE music_state SET owner=?,lease_until=DATE_ADD(NOW(),INTERVAL 12 SECOND) WHERE id=1')->execute([$owner]);
        $current = null;
        if ($state['current_id']) {
            $query = $db->prepare("SELECT " . music_song_columns($settings) . " FROM music_requests q LEFT JOIN donations d ON d.id=q.donation_id WHERE q.id=? FOR UPDATE");
            $query->execute([$state['current_id']]);
            $current = $query->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if ($current && (int)($in['id'] ?? 0) === (int)$current['id'] && $state['owner'] === $owner) {
            $position = filter_var($in['position'] ?? 0, FILTER_VALIDATE_FLOAT);
            if ($position !== false && $position >= 0 && $position <= 86400) {
                $current['position_seconds'] = max((float)$current['position_seconds'], $position);
                $db->prepare('UPDATE music_requests SET position_seconds=? WHERE id=?')->execute([$current['position_seconds'], $current['id']]);
            }
            if (is_string($in['title'] ?? null) && $in['title'] !== '') {
                $current['title'] = clean($in['title'], 200);
                $db->prepare('UPDATE music_requests SET title=? WHERE id=?')->execute([$current['title'], $current['id']]);
            }
            if (in_array($in['event'] ?? '', ['ended','error'], true) || (float)$current['position_seconds'] >= (int)$settings['music_seconds']) {
                $db->prepare('UPDATE music_requests SET state=? WHERE id=?')->execute([($in['event'] ?? '') === 'error' ? 'failed' : 'done', $current['id']]);
                $current = null;
            }
        }
        if ($current && ($current['state'] !== 'playing' || $current['queue_state'] !== 'queued')) {
            $db->prepare("UPDATE music_requests SET state='removed' WHERE id=?")->execute([$current['id']]);
            $current = null;
        }
        if (!$current && !$state['paused'] && $settings['music_enabled']) {
            $query = $db->query("SELECT " . music_song_columns($settings) . " FROM music_requests q LEFT JOIN donations d ON d.id=q.donation_id
                WHERE q.state='waiting' AND " . music_playable_sql($settings) . " ORDER BY " . music_order_sql($settings) . ' LIMIT 1 FOR UPDATE');
            $current = $query->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($current) {
                // Accept only the selected song in automatic mode. Other waiting
                // songs still need review if the administrator switches back.
                $db->prepare("UPDATE music_requests SET state='playing',approved=1 WHERE id=?")->execute([$current['id']]);
                $current['state'] = 'playing';
                $current['approved'] = 1;
            }
        }
        $db->prepare('UPDATE music_state SET current_id=? WHERE id=1')->execute([$current ? $current['id'] : null]);
        $nextQuery = $db->query("SELECT q.id,q.video_id,q.title,COALESCE(d.name,'Quản trị viên') AS name FROM music_requests q LEFT JOIN donations d ON d.id=q.donation_id
            WHERE q.state='waiting' AND " . music_playable_sql($settings) . " ORDER BY " . music_order_sql($settings) . ' LIMIT 1');
        $next = $nextQuery->fetch(PDO::FETCH_ASSOC) ?: null;
        $db->commit();
        return ['untitled_id'=>music_untitled_id($db),'next'=>$next,'owner'=>true, 'paused'=>(bool)$state['paused'] || !$settings['music_enabled'], 'item'=>$current, 'settings'=>$settings];
    } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
}
