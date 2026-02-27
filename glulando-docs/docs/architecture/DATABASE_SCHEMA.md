# 🗄️ Datenbank Schema

## Core Tables

### users
```sql
CREATE TABLE users (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT NOT NULL,
    email VARCHAR(255) NOT NULL,
    password VARCHAR(255),
    name VARCHAR(255),
    access_level ENUM('free','member','premium'),
    created_at TIMESTAMP,
    INDEX idx_tenant (tenant_id),
    UNIQUE KEY unique_email (tenant_id, email)
);
```

### posts (Community Feed)
```sql
CREATE TABLE posts (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    content TEXT,
    media_url VARCHAR(500),
    likes_count INT DEFAULT 0,
    comments_count INT DEFAULT 0,
    created_at TIMESTAMP,
    INDEX idx_tenant_user (tenant_id, user_id)
);
```

### courses
```sql
CREATE TABLE courses (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT NOT NULL,
    title VARCHAR(255),
    description TEXT,
    video_ids JSON,
    status ENUM('draft','published'),
    created_at TIMESTAMP
);
```

### webinars
```sql
CREATE TABLE webinars (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT NOT NULL,
    title VARCHAR(255),
    video_url VARCHAR(500),
    scheduled_at TIMESTAMP,
    status ENUM('upcoming','live','ended'),
    created_at TIMESTAMP
);
```

---

## Provider-System (Replicate + dynamische Anbieter)

### platform_api_providers
```sql
-- Globale API-Anbieter (SuperAdmin definiert, z.B. Replicate)
CREATE TABLE platform_api_providers (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    name            VARCHAR(100) NOT NULL,        -- "Replicate", "HeyGen", etc.
    category        VARCHAR(50),                   -- "multi", "video", "audio", "image", "text"
    description     TEXT,
    docs_url        VARCHAR(500),
    api_endpoint    VARCHAR(500),                  -- "https://api.replicate.com/v1"
    key_format      VARCHAR(100),                  -- "r8_..." (Hinweis für Admin-UI)
    active          BOOLEAN DEFAULT TRUE,
    created_at      TIMESTAMP DEFAULT NOW()
);

-- Seed: Replicate als erster Plattform-Anbieter
INSERT INTO platform_api_providers (name, category, description, docs_url, api_endpoint, key_format) VALUES
('Replicate', 'multi', 'Unified Media API — 600+ Modelle (Bild, Video, Avatar, TTS) über einen Key',
 'https://replicate.com/docs', 'https://api.replicate.com/v1', 'r8_...');
```

### provider_functions
```sql
-- Einzelne Funktionen/Modelle pro Anbieter (KI befüllt automatisch)
CREATE TABLE provider_functions (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    provider_id     BIGINT NOT NULL,
    function_key    VARCHAR(100),                  -- "image_flux_pro", "video_wan_480p"
    function_name   VARCHAR(200),                  -- "Bild — FLUX 1.1 Pro"
    model_id        VARCHAR(300),                  -- "black-forest-labs/flux-1.1-pro"
    description     TEXT,
    api_cost        DECIMAL(10,4),                 -- 0.0300
    cost_unit       VARCHAR(50),                   -- "per_image", "per_video", "per_minute"
    credits_default INT,                           -- vom System vorgeschlagen
    trigger_words   TEXT,                          -- Wann Agent dieses Tool nutzen soll
    tool_definition JSON,                          -- Anthropic Tool-Calling Schema
    active          BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (provider_id) REFERENCES platform_api_providers(id)
);

-- Seed: Replicate-Funktionen
INSERT INTO provider_functions (provider_id, function_key, function_name, model_id, api_cost, cost_unit, credits_default) VALUES
(1, 'image_flux_pro',    'Bild — FLUX 1.1 Pro',          'black-forest-labs/flux-1.1-pro',  0.0300, 'per_image',  1),
(1, 'image_ideogram',    'Bild — Ideogram v3',            'ideogram-ai/ideogram-v3',         0.0600, 'per_image',  1),
(1, 'video_wan_480p',    'Video — Wan 2.2 (480p)',        'wan-ai/wan2.2-t2v-480p',          0.0500, 'per_video',  5),
(1, 'video_wan_720p',    'Video — Wan 2.2 (720p)',        'wan-ai/wan2.2-t2v-720p',          0.1000, 'per_video',  8),
(1, 'video_kling',       'Video — Kling 3.0',             'klingai/kling-v3',                0.1200, 'per_video', 10),
(1, 'avatar_lipsync',    'Avatar — LipSync Pro',          'sync-labs/lipsync-2-pro',         0.0500, 'per_video',  5),
(1, 'avatar_omni',       'Avatar — Omni Human',           'bytedance/omni-human',            0.0800, 'per_video',  7),
(1, 'tts_minimax',       'TTS — Minimax Speech 2.8 HD',  'minimax/speech-02-hd',            0.0200, 'per_minute', 1),
(1, 'stt_whisper',       'STT — Whisper (Transkription)', 'openai/whisper',                  0.0060, 'per_minute', 1);
```

### webapp_api_integrations
```sql
-- Pro WebApp: aktive Anbieter + eigene API-Keys
CREATE TABLE webapp_api_integrations (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    provider_id     BIGINT NULL,                   -- NULL = vollständig eigener Anbieter
    custom_name     VARCHAR(100),                   -- nur bei eigenem Anbieter
    use_own_key     BOOLEAN DEFAULT FALSE,          -- TRUE = eigener Key, FALSE = Plattform-Key
    api_key_enc     TEXT,                          -- AES-256 verschlüsselt
    api_endpoint    VARCHAR(500),
    active          BOOLEAN DEFAULT TRUE,
    added_at        TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY uq_webapp_provider (webapp_id, provider_id),
    FOREIGN KEY (provider_id) REFERENCES platform_api_providers(id)
);
```

### webapp_api_credit_costs
```sql
-- Kunden-Admin überschreibt Default-Credit-Preise
CREATE TABLE webapp_api_credit_costs (
    webapp_id       BIGINT NOT NULL,
    function_id     BIGINT NOT NULL,
    credits         INT NOT NULL,                  -- Kunden-Admin legt fest (≥ Mindest-Credits)
    PRIMARY KEY (webapp_id, function_id),
    FOREIGN KEY (function_id) REFERENCES provider_functions(id)
);
```

### provider_agent_mapping
```sql
-- Welche Agent-Typen dürfen welchen Provider nutzen
CREATE TABLE provider_agent_mapping (
    provider_id     BIGINT NOT NULL,
    agent_type      ENUM('coach', 'content', 'sales', 'support', 'navigator') NOT NULL,
    PRIMARY KEY (provider_id, agent_type),
    FOREIGN KEY (provider_id) REFERENCES platform_api_providers(id)
);

-- Seed: Replicate → Coach, Content, Sales, Navigator
INSERT INTO provider_agent_mapping (provider_id, agent_type) VALUES
(1, 'coach'), (1, 'content'), (1, 'sales'), (1, 'navigator');
```

### agent_tools (Laufzeit-Tabelle)
```sql
-- Dynamisch generierte Tool-Definitionen pro WebApp (auto-befüllt)
CREATE TABLE agent_tools (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    provider_name   VARCHAR(100),
    function_key    VARCHAR(100),
    tool_name       VARCHAR(200),
    tool_definition JSON,                          -- Anthropic Tool-Calling Schema
    trigger_condition TEXT,                        -- "wenn User ein Video möchte"
    active          BOOLEAN DEFAULT TRUE,
    created_at      TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp_agent (webapp_id)
);
```

---

Vollständiges Schema: Siehe [migrations/](../../database/migrations/)
