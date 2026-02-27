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

## Provider-System (fal.ai + Kling + Runway + Replicate)

### platform_api_providers
```sql
CREATE TABLE platform_api_providers (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    name            VARCHAR(100) NOT NULL,
    category        VARCHAR(50),                   -- "multi", "video", "image", "audio", "text"
    description     TEXT,
    docs_url        VARCHAR(500),
    api_endpoint    VARCHAR(500),
    key_format      VARCHAR(100),                  -- Hinweis für Admin-UI
    priority        TINYINT DEFAULT 5,             -- 1=primär, 5=fallback
    active          BOOLEAN DEFAULT TRUE,
    created_at      TIMESTAMP DEFAULT NOW()
);

-- Seeds (Priorität 1–4)
INSERT INTO platform_api_providers
  (name, category, description, docs_url, api_endpoint, key_format, priority) VALUES

-- #1 fal.ai — Primärer Unified Media Provider
('fal.ai', 'multi',
 'Primärer Unified Media Provider. Günstiger + 2-3× schneller als Replicate. Bilder, Video, Avatar, TTS, STT über einen Key.',
 'https://docs.fal.ai', 'https://fal.run', 'fal_...', 1),

-- #2 Kling AI — Günstigstes Video direkt
('Kling AI', 'video',
 'Günstigste Video-Generierung per API. Standard 720p ~€0,12/5Sek. Empfehlung wenn Kunden-Admin eigenen Key nutzt.',
 'https://klingai.com/global/dev', 'https://api.klingai.com/v1', 'Bearer-Token', 2),

-- #3 Runway — Premium-Video
('Runway', 'video',
 'Premium-Video (Gen-4 Turbo). Höchste 1080p-Qualität. ~€0,23/5Sek.',
 'https://docs.dev.runwayml.com', 'https://api.dev.runwayml.com/v1', 'Bearer-Token', 3),

-- #4 Replicate — Fallback
('Replicate', 'multi',
 'Fallback-Provider. Gut für Bilder (FLUX). Video teurer als fal.ai. Nutzen wenn Modell nur auf Replicate verfügbar.',
 'https://replicate.com/docs', 'https://api.replicate.com/v1', 'r8_...', 4);
```

