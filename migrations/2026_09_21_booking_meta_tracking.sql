-- glulando.de — Meta-Tracking pro Terminseite
-- Pixel-ID und verschluesselter Conversions-API-Token je booking_slot.
-- Beide Spalten optional: NULL bedeutet kein Tracking. Bestehende Terminseiten
-- anderer Mandanten bleiben unveraendert. Abwaertskompatibel, kein Datenumbau.
--
-- meta_capi_token_enc enthaelt nur den mit EncryptionService verschluesselten
-- Token, niemals den Klartext. Der Wert wird nie an das Frontend ausgeliefert.

ALTER TABLE booking_slots
  ADD COLUMN meta_pixel_id       VARCHAR(32) NULL DEFAULT NULL AFTER cookie_banner,
  ADD COLUMN meta_capi_token_enc TEXT        NULL DEFAULT NULL AFTER meta_pixel_id;
