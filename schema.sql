CREATE TABLE donor_users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_sub VARBINARY(255) NOT NULL UNIQUE,
  email VARCHAR(254) NOT NULL,
  email_hash CHAR(64) NOT NULL,
  display_name VARCHAR(40) NOT NULL,
  google_avatar_url VARCHAR(2048) NOT NULL DEFAULT '',
  custom_avatar_path VARCHAR(255) NULL,
  is_test_account TINYINT NOT NULL DEFAULT 0,
  level_override SMALLINT UNSIGNED NULL DEFAULT NULL,
  token_balance BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX donor_email (email(191))
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE IF NOT EXISTS donor_remember_tokens (
  token_hash CHAR(64) PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  INDEX (expires_at),
  FOREIGN KEY (user_id) REFERENCES donor_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS token_topups (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(16) NOT NULL UNIQUE,
  user_id BIGINT UNSIGNED NOT NULL,
  expected_amount BIGINT UNSIGNED NOT NULL,
  credited_amount BIGINT UNSIGNED NULL,
  status ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  tx_id VARCHAR(64) NULL UNIQUE,
  status_token CHAR(64) NOT NULL UNIQUE,
  ip VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at DATETIME NULL,
  INDEX token_topups_user (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES donor_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS token_ledger (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  delta BIGINT NOT NULL,
  balance_after BIGINT UNSIGNED NOT NULL,
  kind ENUM('topup','donate','admin_adjust') NOT NULL,
  ref_id VARCHAR(64) NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY token_ledger_unique_ref (kind, ref_id),
  INDEX token_ledger_user (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES donor_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_remember_tokens (
  token_hash CHAR(64) PRIMARY KEY,
  expires_at DATETIME NOT NULL,
  INDEX (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS overlay_clients (
  client_id VARCHAR(64) PRIMARY KEY,
  last_seen_at DATETIME NOT NULL,
  INDEX (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS overlay_claims (
  donation_id INT NOT NULL,
  claim_token CHAR(64) NOT NULL,
  client_id VARCHAR(64) NOT NULL,
  delivered_at DATETIME NOT NULL,
  renewed_at DATETIME NOT NULL,
  acked_at DATETIME NULL,
  PRIMARY KEY (donation_id, claim_token, client_id),
  INDEX (donation_id, claim_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS anonymous_qr_limits (
  ip_hash CHAR(64) PRIMARY KEY,
  first_id INT NULL,
  second_id INT NULL,
  cooldown_until DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS donor_skins (
  user_id BIGINT UNSIGNED PRIMARY KEY,
  unlocked_json TEXT NOT NULL,
  active_skin VARCHAR(32) NULL,
  FOREIGN KEY (user_id) REFERENCES donor_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS uploaded_donor_skins (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS removed_donor_skins (
  skin_key VARCHAR(32) PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS donor_skin_order (
  id TINYINT PRIMARY KEY,
  skin_keys TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS uploaded_effects (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  duration_seconds DECIMAL(6,3) NOT NULL DEFAULT 8.000,
  chroma_mode VARCHAR(16) NOT NULL DEFAULT 'none',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS donation_kpi_state (
  id TINYINT PRIMARY KEY,
  target_amount INT UNSIGNED NOT NULL DEFAULT 0,
  collected BIGINT UNSIGNED NOT NULL DEFAULT 0,
  stage_count TINYINT NOT NULL DEFAULT 4,
  stage_images TEXT NULL,
  base_image VARCHAR(100) NULL,
  event_seq BIGINT UNSIGNED NOT NULL DEFAULT 0,
  event_at BIGINT UNSIGNED NULL
) ENGINE=InnoDB;

CREATE TABLE blocked_donors (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  block_type ENUM('email','ip','device') NOT NULL,
  identifier_hash CHAR(64) NOT NULL,
  identifier_hint VARCHAR(100) NOT NULL DEFAULT '',
  reason VARCHAR(255) NOT NULL DEFAULT '',
  created_by VARCHAR(45) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY blocked_identity (block_type,identifier_hash),
  INDEX (created_at)
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE donations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(12) NULL UNIQUE,            -- mã tham chiếu ghi trong nội dung chuyển khoản
  name VARCHAR(40) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  expected_amount INT NOT NULL DEFAULT 0,
  payment_method VARCHAR(16) NOT NULL DEFAULT 'bank',
  paid_amount BIGINT NULL,
  status ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  tx_id VARCHAR(64) NULL UNIQUE,           -- id giao dịch Pay2S, chống xử lý trùng
  provider_payment_id VARCHAR(64) NULL,
  is_test TINYINT NOT NULL DEFAULT 0,
  donation_kind VARCHAR(16) NOT NULL DEFAULT 'message',
  youtube_id VARCHAR(11) NULL,
  music_min_amount INT NULL,
  required_amount INT NOT NULL DEFAULT 0,
  shown TINYINT NOT NULL DEFAULT 0,        -- overlay đã phát chưa
  claim_token CHAR(64) NULL,
  claimed_until DATETIME NULL,
  status_token CHAR(64) NULL UNIQUE,
  queue_state ENUM('queued','held','skipped') NOT NULL DEFAULT 'queued',
  ip VARCHAR(45) NULL,
  user_id BIGINT UNSIGNED NULL,
  device_hash CHAR(64) NULL,
  donor_avatar VARCHAR(2048) NULL,
  selected_voice_id VARCHAR(160) NULL DEFAULT NULL,
  voice_name VARCHAR(80) NULL DEFAULT NULL,
  selected_effect VARCHAR(40) NULL DEFAULT NULL,
  effect_name VARCHAR(80) NULL DEFAULT NULL,
  voice_note_path VARCHAR(255) NULL,
  voice_note_seconds SMALLINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (status, shown),
  INDEX queue_lookup (status, queue_state, shown, id),
  INDEX create_rate (ip, created_at),
  INDEX donor_pending_rate (user_id,status,created_at),
  INDEX device_pending_rate (device_hash,status,created_at),
  INDEX donations_provider_payment (provider_payment_id),
  CONSTRAINT donations_donor_user FOREIGN KEY (user_id) REFERENCES donor_users(id)
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE payment_transactions (
  tx_id VARCHAR(64) PRIMARY KEY,
  paid_amount BIGINT NOT NULL,
  content TEXT NOT NULL,
  donation_id INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  account_number VARCHAR(64) NULL,
  gateway VARCHAR(64) NULL,
  direction VARCHAR(3) NULL,
  decision VARCHAR(24) NOT NULL DEFAULT 'unmatched',
  INDEX (decision, created_at)
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE webhook_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  response_code SMALLINT NOT NULL,
  outcome VARCHAR(24) NOT NULL,
  transaction_count INT NOT NULL DEFAULT 0,
  duplicate_count INT NOT NULL DEFAULT 0,
  detail VARCHAR(255) NOT NULL DEFAULT '',
  payload MEDIUMTEXT NULL
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE app_settings (
  id TINYINT PRIMARY KEY,
  paused TINYINT NOT NULL DEFAULT 0,
  speech_enabled TINYINT NOT NULL DEFAULT 1,
  speech_template VARCHAR(600) NOT NULL DEFAULT '{name} đã {offering} {amount_words}. {message_clause}',
  speech_provider VARCHAR(16) NOT NULL DEFAULT 'browser',
  speech_voice VARCHAR(32) NOT NULL DEFAULT 'banmai',
  speech_rate DECIMAL(3,2) NOT NULL DEFAULT 1.00,
  speech_volume DECIMAL(3,2) NOT NULL DEFAULT 1.00,
  display_seconds INT NOT NULL DEFAULT 8,
  overlay_x INT NOT NULL DEFAULT 960,
  overlay_y INT NOT NULL DEFAULT 64,
  overlay_width INT NOT NULL DEFAULT 760,
  overlay_font_size INT NOT NULL DEFAULT 22,
  eleven_voice_id VARCHAR(80) NOT NULL DEFAULT '',
  eleven_model VARCHAR(40) NOT NULL DEFAULT 'eleven_flash_v2_5',
  custom_api_url VARCHAR(255) NOT NULL DEFAULT 'https://api.vibi.pro/v1',
  custom_api_engine VARCHAR(16) NOT NULL DEFAULT 'elevenlabs',
  custom_api_model VARCHAR(100) NOT NULL DEFAULT 'eleven_flash_v2_5',
  custom_voice_id VARCHAR(160) NOT NULL DEFAULT '',
  tier1_voice_id VARCHAR(160) NOT NULL DEFAULT '',
  tier2_voice_id VARCHAR(160) NOT NULL DEFAULT '',
  tier3_voice_id VARCHAR(160) NOT NULL DEFAULT '',
  speech_schema_version SMALLINT NOT NULL DEFAULT 15
) ENGINE=InnoDB CHARACTER SET utf8mb4;
INSERT IGNORE INTO app_settings(id,paused) VALUES(1,0);

CREATE TABLE IF NOT EXISTS custom_voice_options (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  voice_id VARCHAR(160) NOT NULL,
  tier_min TINYINT NOT NULL DEFAULT 2,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE tts_audio_cache (
  cache_key CHAR(64) PRIMARY KEY,
  state VARCHAR(16) NOT NULL,
  audio_url TEXT NULL,
  audio_content MEDIUMBLOB NULL,
  task_id VARCHAR(160) NULL,
  next_poll_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE tts_credentials (
  provider VARCHAR(16) PRIMARY KEY,
  api_key TEXT NOT NULL
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE admin_audit (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  action VARCHAR(32) NOT NULL,
  detail TEXT NOT NULL,
  ip VARCHAR(45) NOT NULL
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE admin_login_attempts (
  ip_hash CHAR(64) PRIMARY KEY,
  attempts INT NOT NULL DEFAULT 0,
  window_start DATETIME NOT NULL
) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE IF NOT EXISTS donation_settings (
        id TINYINT PRIMARY KEY, message_min INT NOT NULL DEFAULT 10000,
        tier2_min INT NOT NULL DEFAULT 50000, tier3_min INT NOT NULL DEFAULT 200000,
        music_min INT NOT NULL DEFAULT 50000, music_seconds INT NOT NULL DEFAULT 180,
        music_order VARCHAR(16) NOT NULL DEFAULT 'time', music_volume INT NOT NULL DEFAULT 50,
        music_opacity INT NOT NULL DEFAULT 90, music_x INT NOT NULL DEFAULT 48,
        music_y INT NOT NULL DEFAULT 740, music_width INT NOT NULL DEFAULT 360,
        music_height INT NOT NULL DEFAULT 160, music_enabled TINYINT NOT NULL DEFAULT 1,
        music_require_approval TINYINT NOT NULL DEFAULT 1,
        music_idle_enabled TINYINT NOT NULL DEFAULT 0,
        music_idle_message VARCHAR(300) NOT NULL DEFAULT 'Bạn muốn nghe bài gì? Donate phát nhạc để order ngay!',
        pk_enabled TINYINT NOT NULL DEFAULT 0,
        pk_min INT NOT NULL DEFAULT 50000,
        pk_duration INT NOT NULL DEFAULT 300
        ,pk_x INT NOT NULL DEFAULT 510, pk_y INT NOT NULL DEFAULT 70,
        pk_width INT NOT NULL DEFAULT 900, pk_height INT NOT NULL DEFAULT 340,
        pk_compact_x INT NOT NULL DEFAULT 700, pk_compact_y INT NOT NULL DEFAULT 28,
        pk_compact_width INT NOT NULL DEFAULT 520,
        voice_enabled TINYINT NOT NULL DEFAULT 1,
        voice_min INT NOT NULL DEFAULT 50000,
        voice_max_seconds INT NOT NULL DEFAULT 15,
        tier2_effect VARCHAR(40) NOT NULL DEFAULT 'rong',
        tier3_effect VARCHAR(40) NOT NULL DEFAULT 'tien_nu',
        tier2_effects TEXT NULL,
        tier3_effects TEXT NULL
    ) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE IF NOT EXISTS music_requests (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, donation_id INT NULL UNIQUE,
        video_id VARCHAR(11) NOT NULL, state VARCHAR(16) NOT NULL DEFAULT 'waiting',
        position_seconds DECIMAL(10,2) NOT NULL DEFAULT 0, title VARCHAR(200) NOT NULL DEFAULT '',
        title_retry_at DATETIME NULL, approved TINYINT NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX music_waiting(state,id), FOREIGN KEY(donation_id) REFERENCES donations(id) ON DELETE CASCADE
    ) ENGINE=InnoDB CHARACTER SET utf8mb4;

CREATE TABLE IF NOT EXISTS music_state (
        id TINYINT PRIMARY KEY, current_id BIGINT UNSIGNED NULL, paused TINYINT NOT NULL DEFAULT 0,
        owner VARCHAR(64) NOT NULL DEFAULT '', lease_until DATETIME NULL
    ) ENGINE=InnoDB CHARACTER SET utf8mb4;

INSERT IGNORE INTO donation_settings(id) VALUES(1);
INSERT IGNORE INTO music_state(id) VALUES(1);
INSERT IGNORE INTO donation_kpi_state(id) VALUES(1);

CREATE TABLE IF NOT EXISTS roulette_wheels (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  minimum INT NOT NULL,
  options_json TEXT NOT NULL,
  active TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS roulette_spins (
  donation_id INT PRIMARY KEY,
  snapshot TEXT NOT NULL,
  FOREIGN KEY (donation_id) REFERENCES donations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pk_options (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  image_path VARCHAR(255) NOT NULL DEFAULT '',
  active TINYINT NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX pk_options_active (active, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pk_battles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  started_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  status ENUM('active','finished') NOT NULL DEFAULT 'active',
  INDEX pk_battles_state (status, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bank_accounts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(80) NOT NULL DEFAULT '',
  bank_id VARCHAR(20) NOT NULL,
  account_no VARCHAR(64) NOT NULL,
  account_name VARCHAR(120) NOT NULL DEFAULT '',
  pay2s_secret VARCHAR(255) NOT NULL DEFAULT '',
  is_active TINYINT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX bank_accounts_active (is_active, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE donations
  ADD COLUMN pk_option_id BIGINT UNSIGNED NULL,
  ADD COLUMN pk_battle_id BIGINT UNSIGNED NULL,
  ADD INDEX donations_pk_lookup (donation_kind, pk_battle_id, pk_option_id),
  ADD CONSTRAINT donations_pk_option FOREIGN KEY (pk_option_id) REFERENCES pk_options(id) ON DELETE SET NULL,
  ADD CONSTRAINT donations_pk_battle FOREIGN KEY (pk_battle_id) REFERENCES pk_battles(id) ON DELETE SET NULL;
