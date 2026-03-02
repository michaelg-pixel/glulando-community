-- ═══════════════════════════════════════════════════════
-- Migration: RAG Wissensdatenbank
-- Datum: 2026-03-02
-- Beschreibung: Tabellen für RAG-System (Qdrant Cloud)
-- ═══════════════════════════════════════════════════════

-- 1. Knowledge Sources (hochgeladene Quellen)
CREATE TABLE IF NOT EXISTS knowledge_sources (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    source_type     ENUM('youtube_video','youtube_channel','pdf','text','audio','video','url') NOT NULL,
    title           VARCHAR(500) NOT NULL,
    source_url      VARCHAR(2000),
    file_path       VARCHAR(1000),
    file_size       INT DEFAULT 0,
    status          ENUM('pending','processing','active','error','deleted') DEFAULT 'pending',
    error_message   TEXT,
    raw_text        LONGTEXT,
    chunks_count    INT DEFAULT 0,
    tokens_total    INT DEFAULT 0,
    language        VARCHAR(10) DEFAULT 'de',
    content_hash    VARCHAR(64),
    processing_time_ms INT DEFAULT 0,
    created_at      TIMESTAMP DEFAULT NOW(),
    updated_at      TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_webapp_status (webapp_id, status),
    INDEX idx_content_hash (content_hash)
);

-- 2. Knowledge Chunks (Textbausteine → Qdrant Vektoren)
CREATE TABLE IF NOT EXISTS knowledge_chunks (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    source_id       BIGINT NOT NULL,
    chunk_text      TEXT NOT NULL,
    chunk_index     INT NOT NULL,
    tokens          INT DEFAULT 0,
    qdrant_point_id VARCHAR(100),
    embedded        BOOLEAN DEFAULT FALSE,
    meta_topic      VARCHAR(255),
    meta_type       ENUM('knowledge','style','faq','method','story') DEFAULT 'knowledge',
    created_at      TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp (webapp_id),
    INDEX idx_source (source_id),
    INDEX idx_embedded (webapp_id, embedded)
);

-- 3. RAG-Einstellungen pro WebApp
CREATE TABLE IF NOT EXISTS webapp_rag_settings (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL UNIQUE,
    rag_enabled     BOOLEAN DEFAULT TRUE,
    top_k           INT DEFAULT 5,
    similarity_threshold DECIMAL(3,2) DEFAULT 0.70,
    chunk_size      INT DEFAULT 500,
    chunk_overlap   INT DEFAULT 50,
    embedding_model VARCHAR(100) DEFAULT 'text-embedding-3-small',
    embedding_dims  INT DEFAULT 1536,
    max_sources     INT DEFAULT 100,
    max_storage_mb  INT DEFAULT 500,
    qdrant_collection VARCHAR(100),
    updated_at      TIMESTAMP DEFAULT NOW() ON UPDATE NOW()
);
