<?php
/**
 * glulando.de — Tool Generator Controller v2.8
 * v2.8: FIX Kurs-Banner-Layout. Der "Dein Kurs zum Tool"-Banner (v2.4) wurde
 *       als normales <div> ins Tool-HTML injiziert — das CSS des generierten
 *       Tools (a/button/div-Regeln, teils !important) hat Flex-Layout und
 *       Button-Groesse ueberschrieben: der CTA quetschte den Text auf wenige
 *       Pixel und ueberlagerte ihn. Der Banner laeuft jetzt in einem
 *       Shadow-DOM-Host (vollstaendige CSS-Isolation), mobil-first mit
 *       Ellipsis-Text, 44px-Touch-Target und body-padding-bottom, damit der
 *       Banner keinen Inhalt verdeckt.
 * v2.7: + TAGES-LIMIT-ANZEIGE. Hat ein KI-Tool ein daily_ai_limit, sieht der
 *       Member jetzt oben links eine Pille "Heute noch X von Y Analysen"
 *       (ToolLimitBadge). Nach jedem KI-Call zaehlt sie live runter, bei
 *       erreichtem Limit wird sie rot ("morgen wieder verfuegbar"). Vorher
 *       lief der Member unangekuendigt in den 429 und sah nur die generische
 *       Fehlermeldung des Tools. Rein additiv beim Ausliefern injiziert.
 * v2.6: FIX renderPublic gate — die Direkt-URL /tool/{id} war nur bei is_paid
 *       token-gesperrt. Punkte-only-Tools (points_price, is_paid=0) waren so
 *       ohne Token direkt aufrufbar (Paywall-Bypass). renderPublic sperrt
 *       jetzt bei is_paid ODER points_price ohne gueltiges ?k=-Token.
 * v2.5: + LIVE-KI fuer ki_powered-Tools. buildToolSystemPrompt() bekommt den
 *       tool_type; ist er 'ki_powered', wird ein KI-Block angehaengt, der die
 *       generierte HTML anweist, die Nutzereingabe per fetch() an
 *       POST /api/v1/tool/__GL_TOOL_ID__/ai (ToolAiController) zu senden und
 *       die Antwort anzuzeigen — statt aus einer hartcodierten JS-Liste.
 *       Der Token (?k=) wird aus der eigenen URL gelesen und mitgeschickt.
 *       Nach dem INSERT/UPDATE wird der Platzhalter __GL_TOOL_ID__ durch die
 *       echte Tool-ID ersetzt (in generate() und regenerate()).
 *       Greift NUR bei is_paid-Tools zur Laufzeit (Endpoint prueft strikt).
 * v2.4: + KURS-BANNER — Ist dem Tool ein Videokurs zugeordnet
 *       (linked_course_id), wird beim Ausliefern ein dezenter "Dein Kurs zum
 *       Tool"-Banner mit Deep-Link zur Kurs-Lernseite injiziert
 *       (https://{subdomain}.glulando.de/courses/{slug}/learn). So kommt der
 *       Member direkt aus dem Tool in den Kurs — ohne Umweg ueber den Space.
 *       Kauf-Auto-Freischaltung des Kurses erfolgt in ToolSalesController v1.2.
 * v2.3: WERT-UPGRADE — Tools liefern jetzt substanziellen, verkaufbaren
 *       Output (Orderbump-tauglich, ~9€ Wert): nicht nur eine Zahl, sondern
 *       eine ergebnisorientierte Auswertung mit erklaertem Score, einem
 *       personalisierten Schritt-fuer-Schritt-Aktionsplan, konkreten
 *       Empfehlungen, Beispielen und einem Merke-/Warnhinweis-Block.
 *       TOOL_MAX_TOKENS 4000 → 8000, Zeilen-/Groessenlimit erhoeht.
 *       Nur buildToolSystemPrompt + TOOL_MAX_TOKENS geaendert; greift
 *       automatisch fuer generate() UND regenerate() (Bestands-Aufwertung).
 * v2.2: Saubere Karten-Titel — title/description werden aus dem generierten
 *       HTML (<title>/<h1>/meta description) abgeleitet statt aus dem rohen
 *       Prompt. Verhindert "Erstelle einen ..."-Titel im Space-Grid.
 *       Fallback: bereinigter Prompt-Kurzsatz. Kein Extra-KI-Call.
 *       (Pricing bleibt in ToolSalesController::setPricing.)
 * v2.1: FIX Theme-Konflikt — neue WOW-Tools (v1.9-Prompt, oft dunkel)
 *       setzen jetzt per Prompt-Vorgabe class="gl-no-theme" auf <body>
 *       → Theme-Injection (v2.0, light) greift nur bei Alt-Tools.
 * v2.0: + Premium-Theme-Injection in renderPublic() — kuratierte CSS-Schicht
 *       (System-Fonts, Gradient-BG, Karten, Inputs, Buttons in Tenant-Farbe)
 *       wird beim Ausliefern vor </head> injiziert. Deterministisches
 *       Upgrade ALLER bestehenden Tools ohne Regenerierung; gespeichertes
 *       html_content bleibt unveraendert. Opt-out per Marker "gl-no-theme"
 *       im Tool-HTML. Keine externen Fonts (DSGVO).
 * v1.9: WOW-Design-Prompt, Sale-Felder in Listen, Paywall-Gate (?k=) auf
 *       /tool/{id} via ToolSalesController::verifyToken.
 * v1.8: + space_id — Tool kann direkt einem Community-Space zugeordnet werden.
 * v1.7: FIX Timeout — kompakter Prompt + maxTokens 4000.
 * v1.6: FIX Generierung — Model via AiService::resolveModel().
 * v1.5: + communityTools() — read-only Tool-Liste fuer Space-Kacheln
 * v1.4: FIX community_name → name
 * v1.3: FIX generateSlug (Umlaute), FIX return nach Validation-Errors
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\ToolLimitBadge;

class ToolGeneratorController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    private const FEATURE_KEY = 'tool_generate';

    /** v2.5: Platzhalter fuer die Tool-ID im Live-KI-Fetch-Block. Wird nach
     *  dem INSERT/UPDATE durch die echte ID ersetzt (Tool-ID existiert erst
     *  nach dem INSERT). */
    private const TOOL_ID_PLACEHOLDER = '__GL_TOOL_ID__';

    /** v2.3: Hoeher gesetzt (war 4000), damit Tools substanziellen Output
     *  (Auswertung + Aktionsplan + Empfehlungen) liefern koennen. 8000 bleibt
     *  unter der HTTP-Timeout-Grenze der genutzten Gemini-Modelle. */
    private const TOOL_MAX_TOKENS = 8000;

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->credits = new CreditService();
    }

    /**
     * GET /tool/{id}
     * v2.7: Tages-Limit-Anzeige fuer KI-Tools (ToolLimitBadge).
     * v2.6: Gate bei is_paid ODER points_price (Punkte-only-Tools schuetzen).
     * v2.0: Premium-Theme-Injection beim Ausliefern.
     * v1.9: Kostenpflichtige Tools nur mit gueltigem ?k= Token (48h, HMAC).
     */
    public function renderPublic(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { http_response_code(404); echo 'Tool nicht gefunden.'; exit; }

        $tool = $this->db->queryOne(
            "SELECT gt.html_content, gt.status, gt.is_paid, gt.price_eur, gt.points_price, gt.title,
                    gt.tool_type, gt.daily_ai_limit,
                    w.primary_color, w.subdomain,
                    c.slug AS course_slug, c.title AS course_title, c.status AS course_status
             FROM generated_tools gt
             JOIN webapps w ON w.id = gt.webapp_id
             LEFT JOIN courses c ON c.id = gt.linked_course_id
             WHERE gt.id = ? AND gt.status = 'active'",
            [$id]
        );

        if (!$tool || empty($tool->html_content)) {
            http_response_code(404);
            echo '<!DOCTYPE html><html><body style="font-family:sans-serif;text-align:center;padding:3rem;"><h2>Tool nicht gefunden</h2><p>Dieses Tool existiert nicht oder wurde deaktiviert.</p></body></html>';
            exit;
        }

        // v2.6: Token-Gate greift, sobald das Tool kostenpflichtig ODER per
        // Punkte einloesbar ist. Ein gueltiges ?k=-Token bekommt der Member
        // nur ueber /tools/{id}/access nach Kauf/Punkte-Einloesung.
        $token = (string)($_GET['k'] ?? '');
        $pointsPrice = isset($tool->points_price) && $tool->points_price !== null ? (int)$tool->points_price : 0;
        $gated = !empty($tool->is_paid) || $pointsPrice > 0;
        if ($gated) {
            if (!ToolSalesController::verifyToken($id, $token)) {
                $this->renderPaywall($tool);
                exit;
            }
        }

        try {
            $this->db->execute("UPDATE generated_tools SET views = views + 1 WHERE id = ?", [$id]);
        } catch (\Throwable $e) { /* ignore */ }

        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: ALLOWALL');
        header('Cache-Control: private, max-age=60');
        $out = $this->injectTheme((string)$tool->html_content, (string)($tool->primary_color ?: '#6366f1'));
        // v2.4: Kurs-Banner injizieren, wenn ein aktiver Kurs zugeordnet ist.
        if (!empty($tool->course_slug) && ($tool->course_status ?? '') === 'published') {
            $out = $this->injectCourseBanner(
                $out,
                (string)$tool->course_slug,
                (string)($tool->course_title ?: 'Zum Kurs'),
                (string)($tool->subdomain ?: 'app'),
                (string)($tool->primary_color ?: '#6366f1')
            );
        }
        // v2.7: Rest-Kontingent des Tages anzeigen (nur KI-Tools mit Limit).
        $dailyLimit = isset($tool->daily_ai_limit) && $tool->daily_ai_limit !== null ? (int)$tool->daily_ai_limit : 0;
        if ($dailyLimit > 0 && ($tool->tool_type ?? '') === 'ki_powered') {
            try {
                $out = ToolLimitBadge::inject($out, $id, $dailyLimit, $token, (string)($tool->primary_color ?: '#6366f1'));
            } catch (\Throwable $e) { /* Anzeige darf das Tool nie kippen */ }
        }
        echo $out;
        exit;
    }

    /**
     * v2.0: Kuratierte Premium-CSS-Schicht vor </head> injizieren.
     * Additiv + reversibel: DB-HTML bleibt unveraendert. Opt-out via Marker
     * "gl-no-theme" im Tool-HTML (neue WOW-Tools setzen ihn per Prompt,
     * siehe v2.1). Theme ist bewusst light & kontrastsicher und
     * ueberschreibt nur generische Elemente/klassische Muster der Alt-Tools.
     */
    private function injectTheme(string $html, string $primary): string
    {
        if (stripos($html, 'gl-no-theme') !== false) return $html;
        $pos = stripos($html, '</head>');
        if ($pos === false) return $html;

        $p = preg_match('/^#[0-9a-f]{6}$/i', $primary) ? $primary : '#6366f1';
        $css = '<style id="gl-tool-theme">'
            . ':root{--glp:' . $p . ';}'
            . 'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif!important;'
            . 'background:linear-gradient(160deg,#eef2ff 0%,#f8fafc 45%,#f5f3ff 100%)!important;'
            . 'color:#0f172a;-webkit-font-smoothing:antialiased;min-height:100vh;}'
            . 'body>div:first-of-type,.c,.container,.card,.wrap{background:#fff!important;'
            . 'border:1px solid #e2e8f0!important;border-radius:22px!important;'
            . 'box-shadow:0 10px 40px rgba(15,23,42,.08)!important;}'
            . 'h1{font-weight:800!important;letter-spacing:-.02em;line-height:1.2;'
            . 'background:linear-gradient(90deg,var(--glp),#0f172a);-webkit-background-clip:text;'
            . 'background-clip:text;color:transparent!important;}'
            . 'h2,h3{color:#0f172a;letter-spacing:-.01em;}'
            . 'label{font-weight:600;color:#334155;}'
            . 'input:not([type=radio]):not([type=checkbox]),select,textarea{'
            . 'border:1.5px solid #e2e8f0!important;border-radius:12px!important;'
            . 'padding:11px 13px!important;font-size:15px!important;background:#f8fafc!important;'
            . 'color:#0f172a!important;min-height:44px;box-sizing:border-box;outline:none;'
            . 'transition:border-color .15s,box-shadow .15s,background .15s;}'
            . 'input:not([type=radio]):not([type=checkbox]):focus,select:focus,textarea:focus{'
            . 'border-color:var(--glp)!important;background:#fff!important;'
            . 'box-shadow:0 0 0 3px color-mix(in srgb,var(--glp) 18%,transparent)!important;}'
            . 'button{background:linear-gradient(135deg,var(--glp),color-mix(in srgb,var(--glp) 70%,#0f172a))!important;'
            . 'color:#fff!important;border:none!important;border-radius:14px!important;'
            . 'font-weight:700!important;min-height:48px;cursor:pointer;'
            . 'box-shadow:0 6px 18px color-mix(in srgb,var(--glp) 35%,transparent)!important;'
            . 'transition:transform .15s,box-shadow .15s,filter .15s;}'
            . 'button:hover{transform:translateY(-1px);filter:brightness(1.05);'
            . 'box-shadow:0 8px 24px color-mix(in srgb,var(--glp) 45%,transparent)!important;}'
            . 'button:active{transform:scale(.98);}'
            . '.res,.result,.output,.ergebnis{background:linear-gradient(135deg,#f8fafc,#eef2ff)!important;'
            . 'border:1px solid #e2e8f0!important;border-radius:16px!important;'
            . 'animation:glFade .35s ease-out;}'
            . '.bar,.progress,progress{border-radius:99px!important;overflow:hidden;}'
            . '.bar>div,.bar-inner,.progress>div{border-radius:99px!important;'
            . 'transition:width .6s cubic-bezier(.4,0,.2,1)!important;}'
            . '.ft,footer,.footer{opacity:.65;}'
            . '@keyframes glFade{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}'
            . '@media(max-width:480px){body{padding:10px!important;}'
            . 'body>div:first-of-type,.c,.container,.card,.wrap{padding:18px!important;margin:8px auto!important;}}'
            . '</style>';

        return substr($html, 0, $pos) . $css . substr($html, $pos);
    }

    /**
     * v2.8: "Dein Kurs zum Tool"-Banner vor </body> injizieren — jetzt in
     * einem Shadow DOM. Grund: das CSS des KI-generierten Tools (globale
     * a/button/div-Regeln, teils !important) hat das Flex-Layout des alten
     * Inline-Banners zerschossen; der CTA-Button ueberlagerte den Text.
     * Shadow DOM isoliert vollstaendig — kein Tool-CSS kann mehr eingreifen.
     * Mobile-first: Ellipsis-Text, 44px Touch-Target, Body-Padding gegen
     * Verdeckung, schliessbar. Wird nur bei aktivem Kurs aufgerufen.
     */
    private function injectCourseBanner(string $html, string $slug, string $courseTitle, string $subdomain, string $primary): string
    {
        $pos = strripos($html, '</body>');
        if ($pos === false) return $html;

        $p = preg_match('/^#[0-9a-f]{6}$/i', $primary) ? $primary : '#6366f1';
        $url = 'https://' . rawurlencode($subdomain) . '.glulando.de/courses/' . rawurlencode($slug) . '/learn';

        $flags  = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
        $jUrl   = json_encode($url, $flags);
        $jTitle = json_encode(mb_substr($courseTitle, 0, 60), $flags);
        $jColor = json_encode($p, $flags);

        $banner = <<<GLBANNER
<div id="gl-course-banner"></div><script>(function(){
var h=document.getElementById('gl-course-banner');
if(!h||!h.attachShadow)return;
var U={$jUrl},T={$jTitle},P={$jColor};
var r=h.attachShadow({mode:'open'}),s=document.createElement('style');
s.textContent=":host{all:initial;position:fixed;left:12px;right:12px;bottom:12px;z-index:2147483000;display:block;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif}"
+".b{display:flex;align-items:center;gap:10px;max-width:560px;margin:0 auto;padding:10px 12px;background:#0f172a;border:1px solid "+P+";border-radius:16px;box-shadow:0 8px 30px rgba(15,23,42,.35);box-sizing:border-box}"
+".i{flex:0 0 auto;font-size:20px;line-height:1}"
+".t{flex:1 1 auto;min-width:0;color:#e2e8f0}"
+".e{display:block;font-size:10px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;color:"+P+";white-space:nowrap;overflow:hidden;text-overflow:ellipsis}"
+".n{display:block;font-size:13px;font-weight:600;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}"
+".c{flex:0 0 auto;display:inline-flex;align-items:center;background:"+P+";color:#fff;text-decoration:none;font-size:13px;font-weight:700;padding:0 14px;min-height:44px;border-radius:10px;white-space:nowrap}"
+".x{flex:0 0 auto;background:none;border:0;color:#94a3b8;font-size:20px;line-height:1;padding:6px 2px;cursor:pointer}"
+"@media(max-width:360px){.e{display:none}.c{padding:0 10px}}";
var b=document.createElement('div');b.className='b';
b.innerHTML='<span class="i">&#127891;</span><div class="t"><span class="e">Dein Kurs zum Tool</span><span class="n"></span></div><a class="c" target="_top" rel="noopener"></a><button class="x" aria-label="Schliessen">&times;</button>';
b.querySelector('.n').textContent=T;
var a=b.querySelector('.c');a.href=U;a.textContent='Ansehen \u2192';
b.querySelector('.x').addEventListener('click',function(){h.remove();try{document.body.style.paddingBottom='';}catch(e){}});
r.appendChild(s);r.appendChild(b);
try{document.body.style.paddingBottom='88px';}catch(e){}
})();</script>
GLBANNER;

        return substr($html, 0, $pos) . $banner . substr($html, $pos);
    }

    /** v1.9: Paywall-Seite fuer gesperrte Tools ohne gueltigen Token. */
    private function renderPaywall(object $tool): void
    {
        $title = htmlspecialchars(mb_substr((string)$tool->title, 0, 80), ENT_QUOTES, 'UTF-8');
        $price = $tool->price_eur ? number_format((float)$tool->price_eur, 2, ',', '.') . ' €' : '';
        $pointsPrice = isset($tool->points_price) && $tool->points_price !== null ? (int)$tool->points_price : 0;
        // Punkte-only-Tools: Punkte-Hinweis statt Euro-Preis anzeigen.
        $priceHtml = '';
        if ($price !== '') {
            $priceHtml = '<div class="p">' . $price . '</div>';
        } elseif ($pointsPrice > 0) {
            $priceHtml = '<div class="p">&#11088; ' . $pointsPrice . ' Punkte</div>';
        }
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: ALLOWALL');
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Premium-Tool</title><style>body{margin:0;font-family:system-ui,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#0f172a,#1e1b4b);color:#fff;padding:1rem;box-sizing:border-box}'
            . '.c{max-width:420px;text-align:center;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:20px;padding:2rem 1.5rem;backdrop-filter:blur(8px)}'
            . '.i{font-size:2.6rem}h1{font-size:1.2rem;margin:.6rem 0 .4rem}p{color:#cbd5e1;font-size:.9rem;line-height:1.5;margin:0 0 1rem}'
            . '.p{font-size:1.6rem;font-weight:800;background:linear-gradient(90deg,#a78bfa,#60a5fa);-webkit-background-clip:text;background-clip:text;color:transparent;margin-bottom:1rem}'
            . '</style></head><body><div class="c"><div class="i">&#128274;</div><h1>' . $title . '</h1>'
            . '<p>Dieses Premium-Tool ist Teil deiner Community.<br>Schalte es dort mit einem Klick frei.</p>'
            . $priceHtml
            . '<p style="font-size:.8rem;color:#94a3b8">&Ouml;ffne das Tool in deiner Community, um es freizuschalten.</p>'
            . '</div></body></html>';
    }

    /**
     * POST /api/v1/admin/tools/generate
     */
    public function generate(array $params = []): void
    {
        $user    = $this->getAuthUser();
        $webapp  = $this->getWebApp($user);
        $input   = $this->getJsonInput();
        $role    = $this->detectRole($user);
        $prompt  = trim($input['prompt'] ?? '');
        $category = trim($input['category'] ?? 'allgemein');
        $linkedCourseId = !empty($input['linked_course_id']) ? (int)$input['linked_course_id'] : null;
        $toolType = in_array($input['tool_type'] ?? '', ['static','ki_powered']) ? $input['tool_type'] : 'static';

        // v1.8: optionale Space-Zuordnung (nur Admin, Space muss zur WebApp gehoeren)
        $spaceId = !empty($input['space_id']) ? (int)$input['space_id'] : null;
        if ($spaceId && $role === 'admin') {
            $sp = $this->db->queryOne("SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$spaceId, $webapp->id]);
            if (!$sp) { $spaceId = null; }
        } else {
            $spaceId = null;
        }

        if (empty($prompt) || mb_strlen($prompt) < 10) {
            Response::error('Beschreibe dein Tool in mindestens 10 Zeichen.', 422);
            return;
        }

        $cost = $this->credits->getCost(self::FEATURE_KEY);
        if ($cost <= 0) { $cost = 5; }
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benoetigt: $cost.", 402, [
                'required' => $cost,
                'balance'  => $this->credits->getBalance($user->sub, $webapp->id),
            ]);
            return;
        }

        $settings = $this->db->queryOne(
            "SELECT primary_color, name FROM webapps WHERE id = ?",
            [$webapp->id]
        );
        $brandColor = $settings->primary_color ?? '#6366f1';
        $brandName  = $settings->name ?? 'glulando';

        $systemPrompt = $this->buildToolSystemPrompt($brandColor, $brandName, $category, $toolType);
        $messages = [['role' => 'user', 'content' => $prompt]];
        $model = $this->ai->resolveModel($webapp->id, 'coaching');

        try {
            $aiResponse = $this->ai->chat($systemPrompt, $messages, $model, $webapp->id, 0.4, self::TOOL_MAX_TOKENS);
        } catch (\RuntimeException $e) {
            Response::error('KI-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        $html = $this->extractHtml($aiResponse['content']);
        if (!$html) {
            Response::error('KI konnte kein valides Tool generieren. Bitte Prompt anpassen.', 422);
            return;
        }

        $newBalance = $this->credits->deduct(
            $user->sub, $webapp->id, self::FEATURE_KEY,
            "Tool generiert: " . mb_substr($prompt, 0, 50)
        );

        $slug = $this->generateSlug($prompt);

        // v2.2: sauberer Karten-Titel + Beschreibung aus dem HTML ableiten
        $title = $this->deriveTitle($html, $prompt, $brandName);
        $desc  = $this->deriveDescription($html, $prompt);

        $toolId = $this->db->insert(
            "INSERT INTO generated_tools (webapp_id, user_id, role, title, description, category, prompt, html_content, tool_slug, tool_type, linked_course_id, space_id, credits_used, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
            [
                $webapp->id,
                $role === 'member' ? $user->sub : null,
                $role,
                $title,
                $desc,
                $category,
                $prompt,
                $html,
                $slug,
                $toolType,
                $linkedCourseId,
                $spaceId,
                $cost,
            ]
        );

        // v2.5: Platzhalter __GL_TOOL_ID__ im Fetch-Block durch die echte Tool-ID
        // ersetzen (existiert erst nach dem INSERT). Nur bei ki_powered relevant.
        if ($toolId && str_contains($html, self::TOOL_ID_PLACEHOLDER)) {
            $html = str_replace(self::TOOL_ID_PLACEHOLDER, (string)$toolId, $html);
            $this->db->execute("UPDATE generated_tools SET html_content = ? WHERE id = ?", [$html, $toolId]);
        }

        Response::success([
            'id'       => $toolId,
            'title'    => $title,
            'slug'     => $slug,
            'html'     => $html,
            'space_id' => $spaceId,
            'credits'  => ['used' => $cost, 'balance' => $newBalance],
        ], 'Tool erfolgreich generiert!');
    }

    /**
     * POST /api/v1/admin/tools/generated/{id}/regenerate
     */
    public function regenerate(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);
        $id     = (int)($params['id'] ?? 0);
        $input  = $this->getJsonInput();
        $extraPrompt = trim($input['prompt'] ?? '');

        $tool = $this->db->queryOne(
            "SELECT * FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($role === 'member' && (int)$tool->user_id !== (int)$user->sub) {
            Response::error('Kein Zugriff.', 403); return;
        }

        $cost = $this->credits->getCost(self::FEATURE_KEY);
        if ($cost <= 0) { $cost = 5; }
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benoetigt: $cost.", 402);
            return;
        }

        $settings = $this->db->queryOne("SELECT primary_color, name FROM webapps WHERE id = ?", [$webapp->id]);
        $brandColor = $settings->primary_color ?? '#6366f1';
        $brandName  = $settings->name ?? 'glulando';

        $fullPrompt = $tool->prompt;
        if ($extraPrompt) {
            $fullPrompt .= "\n\nAENDERUNGSWUNSCH: " . $extraPrompt;
        }

        $toolType = in_array($tool->tool_type ?? 'static', ['static','ki_powered']) ? $tool->tool_type : 'static';
        $systemPrompt = $this->buildToolSystemPrompt($brandColor, $brandName, $tool->category, $toolType);
        $messages = [['role' => 'user', 'content' => $fullPrompt]];
        $model = $this->ai->resolveModel($webapp->id, 'coaching');

        try {
            $aiResponse = $this->ai->chat($systemPrompt, $messages, $model, $webapp->id, 0.4, self::TOOL_MAX_TOKENS);
        } catch (\RuntimeException $e) {
            Response::error('KI-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        $html = $this->extractHtml($aiResponse['content']);
        if (!$html) {
            Response::error('Regenerierung fehlgeschlagen.', 422);
            return;
        }

        // v2.5: Platzhalter durch echte Tool-ID ersetzen (ID ist hier bekannt).
        if (str_contains($html, self::TOOL_ID_PLACEHOLDER)) {
            $html = str_replace(self::TOOL_ID_PLACEHOLDER, (string)$id, $html);
        }

        $newBalance = $this->credits->deduct($user->sub, $webapp->id, self::FEATURE_KEY, "Tool regeneriert: #$id");

        // v2.2: Titel/Beschreibung aus neuem HTML aktualisieren
        $newTitle = $this->deriveTitle($html, $tool->prompt, $brandName);
        $newDesc  = $this->deriveDescription($html, $tool->prompt);

        $this->db->execute(
            "UPDATE generated_tools SET html_content = ?, title = ?, description = ?, credits_used = credits_used + ?, updated_at = NOW() WHERE id = ?",
            [$html, $newTitle, $newDesc, $cost, $id]
        );

        Response::success([
            'id'   => $id,
            'html' => $html,
            'title' => $newTitle,
            'credits' => ['used' => $cost, 'balance' => $newBalance],
        ], 'Tool neu generiert!');
    }

    /**
     * PUT /api/v1/admin/tools/generated/{id}/link-course
     */
    public function linkCourse(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $id     = (int)($params['id'] ?? 0);
        $input  = $this->getJsonInput();
        $courseId = isset($input['course_id']) ? (int)$input['course_id'] : null;

        $tool = $this->db->queryOne(
            "SELECT id FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        $this->db->execute(
            "UPDATE generated_tools SET linked_course_id = ? WHERE id = ?",
            [$courseId ?: null, $id]
        );

        Response::success(null, $courseId ? 'Mit Kurs verknuepft.' : 'Verknuepfung entfernt.');
    }

    /**
     * PUT /api/v1/admin/tools/generated/{id}/link-space
     * v1.8: Tool einem Community-Space zuordnen (oder Zuordnung entfernen).
     */
    public function linkSpace(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $id     = (int)($params['id'] ?? 0);
        $input  = $this->getJsonInput();
        $spaceId = isset($input['space_id']) ? (int)$input['space_id'] : null;

        $tool = $this->db->queryOne(
            "SELECT id FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($spaceId) {
            $sp = $this->db->queryOne("SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$spaceId, $webapp->id]);
            if (!$sp) { Response::error('Space nicht gefunden.', 404); return; }
        }

        $this->db->execute(
            "UPDATE generated_tools SET space_id = ? WHERE id = ?",
            [$spaceId ?: null, $id]
        );

        Response::success(null, $spaceId ? 'Mit Space verknuepft.' : 'Space-Verknuepfung entfernt.');
    }

    /**
     * GET /api/v1/admin/tools/courses
     */
    public function listCourses(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $courses = $this->db->query(
            "SELECT id, title, status FROM courses WHERE webapp_id = ? ORDER BY title",
            [$webapp->id]
        );

        Response::success(['courses' => $courses ?: []]);
    }

    /**
     * GET /api/v1/admin/tools/generated
     * v1.9: + is_paid, price_eur, digistore_product_id (Admin-Liste)
     */
    public function index(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);

        if ($role === 'member') {
            $tools = $this->db->query(
                "SELECT id, title, category, tool_slug, tool_type, credits_used, status, created_at FROM generated_tools WHERE webapp_id = ? AND user_id = ? ORDER BY created_at DESC",
                [$webapp->id, $user->sub]
            );
        } else {
            $tools = $this->db->query(
                "SELECT gt.id, gt.title, gt.category, gt.tool_slug, gt.tool_type, gt.linked_course_id, gt.space_id, gt.views, gt.leads_captured, gt.credits_used, gt.status, gt.created_at, gt.is_paid, gt.price_eur, gt.points_price, gt.daily_ai_limit, gt.digistore_product_id, c.title AS course_title, cs.name AS space_name FROM generated_tools gt LEFT JOIN courses c ON c.id = gt.linked_course_id LEFT JOIN community_spaces cs ON cs.id = gt.space_id WHERE gt.webapp_id = ? AND gt.role = 'admin' ORDER BY gt.created_at DESC",
                [$webapp->id]
            );
        }

        Response::success(['tools' => $tools ?: [], 'count' => count($tools ?: [])]);
    }

    /**
     * GET /api/v1/community/tools?category=abnehmen&space_id=12
     * v1.9: + is_paid, price_eur (fuer Member-Paywall-Badges).
     * v1.8: space_id-Filter. Bei space_id UND category: OR-Verknuepfung.
     */
    public function communityTools(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $category = trim($_GET['category'] ?? '');
        $spaceId  = (int)($_GET['space_id'] ?? 0);

        $sql = "SELECT id, title, description, category, tool_slug, tool_type, is_paid, price_eur, points_price
                FROM generated_tools
                WHERE webapp_id = ? AND role = 'admin' AND status = 'active'";
        $args = [$webapp->id];

        if ($spaceId > 0 && $category !== '') {
            $sql .= " AND (space_id = ? OR category = ?)";
            $args[] = $spaceId;
            $args[] = $category;
        } elseif ($spaceId > 0) {
            $sql .= " AND space_id = ?";
            $args[] = $spaceId;
        } elseif ($category !== '') {
            $sql .= " AND category = ?";
            $args[] = $category;
        }
        $sql .= " ORDER BY created_at DESC LIMIT 60";

        $tools = $this->db->query($sql, $args);

        Response::success(['tools' => $tools ?: [], 'count' => count($tools ?: [])]);
    }

    /**
     * GET /api/v1/admin/tools/generated/{id}
     */
    public function show(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);
        $id     = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT gt.*, c.title AS course_title, cs.name AS space_name FROM generated_tools gt LEFT JOIN courses c ON c.id = gt.linked_course_id LEFT JOIN community_spaces cs ON cs.id = gt.space_id WHERE gt.id = ? AND gt.webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($role === 'member' && (int)$tool->user_id !== (int)$user->sub) {
            Response::error('Kein Zugriff.', 403); return;
        }

        Response::success(['tool' => $tool]);
    }

    /**
     * DELETE /api/v1/admin/tools/generated/{id}
     */
    public function delete(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);
        $id     = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT id, user_id FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($role === 'member' && (int)$tool->user_id !== (int)$user->sub) {
            Response::error('Kein Zugriff.', 403); return;
        }

        $this->db->execute("DELETE FROM generated_tools WHERE id = ?", [$id]);
        Response::success(null, 'Tool geloescht.');
    }

    // Helpers

    /**
     * v2.2: Sauberen Karten-Titel aus dem generierten HTML ableiten.
     * Reihenfolge: <title> → erstes <h1> → bereinigter Prompt-Kurzsatz.
     * Entfernt Brand-Praefixe/-Suffixe ("KI Glulando Community - ...").
     */
    private function deriveTitle(string $html, string $prompt, string $brandName): string
    {
        $title = '';
        if (preg_match('/<title[^>]*>(.*?)<\/title>/si', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        }
        if ($title === '' && preg_match('/<h1[^>]*>(.*?)<\/h1>/si', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        }

        // Brand-Praefix/-Suffix entfernen (z.B. "KI Glulando Community - Rechner")
        $brandPat = preg_quote($brandName, '/');
        $title = preg_replace('/^(KI\s+)?(' . $brandPat . '|Glulando Community|Glulando)\s*[-–:]\s*/iu', '', $title);
        $title = preg_replace('/\s*[-–:]\s*(KI\s+)?(' . $brandPat . '|Glulando Community|Glulando)\s*$/iu', '', $title);
        $title = trim($title);

        // Fallback: Prompt bereinigen
        if (mb_strlen($title) < 3) {
            $title = $this->cleanPromptTitle($prompt);
        }
        return mb_substr($title, 0, 120);
    }

    /**
     * v2.2: Kurzbeschreibung aus meta description, sonst bereinigter Prompt.
     */
    private function deriveDescription(string $html, string $prompt): ?string
    {
        $desc = '';
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']/si', $html, $m)) {
            $desc = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        }
        if (mb_strlen($desc) < 8) {
            // Erster Satz des bereinigten Prompts
            $p = preg_replace('/^(Erstelle|Baue|Mache|Generiere|Bau|Ich will|Ich moechte|Ich möchte)\s+((mir\s+)?(einen|eine|ein)\s+)?/iu', '', trim($prompt));
            $p = preg_replace('/\.\s.*$/s', '', $p);
            $desc = trim($p);
        }
        $desc = mb_substr($desc, 0, 160);
        return $desc !== '' ? $desc : null;
    }

    /** v2.2: "Erstelle einen ..."-Praefixe aus dem Prompt schneiden. */
    private function cleanPromptTitle(string $prompt): string
    {
        $s = trim($prompt);
        $s = preg_replace('/^(Erstelle|Baue|Mache|Generiere|Bau|Ich will|Ich moechte|Ich möchte)\s+((mir\s+)?(einen|eine|ein)\s+)?/iu', '', $s);
        $s = preg_replace('/^(ein\s+)?Tool\s+f(ü|ue)r\s+/iu', '', $s);
        // Bis zum ersten Satzende
        $s = preg_replace('/\.\s.*$/s', '', $s);
        if (mb_strlen($s) > 0) { $s = mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1); }
        return mb_substr(trim($s), 0, 120);
    }

    /**
     * v2.3: WOW-Design + WERT-System. Tools sollen sich wie ein 9€-Produkt
     * anfuehlen: nicht nur eine Zahl, sondern eine echte, personalisierte
     * Auswertung mit erklaertem Ergebnis, konkretem Aktionsplan und
     * umsetzbaren Empfehlungen. Kompakt genug fuer die Timeout-Grenze.
     * v2.1: + Pflicht-Klasse gl-no-theme auf <body>.
     * v2.2: + kurzer, praegnanter <title> ohne Brand-Praefix als Pflicht.
     * v2.5: + optionaler LIVE-KI-Block bei tool_type='ki_powered'.
     */
    private function buildToolSystemPrompt(string $brandColor, string $brandName, string $category, string $toolType = 'static'): string
    {
        $base = <<<PROMPT
Du bist ein preisgekroenter Produkt-Designer & Fach-Coach. Erstelle ein vollstaendiges, lauffaehiges Tool als EINE HTML-Datei, das sich wie ein hochwertiges Bezahl-Produkt (Wert ca. 9 EUR) anfuehlt — auch wenn der Nutzer-Prompt vage ist. Denke selbststaendig mit: ergaenze sinnvolle Eingabefelder, realistische Beispielwerte und ein aussagekraeftiges, ausfuehrliches Ergebnis. Der Nutzer soll nach der Ausgabe das Gefuehl haben: "Das hat mir echt weitergeholfen."

TECHNIK:
- HTML5 + CSS3 + Vanilla JS, KEINE externen Libraries
- Mobile-first, Touch-Targets min. 44px, voll responsiv
- Deutsche Texte, Labels an allen Inputs, robuste Eingabe-Pruefung (keine NaN/undefined in der Ausgabe)
- PFLICHT: Setze auf das <body>-Tag exakt die Klasse "gl-no-theme", z.B. <body class="gl-no-theme">
- PFLICHT: Kurzer, praegnanter Produktname im <title> (2-4 Woerter, z.B. "Keto-Makro-Rechner"). KEIN Brand-Name, KEIN Satz, KEIN "Erstelle...". Ergaenze eine <meta name="description"> mit einem Nutzen-Satz (max. 120 Zeichen).

DESIGN-SYSTEM (Pflicht):
- Dunkler Premium-Hintergrund: linear-gradient(135deg,#0f172a,#1e1b4b) ODER heller Clean-Look — passend zur Kategorie
- Akzent/CTA: {$brandColor} + Verlauf daraus; Karten mit border-radius:16px, weichem Schatten, dezentem Glas-Effekt
- Hero oben: Emoji-Icon gross, praegnanter Titel, 1 Satz Nutzen
- Inputs mit sinnvollen Defaults vorbefuellt (Tool wirkt sofort lebendig)
- Micro-Interactions: Button-Hover, sanfte Einblendung des Ergebnisses, 1-2 kurze @keyframes
- Footer: dezent "Erstellt mit {$brandName}"

WERT-AUSGABE (Pflicht — das ist der Kern, macht den 9-EUR-Wert):
Das Ergebnis darf NIE nur eine nackte Zahl sein. Nach dem Absenden zeigt das Tool eine strukturierte, personalisierte Auswertung in DIESER Reihenfolge:
1. HAUPTERGEBNIS visuell: grosse animierte Zahl (Count-up) ODER Score-Ring (conic-gradient) ODER Fortschrittsbalken, mit farbiger Einordnung (rot/gelb/gruen) und einem Ergebnis-Label (z.B. "Sehr gut", "Handlungsbedarf").
2. ERKLAERUNG: 2-3 Saetze, die dem Nutzer verstaendlich sagen, WAS das Ergebnis fuer IHN bedeutet und WIE es zustande kommt (nutze die eingegebenen Werte, damit es persoenlich wirkt).
3. AKTIONSPLAN: eine nummerierte Liste mit 3-5 konkreten, sofort umsetzbaren Schritten, individuell abgeleitet aus den Eingaben (nicht generisch). Jeder Schritt 1-2 Saetze mit dem konkreten "Wie".
4. PROFI-TIPPS: 2-3 Bullet-Empfehlungen oder Best Practices, die ueber das Offensichtliche hinausgehen (Insider-Wissen, haeufige Fehler, Faustregeln).
5. Optional passend zur Kategorie: eine kleine Vergleichs-/Referenztabelle, ein Beispiel-Rechenweg oder ein Merksatz-Kasten.
6. HINWEIS-KASTEN am Ende: kurzer, ehrlicher Disclaimer bzw. Kontext ("Richtwert, keine medizinische/rechtliche Beratung" — passend zur Kategorie).
Der Text soll konkret, motivierend und leicht verstaendlich sein (Du-Ansprache, kurze Saetze, aktive Sprache). Rechne echte Werte, keine Platzhalter.

UMFANG:
- Reichhaltig, aber effizient: MAXIMAL ~380 Zeilen bzw. ~26KB. Kein Fuelltext, keine Code-Kommentare, kurze CSS-Klassennamen. Lieber dichter, wertvoller Inhalt als aufgeblaehtes Markup.

KATEGORIE: {$category}
PROMPT;

        if ($toolType === 'ki_powered') {
            $base .= "\n\n" . $this->kiPoweredBlock();
        } else {
            $base .= "\n- Kein Backend, keine Netzwerk-Requests (reines Offline-Tool).";
        }

        $base .= "\n\nANTWORT: NUR HTML-Code, kein Markdown. Beginne mit <!DOCTYPE html>, ende mit </html>.";
        return $base;
    }

    /**
     * v2.5: Anweisungs-Block fuer Live-KI-Tools. Die generierte HTML soll die
     * Nutzereingabe an den serverseitigen KI-Endpoint schicken (echte,
     * dynamische Antworten statt hartcodierter JS-Liste). Token wird aus der
     * eigenen URL (?k=) gelesen. __GL_TOOL_ID__ wird nach dem Speichern durch
     * die echte Tool-ID ersetzt.
     */
    private function kiPoweredBlock(): string
    {
        $ph = self::TOOL_ID_PLACEHOLDER;
        return <<<KIBLOCK
LIVE-KI (Pflicht — dieses Tool ist KI-gestuetzt):
Statt einer hartcodierten Datenliste im JS holt dieses Tool sein Ergebnis LIVE von einer KI. Baue es exakt so:
- Beim Klick auf den Haupt-Button: Eingabe(n) einsammeln, Button auf "Analysiere ..." setzen (disabled), einen kurzen Lade-Spinner im Ergebnisbereich zeigen.
- Sende einen fetch()-POST an: '/api/v1/tool/{$ph}/ai' + (window.location.search || '')
  So bleibt der Zugangs-Token (?k=) aus der aktuellen URL erhalten.
- fetch-Optionen: method 'POST', headers { 'Content-Type': 'application/json' }, credentials 'include',
  body: JSON.stringify({ input: <die Nutzereingabe als String>, context: <optionaler Kurzkontext oder ''> }).
- Antwort: JSON { success, data: { answer } }. Zeige data.answer im Ergebnisbereich an
  (Zeilenumbrueche \\n in <br> wandeln, "- " Zeilen als Liste). Bei success=false oder Netzwerkfehler:
  freundliche Fehlermeldung ("KI gerade nicht erreichbar, bitte erneut versuchen"), Button wieder aktivieren.
- Bei HTTP-Status 429 ist das Tages-Limit erreicht: zeige die Server-Meldung (message) unveraendert an
  ("Tages-Limit erreicht ...") statt einer generischen Fehlermeldung.
- KEINE hartcodierte Ergebnis-Datenbank im JS. Die KI liefert Zahl, Einordnung, Aktionsplan und Tipps als Text —
  strukturiere die Ausgabe optisch (Karten/Ueberschriften), aber die Inhalte kommen aus data.answer.
- Das Design-System und die Ergebnis-Optik oben gelten weiterhin (Hero, Karten, sanfte Einblendung).
KIBLOCK;
    }

    private function extractHtml(string $content): ?string
    {
        if (preg_match('/```html\s*(<!DOCTYPE.*?<\/html>)\s*```/si', $content, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/(<!DOCTYPE.*?<\/html>)/si', $content, $m)) {
            return trim($m[1]);
        }
        $trimmed = trim($content);
        if (str_starts_with($trimmed, '<!DOCTYPE') || str_starts_with($trimmed, '<html')) {
            return $trimmed;
        }
        return null;
    }

    private function generateSlug(string $text): string
    {
        $slug = mb_strtolower(trim($text));
        $search  = [chr(0xC3).chr(0xA4), chr(0xC3).chr(0xB6), chr(0xC3).chr(0xBC),
                    chr(0xC3).chr(0x84), chr(0xC3).chr(0x96), chr(0xC3).chr(0x9C),
                    chr(0xC3).chr(0x9F)];
        $replace = ['ae', 'oe', 'ue', 'ae', 'oe', 'ue', 'ss'];
        $slug = str_replace($search, $replace, $slug);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        return mb_substr($slug, 0, 80) . '-' . substr(uniqid(), -4);
    }

    private function detectRole(object $user): string
    {
        $row = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        return ($row && $row->role === 'admin') ? 'admin' : 'member';
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebApp(object $user): object
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if ($wid) {
            $w = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
            if ($w) return $w;
        }
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
