<?php
/**
 * glulando.de — ArLeadIngestController v1.0 (22.11.2026)
 *
 * Empfaengt Leads aus der Social-Media-Software (studio.michael-gluska.de).
 * Diese Software ist die Quelle der Wahrheit fuer Lead und Einwilligung:
 * der Double-Opt-In wurde dort schon geklickt, hier wird NICHT erneut
 * bestaetigt.
 *
 *   POST /api/v1/webhooks/leads        (auch /api/webhooks/leads)
 *   Authorization: Bearer <Token aus ar_lead_tokens>
 *   Idempotency-Key: lead-<id>-lead.confirmed   (wird nicht gebraucht: alles
 *                                                 hier ist idempotent)
 *
 * Ereignisse (Feld "event"):
 *   lead.confirmed     Kontakt anlegen/aktualisieren, status confirmed,
 *                      Einwilligung speichern, Tags setzen, Sequenzen und
 *                      Kampagnen starten, die auf einen NEUEN Tag hoeren.
 *   lead.unsubscribed  Kontakt sofort auf unsubscribed setzen.
 *   lead.updated       (01.12.2026) Die Software meldet geaenderte Merkmale eines BESTAETIGTEN Kontakts:
 *                      Situation (sit-...), Interesse (interesse-...), kein-angebot, gekauft-...
 *                      Nur diese verwalteten Tags werden angeglichen (fehlende hinzugefuegt, nicht mehr
 *                      gemeldete entfernt); alle anderen Tags bleiben unberuehrt. Unbekannte, abgemeldete
 *                      oder gebounce Kontakte werden nicht veraendert ("skipped"). Der Schluessel
 *                      answer_token wird am Kontakt gespeichert (Platzhalter {{answer_token}} in Briefen).
 *   mail.transactional (Dez 2026) Bestaetigungs-/Download-Mail der Software verschicken (reiner Text, Absender
 *                      `from` wenn es eine Absenderzeile des Kontos ist). Legt KEINEN Kontakt an. 409 = Adresse
 *                      gesperrt, 503 = Konto/Domain/Versandweg nicht bereit (spaeter erneut), 422 = ungueltig.
 *                      Optional `body_html`: gilt nur bei Meldungen an den Inhaber (kind owner.*).
 *   newsletter.approved  Newsletter speichern; ArNewsletterService::tick() (Cron,
 *                      jede Minute) verschickt ihn ab send_at an alle bestaetigten
 *                      Kontakte, optional nur an `audience_tags`.
 *
 * Mandant: kommt ausschliesslich aus dem Token (ar_lead_tokens.webapp_id),
 * nie aus dem Body. Ein Token kann also nie in einen fremden Mandanten
 * schreiben.
 *
 * Tags: TagService::normalizeKey macht aus "thema:ki-business" den Key
 * "thema-ki-business" (nur a-z, 0-9 und Bindestrich). Auf diesen Key hoeren
 * Sequenzen (Trigger tag_added) und Kampagnen (Startelement "Tag").
 *
 * Schutz: Ein Kontakt, der abgemeldet ist oder dessen Adresse gebounct hat,
 * wird NICHT wiederbelebt und bekommt keine Tags/Sequenzen. Die Antwort sagt
 * es ("skipped"), damit die Software es sehen kann.
 *
 * Antworten (passend zur Schnittstelle der Software):
 *   200 {"id": "<contact_id>", ...}  angenommen
 *   401 Token fehlt/falsch           dauerhaft
 *   422 Daten ungueltig              dauerhaft
 *   500 unerwarteter Fehler          vorlaeufig (die Software wiederholt)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\ContactService;
use Glulando\Services\TagService;
use Glulando\Services\AutoresponderSequenceService;
use Glulando\Services\ArFlowRunnerService;
use Glulando\Services\ArNewsletterService;

class ArLeadIngestController
{
    private const MAX_BODY = 262144;
    private const MAX_TAGS = 30;

    public function receive(array $params = []): void
    {
        $webappId = $this->authenticate();
        if ($webappId === 0) {
            $this->out(401, ['error' => 'unauthorized']);
            return;
        }

        $raw = (string)file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if (strlen($raw) > self::MAX_BODY) { $this->out(422, ['error' => 'body_too_large']); return; }
        $d = json_decode($raw, true);
        if (!is_array($d)) { $this->out(422, ['error' => 'invalid_json']); return; }

        $event = (string)($d['event'] ?? '');
        try {
            switch ($event) {
                case 'lead.confirmed':
                    $this->confirmed($webappId, $d);
                    return;
                case 'lead.unsubscribed':
                    $this->unsubscribed($webappId, $d);
                    return;
                case 'lead.updated':
                    $this->updated($webappId, $d);
                    return;
                case 'newsletter.approved':
                    $this->newsletter($webappId, $d);
                    return;
                case 'mail.transactional':
                    $this->transactional($webappId, $d);
                    return;
                default:
                    $this->out(422, ['error' => 'unsupported_event', 'event' => $event]);
                    return;
            }
        } catch (\Throwable $e) {
            error_log('[ArLeadIngest] ' . $event . ': ' . $e->getMessage());
            $this->out(500, ['error' => 'internal']);
        }
    }

    // ────────────────────────────────────────────── Ereignisse

    private function transactional(int $wid, array $d): void
    {
        $r = \Glulando\Services\ArMailSender::sendTransactional(
            $wid,
            (string)($d['to'] ?? ''),
            mb_substr((string)($d['subject'] ?? ''), 0, 250),
            mb_substr((string)($d['body_text'] ?? ''), 0, 20000),
            isset($d['from']) ? mb_substr((string)$d['from'], 0, 200) : null,
            (string)($d['kind'] ?? ''),
            is_string($d['body_html'] ?? null) ? $d['body_html'] : null
        );
        if ($r['ok']) { $this->out(200, ['id' => (string)($d['external_id'] ?? ''), 'sent' => true]); return; }
        $this->out((int)$r['code'], ['error' => $r['reason']]);
    }

    private function confirmed(int $wid, array $d): void
    {
        $email = ContactService::normalizeEmail((string)($d['email'] ?? ''));
        if (!ContactService::isValidEmail($email)) { $this->out(422, ['error' => 'invalid_email']); return; }

        $keys = $this->tagKeys($d['tags'] ?? []);
        $consent = is_array($d['consent'] ?? null) ? $d['consent'] : [];
        $source  = is_array($d['source'] ?? null) ? $d['source'] : [];
        $ext     = mb_substr((string)($d['external_id'] ?? ''), 0, 60);

        $name = trim(trim((string)($d['first_name'] ?? '')) . ' ' . trim((string)($d['last_name'] ?? '')));

        $before   = ContactService::idOf($wid, $email);
        $existing = $before > 0 ? ContactService::get($before) : null;
        $oldTags  = $before > 0 ? ContactService::tagsOf($before, $wid) : [];

        $id = ContactService::upsert($wid, $email, [
            'name'          => $name !== '' ? $name : null,
            'status'        => 'confirmed',
            'consent_proof' => 'doi',
            'consent_at'    => $this->dbTime($consent['confirmed_at'] ?? ($consent['given_at'] ?? null)),
            'source'        => 'social-media',
            'source_detail' => $ext !== '' ? $ext : null,
            'meta'          => [
                'consent_text'    => isset($consent['text']) ? mb_substr((string)$consent['text'], 0, 1000) : null,
                'consent_version' => $consent['version'] ?? null,
                'consent_given'   => $consent['given_at'] ?? null,
                'consent_ip_hash' => $consent['ip_hash'] ?? null,
                'origin'          => [
                    'platform' => $source['platform'] ?? null,
                    'freebie'  => $source['freebie'] ?? null,
                    'word'     => $source['word'] ?? null,
                    'landing'  => $source['landing'] ?? null,
                ],
            ],
        ]);
        if ($id <= 0) { $this->out(500, ['error' => 'contact_failed']); return; }

        // Bestehender Kontakt: Status nach dem Upsert pruefen. Gesperrte werden nie wiederbelebt.
        $cur = ContactService::get($id);
        $status = $cur ? (string)$cur->status : 'confirmed';
        if (in_array($status, ['unsubscribed', 'bounced', 'complained'], true)) {
            $this->out(200, ['id' => (string)$id, 'status' => $status, 'skipped' => true]);
            return;
        }
        if ($status !== 'confirmed') ContactService::confirm($wid, $email);
        $this->storeAnswerToken($id, $d['answer_token'] ?? null);

        $added = [];
        foreach ($keys as $k) {
            ContactService::tag($id, $wid, $k, 'social-media');
            if (!in_array($k, $oldTags, true)) $added[] = $k;
        }

        // Nur fuer wirklich neue Tags etwas starten, sonst wuerde ein
        // wiederholter Aufruf dieselbe Serie ein zweites Mal anstossen.
        $started = 0;
        foreach ($added as $k) {
            try { $started += (int)AutoresponderSequenceService::onTagAdded($id, $wid, $k); }
            catch (\Throwable $e) { error_log('[ArLeadIngest] seq: ' . $e->getMessage()); }
            try { $started += (int)ArFlowRunnerService::onTagAdded($id, $wid, $k); }
            catch (\Throwable $e) { error_log('[ArLeadIngest] flow: ' . $e->getMessage()); }
        }

        $this->out(200, [
            'id'       => (string)$id,
            'created'  => $existing === null,
            'tags'     => ContactService::tagsOf($id, $wid),
            'added'    => $added,
            'started'  => $started,
        ]);
    }

    /** Tag-Keys, die die Software verwaltet und bei lead.updated angleicht. */
    private function isManaged(string $key): bool
    {
        return $key === 'kein-angebot' || str_starts_with($key, 'sit-') || str_starts_with($key, 'interesse-') || str_starts_with($key, 'gekauft-');
    }

    /** Persoenlicher Antwort-Schluessel (32 Zeichen, hex) in contacts.meta; wird in Briefen fuer {{answer_token}} eingesetzt. */
    private function storeAnswerToken(int $contactId, $token): void
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/', $token)) return;
        try {
            $db  = Database::getInstance();
            $row = $db->queryOne('SELECT meta FROM contacts WHERE id = ?', [$contactId]);
            $meta = $row && $row->meta ? json_decode((string)$row->meta, true) : [];
            if (!is_array($meta)) $meta = [];
            if (($meta['answer_token'] ?? null) === $token) return;
            $meta['answer_token'] = $token;
            $db->execute('UPDATE contacts SET meta = ? WHERE id = ?', [json_encode($meta, JSON_UNESCAPED_UNICODE), $contactId]);
        } catch (\Throwable $e) {
            error_log('[ArLeadIngest] token: ' . $e->getMessage());
        }
    }

    private function updated(int $wid, array $d): void
    {
        $email = ContactService::normalizeEmail((string)($d['email'] ?? ''));
        if (!ContactService::isValidEmail($email)) { $this->out(422, ['error' => 'invalid_email']); return; }

        $id = ContactService::idOf($wid, $email);
        $cur = $id > 0 ? ContactService::get($id) : null;
        if (!$cur) { $this->out(200, ['id' => null, 'skipped' => true, 'reason' => 'unknown_contact']); return; }
        $status = (string)$cur->status;
        if ($status !== 'confirmed') { $this->out(200, ['id' => (string)$id, 'status' => $status, 'skipped' => true]); return; }

        $want = [];
        foreach ($this->tagKeys($d['tags'] ?? []) as $k) if ($this->isManaged($k)) $want[$k] = true;
        $have = array_flip(array_filter(ContactService::tagsOf($id, $wid), fn($k) => $this->isManaged((string)$k)));

        $added = []; $removed = [];
        foreach (array_keys($want) as $k) {
            if (!isset($have[$k])) { ContactService::tag($id, $wid, $k, 'social-media'); $added[] = $k; }
        }
        foreach (array_keys($have) as $k) {
            if (!isset($want[$k])) { ContactService::untag($id, $wid, (string)$k); $removed[] = $k; }
        }
        $this->storeAnswerToken($id, $d['answer_token'] ?? null);

        $this->out(200, ['id' => (string)$id, 'added' => $added, 'removed' => $removed]);
    }

    private function unsubscribed(int $wid, array $d): void
    {
        $email = ContactService::normalizeEmail((string)($d['email'] ?? ''));
        if (!ContactService::isValidEmail($email)) { $this->out(422, ['error' => 'invalid_email']); return; }

        $id = ContactService::idOf($wid, $email);
        if ($id > 0) ContactService::unsubscribe($wid, $email);
        // Unbekannte Adresse ist kein Fehler: das Ziel (kein Versand) ist erreicht.
        $this->out(200, ['id' => $id > 0 ? (string)$id : null, 'status' => 'unsubscribed']);
    }

    private function newsletter(int $wid, array $d): void
    {
        $r = ArNewsletterService::ingest($wid, $d, $this->dbTime($d['send_at'] ?? null));
        if (empty($r['ok'])) { $this->out(422, ['error' => (string)($r['error'] ?? 'invalid')]); return; }
        $this->out(200, $r['body']);
    }

    // ────────────────────────────────────────────── intern

    /** Mandant aus dem Bearer-Token. 0 = nicht angemeldet. */
    private function authenticate(): int
    {
        $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($h === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strcasecmp($k, 'Authorization') === 0) { $h = (string)$v; break; }
            }
        }
        if (!preg_match('/^Bearer\s+([A-Za-z0-9_\-]{32,200})$/', trim($h), $m)) return 0;

        try {
            $db  = Database::getInstance();
            $row = $db->queryOne(
                'SELECT id, webapp_id FROM ar_lead_tokens WHERE token_hash = ? AND active = 1 LIMIT 1',
                [hash('sha256', $m[1])]
            );
            if (!$row) return 0;
            $db->execute('UPDATE ar_lead_tokens SET last_used_at = NOW() WHERE id = ?', [(int)$row->id]);
            return (int)$row->webapp_id;
        } catch (\Throwable $e) {
            error_log('[ArLeadIngest] auth: ' . $e->getMessage());
            return 0;
        }
    }

    /** @return string[] normalisierte, eindeutige Tag-Keys */
    private function tagKeys($tags): array
    {
        if (!is_array($tags)) return [];
        $out = [];
        foreach (array_slice($tags, 0, self::MAX_TAGS) as $t) {
            if (!is_string($t)) continue;
            $k = TagService::normalizeKey($t);
            if ($k !== '') $out[$k] = true;
        }
        return array_keys($out);
    }

    /** ISO-8601 -> Datum/Zeit in der Zeitzone des Servers (wie NOW()). */
    private function dbTime($iso): ?string
    {
        if (!is_string($iso) || $iso === '') return null;
        try {
            $dt = new \DateTime($iso);
            $dt->setTimezone(new \DateTimeZone(date_default_timezone_get()));
            return $dt->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function out(int $status, array $body): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($body, JSON_UNESCAPED_UNICODE);
    }
}
