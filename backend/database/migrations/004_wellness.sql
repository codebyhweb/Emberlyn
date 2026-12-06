-- ============================================================
-- Emberlyn — Phase 4 migration: Mood Tracking & Emotional Wellness
-- Run against an existing Phase 3 database:
--   mysql -u root -p emberlyn < backend/database/migrations/004_wellness.sql
-- ============================================================

CREATE TABLE IF NOT EXISTS moods (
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

CREATE TABLE IF NOT EXISTS emotional_checkins (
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

CREATE TABLE IF NOT EXISTS relationship_scores (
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

CREATE TABLE IF NOT EXISTS relationship_insights (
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

CREATE TABLE IF NOT EXISTS streaks (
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