### provider_functions
```sql
CREATE TABLE provider_functions (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    provider_id     BIGINT NOT NULL,
    function_key    VARCHAR(100),
    function_name   VARCHAR(200),
    model_id        VARCHAR(300),                  -- Modell-ID beim Anbieter
    description     TEXT,
    api_cost        DECIMAL(10,4),                 -- Kosten in EUR
    cost_unit       VARCHAR(50),                   -- "per_image", "per_5sec_video", "per_minute"
    credits_default INT,
    trigger_words   TEXT,
    tool_definition JSON,
    active          BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (provider_id) REFERENCES platform_api_providers(id)
);

-- Seeds: fal.ai (provider_id = 1) — primäre Funktionen
INSERT INTO provider_functions
  (provider_id, function_key, function_name, model_id, api_cost, cost_unit, credits_default) VALUES

-- Bilder via fal.ai
(1, 'image_seedream',     'Bild — Seedream V4',         'fal-ai/bytedance/seedream/v4/text-to-image', 0.0280, 'per_image',       1),
(1, 'image_flux_kontext', 'Bild — FLUX Kontext Pro',    'fal-ai/flux-pro/kontext',                   0.0370, 'per_image',       1),
(1, 'image_nano_banana',  'Bild — Nano Banana',         'fal-ai/nano-banana',                        0.0370, 'per_image',       1),

-- Videos via fal.ai
(1, 'video_wan25_5s',     'Video — Wan 2.5 (5 Sek)',    'fal-ai/wan-25-preview/text-to-video',       0.2300, 'per_5sec_video',  4),
(1, 'video_wan25_10s',    'Video — Wan 2.5 (10 Sek)',   'fal-ai/wan-25-preview/text-to-video',       0.4600, 'per_10sec_video', 7),
(1, 'video_kling_turbo',  'Video — Kling 2.5 Turbo',   'fal-ai/kling-video/v2.5-turbo/pro/image-to-video', 0.3200, 'per_5sec_video', 6),

-- Avatar / LipSync via fal.ai
(1, 'avatar_lipsync',     'Avatar — LipSync Pro',       'fal-ai/sync-labs/lipsync-2-pro',            0.0460, 'per_clip',        2),
(1, 'avatar_omni',        'Avatar — Omni Human',        'fal-ai/bytedance/omni-human',               0.0740, 'per_clip',        2),

-- TTS / STT via fal.ai
(1, 'tts_minimax',        'TTS — Minimax Speech HD',    'fal-ai/minimax/speech-02-hd',               0.0185, 'per_minute',      1),
(1, 'stt_whisper',        'STT — Whisper',              'fal-ai/whisper',                            0.0056, 'per_minute',      1);

-- Seeds: Kling direkt (provider_id = 2)
INSERT INTO provider_functions
  (provider_id, function_key, function_name, model_id, api_cost, cost_unit, credits_default) VALUES
(2, 'video_kling_std_5s',  'Video — Kling Standard 5 Sek (720p)',  'kling-v2-5-standard', 0.1200, 'per_5sec_video',  3),
(2, 'video_kling_std_10s', 'Video — Kling Standard 10 Sek (720p)', 'kling-v2-5-standard', 0.2400, 'per_10sec_video', 5),
(2, 'video_kling_pro_5s',  'Video — Kling Pro 5 Sek (1080p)',      'kling-v2-5-pro',      0.4500, 'per_5sec_video',  7),
(2, 'video_kling_pro_10s', 'Video — Kling Pro 10 Sek (1080p)',     'kling-v2-5-pro',      0.9000, 'per_10sec_video', 13);

-- Seeds: Runway (provider_id = 3)
INSERT INTO provider_functions
  (provider_id, function_key, function_name, model_id, api_cost, cost_unit, credits_default) VALUES
(3, 'video_runway_turbo_5s',  'Video — Runway Gen-4 Turbo 5 Sek',  'gen4_turbo', 0.2300, 'per_5sec_video',  4),
(3, 'video_runway_turbo_10s', 'Video — Runway Gen-4 Turbo 10 Sek', 'gen4_turbo', 0.4600, 'per_10sec_video', 7),
(3, 'video_runway_gen4_5s',   'Video — Runway Gen-4 Standard 5 Sek','gen4',      0.5500, 'per_5sec_video',  9),
(3, 'video_runway_gen4_10s',  'Video — Runway Gen-4 Standard 10 Sek','gen4',     1.1000, 'per_10sec_video', 15);

-- Seeds: Replicate (provider_id = 4) — nur noch Fallback
INSERT INTO provider_functions
  (provider_id, function_key, function_name, model_id, api_cost, cost_unit, credits_default) VALUES
(4, 'image_flux_pro',    'Bild — FLUX 1.1 Pro (Fallback)',  'black-forest-labs/flux-1.1-pro',   0.0370, 'per_image',       1),
(4, 'avatar_lipsync_r8', 'Avatar — LipSync (Fallback)',     'sync-labs/lipsync-2-pro',          0.0460, 'per_clip',        2),
(4, 'video_wan_480p',    'Video — Wan 480p (Fallback, teuer)','wavespeedai/wan-2.1-i2v-480p',   0.4200, 'per_5sec_video',  7),
(4, 'video_wan_720p',    'Video — Wan 720p (Fallback, sehr teuer)','wavespeedai/wan-2.1-i2v-720p',1.1500,'per_5sec_video', 16);
```

### webapp_api_integrations
```sql
CREATE TABLE webapp_api_integrations (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    provider_id     BIGINT NULL,
    custom_name     VARCHAR(100),
    use_own_key     BOOLEAN DEFAULT FALSE,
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
CREATE TABLE webapp_api_credit_costs (
    webapp_id       BIGINT NOT NULL,
    function_id     BIGINT NOT NULL,
    credits         INT NOT NULL,
    PRIMARY KEY (webapp_id, function_id),
    FOREIGN KEY (function_id) REFERENCES provider_functions(id)
);
```

### provider_agent_mapping
```sql
CREATE TABLE provider_agent_mapping (
    provider_id     BIGINT NOT NULL,
    agent_type      ENUM('coach', 'content', 'sales', 'support', 'navigator') NOT NULL,
    PRIMARY KEY (provider_id, agent_type),
    FOREIGN KEY (provider_id) REFERENCES platform_api_providers(id)
);

-- fal.ai → alle kreativen Agents (primär)
INSERT INTO provider_agent_mapping (provider_id, agent_type) VALUES
(1, 'coach'), (1, 'content'), (1, 'sales'), (1, 'navigator');

-- Kling → Content, Sales, Navigator (günstige Video-Option)
INSERT INTO provider_agent_mapping (provider_id, agent_type) VALUES
(2, 'content'), (2, 'sales'), (2, 'navigator');

-- Runway → nur Navigator (Premium-Quality-Videos)
INSERT INTO provider_agent_mapping (provider_id, agent_type) VALUES
(3, 'navigator');

-- Replicate → Navigator (Fallback)
INSERT INTO provider_agent_mapping (provider_id, agent_type) VALUES
(4, 'navigator');
```

### agent_tools
```sql
CREATE TABLE agent_tools (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    provider_name   VARCHAR(100),
    function_key    VARCHAR(100),
    tool_name       VARCHAR(200),
    tool_definition JSON,
    trigger_condition TEXT,
    active          BOOLEAN DEFAULT TRUE,
    created_at      TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp (webapp_id)
);
```

---

Vollständiges Schema: Siehe [migrations/](../../database/migrations/)
