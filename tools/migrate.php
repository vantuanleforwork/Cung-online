<?php
// Run database upgrades from the deployment process, never from a web request.
if (PHP_SAPI !== 'cli') { fwrite(STDERR, "CLI only.\n"); exit(1); }
$config = $argv[1] ?? (__DIR__ . '/../config.php');
if (!is_file($config)) { fwrite(STDERR, "Config file not found: {$config}\n"); exit(1); }
require $config;
$db = db();
$lockName = 'cung_deploy_migration_' . substr(hash('sha256', (string)$db->query('SELECT DATABASE()')->fetchColumn()), 0, 32);
$lock = $db->prepare('SELECT GET_LOCK(?,30)'); $lock->execute([$lockName]);
if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Could not acquire migration lock.');
try {
    $schema = file_get_contents(__DIR__ . '/../schema.sql');
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) as $statement) {
        $statement = trim((string)preg_replace('/^\s*--.*$/m', '', $statement));
        if ($statement === '') continue;
        if (preg_match('/^(CREATE TABLE)(?! IF NOT EXISTS)/i', $statement)) {
            $statement = preg_replace('/^CREATE TABLE/i', 'CREATE TABLE IF NOT EXISTS', $statement, 1);
        }
        if (preg_match('/^(CREATE TABLE IF NOT EXISTS|INSERT IGNORE)/i', $statement)) {
            $db->exec($statement);
        }
    }
    $columns = [
        'donor_users' => [
            'is_test_account' => 'TINYINT NOT NULL DEFAULT 0',
            'level_override' => 'SMALLINT UNSIGNED NULL DEFAULT NULL',
            'token_balance' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
        ],
        'donations' => [
            'claim_token' => 'CHAR(64) NULL',
            'claimed_until' => 'DATETIME NULL',
            'status_token' => 'CHAR(64) NULL UNIQUE',
            'queue_state' => "ENUM('queued','held','skipped') NOT NULL DEFAULT 'queued'",
            'user_id' => 'BIGINT UNSIGNED NULL',
            'device_hash' => 'CHAR(64) NULL',
            'donor_avatar' => 'VARCHAR(2048) NULL',
            'donation_kind' => "VARCHAR(16) NOT NULL DEFAULT 'message'",
            'youtube_id' => 'VARCHAR(11) NULL',
            'music_min_amount' => 'INT NULL',
            'required_amount' => 'INT NOT NULL DEFAULT 0',
            'payment_method' => "VARCHAR(16) NOT NULL DEFAULT 'bank'",
            'provider_payment_id' => 'VARCHAR(64) NULL',
            'selected_voice_id' => 'VARCHAR(160) NULL DEFAULT NULL',
            'voice_name' => 'VARCHAR(80) NULL DEFAULT NULL',
            'selected_effect' => 'VARCHAR(40) NULL DEFAULT NULL',
            'effect_name' => 'VARCHAR(80) NULL DEFAULT NULL',
            'voice_note_path' => 'VARCHAR(255) NULL',
            'voice_note_seconds' => 'SMALLINT UNSIGNED NULL',
            'is_test' => 'TINYINT NOT NULL DEFAULT 0',
            'pk_option_id' => 'BIGINT UNSIGNED NULL',
            'pk_battle_id' => 'BIGINT UNSIGNED NULL',
        ],
        'app_settings' => [
            'speech_enabled' => 'TINYINT NOT NULL DEFAULT 1',
            'speech_template' => "VARCHAR(600) NOT NULL DEFAULT '{name} đã {offering} {amount_words}. {message_clause}'",
            'speech_provider' => "VARCHAR(16) NOT NULL DEFAULT 'browser'",
            'speech_voice' => "VARCHAR(32) NOT NULL DEFAULT 'banmai'",
            'speech_rate' => 'DECIMAL(3,2) NOT NULL DEFAULT 1.00',
            'speech_volume' => 'DECIMAL(3,2) NOT NULL DEFAULT 1.00',
            'display_seconds' => 'INT NOT NULL DEFAULT 8',
            'overlay_x' => 'INT NOT NULL DEFAULT 960',
            'overlay_y' => 'INT NOT NULL DEFAULT 64',
            'overlay_width' => 'INT NOT NULL DEFAULT 760',
            'overlay_font_size' => 'INT NOT NULL DEFAULT 22',
            'eleven_voice_id' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'eleven_model' => "VARCHAR(40) NOT NULL DEFAULT 'eleven_flash_v2_5'",
            'custom_api_url' => "VARCHAR(255) NOT NULL DEFAULT 'https://api.vibi.pro/v1'",
            'custom_api_engine' => "VARCHAR(16) NOT NULL DEFAULT 'elevenlabs'",
            'custom_api_model' => "VARCHAR(100) NOT NULL DEFAULT 'eleven_flash_v2_5'",
            'custom_voice_id' => "VARCHAR(160) NOT NULL DEFAULT ''",
            'tier1_voice_id' => "VARCHAR(160) NOT NULL DEFAULT ''",
            'tier2_voice_id' => "VARCHAR(160) NOT NULL DEFAULT ''",
            'tier3_voice_id' => "VARCHAR(160) NOT NULL DEFAULT ''",
            'speech_schema_version' => 'SMALLINT NOT NULL DEFAULT 0',
        ],
        'donation_settings' => [
            'music_require_approval' => 'TINYINT NOT NULL DEFAULT 1',
            'music_idle_enabled' => 'TINYINT NOT NULL DEFAULT 0',
            'music_idle_message' => "VARCHAR(300) NOT NULL DEFAULT 'Bạn muốn nghe bài gì? Donate phát nhạc để order ngay!'",
            'pk_enabled' => 'TINYINT NOT NULL DEFAULT 0',
            'pk_min' => 'INT NOT NULL DEFAULT 50000',
            'pk_duration' => 'INT NOT NULL DEFAULT 300',
            'pk_x' => 'INT NOT NULL DEFAULT 510',
            'pk_y' => 'INT NOT NULL DEFAULT 70',
            'pk_width' => 'INT NOT NULL DEFAULT 900',
            'pk_height' => 'INT NOT NULL DEFAULT 340',
            'pk_compact_x' => 'INT NOT NULL DEFAULT 700',
            'pk_compact_y' => 'INT NOT NULL DEFAULT 28',
            'pk_compact_width' => 'INT NOT NULL DEFAULT 520',
            'voice_enabled' => 'TINYINT NOT NULL DEFAULT 1',
            'voice_min' => 'INT NOT NULL DEFAULT 50000',
            'voice_max_seconds' => 'INT NOT NULL DEFAULT 15',
            'tier2_effect' => "VARCHAR(40) NOT NULL DEFAULT 'rong'",
            'tier3_effect' => "VARCHAR(40) NOT NULL DEFAULT 'tien_nu'",
            'tier2_effects' => 'TEXT NULL',
            'tier3_effects' => 'TEXT NULL',
        ],
        'music_requests' => [
            'title_retry_at' => 'DATETIME NULL',
            'approved' => 'TINYINT NOT NULL DEFAULT 0',
        ],
        'tts_audio_cache' => [
            'audio_content' => 'MEDIUMBLOB NULL',
            'task_id' => 'VARCHAR(160) NULL',
            'next_poll_at' => 'DATETIME NULL',
        ],
        'bank_accounts' => [
            'label' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'bank_id' => 'VARCHAR(20) NOT NULL',
            'account_no' => 'VARCHAR(64) NOT NULL',
            'account_name' => "VARCHAR(120) NOT NULL DEFAULT ''",
            'pay2s_secret' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'is_active' => 'TINYINT NOT NULL DEFAULT 0',
        ],
    ];
    foreach ($columns as $table => $definitions) {
        if (!$db->query('SHOW TABLES LIKE ' . $db->quote($table))->fetchColumn()) continue;
        $existing = array_column($db->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        foreach ($definitions as $name => $definition) {
            if (!in_array($name, $existing, true)) {
                $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$definition}");
            }
        }
    }
    $indexes = array_column($db->query('SHOW INDEX FROM donations')->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
    if (!in_array('donations_pk_lookup', $indexes, true)) {
        $db->exec('ALTER TABLE donations ADD INDEX donations_pk_lookup (donation_kind, pk_battle_id, pk_option_id)');
    }
    if (!in_array('donations_provider_payment', $indexes, true)) {
        $db->exec('ALTER TABLE donations ADD INDEX donations_provider_payment (provider_payment_id)');
    }
    $fkQuery = $db->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'donations' AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
    $existingFks = $fkQuery ? array_column($fkQuery->fetchAll(PDO::FETCH_ASSOC), 'CONSTRAINT_NAME') : [];
    $foreignKeys = [
        'donations_pk_option' => 'ALTER TABLE donations ADD CONSTRAINT donations_pk_option FOREIGN KEY (pk_option_id) REFERENCES pk_options(id) ON DELETE SET NULL',
        'donations_pk_battle' => 'ALTER TABLE donations ADD CONSTRAINT donations_pk_battle FOREIGN KEY (pk_battle_id) REFERENCES pk_battles(id) ON DELETE SET NULL',
    ];
    foreach ($foreignKeys as $fkName => $ddl) {
        if (!in_array($fkName, $existingFks, true)) {
            try { $db->exec($ddl); }
            catch (PDOException $e) { fwrite(STDERR, "Warning adding FK {$fkName}: " . $e->getMessage() . "\n"); }
        }
    }
    $db->exec('INSERT IGNORE INTO donation_settings(id) VALUES(1)');
    $db->exec('INSERT IGNORE INTO music_state(id) VALUES(1)');
    $db->exec('INSERT IGNORE INTO donation_kpi_state(id) VALUES(1)');
    $db->exec('INSERT IGNORE INTO app_settings(id) VALUES(1)');
    $db->exec('UPDATE app_settings SET speech_schema_version=15 WHERE id=1 AND speech_schema_version<15');
    fwrite(STDOUT, "Database migration completed.\n");
} finally {
    $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
}
