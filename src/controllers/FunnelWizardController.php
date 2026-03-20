<?php
/**
 * glulando.de — Funnel Wizard Controller v1.0
 * Chat-basierter KI-Wizard: Ziel → Nische → Preis → Telefonie → Payment → Generate
 * 3 Modi: komplett-ki, vorlage-ki, manuell
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\SkillPromptHelper;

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
        $phase = $input['phase'] ?? 'goal';
        $state = $input['state'] ?? [];
        $action = $input['action'] ?? null;

        if ($phase === 'goal' && empty($msg) && !$action) {
            Response::success($this->greet());
            return;
        }

        $result = match ($phase) {
            'goal'      => $this->handleGoal($msg, $action, $state, $wid),
            'niche'     => $this->handleNiche($msg, $action, $state, $wid),
            'price'     => $this->handlePrice($msg, $action, $state, $wid),
            'phone'     => $this->handlePhone($msg, $action, $state, $wid),
            'payment'   => $this->handlePayment($msg, $action, $state, $wid),
            'preview'   => $this->handlePreview($msg, $action, $state, $wid),
            'confirm'   => $this->handleConfirm($msg, $action, $state, $wid),
            default     => ['reply' => 'Phase nicht erkannt.', 'phase' => 'goal', 'state' => $state],
        };
        Response::success($result);
    }

    /** POST /funnels/wizard/generate */
    public function generate(array $params = []): void
    {
        $user = $this->user();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->json();
        $state = $input['state'] ?? [];

        if (empty($state['goal']) || empty($state['niche'])) {
            Response::error('Ziel und Nische erforderlich.', 422);
        }

        $tpl = $state['template'] ?? 'webinar';
        $structure = $this->resolveTemplate($tpl, $state);

        // Funnel anlegen
        $funnelId = $this->db->insert(
            "INSERT INTO funnels (webapp_id, title, description, template_type, status, settings, created_by)
             VALUES (?, ?, ?, ?, 'draft', ?, ?)",
            [
                $wid,
                $state['funnel_title'] ?? ($state['niche'] . ' Funnel'),
                $state['goal'] ?? '',
                $tpl,
                json_encode(['wizard_state' => $state]),
                $user->sub,
            ]
        );

        // Steps anlegen
        $stepIds = [];
        $x = 100; $y = 80;
        foreach ($structure as $idx => $step) {
            $stepId = $this->db->insert(
                "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, canvas_x, canvas_y)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$funnelId, $step['title'], $step['type'], $idx + 1, json_encode($step['config'] ?? []), $x, $y]
            );
            $stepIds[] = $stepId;
            $y += 120;
        }

        // Connections (linear)
        for ($i = 0; $i < count($stepIds) - 1; $i++) {
            $label = $structure[$i + 1]['conn_label'] ?? null;
            $this->db->insert(
                "INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, label, condition_type)
                 VALUES (?, ?, ?, ?, 'default')",
                [$funnelId, $stepIds[$i], $stepIds[$i + 1], $label]
            );
        }

        // Credits berechnen
        $credits = $this->estimateCredits($state, $structure);

        Response::success([
            'funnel_id'  => $funnelId,
            'steps'      => count($stepIds),
            'credits'    => $credits,
            'template'   => $tpl,
        ], 'Funnel erstellt!');
    }

    // ─── Phase Handlers ────────────────────────────

    private function greet(): array
    {
        return [
            'reply' => "Hey! Ich bin dein Funnel-Assistent.\n\nSag mir einfach, was du erreichen willst — ich baue dir den kompletten Funnel.",
            'phase' => 'goal',
            'state' => [],
            'buttons' => [
                ['label' => 'Kunden gewinnen', 'action' => 'goal:kunden'],
                ['label' => 'Produkt verkaufen', 'action' => 'goal:verkauf'],
                ['label' => 'E-Mail-Liste aufbauen', 'action' => 'goal:leads'],
                ['label' => 'Eigene Idee', 'action' => 'goal:custom'],
            ],
        ];
    }

    private function handleGoal(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'goal:')) {
            $goalMap = [
                'kunden' => 'Neue Kunden gewinnen',
                'verkauf' => 'Digitales Produkt verkaufen',
                'leads'  => 'E-Mail-Liste aufbauen',
                'custom' => '',
            ];
            $key = substr($action, 5);
            $s['goal'] = $goalMap[$key] ?? '';
            if ($key === 'custom') {
                return ['reply' => 'Was genau moechtest du erreichen?', 'phase' => 'goal', 'state' => $s];
            }
        }
        if (!empty($msg)) { $s['goal'] = $msg; }

        if (empty($s['goal'])) {
            return ['reply' => 'Was ist dein Ziel?', 'phase' => 'goal', 'state' => $s, 'buttons' => $this->greet()['buttons']];
        }

        return [
            'reply' => "**{$s['goal']}** — verstanden!\n\nIn welcher Nische bist du?",
            'phase' => 'niche',
            'state' => $s,
            'buttons' => [
                ['label' => 'Fitness/Gesundheit', 'action' => 'niche:fitness'],
                ['label' => 'Business/Coaching', 'action' => 'niche:coaching'],
                ['label' => 'Online-Marketing', 'action' => 'niche:marketing'],
                ['label' => 'Andere', 'action' => 'niche:custom'],
            ],
        ];
    }

    private function handleNiche(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'niche:')) {
            $nicheMap = ['fitness' => 'Fitness & Gesundheit', 'coaching' => 'Business-Coaching', 'marketing' => 'Online-Marketing', 'custom' => ''];
            $key = substr($action, 6);
            $s['niche'] = $nicheMap[$key] ?? '';
            if ($key === 'custom') {
                return ['reply' => 'In welchem Bereich arbeitest du?', 'phase' => 'niche', 'state' => $s];
            }
        }
        if (!empty($msg)) { $s['niche'] = $msg; }
        if (empty($s['niche'])) {
            return ['reply' => 'In welcher Nische bist du?', 'phase' => 'niche', 'state' => $s];
        }

        return [
            'reply' => "**{$s['niche']}** — top!\n\nPreisrahmen deines Angebots?",
            'phase' => 'price',
            'state' => $s,
            'buttons' => [
                ['label' => 'Kostenlos / Freebie', 'action' => 'price:0'],
                ['label' => '47-297 EUR', 'action' => 'price:low'],
                ['label' => '500-1.500 EUR', 'action' => 'price:mid'],
                ['label' => '1.500+ EUR', 'action' => 'price:high'],
            ],
        ];
    }

    private function handlePrice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'price:')) {
            $priceMap = ['0' => 'Kostenlos', 'low' => '47-297 EUR', 'mid' => '500-1.500 EUR', 'high' => '1.500+ EUR'];
            $s['price_range'] = $priceMap[substr($action, 6)] ?? $msg;
        }
        if (!empty($msg) && empty($s['price_range'])) { $s['price_range'] = $msg; }
        if (empty($s['price_range'])) {
            return ['reply' => 'Was kostet dein Angebot?', 'phase' => 'price', 'state' => $s];
        }

        // Funnel-Typ empfehlen basierend auf Preis
        $tpl = $this->recommendTemplate($s);
        $s['template'] = $tpl;

        return [
            'reply' => "**{$s['price_range']}** — notiert.\n\nMoechtest du KI-Telefonie integrieren?",
            'phase' => 'phone',
            'state' => $s,
            'buttons' => [
                ['label' => 'Ja, KI-Anruf', 'action' => 'phone:ki'],
                ['label' => 'Nur Call-Buchung', 'action' => 'phone:booking'],
                ['label' => 'Kein Telefon', 'action' => 'phone:none'],
            ],
        ];
    }

    private function handlePhone(string $msg, ?string $action, array $s, int $wid): array
    {
        $phoneMap = ['phone:ki' => 'ki_call', 'phone:booking' => 'call_booking', 'phone:none' => 'none'];
        if ($action && isset($phoneMap[$action])) { $s['phone_type'] = $phoneMap[$action]; }
        elseif (!empty($msg)) { $s['phone_type'] = 'none'; }

        return [
            'reply' => "Zahlungsanbieter?",
            'phase' => 'payment',
            'state' => $s,
            'buttons' => [
                ['label' => 'Stripe', 'action' => 'pay:stripe'],
                ['label' => 'Digistore24', 'action' => 'pay:digistore'],
                ['label' => 'Eigener Link', 'action' => 'pay:custom'],
                ['label' => 'Noch keinen', 'action' => 'pay:none'],
            ],
        ];
    }

    private function handlePayment(string $msg, ?string $action, array $s, int $wid): array
    {
        $payMap = ['pay:stripe' => 'stripe', 'pay:digistore' => 'digistore24', 'pay:custom' => 'custom_url', 'pay:none' => 'none'];
        if ($action && isset($payMap[$action])) { $s['payment'] = $payMap[$action]; }
        elseif (!empty($msg)) { $s['payment'] = $msg; }

        // KI: Funnel-Struktur generieren
        $preview = $this->generatePreview($s, $wid);
        $s['preview_steps'] = $preview['steps'];
        $s['funnel_title'] = $preview['title'];

        $stepList = '';
        foreach ($preview['steps'] as $i => $step) {
            $stepList .= ($i + 1) . ". **{$step['title']}** ({$step['type']})\n";
        }
        $credits = $this->estimateCredits($s, $preview['steps']);

        return [
            'reply' => "Dein Funnel-Plan:\n\n{$stepList}\nGeschaetzte Credits: **{$credits} Credits**\n\nSoll ich ihn erstellen?",
            'phase' => 'confirm',
            'state' => $s,
            'buttons' => [
                ['label' => 'Erstellen!', 'action' => 'create', 'primary' => true],
                ['label' => 'Anpassen', 'action' => 'adjust'],
                ['label' => 'Zurueck', 'action' => 'back'],
            ],
        ];
    }

    private function handlePreview(string $msg, ?string $action, array $s, int $wid): array
    {
        return $this->handlePayment('', null, $s, $wid);
    }

    private function handleConfirm(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'create') {
            return [
                'reply' => "Funnel wird erstellt...",
                'phase' => 'creating',
                'state' => $s,
                'trigger_create' => true,
            ];
        }
        if ($action === 'back') {
            return [
                'reply' => 'Was moechtest du aendern?',
                'phase' => 'payment',
                'state' => $s,
                'buttons' => [
                    ['label' => 'Nische aendern', 'action' => 'goto:niche'],
                    ['label' => 'Preis aendern', 'action' => 'goto:price'],
                    ['label' => 'Telefonie aendern', 'action' => 'goto:phone'],
                ],
            ];
        }
        if ($action === 'adjust') {
            $reply = $this->aiRespond($wid, 'Admin will anpassen.', $msg ?: 'Was kann ich aendern?',
                'Frage was genau angepasst werden soll. Kurz.', $s);
            return ['reply' => $reply ?: 'Was moechtest du aendern?', 'phase' => 'confirm', 'state' => $s];
        }
        if ($action && str_starts_with($action, 'goto:')) {
            $target = substr($action, 5);
            return ['reply' => 'Alles klar, nochmal:', 'phase' => $target, 'state' => $s];
        }

        if (!empty($msg)) {
            $reply = $this->aiRespond($wid, 'Funnel-Vorschau steht.', $msg,
                'Erklaere kurz oder passe den Plan an. Dann frage ob erstellt werden soll.', $s);
            return ['reply' => $reply ?: 'Soll ich erstellen?', 'phase' => 'confirm', 'state' => $s,
                'buttons' => [['label' => 'Erstellen!', 'action' => 'create', 'primary' => true]]];
        }

        return ['reply' => 'Erstellen?', 'phase' => 'confirm', 'state' => $s,
            'buttons' => [['label' => 'Erstellen!', 'action' => 'create', 'primary' => true]]];
    }

    // ─── Template Logic ────────────────────────────

    private function recommendTemplate(array $s): string
    {
        $price = $s['price_range'] ?? '';
        $goal = strtolower($s['goal'] ?? '');
        if (str_contains($goal, 'e-mail') || str_contains($goal, 'lead') || $price === 'Kostenlos') return 'optin';
        if (str_contains($price, '1.500') || str_contains($price, 'high')) return 'vsl';
        if (str_contains($goal, 'kurs') || str_contains($goal, 'course')) return 'course';
        return 'webinar';
    }

    private function resolveTemplate(string $tpl, array $s): array
    {
        $hasPhone = ($s['phone_type'] ?? 'none') !== 'none';
        $hasPay = ($s['payment'] ?? 'none') !== 'none';

        return match ($tpl) {
            'webinar' => array_filter([
                ['title' => 'Registrierung', 'type' => 'optin', 'config' => [], 'conn_label' => 'Opt-in'],
                ['title' => 'Webinar', 'type' => 'webinar', 'config' => [], 'conn_label' => 'Gesehen'],
                ['title' => 'Salespage', 'type' => 'salespage', 'config' => [], 'conn_label' => 'Interesse'],
                $hasPay ? ['title' => 'Checkout', 'type' => 'checkout', 'config' => ['provider' => $s['payment'] ?? ''], 'conn_label' => 'Kauf'] : null,
                ['title' => 'Danke-Seite', 'type' => 'thankyou', 'config' => []],
                ['title' => 'E-Mail Follow-up', 'type' => 'email_sequence', 'config' => ['count' => 5]],
                $hasPhone ? ['title' => 'KI-Anruf', 'type' => $s['phone_type'] === 'ki_call' ? 'phone_call' : 'call_booking', 'config' => []] : null,
            ]),
            'vsl' => array_filter([
                ['title' => 'VSL Landing', 'type' => 'vsl', 'config' => [], 'conn_label' => 'Video gesehen'],
                ['title' => 'Opt-in', 'type' => 'optin', 'config' => [], 'conn_label' => 'Eingetragen'],
                ['title' => 'Danke + Buchung', 'type' => 'thankyou', 'config' => []],
                $hasPhone ? ['title' => 'KI-Anruf', 'type' => 'phone_call', 'config' => [], 'conn_label' => 'Qualifiziert'] : null,
                $hasPay ? ['title' => 'Checkout', 'type' => 'checkout', 'config' => ['provider' => $s['payment'] ?? ''], 'conn_label' => 'Kauf'] : null,
                ['title' => 'Upsell', 'type' => 'upsell', 'config' => []],
                ['title' => 'Willkommen', 'type' => 'thankyou', 'config' => []],
                ['title' => 'E-Mail Serie', 'type' => 'email_sequence', 'config' => ['count' => 5]],
            ]),
            'course' => array_filter([
                ['title' => 'Freebie Opt-in', 'type' => 'optin', 'config' => [], 'conn_label' => 'Download'],
                ['title' => 'Kurs-Salespage', 'type' => 'salespage', 'config' => [], 'conn_label' => 'Interesse'],
                $hasPay ? ['title' => 'Checkout', 'type' => 'checkout', 'config' => ['provider' => $s['payment'] ?? ''], 'conn_label' => 'Kauf'] : null,
                ['title' => 'Kurs-Zugang', 'type' => 'course', 'config' => []],
                ['title' => 'Nurture-Mails', 'type' => 'email_sequence', 'config' => ['count' => 7]],
            ]),
            'optin' => [
                ['title' => 'Lead-Magnet', 'type' => 'optin', 'config' => [], 'conn_label' => 'Eingetragen'],
                ['title' => 'Danke + Download', 'type' => 'thankyou', 'config' => []],
                ['title' => 'Follow-up Mails', 'type' => 'email_sequence', 'config' => ['count' => 5]],
                ['title' => 'Push Erinnerung', 'type' => 'push', 'config' => ['delay_hours' => 24]],
            ],
            default => [
                ['title' => 'Start', 'type' => 'optin', 'config' => []],
            ],
        };
    }

    private function generatePreview(array $s, int $wid): array
    {
        $tpl = $s['template'] ?? 'webinar';
        $steps = $this->resolveTemplate($tpl, $s);
        $niche = $s['niche'] ?? '';
        $title = $niche . ' ' . ucfirst($tpl) . '-Funnel';
        return ['title' => $title, 'steps' => $steps];
    }

    private function estimateCredits(array $s, array $steps): int
    {
        $credits = 3; // Basis: Struktur + Texte
        foreach ($steps as $step) {
            $type = $step['type'] ?? '';
            $credits += match ($type) {
                'optin', 'salespage', 'thankyou', 'downsell', 'upsell' => 2,
                'webinar' => 8,
                'course' => 8,
                'vsl' => 8,
                'email_sequence' => 3,
                'phone_call' => 3,
                default => 0,
            };
        }
        return $credits;
    }

    // ─── AI Helper ─────────────────────────────────

    private function aiRespond(int $wid, string $ctx, string $msg, string $instr, array $s = []): string
    {
        $system = "Du bist der Funnel-Wizard-Assistent. Deutsch, duzen, kurz (2-3 Saetze).\n{$instr}";
        $skillCtx = SkillPromptHelper::forWizard($wid, 'funnel');
        if ($skillCtx) { $system .= "\n{$skillCtx}"; }
        $userContent = "Kontext: {$ctx}\nUser: \"{$msg}\"";
        try {
            $result = $this->ai->chat($system, [['role' => 'user', 'content' => $userContent]], '', $wid, 0.7, 200);
            return trim($result['content'] ?? '');
        } catch (\Throwable $e) { return ''; }
    }

    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
