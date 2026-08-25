<?php
/**
 * AutoresponderSequenceService v1.0 (25.08.2026)
 *
 * Kontakt-basierte Sequenzen des Autoresponders (Quentn-Aequivalent).
 *
 * WARUM KEINE NEUEN TABELLEN: `email_sequences` / `_steps` / `_enrollments`
 * gibt es bereits, `_enrollments` fuehrt `contact_id` und ein nullbares
 * `user_id`. Es fehlten nur Besitzer (`owner_user_id`), Herkunft (`source`)
 * und die Trigger `tag_added` / `doi_confirmed` / `ds24_purchase`.
 *
 * ABGRENZUNG ZU EmailSequenceService: dessen processQueue() joint hart auf
 * `users` und ignoriert Kontakt-Enrollments dadurch vollstaendig. Das bleibt
 * absichtlich so — die beiden Pfade koennen sich nicht gegenseitig doppelt
 * versenden. Der Versand fuer Kontakte kommt in einer eigenen Queue.
 *
 * ABGRENZUNG ZU AutoresponderService: der spricht fremde ESP an (Mailjet,
 * Quentn, KlickTipp). Aehnlicher Name, anderer Zweck.
 *
 * Alle Schreibzugriffe sind gegen webapp_id abgesichert und fail-silent.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AutoresponderSequenceService
{
    /** Trigger, die ein Mitglied selbst waehlen darf. */
    public const TRIGGERS = ['tag_added', 'doi_confirmed', 'ds24_purchase', 'manual'];

    public const MAX_STEPS = 25;

    /** Kontakte in diesen Zustaenden werden nie eingeschrieben. */
    private const BLOCKED = ['unsubscribed', 'bounced', 'complained'];

    // ────────────────────────────────────────────── Lesen

    /** Sequenzen eines Mandanten inkl. Schritt- und Empfaengerzahl. */
    public static function listFor(int $wid): array
    {
        if ($wid <= 0) return [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT s.id, s.name, s.trigger_type, s.trigger_config, s.active, s.created_at,
                        (SELECT COUNT(*) FROM email_sequence_steps st
                          WHERE st.sequence_id = s.id) AS steps,
                        (SELECT COUNT(*) FROM email_sequence_enrollments e
                          WHERE e.sequence_id = s.id AND e.contact_id IS NOT NULL
                            AND e.status = 'active') AS running,
                        (SELECT COUNT(*) FROM email_sequence_enrollments e2
                          WHERE e2.sequence_id = s.id AND e2.contact_id IS NOT NULL) AS total
                   FROM email_sequences s
                  WHERE s.webapp_id = ? AND s.source = 'autoresponder'
                  ORDER BY s.id DESC",
                [$wid]
            );
            return array_map([self::class, 'shape'], $rows ?: []);
        } catch (\Throwable $e) {
            error_log('[ArSeq] listFor: ' . $e->getMessage());
            return [];
        }
    }

    /** Eine Sequenz inkl. Schritten. Null, wenn sie dem Mandanten nicht gehoert. */
    public static function get(int $id, int $wid): ?array
    {
        $seq = self::own($id, $wid);
        if (!$seq) return null;
        try {
            $steps = Database::getInstance()->query(
                "SELECT id, step_number, delay_hours, subject, body_html, cta_url, cta_text
                   FROM email_sequence_steps WHERE sequence_id = ? ORDER BY step_number ASC",
                [$id]
            );
            $out = self::shape($seq);
            $out['steps_list'] = $steps ?: [];
            return $out;
        } catch (\Throwable $e) {
            error_log('[ArSeq] get: ' . $e->getMessage());
            return null;
        }
    }

    // ────────────────────────────────────────────── Sequenz schreiben

    public static function create(int $wid, int $ownerId, array $d): int
    {
        $name = self::cleanName($d['name'] ?? '');
        $trig = (string)($d['trigger_type'] ?? 'manual');
        if ($wid <= 0 || $name === '' || !in_array($trig, self::TRIGGERS, true)) return 0;

        try {
            return (int)Database::getInstance()->insert(
                "INSERT INTO email_sequences
                   (webapp_id, owner_user_id, source, name, trigger_type, trigger_config, active, created_at)
                 VALUES (?, ?, 'autoresponder', ?, ?, ?, 0, NOW())",
                [$wid, $ownerId ?: null, $name, $trig, self::cleanConfig($trig, $d['trigger_config'] ?? [])]
            );
        } catch (\Throwable $e) {
            error_log('[ArSeq] create: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Name, Trigger und Aktivzustand aendern. Aktivieren ist nur mit
     * mindestens einem Schritt moeglich — eine leere Sequenz waere sonst
     * scheinbar aktiv und wuerde nie etwas tun.
     */
    public static function update(int $id, int $wid, array $d): array
    {
        if (!self::own($id, $wid)) return ['ok' => false, 'msg' => 'Sequenz nicht gefunden.'];

        $set = [];
        $par = [];

        if (isset($d['name'])) {
            $name = self::cleanName($d['name']);
            if ($name === '') return ['ok' => false, 'msg' => 'Name fehlt.'];
            $set[] = 'name = ?'; $par[] = $name;
        }
        if (isset($d['trigger_type'])) {
            $trig = (string)$d['trigger_type'];
            if (!in_array($trig, self::TRIGGERS, true)) return ['ok' => false, 'msg' => 'Unbekannter Ausloeser.'];
            $set[] = 'trigger_type = ?';   $par[] = $trig;
            $set[] = 'trigger_config = ?'; $par[] = self::cleanConfig($trig, $d['trigger_config'] ?? []);
        }
        if (isset($d['active'])) {
            $on = !empty($d['active']);
            if ($on && self::stepCount($id) === 0) {
                return ['ok' => false, 'msg' => 'Ohne Schritt kann die Sequenz nicht starten.'];
            }
            $set[] = 'active = ?'; $par[] = $on ? 1 : 0;
        }
        if (!$set) return ['ok' => true, 'msg' => 'Nichts zu aendern.'];

        try {
            $par[] = $id; $par[] = $wid;
            Database::getInstance()->execute(
                "UPDATE email_sequences SET " . implode(', ', $set) . " WHERE id = ? AND webapp_id = ?",
                $par
            );
            return ['ok' => true, 'msg' => 'Gespeichert.'];
        } catch (\Throwable $e) {
            error_log('[ArSeq] update: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Speichern fehlgeschlagen.'];
        }
    }

    /** Loescht Sequenz, Schritte und Einschreibungen. */
    public static function delete(int $id, int $wid): bool
    {
        if (!self::own($id, $wid)) return false;
        try {
            $db = Database::getInstance();
            $db->execute("DELETE FROM email_sequence_enrollments WHERE sequence_id = ?", [$id]);
            $db->execute("DELETE FROM email_sequence_steps WHERE sequence_id = ?", [$id]);
            $db->execute("DELETE FROM email_sequences WHERE id = ? AND webapp_id = ?", [$id, $wid]);
            return true;
        } catch (\Throwable $e) {
            error_log('[ArSeq] delete: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── Schritte

    /** Anlegen (ohne id) oder aendern (mit id). Gibt die Step-Id zurueck. */
    public static function saveStep(int $seqId, int $wid, array $d): int
    {
        if (!self::own($seqId, $wid)) return 0;

        $subject = mb_substr(trim((string)($d['subject'] ?? '')), 0, 200);
        $body    = trim((string)($d['body_html'] ?? ''));
        if ($subject === '' || $body === '') return 0;

        $delay = (int)($d['delay_hours'] ?? 24);
        if ($delay < 0)    $delay = 0;
        if ($delay > 8760) $delay = 8760; // ein Jahr
        $ctaUrl  = mb_substr(trim((string)($d['cta_url'] ?? '')), 0, 500) ?: null;
        $ctaText = mb_substr(trim((string)($d['cta_text'] ?? '')), 0, 100) ?: null;

        try {
            $db = Database::getInstance();
            $stepId = (int)($d['id'] ?? 0);

            if ($stepId > 0) {
                $own = $db->queryOne(
                    "SELECT id FROM email_sequence_steps WHERE id = ? AND sequence_id = ?",
                    [$stepId, $seqId]
                );
                if (!$own) return 0;
                $db->execute(
                    "UPDATE email_sequence_steps
                        SET delay_hours = ?, subject = ?, body_html = ?, cta_url = ?, cta_text = ?
                      WHERE id = ? AND sequence_id = ?",
                    [$delay, $subject, $body, $ctaUrl, $ctaText, $stepId, $seqId]
                );
                return $stepId;
            }

            if (self::stepCount($seqId) >= self::MAX_STEPS) return 0;
            $next = $db->queryOne(
                "SELECT COALESCE(MAX(step_number), 0) + 1 AS n FROM email_sequence_steps WHERE sequence_id = ?",
                [$seqId]
            );
            return (int)$db->insert(
                "INSERT INTO email_sequence_steps
                   (sequence_id, step_number, delay_hours, subject, body_html, cta_url, cta_text, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                [$seqId, (int)($next->n ?? 1), $delay, $subject, $body, $ctaUrl, $ctaText]
            );
        } catch (\Throwable $e) {
            error_log('[ArSeq] saveStep: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Schritt loeschen und Nummerierung schliessen. Ohne Renumbering wuerde
     * die Queue an der Luecke stehenbleiben — sie sucht step_number + 1.
     */
    public static function deleteStep(int $stepId, int $seqId, int $wid): bool
    {
        if (!self::own($seqId, $wid) || $stepId <= 0) return false;
        try {
            $db = Database::getInstance();
            $db->execute("DELETE FROM email_sequence_steps WHERE id = ? AND sequence_id = ?", [$stepId, $seqId]);
            $rows = $db->query(
                "SELECT id FROM email_sequence_steps WHERE sequence_id = ? ORDER BY step_number ASC",
                [$seqId]
            );
            $n = 1;
            foreach ($rows ?: [] as $r) {
                $db->execute("UPDATE email_sequence_steps SET step_number = ? WHERE id = ?", [$n++, $r->id]);
            }
            if ($n === 1) {
                $db->execute("UPDATE email_sequences SET active = 0 WHERE id = ?", [$seqId]);
            }
            return true;
        } catch (\Throwable $e) {
            error_log('[ArSeq] deleteStep: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── Einschreiben

    /**
     * Einen Kontakt einschreiben. Idempotent ueber uq_enroll_contact.
     * Ohne Schritte wird nicht eingeschrieben — sonst haengt der Kontakt in
     * einer Sequenz, die nie etwas sendet.
     */
    public static function enroll(int $seqId, int $contactId, int $wid): bool
    {
        if ($seqId <= 0 || $contactId <= 0 || $wid <= 0) return false;
        try {
            $db = Database::getInstance();
            $c = $db->queryOne(
                "SELECT status FROM contacts WHERE id = ? AND webapp_id = ? LIMIT 1",
                [$contactId, $wid]
            );
            if (!$c || in_array((string)$c->status, self::BLOCKED, true)) return false;

            $first = $db->queryOne(
                "SELECT delay_hours FROM email_sequence_steps WHERE sequence_id = ? ORDER BY step_number ASC LIMIT 1",
                [$seqId]
            );
            if (!$first) return false;

            $db->execute(
                "INSERT IGNORE INTO email_sequence_enrollments
                   (sequence_id, contact_id, webapp_id, current_step, status, next_send_at, enrolled_at, created_at)
                 VALUES (?, ?, ?, 0, 'active', DATE_ADD(NOW(), INTERVAL ? HOUR), NOW(), NOW())",
                [$seqId, $contactId, $wid, (int)$first->delay_hours]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ArSeq] enroll: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Hook: ein Tag wurde vergeben. Schreibt den Kontakt in jede aktive
     * Sequenz ein, die genau auf diesen Tag hoert.
     *
     * @return int Anzahl der Einschreibungen
     */
    public static function onTagAdded(int $contactId, int $wid, string $tagKey): int
    {
        $key = TagService::normalizeKey($tagKey);
        if ($contactId <= 0 || $wid <= 0 || $key === '') return 0;
        try {
            $rows = Database::getInstance()->query(
                "SELECT id FROM email_sequences
                  WHERE webapp_id = ? AND source = 'autoresponder'
                    AND trigger_type = 'tag_added' AND active = 1
                    AND JSON_UNQUOTE(JSON_EXTRACT(trigger_config, '$.tag')) = ?",
                [$wid, $key]
            );
            $n = 0;
            foreach ($rows ?: [] as $r) {
                if (self::enroll((int)$r->id, $contactId, $wid)) $n++;
            }
            return $n;
        } catch (\Throwable $e) {
            error_log('[ArSeq] onTagAdded: ' . $e->getMessage());
            return 0;
        }
    }

    /** Hook: DOI bestaetigt. */
    public static function onConfirmed(int $contactId, int $wid): int
    {
        return self::byTrigger($contactId, $wid, 'doi_confirmed');
    }

    /** Hook: Digistore24-Kauf verbucht. */
    public static function onPurchase(int $contactId, int $wid): int
    {
        return self::byTrigger($contactId, $wid, 'ds24_purchase');
    }

    /** Laufende Einschreibung beenden (z. B. bei Kauf). */
    public static function stop(int $seqId, int $contactId, string $status = 'converted'): bool
    {
        if (!in_array($status, ['completed', 'converted', 'unsubscribed'], true)) return false;
        try {
            Database::getInstance()->execute(
                "UPDATE email_sequence_enrollments
                    SET status = ?, completed_at = NOW()
                  WHERE sequence_id = ? AND contact_id = ? AND status = 'active'",
                [$status, $seqId, $contactId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ArSeq] stop: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── intern

    private static function byTrigger(int $contactId, int $wid, string $trigger): int
    {
        if ($contactId <= 0 || $wid <= 0) return 0;
        try {
            $rows = Database::getInstance()->query(
                "SELECT id FROM email_sequences
                  WHERE webapp_id = ? AND source = 'autoresponder'
                    AND trigger_type = ? AND active = 1",
                [$wid, $trigger]
            );
            $n = 0;
            foreach ($rows ?: [] as $r) {
                if (self::enroll((int)$r->id, $contactId, $wid)) $n++;
            }
            return $n;
        } catch (\Throwable $e) {
            error_log('[ArSeq] byTrigger: ' . $e->getMessage());
            return 0;
        }
    }

    private static function own(int $id, int $wid): ?object
    {
        if ($id <= 0 || $wid <= 0) return null;
        try {
            return Database::getInstance()->queryOne(
                "SELECT * FROM email_sequences
                  WHERE id = ? AND webapp_id = ? AND source = 'autoresponder' LIMIT 1",
                [$id, $wid]
            ) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function stepCount(int $seqId): int
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT COUNT(*) AS n FROM email_sequence_steps WHERE sequence_id = ?", [$seqId]
            );
            return (int)($r->n ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private static function cleanName(string $n): string
    {
        return mb_substr(trim($n), 0, 120);
    }

    /** Nur der Tag-Schluessel ist konfigurierbar — alles andere waere Ballast. */
    private static function cleanConfig(string $trigger, $cfg): string
    {
        $out = [];
        if ($trigger === 'tag_added') {
            $tag = TagService::normalizeKey((string)(is_array($cfg) ? ($cfg['tag'] ?? '') : ''));
            if ($tag !== '') $out['tag'] = $tag;
        }
        return json_encode($out, JSON_UNESCAPED_UNICODE);
    }

    /** trigger_config als Array ausliefern — das Frontend soll kein JSON parsen. */
    private static function shape(object $r): array
    {
        $cfg = json_decode((string)($r->trigger_config ?? '{}'), true);
        return [
            'id'             => (int)$r->id,
            'name'           => (string)$r->name,
            'trigger_type'   => (string)$r->trigger_type,
            'trigger_config' => is_array($cfg) ? $cfg : [],
            'active'         => (int)$r->active === 1,
            'steps'          => (int)($r->steps ?? 0),
            'running'        => (int)($r->running ?? 0),
            'total'          => (int)($r->total ?? 0),
            'created_at'     => $r->created_at ?? null,
        ];
    }
}
