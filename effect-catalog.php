<?php
const EFFECT_UPLOAD_MAX_BYTES = 25 * 1024 * 1024;
const EFFECT_SELECTION_FALLBACK_FILE = 'uploads/tier-effects.json';

function builtin_effect_catalog(): array {
    return [
        'rong' => [
            'key' => 'rong',
            'name' => 'Hỏa Long',
            'src' => 'assets/cinematic-v026/rong.mp4?v=26',
            'preview_src' => 'assets/cinematic-v026/rong.mp4?v=26',
            'seconds' => 4.757,
            'audio' => 'embedded',
            'blueScreen' => true,
            'builtin' => true,
            'desc' => 'Rồng lửa giáng lâm · Tách nền xanh dương',
        ],
        'tien_nu' => [
            'key' => 'tien_nu',
            'name' => 'Tiên nữ',
            'src' => 'assets/cinematic-v026/gai.mp4?v=26',
            'preview_src' => 'assets/cinematic-v026/gai.mp4?v=26',
            'seconds' => 9.963,
            'audio' => 'embedded',
            'blueScreen' => true,
            'builtin' => true,
            'desc' => 'Tiên nữ giáng trần · Tách nền xanh dương',
        ],
        'rasengan' => [
            'key' => 'rasengan',
            'name' => 'Rasengan',
            'src' => 'assets/cinematic-v026/rasengan.mp4?v=27',
            'preview_src' => 'assets/cinematic-v026/rasengan.mp4?v=27',
            'seconds' => 7.175,
            'audio' => 'embedded',
            'blueScreen' => 'slate',
            'builtin' => true,
            'desc' => 'Naruto phân thân tụ Rasengan · Tách nền xanh studio',
        ],
    ];
}

function effect_chroma_label($blueScreen): string {
    if ($blueScreen === 'slate') return 'Tách nền xanh studio';
    if ($blueScreen === true || $blueScreen === 'classic') return 'Tách nền xanh dương';
    return 'Giữ nguyên khung hình';
}

function effect_catalog(?PDO $db = null): array {
    $catalog = builtin_effect_catalog();
    try {
        $pdo = $db ?? db();
        $rows = $pdo->query('SELECT id, name, duration_seconds, chroma_mode FROM uploaded_effects ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $key = 'fx-' . (int)$row['id'];
            $rel = 'uploads/effects/' . $key . '.mp4';
            $full = __DIR__ . '/' . $rel;
            if (!is_file($full)) continue;
            $ver = (int)@filemtime($full) ?: 1;
            $mode = (string)($row['chroma_mode'] ?? 'none');
            $blueScreen = $mode === 'slate' ? 'slate' : ($mode === 'classic' ? true : false);
            $seconds = max(0.5, min(30.0, round((float)($row['duration_seconds'] ?? 8.0), 3)));
            $catalog[$key] = [
                'key' => $key,
                'name' => (string)$row['name'],
                'src' => $rel . '?v=' . $ver,
                'preview_src' => $rel . '?v=' . $ver,
                'seconds' => $seconds,
                'audio' => 'embedded',
                'blueScreen' => $blueScreen,
                'builtin' => false,
                'desc' => 'Video tải lên · ' . effect_chroma_label($blueScreen),
            ];
        }
    } catch (Throwable $ignore) {
        // Table uploaded_effects may not exist before running tools/migrate.php.
    }
    return $catalog;
}

function read_fallback_tier_effects(): array {
    $path = __DIR__ . '/' . EFFECT_SELECTION_FALLBACK_FILE;
    if (!is_file($path)) return [];
    $raw = @file_get_contents($path, false, null, 0, 512);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($decoded) ? $decoded : [];
}

function write_fallback_tier_effects(string $tier2Effect, string $tier3Effect): void {
    $destination = __DIR__ . '/' . EFFECT_SELECTION_FALLBACK_FILE;
    $directory = dirname($destination);
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) return;
    if (!is_writable($directory)) return;
    $temporary = @tempnam($directory, 'tier-fx-');
    if ($temporary === false) return;
    try {
        $contents = json_encode(['tier2_effect' => $tier2Effect, 'tier3_effect' => $tier3Effect], JSON_UNESCAPED_UNICODE);
        if (is_string($contents) && @file_put_contents($temporary, $contents) === strlen($contents)) {
            @chmod($temporary, 0644);
            @rename($temporary, $destination);
        }
    } finally {
        if (is_file($temporary)) @unlink($temporary);
    }
}

function normalize_effect_choice($choice, array $catalog, string $fallback): string {
    $key = is_string($choice) ? trim($choice) : '';
    if ($key === 'none') return 'none';
    if ($key !== '' && isset($catalog[$key])) return $key;
    return isset($catalog[$fallback]) ? $fallback : 'rong';
}

