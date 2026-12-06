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
