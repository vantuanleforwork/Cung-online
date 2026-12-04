<?php
ob_start();
require __DIR__ . '/common.php';

function voice_note_admin_authenticated(): bool {
    if (empty($_COOKIE['cung_admin'])) return false;
    if (session_status() === PHP_SESSION_ACTIVE) return !empty($_SESSION['admin']);
    session_name('cung_admin');
    @session_start(['read_and_close' => true]);
    return !empty($_SESSION['admin']);
}

function voice_note_detect_ext(string $head): ?string {
    if (strlen($head) < 12) return null;
    if (strncmp($head, "\x1A\x45\xDF\xA3", 4) === 0) return 'webm';
    if (strncmp($head, 'OggS', 4) === 0) return 'ogg';
    if (substr($head, 4, 4) === 'ftyp') return 'm4a';
    if (strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WAVE') return 'wav';
    if (strncmp($head, 'ID3', 3) === 0 || (ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0)) return 'mp3';
    return null;
}

function voice_note_cleanup_orphans(PDO $db, string $dir): void {
    $cutoff = time() - 86400;
    $files = @glob($dir . '/vn-*.*') ?: [];
    if (!$files) return;
    $check = $db->prepare('SELECT 1 FROM donations WHERE voice_note_path=? LIMIT 1');
    $checked = 0;
    foreach ($files as $fullPath) {
        if ($checked >= 20) break;
        if (!is_file($fullPath) || @filemtime($fullPath) > $cutoff) continue;
        $base = basename($fullPath);
        if (!preg_match('/^vn-[a-f0-9]{32}\.(?:webm|ogg|m4a|mp3|wav)$/D', $base)) continue;
        $checked++;
        $rel = 'uploads/voice-notes/' . $base;
        $check->execute([$rel]);
        if (!$check->fetchColumn()) @unlink($fullPath);
    }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET' || $method === 'HEAD') {
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    $authorized = has_valid_overlay_key($_GET['k'] ?? null) || voice_note_admin_authenticated();
    if (!$authorized) { http_response_code(403); exit; }
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) { http_response_code(400); exit; }
    try {
        $stmt = db()->prepare('SELECT voice_note_path FROM donations WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $relPath = (string)$stmt->fetchColumn();
        if (!preg_match('~^uploads/voice-notes/vn-[a-f0-9]{32}\.(webm|ogg|m4a|mp3|wav)$~D', $relPath, $m)) {
            http_response_code(404); exit;
        }
        $fullPath = __DIR__ . '/' . $relPath;
        if (!is_file($fullPath)) { http_response_code(404); exit; }
        $mimeMap = ['webm' => 'audio/webm', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4', 'mp3' => 'audio/mpeg', 'wav' => 'audio/wav'];
        $length = (int)filesize($fullPath);
        if ($length <= 0) { http_response_code(404); exit; }
        $start = 0;
        $end = $length - 1;
        if (isset($_SERVER['HTTP_RANGE'])) {
            $range = $_SERVER['HTTP_RANGE'];
            if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $rm) || ($rm[1] === '' && $rm[2] === '')) {
                header('Content-Range: bytes */' . $length); http_response_code(416); exit;
            }
            if ($rm[1] === '') { $start = max(0, $length - (int)$rm[2]); }
            else { $start = (int)$rm[1]; if ($rm[2] !== '') $end = min($end, (int)$rm[2]); }
            if ($start > $end || $start >= $length) {
                header('Content-Range: bytes */' . $length); http_response_code(416); exit;
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$length");
        }
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: ' . $mimeMap[$m[1]]);
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        if ($method !== 'HEAD') {
            $fp = fopen($fullPath, 'rb');
            if ($fp !== false) {
                if ($start > 0) fseek($fp, $start);
                $remaining = $end - $start + 1;
                while ($remaining > 0 && !feof($fp)) {
                    $chunk = fread($fp, min(65536, $remaining));
                    if ($chunk === false || $chunk === '') break;
                    echo $chunk;
                    $remaining -= strlen($chunk);
                }
                fclose($fp);
            }
        }
        exit;
    } catch (Throwable $e) {
        error_log('Voice note stream: ' . $e->getMessage());
        http_response_code(500);
        exit;
    }
}

if ($method !== 'POST') respond(405, ['error' => 'Chỉ hỗ trợ POST.']);

try {
    donor_session();
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    if (!is_string($csrf) || !hash_equals($_SESSION['donor_csrf'] ?? '', $csrf)) {
        respond(403, ['error' => 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang (F5).']);
    }

    $db = db();
    $context = donor_context();
    $ip = $context['ip'];
    $deviceHash = $context['device_hash'];
    $emailHash = '';
    $isTestAccount = false;
    if (!empty($_SESSION['donor_id'])) {
        ensure_donor_privilege_schema($db);
        $uStmt = $db->prepare('SELECT email,email_hash,is_test_account FROM donor_users WHERE id=?');
        $uStmt->execute([$_SESSION['donor_id']]);
        $u = $uStmt->fetch(PDO::FETCH_ASSOC);
        if ($u) {
            $emailHash = donor_hash(mb_strtolower(trim($u['email'])));
            $isTestAccount = !empty($u['is_test_account']);
        }
    }
    if (donor_blocked($db, $emailHash, $ip, $deviceHash)) {
        respond(403, ['error' => 'Tài khoản hoặc địa chỉ mạng này đang bị tạm khóa.']);
    }

    $settings = donation_settings($db);
    if (empty($settings['voice_enabled']) && !$isTestAccount) {
        respond(400, ['error' => 'Donate ghi âm hiện đang tạm đóng.']);
    }
    $maxSeconds = max(3, min(60, (int)($settings['voice_max_seconds'] ?? 15)));

    $now = time();
    $uploads = array_values(array_filter($_SESSION['voice_upload_times'] ?? [], static fn($t) => is_int($t) && $now - $t < 300));
    if (count($uploads) >= 12) {
        respond(429, ['error' => 'Bạn đã tải quá nhiều bản ghi âm. Vui lòng chờ vài phút rồi thử lại.']);
    }

    $file = $_FILES['audio'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        respond(400, ['error' => 'Chưa nhận được tệp ghi âm. Hãy ghi âm lại và thử lại.']);
    }
    $size = (int)($file['size'] ?? 0);
    if ($size < 100 || $size > 3 * 1024 * 1024) {
        respond(400, ['error' => 'Tệp ghi âm không hợp lệ hoặc vượt quá 3 MB.']);
    }
    $rawSec = filter_var($_POST['seconds'] ?? 1, FILTER_VALIDATE_FLOAT);
    if ($rawSec === false || $rawSec < 0.3) {
        respond(400, ['error' => 'Đoạn ghi âm quá ngắn. Hãy ghi ít nhất 1 giây.']);
    }
    if ($rawSec > $maxSeconds + 2) {
        respond(400, ['error' => 'Đoạn ghi âm vượt quá giới hạn tối đa ' . $maxSeconds . ' giây.']);
    }
    $seconds = max(1, min($maxSeconds, (int)round($rawSec)));

    $fp = fopen($file['tmp_name'], 'rb');
    $head = $fp ? (string)fread($fp, 16) : '';
    if ($fp) fclose($fp);
    $ext = voice_note_detect_ext($head);
    if ($ext === null) {
        respond(400, ['error' => 'Định dạng âm thanh ghi âm không được hỗ trợ.']);
    }

    $dir = __DIR__ . '/uploads/voice-notes';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        respond(500, ['error' => 'Không tạo được thư mục lưu ghi âm.']);
    }
    $fileName = 'vn-' . bin2hex(random_bytes(16)) . '.' . $ext;
    $relPath = 'uploads/voice-notes/' . $fileName;
    $fullPath = $dir . '/' . $fileName;
    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        respond(500, ['error' => 'Không lưu được tệp ghi âm.']);
    }
    @chmod($fullPath, 0644);

    $token = bin2hex(random_bytes(16));
    $pending = is_array($_SESSION['pending_voice_notes'] ?? null) ? $_SESSION['pending_voice_notes'] : [];
    $pending[$token] = ['path' => $relPath, 'seconds' => $seconds, 'created_at' => $now];
    while (count($pending) > 5) {
        $oldEntry = array_shift($pending);
        if (is_array($oldEntry) && !empty($oldEntry['path']) && preg_match('~^uploads/voice-notes/vn-[a-f0-9]{32}\.(?:webm|ogg|m4a|mp3|wav)$~D', $oldEntry['path'])) {
            $chk = $db->prepare('SELECT 1 FROM donations WHERE voice_note_path=? LIMIT 1');
            $chk->execute([$oldEntry['path']]);
            if (!$chk->fetchColumn()) @unlink(__DIR__ . '/' . $oldEntry['path']);
        }
    }
    $_SESSION['pending_voice_notes'] = $pending;
    $uploads[] = $now;
    $_SESSION['voice_upload_times'] = $uploads;

    if (random_int(1, 20) === 1) {
        try { voice_note_cleanup_orphans($db, $dir); } catch (Throwable $ignore) {}
    }

    respond(200, ['voice_token' => $token, 'seconds' => $seconds]);
} catch (Throwable $e) {
    error_log('Voice note upload: ' . $e->getMessage());
    respond(500, ['error' => 'Không xử lý được bản ghi âm lúc này.']);
}