function active_tier_effects(?PDO $db = null, ?array $donateSettings = null): array {
    $pdo = $db;
    if ($pdo === null) {
        try { $pdo = db(); } catch (Throwable $ignore) { $pdo = null; }
    }
    $catalog = effect_catalog($pdo);
    $settings = $donateSettings ?? ($pdo ? donation_settings($pdo) : []);
    $fallbackFile = read_fallback_tier_effects();
    $raw2 = $settings['tier2_effect'] ?? $fallbackFile['tier2_effect'] ?? 'rong';
    $raw3 = $settings['tier3_effect'] ?? $fallbackFile['tier3_effect'] ?? 'tien_nu';
    return [
        'tier2_effect' => normalize_effect_choice($raw2, $catalog, 'rong'),
        'tier3_effect' => normalize_effect_choice($raw3, $catalog, 'tien_nu'),
        'catalog' => $catalog,
    ];
}

function public_effect_payload(array $spec): array {
    return [
        'key' => $spec['key'],
        'name' => $spec['name'],
        'src' => $spec['src'],
        'seconds' => $spec['seconds'],
        'audio' => $spec['audio'],
        'blueScreen' => $spec['blueScreen'],
    ];
}

function resolve_tier_effect(?PDO $db, int $tier, ?array $donateSettings = null, ?string $overrideKey = null): ?array {
    $override = is_string($overrideKey) ? trim($overrideKey) : '';
    if ($override !== '') {
        $active = active_tier_effects($db, $donateSettings);
        if ($override === 'none') return ['key' => 'none', 'name' => 'Tắt hiệu ứng', 'disabled' => true];
        if (isset($active['catalog'][$override])) return public_effect_payload($active['catalog'][$override]);
    }
    if ($tier < 2) return null;
    $active = active_tier_effects($db, $donateSettings);
    $choice = $tier === 3 ? $active['tier3_effect'] : $active['tier2_effect'];
    if ($choice === 'none') return ['key' => 'none', 'name' => 'Tắt hiệu ứng', 'disabled' => true];
    return isset($active['catalog'][$choice]) ? public_effect_payload($active['catalog'][$choice]) : null;
}

function save_tier_effects(PDO $db, $tier2Input, $tier3Input): void {
    $catalog = effect_catalog($db);
    $t2 = is_string($tier2Input) ? trim($tier2Input) : '';
    $t3 = is_string($tier3Input) ? trim($tier3Input) : '';
    if ($t2 !== 'none' && !isset($catalog[$t2])) throw new InvalidArgumentException('Hiệu ứng Mốc 1 không tồn tại trong kho.');
    if ($t3 !== 'none' && !isset($catalog[$t3])) throw new InvalidArgumentException('Hiệu ứng Mốc 2 không tồn tại trong kho.');

    $cols = array_column($db->query('SHOW COLUMNS FROM donation_settings')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (in_array('tier2_effect', $cols, true) && in_array('tier3_effect', $cols, true)) {
        $db->prepare('UPDATE donation_settings SET tier2_effect=?, tier3_effect=? WHERE id=1')->execute([$t2, $t3]);
    }
    write_fallback_tier_effects($t2, $t3);
    $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
        'save_tier_effects',
        json_encode(['tier2_effect' => $t2, 'tier3_effect' => $t3], JSON_UNESCAPED_UNICODE),
        $_SERVER['REMOTE_ADDR'] ?? '',
    ]);
}

function parse_mp4_duration_seconds(string $data): ?float {
    $len = strlen($data);
    if ($len < 32) return null;
    $hasFtyp = false;
    $duration = null;

    $walk = static function (int $start, int $end, int $depth) use (&$walk, $data, &$hasFtyp, &$duration): void {
        if ($depth > 6) return;
        $pos = $start;
        while ($pos + 8 <= $end) {
            $hdr = unpack('Nsize/a4type', substr($data, $pos, 8));
            if (!$hdr) break;
            $size = (int)$hdr['size'];
            $type = (string)$hdr['type'];
            $headLen = 8;
            if ($size === 1) {
                if ($pos + 16 > $end) break;
                $hiLo = unpack('Nhi/Nlo', substr($data, $pos + 8, 8));
                $size = ((int)$hiLo['hi'] << 32) | (int)$hiLo['lo'];
                $headLen = 16;
            } elseif ($size === 0) {
                $size = $end - $pos;
            }
            if ($size < $headLen || $pos + $size > $end) break;

            if ($type === 'ftyp') {
                $hasFtyp = true;
            } elseif ($type === 'mvhd') {
                $body = $pos + $headLen;
                if ($body + 20 <= $pos + $size) {
                    $ver = ord($data[$body]);
                    if ($ver === 0 && $body + 20 <= $pos + $size) {
                        $m = unpack('Nscale/Ndur', substr($data, $body + 12, 8));
                        if (!empty($m['scale'])) $duration = (float)$m['dur'] / (float)$m['scale'];
                    } elseif ($ver === 1 && $body + 32 <= $pos + $size) {
                        $scale = unpack('Nscale', substr($data, $body + 20, 4))['scale'] ?? 0;
                        $durParts = unpack('Nhi/Nlo', substr($data, $body + 24, 8));
                        $dur = ((int)$durParts['hi'] << 32) | (int)$durParts['lo'];
                        if ($scale > 0) $duration = (float)$dur / (float)$scale;
                    }
                }
            } elseif (in_array($type, ['moov', 'trak', 'mdia'], true)) {
                $walk($pos + $headLen, $pos + $size, $depth + 1);
            }
            $pos += $size;
        }
    };

    $walk(0, $len, 0);
    if (!$hasFtyp || $duration === null || $duration <= 0) return null;
    return $duration;
}

