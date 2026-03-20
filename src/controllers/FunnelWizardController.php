<?php
/**
 * FunnelWizardController v2.1 — KI-Coach mit RAG + Credits + Memory
 * v2.1: FIX — korrekte DB-Spaltennamen fuer Credits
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

    public function chat(array $params = []): void
    {
        $user = $this->user();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->json();
        $msg = trim($input['message'] ?? '');
        $state = $input['state'] ?? [];
        $action = $input['action'] ?? null;
        $history = $state['history'] ?? [];

        if (empty($history) && empty($msg) && !$action) {
            $greet = "Hey! Ich bin dein Funnel-Coach.\n\nErzaehl mir kurz: Was ist dein Business, was verkaufst du, und was willst du mit deinem Funnel erreichen?";
            $history[] = ['role' => 'assistant', 'content' => $greet];
            $state['history'] = $history;
            $state['phase'] = 'discovery';
            Response::success(['reply' => $greet, 'phase' => 'discovery', 'state' => $state,
                'buttons' => [['label' => 'Kunden gewinnen', 'action' => 'goal:kunden'], ['label' => 'Produkt verkaufen', 'action' => 'goal:verkauf'], ['label' => 'E-Mail-Liste aufbauen', 'action' => 'goal:leads'], ['label' => 'Eigene Idee', 'action' => 'goal:custom']]]);
            return;
        }

        if ($action && empty($msg)) {
            $msg = match (true) {
                str_starts_with($action, 'goal:') => match (substr($action, 5)) { 'kunden' => 'Ich will neue Kunden gewinnen', 'verkauf' => 'Ich will ein digitales Produkt verkaufen', 'leads' => 'Ich will eine E-Mail-Liste aufbauen', default => 'Ich habe eine eigene Idee' },
                $action === 'create' => 'Ja, erstelle den Funnel!',
                $action === 'adjust' => 'Ich moechte etwas anpassen',
                default => $action,
            };
        }

        if (empty($msg)) { Response::success(['reply' => 'Was moechtest du mir sagen?', 'state' => $state, 'phase' => $state['phase'] ?? 'discovery']); return; }

        $history[] = ['role' => 'user', 'content' => $msg];
        $ragCtx = $this->getRagContext($wid, $msg, $state);
        $credits = $this->getCredits($wid);
        $this->extractState($state, $msg, '');
        $phase = $this->detectPhase($state, $msg);
        $state['phase'] = $phase;
        $aiReply = $this->coachReply($wid, $history, $state, $ragCtx, $credits, $phase);
        $this->extractState($state, $msg, $aiReply);
        $history[] = ['role' => 'assistant', 'content' => $aiReply];
        $state['history'] = $history;
        $buttons = $this->phaseButtons($phase, $state);
        $triggerCreate = $phase === 'confirm' && $this->isConfirmation($msg);
        $this->deductCredit($wid, $user->sub, 'funnel_wizard_chat');

        Response::success(['reply' => $aiReply, 'phase' => $phase, 'state' => $state, 'buttons' => $buttons, 'trigger_create' => $triggerCreate, 'credits_remaining' => max(0, $credits - 1)]);
    }

    public function generate(array $params = []): void
    {
        $user = $this->user();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $state = ($this->json())['state'] ?? [];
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

        Response::success(['funnel_id' => $funnelId, 'steps' => $stepCount, 'credits' => 3 + ($stepCount * 2), 'template' => $tpl], 'Funnel erstellt!');
    }

    private function coachReply(int $wid, array $history, array $state, string $ragCtx, int $credits, string $phase): string
    {
        $niche = $state['niche'] ?? 'noch unbekannt';
        $goal = $state['goal'] ?? 'noch unbekannt';
        $price = $state['price_range'] ?? 'noch unbekannt';
        $tpl = $state['template'] ?? 'noch offen';

        $phaseInstr = match ($phase) {
            'discovery' => "Finde heraus: Was ist das Business? Nische? Zielgruppe? Was wird verkauft? Preis? Frage gezielt.",
            'planning' => "Schlage konkreten Funnel-Typ vor (webinar/vsl/course/optin/challenge/tripwire). Erklaere WARUM.",
            'preview' => "Fasse den Plan zusammen: Steps, Credits, Typ. Frage ob erstellt werden soll.",
            'confirm' => "User hat bestaetigt. Antworte: 'Perfekt! Ich erstelle jetzt deinen Funnel...'",
            default => "Fuehre das Gespraech weiter.",
        };

        $system = "Du bist ein erfahrener Funnel-Coach auf Glulando. Deutsch, duzen, motivierend, direkt.\n\n"
            . "PHASE: {$phase} — {$phaseInstr}\n"
            . "KONTEXT: Nische={$niche}, Ziel={$goal}, Preis={$price}, Template={$tpl}, Credits={$credits}\n"
            . "RAG: {$ragCtx}\n\n"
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

    private function getRagContext(int $wid, string $msg, array $state): string
    {
        $query = implode(' ', array_filter([$state['niche'] ?? '', $state['goal'] ?? '', $msg]));
        try {
            $results = $this->rag->search($wid, $query, 3);
            if (empty($results)) return '';
            return implode("\n", array_map(fn($r) => $r['content'] ?? '', $results));
        } catch (\Throwable $e) { return ''; }
    }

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
        return preg_match('/\b(ja|erstell|los|mach|bitte|go|start|ok|perfekt)\b/i', $msg) === 1;
    }

    private function extractState(array &$state, string $msg, string $reply): void
    {
        $l = mb_strtolower($msg);
        if (empty($state['niche'])) {
            $map = ['fitness'=>'Fitness','coaching'=>'Business-Coaching','marketing'=>'Online-Marketing','abnehm'=>'Fitness','ernaehr'=>'Ernaehrung','business'=>'Business-Coaching','immobil'=>'Immobilien','finanzen'=>'Finanzen','yoga'=>'Yoga','personal'=>'Personal Training','mindset'=>'Mindset-Coaching'];
            foreach ($map as $k => $v) { if (str_contains($l, $k)) { $state['niche'] = $v; break; } }
        }
        if (empty($state['goal'])) {
            if (str_contains($l, 'kund')) $state['goal'] = 'Neue Kunden gewinnen';
            elseif (str_contains($l, 'verkauf') || str_contains($l, 'kurs')) $state['goal'] = 'Produkt verkaufen';
            elseif (str_contains($l, 'mail') || str_contains($l, 'lead')) $state['goal'] = 'E-Mail-Liste aufbauen';
            elseif (str_contains($l, 'coaching') || str_contains($l, 'beratung')) $state['goal'] = 'Coaching verkaufen';
        }
        if (empty($state['price_range'])) {
            if (preg_match('/(\d{2,5})\s*(eur|euro|\x{20ac})/iu', $msg, $m)) {
                $p = (int)$m[1];
                $state['price_range'] = $p < 50 ? 'Kostenlos' : ($p < 300 ? '47-297 EUR' : ($p < 1500 ? '500-1.500 EUR' : '1.500+ EUR'));
            }
            if (str_contains($l, 'kostenlos') || str_contains($l, 'gratis')) $state['price_range'] = 'Kostenlos';
        }
        if (empty($state['template']) && !empty($state['goal']) && !empty($state['price_range'])) {
            $state['template'] = $this->recommendTemplate($state);
        }
        if (empty($state['funnel_title']) && !empty($state['niche'])) {
            $state['funnel_title'] = $state['niche'] . ' Funnel';
        }
    }

    private function recommendTemplate(array $s): string
    {
        $price = $s['price_range'] ?? '';
        $goal = mb_strtolower($s['goal'] ?? '');
        if (str_contains($goal, 'mail') || str_contains($goal, 'lead') || $price === 'Kostenlos') return 'optin';
        if (str_contains($price, '1.500') || str_contains($goal, 'coaching')) return 'vsl';
        if (str_contains($goal, 'kurs')) return 'course';
        return 'webinar';
    }

    private function phaseButtons(string $phase, array $state): array
    {
        return match ($phase) {
            'preview', 'confirm' => [['label' => 'Ja, erstellen!', 'action' => 'create', 'primary' => true], ['label' => 'Anpassen', 'action' => 'adjust']],
            default => [],
        };
    }

    private function getCredits(int $wid): int
    {
        $r = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return (int)($r->balance ?? 0);
    }

    private function deductCredit(int $wid, int $userId, string $featureKey): void
    {
        try {
            $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = ? AND active = 1", [$featureKey]);
            $amount = (int)($cost->credits_required ?? 1);
            $this->db->execute("UPDATE webapp_credits SET balance = GREATEST(0, balance - ?) WHERE webapp_id = ?", [$amount, $wid]);
            $this->db->insert("INSERT INTO credit_transactions (webapp_id, user_id, amount, type, feature_key, description, created_at) VALUES (?, ?, ?, 'debit', ?, ?, NOW())", [$wid, $userId, -$amount, $featureKey, 'Funnel-Wizard Chat']);
        } catch (\Throwable $e) { /* silent */ }
    }

    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
