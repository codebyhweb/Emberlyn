-- ============================================================
-- Emberlyn — Phase 8 migration: Vault (Private Secure Storage)
-- Run against an existing Phase 7 database:
--   mysql -u root -p emberlyn < backend/database/migrations/008_vault.sql
-- ============================================================

-- Per-user vault PIN hash (bcrypt). Biometrics are NEVER stored server-side.
ALTER TABLE users
    ADD COLUMN vault_pin_hash VARCHAR(255) NULL AFTER status;

-- Extend gamification counters for the vault.
ALTER TABLE couple_stats
    ADD COLUMN vault_items_created INT UNSIGNED NOT NULL DEFAULT 0 AFTER ai_interactions;

CREATE TABLE IF NOT EXISTS vault_keys (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid                CHAR(36)        NOT NULL,
    pair_id             BIGINT UNSIGNED NOT NULL,
    encrypted_master_key TEXT           NOT NULL,
    key_version         INT UNSIGNED    NOT NULL DEFAULT 1,
    created_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vault_keys_uuid (uuid),
    UNIQUE KEY uq_vault_keys_pair (pair_id),
    CONSTRAINT fk_vault_keys_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vault_folders (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    pair_id     BIGINT UNSIGNED NOT NULL,
    name        VARCHAR(190)    NOT NULL,
    description VARCHAR(500)    NULL,
    is_locked   TINYINT(1)      NOT NULL DEFAULT 0,
    created_by  BIGINT UNSIGNED NOT NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vault_folders_uuid (uuid),
    UNIQUE KEY uq_vault_folders_pair_name (pair_id, name),
    KEY idx_vault_folders_pair (pair_id),
    CONSTRAINT fk_vault_folders_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_vault_folders_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vault_items (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid               CHAR(36)        NOT NULL,
    pair_id            BIGINT UNSIGNED NOT NULL,
    user_id            BIGINT UNSIGNED NOT NULL,
    folder_id          BIGINT UNSIGNED NULL,
    title              VARCHAR(190)    NOT NULL,
    description        VARCHAR(1000)   NULL,
    file_type          ENUM('image', 'video', 'audio', 'document', 'note') NOT NULL DEFAULT 'image',
    encrypted_file_path VARCHAR(500)   NOT NULL,
    thumbnail_path     VARCHAR(500)    NULL,
    file_size          BIGINT UNSIGNED NOT NULL DEFAULT 0,
    mime_type          VARCHAR(120)    NOT NULL DEFAULT 'application/octet-stream',
    encryption_iv      CHAR(24)        NOT NULL,
    encryption_tag     CHAR(32)        NOT NULL,
    thumbnail_iv       CHAR(24)        NULL,
    thumbnail_tag      CHAR(32)        NULL,
    is_locked          TINYINT(1)      NOT NULL DEFAULT 0,
    created_at         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vault_items_uuid (uuid),
    KEY idx_vault_items_pair (pair_id, created_at),
    KEY idx_vault_items_pair_folder (pair_id, folder_id),
    KEY idx_vault_items_pair_type (pair_id, file_type),
    KEY idx_vault_items_user (user_id),
    CONSTRAINT fk_vault_items_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_vault_items_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_vault_items_folder FOREIGN KEY (folder_id) REFERENCES vault_folders (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vault_access_logs (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    vault_item_id BIGINT UNSIGNED NULL,
    user_id       BIGINT UNSIGNED NOT NULL,
    action        ENUM('view', 'download', 'upload', 'update', 'delete', 'unlock', 'lock', 'denied') NOT NULL DEFAULT 'view',
    ip_address    VARCHAR(45)     NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vault_access_logs_uuid (uuid),
    KEY idx_vault_logs_item (vault_item_id, created_at),
    KEY idx_vault_logs_user (user_id, created_at),
    KEY idx_vault_logs_pair_lookup (user_id),
    CONSTRAINT fk_vault_logs_item FOREIGN KEY (vault_item_id) REFERENCES vault_items (id) ON DELETE SET NULL,
    CONSTRAINT fk_vault_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
