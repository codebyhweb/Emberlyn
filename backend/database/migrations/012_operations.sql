-- ============================================================
-- Emberlyn — Phase 12 migration: User, Couple, Moderation & Support
-- Run against an existing Phase 11 database:
--   mysql -u root -p emberlyn < backend/database/migrations/012_operations.sql
-- ============================================================

-- Extend users: verification + soft-delete.
ALTER TABLE users
    ADD COLUMN is_verified TINYINT(1)  NOT NULL DEFAULT 0 AFTER status,
    ADD COLUMN deleted_at  DATETIME    NULL AFTER is_verified;

-- Extend pairs: admin suspension flag.
ALTER TABLE pairs
    ADD COLUMN admin_suspended          TINYINT(1)  NOT NULL DEFAULT 0 AFTER status,
    ADD COLUMN admin_suspended_at       DATETIME    NULL AFTER admin_suspended,
    ADD COLUMN admin_suspended_reason   VARCHAR(500) NULL AFTER admin_suspended_at;

-- ============================================================
-- Support tickets
-- ============================================================
CREATE TABLE IF NOT EXISTS support_tickets (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid              CHAR(36)        NOT NULL,
    user_id           BIGINT UNSIGNED NOT NULL,
    couple_id         BIGINT UNSIGNED NULL,
    category          VARCHAR(40)     NOT NULL DEFAULT 'account',
    subject           VARCHAR(190)    NOT NULL,
    description       TEXT            NULL,
    priority          ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium',
    status            ENUM('open', 'in_progress', 'waiting_user', 'resolved', 'closed') NOT NULL DEFAULT 'open',
    assigned_admin_id BIGINT UNSIGNED NULL,
    created_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_support_tickets_uuid (uuid),
    KEY idx_tickets_status (status, updated_at),
    KEY idx_tickets_user (user_id, created_at),
    KEY idx_tickets_assigned (assigned_admin_id, status),
    KEY idx_tickets_couple (couple_id),
    CONSTRAINT fk_tickets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_tickets_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE SET NULL,
    CONSTRAINT fk_tickets_admin FOREIGN KEY (assigned_admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS support_ticket_messages (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    ticket_id      BIGINT UNSIGNED NOT NULL,
    sender_type    ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    sender_id      BIGINT UNSIGNED NOT NULL,
    message        TEXT            NOT NULL,
    attachment_url VARCHAR(500)    NULL,
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_support_ticket_messages_uuid (uuid),
    KEY idx_ticket_messages_ticket (ticket_id, id),
    KEY idx_ticket_messages_sender (sender_type, sender_id),
    CONSTRAINT fk_ticket_messages_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Abuse reports + moderation
-- ============================================================
CREATE TABLE IF NOT EXISTS abuse_reports (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid                 CHAR(36)        NOT NULL,
    reporter_user_id     BIGINT UNSIGNED NOT NULL,
    reported_entity_type VARCHAR(50)     NOT NULL,
    reported_entity_id   BIGINT UNSIGNED NOT NULL,
    reason               VARCHAR(50)     NOT NULL DEFAULT 'abuse',
    details              TEXT            NULL,
    status               ENUM('open', 'investigating', 'resolved', 'escalated', 'closed') NOT NULL DEFAULT 'open',
    assigned_admin_id    BIGINT UNSIGNED NULL,
    created_at           TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_abuse_reports_uuid (uuid),
    KEY idx_reports_status (status, created_at),
    KEY idx_reports_entity (reported_entity_type, reported_entity_id),
    KEY idx_reports_reporter (reporter_user_id),
    KEY idx_reports_assigned (assigned_admin_id),
    CONSTRAINT fk_reports_reporter FOREIGN KEY (reporter_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_reports_admin FOREIGN KEY (assigned_admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moderation_actions (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    admin_id    BIGINT UNSIGNED NULL,
    entity_type VARCHAR(50)     NOT NULL,
    entity_id   BIGINT UNSIGNED NOT NULL,
    action      ENUM('approve', 'hide', 'remove', 'flag', 'escalate', 'restore') NOT NULL,
    reason      VARCHAR(500)    NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_moderation_actions_uuid (uuid),
    KEY idx_moderation_entity (entity_type, entity_id, created_at),
    KEY idx_moderation_admin (admin_id),
    KEY idx_moderation_action (action, created_at),
    CONSTRAINT fk_moderation_admin FOREIGN KEY (admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Investigation cases + admin notes
-- ============================================================
CREATE TABLE IF NOT EXISTS investigation_cases (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid                CHAR(36)        NOT NULL,
    case_type           VARCHAR(40)     NOT NULL DEFAULT 'other',
    related_entity_type VARCHAR(50)     NULL,
    related_entity_id   BIGINT UNSIGNED NULL,
    assigned_admin_id   BIGINT UNSIGNED NULL,
    status              ENUM('open', 'investigating', 'resolved', 'archived') NOT NULL DEFAULT 'open',
    created_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_investigation_cases_uuid (uuid),
    KEY idx_cases_status (status, updated_at),
    KEY idx_cases_assigned (assigned_admin_id),
    KEY idx_cases_entity (related_entity_type, related_entity_id),
    CONSTRAINT fk_cases_admin FOREIGN KEY (assigned_admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_notes (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid       CHAR(36)        NOT NULL,
    admin_id   BIGINT UNSIGNED NULL,
    target_type VARCHAR(50)    NOT NULL,
    target_id  BIGINT UNSIGNED NOT NULL,
    note       TEXT            NOT NULL,
    visibility ENUM('internal', 'public') NOT NULL DEFAULT 'internal',
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_notes_uuid (uuid),
    KEY idx_notes_target (target_type, target_id, created_at),
    KEY idx_notes_admin (admin_id),
    CONSTRAINT fk_notes_admin FOREIGN KEY (admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
