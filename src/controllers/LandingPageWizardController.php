<?php
/**
 * glulando.de — Landing Page Wizard Controller v1.0
 * KI-Chat-Wizard: Erstellt komplette responsive Landing Pages
 * Phasen: type → topic → audience → style → content → confirm
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;

class LandingPageWizardController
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

    public function chat(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $message = trim($input['message'] ?? '');
        $phase   = $input['phase'] ?? 'type';
        $state   = $input['state'] ?? [];
        $action  = $input['action'] ?? null;

        if ($phase === 'type' && empty($message) && !$action) {
            Response::success($this->greet());
            return;
        }

        $result = match ($phase) {
            'type'     => $this->handleType($message, $action, $state),
            'topic'    => $this->handleTopic($message, $action, $state, $wid),
            'audience' => $this->handleAudience($message, $action, $state, $wid),
            'style'    => $this->handleStyle($message, $action, $state),
            'content'  => $this->handleContent($message, $action, $state, $wid),
            'confirm'  => $this->handleConfirm($action, $state),
            default    => ['reply' => 'Phase nicht erkannt.', 'phase' => 'type', 'state' => $state],
        };

        Response::success($result);
    }

    public function create(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $s = $input['state'] ?? [];

        if (empty($s['topic'])) { Response::error('Thema fehlt.', 422); return; }

        $pageType = $s['page_type'] ?? 'salespage';
        $isOptin = $pageType === 'optin';

        // KI generiert komplettes HTML
        $bodyHtml = $this->generatePageHtml($s, $wid);

        $slug = $this->generateSlug($s['topic']);
        $pageId = $this->db->insert('landing_pages', [
            'webapp_id'        => $wid,
            'title'            => $s['topic'],
            'slug'             => $slug,
            'page_type'        => $pageType,
            'headline'         => $s['headline'] ?? $s['topic'],
            'subheadline'      => $s['subheadline'] ?? '',
            'body_html'        => $bodyHtml,
            'cta_text'         => $s['cta_text'] ?? ($isOptin ? 'Jetzt kostenlos eintragen' : 'Jetzt sichern'),
            'cta_url'          => $s['cta_url'] ?? '',
            'cta_color'        => $s['primary_color'] ?? '#1E40AF',
            'optin_enabled'    => $isOptin ? 1 : 0,
            'optin_headline'   => $isOptin ? ($s['optin_headline'] ?? 'Trage dich jetzt ein') : null,
            'optin_button_text'=> $isOptin ? ($s['optin_button'] ?? 'Kostenlos eintragen') : null,
            'template'         => $s['template'] ?? 'modern',
            'primary_color'    => $s['primary_color'] ?? '#1E40AF',
            'background_color' => $s['bg_color'] ?? '#FFFFFF',
            'text_color'       => $s['text_color'] ?? '#111111',
            'font_family'      => $s['font'] ?? 'Inter',
            'status'           => 'published',
            'is_public'        => 1,
            'created_by'       => $user->id ?? null,
        ]);

        $result = ['page_id' => $pageId, 'slug' => $slug];

        // Dankeseite erstellen wenn gewuenscht
        if ($isOptin && !empty($s['create_thankyou'])) {
            $tyHtml = $this->generateThankYouHtml($s, $wid);
            $tySlug = $slug . '-danke';
            $tyId = $this->db->insert('landing_pages', [
                'webapp_id'        => $wid,
                'title'            => $s['topic'] . ' — Danke',
                'slug'             => $tySlug,
                'page_type'        => 'thankyou',
                'headline'         => $s['ty_headline'] ?? 'Vielen Dank!',
                'subheadline'      => $s['ty_subheadline'] ?? 'Deine Anmeldung war erfolgreich.',
                'body_html'        => $tyHtml,
                'template'         => $s['template'] ?? 'modern',
                'primary_color'    => $s['primary_color'] ?? '#1E40AF',
                'background_color' => $s['bg_color'] ?? '#FFFFFF',
                'text_color'       => $s['text_color'] ?? '#111111',
                'font_family'      => $s['font'] ?? 'Inter',
                'status'           => 'published',
                'is_public'        => 1,
                'created_by'       => $user->id ?? null,
            ]);
            // Optin-Redirect auf Dankeseite setzen
            $this->db->execute("UPDATE landing_pages SET optin_redirect_url = ? WHERE id = ?", ["/p/{$tySlug}", $pageId]);
            $result['thankyou_id'] = $tyId;
            $result['thankyou_slug'] = $tySlug;
        }

        Response::success($result);
    }

    // ═══════════════════════════════════════════════
    // PHASE HANDLERS
    // ═══════════════════════════════════════════════

    private function greet(): array
    {
        return [
            'reply' => "Hey! Ich helfe dir, eine professionelle Landing Page zu erstellen — komplett fertig mit Design, Texten und allem drum und dran 🎨\n\nWas fuer eine Seite brauchst du?",
            'phase' => 'type', 'state' => [],
            'buttons' => [
                ['label' => '📧 E-Mail Einsammelseite (Opt-in)', 'action' => 'type:optin'],
                ['label' => '💰 Verkaufsseite (Salespage)', 'action' => 'type:salespage'],
            ],
        ];
    }

    private function handleType(string $msg, ?string $action, array $s): array
    {
        if ($action && str_starts_with($action, 'type:')) {
            $s['page_type'] = substr($action, 5);
            $label = $s['page_type'] === 'optin' ? 'Opt-in Seite' : 'Salespage';
            return [
                'reply' => "**{$label}** — gute Wahl! ✅\n\nWorum geht es auf deiner Seite? Was bietest du an?\n\nBeschreib es kurz, z.B. \"Kostenloses E-Book ueber Hundetraining\" oder \"Online-Kurs: Instagram Marketing\".",
                'phase' => 'topic', 'state' => $s,
            ];
        }
        return $this->greet();
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Was bietest du an? Beschreib es kurz.', 'phase' => 'topic', 'state' => $s];

        $s['topic'] = $msg;
        $audiences = $this->aiSuggest($wid, "Fuer das Angebot \"{$msg}\": Schlage 4 passende Zielgruppen vor. NUR JSON-Array mit Strings.");
        return [
            'reply' => "**{$msg}** — verstanden! 🎯\n\nWer ist deine Zielgruppe? Fuer wen ist das?",
            'phase' => 'audience', 'state' => $s, 'options' => $audiences,
        ];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Wer ist deine Zielgruppe?', 'phase' => 'audience', 'state' => $s];

        $s['audience'] = $msg;
        return [
            'reply' => "Perfekt, **{$msg}** als Zielgruppe! 👥\n\nJetzt zum Look & Feel — wie soll deine Seite aussehen?",
            'phase' => 'style', 'state' => $s,
            'buttons' => [
                ['label' => '🌙 Dark & Modern', 'action' => 'style:dark'],
                ['label' => '☀️ Hell & Clean', 'action' => 'style:light'],
                ['label' => '🔥 Bold & Energetic', 'action' => 'style:bold'],
                ['label' => '🍃 Soft & Vertrauensvoll', 'action' => 'style:soft'],
            ],
        ];
    }

    private function handleStyle(string $msg, ?string $action, array $s): array
    {
        $styles = [
            'dark'  => ['primary_color' => '#6366F1', 'bg_color' => '#0F172A', 'text_color' => '#F1F5F9', 'font' => 'Inter', 'template' => 'modern'],
            'light' => ['primary_color' => '#2563EB', 'bg_color' => '#FFFFFF', 'text_color' => '#1E293B', 'font' => 'Inter', 'template' => 'clean'],
            'bold'  => ['primary_color' => '#EF4444', 'bg_color' => '#18181B', 'text_color' => '#FAFAFA', 'font' => 'Poppins', 'template' => 'bold'],
            'soft'  => ['primary_color' => '#059669', 'bg_color' => '#F0FDF4', 'text_color' => '#1E293B', 'font' => 'DM Sans', 'template' => 'soft'],
        ];

        $key = null;
        if ($action && str_starts_with($action, 'style:')) $key = substr($action, 6);
        if ($key && isset($styles[$key])) $s = array_merge($s, $styles[$key]);
        else $s = array_merge($s, $styles['light']);

        $isOptin = ($s['page_type'] ?? 'salespage') === 'optin';
        $contentQ = $isOptin
            ? "Fast fertig! Noch ein paar Details fuer deine Opt-in Seite:\n\n• Was bekommen die Leute nach der Eintragung? (z.B. PDF, Video, Zugang)\n• Hast du Vertrauenselemente? (z.B. \"Ueber 5.000 Teilnehmer\")\n• Testimonials? (z.B. \"Super hilfreich! — Anna M.\")\n\nSchreib einfach alles rein, was dir einfaellt. Die KI macht den Rest!"
            : "Fast fertig! Noch ein paar Details fuer deine Salespage:\n\n• Was sind die Hauptvorteile deines Angebots? (3-5 Benefits)\n• Gibt es Vertrauenselemente? (\"Bekannt aus...\", Zahlen, Logos)\n• Testimonials? (\"Mega Kurs! — Max M.\")\n• Preis / CTA-Ziel-URL?\n\nSchreib alles rein, die KI kuemmert sich ums Layout!";

        $btns = [];
        if ($isOptin) {
            $btns[] = ['label' => '⏩ KI soll alles generieren', 'action' => 'auto_content'];
        } else {
            $btns[] = ['label' => '⏩ KI soll alles generieren', 'action' => 'auto_content'];
        }

        return ['reply' => "Design gewaehlt! 🎨\n\n{$contentQ}", 'phase' => 'content', 'state' => $s, 'buttons' => $btns];
    }

    private function handleContent(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'auto_content' && empty($msg)) $msg = 'Generiere alles automatisch passend zum Thema und zur Zielgruppe.';

        if (empty($msg)) return ['reply' => 'Beschreib mir den Inhalt deiner Seite — oder lass die KI alles generieren.', 'phase' => 'content', 'state' => $s,
            'buttons' => [['label' => '⏩ KI generiert alles', 'action' => 'auto_content']]];

        $s['content_input'] = $msg;

        // KI generiert Seitenstruktur
        $structure = $this->generateStructure($s, $wid);
        if ($structure) $s = array_merge($s, $structure);

        $isOptin = ($s['page_type'] ?? 'salespage') === 'optin';
        $preview = "**Headline:** {$s['headline']}\n**Sub:** {$s['subheadline']}\n**CTA:** {$s['cta_text']}";
        if (!empty($s['benefits'])) $preview .= "\n**Benefits:** " . implode(', ', array_slice($s['benefits'], 0, 3));
        if (!empty($s['testimonials'])) $preview .= "\n**Testimonials:** " . count($s['testimonials']) . ' Stueck';

        $buttons = [
            ['label' => '🚀 Seite erstellen!', 'action' => 'confirm_create', 'primary' => true],
            ['label' => '🔄 Nochmal generieren', 'action' => 'regenerate'],
        ];

        $reply = "Hier ist die Vorschau deiner Seite:\n\n{$preview}\n\nSoll ich die Seite jetzt erstellen?";

        if ($isOptin) {
            $reply .= "\n\n📧 Soll ich auch gleich eine **Dankeseite** erstellen?";
            $buttons[] = ['label' => '🙏 Mit Dankeseite', 'action' => 'with_thankyou'];
        }

        return ['reply' => $reply, 'phase' => 'confirm', 'state' => $s, 'buttons' => $buttons];
    }

    private function handleConfirm(?string $action, array $s): array
    {
        if ($action === 'with_thankyou') {
            $s['create_thankyou'] = true;
            return ['reply' => "Dankeseite wird mit erstellt! 🙏\n\nBereit? Dann los!", 'phase' => 'confirm', 'state' => $s,
                'buttons' => [['label' => '🚀 Alles erstellen!', 'action' => 'confirm_create', 'primary' => true]]];
        }
        if ($action === 'regenerate') {
            return ['reply' => 'Beschreib mir, was du aendern moechtest — oder ich generiere alles neu.', 'phase' => 'content', 'state' => $s,
                'buttons' => [['label' => '⏩ Komplett neu', 'action' => 'auto_content']]];
        }
        if ($action === 'confirm_create') {
            return ['reply' => 'Landing Page wird erstellt... 🚀', 'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
        }
        return ['reply' => 'Soll ich die Seite erstellen?', 'phase' => 'confirm', 'state' => $s,
            'buttons' => [['label' => '🚀 Ja!', 'action' => 'confirm_create', 'primary' => true]]];
    }

    // ═══════════════════════════════════════════════
    // KI GENERATORS
    // ═══════════════════════════════════════════════

    private function generateStructure(array $s, int $wid): ?array
    {
        $type = $s['page_type'] ?? 'salespage';
        $prompt = "Erstelle die Textstruktur fuer eine {$type} Landing Page.\nThema: \"{$s['topic']}\"\nZielgruppe: {$s['audience']}\nUser-Input: {$s['content_input']}\n\nAntworte NUR als JSON:\n{\"headline\": \"...\", \"subheadline\": \"...\", \"benefits\": [\"...\", \"...\", \"...\"], \"trust_text\": \"...\", \"testimonials\": [{\"name\": \"...\", \"text\": \"...\"}], \"cta_text\": \"...\", \"optin_headline\": \"...\", \"optin_button\": \"...\"}";

        try {
            $result = $this->ai->chat('Du bist ein Conversion-Copywriter. Antworte NUR mit JSON. Deutsche Texte.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid, 0.8, 800);
            return $this->parseJson($result['content'] ?? '');
        } catch (\Throwable $e) {
            return ['headline' => $s['topic'], 'subheadline' => 'Fuer ' . ($s['audience'] ?? 'dich'), 'benefits' => ['Schnell', 'Einfach', 'Effektiv'],
                'cta_text' => $type === 'optin' ? 'Jetzt eintragen' : 'Jetzt sichern', 'testimonials' => []];
        }
    }

    private function generatePageHtml(array $s, int $wid): string
    {
        $type = $s['page_type'] ?? 'salespage';
        $isOptin = $type === 'optin';
        $json = json_encode($s, JSON_UNESCAPED_UNICODE);

        $prompt = "Generiere eine KOMPLETTE, responsive, professionelle Landing Page als reines HTML mit inline CSS.\n\nDaten: {$json}\n\nREGELN:\n- Nur HTML + inline <style> Block, KEIN JavaScript\n- Mobile-first, voll responsive (max-width Media Queries)\n- Seitenbreite: max-width 960px, zentriert\n- Font von Google Fonts importieren via @import\n- Farben: Primary={$s['primary_color']}, BG={$s['bg_color']}, Text={$s['text_color']}\n- Font: {$s['font']}\n- Sections: Hero mit Headline/Sub → Benefits (Icons) → Trust/Social Proof → Testimonials → CTA";

        if ($isOptin) {
            $prompt .= "\n- E-Mail Opt-in Formular mit Name + E-Mail + Button (action=\"/api/v1/public/optin\" method=\"POST\")\n- Formular sichtbar im Hero UND am Ende";
        } else {
            $prompt .= "\n- Grosser CTA-Button der zur cta_url verlinkt\n- Preis-Sektion wenn Preis vorhanden";
        }

        $prompt .= "\n- Footer mit Links: Impressum (/p/impressum), Datenschutz (/p/datenschutz)\n- Professionell, kein Template-Look, hochwertig\n- Antworte NUR mit dem HTML, kein Markdown, keine Erklaerung";

        try {
            $result = $this->ai->chat('Du bist ein Elite-Webdesigner. Erstelle professionelle Landing Pages als HTML. Antworte NUR mit HTML-Code.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid, 0.7, 4000);
            $html = $result['content'] ?? '';
            $html = preg_replace('/^```(?:html)?\s*/m', '', $html);
            $html = preg_replace('/\s*```$/m', '', trim($html));
            return $html;
        } catch (\Throwable $e) {
            return $this->fallbackHtml($s);
        }
    }

    private function generateThankYouHtml(array $s, int $wid): string
    {
        $prompt = "Erstelle eine einfache, elegante Danke-Seite als HTML mit inline CSS.\nThema: \"{$s['topic']}\"\nFarben: Primary={$s['primary_color']}, BG={$s['bg_color']}, Text={$s['text_color']}, Font={$s['font']}\n\nInhalt: Grosses Haekchen/Checkmark, \"Vielen Dank!\", kurzer Text dass Anmeldung erfolgreich war und man E-Mail checken soll.\nOptional: Social-Share Buttons, \"Zurueck zur Startseite\" Link.\nFooter mit Impressum/Datenschutz Links.\nResponsive, max-width 640px.\nNUR HTML, kein Markdown.";

        try {
            $result = $this->ai->chat('Erstelle HTML. NUR HTML-Code, kein Markdown.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid, 0.7, 2000);
            $html = $result['content'] ?? '';
            $html = preg_replace('/^```(?:html)?\s*/m', '', $html);
            return preg_replace('/\s*```$/m', '', trim($html));
        } catch (\Throwable $e) {
            return '<div style="text-align:center;padding:80px 20px;font-family:Inter,sans-serif;"><h1>✅ Vielen Dank!</h1><p>Deine Anmeldung war erfolgreich. Bitte check deine E-Mails.</p></div>';
        }
    }

    private function fallbackHtml(array $s): string
    {
        $h = htmlspecialchars($s['headline'] ?? $s['topic'] ?? 'Willkommen');
        $sub = htmlspecialchars($s['subheadline'] ?? '');
        $cta = htmlspecialchars($s['cta_text'] ?? 'Jetzt starten');
        $pc = $s['primary_color'] ?? '#1E40AF';
        return "<div style=\"max-width:960px;margin:0 auto;padding:60px 20px;font-family:Inter,sans-serif;text-align:center;\"><h1 style=\"font-size:2.5rem;margin-bottom:16px;\">{$h}</h1><p style=\"font-size:1.2rem;opacity:.7;margin-bottom:32px;\">{$sub}</p><a href=\"#\" style=\"display:inline-block;padding:16px 40px;background:{$pc};color:#fff;border-radius:8px;text-decoration:none;font-weight:600;font-size:1.1rem;\">{$cta}</a></div>";
    }

    // ═══════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════

    private function aiSuggest(int $wid, string $prompt): array
    {
        try {
            $result = $this->ai->chat('Antworte NUR mit einem JSON-Array von Strings. Kein Markdown.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid, 0.9, 512);
            $parsed = $this->parseJson($result['content'] ?? '');
            if (is_array($parsed) && count($parsed) > 0) return array_slice($parsed, 0, 4);
        } catch (\Throwable $e) {}
        return ['Selbststaendige & Freelancer', 'Coaches & Berater', 'Online-Unternehmer', 'Einsteiger & Anfaenger'];
    }

    private function generateSlug(string $title): string
    {
        $slug = strtolower(trim($title));
        $slug = preg_replace('/[^a-z0-9\-]/', '-', $slug);
        $slug = preg_replace('/-+/', '-', $slug);
        return substr(trim($slug, '-'), 0, 100) . '-' . substr(uniqid(), -5);
    }

    private function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
        $clean = preg_replace('/\s*```$/m', '', trim($clean));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) {
            $parsed = json_decode($m[0], true);
        }
        return $parsed;
    }
}
