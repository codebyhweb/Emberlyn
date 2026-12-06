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
