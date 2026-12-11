<?php
require __DIR__ . '/admin-actions.php';
require_once __DIR__ . '/speech-schema.php';
require_once __DIR__ . '/voice-catalog.php';
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; frame-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', '604800');
session_name('cung_admin');
session_set_cookie_params(['lifetime' => 604800, 'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Strict', 'path' => '/']);
session_start();
// Shared hosting may collect PHP sessions using another script's shorter lifetime.
// A signed, HttpOnly cookie restores the admin session without storing the password.
function admin_login_cookie(string $value, int $expires): void {
    setcookie('cung_admin_login', $value, ['expires'=>$expires, 'path'=>'/',
        'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly'=>true, 'samesite'=>'Strict']);
}
function admin_revoke_cookie_token(?PDO $db = null): void {
    $cookie = $_COOKIE['cung_admin_login'] ?? '';
    if (is_string($cookie) && preg_match('/^([0-9]{10}):([a-f0-9]{64})$/D', $cookie, $parts)) {
        try {
            $pdo = $db ?? db();
            $pdo->prepare('DELETE FROM admin_remember_tokens WHERE token_hash=? OR expires_at<=NOW()')
                ->execute([hash('sha256', $parts[2])]);
        } catch (Throwable $ignore) {}
    }
}
function admin_remember_login(?PDO $db = null): void {
    $expires = time() + 604800;
    $token = bin2hex(random_bytes(32));
    try {
        $pdo = $db ?? db();
        admin_revoke_cookie_token($pdo);
        $pdo->prepare('INSERT INTO admin_remember_tokens(token_hash,expires_at) VALUES(?,DATE_ADD(NOW(),INTERVAL 7 DAY))')
            ->execute([hash('sha256', $token)]);
        $value = $expires . ':' . $token;
        admin_login_cookie($value, $expires);
        $_COOKIE['cung_admin_login'] = $value;
    } catch (Throwable $ignore) {}
}
if (isset($_SESSION['last_active']) && time() - (int)$_SESSION['last_active'] > 604800) $_SESSION = [];
if (empty($_SESSION['admin']) && ADMIN_PASSWORD_HASH !== '') {
    $cookie = $_COOKIE['cung_admin_login'] ?? '';
    if (is_string($cookie) && preg_match('/^([0-9]{10}):([a-f0-9]{64})$/D', $cookie, $parts) && (int)$parts[1] > time()) {
        try {
            $check = db()->prepare('SELECT 1 FROM admin_remember_tokens WHERE token_hash=? AND expires_at>NOW()');
            $check->execute([hash('sha256', $parts[2])]);
            if ($check->fetchColumn()) {
                session_regenerate_id(true);
                $_SESSION = ['admin'=>true, 'last_active'=>time(), 'csrf'=>bin2hex(random_bytes(32))];
            } else {
                admin_login_cookie('', time() - 3600);
            }
        } catch (Throwable $ignore) {}
    }
}
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
if (!empty($_SESSION['admin'])) {
    $_SESSION['last_active'] = time();
    $cookie = $_COOKIE['cung_admin_login'] ?? '';
    if (!is_string($cookie) || !preg_match('/^([0-9]{10}):([a-f0-9]{64})$/D', $cookie, $parts) || (int)$parts[1] < time() + 86400) admin_remember_login();
}
$error = '';
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
$configured = ADMIN_PASSWORD_HASH !== '' && !empty(password_get_info(ADMIN_PASSWORD_HASH)['algo']);
function h($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_field() { echo '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }
function action_form(string $action, array $fields, string $label) {
    echo '<form method="post" class="inline">'; csrf_field();
    echo '<input type="hidden" name="action" value="' . h($action) . '">';
    foreach ($fields as $key => $value) echo '<input type="hidden" name="' . h($key) . '" value="' . h($value) . '">';
    echo '<button>' . h($label) . '</button></form>';
}
function redirect_admin(string $view = '', string $tab = '') {
    $q = [];
    if ($view !== '') $q['view'] = $view;
    if ($tab !== '') $q['tab'] = $tab;
    header('Location: admin.php' . ($q ? '?' . http_build_query($q) : ''), true, 303);
    exit;
}

if (!empty($_SESSION['admin'])) {
    try { ensure_speech_schema(db()); }
    catch (Throwable $e) {
        error_log('Speech upgrade: ' . $e->getMessage()); http_response_code(503);
        $error = 'Chưa nâng cấp được phần giọng đọc. Kiểm tra user database có quyền CREATE, ALTER rồi tải lại trang.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403); $error = 'Phiên không hợp lệ. Hãy tải lại trang.';
    } else {
        try {
            $action = $_POST['action'] ?? '';
            if ($action === 'login') {
                if (!$configured) { http_response_code(503); throw new InvalidArgumentException('Quản trị chưa được cấu hình mật khẩu.'); }
                $password = $_POST['password'] ?? '';
                if (!is_string($password) || strlen($password) > 1024) throw new InvalidArgumentException('Mật khẩu không hợp lệ.');
                $db = db();
                $ipHash = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
                $db->beginTransaction();
                $db->prepare('INSERT IGNORE INTO admin_login_attempts(ip_hash,window_start) VALUES(?,NOW())')->execute([$ipHash]);
                $s = $db->prepare('SELECT attempts,(window_start>NOW()-INTERVAL 15 MINUTE) AS recent FROM admin_login_attempts WHERE ip_hash=? FOR UPDATE');
                $s->execute([$ipHash]); $attempt = $s->fetch(PDO::FETCH_ASSOC);
                if ($attempt['recent'] && (int)$attempt['attempts'] >= 5) {
                    $db->commit(); http_response_code(429);
                    throw new InvalidArgumentException('Đăng nhập sai quá nhiều lần. Thử lại sau 15 phút.');
                }
                if (!password_verify($password, ADMIN_PASSWORD_HASH)) {
                    $db->prepare('UPDATE admin_login_attempts SET attempts=?,window_start=IF(?,window_start,NOW()) WHERE ip_hash=?')
                       ->execute([$attempt['recent'] ? (int)$attempt['attempts'] + 1 : 1, (int)$attempt['recent'], $ipHash]);
                    $db->commit(); http_response_code(401);
                    throw new InvalidArgumentException('Mật khẩu không đúng.');
                }
                $db->prepare('DELETE FROM admin_login_attempts WHERE ip_hash=?')->execute([$ipHash]);
                $db->commit();
                session_regenerate_id(true);
                $_SESSION = ['admin' => true, 'last_active' => time(), 'csrf' => bin2hex(random_bytes(32))];
                admin_remember_login($db);
                redirect_admin();
            } elseif (empty($_SESSION['admin'])) {
                http_response_code(401); throw new InvalidArgumentException('Hãy đăng nhập trước.');
            } elseif ($action === 'logout') {
                admin_revoke_cookie_token();
                $_SESSION = []; admin_login_cookie('', time()-3600); session_regenerate_id(true); redirect_admin();
            } elseif ($action === 'list_voices') {
                session_write_close();
                respond(200, voice_catalog(db(), $_POST));
            } elseif ($action === 'preview_voice') {
                $settings = speech_settings_input($_POST);
                if ($settings['speech_provider'] === 'elevenlabs' && empty($settings['eleven_voice_id'])) {
                    if (!empty($settings['tier1_voice_id'])) $settings['eleven_voice_id'] = $settings['tier1_voice_id'];
                    else throw new InvalidArgumentException('Nhập hoặc chọn Voice ID ElevenLabs trước khi nghe thử.');
                }
                if ($settings['speech_provider'] === 'custom_api' && empty($settings['custom_voice_id'])) {
                    if (!empty($settings['tier1_voice_id'])) $settings['custom_voice_id'] = $settings['tier1_voice_id'];
                    else throw new InvalidArgumentException('Nhập hoặc chọn Voice ID cho Custom API Voice trước khi nghe thử.');
                }
                $demo = preview_donation();
                if (!empty($_POST['tier']) && in_array((int)$_POST['tier'], [1, 2, 3], true)) {
                    $demo['tier'] = (int)$_POST['tier'];
                    $demo['paid_amount'] = [1 => (int)donation_settings()['message_min'], 2 => (int)donation_settings()['tier2_min'], 3 => (int)donation_settings()['tier3_min']][$demo['tier']];
                }
                if (!empty($_POST['voice_id'])) {
                    $demo['selected_voice_id'] = trim((string)$_POST['voice_id']);
                }
                $demo['speech'] = speech_options_for_donation($settings, $demo);
                $demo['speech_text'] = speech_text($demo, $settings);
                session_write_close();
                if ($settings['speech_enabled'] && (float)$settings['speech_volume'] > 0 && in_array($demo['speech']['provider'], ['fpt','elevenlabs','custom_api'], true)) {
                    $demo['audio_url'] = provider_audio(db(), $demo['speech_text'], $demo['speech'],
                        $demo['speech']['provider'] === 'elevenlabs' ? (posted_eleven_key($_POST) ?: null) : null,
                        $demo['speech']['provider'] === 'custom_api' ? (posted_custom_key($_POST) ?: null) : null);
                }
                respond(200, ['demo' => $demo]);
            } elseif ($action === 'test_webhook_obs') {
                $amount = filter_var($_POST['amount'] ?? 10000, FILTER_VALIDATE_INT);
                if ($amount === false || $amount < 1000 || $amount > 50000000) throw new InvalidArgumentException('Số tiền không hợp lệ (tối thiểu ' . number_format(MIN_AMOUNT, 0, ',', '.') . 'đ).');
                $name = (string)($_POST['name'] ?? '');
                $message = (string)($_POST['message'] ?? '');
                $selectedVoiceId = (string)($_POST['voice_id'] ?? '');
                session_write_close();
                $res = push_test_webhook(db(), $amount, $name, $message, $_SERVER['REMOTE_ADDR'] ?? '', $selectedVoiceId);
                respond(200, $res);
            } elseif ($action === 'save_kpi_settings' || $action === 'reset_kpi') {
                if ($action === 'reset_kpi') reset_kpi(db());
                else save_kpi_settings(db(), $_POST, $_FILES);
                $_SESSION['flash'] = $action === 'reset_kpi' ? 'Đã đặt tiến độ KPI về 0đ.' : 'Đã lưu cấu hình KPI.';
                redirect_admin('donate', 'kpi');
            } elseif ($action === 'save_donor_skin_order') {
                $order = $_POST['skin_order'] ?? '';
                save_donor_skin_order(db(), is_string($order) ? $order : '');
                $_SESSION['flash'] = 'Đã lưu thứ tự skin.';
                redirect_admin('donate', 'skins');
            } elseif ($action === 'remove_donor_skin') {
                $skin = $_POST['skin_key'] ?? '';
                remove_donor_skin(db(), is_string($skin) ? $skin : '');
                $_SESSION['flash'] = 'Đã xóa skin khỏi danh sách donate.';
                redirect_admin('donate', 'skins');
            } elseif ($action === 'upload_donor_skin') {
                upload_donor_skin(db(), $_POST['skin_name'] ?? '', $_FILES['skin_gif'] ?? []);
                $_SESSION['flash'] = 'Đã thêm skin vào hồ sơ donate.';
                redirect_admin('donate', 'skins');
            } elseif ($action === 'save_tier_effects') {
                $t2In = !empty($_POST['tier_effects_submitted']) ? ($_POST['tier2_effects'] ?? []) : ($_POST['tier2_effect'] ?? []);
                $t3In = !empty($_POST['tier_effects_submitted']) ? ($_POST['tier3_effects'] ?? []) : ($_POST['tier3_effect'] ?? []);
                save_tier_effects(db(), $t2In, $t3In);
                $_SESSION['flash'] = 'Đã lưu danh sách hiệu ứng cho Mốc 1 và Mốc 2.';
                redirect_admin('donate', 'effects');
            } elseif ($action === 'upload_effect_video') {
                upload_effect_video(db(), $_POST['effect_name'] ?? '', $_FILES['effect_mp4'] ?? [], $_POST['chroma_mode'] ?? 'none');
                $_SESSION['flash'] = 'Đã thêm video mới vào kho hiệu ứng.';
                redirect_admin('donate', 'effects');
            } elseif ($action === 'remove_effect_video') {
                $fxKey = $_POST['effect_key'] ?? '';
                remove_effect_video(db(), is_string($fxKey) ? $fxKey : '');
                $_SESSION['flash'] = 'Đã xóa video khỏi kho hiệu ứng.';
                redirect_admin('donate', 'effects');
            } elseif ($action === 'save_donate_sound_volume') {
                save_donate_sound_volume($_POST['donate_sound_volume'] ?? '');
                $_SESSION['flash'] = 'Đã lưu âm lượng tiếng báo donate.';
                redirect_admin('donate', 'sound');
            } elseif ($action === 'upload_donate_sound' || $action === 'reset_donate_sound') {
                if ($action === 'upload_donate_sound') save_donate_sound($_FILES['donate_sound'] ?? []);
                else reset_donate_sound();
                $_SESSION['flash'] = $action === 'upload_donate_sound' ? 'Đã lưu âm thanh donate.' : 'Đã đặt lại tiếng báo donate mặc định.';
                redirect_admin('donate', 'sound');
            } elseif ($action === 'test_roulette_obs') {
                roulette_queue_test(db(), $_POST);
                $_SESSION['flash'] = 'Đã gửi lượt quay thử vào hàng đợi OBS. Nếu đang tạm dừng, bấm Tiếp tục phát.';
                redirect_admin('roulette');
            } elseif ($action === 'save_roulette') {
                roulette_save(db(), $_POST);
                $_SESSION['flash'] = 'Đã lưu vòng quay.';
                redirect_admin('roulette');
            } elseif ($action === 'save_pk_option') {
                $id = (int)($_POST['id'] ?? 0);
                if (!empty($_POST['delete'])) pk_delete_option(db(), $id);
                else pk_save_option(db(), $_POST, $_FILES['image'] ?? []);
                $_SESSION['flash'] = !empty($_POST['delete']) ? 'Đã xóa option PK.' : 'Đã lưu option PK.';
                redirect_admin('pk');
            } elseif ($action === 'save_pk_layout') {
                $db = db();
                ensure_pk_schema($db);
                $ranges = [
                    'pk_x'=>[0,1680],'pk_y'=>[0,740],'pk_width'=>[320,1400],'pk_height'=>[180,800],
                    'pk_compact_x'=>[0,1660],'pk_compact_y'=>[0,1000],'pk_compact_width'=>[260,1200],
                ];
                $values = [];
                foreach ($ranges as $key=>$range) {
                    $default = ['pk_compact_x'=>700,'pk_compact_y'=>28,'pk_compact_width'=>520][$key] ?? null;
                    $value = filter_var($_POST[$key] ?? $default, FILTER_VALIDATE_INT);
                    if ($value === false || $value < $range[0] || $value > $range[1]) throw new InvalidArgumentException('Thông số vị trí PK không hợp lệ.');
                    $values[$key] = $value;
                }
                if ($values['pk_x'] + $values['pk_width'] > 1920 || $values['pk_y'] + $values['pk_height'] > 1080
                    || $values['pk_compact_x'] + $values['pk_compact_width'] > 1920) {
                    throw new InvalidArgumentException('Khung PK phải nằm trong khung OBS.');
                }
                $cols = array_column($db->query('SHOW COLUMNS FROM donation_settings')->fetchAll(PDO::FETCH_ASSOC), 'Field');
                if (in_array('pk_compact_x', $cols, true)) {
                    $db->prepare('UPDATE donation_settings SET pk_x=?,pk_y=?,pk_width=?,pk_height=?,pk_compact_x=?,pk_compact_y=?,pk_compact_width=? WHERE id=1')
                       ->execute([$values['pk_x'],$values['pk_y'],$values['pk_width'],$values['pk_height'],$values['pk_compact_x'],$values['pk_compact_y'],$values['pk_compact_width']]);
                } else {
                    $db->prepare('UPDATE donation_settings SET pk_x=?,pk_y=?,pk_width=?,pk_height=? WHERE id=1')
                       ->execute([$values['pk_x'],$values['pk_y'],$values['pk_width'],$values['pk_height']]);
                }
                $_SESSION['flash'] = 'Đã lưu vị trí và kích thước PK.';
                $mode = ($_POST['pk_preview_mode'] ?? '') === 'compact' ? '&mode=compact' : '';
                header('Location: admin.php?view=pk' . $mode, true, 303);
                exit;
            } elseif (in_array($action, ['switch_bank_account','save_bank_account','delete_bank_account'], true)) {
                $_SESSION['flash'] = bank_admin_action(db(), $_POST, $_SERVER['REMOTE_ADDR'] ?? '');
                redirect_admin('donate', 'bank');
            } elseif (in_array($action, ['save_donation_settings','save_music_approval','music_pause','music_resume','music_next','music_remove','music_add','music_approve'], true)) {
                music_admin_action(db(), $_POST);
                $_SESSION['flash'] = 'Đã cập nhật cài đặt / hàng đợi nhạc.';
                $activeTab = is_string($_POST['active_tab'] ?? null) && in_array($_POST['active_tab'], ['message','music','pk'], true) ? $_POST['active_tab'] : '';
                redirect_admin($action === 'save_donation_settings' ? 'donate' : 'music', $action === 'save_donation_settings' ? $activeTab : '');
            } else {
                admin_action(db(), $_POST, $_SERVER['REMOTE_ADDR'] ?? '');
                $_SESSION['flash'] = 'Đã lưu thay đổi.';
                $targetView = in_array($action, ['save_overlay','save_speech','clear_speech_cache','add_voice_option','delete_voice_option'], true) ? 'speech'
                    : (in_array($action, ['block_user','unblock_identifier'], true) ? 'users'
                    : (in_array($action, ['match','anonymous','ignore','approve_underpaid'], true) ? 'payments' : ''));
                $targetTab = $action === 'save_overlay' ? 'display'
                    : (in_array($action, ['add_voice_option','delete_voice_option'], true) ? 'voices'
                    : ($action === 'clear_speech_cache' ? 'test'
                    : ($action === 'save_speech' && is_string($_POST['active_tab'] ?? null) && in_array($_POST['active_tab'], ['platform','template','voices'], true) ? $_POST['active_tab'] : '')));
                redirect_admin($targetView, $targetTab);
            }
        } catch (InvalidArgumentException $e) {
            if (http_response_code() === 200) http_response_code(409);
            if (in_array($_POST['action'] ?? '', ['preview_voice','list_voices','test_webhook_obs'], true)) respond(400, ['error' => $e->getMessage()]);
            $error = $e->getMessage();
        } catch (SpeechProviderException $e) {
            if (in_array($_POST['action'] ?? '', ['preview_voice','list_voices','test_webhook_obs'], true)) respond(503, ['error' => $e->getMessage()]);
            http_response_code(503); $error = $e->getMessage();
        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            error_log('Admin: ' . $e->getMessage()); http_response_code(500);
            if (in_array($_POST['action'] ?? '', ['preview_voice','list_voices','test_webhook_obs'], true)) respond(500, ['error' => 'Chưa kết nối được dịch vụ hoặc không thể đẩy test.']);
            if ($action === 'save_donate_sound_volume') {
                $error = 'Không lưu được âm lượng. Hãy kiểm tra quyền ghi thư mục uploads trên hosting.';
            } elseif ($action === 'upload_donate_sound') {
                $error = $e instanceof RuntimeException && !($e instanceof PDOException)
                    ? $e->getMessage() : 'Không xử lý được tệp MP3 trên hosting.';
            } else {
                $error = 'Không thực hiện được. Hãy kiểm tra database và nhật ký máy chủ.';
            }
        }
    }
}

$loggedIn = !empty($_SESSION['admin']);
$view = is_string($_GET['view'] ?? null) ? $_GET['view'] : 'queue';
if (!in_array($view, ['queue', 'payments', 'logs', 'audit', 'speech', 'users', 'revenue', 'donate', 'music', 'roulette', 'pk'], true)) $view = 'queue';
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = min($page - 1, 1000000) * 30;
$rows = []; $paused = false; $total = 0; $elevenConfigured = false; $customConfigured = false; $userDonations=[]; $blockedRows=[];
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 64) : '';
$filter = is_string($_GET['filter'] ?? null) ? $_GET['filter'] : '';
$detail = null;
if ($loggedIn) {
    try {
        $db = db();
        $settings = $db->query('SELECT * FROM app_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $paused = (bool)$settings['paused'];
        $customVoiceOptions = [];
        if ($view === 'speech') {
            $elevenConfigured = eleven_api_key($db) !== '';
            $customConfigured = custom_api_key($db, $settings['custom_api_url'] ?? '') !== '';
            $customVoiceOptions = $db->query('SELECT * FROM custom_voice_options ORDER BY tier_min ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($view === 'roulette') {
            ensure_roulette_schema($db);
            $wheels = $db->query('SELECT * FROM roulette_wheels ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        } elseif (in_array($view, ['donate','music','pk'], true)) {
            // These workspaces render their own settings and queue.
        } elseif ($view === 'revenue') {
            require __DIR__ . '/revenue-data.php';
        } else {
        $params = [];
        if ($view === 'queue') {
            cleanup_expired_voice_notes($db);
            $table = 'donations';
            $where = 'is_test=0 AND (code LIKE ? OR EXISTS (SELECT 1 FROM payment_transactions p WHERE p.tx_id=donations.tx_id AND UPPER(p.content) LIKE ?))';
            $params = [PREFIX . '%', '%' . PREFIX . '%'];
            if ($search !== '') { $where .= ' AND (code=? OR tx_id=?)'; $params[] = $search; $params[] = $search; }
            if (in_array($filter, ['held', 'queued', 'skipped'], true)) { $where .= " AND status='paid' AND queue_state=? AND shown=0"; $params[] = $filter; }
            elseif ($filter === 'shown') $where .= ' AND shown=1';
            elseif ($filter === 'pending') $where .= " AND status='pending'";
        } elseif ($view === 'payments') {
            $table = 'payment_transactions'; $where = "UPPER(content) LIKE ? AND COALESCE(gateway,'')<>'TEST_OBS' AND LEFT(tx_id,5)<>'TEST_'";
            $params[] = '%' . PREFIX . '%';
            if ($search !== '') { $where .= ' AND tx_id=?'; $params[] = $search; }
            if (in_array($filter, ['unmatched', 'underpaid', 'matched', 'anonymous', 'below_min', 'wrong_account', 'ignored_out', 'ignored_manual', 'legacy_review'], true)) {
                $where .= ' AND decision=?'; $params[] = $filter;
            }
        } elseif ($view === 'users') {
            $table='donor_users';$where='1=1';
            if ($search!=='') { $where='(email LIKE ? OR display_name LIKE ?)'; $params=['%'.$search.'%','%'.$search.'%']; }
        } else {
            $table = $view === 'logs' ? 'webhook_logs' : 'admin_audit'; $where = "action<>'test_webhook_obs' AND LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(detail),detail,'{}'),'$.tx_id')),''),5)<>'TEST_'
                AND NOT EXISTS (SELECT 1 FROM donations t WHERE t.is_test=1 AND t.id=JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(detail),detail,'{}'),'$.donation_id')))";
            if ($view === 'logs') {
                // Inspect content fields only; an unrelated payload may mention the prefix elsewhere.
                $where = "JSON_SEARCH(UPPER(JSON_EXTRACT(IF(JSON_VALID(payload),payload,'{}'), '$.transactions[*].content')), 'one', ?) IS NOT NULL AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(payload),payload,'{}'), '$.transactions[0].gateway')),'')<>'TEST_OBS'";
                $params[] = '%' . PREFIX . '%';
            }
        }
        $s = $db->prepare("SELECT COUNT(*) FROM $table WHERE $where"); $s->execute($params); $total = (int)$s->fetchColumn();
        $order = $view === 'payments' ? 'created_at DESC,tx_id DESC' : ($view==='users' ? 'created_at DESC,id DESC' : 'id DESC');
        $columns = $view === 'logs' ? 'id,created_at,response_code,outcome,transaction_count,duplicate_count,detail' : '*';
        if ($view === 'queue') $columns .= ',(claimed_until>NOW() AND shown=0) AS playing';
        if ($view === 'users') $columns = "donor_users.*,(SELECT COUNT(*) FROM donations d WHERE d.user_id=donor_users.id AND d.is_test=0) AS donation_count,(SELECT COALESCE(SUM(paid_amount),0) FROM donations d WHERE d.user_id=donor_users.id AND d.status='paid' AND d.is_test=0) AS total_paid";
        $s = $db->prepare("SELECT $columns FROM $table WHERE $where ORDER BY $order LIMIT 30 OFFSET $offset");
        $s->execute($params); $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        if ($view==='users') {
            $s=$db->prepare('SELECT id,created_at,ip,device_hash,code,status,paid_amount FROM donations WHERE user_id=? AND is_test=0 ORDER BY id DESC LIMIT 20');
            foreach ($rows as $user) { $s->execute([$user['id']]); $userDonations[$user['id']]=$s->fetchAll(PDO::FETCH_ASSOC); }
            $blockedRows=$db->query('SELECT * FROM blocked_donors ORDER BY created_at DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($view === 'logs' && filter_var($_GET['detail'] ?? null, FILTER_VALIDATE_INT)) {
            $s = $db->prepare("SELECT * FROM webhook_logs WHERE $where AND id=?");
            $s->execute(array_merge($params, [$_GET['detail']])); $detail = $s->fetch(PDO::FETCH_ASSOC);
            if ($detail) {
                // Older batches may contain personal transfers alongside site transfers.
                $payload = json_decode($detail['payload'], true);
                $payload['transactions'] = array_values(array_filter($payload['transactions'] ?? [], function ($t) {
                    return is_array($t) && is_string($t['content'] ?? null) && is_site_transfer($t['content']);
                }));
                $detail['payload'] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            }
        }
        }
    } catch (InvalidArgumentException $e) {
        http_response_code(400); $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Admin list: ' . $e->getMessage()); http_response_code(500);
        $error = 'Chưa đọc được dữ liệu. Kiểm tra cấu hình và chạy đủ migration.';
    }
}
$stateLabels = ['held' => 'Chờ duyệt', 'queued' => 'Chờ phát', 'skipped' => 'Đã bỏ qua'];
$decisionLabels = ['unmatched' => 'Chờ đối soát', 'underpaid' => 'USDT thanh toán thiếu', 'matched' => 'Đã ghép đơn', 'anonymous' => 'Donate giấu tên',
    'below_min' => 'Dưới 10.000đ', 'wrong_account' => 'Sai tài khoản nhận', 'ignored_out' => 'Tiền ra',
    'ignored_manual' => 'Không thuộc dự án', 'legacy_review' => 'Dữ liệu cũ thiếu thông tin'];
$navGroups = [
    'VẬN HÀNH LIVE' => [
        'queue' => 'Hàng đợi donate',
        'music' => 'Hàng đợi nhạc',
    ],
    'CÔNG CỤ TRÊN LIVE' => [
        'donate' => 'Cài đặt Donate & OBS',
        'speech' => 'Giọng đọc & Hiển thị',
        'roulette' => 'Vòng quay',
        'pk' => 'Cấu hình PK',
    ],
    'THỐNG KÊ & ĐỐI SOÁT' => [
        'revenue' => 'Doanh thu',
        'payments' => 'Giao dịch',
        'users' => 'Người dùng & Chặn',
        'logs' => 'Webhook',
        'audit' => 'Nhật ký quản trị',
    ],
];
$viewMeta = [
    'queue' => ['group' => 'Vận hành live', 'eyebrow' => 'ĐIỀU PHỐI TRỰC TIẾP', 'title' => 'Hàng đợi donate', 'desc' => 'Duyệt, phát lại hoặc tạm giữ các lượt donate đang chờ hiển thị trên OBS.'],
    'music' => ['group' => 'Vận hành live', 'eyebrow' => 'ĐIỀU PHỐI TRỰC TIẾP', 'title' => 'Hàng đợi nhạc', 'desc' => 'Quản lý danh sách bài hát YouTube người xem yêu cầu và chế độ phê duyệt.'],
    'donate' => ['group' => 'Công cụ trên live', 'eyebrow' => 'KẾT NỐI VỚI CỘNG ĐỒNG', 'title' => 'Cài đặt Donate & OBS', 'desc' => 'Toàn bộ công cụ tương tác, mức tiền, skin, âm thanh và KPI trong một không gian làm việc.'],
    'speech' => ['group' => 'Công cụ trên live', 'eyebrow' => 'KẾT NỐI VỚI CỘNG ĐỒNG', 'title' => 'Giọng đọc & Hiển thị OBS', 'desc' => 'Cá nhân hóa mẫu câu đọc AI, nền tảng giọng nói, vị trí khung thông báo và phát thử OBS.'],
    'roulette' => ['group' => 'Công cụ trên live', 'eyebrow' => 'KẾT NỐI VỚI CỘNG ĐỒNG', 'title' => 'Vòng quay may mắn', 'desc' => 'Tạo vòng quay thử thách, phân bổ tỷ lệ trúng và gửi lượt quay thử lên OBS.'],
    'pk' => ['group' => 'Công cụ trên live', 'eyebrow' => 'KẾT NỐI VỚI CỘNG ĐỒNG', 'title' => 'Cấu hình PK đối đầu', 'desc' => 'Thiết lập các đội thi đấu PK và căn chỉnh vị trí khung lớn / thu gọn trên OBS.'],
    'revenue' => ['group' => 'Thống kê & Đối soát', 'eyebrow' => 'BÁO CÁO TÀI CHÍNH', 'title' => 'Thống kê doanh thu', 'desc' => 'Theo dõi tổng nhận theo ngày, khung giờ và xu hướng ủng hộ theo thời gian Việt Nam.'],
    'payments' => ['group' => 'Thống kê & Đối soát', 'eyebrow' => 'ĐỐI SOÁT THANH TOÁN', 'title' => 'Giao dịch ngân hàng & USDT', 'desc' => 'Kiểm tra lịch sử tiền vào, ghép đơn thủ công hoặc xử lý giao dịch chuyển thiếu.'],
    'users' => ['group' => 'Thống kê & Đối soát', 'eyebrow' => 'QUẢN LÝ CỘNG ĐỒNG', 'title' => 'Người dùng & Chặn', 'desc' => 'Tra cứu hồ sơ cấp VIP người ủng hộ và quản lý danh sách chặn Gmail, IP, trình duyệt.'],
    'logs' => ['group' => 'Thống kê & Đối soát', 'eyebrow' => 'HỆ THỐNG & BẢO MẬT', 'title' => 'Nhật ký Webhook', 'desc' => 'Theo dõi phản hồi webhook thanh toán để kiểm tra kết nối cổng nhận tiền.'],
    'audit' => ['group' => 'Thống kê & Đối soát', 'eyebrow' => 'HỆ THỐNG & BẢO MẬT', 'title' => 'Nhật ký quản trị', 'desc' => 'Lưu vết toàn bộ thao tác thay đổi cấu hình và duyệt đơn trong phiên quản trị.'],
];
$currentMeta = $viewMeta[$view] ?? ['group' => 'Quản trị', 'eyebrow' => 'VAN TUAN LE', 'title' => 'Quản trị donate', 'desc' => ''];
$requestedTab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : '';
$isLiveToolView = in_array($view, ['donate', 'speech', 'roulette', 'pk'], true);
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Quản trị donate · Van Tuan Le</title>
<link rel="stylesheet" href="ui-tokens.css?v=34">
<link rel="stylesheet" href="admin-theme.css?v=49"></head>
<body class="admin-site <?=$loggedIn ? 'is-authenticated' : 'is-login'?>">
<?php if ($loggedIn): ?>
<aside class="admin-sidebar">
  <a class="admin-brand" href="admin.php"><span class="monogram">VT</span><span>VAN TUAN LE<small>CREATOR CONSOLE</small></span></a>
  <nav aria-label="Điều hướng quản trị">
    <?php foreach ($navGroups as $groupTitle => $items): ?>
    <div class="nav-group">
      <p class="nav-caption"><?=h($groupTitle)?></p>
      <?php foreach ($items as $key => $label): ?>
      <a href="?view=<?=h($key)?>" <?=$view===$key ? 'aria-current="page"' : ''?>><?=h($label)?></a>
      <?php endforeach ?>
    </div>
    <?php endforeach ?>
  </nav>
  <div class="admin-sidebar-footer">
    <a class="back-to-site" href="./">↗ Mở trang donate</a>
  </div>
</aside>
<header class="admin-topbar" aria-label="Thanh trạng thái quản trị">
  <div class="topbar-breadcrumb">
    <span class="crumb-root">Van Tuan Le</span>
    <span class="crumb-sep" aria-hidden="true">›</span>
    <span class="crumb-group"><?=h($currentMeta['group'])?></span>
    <span class="crumb-sep" aria-hidden="true">›</span>
    <strong class="crumb-current"><?=h($currentMeta['title'])?></strong>
  </div>
  <div class="topbar-actions">
    <span class="queue-status-pill <?=$paused ? 'is-paused' : 'is-running'?>" title="Tạm dừng áp dụng cho lượt tiếp theo; lượt đang phát sẽ hoàn tất.">
      <span class="status-dot" aria-hidden="true"></span>
      Hàng đợi: <strong><?=$paused ? 'Tạm dừng' : 'Đang chạy'?></strong>
    </span>
    <?php action_form($paused ? 'resume' : 'pause', [], $paused ? '▶ Tiếp tục phát' : '⏸ Tạm dừng'); ?>
    <a class="topbar-link-btn" href="admin.php?<?=h(http_build_query(['view'=>$view,'filter'=>$filter,'q'=>$search,'page'=>$page]))?>">↻ Làm mới</a>
    <?php action_form('logout', [], 'Đăng xuất'); ?>
  </div>
</header>
<?php endif ?>
<main class="admin-main">
<header class="admin-heading">
  <div>
    <p class="nav-caption"><?=h($loggedIn ? $currentMeta['eyebrow'] : 'VAN TUAN LE / QUẢN TRỊ')?></p>
    <h1><?=h($loggedIn ? $currentMeta['title'] : 'Creator console')?></h1>
    <?php if ($loggedIn && $currentMeta['desc'] !== ''): ?><p class="admin-subtitle"><?=h($currentMeta['desc'])?></p><?php endif ?>
  </div>
</header>
<?php if ($loggedIn && $isLiveToolView): ?>
<nav class="live-tool-tabs" aria-label="Công cụ tương tác trên live">
  <a href="admin.php?view=donate" class="live-tool-tab <?=$view==='donate' && !in_array($requestedTab, ['music','kpi'], true) ? 'is-active' : ''?>">Donate</a>
  <a href="admin.php?view=speech" class="live-tool-tab <?=$view==='speech' ? 'is-active' : ''?>">Giọng đọc &amp; OBS</a>
  <a href="admin.php?view=donate&amp;tab=music" class="live-tool-tab <?=$view==='donate' && $requestedTab==='music' ? 'is-active' : ''?>" data-jump-tab="<?=$view==='donate' ? 'music' : ''?>">Phát nhạc</a>
  <a href="admin.php?view=donate&amp;tab=kpi" class="live-tool-tab <?=$view==='donate' && $requestedTab==='kpi' ? 'is-active' : ''?>" data-jump-tab="<?=$view==='donate' ? 'kpi' : ''?>">Mục tiêu KPI</a>
  <a href="admin.php?view=roulette" class="live-tool-tab <?=$view==='roulette' ? 'is-active' : ''?>">Vòng quay</a>
  <a href="admin.php?view=pk" class="live-tool-tab <?=$view==='pk' ? 'is-active' : ''?>">PK đối đầu</a>
</nav>
<?php endif ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($flash): ?><p class="notice" role="status"><?=h($flash)?></p><?php endif ?>
<?php if (!$loggedIn): ?>
<div class="login"><h2>Đăng nhập</h2>
<?php if (!$configured): ?><p>Cần cấu hình <code>ADMIN_PASSWORD_HASH</code> trong config.php. Xem README để tạo mật khẩu.</p><?php else: ?>
<form method="post"><?php csrf_field() ?><input type="hidden" name="action" value="login">
<label>Mật khẩu <input type="password" name="password" required autocomplete="current-password" maxlength="1024"></label><button>Đăng nhập</button></form>
<?php endif ?></div>
<?php else: ?>

<?php if ($view === 'donate'): ?>
<?php require __DIR__ . '/donation-admin-form.php'; ?>
<?php elseif ($view === 'roulette'): ?>
<?php require __DIR__ . '/roulette-admin.php'; ?>
<?php elseif ($view === 'pk'): ?>
<?php require __DIR__ . '/pk-admin.php'; ?>
<?php elseif ($view === 'music'): ?>
<?php require __DIR__ . '/music-admin-queue.php'; ?>
<?php elseif ($view === 'speech' && isset($settings['speech_template'])): ?>
<section class="speech-panel settings-workspace" data-tabs="speech">
<?php require __DIR__ . '/voice-settings-form.php'; ?></section>
<?php elseif ($view === 'revenue' && isset($revenueRows)): ?>
<?php require __DIR__ . '/revenue-view.php'; ?>
<?php else: ?>
<?php if (in_array($view,['queue','payments','users'],true)): ?>
<form method="get" class="bar"><input type="hidden" name="view" value="<?=h($view)?>">
<input name="q" value="<?=h($search)?>" placeholder="<?=$view==='queue' ? 'Mã đơn hoặc ID giao dịch' : ($view==='users' ? 'Tìm Gmail hoặc tên' : 'ID giao dịch')?>" maxlength="64">
<?php if ($view!=='users'): ?>
<select name="filter"><option value="">Tất cả trạng thái</option>
<?php $options = $view==='queue' ? ['pending'=>'Chờ tiền','held'=>'Chờ duyệt','queued'=>'Chờ phát','shown'=>'Đã phát','skipped'=>'Đã bỏ qua'] : $decisionLabels;
foreach ($options as $key=>$label): ?><option value="<?=h($key)?>" <?=$filter===$key?'selected':''?>><?=h($label)?></option><?php endforeach ?></select><?php endif ?><button>Lọc</button></form>
<?php endif ?>
<p><?=$total?> bản ghi · Trang <?=$page?></p><div class="scroll"><table>
<?php if ($view === 'queue'): ?>
<tr><th>Đơn / thời gian</th><th>Thanh toán</th><th>Tên / lời nhắn</th><th>Trạng thái / thao tác</th></tr>
<?php foreach ($rows as $row): ?>
<tr><td>#<?=h($row['id'])?> · <code><?=h($row['code'] ?: 'Giấu tên')?></code><br><span class="muted"><?=h($row['created_at'])?></span></td>
<td>Đăng ký: <?=number_format((int)$row['expected_amount'])?>đ<br>Nhận: <?=number_format((int)$row['paid_amount'])?>đ<br><code><?=h($row['tx_id'])?></code></td>
<td class="message"><strong><?=h($row['name'])?></strong><?php if(!empty($row['effect_name'])): ?><span class="muted" style="color:var(--accent);font-weight:600"> · 🎬 <?=h($row['effect_name'])?></span><?php endif ?><?php if(!empty($row['voice_name'])): ?><span class="muted" style="color:var(--accent);font-weight:600"> · 🎙 <?=h($row['voice_name'])?></span><?php endif ?><?php if(!empty($row['voice_note_path'])): ?><p class="muted" style="color:var(--accent);font-weight:600;margin:6px 0">🎙 Tin nhắn ghi âm (<?=h((int)($row['voice_note_seconds'] ?? 0))?>s)</p><audio controls preload="none" src="voice-note.php?id=<?=h($row['id'])?>" style="max-width:100%;height:36px"></audio><?php elseif((int)($row['voice_note_seconds'] ?? 0) > 0): ?><p class="muted" style="margin:6px 0">🎙 Tin nhắn ghi âm (<?=h((int)$row['voice_note_seconds'])?>s · đã xóa tệp sau 8 giờ)</p><?php else: ?><p><?=nl2br(h($row['message']))?></p><?php endif ?>
<?php if ($row['status']==='paid' && !$row['shown'] && !$row['playing'] && $row['queue_state']!=='skipped'): ?>
<details><summary>Sửa tên / lời nhắn</summary><form method="post"><?php csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?=h($row['id'])?>">
<label>Tên <input name="name" value="<?=h($row['name'])?>" maxlength="40"></label>
<label>Lời nhắn <textarea name="message" maxlength="<?=donation_message_limit((int)$row['paid_amount'])?>"><?=h($row['message'])?></textarea></label><button>Lưu nội dung</button></form></details>
<?php endif ?></td><td>
<?php if ($row['status']==='pending'): ?>Chờ nhận tiền
<?php elseif ($row['shown']): ?>Đã phát<?php action_form('replay',['id'=>$row['id']],'Phát lại'); ?>
<?php elseif ($row['playing']): ?>Đang phát / đang giữ lượt
<?php else: ?><?=h($stateLabels[$row['queue_state']] ?? $row['queue_state'])?><br>
<?php if ($row['queue_state']==='skipped'): action_form('replay',['id'=>$row['id']],'Đưa lại vào hàng đợi');
else:
action_form($row['queue_state']==='held'?'approve':'hold',['id'=>$row['id']],$row['queue_state']==='held'?'Duyệt và phát':'Giữ để duyệt');
action_form('skip',['id'=>$row['id']],'Bỏ qua'); endif ?>
<?php endif ?></td></tr><?php endforeach ?>
<?php elseif ($view === 'payments'): ?>
<tr><th>Giao dịch / thời gian</th><th>Thông tin ngân hàng</th><th>Nội dung</th><th>Đối soát</th></tr>
<?php foreach ($rows as $row): ?><tr><td><code><?=h($row['tx_id'])?></code><br><?=h($row['created_at'])?></td>
<td><?=number_format((int)$row['paid_amount'])?>đ · <?=h($row['direction'])?><br><?=h($row['gateway'])?> · <?=h($row['account_number'])?></td>
<td class="message"><?=h($row['content'])?></td><td><?=h($decisionLabels[$row['decision']] ?? $row['decision'])?>
<?php if ($row['donation_id']): ?><br>Lượt #<?=h($row['donation_id'])?><?php endif ?>
<?php if ($row['decision']==='unmatched' && $row['donation_id']===null): ?>
<form method="post"><?php csrf_field() ?><input type="hidden" name="action" value="match"><input type="hidden" name="tx_id" value="<?=h($row['tx_id'])?>">
<label>Mã đơn <input name="code" required maxlength="12" placeholder="CHUA..."></label><button>Ghép với đơn</button></form>
<details><summary>Cách xử lý khác</summary><?php action_form('anonymous',['tx_id'=>$row['tx_id']],'Tạo lễ giấu tên'); action_form('ignore',['tx_id'=>$row['tx_id']],'Đánh dấu không thuộc dự án'); ?></details>
<?php elseif ($row['decision']==='underpaid' && $row['donation_id']!==null): ?>
<details><summary>Đối soát USDT thiếu</summary><?php action_form('approve_underpaid',['tx_id'=>$row['tx_id']],'Duyệt theo số thực nhận'); action_form('ignore',['tx_id'=>$row['tx_id']],'Đánh dấu đã xử lý / bỏ qua'); ?></details>
<?php endif ?></td></tr><?php endforeach ?>
<?php elseif ($view === 'logs'): ?>
<tr><th>Lần gọi / thời gian</th><th>Kết quả</th><th>Số giao dịch</th><th>Chi tiết</th></tr>
<?php foreach ($rows as $row): ?><tr><td>#<?=h($row['id'])?><br><?=h($row['created_at'])?></td><td>HTTP <?=h($row['response_code'])?> · <?=h($row['outcome'])?></td><td><?=h($row['transaction_count'])?> · trùng: <?=h($row['duplicate_count'])?></td><td><?=h($row['detail'])?><br><a href="?view=logs&amp;detail=<?=h($row['id'])?>">Xem dữ liệu</a></td></tr><?php endforeach ?>
<?php elseif ($view === 'users'): ?>
<tr><th>Hồ sơ Google</th><th>Tổng đã nhận</th><th>Các lượt gần đây / chặn</th></tr>
<?php foreach ($rows as $row): $level=donor_level_progress((int)$row['total_paid'])['level']; ?>
<tr><td><strong><?=h($row['display_name'])?></strong> · VIP<?=$level?><br><?=h($row['email'])?><br><span class="muted">Tạo tài khoản <?=h($row['created_at'])?> · <?=h($row['donation_count'])?> lượt</span>
<form method="post" class="inline"><?php csrf_field() ?><input type="hidden" name="action" value="block_user"><input type="hidden" name="user_id" value="<?=h($row['id'])?>"><input type="hidden" name="block_type" value="email"><button>Chặn Gmail</button></form></td>
<td><?=number_format((int)$row['total_paid'])?>đ</td><td>
<details><summary>Xem IP và trình duyệt ghi nhận</summary>
<?php foreach ($userDonations[$row['id']] ?? [] as $d): ?><div class="muted">#<?=h($d['id'])?> · <?=h($d['created_at'])?> · <?=h($d['status'])?> · <?=number_format((int)$d['paid_amount'])?>đ
<?php if ($d['ip']): ?> · <?=h(mask_ip_value($d['ip']))?> <form method="post" class="inline"><?php csrf_field() ?><input type="hidden" name="action" value="block_user"><input type="hidden" name="user_id" value="<?=h($row['id'])?>"><input type="hidden" name="block_type" value="ip"><input type="hidden" name="reference_id" value="<?=h($d['id'])?>"><button>Chặn IP</button></form><?php endif ?>
<?php if ($d['device_hash']): ?> · Mã trình duyệt <?=h(substr($d['device_hash'],0,10))?> <form method="post" class="inline"><?php csrf_field() ?><input type="hidden" name="action" value="block_user"><input type="hidden" name="user_id" value="<?=h($row['id'])?>"><input type="hidden" name="block_type" value="device"><input type="hidden" name="reference_id" value="<?=h($d['id'])?>"><button>Chặn trình duyệt</button></form><?php endif ?></div><?php endforeach ?>
</details></td></tr><?php endforeach ?>
<?php if ($blockedRows): ?><tr><td colspan="3"><h3>Danh sách đang chặn</h3>
<?php foreach ($blockedRows as $b): ?><div><?=h(['email'=>'Gmail','ip'=>'IP','device'=>'Trình duyệt'][$b['block_type']])?> · <?=h($b['identifier_hint'])?> · <?=h($b['reason'] ?: 'Không ghi lý do')?> · <?=h($b['created_at'])?>
<?php action_form('unblock_identifier',['block_id'=>$b['id']],'Gỡ chặn'); ?></div><?php endforeach ?></td></tr><?php endif ?>
<?php else: ?>
<tr><th>Thời gian</th><th>Thao tác</th><th>Chi tiết</th><th>IP</th></tr>
<?php foreach ($rows as $row): ?><tr><td><?=h($row['created_at'])?></td><td><?=h($row['action'])?></td><td class="message"><?=h($row['detail'])?></td><td><?=h($row['ip'])?></td></tr><?php endforeach ?>
<?php endif ?>
<?php if (!$rows): ?><tr><td colspan="4">Chưa có bản ghi phù hợp.</td></tr><?php endif ?>
</table></div>
<?php if ($detail): ?><h2>Dữ liệu webhook #<?=h($detail['id'])?></h2><pre><?=h($detail['payload'] ?? 'Không lưu payload cho yêu cầu này.')?></pre><?php endif ?>
<div class="pagination"><?php if ($page>1): ?><a href="?<?=h(http_build_query(['view'=>$view,'filter'=>$filter,'q'=>$search,'page'=>$page-1]))?>">← Trang trước</a><?php endif ?>
<?php if ($offset+30<$total): ?><a href="?<?=h(http_build_query(['view'=>$view,'filter'=>$filter,'q'=>$search,'page'=>$page+1]))?>">Trang sau →</a><?php endif ?></div>
<?php endif ?>
<?php endif ?></main>
<?php if ($loggedIn && in_array($view, ['speech', 'donate'], true)): ?><script src="speech-runtime.js?v=7"></script><script src="admin-voice.js?v=11"></script><?php endif ?>
<?php if ($loggedIn && $view==='speech'): ?><script src="admin-layout.js?v=29"></script><?php endif ?>
<?php if ($loggedIn): ?><script src="ui-tabs.js?v=36"></script><script src="music-admin.js?v=37"></script><?php endif ?>
<?php if ($loggedIn && $view==='donate'): ?><script src="skin-admin.js?v=1"></script><script src="kpi-admin.js?v=1"></script><?php endif ?>
<?php if ($loggedIn && $view==='roulette'): ?><script src="roulette-admin.js?v=1"></script><?php endif ?>
<?php if ($loggedIn && $view==='revenue'): ?><script src="revenue-chart.js?v=35"></script><?php endif ?>
<?php if ($loggedIn && $view==='music'): ?><script src="music-queue-admin.js?v=36"></script><?php endif ?>
<?php if ($loggedIn && $view==='pk'): ?><script src="pk-admin.js?v=2"></script><?php endif ?>
</body></html>
