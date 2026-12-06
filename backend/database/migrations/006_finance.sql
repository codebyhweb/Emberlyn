-- ============================================================
-- Emberlyn — Phase 6 migration: Couple Finance & Shared Money
-- Run against an existing Phase 5 database:
--   mysql -u root -p emberlyn < backend/database/migrations/006_finance.sql
-- ============================================================

-- Extend gamification counters for finance.
ALTER TABLE couple_stats
    ADD COLUMN budgets_created  INT UNSIGNED NOT NULL DEFAULT 0 AFTER habits_logged,
    ADD COLUMN savings_achieved INT UNSIGNED NOT NULL DEFAULT 0 AFTER budgets_created,
    ADD COLUMN bills_paid       INT UNSIGNED NOT NULL DEFAULT 0 AFTER savings_achieved;

CREATE TABLE IF NOT EXISTS expenses (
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

CREATE TABLE IF NOT EXISTS expense_splits (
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

CREATE TABLE IF NOT EXISTS budgets (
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

CREATE TABLE IF NOT EXISTS savings_goals (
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

CREATE TABLE IF NOT EXISTS savings_contributions (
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

CREATE TABLE IF NOT EXISTS bills (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid          CHAR(36)        NOT NULL,
    pair_id       BIGINT UNSIGNED NOT NULL,
    bill_name     VARCHAR(190)    NOT NULL,
    amount        DECIMAL(14, 2)  NOT NULL,
    frequency     ENUM('weekly', 'monthly', 'yearly') NOT NULL DEFAULT 'monthly',
    due_date      DATE            NOT NULL,
    reminder_days INT UNSIGNED    NOT NULL DEFAULT 3,
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bills_uuid (uuid),
    KEY idx_bills_pair_due (pair_id, due_date),
    CONSTRAINT fk_bills_pair FOREIGN KEY (pair_id) REFERENCES pairs (id) ON DELETE CASCADE,
    CONSTRAINT fk_bills_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bill_payments (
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

CREATE TABLE IF NOT EXISTS finance_reports (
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
