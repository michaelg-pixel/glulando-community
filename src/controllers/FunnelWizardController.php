<?php
/**
 * FunnelWizardController v2.4
 * v2.4: Content-Pipeline — KI-Texte + KI-Bilder fuer alle Funnel-Seiten
 * v2.3: recommendTemplate kennt alle Templates, kein doppelter Split-Test
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\FunnelTemplateService;
use Glulando\Services\FunnelContentPipeline;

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

    public function chat(array $params = []): void
    {
        $user    = $this->user();
        $wid     = $GLOBALS['webapp_id'] ?? 0;
        $input   = $this->json();
        $msg     = trim($input['message'] ?? '');
        $state   = $input['state'] ?? [];
        $action  = $input['action'] ?? null;
        $history = $state['history'] ?? [];

        if (empty($history) && empty($msg) && !$action) {
            $greet = "Hey! Ich bin dein Funnel-Coach.\n\nErzaehl mir kurz: Was ist dein Business, was verkaufst du, und was willst du mit deinem Funnel erreichen?";
            $history[] = ['role' => 'assistant', 'content' => $greet];
            $state['history'] = $history;
            $state['phase'] = 'discovery';
            Response::success(['reply' => $greet, 'phase' => 'discovery', 'state' => $state,
                'buttons' => [
                    ['label' => 'Kunden gewinnen',      'action' => 'goal:kunden'],
                    ['label' => 'Produkt verkaufen',     'action' => 'goal:verkauf'],
                    ['label' => 'E-Mail-Liste aufbauen', 'action' => 'goal:leads'],
                    ['label' => 'Eigene Idee',           'action' => 'goal:custom'],
                ],
            ]);
            return;
        }

        if ($action && empty($msg)) {
            $msg = match (true) {
                str_starts_with($action, 'goal:') => match (substr($action, 5)) {
                    'kunden'  => 'Ich will neue Kunden gewinnen',
                    'verkauf' => 'Ich will ein digitales Produkt verkaufen',
                    'leads'   => 'Ich will eine E-Mail-Liste aufbauen',
                    default   => 'Ich habe eine eigene Idee',
                },
                str_starts_with($action, 'tpl:') => 'Ich moechte den ' . substr($action, 4) . '-Funnel',
                $action === 'create'       => 'Ja, erstelle den Funnel!',
                $action === 'adjust'       => 'Ich moechte etwas anpassen',
                default => $action,
            };
        }

        if (empty($msg)) {
            Response::success(['reply' => 'Was moechtest du mir sagen?', 'state' => $state, 'phase' => $state['phase'] ?? 'discovery']);
            return;
        }

        $history[] = ['role' => 'user', 'content' => $msg];
        $ragCtx  = $this->getRagContext($wid, $msg, $state);
        $credits = $this->getCredits($wid);
        $this->extractState($state, $msg, '');
        $phase   = $this->detectPhase($state, $msg);
        $state['phase'] = $phase;
        $aiReply = $this->coachReply($wid, $history, $state, $ragCtx, $credits, $phase);
        $this->extractState($state, $msg, $aiReply);
        $history[] = ['role' => 'assistant', 'content' => $aiReply];
        $state['history'] = $history;

        $buttons       = $this->phaseButtons($phase, $state);
        $triggerCreate = $phase === 'confirm' && $this->isConfirmation($msg);
        $this->deductCredit($wid, $user->sub, 'funnel_wizard_chat');

        Response::success([
            'reply'             => $aiReply,
            'phase'             => $phase,
            'state'             => $state,
            'buttons'           => $buttons,
            'trigger_create'    => $triggerCreate,
            'credits_remaining' => max(0, $credits - 1),
        ]);
    }

    public function generate(array $params = []): void
    {
        $user    = $this->user();
        $wid     = $GLOBALS['webapp_id'] ?? 0;
        $state   = ($this->json())['state'] ?? [];
        $tpl     = $state['template'] ?? $this->recommendTemplate($state);
        $niche   = $state['niche'] ?? '';
        $price   = $state['price_range'] ?? '297';
        $title   = $state['funnel_title'] ?? ($niche ? $niche . ' Funnel' : 'Mein Funnel');

        $funnelId = $this->db->insert(
            "INSERT INTO funnels (webapp_id, title, description, template_type, status, settings, created_by)
             VALUES (?, ?, ?, ?, 'draft', ?, ?)",
            [$wid, $title, $state['goal'] ?? '', $tpl,
             json_encode(['wizard_state' => $state, 'niche' => $niche, 'price' => $price]),
             $user->sub]
        );

        // 1) Struktur anlegen (Steps, Connections, Split-Tests, Platzhalter-Seiten)
        $tplService = new FunnelTemplateService();
        $stepCount  = $tplService->applyTemplate($funnelId, $tpl, $wid, $user->sub, $niche, $price);

        // 2) KI-Content-Pipeline: Texte + Bilder fuer alle Seiten generieren
        $enrichResult = ['pages_enriched' => 0, 'images_generated' => 0, 'credits_used' => 0];
        try {
            $pipeline = new FunnelContentPipeline();
            $enrichResult = $pipeline->enrich($funnelId, $wid, $state);
        } catch (\Throwable $e) {
            error_log("FunnelWizard ContentPipeline: " . $e->getMessage());
            // Funnel trotzdem zurueckgeben — Platzhalter-Seiten sind nutzbar
        }

        $totalCredits = 3 + $enrichResult['credits_used'];

        Response::success([
            'funnel_id'        => $funnelId,
            'steps'            => $stepCount,
            'credits'          => $totalCredits,
            'template'         => $tpl,
            'pages_enriched'   => $enrichResult['pages_enriched'],
            'images_generated' => $enrichResult['images_generated'],
        ], 'Funnel erstellt!');
    }

    // ─── KI Coach Reply ───────────────────────────────────────────────────────

    private function coachReply(int $wid, array $history, array $state, string $ragCtx, int $credits, string $phase): string
    {
        $niche = $state['niche']       ?? 'noch unbekannt';
        $goal  = $state['goal']        ?? 'noch unbekannt';
        $price = $state['price_range'] ?? 'noch unbekannt';
        $tpl   = $state['template']    ?? 'noch offen';

        $tplList = implode("\n", [
            '- webinar: Evergreen-Webinar mit Follow-up (Coaching, Kurse ab 297 EUR)',
            '- vsl: Video Sales Letter mit KI-Telefonie (Premium 1.500+ EUR)',
            '- course: Freebie > Salespage > Kurs-Zugang (47-497 EUR)',
            '- optin: Lead-Magnet > Follow-up > Vertrauen (Listenaufbau, Gratis)',
            '- challenge: 5-Tage Challenge > Upsell (Community, Fitness)',
            '- tripwire: Guenstiges Einstiegsangebot > Upsell > Downsell (7-47 EUR Einstieg)',
            '- coaching: Salespage > Terminbuchung > KI-Vorab-Call (Coaches, Berater)',
            '- highticket: Opt-in > VSL > Call > Closer > Upsell/Downsell (2.000-10.000 EUR)',
            '- membership: Gratis-Content > Trial > Bezahl-Mitgliedschaft (Abo 29-99 EUR/Monat)',
            '- launch: Warteliste > Launch-Sequenz > Countdown > Salespage (Kurs-Launches)',
            '- replay: Opt-in > Webinar-Replay mit Verknappung > Upsell-Kette (Evergreen 24/7)',
            '- application: Salespage > Bewerbung > KI-Scoring > Termin (Agenturen, High-End)',
        ]);

        $phaseInstr = match ($phase) {
            'discovery' => "Finde heraus: Was ist das Business? Nische? Zielgruppe? Was wird verkauft? Preis? Frage gezielt.",
            'planning'  => "Schlage einen konkreten Funnel-Typ vor aus dieser Liste:\n{$tplList}\nErklaere WARUM dieser Typ am besten passt. Nenne den Typ beim Namen (z.B. 'coaching-Funnel').",
            'preview'   => "Fasse den Plan zusammen: Funnel-Typ '{$tpl}', Steps, Credits (~" . (3 + 14) . "), inklusive A/B Split-Test. Sage: Die KI generiert perfekte Texte und Bilder fuer alle Seiten. Frage ob erstellt werden soll.",
            'confirm'   => "User hat bestaetigt. Antworte: 'Perfekt! Ich erstelle jetzt deinen Funnel mit KI-optimierten Texten und Bildern...'",
            default     => "Fuehre das Gespraech weiter.",
        };

        $system = "Du bist ein erfahrener Funnel-Coach auf Glulando. Deutsch, duzen, motivierend, direkt.\n\n"
            . "PHASE: {$phase} — {$phaseInstr}\n"
            . "KONTEXT: Nische={$niche}, Ziel={$goal}, Preis={$price}, Template={$tpl}, Credits={$credits}\n"
            . "RAG: {$ragCtx}\n\n"
            . "WICHTIG: Jeder Funnel hat A/B Split-Test + KI generiert perfekte Conversion-Texte + passende Bilder!\n"
            . "REGELN: Max 5 Saetze. **Fett** fuer Wichtiges. Immer Frage oder naechsten Schritt. Kein Englisch.";

        $messages = [];
        foreach (array_slice($history, -10) as $h) {
            $messages[] = ['role' => $h['role'], 'content' => $h['content']];
        }

        try {
            $result = $this->ai->chat($system, $messages, '', $wid, 0.7, 300);
            return trim($result['content'] ?? 'Da ist etwas schiefgelaufen. Probier es nochmal.');
        } catch (\Throwable $e) {
            error_log("FunnelWizard AI: " . $e->getMessage());
            return "Technisches Problem. Erzaehl mir trotzdem mehr!";
        }
    }

    // ─── Phase-Erkennung ──────────────────────────────────────────────────────

    private function detectPhase(array $state, string $msg): string
    {
        $has = fn($k) => !empty($state[$k]);
        if ($this->isConfirmation($msg) && $has('template')) return 'confirm';
        if ($has('niche') && $has('goal') && $has('price_range') && $has('template')) return 'preview';
        if ($has('niche') && $has('goal')) return 'planning';
        return 'discovery';
    }

    private function isConfirmation(string $msg): bool
    {
        return preg_match('/\b(ja|erstell|los|mach|bitte|go|start|ok|perfekt|genau)\b/i', $msg) === 1;
    }

    // ─── State-Extraktion ─────────────────────────────────────────────────────

    private function extractState(array &$state, string $msg, string $reply): void
    {
        $l = mb_strtolower($msg);

        if (empty($state['niche'])) {
            $map = ['fitness'=>'Fitness','coaching'=>'Business-Coaching','marketing'=>'Online-Marketing',
                    'abnehm'=>'Fitness','ernaehr'=>'Ernaehrung','business'=>'Business-Coaching',
                    'immobil'=>'Immobilien','finanzen'=>'Finanzen','yoga'=>'Yoga',
                    'personal'=>'Personal Training','mindset'=>'Mindset-Coaching',
                    'agentur'=>'Agentur','berater'=>'Beratung','therapeut'=>'Therapie',
                    'software'=>'SaaS','saas'=>'SaaS','freelanc'=>'Freelancing',
                    'e-commerce'=>'E-Commerce','shop'=>'E-Commerce'];
            foreach ($map as $k => $v) { if (str_contains($l, $k)) { $state['niche'] = $v; break; } }
        }

        if (empty($state['goal'])) {
            if (str_contains($l, 'kund'))                                       $state['goal'] = 'Neue Kunden gewinnen';
            elseif (str_contains($l, 'verkauf') || str_contains($l, 'kurs'))     $state['goal'] = 'Produkt verkaufen';
            elseif (str_contains($l, 'mail') || str_contains($l, 'lead'))        $state['goal'] = 'E-Mail-Liste aufbauen';
            elseif (str_contains($l, 'coaching') || str_contains($l, 'beratung'))$state['goal'] = 'Coaching verkaufen';
            elseif (str_contains($l, 'termin') || str_contains($l, 'buch'))      $state['goal'] = 'Termine buchen';
            elseif (str_contains($l, 'membership') || str_contains($l, 'abo'))   $state['goal'] = 'Membership aufbauen';
            elseif (str_contains($l, 'launch') || str_contains($l, 'warteliste'))$state['goal'] = 'Produkt launchen';
            elseif (str_contains($l, 'bewerbung') || str_contains($l, 'qualif')) $state['goal'] = 'Bewerber qualifizieren';
            elseif (str_contains($l, 'challenge'))                               $state['goal'] = 'Challenge starten';
        }

        if (empty($state['price_range'])) {
            if (preg_match('/(\d{2,5})\s*(eur|euro|\x{20ac})/iu', $msg, $m)) {
                $p = (int)$m[1];
                $state['price_range'] = $p < 50 ? 'Kostenlos' : ($p < 300 ? '47-297 EUR' : ($p < 1500 ? '500-1.500 EUR' : '1.500+ EUR'));
            }
            if (str_contains($l, 'kostenlos') || str_contains($l, 'gratis')) $state['price_range'] = 'Kostenlos';
            if (str_contains($l, 'high ticket') || str_contains($l, 'highticket') || str_contains($l, 'premium')) $state['price_range'] = '1.500+ EUR';
        }

        if (empty($state['template'])) {
            $tplMap = [
                'webinar' => 'webinar', 'vsl' => 'vsl', 'video sales' => 'vsl',
                'kurs' => 'course', 'course' => 'course', 'videokurs' => 'course',
                'opt-in' => 'optin', 'optin' => 'optin', 'lead magnet' => 'optin',
                'challenge' => 'challenge', 'tripwire' => 'tripwire',
                'coaching' => 'coaching', 'termin' => 'coaching', 'buchung' => 'coaching',
                'high ticket' => 'highticket', 'highticket' => 'highticket', 'closer' => 'highticket',
                'membership' => 'membership', 'mitglied' => 'membership', 'abo' => 'membership',
                'launch' => 'launch', 'warteliste' => 'launch',
                'replay' => 'replay', 'evergreen' => 'replay',
                'bewerbung' => 'application', 'application' => 'application', 'agentur' => 'application',
            ];
            foreach ($tplMap as $k => $v) {
                if (str_contains($l, $k)) { $state['template'] = $v; break; }
            }
        }

        if (empty($state['template']) && !empty($state['goal']) && !empty($state['price_range'])) {
            $state['template'] = $this->recommendTemplate($state);
        }

        if (empty($state['funnel_title']) && !empty($state['niche'])) {
            $state['funnel_title'] = $state['niche'] . ' Funnel';
        }
    }

    // ─── Template-Empfehlung ─────────────────────────────────────────────────

    private function recommendTemplate(array $s): string
    {
        $price = $s['price_range'] ?? '';
        $goal  = mb_strtolower($s['goal'] ?? '');

        if (str_contains($goal, 'membership') || str_contains($goal, 'abo'))        return 'membership';
        if (str_contains($goal, 'launch') || str_contains($goal, 'warteliste'))     return 'launch';
        if (str_contains($goal, 'challenge'))                                        return 'challenge';
        if (str_contains($goal, 'bewerbung') || str_contains($goal, 'qualifiz'))    return 'application';
        if (str_contains($goal, 'termin') || str_contains($goal, 'buchung'))        return 'coaching';
        if (str_contains($price, '1.500'))                                           return 'highticket';
        if ($price === 'Kostenlos')                                                  return 'optin';
        if (str_contains($goal, 'mail') || str_contains($goal, 'lead'))              return 'optin';
        if (str_contains($goal, 'coaching') || str_contains($goal, 'beratung'))      return 'coaching';
        if (str_contains($goal, 'kurs') || str_contains($goal, 'verkauf')) {
            if (str_contains($price, '500'))                                         return 'vsl';
            return 'course';
        }
        if (str_contains($price, '47-297'))  return 'tripwire';
        if (str_contains($price, '500'))     return 'vsl';
        return 'webinar';
    }

    // ─── Phase-Buttons ────────────────────────────────────────────────────────

    private function phaseButtons(string $phase, array $state): array
    {
        return match ($phase) {
            'planning' => [
                ['label' => 'Webinar-Funnel',  'action' => 'tpl:webinar'],
                ['label' => 'Coaching-Buchung', 'action' => 'tpl:coaching'],
                ['label' => 'Videokurs',        'action' => 'tpl:course'],
                ['label' => 'Mehr Optionen...',  'action' => 'tpl:mehr'],
            ],
            'preview', 'confirm' => [
                ['label' => 'Ja, Funnel erstellen!', 'action' => 'create', 'primary' => true],
                ['label' => 'Anpassen',              'action' => 'adjust'],
            ],
            default => [],
        };
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function getRagContext(int $wid, string $msg, array $state): string
    {
        $query = implode(' ', array_filter([$state['niche'] ?? '', $state['goal'] ?? '', $msg]));
        try {
            $results = $this->rag->search($wid, $query, 3);
            if (empty($results)) return '';
            return implode("\n", array_map(fn($r) => $r['content'] ?? '', $results));
        } catch (\Throwable $e) { return ''; }
    }

    private function getCredits(int $wid): int
    {
        $r = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return (int)($r->balance ?? 0);
    }

    private function deductCredit(int $wid, int $userId, string $featureKey): void
    {
        try {
            $cost   = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = ? AND active = 1", [$featureKey]);
            $amount = (int)($cost->credits_required ?? 1);
            $this->db->execute("UPDATE webapp_credits SET balance = GREATEST(0, balance - ?) WHERE webapp_id = ?", [$amount, $wid]);
            $this->db->insert(
                "INSERT INTO credit_transactions (webapp_id, user_id, amount, type, feature_key, description, created_at) VALUES (?, ?, ?, 'debit', ?, ?, NOW())",
                [$wid, $userId, -$amount, $featureKey, 'Funnel-Wizard Chat']
            );
        } catch (\Throwable $e) {}
    }

    private function user(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
