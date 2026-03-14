-- ============================================================
-- MIGRATION: Group Coaching v2
-- Features: Credits 85% Marge, Smart Timing, Reminder-Kaskade,
--           No-Show Follow-Up, Vorregistrierung, Warteliste,
--           Member-Interesse-Score, Credit-Optimierung
-- ============================================================

-- Neue Spalten auf group_coaching_rooms
ALTER TABLE group_coaching_rooms
    ADD COLUMN credit_tier ENUM('basic','smart','premium') DEFAULT 'basic' AFTER status,
    ADD COLUMN waitlist_enabled BOOLEAN DEFAULT TRUE AFTER allow_direct_messages,
    ADD COLUMN pre_questions_enabled BOOLEAN DEFAULT TRUE AFTER waitlist_enabled,
    ADD COLUMN reminder_enabled BOOLEAN DEFAULT TRUE AFTER pre_questions_enabled,
    ADD COLUMN noshow_followup_enabled BOOLEAN DEFAULT TRUE AFTER reminder_enabled,
    ADD COLUMN recording_url VARCHAR(500) NULL AFTER ended_at;

-- Warteliste
CREATE TABLE group_coaching_waitlist (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    room_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    position INT DEFAULT 0,
    status ENUM('waiting','promoted','cancelled') DEFAULT 'waiting',
    notified_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY unique_waitlist (room_id, user_id),
    INDEX idx_room_status (room_id, status, position),
    FOREIGN KEY (room_id) REFERENCES group_coaching_rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Vorregistrierte Fragen
CREATE TABLE group_coaching_pre_questions (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    room_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    question TEXT NOT NULL,
    upvotes INT DEFAULT 0,
    status ENUM('open','answered','dismissed') DEFAULT 'open',
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_room (room_id, status),
    FOREIGN KEY (room_id) REFERENCES group_coaching_rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Reminder-Scheduling
CREATE TABLE group_coaching_reminders (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    room_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    type ENUM('voice_invite','reminder_1h','reminder_5min','noshow_followup') NOT NULL,
    channel ENUM('push','in_app','voice','email') NOT NULL,
    status ENUM('scheduled','sent','failed','skipped') DEFAULT 'scheduled',
    scheduled_for TIMESTAMP NOT NULL,
    sent_at TIMESTAMP NULL,
    voice_url VARCHAR(500) NULL,
    personalization_text TEXT NULL,
    credits_consumed INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_scheduled (status, scheduled_for),
    INDEX idx_room_user (room_id, user_id),
    FOREIGN KEY (room_id) REFERENCES group_coaching_rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Credit-Kosten fuer Coaching (85% Marge auf Voice)
INSERT INTO credit_costs (feature_key, category, credits_required, api_cost_eur, min_credits, description, api_providers) VALUES
('coaching_session_create',      'coaching', 1,  0.05, 1,  'Session erstellen + KI-Agenda',             'claude,gemini'),
('coaching_invite_voice_el',     'coaching', 4,  0.05, 4,  'Voice-Einladung pro Member (ElevenLabs)',   'elevenlabs'),
('coaching_invite_voice_google', 'coaching', 0,  0.01, 0,  'Voice-Einladung pro Member (Google TTS)',   'google_tts'),
('coaching_reminder_cascade',    'coaching', 1,  0.05, 1,  'Reminder-Kaskade (24h/1h/5min)',            'claude,gemini'),
('coaching_moderation_live',     'coaching', 1,  0.10, 1,  'KI-Moderation live',                        'claude,gemini'),
('coaching_transcription_30',    'coaching', 2,  0.10, 1,  'Transkription 30 Min (Whisper)',             'whisper'),
('coaching_summary',             'coaching', 1,  0.08, 1,  'Session-Zusammenfassung generieren',         'claude,gemini'),
('coaching_noshow_voice',        'coaching', 4,  0.05, 4,  'No-Show Follow-Up Voice pro Member',         'elevenlabs'),
('coaching_smart',               'coaching', 5,  0.40, 4,  'Coaching SMART (Google TTS, inkl. alles)',   'all'),
('coaching_premium',             'coaching', 48, 1.50, 12, 'Coaching PREMIUM (ElevenLabs, 10 Members)',  'all')
ON DUPLICATE KEY UPDATE credits_required = VALUES(credits_required), api_cost_eur = VALUES(api_cost_eur), min_credits = VALUES(min_credits);
