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
