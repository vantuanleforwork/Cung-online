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
    $raw = @file_get_contents($path, false, null, 0, 8192);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($decoded) ? $decoded : [];
}

function write_fallback_tier_effects(array $tier2Effects, array $tier3Effects): void {
    $destination = __DIR__ . '/' . EFFECT_SELECTION_FALLBACK_FILE;
    $directory = dirname($destination);
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) return;
    if (!is_writable($directory)) return;
    $temporary = @tempnam($directory, 'tier-fx-');
    if ($temporary === false) return;
    $t2 = array_values($tier2Effects);
    $t3 = array_values($tier3Effects);
    try {
        $contents = json_encode([
            'tier2_effects' => $t2,
            'tier3_effects' => $t3,
            'tier2_effect' => $t2[0] ?? 'none',
            'tier3_effect' => $t3[0] ?? 'none',
        ], JSON_UNESCAPED_UNICODE);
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

function normalize_effect_list($raw, array $catalog, string $fallback): array {
    if (is_string($raw)) {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return isset($catalog[$fallback]) ? [$fallback] : [];
        }
        if ($trimmed === 'none') return [];
        if ($trimmed[0] === '[') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) $raw = $decoded;
        } else {
            return isset($catalog[$trimmed]) ? [$trimmed] : (isset($catalog[$fallback]) ? [$fallback] : []);
        }
    }
    if (is_array($raw)) {
        if ($raw === []) return [];
        $hadNonNone = false;
        $valid = [];
        foreach ($raw as $item) {
            if (!is_string($item)) continue;
            $key = trim($item);
            if ($key === '' || $key === 'none') continue;
            $hadNonNone = true;
            if (isset($catalog[$key]) && !in_array($key, $valid, true)) {
                $valid[] = $key;
            }
        }
        if ($valid) return $valid;
        if (!$hadNonNone) return [];
        return isset($catalog[$fallback]) ? [$fallback] : [];
    }
    return isset($catalog[$fallback]) ? [$fallback] : [];
}

