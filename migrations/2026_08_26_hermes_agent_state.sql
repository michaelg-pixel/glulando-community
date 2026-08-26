-- Hermes (KI-Agent im Mitgliederbereich)
-- Stand: 26.08.2026 | Branch: glulando-lite
--
-- Zwei neue Tabellen. Bewusst NICHT neu gebaut, weil bereits vorhanden:
--   agent_proactive_queue -> Cron-Ansprache (unveraendert weiterverwenden)
--   agent_learnings       -> webapp-weite Muster
--   agent_context         -> fluechtiger Kontext (hat expires_at)
--   agent_tasks           -> KI-JOB-Queue (credits/queued/running), NICHT Nutzer-Aufgaben
--
-- Bereits auf Produktion ausgefuehrt am 26.08.2026.

-- 1) Gedaechtnis: genau eine Zeile je User + Webapp
CREATE TABLE IF NOT EXISTS member_agent_state (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  webapp_id        BIGINT NOT NULL,
  user_id          BIGINT NOT NULL,
  phase            VARCHAR(40) NOT NULL DEFAULT 'discovery',
  phase_started_at DATETIME NULL,
  profile_json     JSON NULL COMMENT 'Nische, Zeitbudget, Ziel, Abneigungen',
  plan_json        JSON NULL COMMENT 'Phasen + Meilensteine',
  decisions_json   JSON NULL COMMENT 'Getroffene Entscheidungen inkl. Begruendung',
  goal_text        VARCHAR(255) NULL,
  weekly_hours     TINYINT UNSIGNED NULL,
  last_checkin_at  DATETIME NULL,
  next_checkin_at  DATETIME NULL,
  msg_count_month  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  msg_month        CHAR(7) NULL COMMENT 'YYYY-MM, Fair-Use-Zaehler',
  status           ENUM('active','paused','ended') NOT NULL DEFAULT 'active',
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_webapp (webapp_id, user_id),
  KEY idx_checkin (status, next_checkin_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Nutzer-Aufgaben. Immer nur EINE offene Aufgabe anzeigen:
--    WHERE status='open' ORDER BY sort_order LIMIT 1
CREATE TABLE IF NOT EXISTS member_agent_steps (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  webapp_id      BIGINT NOT NULL,
  user_id        BIGINT NOT NULL,
  phase          VARCHAR(40) NULL,
  title          VARCHAR(180) NOT NULL,
  detail         TEXT NULL,
  artifact_type  VARCHAR(40) NULL COMMENT 'freebie|landingpage|sequence|content_plan',
  artifact_id    BIGINT NULL,
  status         ENUM('open','done','skipped','blocked') NOT NULL DEFAULT 'open',
  due_at         DATETIME NULL,
  done_at        DATETIME NULL,
  blocked_reason VARCHAR(255) NULL,
  sort_order     SMALLINT NOT NULL DEFAULT 0,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_status (webapp_id, user_id, status, sort_order),
  KEY idx_due (status, due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rollback (nur Entwicklung):
-- DROP TABLE IF EXISTS member_agent_steps;
-- DROP TABLE IF EXISTS member_agent_state;
