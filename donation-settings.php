<?php
require __DIR__ . '/common.php';
try {
    $db = db();
    $settings = donation_settings($db);
    $wheels = [];
    $pkOptions = [];
    try {
        $rows = $db->query('SELECT id,name,minimum,options_json FROM roulette_wheels WHERE active=1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $wheel) {
            $options = roulette_options($wheel);
            $total = array_sum(array_column($options, 'frequency'));
            if ($total <= 0) continue;
            unset($wheel['options_json']);
            $wheel['options'] = array_map(static fn($option) => [
                'label'=>$option['label'],
                'chance'=>$option['frequency'] / $total
            ], $options);
            $wheels[] = $wheel;
        }
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) != 1146) throw $error;
    }
    try { $pkOptions = pk_options($db); } catch (Throwable $error) { $pkOptions = []; }
    $activeEffects = active_tier_effects($db, $settings);
    $fxCatalog = $activeEffects['catalog'];
    $fx1Key = $activeEffects['tier2_effect'];
    $fx2Key = $activeEffects['tier3_effect'];
    $mapPublicEffect = static fn(string $k): array => [
        'key' => $k,
        'name' => (string)($fxCatalog[$k]['name'] ?? $k),
    ];
    $fx1List = array_values(array_map($mapPublicEffect, $activeEffects['tier2_effects']));
    $fx2List = array_values(array_map($mapPublicEffect, $activeEffects['tier3_effects']));
    $usdtRate = (float)(defined('NOWPAYMENTS_USDT_VND_RATE') && NOWPAYMENTS_USDT_VND_RATE > 0 ? NOWPAYMENTS_USDT_VND_RATE : 26000);
    $usdtMin = (float)(defined('NOWPAYMENTS_MIN_USDT') && NOWPAYMENTS_MIN_USDT > 0 ? NOWPAYMENTS_MIN_USDT : 7.5);
    respond(200, ['message_min'=>(int)$settings['message_min'], 'tier2_min'=>(int)$settings['tier2_min'], 'tier3_min'=>(int)$settings['tier3_min'],
        'tier2_effect'=>$fx1Key, 'tier3_effect'=>$fx2Key,
        'tier2_effect_name'=>$fx1Key === 'none' ? '' : ($fxCatalog[$fx1Key]['name'] ?? ''),
        'tier3_effect_name'=>$fx2Key === 'none' ? '' : ($fxCatalog[$fx2Key]['name'] ?? ''),
        'tier2_effects'=>$fx1List, 'tier3_effects'=>$fx2List,
        'music_min'=>(int)$settings['music_min'], 'music_seconds'=>(int)$settings['music_seconds'], 'music_enabled'=>(bool)$settings['music_enabled'],
        'pk_enabled'=>(bool)$settings['pk_enabled'], 'pk_min'=>(int)$settings['pk_min'], 'pk_duration'=>(int)$settings['pk_duration'], 'pk_x'=>(int)$settings['pk_x'], 'pk_y'=>(int)$settings['pk_y'], 'pk_width'=>(int)$settings['pk_width'], 'pk_height'=>(int)$settings['pk_height'], 'pk_options'=>$pkOptions, 'wheels'=>$wheels,
        'voice_enabled'=>(bool)($settings['voice_enabled'] ?? 1), 'voice_min'=>(int)($settings['voice_min'] ?? 50000), 'voice_max_seconds'=>(int)($settings['voice_max_seconds'] ?? 15),
        'usdt_vnd_rate'=>$usdtRate, 'usdt_min'=>$usdtMin]);
} catch (Throwable $error) { respond(503,['error'=>'Vui lòng đăng nhập admin một lần để hoàn tất cập nhật.']); }
