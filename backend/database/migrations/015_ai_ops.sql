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