function upload_effect_video(PDO $db, $nameInput, array $file, $chromaInput = 'none'): string {
    $name = is_string($nameInput) ? clean($nameInput, 80) : '';
    if ($name === '') throw new InvalidArgumentException('Hãy nhập tên hiệu ứng.');
    $chroma = is_string($chromaInput) && in_array($chromaInput, ['none', 'classic', 'slate'], true) ? $chromaInput : 'none';

    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new InvalidArgumentException('Video vượt giới hạn tải lên của hosting (tối đa 25 MB).');
    }
    if ($err === UPLOAD_ERR_NO_FILE) throw new InvalidArgumentException('Hãy chọn tệp video MP4.');
    if ($err !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Tệp video tải lên chưa hoàn tất. Hãy thử lại.');

    $tmp = $file['tmp_name'] ?? '';
    if (!is_string($tmp) || !is_uploaded_file($tmp)) throw new RuntimeException('Không đọc được tệp video tải lên.');
    $size = @filesize($tmp);
    if ($size === false || $size < 256 || $size > EFFECT_UPLOAD_MAX_BYTES) {
        throw new InvalidArgumentException('Chỉ nhận tệp video MP4 tối đa 25 MB.');
    }

    $bytes = @file_get_contents($tmp, false, null, 0, EFFECT_UPLOAD_MAX_BYTES + 1);
    if (!is_string($bytes) || strlen($bytes) > EFFECT_UPLOAD_MAX_BYTES) {
        throw new InvalidArgumentException('Không đọc được dữ liệu MP4 hợp lệ.');
    }
    $duration = parse_mp4_duration_seconds($bytes);
    unset($bytes);
    if ($duration === null) throw new InvalidArgumentException('Chỉ nhận định dạng video MP4 chuẩn (H.264/AAC).');
    if ($duration < 0.5 || $duration > 30.5) {
        throw new InvalidArgumentException('Thời lượng video hiệu ứng phải từ 0.5 đến 30 giây.');
    }

    require_schema($db, ['uploaded_effects' => ['id', 'name', 'duration_seconds', 'chroma_mode']]);
    $dir = __DIR__ . '/uploads/effects';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Không tạo được thư mục lưu hiệu ứng.');
    }

    $destPath = null;
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('INSERT INTO uploaded_effects(name, duration_seconds, chroma_mode) VALUES(?,?,?)');
        $stmt->execute([$name, round(min(30.0, $duration), 3), $chroma]);
        $id = (int)$db->lastInsertId();
        $key = 'fx-' . $id;
        $destPath = $dir . '/' . $key . '.mp4';
        if (!@move_uploaded_file($tmp, $destPath) || !@chmod($destPath, 0644)) {
            throw new RuntimeException('Không lưu được video vào thư mục uploads/effects.');
        }
        $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
            'upload_effect_video',
            json_encode(['key' => $key, 'name' => $name, 'seconds' => round($duration, 3), 'chroma' => $chroma], JSON_UNESCAPED_UNICODE),
            $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
        $db->commit();
        return $key;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($destPath !== null && is_file($destPath)) @unlink($destPath);
        throw $e;
    }
}

function remove_effect_video(PDO $db, string $key): void {
    if (isset(builtin_effect_catalog()[$key])) {
        throw new InvalidArgumentException('Hiệu ứng mặc định của hệ thống không thể xóa khỏi kho.');
    }
    if (!preg_match('/^fx-([1-9][0-9]*)$/D', $key, $m)) {
        throw new InvalidArgumentException('Mã hiệu ứng không hợp lệ.');
    }
    $id = (int)$m[1];
    require_schema($db, ['uploaded_effects' => ['id']]);
    $del = $db->prepare('DELETE FROM uploaded_effects WHERE id=?');
    $del->execute([$id]);
    if (!$del->rowCount()) throw new InvalidArgumentException('Hiệu ứng này không còn trong kho.');

    $file = __DIR__ . '/uploads/effects/' . $key . '.mp4';
    if (is_file($file)) @unlink($file);

    $active = active_tier_effects($db);
    $t2 = $active['tier2_effect'] === $key ? 'rong' : $active['tier2_effect'];
    $t3 = $active['tier3_effect'] === $key ? 'tien_nu' : $active['tier3_effect'];
    save_tier_effects($db, $t2, $t3);
}
