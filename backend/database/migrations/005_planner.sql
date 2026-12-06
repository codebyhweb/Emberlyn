-- ============================================================
-- Emberlyn — Phase 5 migration: Shared Planner, Tasks, Goals & Life
-- Run against an existing Phase 4 database:
--   mysql -u root -p emberlyn < backend/database/migrations/005_planner.sql
-- ============================================================

CREATE TABLE IF NOT EXISTS tasks (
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

CREATE TABLE IF NOT EXISTS task_attachments (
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

CREATE TABLE IF NOT EXISTS events (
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

CREATE TABLE IF NOT EXISTS goals (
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

CREATE TABLE IF NOT EXISTS goal_milestones (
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

CREATE TABLE IF NOT EXISTS bucket_list_items (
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

CREATE TABLE IF NOT EXISTS habits (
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

CREATE TABLE IF NOT EXISTS habit_logs (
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

CREATE TABLE IF NOT EXISTS couple_stats (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pair_id          BIGINT UNSIGNED NOT NULL,
    tasks_completed  INT UNSIGNED    NOT NULL DEFAULT 0,
    goals_achieved   INT UNSIGNED    NOT NULL DEFAULT 0,
    events_created   INT UNSIGNED    NOT NULL DEFAULT 0,
    bucket_completed INT UNSIGNED    NOT NULL DEFAULT 0,
    habits_logged    INT UNSIGNED    NOT NULL DEFAULT 0,
    xp               INT UNSIGNED    NOT NULL DEFAULT 0,
    level            INT UNSIGNED    NOT NULL DEFAULT 1,
    updated_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_couple_stats_pair (pair_id),
    CONSTRAINT fk_couple_stats_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
