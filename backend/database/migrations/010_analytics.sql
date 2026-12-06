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
