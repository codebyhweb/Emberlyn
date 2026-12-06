-- ============================================================
-- Emberlyn — Phase 3 migration: Moments & Memory Timeline
-- Run against an existing Phase 2 database:
--   mysql -u root -p emberlyn < backend/database/migrations/003_moments.sql
-- ============================================================

CREATE TABLE IF NOT EXISTS moments (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    pair_id        BIGINT UNSIGNED NOT NULL,
    created_by     BIGINT UNSIGNED NOT NULL,
    title          VARCHAR(120)    NOT NULL DEFAULT '',
    caption        TEXT            NULL,
    memory_date    DATE            NOT NULL,
    location_name  VARCHAR(190)    NULL,
    latitude       DECIMAL(10, 7)  NULL,
    longitude      DECIMAL(10, 7)  NULL,
    privacy_level  ENUM('couple', 'public') NOT NULL DEFAULT 'couple',
    is_milestone   TINYINT(1)      NOT NULL DEFAULT 0,
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_moments_uuid (uuid),
    KEY idx_moments_pair_date (pair_id, memory_date, id),
    KEY idx_moments_pair_created (pair_id, created_at),
    KEY idx_moments_milestone (pair_id, is_milestone),
    CONSTRAINT fk_moments_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_moments_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moment_media (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    moment_id     BIGINT UNSIGNED NOT NULL,
    media_type    ENUM('image', 'video', 'voice') NOT NULL DEFAULT 'image',
    media_url     VARCHAR(500)    NOT NULL,
    thumbnail_url VARCHAR(500)    NULL,
    file_size     BIGINT UNSIGNED NULL,
    duration_ms   INT UNSIGNED    NULL,
    width         INT UNSIGNED    NULL,
    height        INT UNSIGNED    NULL,
    sort_order    INT UNSIGNED    NOT NULL DEFAULT 0,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_moment_media_moment (moment_id, sort_order),
    CONSTRAINT fk_moment_media_moment FOREIGN KEY (moment_id) REFERENCES moments (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moment_reactions (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    moment_id     BIGINT UNSIGNED NOT NULL,
    user_id       BIGINT UNSIGNED NOT NULL,
    reaction_type VARCHAR(16)     NOT NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_moment_reactions (moment_id, user_id),
    KEY idx_moment_reactions_moment (moment_id),
    CONSTRAINT fk_moment_reactions_moment FOREIGN KEY (moment_id) REFERENCES moments (id) ON DELETE CASCADE,
    CONSTRAINT fk_moment_reactions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moment_comments (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid       CHAR(36)        NOT NULL,
    moment_id  BIGINT UNSIGNED NOT NULL,
    user_id    BIGINT UNSIGNED NOT NULL,
    comment    TEXT            NOT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_moment_comments_uuid (uuid),
    KEY idx_moment_comments_moment (moment_id, created_at),
    CONSTRAINT fk_moment_comments_moment FOREIGN KEY (moment_id) REFERENCES moments (id) ON DELETE CASCADE,
    CONSTRAINT fk_moment_comments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moment_collections (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    pair_id     BIGINT UNSIGNED NOT NULL,
    title       VARCHAR(120)    NOT NULL,
    description TEXT            NULL,
    cover_image VARCHAR(500)    NULL,
    created_by  BIGINT UNSIGNED NOT NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_moment_collections_uuid (uuid),
    KEY idx_moment_collections_pair (pair_id),
    CONSTRAINT fk_moment_collections_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_moment_collections_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS collection_items (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    collection_id BIGINT UNSIGNED NOT NULL,
    moment_id     BIGINT UNSIGNED NOT NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_collection_items (collection_id, moment_id),
    KEY idx_collection_items_moment (moment_id),
    CONSTRAINT fk_collection_items_collection FOREIGN KEY (collection_id) REFERENCES moment_collections (id) ON DELETE CASCADE,
    CONSTRAINT fk_collection_items_moment FOREIGN KEY (moment_id) REFERENCES moments (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
