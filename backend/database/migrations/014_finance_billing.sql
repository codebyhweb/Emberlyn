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
