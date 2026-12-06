-- ============================================================
-- Emberlyn — Phase 9 migration: Notifications & Engagement Engine
-- Run against an existing Phase 8 database:
--   mysql -u root -p emberlyn < backend/database/migrations/009_notifications.sql
-- ============================================================

-- In-app notifications (per user, couple-scoped).
CREATE TABLE IF NOT EXISTS notifications (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    user_id      BIGINT UNSIGNED NOT NULL,
    couple_id    BIGINT UNSIGNED NOT NULL,
    category     ENUM('system', 'emotional', 'activity', 'ai', 'engagement') NOT NULL DEFAULT 'activity',
    type         VARCHAR(50)     NOT NULL DEFAULT 'general',
    title        VARCHAR(190)    NOT NULL,
    message      TEXT            NOT NULL,
    data_payload JSON            NULL,
    is_read      TINYINT(1)      NOT NULL DEFAULT 0,
    read_at      DATETIME        NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notifications_uuid (uuid),
    KEY idx_notifications_user (user_id, created_at),
    KEY idx_notifications_user_read (user_id, is_read),
    KEY idx_notifications_couple (couple_id, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_notifications_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Outbound delivery queue (in-app + push). High-volume table for workers.
CREATE TABLE IF NOT EXISTS notification_queue (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    user_id        BIGINT UNSIGNED NULL,
    couple_id      BIGINT UNSIGNED NOT NULL,
    category       ENUM('system', 'emotional', 'activity', 'ai', 'engagement') NOT NULL DEFAULT 'activity',
    type           VARCHAR(50)     NOT NULL DEFAULT 'general',
    title          VARCHAR(190)    NOT NULL,
    message        TEXT            NOT NULL,
    payload        JSON            NULL,
    channel        ENUM('in_app', 'push', 'email') NOT NULL DEFAULT 'in_app',
    scheduled_time DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status         ENUM('pending', 'processing', 'sent', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
    retry_count    INT UNSIGNED    NOT NULL DEFAULT 0,
    attempts       INT UNSIGNED    NOT NULL DEFAULT 0,
    last_error     TEXT            NULL,
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at   DATETIME        NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notification_queue_uuid (uuid),
    KEY idx_queue_due (status, scheduled_time),
    KEY idx_queue_couple (couple_id),
    KEY idx_queue_user (user_id),
    CONSTRAINT fk_queue_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_queue_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Event-driven rules (seeded below with sensible defaults).
CREATE TABLE IF NOT EXISTS notification_rules (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    event_type    VARCHAR(80)     NOT NULL,
    condition_json JSON           NULL,
    action_type   VARCHAR(50)     NOT NULL DEFAULT 'notify',
    template_id   VARCHAR(80)     NULL,
    category      ENUM('system', 'emotional', 'activity', 'ai', 'engagement') NOT NULL DEFAULT 'activity',
    channel       ENUM('in_app', 'push', 'email') NOT NULL DEFAULT 'in_app',
    priority      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    enabled       TINYINT(1)      NOT NULL DEFAULT 1,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notification_rules_uuid (uuid),
    KEY idx_rules_event (event_type, enabled),
    KEY idx_rules_enabled (enabled)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Engagement streaks (chat/mood/memory/task/engagement).
CREATE TABLE IF NOT EXISTS engagement_streaks (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    couple_id        BIGINT UNSIGNED NOT NULL,
    streak_type      ENUM('chat', 'mood', 'memory', 'task', 'engagement') NOT NULL,
    current_streak   INT UNSIGNED    NOT NULL DEFAULT 0,
    longest_streak   INT UNSIGNED    NOT NULL DEFAULT 0,
    last_activity_date DATE          NULL,
    last_milestone   INT UNSIGNED    NOT NULL DEFAULT 0,
    created_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_engagement_streaks (couple_id, streak_type),
    CONSTRAINT fk_engagement_streaks_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Event bus log (high-volume; prune periodically).
CREATE TABLE IF NOT EXISTS engagement_events_log (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    event_type  VARCHAR(80)     NOT NULL,
    user_id     BIGINT UNSIGNED NULL,
    couple_id   BIGINT UNSIGNED NULL,
    metadata    JSON            NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_engagement_events_log_uuid (uuid),
    KEY idx_events_couple (couple_id, created_at),
    KEY idx_events_type (event_type, created_at),
    KEY idx_events_user (user_id, created_at),
    CONSTRAINT fk_events_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_events_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Push device tokens (FCM-ready).
CREATE TABLE IF NOT EXISTS device_tokens (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    user_id      BIGINT UNSIGNED NOT NULL,
    device_token VARCHAR(255)    NOT NULL,
    platform     ENUM('ios', 'android') NOT NULL DEFAULT 'android',
    is_active    TINYINT(1)      NOT NULL DEFAULT 1,
    last_used_at DATETIME        NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_device_tokens_uuid (uuid),
    UNIQUE KEY uq_device_tokens_user_token (user_id, device_token),
    KEY idx_device_tokens_active (is_active),
    CONSTRAINT fk_device_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Per-user notification preferences.
CREATE TABLE IF NOT EXISTS notification_preferences (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid       CHAR(36)        NOT NULL,
    user_id    BIGINT UNSIGNED NOT NULL,
    couple_id  BIGINT UNSIGNED NOT NULL,
    category   ENUM('system', 'emotional', 'activity', 'ai', 'engagement') NOT NULL,
    channel    ENUM('in_app', 'push', 'email') NOT NULL DEFAULT 'in_app',
    enabled    TINYINT(1)      NOT NULL DEFAULT 1,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notification_preferences (user_id, category, channel),
    CONSTRAINT fk_prefs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_prefs_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- User-scheduled reminders (checkins, memories, bills, anniversaries, custom).
CREATE TABLE IF NOT EXISTS scheduled_reminders (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    couple_id     BIGINT UNSIGNED NOT NULL,
    created_by    BIGINT UNSIGNED NOT NULL,
    reminder_type ENUM('checkin', 'memory', 'task', 'bill', 'anniversary', 'custom') NOT NULL DEFAULT 'custom',
    title         VARCHAR(190)    NOT NULL,
    message       TEXT            NULL,
    scheduled_at  DATETIME        NOT NULL,
    recurrence    VARCHAR(120)    NULL,
    is_active     TINYINT(1)      NOT NULL DEFAULT 1,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_scheduled_reminders_uuid (uuid),
    KEY idx_reminders_due (is_active, scheduled_at),
    KEY idx_reminders_couple (couple_id),
    CONSTRAINT fk_reminders_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_reminders_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Seed default engagement rules (event-driven triggers).
-- ============================================================
INSERT INTO notification_rules (uuid, event_type, condition_json, action_type, template_id, category, channel, priority, enabled) VALUES
(UUID(), 'mood_updated', '{"mood": ["sad","angry","stressed","lonely","anxious","frustrated"]}', 'notify', 'mood_support', 'emotional', 'in_app', 10, 1),
(UUID(), 'task_completed', NULL, 'notify', 'task_completed', 'activity', 'in_app', 5, 1),
(UUID(), 'memory_created', NULL, 'notify', 'partner_memory', 'emotional', 'in_app', 5, 1),
(UUID(), 'expense_added', NULL, 'notify', 'expense_added', 'activity', 'in_app', 3, 1);
