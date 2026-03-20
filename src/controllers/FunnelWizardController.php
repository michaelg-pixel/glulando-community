<?php
/**
 * FunnelWizardController v2.0 — KI-Coach statt starrer Assistent
 * - Echte KI-Antworten via AiService + RAG
 * - Gesprächsverlauf (Memory) über State
 * - Credits-System angebunden
 * - Coaching-Persönlichkeit
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\FunnelTemplateService;

class FunnelWizardController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->rag = new RagService();
    }

    /** POST /funnels/wizard/chat */
    public function chat(array $params = []): void
    {
        $user = $this->user();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->json();
        $msg = trim($input['message'] ?? '');
        $state = $input['state'] ?? [];
        $action = $input['action'] ?? null;
        $history = $state['history'] ?? [];

        // Erste Nachricht: Begruessung
        if (empty($history) && empty($msg) && !$action) {
            $greet = "Hey! Ich bin dein Funnel-Coach.\n\nErzaehl mir kurz: Was ist dein Business, was verkaufst du, und was willst du mit deinem Funnel erreichen? Je mehr du mir sagst, desto besser kann ich dir helfen.";
            $history[] = ['role' => 'assistant', 'content' => $greet];
            $state['history'] = $history;
            $state['phase'] = 'discovery';
            Response::success([
                'reply' => $greet,
                'phase' => 'discovery',
                'state' => $state,
                'buttons' => [
                    ['label' => 'Kunden gewinnen', 'action' => 'goal:kunden'],
                    ['label' => 'Produkt verkaufen', 'action' => 'goal:verkauf'],
                    ['label' => 'E-Mail-Liste aufbauen', 'action' => 'goal:leads'],
                    ['label' => 'Eigene Idee', 'action' => 'goal:custom'],
                ],
            ]);
            return;
        }

        // Action-Buttons in Text umwandeln
        if ($action && empty($msg)) {
            $msg = match (true) {
                str_starts_with($action, 'goal:') => match (substr($action, 5)) {
                    'kunden' => 'Ich will neue Kunden gewinnen',
                    'verkauf' => 'Ich will ein digitales Produkt verkaufen',
                    'leads' => 'Ich will eine E-Mail-Liste aufbauen',
                    default => 'Ich habe eine eigene Idee',
                },
                $action === 'create' => 'Ja, erstelle den Funnel!',
                $action === 'adjust' => 'Ich moechte etwas anpassen',
                default => $action,
            };
        }

        if (empty($msg)) {
            Response::success(['reply' => 'Was moechtest du mir sagen?', 'state' => $state, 'phase' => $state['phase'] ?? 'discovery']);
            return;
        }

        // User-Nachricht zur History hinzufuegen
        $history[] = ['role' => 'user', 'content' => $msg];

        // RAG-Kontext holen (Nische, Funnel-Wissen)
        $ragCtx = $this->getRagContext($wid, $msg, $state);

        // Credits pruefen
        $credits = $this->getCredits($wid);

        // Phase ermitteln
        $phase = $this->detectPhase($state, $msg);
        $state['phase'] = $phase;

        // KI-Antwort generieren
        $aiReply = $this->coachReply($wid, $history, $state, $ragCtx, $credits, $phase);

        // State aus KI-Antwort extrahieren
        $this->extractState($state, $msg, $aiReply);

        $history[] = ['role' => 'assistant', 'content' => $aiReply];
        $state['history'] = $history;

        // Buttons basierend auf Phase
        $buttons = $this->phaseButtons($phase, $state);

        // Trigger Create wenn Phase = confirm und User bestaetigt
        $triggerCreate = false;
        if ($phase === 'confirm' && $this->isConfirmation($msg)) {
            $triggerCreate = true;
        }

        // Credit-Kosten (1 Credit pro Wizard-Nachricht)
        $this->deductCredit($wid, $user->sub, 'funnel_wizard_chat');

        Response::success([
            'reply' => $aiReply,
            'phase' => $phase,
            'state' => $state,
            'buttons' => $buttons,
            'trigger_create' => $triggerCreate,
            'credits_remaining' => $credits - 1,
        ]);
    }

    /** POST /funnels/wizard/generate */
    public function generate(array $params = []): void
    {
        $user = $this->user();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->json();
        $state = $input['state'] ?? [];

        $tpl = $this->recommendTemplate($state);
        $niche = $state['niche'] ?? '';
        $price = $state['price_range'] ?? '297';
        $title = $state['funnel_title'] ?? ($niche ? $niche . ' Funnel' : 'Mein Funnel');

        $funnelId = $this->db->insert(
            "INSERT INTO funnels (webapp_id, title, description, template_type, status, settings, created_by) VALUES (?, ?, ?, ?, 'draft', ?, ?)",
            [$wid, $title, $state['goal'] ?? '', $tpl, json_encode(['wizard_state' => $state, 'niche' => $niche, 'price' => $price]), $user->sub]
        );

        $tplService = new FunnelTemplateService();
        $stepCount = $tplService->applyTemplate($funnelId, $tpl, $wid, $user->sub, $niche, $price);

        Response::success([
            'funnel_id' => $funnelId,
            'steps' => $stepCount,
            'credits' => 3 + ($stepCount * 2),
            'template' => $tpl,
        ], 'Funnel erstellt!');
    }

    // ── KI-Coach Antwort ─────────────────────────────

    private function coachReply(int $wid, array $history, array $state, string $ragCtx, int $credits, string $phase): string
    {
        $phaseInstr = match ($phase) {
            'discovery' => "Finde heraus: Was ist das Business? Nische? Zielgruppe? Was wird verkauft? Preis? Frage gezielt nach fehlenden Infos. Merke dir was der User sagt.",
            'planning' => "Schlage einen konkreten Funnel-Typ vor (webinar/vsl/course/optin/challenge/tripwire). Erklaere WARUM dieser passt. Frage ob Telefonie oder spezielle Zahlungsanbieter gewuenscht.",
            'preview' => "Fasse den Funnel-Plan zusammen: Steps, geschaetzte Credits, Funnel-Typ. Frage ob erstellt werden soll.",
            'confirm' => "Bestaetigung einholen. Wenn User Ja sagt, antworte mit: 'Perfekt! Ich erstelle jetzt deinen Funnel...'",
            default => "Fuehre das Gespraech weiter basierend auf dem Kontext.",
        };

        $system = <<<PROMPT
Du bist ein erfahrener Funnel-Coach auf der Plattform Glulando. Du sprichst Deutsch, duzt, bist motivierend aber direkt.

DEINE ROLLE:
- Du bist ein Coach, kein Bot. Reagiere empathisch auf das was der User sagt.
- Merke dir alles was der User gesagt hat und beziehe dich darauf.
- Stelle gezielte Fragen um den perfekten Funnel zu planen.
- Gib konkrete Empfehlungen basierend auf Nische und Preis.
- Halte Antworten kurz (3-5 Saetze), praegnant, motivierend.
- Verwende **Fettschrift** fuer wichtige Begriffe.

AKTUELLE PHASE: {$phase}
AUFGABE: {$phaseInstr}

BISHERIGER KONTEXT:
- Nische: {$state['niche']}
- Ziel: {$state['goal']}
- Preis: {$state['price_range']}
- Empfohlener Funnel: {$state['template']}
- Credits verfuegbar: {$credits}

RAG-WISSEN:
{$ragCtx}

REGELN:
- Maximal 5 Saetze pro Antwort
- Immer eine Frage oder klaren naechsten Schritt anbieten
- Credits-Info nur erwaehnen wenn relevant
- Kein Englisch
PROMPT;

        // History auf letzte 10 Nachrichten kuerzen (Token sparen)
        $shortHistory = array_slice($history, -10);
        $messages = [];
        foreach ($shortHistory as $h) {
            $messages[] = ['role' => $h['role'], 'content' => $h['content']];
        }

        try {
            $result = $this->ai->chat($system, $messages, '', $wid, 0.7, 300);
            return trim($result['content'] ?? 'Entschuldigung, da ist etwas schiefgelaufen. Probier es nochmal.');
        } catch (\Throwable $e) {
            error_log("FunnelWizard AI error: " . $e->getMessage());
            return "Hmm, da gab es ein technisches Problem. Erzaehl mir trotzdem mehr — was ist dein Ziel?";
        }
    }

    private function getRagContext(int $wid, string $msg, array $state): string
    {
        $query = implode(' ', array_filter([$state['niche'] ?? '', $state['goal'] ?? '', $msg]));
        try {
            $results = $this->rag->search($wid, $query, 3);
            if (empty($results)) return 'Kein spezifisches Wissen gefunden.';
            return implode("\n", array_map(fn($r) => $r['content'] ?? '', $results));
        } catch (\Throwable $e) {
            return '';
        }
    }

    // ── Phase Detection ──────────────────────────────

    private function detectPhase(array $state, string $msg): string
    {
        $has = fn($k) => !empty($state[$k]);
        if ($this->isConfirmation($msg) && $has('template')) return 'confirm';
        if ($has('niche') && $has('goal') && $has('price_range') && $has('template')) return 'preview';
        if ($has('niche') && $has('goal') && $has('price_range')) return 'planning';
        if ($has('niche') && $has('goal')) return 'planning';
        return 'discovery';
    }

    private function isConfirmation(string $msg): bool
    {
        $lower = mb_strtolower($msg);
        return preg_match('/\b(ja|erstell|los|mach|bitte|go|start|ok|perfekt)\b/', $lower) === 1;
    }

    // ── State Extraction ─────────────────────────────

    private function extractState(array &$state, string $msg, string $reply): void
    {
        $lower = mb_strtolower($msg);

        // Nische erkennen
        if (empty($state['niche'])) {
            $niches = ['fitness' => 'Fitness & Gesundheit', 'coaching' => 'Business-Coaching', 'marketing' => 'Online-Marketing', 'abnehm' => 'Fitness & Gesundheit', 'ernaehr' => 'Ernaehrung', 'business' => 'Business-Coaching', 'immobil' => 'Immobilien', 'finanzen' => 'Finanzen', 'yoga' => 'Yoga & Wellness'];
            foreach ($niches as $k => $v) {
                if (str_contains($lower, $k)) { $state['niche'] = $v; break; }
            }
        }

        // Ziel erkennen
        if (empty($state['goal'])) {
            if (str_contains($lower, 'kund')) $state['goal'] = 'Neue Kunden gewinnen';
            elseif (str_contains($lower, 'verkauf') || str_contains($lower, 'kurs') || str_contains($lower, 'produkt')) $state['goal'] = 'Digitales Produkt verkaufen';
            elseif (str_contains($lower, 'mail') || str_contains($lower, 'lead') || str_contains($lower, 'liste')) $state['goal'] = 'E-Mail-Liste aufbauen';
            elseif (str_contains($lower, 'coaching') || str_contains($lower, 'beratung')) $state['goal'] = 'Coaching verkaufen';
        }

        // Preis erkennen
        if (empty($state['price_range'])) {
            if (preg_match('/(\d{2,5})\s*(eur|euro|\x{20ac})/iu', $msg, $m)) {
                $p = (int)$m[1];
                $state['price_range'] = $p < 50 ? 'Kostenlos/Guenstig' : ($p < 300 ? '47-297 EUR' : ($p < 1500 ? '500-1.500 EUR' : '1.500+ EUR'));
            }
            if (str_contains($lower, 'kostenlos') || str_contains($lower, 'gratis') || str_contains($lower, 'freebie')) $state['price_range'] = 'Kostenlos';
        }

        // Template empfehlen
        if (empty($state['template']) && !empty($state['goal']) && !empty($state['price_range'])) {
            $state['template'] = $this->recommendTemplate($state);
        }

        // Funnel-Titel
        if (empty($state['funnel_title']) && !empty($state['niche'])) {
            $state['funnel_title'] = $state['niche'] . ' Funnel';
        }
    }

    private function recommendTemplate(array $s): string
    {
        $price = $s['price_range'] ?? '';
        $goal = mb_strtolower($s['goal'] ?? '');
        if (str_contains($goal, 'mail') || str_contains($goal, 'lead') || $price === 'Kostenlos') return 'optin';
        if (str_contains($price, '1.500') || str_contains($goal, 'coaching') || str_contains($goal, 'high')) return 'vsl';
        if (str_contains($goal, 'kurs') || str_contains($goal, 'course')) return 'course';
        if (str_contains($goal, 'challenge')) return 'challenge';
        return 'webinar';
    }

    // ── Phase Buttons ────────────────────────────────

    private function phaseButtons(string $phase, array $state): array
    {
        return match ($phase) {
            'preview', 'confirm' => [
                ['label' => 'Ja, erstellen!', 'action' => 'create', 'primary' => true],
                ['label' => 'Etwas anpassen', 'action' => 'adjust'],
            ],
            'planning' => [],  // KI fragt selbst
            default => [],
        };
    }

    // ── Credits ──────────────────────────────────────

    private function getCredits(int $wid): int
    {
        $row = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return (int)($row->balance ?? 0);
    }

    private function deductCredit(int $wid, int $userId, string $action): void
    {
        try {
            $cost = $this->db->queryOne("SELECT credits_per_use FROM credit_costs WHERE action_key = ?", [$action]);
            $amount = (int)($cost->credits_per_use ?? 1);
            $this->db->execute("UPDATE webapp_credits SET balance = GREATEST(0, balance - ?) WHERE webapp_id = ?", [$amount, $wid]);
            $this->db->insert("INSERT INTO credit_transactions (webapp_id, user_id, amount, type, description, created_at) VALUES (?, ?, ?, 'debit', ?, NOW())", [$wid, $userId, -$amount, "Funnel-Wizard Chat"]);
        } catch (\Throwable $e) { /* silent */ }
    }

    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
