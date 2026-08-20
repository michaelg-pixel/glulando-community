<?php
/**
 * glulando.de — Community Campaign PRODUCT Controller v1.0 (20.08.2026)
 *
 * Kampagne fuer ein AFFILIATE-PRODUKT (product_catalog, category='affiliate').
 * Schwesterklasse zu CommunityCampaignController (Kurs-Kampagne) — bewusst
 * additiv, damit die laufende Kurs-Kampagne nicht angefasst wird.
 *
 * Unterschiede zur Kurs-Kampagne:
 *  - CTA zeigt auf den getrackten Redirect /api/v1/affiliate/click/{id}
 *    (AffiliateClickController: Klick-Log + DS24-Vendor-Tagging + campaignkey).
 *  - Verkaufs-Posts bekommen deterministisch die Provisions-Offenlegung
 *    (UWG 5a Abs. 4) angehaengt — die schoene Affiliate-Karte im Feed kommt
 *    hier nicht, weil scheduled_posts kein metadata-Feld hat.
 *  - KEIN Gutschein-Code (fremdes Produkt), KEINE Platzbegrenzung
 *    (kein course_enrollments-Zaehler), kein Entwurfs-Publish.
 *  - Countdown wird zusaetzlich durch product_catalog.valid_until gedeckelt.
 *  - linked_type bleibt NULL (ENUM kennt kein 'product' — keine Migration).
 *
 * Endpoints:
 *   GET  /admin/community-autopost/campaign/products
 *   POST /admin/community-autopost/campaign-product
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\AdvertLabelEnforcer;

class CommunityCampaignProductController
{
    private Database $db;

    private const ARCS = [
        'launch' => ['hook','value','story','objection','proof','offer','lastcall'],
        'value'  => ['hook','value','story','value','proof','offer'],
        'fast'   => ['hook','value','proof','offer','lastcall'],
    ];

    /** Pflicht-Offenlegung unter jedem Verkaufs-Post. */
    private const DISCLOSURE = "\u{2139}\u{FE0F} Anzeige \u{00B7} Provisionslink \u{2014} bei einem Kauf erhalte ich eine Verguetung. Fuer dich aendert sich am Preis nichts.";

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /admin/community-autopost/campaign/products */
    public function products(array $params = []): void
    {
        $wid  = $this->webappId();
        $rows = $this->db->query(
            "SELECT id, name, price_eur, image_url, source, valid_until
             FROM product_catalog
             WHERE webapp_id = ? AND category = 'affiliate' AND active = 1
               AND affiliate_promo_url IS NOT NULL AND affiliate_promo_url <> ''
             ORDER BY priority DESC, id DESC LIMIT 100",
            [$wid]
        );
        $out = [];
        foreach (($rows ?: []) as $r) {
            $out[] = [
                'id'        => (int)$r->id,
                'name'      => $r->name,
                'price_eur' => (float)$r->price_eur,
                'has_price' => ((float)$r->price_eur) > 0,
                'has_thumb' => !empty($r->image_url),
                'source'    => $r->source,
                'expired'   => !empty($r->valid_until) && strtotime($r->valid_until) < time(),
            ];
        }
        Response::success(['products' => $out]);
    }

    /**
     * POST /admin/community-autopost/campaign-product
     * Body: product_id, arc, start_date, daily_time, interval_days,
     *       countdown_hours, final_hours, tone, dry_run
     */
    public function generate(array $params = []): void
    {
        $wid = $this->webappId();
        $in  = json_decode(file_get_contents('php://input'), true) ?: [];

        $pid = (int)($in['product_id'] ?? 0);
        if (!$pid) { Response::error('Bitte ein Affiliate-Produkt waehlen.', 422); return; }

        $p = $this->db->queryOne(
            "SELECT id, name, description, benefits, pain_points, target_audience,
                    ai_pitch_hint, price_eur, image_url, affiliate_promo_url,
                    source, active, valid_until
             FROM product_catalog
             WHERE id = ? AND webapp_id = ? AND category = 'affiliate' LIMIT 1",
            [$pid, $wid]
        );
        if (!$p || empty($p->affiliate_promo_url)) { Response::error('Produkt nicht gefunden.', 404); return; }
        if (!(int)$p->active) { Response::error('Produkt ist inaktiv.', 409); return; }

        $arcKey   = isset(self::ARCS[$in['arc'] ?? '']) ? (string)$in['arc'] : 'launch';
        $beats    = self::ARCS[$arcKey];
        $tone     = trim((string)($in['tone'] ?? '')) ?: 'motivierend, ehrlich, verkaufsstark ohne marktschreierisch zu sein';
        $interval = min(max((int)($in['interval_days'] ?? 1), 1), 7);
        $time     = preg_match('/^\d{2}:\d{2}$/', (string)($in['daily_time'] ?? '')) ? (string)$in['daily_time'] : '09:00';
        $start    = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['start_date'] ?? '')) ? (string)$in['start_date'] : date('Y-m-d', strtotime('tomorrow'));
        $dry      = !empty($in['dry_run']);
        $cdHours  = min(max((int)($in['countdown_hours'] ?? 0), 0), 720);
        $finalH   = min(max((int)($in['final_hours'] ?? 12), 1), 72);

        $posts = $this->generateSeries($wid, $p, $beats, $tone);
        if (!$posts) { Response::error('KI konnte die Kampagne nicht erstellen. AI-Key pruefen.', 500); return; }

        $link  = $this->ctaLink($wid, (int)$p->id);
        $thumb = trim((string)($p->image_url ?? '')) ?: null;
        $ts    = strtotime("$start $time");

        $offerIdx  = array_search('offer', $beats, true);
        $lastIdx   = array_search('lastcall', $beats, true);
        $anchorIdx = $offerIdx !== false ? (int)$offerIdx : ($lastIdx !== false ? (int)$lastIdx : -1);
        $anchorTs  = $anchorIdx >= 0 ? $ts + ($anchorIdx * $interval * 86400) : $ts;

        $cdEndTs = $cdHours > 0 ? $anchorTs + $cdHours * 3600 : 0;
        // Nie laenger werben als das Produkt gueltig ist.
        if (!empty($p->valid_until)) {
            $vu = strtotime($p->valid_until . ' UTC');
            if ($vu && $vu > time() && ($cdEndTs === 0 || $vu < $cdEndTs)) $cdEndTs = $vu;
        }

        $lastCallTs = 0;
        if ($lastIdx !== false && $cdEndTs > 0) {
            $lastCallTs = $cdEndTs - $finalH * 3600;
            $minTs = $anchorTs + 3600;
            if ($lastCallTs < $minTs)     $lastCallTs = $minTs;
            if ($lastCallTs >= $cdEndTs)  $lastCallTs = 0;
        }

        $cdUtc   = $cdEndTs > 0 ? gmdate('Y-m-d H:i:s', $cdEndTs) : null;
        $cdLocal = $cdEndTs > 0 ? date('Y-m-d H:i:s', $cdEndTs) : null;

        $planned = [];
        foreach ($posts as $i => $post) {
            $beat   = $beats[$i] ?? 'value';
            $isSell = in_array($beat, ['offer','lastcall'], true);
            $postTs = $ts + ($i * $interval * 86400);
            if ($beat === 'lastcall' && $lastCallTs > 0) $postTs = $lastCallTs;

            $content = $post['content'];
            if ($isSell) $content = rtrim($content) . "\n\n" . self::DISCLOSURE;

            $scText = ''; $scHours = 0;
            if ($isSell && !empty($post['scarcity'])) {
                $scText  = mb_substr(trim((string)$post['scarcity']), 0, 120);
                $scHours = $cdEndTs > $postTs ? (int)ceil(($cdEndTs - $postTs) / 3600) : 72;
                $scHours = min(max($scHours, 1), 720);
            }

            $ctaText = $beat === 'lastcall' ? 'Jetzt ansehen' : 'Zum Angebot';

            $row = [
                'content'      => $content,
                'scheduled_at' => date('Y-m-d H:i:s', $postTs),
                'beat'         => $beat,
                'is_sell'      => $isSell,
            ];
            if ($isSell) {
                $row['cta_url']      = $link;
                $row['cta_text']     = $ctaText;
                $row['cta_checkout'] = false;
                if ($thumb)   $row['image_url']      = $thumb;
                if ($cdLocal) $row['countdown_until'] = $cdLocal;
                if ($scText !== '') $row['scarcity_text'] = $scText;
                if ($beat === 'lastcall' && $lastCallTs > 0) {
                    $row['pinned_until'] = $cdLocal;
                    $row['note'] = "Laeuft {$finalH}h vor Ende und bleibt bis zum Ablauf oben im Feed.";
                }
            }

            if (!$dry) {
                $row['id'] = $this->insertScheduled(
                    $wid, $content, gmdate('Y-m-d H:i:s', $postTs), $beat, $isSell,
                    $link, $ctaText, $cdUtc, $scText, $scHours, ($isSell ? $thumb : null)
                );
            }
            $planned[] = $row;
        }

        Response::success([
            'posts'         => $planned,
            'count'         => count($planned),
            'arc'           => $arcKey,
            'dry_run'       => $dry,
            'countdown_end' => $cdLocal,
            'final_hours'   => $finalH,
            'is_product'    => true,
            'product'       => ['id' => (int)$p->id, 'name' => $p->name],
        ], $dry ? 'Vorschau erstellt.' : count($planned) . ' Posts als Kampagne geplant.');
    }

    /** Ein AI-Call -> komplette Serie als JSON. */
    private function generateSeries(int $wid, object $p, array $beats, string $tone): ?array
    {
        $price = (float)$p->price_eur;

        $beatDesc = [
            'hook'      => 'HOOK/PAIN: Reisse das groesste Problem der Zielgruppe auf. Scrollstopp in Zeile 1. KEINE Produkt-Erwaehnung, KEIN Link.',
            'value'     => 'MEHRWERT: Liefere EINEN konkreten, sofort umsetzbaren Gratis-Tipp zum Thema. Beweise Kompetenz. KEIN Verkauf.',
            'story'     => 'STORY: Kurze Transformations-Geschichte (darf beispielhaft/anonym sein). Emotion + Hoffnung. Kein harter Verkauf.',
            'objection' => 'EINWAND-KILLER: Nimm die haeufigste Ausrede (keine Zeit/kein Geld/zu spaet) und entkraefte sie ehrlich.',
            'proof'     => 'SOCIAL PROOF: Zeige, dass der Weg funktioniert (Ergebnisse, Zahlen, Erfahrungen). Vertrauen aufbauen.',
            'offer'     => 'EMPFEHLUNG: Stelle das Produkt klar vor — was es ist, fuer wen, welches Ergebnis. Klarer Call-to-Action.',
            'lastcall'  => 'LAST CALL: Letzter Aufruf. Dringlichkeit + Nutzen zusammenfassen. Starker CTA.',
        ];
        $order = [];
        foreach ($beats as $i => $b) { $order[] = ($i + 1) . '. ' . ($beatDesc[$b] ?? $beatDesc['value']); }

        $sys  = "Du bist ein erfahrener Copywriter fuer verkaufsstarke Community-Posts auf Deutsch.\n";
        $sys .= "Erstelle eine zusammenhaengende KAMPAGNEN-SERIE aus " . count($beats) . " Posts, die auf eine PRODUKT-EMPFEHLUNG hinfuehrt.\n\n";
        $sys .= "PRODUKT-FAKTEN:\n- Name: \"{$p->name}\"\n";
        if (!empty($p->description))     $sys .= "- Beschreibung: " . mb_substr((string)$p->description, 0, 300) . "\n";
        if (!empty($p->benefits))        $sys .= "- Nutzen: " . mb_substr((string)$p->benefits, 0, 300) . "\n";
        if (!empty($p->pain_points))     $sys .= "- Problem, das es loest: " . mb_substr((string)$p->pain_points, 0, 300) . "\n";
        if (!empty($p->target_audience)) $sys .= "- Zielgruppe: " . mb_substr((string)$p->target_audience, 0, 200) . "\n";
        if (!empty($p->ai_pitch_hint))   $sys .= "- Pitch-Hinweis: " . mb_substr((string)$p->ai_pitch_hint, 0, 300) . "\n";

        $sys .= "\nAFFILIATE-REGELN (NICHT VERLETZEN):\n";
        $sys .= "- Das ist ein FREMDES Produkt, das du empfiehlst. Behaupte NIEMALS, du haettest es selbst erstellt.\n";
        $sys .= "- Erfinde KEINE Funktionen, Zahlen, Garantien oder Testimonials, die oben nicht stehen.\n";
        $sys .= "- Keine Heils- oder Einkommensversprechen. Keine Erfolgsgarantie.\n";
        if ($price > 0) {
            $sys .= "- Das Produkt ist KOSTENPFLICHTIG (" . number_format($price, 0, ',', '.') . " EUR). Behaupte NIEMALS, es sei kostenlos oder gratis.\n";
        } else {
            $sys .= "- Der Preis ist NICHT hinterlegt. Nenne KEINEN Preis und behaupte NICHT, es sei kostenlos/gratis. Formuliere bei Bedarf: Preis auf der Anbieterseite.\n";
        }

        $sys .= "\nTONALITAET: {$tone}\n";
        $sys .= "\nABLAUF DER SERIE (genau diese Reihenfolge, ein Post je Punkt):\n" . implode("\n", $order);
        $sys .= "\n\nFORMATIERUNG (SEHR WICHTIG fuer Lesbarkeit auf dem Handy):\n";
        $sys .= "- Kurze Absaetze mit je 1-2 Saetzen, getrennt durch eine LEERZEILE.\n";
        $sys .= "- Zeile 1 = Hook (max 1 Satz), danach Leerzeile.\n";
        $sys .= "- Letzte Zeile = Frage an die Community ODER klarer Handlungsaufruf, auf EIGENER Zeile.\n";
        $sys .= "\nWEITERE REGELN PRO POST:\n";
        $sys .= "- 700-1100 Zeichen, max 2 Emojis gesamt, Duzen.\n";
        $sys .= "- KEINE Links/URLs im Text (Button kommt automatisch).\n";
        $sys .= "\nANTWORTFORMAT: NUR valides JSON, kein Markdown, keine Backticks. Struktur:\n";
        $sys .= '{"posts":[{"content":"...","scarcity":""}, ...]}';
        $sys .= "\nBei Verkaufs-Posts darfst du \"scarcity\" mit einem kurzen Verknappungs-Text fuellen, sonst leer lassen.";
        $sys .= "\nDer scarcity-Text darf NIEMALS behaupten, das Produkt sei kostenlos.";
        $sys .= "\nGenau " . count($beats) . " Objekte im Array, in der vorgegebenen Reihenfolge.";

        try {
            $ai    = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $res   = $ai->chat($sys, [['role' => 'user', 'content' => 'Erstelle die komplette Serie als JSON.']], $model, $wid, 0.8, 2800);
            $text  = trim($res['content'] ?? '');
            if ($text === '') return null;

            $text = preg_replace('/^```(?:json)?|```$/m', '', $text);
            $s = strpos($text, '{'); $e = strrpos($text, '}');
            if ($s === false || $e === false) return null;
            $data = json_decode(substr($text, $s, $e - $s + 1), true);
            if (!is_array($data) || empty($data['posts']) || !is_array($data['posts'])) return null;

            $out = [];
            foreach ($data['posts'] as $row) {
                $c = trim((string)($row['content'] ?? ''));
                if ($c === '') continue;
                $c = str_replace(["\r\n", "\r"], "\n", $c);
                $c = preg_replace("/\n{3,}/", "\n\n", $c);
                $c = AdvertLabelEnforcer::enforce(trim($c), 'de', $wid);
                $out[] = ['content' => $c, 'scarcity' => trim((string)($row['scarcity'] ?? ''))];
            }
            return count($out) >= 2 ? array_slice($out, 0, count($beats)) : null;
        } catch (\Throwable $ex) {
            error_log("[CampaignProduct] AI err wid={$wid}: " . $ex->getMessage());
            return null;
        }
    }

    /** Getrackter Affiliate-Redirect (Klick-Log + DS24-Tagging). */
    private function ctaLink(int $wid, int $productId): string
    {
        $tn = $this->db->queryOne(
            "SELECT subdomain FROM tenants WHERE id = (SELECT tenant_id FROM webapps WHERE id = ?)",
            [$wid]
        );
        $sub = $tn->subdomain ?? 'community';
        return "https://{$sub}.glulando.de/api/v1/affiliate/click/{$productId}?source=autopost";
    }

    private function insertScheduled(int $wid, string $content, string $schedAt, string $beat, bool $isSell, string $link, string $ctaText, ?string $countdown, string $scarcity, int $scHours, ?string $imageUrl): int
    {
        $loggedIn = (int)($GLOBALS['auth_user']->sub ?? 0);
        $userId   = $loggedIn > 0 ? $loggedIn : $this->adminUserId($wid);

        $ctaUrl = $ctaTextOut = $ctaStyle = null;
        $cdTarget = $cdLabel = $cdEmoji = $cdCtaExpires = null;
        $scText = null; $scHoursOut = null; $imgOut = null;

        if ($isSell) {
            $ctaUrl     = $link;
            $ctaTextOut = $ctaText;
            // 'fire' markiert den Last Call — campaign-pin-runner.php pinnt ihn.
            $ctaStyle   = $beat === 'lastcall' ? 'fire' : 'sunset';
            if ($countdown) {
                $cdTarget     = $countdown;
                $cdLabel      = 'Aktion endet';
                $cdEmoji      = "\u{1F525}";
                $cdCtaExpires = $countdown;
            }
            if ($scarcity !== '' && $scHours > 0) {
                $scText     = mb_substr($scarcity, 0, 120);
                $scHoursOut = $scHours;
            }
            if ($imageUrl) $imgOut = $imageUrl;
        }

        // linked_type/linked_id bleiben NULL — das ENUM kennt kein 'product'.
        return (int)$this->db->insert(
            "INSERT INTO scheduled_posts
                (webapp_id, user_id, content, media_type, image_url, status, is_ai_generated,
                 seeding_source, recurrence, scarcity_text, scarcity_hours,
                 cta_url, cta_text, cta_style,
                 countdown_target, countdown_label, countdown_emoji, countdown_cta_expires, scheduled_at)
             VALUES (?,?,?, 'none',?, 'scheduled',1, 'campaign','none', ?,?, ?,?,?, ?,?,?,?, ?)",
            [$wid, $userId, $content, $imgOut, $scText, $scHoursOut,
             $ctaUrl, $ctaTextOut, $ctaStyle,
             $cdTarget, $cdLabel, $cdEmoji, $cdCtaExpires, $schedAt]
        );
    }

    private function adminUserId(int $wid): int
    {
        $row = $this->db->queryOne(
            "SELECT t.owner_user_id AS id FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? AND t.owner_user_id IS NOT NULL LIMIT 1", [$wid]
        );
        return $row && (int)$row->id ? (int)$row->id : (int)($GLOBALS['auth_user']->sub ?? 0);
    }

    private function webappId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $uid = (int)$u->sub;
        $sa  = ($u->role ?? '') === 'superadmin';
        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override && !empty($GLOBALS['webapp_id'])) $override = (int)$GLOBALS['webapp_id'];
        if (!$override) {
            $row = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($row && $row->active_webapp_id) $override = (int)$row->active_webapp_id;
        }
        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id = ? AND w.status = 'active'", [$override, $uid]);
            if ($w) return (int)$w->id;
        }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
