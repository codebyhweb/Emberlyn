-- ============================================================
-- Emberlyn — consolidated full-schema migration (Phases 1-15)
-- Builds the entire database from scratch. Run once on fresh MySQL 8:
--   mysql -u root -p  <  backend/database/install.sql
-- ============================================================
-- NOTE: schema.sql is the consolidated Phase 1-6 schema (all columns
-- folded in). Migrations 007-015 are appended in order below.
-- ============================================================
-- ============================================================
-- Emberlyn — Phase 1 schema (MySQL 8.0+)
-- Core system: users, pairs, pair_requests, sessions, rate_limits
-- ============================================================

CREATE DATABASE IF NOT EXISTS emberlyn
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE emberlyn;

-- ------------------------------------------------------------
-- Users
-- ------------------------------------------------------------
CREATE TABLE users (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    name          VARCHAR(120)    NOT NULL,
    email         VARCHAR(190)    NOT NULL,
    password_hash VARCHAR(255)    NOT NULL,
    invite_code   CHAR(10)        NOT NULL,
    status        ENUM('active', 'banned') NOT NULL DEFAULT 'active',
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_uuid (uuid),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_invite_code (invite_code),
    KEY idx_users_status (status)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Pairs (one-to-one relationship binding)
-- ------------------------------------------------------------
CREATE TABLE pairs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    user_a_id   BIGINT UNSIGNED NOT NULL,
    user_b_id   BIGINT UNSIGNED NOT NULL,
    status      ENUM('pending', 'accepted', 'rejected', 'ended') NOT NULL DEFAULT 'pending',
    paired_at   DATETIME        NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pairs_uuid (uuid),
    UNIQUE KEY uq_pairs_user_a (user_a_id),
    UNIQUE KEY uq_pairs_user_b (user_b_id),
    CONSTRAINT chk_pairs_distinct CHECK (user_a_id <> user_b_id),
    CONSTRAINT fk_pairs_user_a FOREIGN KEY (user_a_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_pairs_user_b FOREIGN KEY (user_b_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Pair requests (invite-code pairing flow)
-- ------------------------------------------------------------
CREATE TABLE pair_requests (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    from_user_id BIGINT UNSIGNED NOT NULL,
    to_user_id   BIGINT UNSIGNED NOT NULL,
    status       ENUM('pending', 'accepted', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pair_requests_uuid (uuid),
    KEY idx_pair_requests_to_status (to_user_id, status),
    KEY idx_pair_requests_from_to (from_user_id, to_user_id),
    CONSTRAINT chk_pair_requests_distinct CHECK (from_user_id <> to_user_id),
    CONSTRAINT fk_pair_requests_from FOREIGN KEY (from_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_pair_requests_to FOREIGN KEY (to_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Sessions (JWT tracking / revocation)
-- ------------------------------------------------------------
CREATE TABLE sessions (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    jti         CHAR(32)        NOT NULL,
    token_hash  CHAR(64)        NOT NULL,
    device_info VARCHAR(255)    NULL,
    ip_address  VARCHAR(45)     NULL,
    expires_at  DATETIME        NOT NULL,
    revoked     TINYINT(1)      NOT NULL DEFAULT 0,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sessions_jti (jti),
    KEY idx_sessions_user (user_id),
    KEY idx_sessions_expires (expires_at),
    CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Rate limits (fixed-window)
-- ------------------------------------------------------------
CREATE TABLE rate_limits (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    identifier        VARCHAR(190)    NOT NULL,
    route             VARCHAR(190)    NOT NULL,
    hit_count         INT UNSIGNED    NOT NULL DEFAULT 1,
    window_started_at DATETIME        NOT NULL,
    created_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rate_limits (identifier, route)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Phase 2 — Chat system
-- ============================================================

-- ------------------------------------------------------------
-- Chat threads (one per pair; the scalability anchor)
-- ------------------------------------------------------------
CREATE TABLE chat_threads (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    pair_id         BIGINT UNSIGNED NOT NULL,
    last_message_id BIGINT UNSIGNED NULL,
    last_message_at DATETIME(3)     NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_chat_threads_uuid (uuid),
    UNIQUE KEY uq_chat_threads_pair (pair_id),
    CONSTRAINT fk_chat_threads_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Messages
-- ------------------------------------------------------------
CREATE TABLE messages (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    thread_id   BIGINT UNSIGNED NOT NULL,
    sender_id   BIGINT UNSIGNED NOT NULL,
    receiver_id BIGINT UNSIGNED NOT NULL,
    type        ENUM('text', 'image', 'video', 'voice', 'file') NOT NULL DEFAULT 'text',
    content     TEXT            NOT NULL,
    media_url   VARCHAR(500)    NULL,
    media_meta  JSON            NULL,
    status      ENUM('sent', 'delivered', 'read') NOT NULL DEFAULT 'sent',
    client_id   VARCHAR(64)     NULL,
    created_at  DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY uq_messages_uuid (uuid),
    UNIQUE KEY uq_messages_thread_client (thread_id, client_id),
    KEY idx_messages_thread_created (thread_id, created_at),
    KEY idx_messages_sender_created (sender_id, created_at),
    KEY idx_messages_receiver_status (receiver_id, status),
    CONSTRAINT fk_messages_thread FOREIGN KEY (thread_id) REFERENCES chat_threads (id) ON DELETE CASCADE,
    CONSTRAINT fk_messages_sender FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_messages_receiver FOREIGN KEY (receiver_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Message status (granular delivered/read receipts)
-- ------------------------------------------------------------
CREATE TABLE message_status (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    message_id   BIGINT UNSIGNED NOT NULL,
    user_id      BIGINT UNSIGNED NOT NULL,
    delivered_at DATETIME(3)     NULL,
    read_at      DATETIME(3)     NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_message_status (message_id, user_id),
    KEY idx_message_status_user (user_id, read_at),
    CONSTRAINT fk_message_status_message FOREIGN KEY (message_id) REFERENCES messages (id) ON DELETE CASCADE,
    CONSTRAINT fk_message_status_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Chat events (polling / WebSocket-ready delivery queue)
-- ------------------------------------------------------------
CREATE TABLE chat_events (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    BIGINT UNSIGNED NOT NULL,
    type       ENUM('message', 'delivered', 'read', 'typing') NOT NULL,
    payload    JSON            NOT NULL,
    created_at DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    KEY idx_chat_events_user (user_id, id),
    CONSTRAINT fk_chat_events_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Phase 3 — Moments & Memory Timeline
-- ============================================================

-- ------------------------------------------------------------
-- Moments (couple = the active pair)
-- ------------------------------------------------------------
CREATE TABLE moments (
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

-- ------------------------------------------------------------
-- Moment media
-- ------------------------------------------------------------
CREATE TABLE moment_media (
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

-- ------------------------------------------------------------
-- Moment reactions (one per user per moment)
-- ------------------------------------------------------------
CREATE TABLE moment_reactions (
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

-- ------------------------------------------------------------
-- Moment comments
-- ------------------------------------------------------------
CREATE TABLE moment_comments (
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

-- ------------------------------------------------------------
-- Moment collections
-- ------------------------------------------------------------
CREATE TABLE moment_collections (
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

-- ------------------------------------------------------------
-- Collection items (many-to-many)
-- ------------------------------------------------------------
CREATE TABLE collection_items (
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

-- ============================================================
-- Phase 4 — Mood Tracking & Emotional Wellness
-- ============================================================

-- ------------------------------------------------------------
-- Moods (one per user per day, upsert)
-- ------------------------------------------------------------
CREATE TABLE moods (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    BIGINT UNSIGNED NOT NULL,
    mood_type  ENUM('happy', 'excited', 'loved', 'calm', 'grateful', 'tired', 'stressed', 'lonely', 'sad', 'angry', 'frustrated', 'anxious') NOT NULL,
    intensity  TINYINT UNSIGNED NOT NULL DEFAULT 3,
    note       TEXT            NULL,
    is_private TINYINT(1)      NOT NULL DEFAULT 0,
    mood_date  DATE            NOT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_moods_user_date (user_id, mood_date),
    KEY idx_moods_user_date (user_id, mood_date),
    KEY idx_moods_type (mood_type),
    CONSTRAINT fk_moods_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Emotional check-ins (daily optional answers)
-- ------------------------------------------------------------
CREATE TABLE emotional_checkins (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid             CHAR(36)        NOT NULL,
    user_id          BIGINT UNSIGNED NOT NULL,
    mood_id          BIGINT UNSIGNED NULL,
    connection_score TINYINT UNSIGNED NULL,
    gratitude_note   TEXT            NULL,
    support_request  TEXT            NULL,
    is_private       TINYINT(1)      NOT NULL DEFAULT 0,
    checkin_date     DATE            NOT NULL,
    created_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_checkins_user_date (user_id, checkin_date),
    KEY idx_checkins_user_date (user_id, checkin_date),
    CONSTRAINT fk_checkins_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_checkins_mood FOREIGN KEY (mood_id) REFERENCES moods (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Relationship pulse scores (cached aggregation)
-- ------------------------------------------------------------
CREATE TABLE relationship_scores (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pair_id    BIGINT UNSIGNED NOT NULL,
    score      SMALLINT UNSIGNED NOT NULL,
    score_date DATE            NOT NULL,
    score_type ENUM('daily', 'weekly', 'monthly') NOT NULL DEFAULT 'daily',
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_scores_pair_type_date (pair_id, score_type, score_date),
    KEY idx_scores_pair_date (pair_id, score_date),
    CONSTRAINT fk_scores_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Relationship insights (generated daily)
-- ------------------------------------------------------------
CREATE TABLE relationship_insights (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pair_id             BIGINT UNSIGNED NOT NULL,
    insight_type        ENUM('positive', 'engagement', 'communication', 'support', 'warning', 'trend') NOT NULL,
    insight_title       VARCHAR(190)    NOT NULL,
    insight_description TEXT            NULL,
    insight_date        DATE            NOT NULL,
    generated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    seen                TINYINT(1)      NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_insights_pair_date (pair_id, insight_date, id),
    KEY idx_insights_pair_generated (pair_id, generated_at),
    CONSTRAINT fk_insights_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Streaks (cached current/longest per activity type)
-- ------------------------------------------------------------
CREATE TABLE streaks (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pair_id            BIGINT UNSIGNED NOT NULL,
    streak_type        ENUM('checkin', 'communication', 'memory', 'task') NOT NULL,
    current_streak     INT UNSIGNED    NOT NULL DEFAULT 0,
    longest_streak     INT UNSIGNED    NOT NULL DEFAULT 0,
    last_activity_date DATE            NULL,
    created_at         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_streaks_pair_type (pair_id, streak_type),
    CONSTRAINT fk_streaks_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Phase 5 — Shared Planner, Tasks, Goals & Life Management
-- ============================================================

-- ------------------------------------------------------------
-- Tasks
-- ------------------------------------------------------------
CREATE TABLE tasks (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    pair_id         BIGINT UNSIGNED NOT NULL,
    task_type       ENUM('personal', 'shared', 'recurring', 'event', 'goal') NOT NULL DEFAULT 'shared',
    title           VARCHAR(190)    NOT NULL,
    description     TEXT            NULL,
    assigned_to     BIGINT UNSIGNED NULL,
    created_by      BIGINT UNSIGNED NOT NULL,
    priority        ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
    category        VARCHAR(50)     NULL,
    status          ENUM('pending', 'in_progress', 'completed', 'archived') NOT NULL DEFAULT 'pending',
    due_date        DATE            NULL,
    due_time        TIME            NULL,
    reminder_time   DATETIME        NULL,
    recurrence_rule VARCHAR(120)    NULL,
    completed_at    DATETIME        NULL,
    sort_order      INT UNSIGNED    NOT NULL DEFAULT 0,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tasks_uuid (uuid),
    KEY idx_tasks_pair_status_due (pair_id, status, due_date),
    KEY idx_tasks_pair_assigned (pair_id, assigned_to),
    KEY idx_tasks_pair_category (pair_id, category),
    CONSTRAINT fk_tasks_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_tasks_assigned FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_tasks_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Task attachments
-- ------------------------------------------------------------
CREATE TABLE task_attachments (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid       CHAR(36)        NOT NULL,
    task_id    BIGINT UNSIGNED NOT NULL,
    file_url   VARCHAR(500)    NOT NULL,
    file_name  VARCHAR(190)    NULL,
    file_size  BIGINT UNSIGNED NULL,
    media_type VARCHAR(50)     NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_task_attachments_uuid (uuid),
    KEY idx_task_attachments_task (task_id),
    CONSTRAINT fk_task_attachments_task FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Calendar events
-- ------------------------------------------------------------
CREATE TABLE events (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    pair_id         BIGINT UNSIGNED NOT NULL,
    title           VARCHAR(190)    NOT NULL,
    description     TEXT            NULL,
    event_type      ENUM('date_night', 'anniversary', 'birthday', 'meeting', 'travel', 'personal', 'custom') NOT NULL DEFAULT 'custom',
    start_datetime  DATETIME        NOT NULL,
    end_datetime    DATETIME        NULL,
    all_day         TINYINT(1)      NOT NULL DEFAULT 0,
    location        VARCHAR(190)    NULL,
    recurrence_rule VARCHAR(120)    NULL,
    created_by      BIGINT UNSIGNED NOT NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_events_uuid (uuid),
    KEY idx_events_pair_start (pair_id, start_datetime),
    CONSTRAINT fk_events_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_events_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Goals
-- ------------------------------------------------------------
CREATE TABLE goals (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    pair_id       BIGINT UNSIGNED NOT NULL,
    title         VARCHAR(190)    NOT NULL,
    description   TEXT            NULL,
    category      VARCHAR(50)     NULL,
    target_value  DECIMAL(14, 2)  NULL,
    current_value DECIMAL(14, 2)  NOT NULL DEFAULT 0,
    target_date   DATE            NULL,
    status        ENUM('active', 'achieved', 'archived') NOT NULL DEFAULT 'active',
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_goals_uuid (uuid),
    KEY idx_goals_pair_status (pair_id, status),
    CONSTRAINT fk_goals_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_goals_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Goal milestones
-- ------------------------------------------------------------
CREATE TABLE goal_milestones (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    goal_id      BIGINT UNSIGNED NOT NULL,
    title        VARCHAR(190)    NOT NULL,
    target_value DECIMAL(14, 2)  NULL,
    completed    TINYINT(1)      NOT NULL DEFAULT 0,
    completed_at DATETIME        NULL,
    sort_order   INT UNSIGNED    NOT NULL DEFAULT 0,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_goal_milestones_uuid (uuid),
    KEY idx_goal_milestones_goal (goal_id, sort_order),
    CONSTRAINT fk_goal_milestones_goal FOREIGN KEY (goal_id) REFERENCES goals (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Bucket list
-- ------------------------------------------------------------
CREATE TABLE bucket_list_items (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    pair_id        BIGINT UNSIGNED NOT NULL,
    title          VARCHAR(190)    NOT NULL,
    description    TEXT            NULL,
    status         ENUM('planned', 'in_progress', 'completed') NOT NULL DEFAULT 'planned',
    target_date    DATE            NULL,
    completed_at   DATETIME        NULL,
    completed_by   BIGINT UNSIGNED NULL,
    completed_note TEXT            NULL,
    created_by     BIGINT UNSIGNED NOT NULL,
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bucket_items_uuid (uuid),
    KEY idx_bucket_items_pair_status (pair_id, status),
    CONSTRAINT fk_bucket_items_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_bucket_items_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_bucket_items_completed_by FOREIGN KEY (completed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Habits
-- ------------------------------------------------------------
CREATE TABLE habits (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    pair_id     BIGINT UNSIGNED NOT NULL,
    title       VARCHAR(190)    NOT NULL,
    description TEXT            NULL,
    frequency   ENUM('daily', 'weekly', 'weekdays', 'weekends', 'monthly') NOT NULL DEFAULT 'daily',
    icon        VARCHAR(16)     NULL,
    color       VARCHAR(16)     NULL,
    created_by  BIGINT UNSIGNED NOT NULL,
    active      TINYINT(1)      NOT NULL DEFAULT 1,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_habits_uuid (uuid),
    KEY idx_habits_pair (pair_id),
    CONSTRAINT fk_habits_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_habits_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Habit logs
-- ------------------------------------------------------------
CREATE TABLE habit_logs (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    habit_id       BIGINT UNSIGNED NOT NULL,
    user_id        BIGINT UNSIGNED NOT NULL,
    completed_date DATE            NOT NULL,
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_habit_logs (habit_id, user_id, completed_date),
    KEY idx_habit_logs_habit_date (habit_id, completed_date),
    CONSTRAINT fk_habit_logs_habit FOREIGN KEY (habit_id) REFERENCES habits (id) ON DELETE CASCADE,
    CONSTRAINT fk_habit_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Couple stats (gamification / counters)
-- ------------------------------------------------------------
CREATE TABLE couple_stats (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pair_id          BIGINT UNSIGNED NOT NULL,
    tasks_completed  INT UNSIGNED    NOT NULL DEFAULT 0,
    goals_achieved   INT UNSIGNED    NOT NULL DEFAULT 0,
    events_created   INT UNSIGNED    NOT NULL DEFAULT 0,
    bucket_completed INT UNSIGNED    NOT NULL DEFAULT 0,
    habits_logged    INT UNSIGNED    NOT NULL DEFAULT 0,
    budgets_created  INT UNSIGNED    NOT NULL DEFAULT 0,
    savings_achieved INT UNSIGNED    NOT NULL DEFAULT 0,
    bills_paid       INT UNSIGNED    NOT NULL DEFAULT 0,
    xp               INT UNSIGNED    NOT NULL DEFAULT 0,
    level            INT UNSIGNED    NOT NULL DEFAULT 1,
    updated_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_couple_stats_pair (pair_id),
    CONSTRAINT fk_couple_stats_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Phase 6 — Couple Finance & Shared Money Management
-- ============================================================

-- ------------------------------------------------------------
-- Expenses
-- ------------------------------------------------------------
CREATE TABLE expenses (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    pair_id       BIGINT UNSIGNED NOT NULL,
    title         VARCHAR(190)    NOT NULL,
    description   TEXT            NULL,
    amount        DECIMAL(14, 2)  NOT NULL,
    currency      CHAR(3)         NOT NULL DEFAULT 'USD',
    category      VARCHAR(50)     NOT NULL DEFAULT 'other',
    paid_by       BIGINT UNSIGNED NOT NULL,
    split_type    ENUM('equal', 'percentage', 'fixed', 'single') NOT NULL DEFAULT 'equal',
    expense_date  DATE            NOT NULL,
    receipt_url   VARCHAR(500)    NULL,
    tags          JSON            NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expenses_uuid (uuid),
    KEY idx_expenses_pair_date (pair_id, expense_date),
    KEY idx_expenses_pair_category (pair_id, category),
    KEY idx_expenses_paid_by (paid_by),
    CONSTRAINT fk_expenses_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_expenses_paid_by FOREIGN KEY (paid_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Expense splits (who owes what)
-- ------------------------------------------------------------
CREATE TABLE expense_splits (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    expense_id BIGINT UNSIGNED NOT NULL,
    user_id    BIGINT UNSIGNED NOT NULL,
    percentage DECIMAL(5, 2)   NULL,
    amount     DECIMAL(14, 2)  NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expense_splits (expense_id, user_id),
    KEY idx_expense_splits_user (user_id),
    CONSTRAINT fk_expense_splits_expense FOREIGN KEY (expense_id) REFERENCES expenses (id) ON DELETE CASCADE,
    CONSTRAINT fk_expense_splits_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Budgets
-- ------------------------------------------------------------
CREATE TABLE budgets (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    pair_id       BIGINT UNSIGNED NOT NULL,
    title         VARCHAR(190)    NOT NULL,
    category      VARCHAR(50)     NULL,
    budget_amount DECIMAL(14, 2)  NOT NULL,
    spent_amount  DECIMAL(14, 2)  NOT NULL DEFAULT 0,
    period        ENUM('weekly', 'monthly', 'yearly', 'custom') NOT NULL DEFAULT 'monthly',
    start_date    DATE            NOT NULL,
    end_date      DATE            NULL,
    status        ENUM('active', 'archived') NOT NULL DEFAULT 'active',
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_budgets_uuid (uuid),
    KEY idx_budgets_pair (pair_id, status),
    KEY idx_budgets_category (pair_id, category),
    CONSTRAINT fk_budgets_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_budgets_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Savings goals
-- ------------------------------------------------------------
CREATE TABLE savings_goals (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    pair_id        BIGINT UNSIGNED NOT NULL,
    goal_name      VARCHAR(190)    NOT NULL,
    description    TEXT            NULL,
    target_amount  DECIMAL(14, 2)  NOT NULL,
    current_amount DECIMAL(14, 2)  NOT NULL DEFAULT 0,
    target_date    DATE            NULL,
    status         ENUM('active', 'achieved', 'archived') NOT NULL DEFAULT 'active',
    created_by     BIGINT UNSIGNED NOT NULL,
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_savings_goals_uuid (uuid),
    KEY idx_savings_goals_pair (pair_id, status),
    CONSTRAINT fk_savings_goals_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_savings_goals_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Savings contributions
-- ------------------------------------------------------------
CREATE TABLE savings_contributions (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid              CHAR(36)        NOT NULL,
    goal_id           BIGINT UNSIGNED NOT NULL,
    user_id           BIGINT UNSIGNED NOT NULL,
    amount            DECIMAL(14, 2)  NOT NULL,
    contribution_date DATE            NOT NULL,
    note              TEXT            NULL,
    created_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_savings_contributions_uuid (uuid),
    KEY idx_savings_contributions_goal (goal_id, contribution_date),
    KEY idx_savings_contributions_user (user_id),
    CONSTRAINT fk_savings_contributions_goal FOREIGN KEY (goal_id) REFERENCES savings_goals (id) ON DELETE CASCADE,
    CONSTRAINT fk_savings_contributions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Bills
-- ------------------------------------------------------------
CREATE TABLE bills (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    pair_id      BIGINT UNSIGNED NOT NULL,
    bill_name    VARCHAR(190)    NOT NULL,
    amount       DECIMAL(14, 2)  NOT NULL,
    frequency    ENUM('weekly', 'monthly', 'yearly') NOT NULL DEFAULT 'monthly',
    due_date     DATE            NOT NULL,
    reminder_days INT UNSIGNED   NOT NULL DEFAULT 3,
    created_by   BIGINT UNSIGNED NOT NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bills_uuid (uuid),
    KEY idx_bills_pair_due (pair_id, due_date),
    CONSTRAINT fk_bills_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_bills_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Bill payments
-- ------------------------------------------------------------
CREATE TABLE bill_payments (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    bill_id      BIGINT UNSIGNED NOT NULL,
    amount       DECIMAL(14, 2)  NOT NULL,
    payment_date DATE            NOT NULL,
    paid_by      BIGINT UNSIGNED NOT NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bill_payments_uuid (uuid),
    KEY idx_bill_payments_bill (bill_id, payment_date),
    CONSTRAINT fk_bill_payments_bill FOREIGN KEY (bill_id) REFERENCES bills (id) ON DELETE CASCADE,
    CONSTRAINT fk_bill_payments_paid_by FOREIGN KEY (paid_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Finance reports (cached generated reports)
-- ------------------------------------------------------------
CREATE TABLE finance_reports (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    pair_id       BIGINT UNSIGNED NOT NULL,
    report_type   ENUM('weekly', 'monthly', 'yearly') NOT NULL,
    report_period VARCHAR(20)     NOT NULL,
    data          JSON            NULL,
    generated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_finance_reports (pair_id, report_type, report_period),
    CONSTRAINT fk_finance_reports_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Applied from: 007_ai.sql
-- ============================================================
-- ============================================================
-- Emberlyn — Phase 7 migration: AI Assistant & Relationship Intelligence
-- Run against an existing Phase 6 database:
--   mysql -u root -p emberlyn < backend/database/migrations/007_ai.sql
-- ============================================================

-- Extend gamification counters for AI interactions.
ALTER TABLE couple_stats
    ADD COLUMN ai_interactions INT UNSIGNED NOT NULL DEFAULT 0 AFTER bills_paid;

CREATE TABLE IF NOT EXISTS ai_conversations (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid       CHAR(36)        NOT NULL,
    pair_id    BIGINT UNSIGNED NOT NULL,
    title      VARCHAR(190)    NOT NULL,
    assistant  VARCHAR(50)     NOT NULL DEFAULT 'general',
    model_used VARCHAR(100)    NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ai_conversations_uuid (uuid),
    KEY idx_ai_conversations_pair (pair_id, updated_at),
    CONSTRAINT fk_ai_conversations_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_messages (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    role            ENUM('system', 'user', 'assistant') NOT NULL DEFAULT 'user',
    content         MEDIUMTEXT      NOT NULL,
    token_count     INT UNSIGNED    NOT NULL DEFAULT 0,
    model_used      VARCHAR(100)    NULL,
    latency_ms      INT UNSIGNED    NULL,
    meta            JSON            NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ai_messages_uuid (uuid),
    KEY idx_ai_messages_conversation (conversation_id, id),
    CONSTRAINT fk_ai_messages_conversation FOREIGN KEY (conversation_id) REFERENCES ai_conversations (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_memories (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    pair_id      BIGINT UNSIGNED NOT NULL,
    memory_type  VARCHAR(50)     NOT NULL DEFAULT 'other',
    content      TEXT            NOT NULL,
    source_module VARCHAR(50)    NULL,
    confidence   DECIMAL(3, 2)   NOT NULL DEFAULT 1.00,
    metadata     JSON            NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ai_memories_uuid (uuid),
    KEY idx_ai_memories_pair (pair_id, memory_type),
    KEY idx_ai_memories_created (pair_id, created_at),
    CONSTRAINT fk_ai_memories_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_insights (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid             CHAR(36)        NOT NULL,
    pair_id          BIGINT UNSIGNED NOT NULL,
    insight_type     VARCHAR(50)     NOT NULL DEFAULT 'general',
    content          TEXT            NOT NULL,
    confidence_score DECIMAL(3, 2)   NOT NULL DEFAULT 0.80,
    source           ENUM('auto', 'ai') NOT NULL DEFAULT 'auto',
    created_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ai_insights_uuid (uuid),
    KEY idx_ai_insights_pair (pair_id, created_at),
    KEY idx_ai_insights_type (pair_id, insight_type),
    CONSTRAINT fk_ai_insights_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_usage (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    pair_id      BIGINT UNSIGNED NOT NULL,
    model_name   VARCHAR(100)    NOT NULL,
    request_type VARCHAR(50)     NOT NULL DEFAULT 'chat',
    tokens_used  INT UNSIGNED    NOT NULL DEFAULT 0,
    latency_ms   INT UNSIGNED    NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ai_usage_uuid (uuid),
    KEY idx_ai_usage_pair (pair_id, created_at),
    KEY idx_ai_usage_model (model_name),
    CONSTRAINT fk_ai_usage_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Future vector memory (Phase 8+): embeddings + contextual retrieval store.
-- The vector column is a JSON placeholder so we can migrate rows into
-- Qdrant / Weaviate / Pinecone / pgvector without schema churn.
CREATE TABLE IF NOT EXISTS ai_embeddings (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    pair_id     BIGINT UNSIGNED NOT NULL,
    memory_id   BIGINT UNSIGNED NULL,
    source_type VARCHAR(50)     NOT NULL DEFAULT 'memory',
    source_id   BIGINT UNSIGNED NULL,
    vector      JSON            NULL,
    embedding_model VARCHAR(100) NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ai_embeddings_uuid (uuid),
    KEY idx_ai_embeddings_pair (pair_id),
    KEY idx_ai_embeddings_source (source_type, source_id),
    CONSTRAINT fk_ai_embeddings_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_embeddings_memory FOREIGN KEY (memory_id) REFERENCES ai_memories (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_context_store (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    pair_id      BIGINT UNSIGNED NOT NULL,
    context_type VARCHAR(50)     NOT NULL DEFAULT 'couple',
    data         JSON            NULL,
    expires_at   DATETIME        NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ai_context_store (pair_id, context_type),
    CONSTRAINT fk_ai_context_store_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Applied from: 008_vault.sql
-- ============================================================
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

-- ============================================================
-- Applied from: 009_notifications.sql
-- ============================================================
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

-- ============================================================
-- Applied from: 010_analytics.sql
-- ============================================================
-- ============================================================
-- Emberlyn — Phase 10 migration: Analytics, Monetization & Launch
-- Run against an existing Phase 9 database:
--   mysql -u root -p emberlyn < backend/database/migrations/010_analytics.sql
-- ============================================================

-- Roles (user/admin) + unique referral code per user.
ALTER TABLE users
    ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'user' AFTER vault_pin_hash,
    ADD COLUMN referral_code CHAR(8) NULL AFTER role,
    ADD UNIQUE KEY uq_users_referral_code (referral_code);

-- Raw analytics event stream (high-volume; prune by retention).
CREATE TABLE IF NOT EXISTS analytics_events (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    user_id        BIGINT UNSIGNED NULL,
    couple_id      BIGINT UNSIGNED NULL,
    event_name     VARCHAR(80)     NOT NULL,
    event_category VARCHAR(50)     NOT NULL DEFAULT 'app',
    metadata_json  JSON            NULL,
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_analytics_events_uuid (uuid),
    KEY idx_events_name_time (event_name, created_at),
    KEY idx_events_couple_time (couple_id, created_at),
    KEY idx_events_user_time (user_id, created_at),
    CONSTRAINT fk_analytics_events_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_analytics_events_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Aggregated daily metrics (DAU/WAU/MAU/revenue/retention …).
CREATE TABLE IF NOT EXISTS analytics_daily_metrics (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    metric_name  VARCHAR(80)     NOT NULL,
    metric_date  DATE            NOT NULL,
    metric_value BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_metrics_name_date (metric_name, metric_date),
    KEY idx_metrics_date (metric_date)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Subscription plans (seeded below).
CREATE TABLE IF NOT EXISTS subscription_plans (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    name          VARCHAR(120)    NOT NULL,
    code          VARCHAR(30)     NOT NULL,
    monthly_price DECIMAL(10, 2)  NOT NULL DEFAULT 0,
    yearly_price  DECIMAL(10, 2)  NOT NULL DEFAULT 0,
    features_json JSON            NOT NULL,
    is_active     TINYINT(1)      NOT NULL DEFAULT 1,
    sort_order    INT UNSIGNED    NOT NULL DEFAULT 0,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_plans_uuid (uuid),
    UNIQUE KEY uq_plans_code (code)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Couple subscriptions.
CREATE TABLE IF NOT EXISTS subscriptions (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid       CHAR(36)        NOT NULL,
    couple_id  BIGINT UNSIGNED NOT NULL,
    plan_id    BIGINT UNSIGNED NOT NULL,
    status     ENUM('trialing', 'active', 'expired', 'cancelled') NOT NULL DEFAULT 'active',
    started_at DATE            NOT NULL,
    expires_at DATE            NOT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_subscriptions_uuid (uuid),
    KEY idx_subscriptions_couple (couple_id, status),
    KEY idx_subscriptions_expiry (status, expires_at),
    CONSTRAINT fk_subscriptions_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_subscriptions_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Payments ledger (provider-agnostic).
CREATE TABLE IF NOT EXISTS payments (
    id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid                  CHAR(36)        NOT NULL,
    subscription_id       BIGINT UNSIGNED NOT NULL,
    amount                DECIMAL(10, 2)  NOT NULL,
    currency              CHAR(3)         NOT NULL DEFAULT 'USD',
    provider              VARCHAR(30)     NOT NULL DEFAULT 'mock',
    transaction_reference VARCHAR(190)    NOT NULL,
    status                ENUM('pending', 'completed', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
    created_at            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_uuid (uuid),
    UNIQUE KEY uq_payments_reference (transaction_reference),
    KEY idx_payments_subscription (subscription_id),
    CONSTRAINT fk_payments_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Referral growth loop.
CREATE TABLE IF NOT EXISTS referrals (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid              CHAR(36)        NOT NULL,
    referrer_user_id  BIGINT UNSIGNED NOT NULL,
    referred_user_id  BIGINT UNSIGNED NOT NULL,
    reward_type       VARCHAR(50)     NOT NULL DEFAULT 'premium_days',
    reward_days       INT UNSIGNED    NOT NULL DEFAULT 0,
    status            ENUM('pending', 'rewarded', 'rejected') NOT NULL DEFAULT 'pending',
    created_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    rewarded_at       DATETIME        NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_referrals_uuid (uuid),
    UNIQUE KEY uq_referrals_referred (referred_user_id),
    KEY idx_referrals_referrer (referrer_user_id, status),
    CONSTRAINT fk_referrals_referrer FOREIGN KEY (referrer_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_referrals_referred FOREIGN KEY (referred_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Admin audit log.
CREATE TABLE IF NOT EXISTS admin_logs (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    admin_user_id BIGINT UNSIGNED NOT NULL,
    action        VARCHAR(120)    NOT NULL,
    metadata_json JSON            NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_logs_uuid (uuid),
    KEY idx_admin_logs_admin (admin_user_id, created_at),
    KEY idx_admin_logs_action (action),
    CONSTRAINT fk_admin_logs_admin FOREIGN KEY (admin_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Seed plans: Free, Premium, Premium Plus (future).
-- ============================================================
INSERT INTO subscription_plans (uuid, name, code, monthly_price, yearly_price, features_json, is_active, sort_order) VALUES
(UUID(), 'Free', 'free', 0.00, 0.00, '["chat","moments","mood","planner"]', 1, 0),
(UUID(), 'Premium', 'premium', 4.99, 39.99, '["chat","moments","mood","planner","ai","vault","analytics","finance_reports","themes","priority"]', 1, 1),
(UUID(), 'Premium Plus', 'premium_plus', 9.99, 79.99, '["premium","family","ai_power","cloud_upgrade"]', 1, 2);

-- ============================================================
-- Applied from: 011_admin.sql
-- ============================================================
-- ============================================================
-- Emberlyn — Phase 11 migration: Admin Core, Auth & Role Management
-- Run against an existing Phase 10 database:
--   mysql -u root -p emberlyn < backend/database/migrations/011_admin.sql
-- Then bootstrap a super admin:
--   php backend/bin/admin.php --create-user --name "First Admin" --email admin@emberlyn.example --password <strong>
-- ============================================================

CREATE TABLE IF NOT EXISTS admin_users (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid                CHAR(36)        NOT NULL,
    first_name          VARCHAR(120)    NOT NULL,
    last_name           VARCHAR(120)    NOT NULL DEFAULT '',
    email               VARCHAR(190)    NOT NULL,
    password_hash       VARCHAR(255)    NOT NULL,
    status              ENUM('active', 'suspended', 'disabled') NOT NULL DEFAULT 'active',
    mfa_enabled         TINYINT(1)      NOT NULL DEFAULT 0,
    mfa_secret          VARCHAR(255)    NULL,
    failed_login_attempts INT UNSIGNED  NOT NULL DEFAULT 0,
    locked_until        DATETIME        NULL,
    last_login_at       DATETIME        NULL,
    created_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_users_uuid (uuid),
    UNIQUE KEY uq_admin_users_email (email),
    KEY idx_admin_users_status (status)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_roles (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    role_name   VARCHAR(80)     NOT NULL,
    description VARCHAR(255)    NULL,
    is_system   TINYINT(1)      NOT NULL DEFAULT 0,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_roles_uuid (uuid),
    UNIQUE KEY uq_admin_roles_name (role_name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_permissions (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    permission_key VARCHAR(100)    NOT NULL,
    description    VARCHAR(255)    NULL,
    group_name     VARCHAR(80)     NOT NULL DEFAULT 'general',
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_permissions_uuid (uuid),
    UNIQUE KEY uq_admin_permissions_key (permission_key),
    KEY idx_admin_permissions_group (group_name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_role_permissions (
    role_id       BIGINT UNSIGNED NOT NULL,
    permission_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    KEY idx_role_permissions_permission (permission_id),
    CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id) REFERENCES admin_roles (id) ON DELETE CASCADE,
    CONSTRAINT fk_role_permissions_permission FOREIGN KEY (permission_id) REFERENCES admin_permissions (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_user_roles (
    admin_id BIGINT UNSIGNED NOT NULL,
    role_id  BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (admin_id, role_id),
    KEY idx_user_roles_role (role_id),
    CONSTRAINT fk_user_roles_admin FOREIGN KEY (admin_id) REFERENCES admin_users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id) REFERENCES admin_roles (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_sessions (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    admin_id        BIGINT UNSIGNED NOT NULL,
    jwt_token_hash  VARCHAR(255)    NOT NULL,
    ip_address      VARCHAR(45)     NULL,
    user_agent      VARCHAR(255)    NULL,
    device          VARCHAR(120)    NULL,
    last_activity   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at      DATETIME        NOT NULL,
    revoked         TINYINT(1)      NOT NULL DEFAULT 0,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_sessions_uuid (uuid),
    KEY idx_admin_sessions_admin (admin_id, revoked),
    KEY idx_admin_sessions_token (jwt_token_hash),
    KEY idx_admin_sessions_expiry (expires_at),
    CONSTRAINT fk_admin_sessions_admin FOREIGN KEY (admin_id) REFERENCES admin_users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_activity_logs (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    admin_id     BIGINT UNSIGNED NULL,
    action       VARCHAR(120)    NOT NULL,
    target_type  VARCHAR(50)     NULL,
    target_id    BIGINT UNSIGNED NULL,
    metadata_json JSON           NULL,
    ip_address   VARCHAR(45)     NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_activity_logs_uuid (uuid),
    KEY idx_admin_activity_admin (admin_id, created_at),
    KEY idx_admin_activity_action (action, created_at),
    KEY idx_admin_activity_target (target_type, target_id),
    CONSTRAINT fk_admin_activity_admin FOREIGN KEY (admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_security_events (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    admin_id     BIGINT UNSIGNED NULL,
    event_type   VARCHAR(80)     NOT NULL,
    severity     ENUM('info', 'warning', 'critical') NOT NULL DEFAULT 'info',
    metadata_json JSON           NULL,
    ip_address   VARCHAR(45)     NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_security_events_uuid (uuid),
    KEY idx_admin_security_type (event_type, created_at),
    KEY idx_admin_security_severity (severity, created_at),
    KEY idx_admin_security_admin (admin_id, created_at),
    CONSTRAINT fk_admin_security_admin FOREIGN KEY (admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Seed permissions (grouped by module).
-- ============================================================
INSERT INTO admin_permissions (uuid, permission_key, description, group_name) VALUES
(UUID(), 'users.view', 'View users', 'users'),
(UUID(), 'users.edit', 'Edit users', 'users'),
(UUID(), 'users.delete', 'Delete / suspend users', 'users'),
(UUID(), 'couples.view', 'View couples', 'users'),
(UUID(), 'couples.edit', 'Edit couples', 'users'),
(UUID(), 'content.moderation', 'Moderate moments/comments/media', 'content'),
(UUID(), 'support.manage', 'Manage support tickets', 'support'),
(UUID(), 'finance.view', 'View finance data', 'finance'),
(UUID(), 'finance.manage', 'Manage finance operations', 'finance'),
(UUID(), 'subscriptions.view', 'View subscriptions', 'finance'),
(UUID(), 'subscriptions.manage', 'Manage subscriptions', 'finance'),
(UUID(), 'payments.view', 'View payments', 'finance'),
(UUID(), 'payments.manage', 'Manage payments / refunds', 'finance'),
(UUID(), 'referrals.manage', 'Manage referral rewards', 'finance'),
(UUID(), 'ai.view', 'View AI operations', 'ai'),
(UUID(), 'ai.manage', 'Manage AI models / budgets', 'ai'),
(UUID(), 'notifications.manage', 'Manage notifications', 'engagement'),
(UUID(), 'campaigns.manage', 'Manage campaigns', 'engagement'),
(UUID(), 'analytics.view', 'View analytics', 'analytics'),
(UUID(), 'reports.export', 'Export reports', 'analytics'),
(UUID(), 'security.view', 'View security center', 'system'),
(UUID(), 'audit.view', 'View audit logs', 'system'),
(UUID(), 'roles.manage', 'Manage roles', 'system'),
(UUID(), 'permissions.manage', 'Manage permissions', 'system'),
(UUID(), 'feature_flags.manage', 'Manage feature flags', 'system'),
(UUID(), 'cms.manage', 'Manage CMS content', 'system'),
(UUID(), 'system.settings', 'System settings', 'system'),
(UUID(), 'admins.manage', 'Manage admin users', 'system');

-- ============================================================
-- Seed roles.
-- ============================================================
INSERT INTO admin_roles (uuid, role_name, description, is_system) VALUES
(UUID(), 'super_admin', 'Full access to every module', 1),
(UUID(), 'platform_admin', 'Day-to-day platform operations', 1),
(UUID(), 'support_agent', 'Support tickets and user lookups', 1),
(UUID(), 'finance_manager', 'Payments, subscriptions and revenue', 1),
(UUID(), 'content_moderator', 'Content moderation tools', 1),
(UUID(), 'ai_manager', 'AI operations and monitoring', 1),
(UUID(), 'marketing_manager', 'Campaigns and notifications', 1),
(UUID(), 'read_only_analyst', 'View-only analytics access', 1);

-- Grant permissions per role.
-- super_admin: everything.
INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p WHERE r.role_name = 'super_admin';

-- platform_admin: most operational permissions (no system.settings, no admins.manage).
INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name = 'platform_admin'
  AND p.permission_key NOT IN ('system.settings', 'admins.manage', 'roles.manage', 'permissions.manage');

-- support_agent.
INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name = 'support_agent'
  AND p.permission_key IN ('users.view', 'couples.view', 'support.manage', 'audit.view', 'content.moderation');

-- finance_manager.
INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name = 'finance_manager'
  AND p.permission_key IN ('finance.view', 'finance.manage', 'subscriptions.view', 'subscriptions.manage',
                           'payments.view', 'payments.manage', 'referrals.manage', 'analytics.view', 'reports.export');

-- content_moderator.
INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name = 'content_moderator'
  AND p.permission_key IN ('users.view', 'content.moderation', 'audit.view', 'couples.view');

-- ai_manager.
INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name = 'ai_manager'
  AND p.permission_key IN ('ai.view', 'ai.manage', 'analytics.view', 'feature_flags.manage', 'audit.view');

-- marketing_manager.
INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name = 'marketing_manager'
  AND p.permission_key IN ('notifications.manage', 'campaigns.manage', 'analytics.view', 'reports.export', 'cms.manage');

-- read_only_analyst.
INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name = 'read_only_analyst'
  AND p.permission_key IN ('analytics.view', 'reports.export', 'users.view', 'couples.view', 'audit.view', 'finance.view', 'ai.view');

-- ============================================================
-- Applied from: 012_operations.sql
-- ============================================================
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

-- ============================================================
-- Applied from: 013_analytics_bi.sql
-- ============================================================
-- ============================================================
-- Emberlyn — Phase 13 migration: Analytics, BI & Growth Intelligence
-- Run against an existing Phase 12 database:
--   mysql -u root -p emberlyn < backend/database/migrations/013_analytics_bi.sql
-- ============================================================

-- ------------------------------------------------------------
-- Analytics sessions: device/OS/version/country + duration
-- Built on top of Phase 10 analytics_events + analytics_daily_metrics.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_sessions (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid              CHAR(36)        NOT NULL,
    user_id           BIGINT UNSIGNED NULL,
    couple_id         BIGINT UNSIGNED NULL,
    started_at        DATETIME        NOT NULL,
    ended_at          DATETIME        NULL,
    duration_seconds  INT UNSIGNED    NOT NULL DEFAULT 0,
    device            VARCHAR(40)     NULL,
    os                VARCHAR(40)     NULL,
    app_version       VARCHAR(30)     NULL,
    country_code      CHAR(2)         NULL,
    created_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_analytics_sessions_uuid (uuid),
    KEY idx_sessions_user_time (user_id, started_at),
    KEY idx_sessions_couple_time (couple_id, started_at),
    KEY idx_sessions_start (started_at),
    KEY idx_sessions_country (country_code),
    CONSTRAINT fk_analytics_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_analytics_sessions_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Cohorts: define a cohort (monthly registration, plan, custom).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_cohorts (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    cohort_name   VARCHAR(160)    NOT NULL,
    cohort_date   DATE            NOT NULL,
    cohort_type   VARCHAR(30)     NOT NULL DEFAULT 'registration', -- registration | plan | custom
    metadata_json JSON            NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_analytics_cohorts_uuid (uuid),
    UNIQUE KEY uq_cohorts_name_date (cohort_name, cohort_date),
    KEY idx_cohorts_type (cohort_type),
    KEY idx_cohorts_date (cohort_date)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Retention curves: precomputed day-N retention per cohort.
--   day_n = days since cohort start (0 = cohort start itself).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_retention (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cohort_id      BIGINT UNSIGNED NOT NULL,
    day_n          INT UNSIGNED    NOT NULL,
    cohort_size    INT UNSIGNED    NOT NULL DEFAULT 0,
    retained       INT UNSIGNED    NOT NULL DEFAULT 0,
    retention_rate DECIMAL(5,4)    NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_retention_cohort_day (cohort_id, day_n),
    KEY idx_retention_day (day_n),
    CONSTRAINT fk_retention_cohort FOREIGN KEY (cohort_id) REFERENCES analytics_cohorts (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Scheduled aggregates: period-level metric rollups
-- (daily/weekly/monthly/quarterly/annual) for reporting.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_period_metrics (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    metric_name   VARCHAR(80)     NOT NULL,
    period_type   VARCHAR(20)     NOT NULL,      -- daily | weekly | monthly | quarterly | annual
    period_start  DATE            NOT NULL,
    period_end    DATE            NOT NULL,
    metric_value  DECIMAL(16,2)   NOT NULL DEFAULT 0,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_period_metric (metric_name, period_type, period_start, period_end),
    KEY idx_period_type_start (period_type, period_start)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Generated reports ledger (CSV/XLSX/PDF).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_reports (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    report_name   VARCHAR(160)    NOT NULL,
    report_type   VARCHAR(30)     NOT NULL,      -- executive | growth | revenue | retention | product | custom
    format        VARCHAR(10)     NOT NULL DEFAULT 'csv', -- csv | xlsx | pdf
    file_path     VARCHAR(500)    NULL,
    params_json   JSON            NULL,
    created_by    BIGINT UNSIGNED NULL,
    generated_at  DATETIME        NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_analytics_reports_uuid (uuid),
    KEY idx_reports_type (report_type),
    KEY idx_reports_created_by (created_by),
    CONSTRAINT fk_analytics_reports_admin FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Custom dashboards + widgets (drag-and-drop builder).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_dashboards (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    dashboard_name VARCHAR(160)    NOT NULL,
    dashboard_type VARCHAR(40)     NOT NULL DEFAULT 'custom', -- executive | product | user | revenue | retention | custom
    layout_json    JSON            NULL,
    created_by     BIGINT UNSIGNED NULL,
    is_shared      TINYINT(1)      NOT NULL DEFAULT 0,
    is_public      TINYINT(1)      NOT NULL DEFAULT 0,
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_analytics_dashboards_uuid (uuid),
    KEY idx_dashboards_created_by (created_by),
    KEY idx_dashboards_shared (is_shared),
    CONSTRAINT fk_analytics_dashboards_admin FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analytics_dashboard_widgets (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    dashboard_id  BIGINT UNSIGNED NOT NULL,
    widget_type   VARCHAR(40)     NOT NULL,       -- kpi | line | bar | pie | funnel | heatmap | table
    title         VARCHAR(160)    NOT NULL,
    metric        VARCHAR(80)     NOT NULL,
    params_json   JSON            NULL,
    position_json JSON            NULL,           -- {x, y, w, h}
    sort_order    INT UNSIGNED    NOT NULL DEFAULT 0,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_analytics_widgets_uuid (uuid),
    KEY idx_widgets_dashboard (dashboard_id),
    CONSTRAINT fk_analytics_widgets_dashboard FOREIGN KEY (dashboard_id) REFERENCES analytics_dashboards (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- New RBAC permission for analytics dashboards / report exports.
-- (Existing analytics.view + reports.export already seeded in 011.)
-- ------------------------------------------------------------
INSERT INTO admin_permissions (uuid, permission_key, description, group_name) VALUES
(UUID(), 'analytics.manage', 'Manage analytics dashboards & report exports', 'analytics')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- Grant analytics.manage to platform_admin, finance_manager, marketing_manager, ai_manager, read_only_analyst.
INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name IN ('platform_admin', 'finance_manager', 'marketing_manager', 'ai_manager', 'read_only_analyst')
  AND p.permission_key = 'analytics.manage'
  AND NOT EXISTS (
      SELECT 1 FROM admin_role_permissions x
      WHERE x.role_id = r.id AND x.permission_id = p.id
  );

-- ============================================================
-- Applied from: 014_finance_billing.sql
-- ============================================================
-- ============================================================
-- Emberlyn — Phase 14 migration: Finance, Billing & Monetization
-- Run against an existing Phase 13 database:
--   mysql -u root -p emberlyn < backend/database/migrations/014_finance_billing.sql
-- ============================================================

-- ------------------------------------------------------------
-- Extend subscriptions: billing cycle, auto-renew, trial, states.
-- Existing status ENUM('trialing','active','expired','cancelled')
-- is widened to include past_due and suspended.
-- ------------------------------------------------------------
ALTER TABLE subscriptions
    MODIFY COLUMN status ENUM('trialing','active','past_due','cancelled','expired','suspended') NOT NULL DEFAULT 'active',
    ADD COLUMN billing_cycle ENUM('monthly','yearly') NOT NULL DEFAULT 'monthly' AFTER expires_at,
    ADD COLUMN auto_renew TINYINT(1) NOT NULL DEFAULT 1 AFTER billing_cycle,
    ADD COLUMN trial_ends_at DATE NULL AFTER auto_renew,
    ADD COLUMN cancelled_at DATETIME NULL AFTER trial_ends_at,
    ADD COLUMN past_due_retries INT UNSIGNED NOT NULL DEFAULT 0 AFTER cancelled_at,
    ADD KEY idx_subscriptions_cycle (billing_cycle, status),
    ADD KEY idx_subscriptions_auto_renew (auto_renew, status, expires_at);

-- ------------------------------------------------------------
-- Invoices — billable documents per subscription cycle.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS invoices (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    subscription_id BIGINT UNSIGNED NOT NULL,
    invoice_number  VARCHAR(40)     NOT NULL,
    plan_code       VARCHAR(30)     NOT NULL,
    amount          DECIMAL(10, 2)  NOT NULL,
    currency        CHAR(3)         NOT NULL DEFAULT 'USD',
    tax_amount      DECIMAL(10, 2)  NOT NULL DEFAULT 0,
    tax_rate        DECIMAL(5, 2)   NOT NULL DEFAULT 0,
    status          ENUM('draft','issued','paid','void','refunded') NOT NULL DEFAULT 'draft',
    period_start    DATE            NOT NULL,
    period_end      DATE            NOT NULL,
    pdf_path        VARCHAR(500)    NULL,
    created_by      BIGINT UNSIGNED NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_invoices_uuid (uuid),
    UNIQUE KEY uq_invoices_number (invoice_number),
    KEY idx_invoices_subscription (subscription_id, status),
    KEY idx_invoices_status (status),
    KEY idx_invoices_period (period_start, period_end),
    CONSTRAINT fk_invoices_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE,
    CONSTRAINT fk_invoices_admin FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Refunds — full/partial refunds with approval workflow.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS refunds (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    payment_id      BIGINT UNSIGNED NOT NULL,
    subscription_id BIGINT UNSIGNED NULL,
    amount          DECIMAL(10, 2)  NOT NULL,
    currency        CHAR(3)         NOT NULL DEFAULT 'USD',
    reason          VARCHAR(300)    NOT NULL,
    reason_code     VARCHAR(50)     NOT NULL DEFAULT 'customer_request',
    status          ENUM('pending','approved','processed','rejected') NOT NULL DEFAULT 'pending',
    requested_by    BIGINT UNSIGNED NULL,
    approved_by     BIGINT UNSIGNED NULL,
    processed_at    DATETIME        NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_refunds_uuid (uuid),
    KEY idx_refunds_payment (payment_id),
    KEY idx_refunds_subscription (subscription_id),
    KEY idx_refunds_status (status),
    CONSTRAINT fk_refunds_payment FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE CASCADE,
    CONSTRAINT fk_refunds_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE,
    CONSTRAINT fk_refunds_requested FOREIGN KEY (requested_by) REFERENCES admin_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_refunds_approved FOREIGN KEY (approved_by) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Billing events — full audit trail of the billing engine.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS billing_events (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    event_type      VARCHAR(60)     NOT NULL,
    subscription_id BIGINT UNSIGNED NULL,
    payment_id      BIGINT UNSIGNED NULL,
    metadata_json   JSON            NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_billing_events_uuid (uuid),
    KEY idx_billing_events_subscription (subscription_id, created_at),
    KEY idx_billing_events_type (event_type, created_at),
    CONSTRAINT fk_billing_events_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Revenue ledger — signed accounting entries (double-entry ready).
-- entry_type: payment | refund | credit | adjustment | chargeback
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS revenue_ledger (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    entry_type    ENUM('payment','refund','credit','adjustment','chargeback') NOT NULL,
    amount        DECIMAL(10, 2)  NOT NULL,        -- signed: +income / -outflow
    currency      CHAR(3)         NOT NULL DEFAULT 'USD',
    reference_type VARCHAR(40)    NULL,            -- invoice | payment | refund | credit_note
    reference_id  BIGINT UNSIGNED NULL,
    description   VARCHAR(300)    NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ledger_uuid (uuid),
    KEY idx_ledger_type_time (entry_type, created_at),
    KEY idx_ledger_reference (reference_type, reference_id),
    KEY idx_ledger_created (created_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Payment retries — dunning / retry queue.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payment_retries (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    subscription_id BIGINT UNSIGNED NOT NULL,
    attempt_number  INT UNSIGNED    NOT NULL DEFAULT 1,
    scheduled_at    DATETIME        NOT NULL,
    status          ENUM('pending','processing','succeeded','failed') NOT NULL DEFAULT 'pending',
    error           VARCHAR(300)    NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payment_retries_uuid (uuid),
    KEY idx_retries_due (status, scheduled_at),
    CONSTRAINT fk_retries_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Fraud events — signal ledger from FraudDetectionService.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fraud_events (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid            CHAR(36)        NOT NULL,
    event_type      VARCHAR(60)     NOT NULL,   -- multi_account | payment_frequency | failed_payments | refund_pattern | ip_mismatch | device_mismatch
    severity        ENUM('low','medium','high','critical') NOT NULL DEFAULT 'low',
    user_id         BIGINT UNSIGNED NULL,
    couple_id       BIGINT UNSIGNED NULL,
    payment_id      BIGINT UNSIGNED NULL,
    reason          VARCHAR(300)    NULL,
    metadata_json   JSON            NULL,
    status          ENUM('open','reviewed','resolved','dismissed') NOT NULL DEFAULT 'open',
    reviewed_by     BIGINT UNSIGNED NULL,
    reviewed_at     DATETIME        NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fraud_events_uuid (uuid),
    KEY idx_fraud_type_severity (event_type, severity),
    KEY idx_fraud_status (status),
    KEY idx_fraud_user (user_id),
    CONSTRAINT fk_fraud_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_fraud_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Feature entitlements — per-couple overrides on top of plan features.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS entitlements (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    couple_id   BIGINT UNSIGNED NOT NULL,
    feature     VARCHAR(60)     NOT NULL,
    granted     TINYINT(1)      NOT NULL DEFAULT 1,
    reason      VARCHAR(300)    NULL,
    expires_at  DATE            NULL,
    created_by  BIGINT UNSIGNED NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_entitlements_uuid (uuid),
    UNIQUE KEY uq_entitlements_couple_feature (couple_id, feature),
    KEY idx_entitlements_feature (feature),
    CONSTRAINT fk_entitlements_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_entitlements_admin FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- New RBAC permissions for the finance/billing module.
-- (finance.*, subscriptions.*, payments.* already seeded in 011.)
-- ------------------------------------------------------------
INSERT INTO admin_permissions (uuid, permission_key, description, group_name) VALUES
(UUID(), 'billing.manage', 'Run the billing engine and retries', 'finance'),
(UUID(), 'refunds.manage', 'Create and approve refunds', 'finance'),
(UUID(), 'entitlements.manage', 'Manage feature entitlements', 'finance'),
(UUID(), 'fraud.view', 'View and triage fraud signals', 'finance')
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name IN ('platform_admin', 'finance_manager')
  AND p.permission_key IN ('billing.manage', 'refunds.manage', 'entitlements.manage', 'fraud.view')
  AND NOT EXISTS (
      SELECT 1 FROM admin_role_permissions x
      WHERE x.role_id = r.id AND x.permission_id = p.id
  );

-- ============================================================
-- Applied from: 015_ai_ops.sql
-- ============================================================
-- ============================================================
-- Emberlyn — Phase 15 migration: AI Ops & Platform Control Center
-- Run against an existing Phase 14 database:
--   mysql -u root -p emberlyn < backend/database/migrations/015_ai_ops.sql
-- ============================================================

-- ------------------------------------------------------------
-- AI usage logs: per-request cost + latency across all AI features.
-- Complements Phase 7 ai_usage (which is pair-scoped); this is the
-- ops/cost view with cost and feature attribution.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ai_usage_logs (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    user_id        BIGINT UNSIGNED NULL,
    couple_id      BIGINT UNSIGNED NULL,
    feature        VARCHAR(60)     NOT NULL,           -- chat | memory | planner | finance | vault_tag | engagement
    model_name     VARCHAR(100)    NOT NULL,
    tokens_used    INT UNSIGNED    NOT NULL DEFAULT 0,
    cost           DECIMAL(12, 6)  NOT NULL DEFAULT 0,
    response_time  INT UNSIGNED    NULL,               -- ms
    status         ENUM('success','error','timeout','throttled','fallback') NOT NULL DEFAULT 'success',
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ai_usage_logs_uuid (uuid),
    KEY idx_ai_usage_logs_model_time (model_name, created_at),
    KEY idx_ai_usage_logs_feature_time (feature, created_at),
    KEY idx_ai_usage_logs_couple_time (couple_id, created_at),
    KEY idx_ai_usage_logs_created (created_at),
    CONSTRAINT fk_ai_usage_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_usage_logs_couple FOREIGN KEY (couple_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- System metrics: time-series application/DB/queue metrics.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS system_metrics (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    metric_name  VARCHAR(80)     NOT NULL,
    metric_value DECIMAL(16, 4)  NOT NULL DEFAULT 0,
    source       VARCHAR(30)     NOT NULL DEFAULT 'app',  -- app | db | queue | ai | infra
    recorded_at  DATETIME        NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_system_metrics_uuid (uuid),
    KEY idx_system_metrics_name_time (metric_name, recorded_at),
    KEY idx_system_metrics_source_time (source, recorded_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Feature flags: centralized runtime control (AI, vault, finance,
-- beta rollouts, A/B tests). scopes: global | user | couple | percentage.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS feature_flags (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid        CHAR(36)        NOT NULL,
    flag_key    VARCHAR(80)     NOT NULL,
    flag_value  VARCHAR(200)    NOT NULL DEFAULT 'off',
    scope       VARCHAR(20)     NOT NULL DEFAULT 'global',  -- global | user | couple | percentage
    entity_id   BIGINT UNSIGNED NULL,                        -- for user/couple scope
    percentage  INT UNSIGNED    NOT NULL DEFAULT 100,        -- 0..100 for percentage rollout
    description VARCHAR(300)    NULL,
    updated_by  BIGINT UNSIGNED NULL,
    updated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_feature_flags_uuid (uuid),
    UNIQUE KEY uq_feature_flags_key_scope_entity (flag_key, scope, entity_id),
    KEY idx_feature_flags_key (flag_key),
    CONSTRAINT fk_feature_flags_admin FOREIGN KEY (updated_by) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Incidents: SEV1..SEV4 lifecycle with assignment + postmortem.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS incidents (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid              CHAR(36)        NOT NULL,
    severity          ENUM('SEV1','SEV2','SEV3','SEV4') NOT NULL DEFAULT 'SEV3',
    status            ENUM('detected','acknowledged','investigating','resolved','closed') NOT NULL DEFAULT 'detected',
    title             VARCHAR(200)    NOT NULL,
    description       TEXT            NULL,
    assigned_admin_id BIGINT UNSIGNED NULL,
    detected_by       VARCHAR(60)     NOT NULL DEFAULT 'system',  -- system | admin | alert
    started_at        DATETIME        NOT NULL,
    acknowledged_at   DATETIME        NULL,
    resolved_at       DATETIME        NULL,
    postmortem        TEXT            NULL,
    metadata_json     JSON            NULL,
    created_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_incidents_uuid (uuid),
    KEY idx_incidents_severity (severity, status),
    KEY idx_incidents_status (status),
    KEY idx_incidents_assigned (assigned_admin_id),
    CONSTRAINT fk_incidents_admin FOREIGN KEY (assigned_admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Central log aggregation (app/error/ai/security/payment/admin).
-- Millions of rows/day: partition-ready on created_at; index by type+time.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS system_logs (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid           CHAR(36)        NOT NULL,
    log_type       VARCHAR(30)     NOT NULL,           -- app | error | ai | security | payment | admin
    level          ENUM('debug','info','warning','error','critical') NOT NULL DEFAULT 'info',
    message        TEXT            NOT NULL,
    correlation_id VARCHAR(40)     NULL,
    context_json   JSON            NULL,
    created_at     DATETIME        NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_system_logs_uuid (uuid),
    KEY idx_system_logs_type_time (log_type, created_at),
    KEY idx_system_logs_level (level, created_at),
    KEY idx_system_logs_correlation (correlation_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Queue jobs: generic job ledger across queues (notifications,
-- ai, analytics, billing, email). Monitors backlog + retries.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS queue_jobs (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid         CHAR(36)        NOT NULL,
    job_type     VARCHAR(60)     NOT NULL,
    queue        VARCHAR(30)     NOT NULL DEFAULT 'default',  -- notifications | ai | analytics | billing | email | default
    payload      JSON            NULL,
    status       ENUM('queued','processing','succeeded','failed','retrying') NOT NULL DEFAULT 'queued',
    attempts     INT UNSIGNED    NOT NULL DEFAULT 0,
    max_attempts INT UNSIGNED    NOT NULL DEFAULT 3,
    available_at DATETIME        NOT NULL,
    processed_at DATETIME        NULL,
    error        VARCHAR(500)    NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_queue_jobs_uuid (uuid),
    KEY idx_queue_jobs_status_available (status, available_at),
    KEY idx_queue_jobs_queue (queue, status),
    KEY idx_queue_jobs_type (job_type, status)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- New RBAC permissions for the ops / control center.
-- ------------------------------------------------------------
INSERT INTO admin_permissions (uuid, permission_key, description, group_name) VALUES
(UUID(), 'aiops.view', 'View AI operations & usage', 'ai'),
(UUID(), 'aiops.manage', 'Control AI models / costs / circuits', 'ai'),
(UUID(), 'monitoring.view', 'View system monitoring & health', 'system'),
(UUID(), 'logs.view', 'Search and view system logs', 'system'),
(UUID(), 'incidents.manage', 'Manage incidents', 'system')
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name IN ('platform_admin', 'ai_manager', 'read_only_analyst')
  AND p.permission_key IN ('aiops.view', 'monitoring.view', 'logs.view')
  AND NOT EXISTS (
      SELECT 1 FROM admin_role_permissions x
      WHERE x.role_id = r.id AND x.permission_id = p.id
  );

INSERT INTO admin_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.role_name IN ('platform_admin', 'ai_manager')
  AND p.permission_key IN ('aiops.manage', 'incidents.manage')
  AND NOT EXISTS (
      SELECT 1 FROM admin_role_permissions x
      WHERE x.role_id = r.id AND x.permission_id = p.id
  );

