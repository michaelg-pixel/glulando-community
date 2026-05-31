<?php
/**
 * Leadtabo — KI-Vorqualifizierung
 * Path: public/leadtabo/lib/qualifier.php
 *
 * Führt den Qualifizierungs-Chat zwischen Website-Besucher und KI.
 * Der System-Prompt wird aus der Wissensakte (leadtabo_knowledge) +
 * Nische gebaut. Die KI qualifiziert freundlich (Bedarf, Budget, Timing)
 * und hängt bei genug Infos einen versteckten JSON-Block an, aus dem
 * Score + Lead-Daten extrahiert werden.
 *
 * EU-AI-Act Art. 50: Die KI gibt sich als KI-Assistent zu erkennen.
 *
 * Version: 1.0
 */

namespace Leadtabo;

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/claude.php';
require_once __DIR__ . '/config.php';

if (!class_exists('Leadtabo\\Qualifier')) {

final class Qualifier
{
    private const MAX_TURNS = 12; // Schutz gegen Endlos-Chats

    /** Tenant per Slug (öffentlicher Zugriff übers Widget). */
    public static function tenantBySlug(string $slug): ?object
    {
        $slug = preg_replace('/[^a-z0-9\-]/', '', strtolower($slug));
        if ($slug === '') {
            return null;
        }
        return Db::queryOne(
            "SELECT id, slug, company_name, niche, brand_primary, status
             FROM leadtabo_tenants WHERE slug = ? LIMIT 1",
            [$slug]
        );
    }

    /**
     * Verarbeitet eine Besucher-Nachricht, gibt KI-Antwort + Status zurück.
     * @return array{reply:string, score:?int, done:bool}
     */
    public static function handle(object $tenant, string $sessionId, string $userMessage): array
    {
        $tenantId = (int)$tenant->id;
        $sessionId = preg_replace('/[^a-zA-Z0-9]/', '', $sessionId);
        $userMessage = trim(mb_substr($userMessage, 0, 1500));
        if ($sessionId === '' || $userMessage === '') {
            return ['reply' => 'Bitte schreib mir kurz, worum es geht.', 'score' => null, 'done' => false];
        }

        // Verlauf laden / anlegen
        $conv = Db::queryOne(
            'SELECT id, messages, lead_status FROM leadtabo_conversations
             WHERE tenant_id = ? AND session_id = ? LIMIT 1',
            [$tenantId, $sessionId]
        );
        $history = [];
        if ($conv && !empty($conv->messages)) {
            $decoded = json_decode($conv->messages, true);
            if (is_array($decoded)) {
                $history = $decoded;
            }
        }

        // Turn-Limit
        $userTurns = count(array_filter($history, fn($m) => ($m['role'] ?? '') === 'user'));
        if ($userTurns >= self::MAX_TURNS) {
            return [
                'reply' => 'Vielen Dank! Ich habe alle wichtigen Infos. Das Team meldet sich in Kürze persönlich bei dir.',
                'score' => null, 'done' => true,
            ];
        }

        $history[] = ['role' => 'user', 'content' => $userMessage];

        // KI fragen
        $system = self::buildSystemPrompt($tenant);
        try {
            $r = Ai::chat($system, $history, Ai::MODEL_FAST, 0.6, 700);
            Ai::logUsage($tenantId, $r['tokens'] ?? 0, 'qualify', $r['model'] ?? '');
        } catch (\Throwable $e) {
            error_log('[Leadtabo Qualifier] ' . $e->getMessage());
            return ['reply' => 'Entschuldige, gerade gibt es ein technisches Problem. Bitte versuch es gleich nochmal.', 'score' => null, 'done' => false];
        }

        $raw = $r['content'] ?? '';
        [$reply, $extract] = self::splitReply($raw);

        $history[] = ['role' => 'assistant', 'content' => $reply];

        // Score / Lead-Status bestimmen
        $score = isset($extract['score']) ? max(0, min(100, (int)$extract['score'])) : null;
        $done  = !empty($extract['done']);
        $status = 'open';
        if ($done) {
            $status = ($score !== null && $score >= 50) ? 'qualified' : 'unqualified';
        }

        // Speichern
        $convId = self::persist($tenantId, $sessionId, $conv, $history, $score, $status);

        // Bei Abschluss + qualifiziert: Lead anlegen
        if ($done && $status === 'qualified' && $convId) {
            self::createLead($tenantId, $convId, $score, $extract);
        }

        return ['reply' => $reply, 'score' => $score, 'done' => $done];
    }

    /** System-Prompt aus Wissensakte + Nische. */
    private static function buildSystemPrompt(object $tenant): string
    {
        $company = $tenant->company_name ?: 'das Unternehmen';
        $nicheLabel = Config::nicheLabel($tenant->niche) ?? $tenant->niche;

        $k = Db::queryOne(
            'SELECT summary, services, usps, target_group, tone
             FROM leadtabo_knowledge WHERE tenant_id = ? AND status = "ok" LIMIT 1',
            [(int)$tenant->id]
        );

        $ctx = "Unternehmen: {$company} (Branche: {$nicheLabel}).\n";
        if ($k) {
            if (!empty($k->summary)) {
                $ctx .= "Über das Unternehmen: {$k->summary}\n";
            }
            $services = json_decode((string)$k->services, true);
            if (is_array($services) && $services) {
                $ctx .= "Leistungen: " . implode(', ', array_slice($services, 0, 8)) . "\n";
            }
            if (!empty($k->target_group)) {
                $ctx .= "Zielgruppe: {$k->target_group}\n";
            }
            if (!empty($k->tone)) {
                $ctx .= "Bevorzugte Tonalität: {$k->tone}\n";
            }
        }

        return
            "Du bist der freundliche KI-Assistent von {$company}. Du hilfst Website-Besuchern "
          . "und qualifizierst Anfragen vor. Sprich locker, hilfsbereit und auf Deutsch (Du-Form).\n\n"
          . "WICHTIG (Transparenzpflicht): Wenn du im allerersten Satz begrüßt, mach klar, dass du "
          . "ein KI-Assistent bist.\n\n"
          . "KONTEXT:\n{$ctx}\n"
          . "DEINE AUFGABE:\n"
          . "- Finde freundlich heraus: Was genau braucht die Person? Wie dringend (Timing)? "
          . "Grobes Budget/Umfang? Und Kontaktdaten (Name + E-Mail oder Telefon)?\n"
          . "- Stelle immer nur EINE Frage pro Nachricht. Halte Antworten kurz (2-4 Sätze).\n"
          . "- Erfinde KEINE Leistungen oder Preise, die nicht im Kontext stehen. Bei Unsicherheit "
          . "sag, dass sich das Team persönlich meldet.\n\n"
          . "ABSCHLUSS: Sobald du Bedarf, Timing UND Kontaktdaten hast, bedanke dich und hänge "
          . "GANZ AM ENDE deiner Nachricht einen versteckten Block an (der Nutzer sieht ihn nicht):\n"
          . "##LEAD## {\"done\":true,\"score\":0-100,\"name\":\"\",\"email\":\"\",\"phone\":\"\","
          . "\"budget\":\"\",\"timing\":\"\",\"summary\":\"kurz\"} ##LEAD##\n"
          . "Der Score bewertet die Qualität (0=unpassend, 100=heißer Lead). Solange du noch "
          . "Infos sammelst, hänge KEINEN Block an.";
    }

    /** Trennt sichtbare Antwort vom ##LEAD##-JSON-Block. */
    private static function splitReply(string $raw): array
    {
        $extract = [];
        if (preg_match('/##LEAD##\s*(\{.*?\})\s*##LEAD##/s', $raw, $m)) {
            $decoded = json_decode($m[1], true);
            if (is_array($decoded)) {
                $extract = $decoded;
            }
            $raw = trim(preg_replace('/##LEAD##.*?##LEAD##/s', '', $raw));
        }
        return [trim($raw), $extract];
    }

    private static function persist(int $tenantId, string $sessionId, ?object $conv, array $history, ?int $score, string $status): int
    {
        $json = json_encode($history, JSON_UNESCAPED_UNICODE);
        try {
            if ($conv) {
                Db::execute(
                    'UPDATE leadtabo_conversations
                     SET messages = ?, lead_score = ?, lead_status = ?, updated_at = NOW()
                     WHERE id = ?',
                    [$json, $score, $status, (int)$conv->id]
                );
                return (int)$conv->id;
            }
            return Db::insert(
                'INSERT INTO leadtabo_conversations
                    (tenant_id, session_id, messages, lead_score, lead_status, ip_hash)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$tenantId, $sessionId, $json, $score, $status, Db::ipHash()]
            );
        } catch (\Throwable $e) {
            error_log('[Leadtabo Qualifier] persist: ' . $e->getMessage());
            return $conv ? (int)$conv->id : 0;
        }
    }

    private static function createLead(int $tenantId, int $convId, ?int $score, array $x): void
    {
        // Doppelte Leads pro Conversation vermeiden
        $exists = Db::queryOne(
            'SELECT id FROM leadtabo_qualified_leads WHERE conversation_id = ? LIMIT 1',
            [$convId]
        );
        if ($exists) {
            return;
        }
        try {
            Db::insert(
                'INSERT INTO leadtabo_qualified_leads
                    (tenant_id, conversation_id, name, email, phone, summary, budget, timing, lead_score)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $tenantId, $convId,
                    mb_substr((string)($x['name'] ?? ''), 0, 190) ?: null,
                    mb_substr((string)($x['email'] ?? ''), 0, 190) ?: null,
                    mb_substr((string)($x['phone'] ?? ''), 0, 64) ?: null,
                    mb_substr((string)($x['summary'] ?? ''), 0, 2000) ?: null,
                    mb_substr((string)($x['budget'] ?? ''), 0, 120) ?: null,
                    mb_substr((string)($x['timing'] ?? ''), 0, 120) ?: null,
                    $score,
                ]
            );
            Db::audit('lead.qualified', ['score' => $score], $tenantId);
        } catch (\Throwable $e) {
            error_log('[Leadtabo Qualifier] createLead: ' . $e->getMessage());
        }
    }
}

} // class_exists guard
