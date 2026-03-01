-- ============================================================
-- MIGRATION 008: Gruppen-Coaching Live-Sessions
-- Features: RAG-Agent, Voice Clone, User-Kontext, Admin-Steuerung
-- ============================================================

CREATE TABLE group_coaching_rooms (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    thumbnail_url VARCHAR(500),
    scheduled_at TIMESTAMP NULL,
    duration_minutes INT DEFAULT 60,
    max_participants INT DEFAULT 10,
    access_level ENUM('free','member','premium') DEFAULT 'member',
    ai_enabled BOOLEAN DEFAULT TRUE,
    ai_provider VARCHAR(50) DEFAULT 'gemini',
    ai_model VARCHAR(100) DEFAULT 'gemini-2.0-flash',
    ai_system_prompt TEXT,
    rag_enabled BOOLEAN DEFAULT TRUE,
    rag_collection_id VARCHAR(100),
    voice_enabled BOOLEAN DEFAULT TRUE,
    voice_provider ENUM('elevenlabs','openai_tts','google_tts') DEFAULT 'elevenlabs',
    voice_id VARCHAR(100),
    voice_auto_play BOOLEAN DEFAULT FALSE,
    context_loading_enabled BOOLEAN DEFAULT TRUE,
    context_max_memories INT DEFAULT 10,
    moderation_mode ENUM('open','hand_raise','moderated') DEFAULT 'open',
    allow_direct_messages BOOLEAN DEFAULT FALSE,
    status ENUM('draft','scheduled','live','ended','archived') DEFAULT 'draft',
    started_at TIMESTAMP NULL,
    ended_at TIMESTAMP NULL,
    created_by BIGINT NOT NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_webapp_status (webapp_id, status),
    INDEX idx_scheduled (scheduled_at, status),
    FOREIGN KEY (webapp_id) REFERENCES webapps(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE group_coaching_participants (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    room_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    status ENUM('active','hand_raised','muted','kicked') DEFAULT 'active',
    joined_at TIMESTAMP DEFAULT NOW(),
    left_at TIMESTAMP NULL,
    last_activity_at TIMESTAMP DEFAULT NOW(),
    messages_sent INT DEFAULT 0,
    voice_responses_received INT DEFAULT 0,
    UNIQUE KEY unique_participant (room_id, user_id),
    INDEX idx_room_active (room_id, status),
    FOREIGN KEY (room_id) REFERENCES group_coaching_rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE group_coaching_messages (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    room_id BIGINT NOT NULL,
    user_id BIGINT NULL,
    role ENUM('user','assistant','system','moderator') NOT NULL,
    content TEXT NOT NULL,
    voice_url VARCHAR(500) NULL,
    voice_duration_seconds INT NULL,
    voice_provider VARCHAR(50) NULL,
    user_context_snapshot JSON NULL,
    rag_chunks_used JSON NULL,
    rag_confidence DECIMAL(3,2) NULL,
    moderation_status ENUM('approved','pending','rejected') DEFAULT 'approved',
    moderated_by BIGINT NULL,
    addressed_to_user_id BIGINT NULL,
    is_private BOOLEAN DEFAULT FALSE,
    tokens_used INT DEFAULT 0,
    credits_consumed DECIMAL(10,4) DEFAULT 0,
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_room_time (room_id, created_at),
    INDEX idx_moderation (room_id, moderation_status),
    FOREIGN KEY (room_id) REFERENCES group_coaching_rooms(id) ON DELETE CASCADE
);

CREATE TABLE group_coaching_voice_queue (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    message_id BIGINT NOT NULL,
    room_id BIGINT NOT NULL,
    text_content TEXT NOT NULL,
    voice_provider ENUM('elevenlabs','openai_tts','google_tts') NOT NULL,
    voice_id VARCHAR(100),
    status ENUM('queued','processing','completed','failed') DEFAULT 'queued',
    audio_url VARCHAR(500) NULL,
    duration_seconds INT NULL,
    error_message TEXT NULL,
    characters_count INT DEFAULT 0,
    credits_consumed DECIMAL(10,4) DEFAULT 0,
    created_at TIMESTAMP DEFAULT NOW(),
    completed_at TIMESTAMP NULL,
    INDEX idx_room_status (room_id, status),
    FOREIGN KEY (message_id) REFERENCES group_coaching_messages(id) ON DELETE CASCADE,
    FOREIGN KEY (room_id) REFERENCES group_coaching_rooms(id) ON DELETE CASCADE
);

CREATE TABLE group_coaching_hand_raises (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    room_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    question_preview VARCHAR(500) NULL,
    status ENUM('waiting','active','completed','dismissed') DEFAULT 'waiting',
    position INT DEFAULT 0,
    raised_at TIMESTAMP DEFAULT NOW(),
    activated_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    INDEX idx_room_waiting (room_id, status, position),
    FOREIGN KEY (room_id) REFERENCES group_coaching_rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE group_coaching_summaries (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    room_id BIGINT NOT NULL,
    summary_text TEXT NOT NULL,
    key_topics JSON,
    action_items JSON,
    participant_count INT DEFAULT 0,
    message_count INT DEFAULT 0,
    duration_minutes INT DEFAULT 0,
    voice_url VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY unique_room (room_id),
    FOREIGN KEY (room_id) REFERENCES group_coaching_rooms(id) ON DELETE CASCADE
);