function active_tier_effects(?PDO $db = null, ?array $donateSettings = null): array {
    $pdo = $db;
    if ($pdo === null) {
        try { $pdo = db(); } catch (Throwable $ignore) { $pdo = null; }
    }
    $catalog = effect_catalog($pdo);
    $settings = $donateSettings ?? ($pdo ? donation_settings($pdo) : []);
    $fallbackFile = read_fallback_tier_effects();

    $hasDbList2 = isset($settings['tier2_effects']) && is_string($settings['tier2_effects']) && trim($settings['tier2_effects']) !== '';
    $hasDbList3 = isset($settings['tier3_effects']) && is_string($settings['tier3_effects']) && trim($settings['tier3_effects']) !== '';

    $raw2 = $hasDbList2 ? $settings['tier2_effects']
        : (isset($fallbackFile['tier2_effects']) && is_array($fallbackFile['tier2_effects'])
            ? $fallbackFile['tier2_effects']
            : ($settings['tier2_effect'] ?? $fallbackFile['tier2_effect'] ?? 'rong'));
    $raw3 = $hasDbList3 ? $settings['tier3_effects']
        : (isset($fallbackFile['tier3_effects']) && is_array($fallbackFile['tier3_effects'])
            ? $fallbackFile['tier3_effects']
            : ($settings['tier3_effect'] ?? $fallbackFile['tier3_effect'] ?? 'tien_nu'));

    $list2 = normalize_effect_list($raw2, $catalog, 'rong');
    $list3 = normalize_effect_list($raw3, $catalog, 'tien_nu');

    return [
        'tier2_effects' => $list2,
        'tier3_effects' => $list3,
        'tier2_effect' => $list2[0] ?? 'none',
        'tier3_effect' => $list3[0] ?? 'none',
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

function resolve_tier_effect(?PDO $db, int $tier, ?array $donateSettings = null, ?string $overrideKey = null, ?string $donorChoice = null, ?string $seed = null): ?array {
    $override = is_string($overrideKey) ? trim($overrideKey) : '';
    if ($override !== '') {
        $active = active_tier_effects($db, $donateSettings);
        if ($override === 'none') return ['key' => 'none', 'name' => 'Tắt hiệu ứng', 'disabled' => true];
        if (isset($active['catalog'][$override])) return public_effect_payload($active['catalog'][$override]);
    }
    if ($tier < 2) return null;
    $active = active_tier_effects($db, $donateSettings);
    $pool = $tier === 3 ? $active['tier3_effects'] : $active['tier2_effects'];
    if (!$pool) return ['key' => 'none', 'name' => 'Tắt hiệu ứng', 'disabled' => true];
    $picked = is_string($donorChoice) ? trim($donorChoice) : '';
    if ($picked !== '' && in_array($picked, $pool, true) && isset($active['catalog'][$picked])) {
        return public_effect_payload($active['catalog'][$picked]);
    }
    if (is_string($seed) && $seed !== '') {
        $idx = (int)(hexdec(substr(hash('sha256', $seed . ':effect'), 0, 8)) % count($pool));
        $choice = $pool[$idx];
    } else {
        $choice = $pool[random_int(0, count($pool) - 1)];
    }
    return isset($active['catalog'][$choice]) ? public_effect_payload($active['catalog'][$choice]) : null;
}

function validate_tier_effect_submission($input, array $catalog, string $tierLabel): array {
    if ($input === null || $input === '' || $input === 'none') return [];
    if (is_string($input)) {
        $trimmed = trim($input);
        if ($trimmed === '' || $trimmed === 'none') return [];
        if ($trimmed[0] === '[') {
            $decoded = json_decode($trimmed, true);
            if (!is_array($decoded)) throw new InvalidArgumentException("Danh sách hiệu ứng {$tierLabel} không hợp lệ.");
            $input = $decoded;
        } else {
            $input = [$trimmed];
        }
    }
    if (!is_array($input)) throw new InvalidArgumentException("Danh sách hiệu ứng {$tierLabel} không hợp lệ.");
    $valid = [];
    foreach ($input as $item) {
        if (!is_string($item)) throw new InvalidArgumentException("Hiệu ứng {$tierLabel} không hợp lệ.");
        $key = trim($item);
        if ($key === '' || $key === 'none') continue;
        if (!isset($catalog[$key])) throw new InvalidArgumentException("Hiệu ứng {$tierLabel} không tồn tại trong kho.");
        if (!in_array($key, $valid, true)) $valid[] = $key;
    }
    return $valid;
}

function save_tier_effects(PDO $db, $tier2Input, $tier3Input): void {
    $catalog = effect_catalog($db);
    $t2List = validate_tier_effect_submission($tier2Input, $catalog, 'Mốc 1');
    $t3List = validate_tier_effect_submission($tier3Input, $catalog, 'Mốc 2');
    $t2Primary = $t2List[0] ?? 'none';
    $t3Primary = $t3List[0] ?? 'none';
    $t2Json = json_encode($t2List, JSON_UNESCAPED_UNICODE);
    $t3Json = json_encode($t3List, JSON_UNESCAPED_UNICODE);

    $cols = array_column($db->query('SHOW COLUMNS FROM donation_settings')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    $updates = [];
    $params = [];
    if (in_array('tier2_effect', $cols, true) && in_array('tier3_effect', $cols, true)) {
        $updates[] = 'tier2_effect=?';
        $updates[] = 'tier3_effect=?';
        $params[] = $t2Primary;
        $params[] = $t3Primary;
    }
    if (in_array('tier2_effects', $cols, true) && in_array('tier3_effects', $cols, true)) {
        $updates[] = 'tier2_effects=?';
        $updates[] = 'tier3_effects=?';
        $params[] = $t2Json;
        $params[] = $t3Json;
    }
    if ($updates) {
        $db->prepare('UPDATE donation_settings SET ' . implode(', ', $updates) . ' WHERE id=1')->execute($params);
    }
    write_fallback_tier_effects($t2List, $t3List);
    $db->prepare('INSERT INTO admin_audit(action,detail,ip) VALUES(?,?,?)')->execute([
        'save_tier_effects',
        json_encode(['tier2_effects' => $t2List, 'tier3_effects' => $t3List], JSON_UNESCAPED_UNICODE),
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
    $had2 = in_array($key, $active['tier2_effects'], true);
    $had3 = in_array($key, $active['tier3_effects'], true);
    $t2 = array_values(array_filter($active['tier2_effects'], static fn(string $k): bool => $k !== $key));
    $t3 = array_values(array_filter($active['tier3_effects'], static fn(string $k): bool => $k !== $key));
    if ($had2 && !$t2) $t2 = ['rong'];
    if ($had3 && !$t3) $t3 = ['tien_nu'];
    save_tier_effects($db, $t2, $t3);
}
