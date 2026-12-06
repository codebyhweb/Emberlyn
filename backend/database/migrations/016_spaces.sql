-- ============================================================
-- Emberlyn — Phase 16 migration: Spaces (multi-space membership)
-- A user can create/join MULTIPLE spaces. Each space holds exactly
-- 2 members (a couple). create/join now require an authenticated
-- account (both partners register + log in first).
-- ============================================================

USE emberlyn;

-- Couple space: name + a join code. Creator owns it.
CREATE TABLE IF NOT EXISTS spaces (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    name        VARCHAR(120)    NOT NULL,
    code        CHAR(10)        NOT NULL,
    created_by  BIGINT UNSIGNED NOT NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_spaces_uuid (uuid),
    UNIQUE KEY uq_spaces_code (code),
    KEY idx_spaces_created_by (created_by),
    CONSTRAINT fk_spaces_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Membership: a user can belong to many spaces; a space has <= 2 members.
CREATE TABLE IF NOT EXISTS space_members (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    space_id   BIGINT UNSIGNED NOT NULL,
    user_id    BIGINT UNSIGNED NOT NULL,
    joined_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_space_members_space_user (space_id, user_id),
    KEY idx_space_members_user (user_id),
    CONSTRAINT fk_space_members_space FOREIGN KEY (space_id) REFERENCES spaces (id) ON DELETE CASCADE,
    CONSTRAINT fk_space_members_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- The active pair for a space (set once the second member joins).
ALTER TABLE spaces
    ADD COLUMN pair_id BIGINT UNSIGNED NULL AFTER created_by,
    ADD KEY idx_spaces_pair (pair_id),
    ADD CONSTRAINT fk_spaces_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE SET NULL;
