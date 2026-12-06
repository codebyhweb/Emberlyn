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
