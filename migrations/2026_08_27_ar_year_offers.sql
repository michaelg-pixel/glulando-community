-- ar_year_* — Angebotsmotor der Dauer-Kampagne (27.08.2026)
--
-- Bereits auf der Produktivdatenbank ausgefuehrt. Liegt hier, damit eine
-- neue Umgebung denselben Stand aufbauen kann.
--
-- WARUM DREI TABELLEN:
--   offers  Die Angebotsbibliothek. Steht EINMAL je Kampagne, nicht je
--           Kontakt — 30 Links sollen nicht 30-mal pro Empfaenger liegen.
--   mails   Die Textbibliothek. Ein Angebot bekommt mehrere Aufhaenger
--           ("nutzen", "fehler", "vergleich" ...), damit dasselbe Angebot
--           im Jahr mehrfach laufen kann, ohne dass jemand die Wiederholung
--           bemerkt. Getrennt von offers, weil Texte nach und nach im
--           Hintergrund entstehen, das Angebot aber sofort verfuegbar ist.
--   sends   Das Gedaechtnis je Kontakt: was ging raus, was wurde geklickt.
--           Daraus rechnet ArOfferPicker Interesse und Ermuedung.
--
-- Collation durchgehend utf8mb4_unicode_ci wie contacts — sonst scheitern
-- spaetere JOINs ueber Textspalten an gemischten Sortierregeln.

CREATE TABLE IF NOT EXISTS ar_year_offers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  flow_id INT UNSIGNED NOT NULL,
  webapp_id INT UNSIGNED NOT NULL,
  url VARCHAR(500) NOT NULL,
  title VARCHAR(140) NOT NULL DEFAULT '',
  topics JSON NULL,                                   -- Schlagworte fuer die Interessenmessung
  months JSON NULL,                                   -- passende Kalendermonate, 1..12
  strength TINYINT UNSIGNED NOT NULL DEFAULT 5,       -- 1..10, Ertragserwartung
  hook VARCHAR(200) NOT NULL DEFAULT '',
  product_id VARCHAR(40) NOT NULL DEFAULT '',
  source VARCHAR(10) NOT NULL DEFAULT '',
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_flow (flow_id, status),
  KEY idx_wid (webapp_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ar_year_mails (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  flow_id INT UNSIGNED NOT NULL,
  offer_id INT UNSIGNED NOT NULL,
  angle VARCHAR(40) NOT NULL DEFAULT 'nutzen',
  subject VARCHAR(200) NOT NULL DEFAULT '',
  body_html MEDIUMTEXT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'ready',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  -- Ein Aufhaenger je Angebot genau einmal. Verhindert, dass ein
  -- wiederholter Hintergrundlauf denselben Text ein zweites Mal schreibt.
  UNIQUE KEY uq_offer_angle (offer_id, angle),
  KEY idx_flow (flow_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ar_year_sends (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  flow_id INT UNSIGNED NOT NULL,
  contact_id INT UNSIGNED NOT NULL,
  offer_id INT UNSIGNED NOT NULL,
  mail_id INT UNSIGNED NOT NULL DEFAULT 0,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  clicked_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_contact (contact_id, sent_at),
  KEY idx_contact_offer (contact_id, offer_id),
  KEY idx_flow (flow_id, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
