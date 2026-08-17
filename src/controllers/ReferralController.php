<?php
/**
 * glulando — ReferralController v2.5
 * v2.5 17.08.2026: AUSFUEHRLICHE, FORMATIERTE TEXTE. Die AIDA-Texte aus v2.4
 *      waren 3-4 Saetze am Stueck — auf dem Handy eine graue Wand, die
 *      niemand liest. Jetzt: Zeilenumbrueche, 3 Bullet-Punkte mit Emojis,
 *      Geschenk-Block und CTA-Zeile mit Link. Token-Limit 1400, sonst
 *      brechen die laengeren Texte mittendrin ab.
 * v2.4 17.08.2026: AIDA-Struktur. Die Texte bestehen jetzt aus zwei Teilen:
 *      WERBEBOTSCHAFT (eine Zeile, der Aufhaenger) + WERBETEXT (ausformuliert
 *      nach AIDA: Attention, Interest, Desire, Action). Vorher war es EIN
 *      formloser Satz — ohne erkennbaren Aufbau und ohne klaren Abschluss.
 *      Ausgeliefert wird beides zusammen im Feld "text" (Botschaft, Leerzeile,
 *      Text), damit die bestehende Ausgabe in member-referral.js unveraendert
 *      funktioniert; "botschaft" steht zusaetzlich einzeln im Response.
 * v2.3 17.08.2026: Link-Pflicht. Die KI liess den Einladungslink in
 *      Instagram- und Allgemein-Text teilweise weg — ein Werbetext ohne Link
 *      ist wertlos. Jetzt fordert der Prompt ihn in JEDEM Text, und
 *      ensureLink() haengt ihn serverseitig an, falls er trotzdem fehlt.
 * v2.2 17.08.2026: aiText() kennt jetzt das gewaehlte Willkommensgeschenk.
 *      Ein Einladungstext ohne konkretes Angebot ("Werde Teil unserer
 *      Community") ist beliebig — der Grund beizutreten fehlt. Jetzt wird
 *      das Geschenk aus ReferralGiftService in Prompt UND Fallback-Texte
 *      eingebaut, und der Link traegt das ?g=. Beim Typ "preview" wird die
 *      KI ausdruecklich angewiesen, NICHT den Vollzugang zu versprechen.
 * v2.1: + ds24Status()/ds24Link() — Member hinterlegt optional seine DS24-
 *        Affiliate-ID (affiliates.digistore_vendor_id). Nur dann erhaelt er
 *        10% DS24-Provision auf Kaeufe seiner geworbenen Member (Ds24VendorLinkTagger).
 *        Ohne DS24-ID: nur Punkte. Validierung identisch zum Tagger (a-z0-9_-, 3-100).
 * v2.0: + aiText() KI-Einladungstext-Generator + adminLeaderboard() mit KI-Tipp
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ReferralGiftService;

class ReferralController
{
    private Database $db;

    /** Validierungs-Norm fuer DS24-Affiliate-IDs (identisch zu Ds24VendorLinkTagger). */
    private const DS24_ID_REGEX = '/^[a-z0-9_\-]{3,100}$/';

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN: Referral-Programm verwalten
    // ═══════════════════════════════════════════════════════════

    /** GET /admin/referral/settings */
    public function adminGetSettings(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $rs = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ?", [$webappId]);
        $settings = $rs[0] ?? null;

        $stats = $this->db->query(
            "SELECT COUNT(*) as total_affiliates,
                    SUM(CASE WHEN a.status = 'active' THEN 1 ELSE 0 END) as active,
                    SUM(a.total_clicks) as total_clicks, SUM(a.credits_earned) as total_credits
             FROM affiliates a WHERE a.webapp_id = ?", [$webappId]
        );

        $rewardStats = $this->db->query(
            "SELECT COUNT(*) as total_rewards,
                    SUM(CASE WHEN status = 'granted' THEN credits_granted ELSE 0 END) as credits_granted,
                    SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) as blocked
             FROM affiliate_rewards WHERE webapp_id = ?", [$webappId]
        );

        $pool = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);

        Response::success([
            'settings' => $settings ? [
                'enabled' => (bool) $settings->enabled,
                'reward_credits' => (int) $settings->reward_credits,
                'reward_xp' => (int) $settings->reward_xp,
                'min_purchase_amount' => (float) $settings->min_purchase_amount,
                'max_rewards_per_day' => (int) $settings->max_rewards_per_day,
                'welcome_text' => $settings->welcome_text,
            ] : ['enabled' => false, 'reward_credits' => 10, 'reward_xp' => 50, 'min_purchase_amount' => 0, 'max_rewards_per_day' => 5, 'welcome_text' => null],
            'stats' => $stats[0] ?? null,
            'reward_stats' => $rewardStats[0] ?? null,
            'admin_credit_pool' => (int) ($pool[0]->balance ?? 0),
        ]);
    }

    /** PATCH /admin/referral/settings */
    public function adminUpdateSettings(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $data = json_decode(file_get_contents('php://input'), true);
        $enabled = isset($data['enabled']) ? (int) (bool) $data['enabled'] : 0;
        $credits = max(0, min(1000, (int) ($data['reward_credits'] ?? 10)));
        $xp = max(0, min(5000, (int) ($data['reward_xp'] ?? 50)));
        $minPurchase = max(0, (float) ($data['min_purchase_amount'] ?? 0));
        $maxPerDay = max(1, min(100, (int) ($data['max_rewards_per_day'] ?? 5)));
        $text = isset($data['welcome_text']) ? substr(trim($data['welcome_text']), 0, 500) : null;

        $exists = $this->db->query("SELECT webapp_id FROM referral_settings WHERE webapp_id = ?", [$webappId]);
        if (!empty($exists)) {
            $this->db->query(
                "UPDATE referral_settings SET enabled = ?, reward_credits = ?, reward_xp = ?, min_purchase_amount = ?, max_rewards_per_day = ?, welcome_text = ? WHERE webapp_id = ?",
                [$enabled, $credits, $xp, $minPurchase, $maxPerDay, $text, $webappId]
            );
        } else {
            $this->db->query(
                "INSERT INTO referral_settings (webapp_id, enabled, reward_credits, reward_xp, min_purchase_amount, max_rewards_per_day, welcome_text) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$webappId, $enabled, $credits, $xp, $minPurchase, $maxPerDay, $text]
            );
        }
        Response::success(['message' => 'Referral-Einstellungen gespeichert.']);
    }

    /** GET /admin/referral/members */
    public function adminMembers(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $tenantId = $this->db->query("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        if (empty($tenantId)) { Response::error('Webapp nicht gefunden.', 404); return; }
        $tid = $tenantId[0]->tenant_id;

        $members = $this->db->query(
            "SELECT u.id, u.name, u.email, u.created_at, a.id as affiliate_id, a.promo_code, a.total_clicks, a.total_sales, a.credits_earned, a.status as aff_status
             FROM users u LEFT JOIN affiliates a ON a.user_id = u.id AND a.webapp_id = ?
             WHERE u.tenant_id = ? AND u.role IN ('free','member')
             ORDER BY a.credits_earned DESC, u.created_at DESC LIMIT 100",
            [$webappId, $tid]
        );
        Response::success(['members' => $members]);
    }

    /** GET /admin/referral/leaderboard — Top-Werber + KI-Tipp */
    public function adminLeaderboard(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $leaders = $this->db->query(
            "SELECT a.promo_code, a.total_clicks, a.total_sales, a.credits_earned, a.status,
                    u.name, u.email, u.id as user_id
             FROM affiliates a JOIN users u ON u.id = a.user_id
             WHERE a.webapp_id = ? AND a.status = 'active'
             ORDER BY a.total_sales DESC, a.credits_earned DESC LIMIT 10",
            [$webappId]
        );

        // Einfacher KI-Tipp basierend auf Statistiken
        $totalSales = array_sum(array_map(fn($l) => (int)$l->total_sales, $leaders));
        $totalClicks = array_sum(array_map(fn($l) => (int)$l->total_clicks, $leaders));
        $convRate = $totalClicks > 0 ? round($totalSales / $totalClicks * 100, 1) : 0;

        if (empty($leaders)) {
            $tip = 'Noch keine Werber aktiv. Informiere deine Member im Feed über das Programm.';
        } elseif ($totalSales === 0) {
            $tip = 'Klicks vorhanden, aber keine Conversions. Prüfe ob der Referral-Link korrekt zur Registrierung führt.';
        } elseif ($convRate < 5) {
            $tip = "Conversion-Rate: {$convRate}%. Tipp: Erhöhe die XP-Belohnung oder ergänze einen Bonus-Kurs als Incentive.";
        } else {
            $top = $leaders[0]->name ?? 'Dein Top-Werber';
            $tip = "Starke Performance! {$top} führt das Ranking an. Belohne Top-Werber mit einem exklusiven Badge oder Bonus-Credits.";
        }

        Response::success(['leaders' => $leaders, 'ai_tip' => $tip, 'conv_rate' => $convRate]);
    }

    // ═══════════════════════════════════════════════════════════
    // MEMBER: Eigener Referral-Link + Stats + KI-Text
    // ═══════════════════════════════════════════════════════════

    /** GET /referral/my */
    public function memberDashboard(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); return; }
        $userId = $authUser->sub;
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $rs = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]);
        if (empty($rs)) { Response::success(['enabled' => false, 'message' => 'Das Referral-Programm ist noch nicht aktiviert.']); return; }
        $settings = $rs[0];

        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);

        if (empty($affiliate)) {
            $user = $this->db->query("SELECT first_name, last_name FROM users WHERE id = ?", [$userId]);
            $baseName = strtolower(preg_replace('/[^a-z0-9]/', '', ($user[0]->first_name ?? '') . ($user[0]->last_name ?? '')));
            $promoCode = ($baseName ?: 'ref') . rand(100, 999);
            $attempts = 0;
            while ($attempts < 10) {
                $ex = $this->db->query("SELECT id FROM affiliates WHERE promo_code = ?", [$promoCode]);
                if (empty($ex)) break;
                $promoCode = $baseName . rand(1000, 9999); $attempts++;
            }
            $this->db->query(
                "INSERT INTO affiliates (user_id, webapp_id, promo_code, status) VALUES (?, ?, ?, 'active')",
                [$userId, $webappId, $promoCode]
            );
            $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
        }

        $a = $affiliate[0];
        $webapp = $this->db->query("SELECT subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        $subdomain = $webapp[0]->subdomain ?? 'glulando';
        $referralLink = "https://{$subdomain}.glulando.de/ref/{$a->promo_code}";

        $rewards = $this->db->query(
            "SELECT ar.credits_granted, ar.status, ar.created_at, u.name as referred_name
             FROM affiliate_rewards ar LEFT JOIN users u ON u.id = ar.referred_user_id
             WHERE ar.affiliate_id = ? ORDER BY ar.created_at DESC LIMIT 10", [$a->id]
        );

        Response::success([
            'enabled' => true,
            'referral_link' => $referralLink,
            'promo_code' => $a->promo_code,
            'stats' => [
                'total_clicks' => (int) $a->total_clicks,
                'total_referrals' => (int) $a->total_sales,
                'credits_earned' => (int) $a->credits_earned,
            ],
            'reward_per_referral' => (int) $settings->reward_credits,
            'xp_per_referral' => (int) $settings->reward_xp,
            'welcome_text' => $settings->welcome_text,
            'ds24_affiliate_id' => $a->digistore_vendor_id ?? null,
            'recent_rewards' => $rewards,
        ]);
    }

    /** POST /referral/ai-text — KI generiert personalisierte Einladungstexte */
    public function aiText(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); return; }
        $userId = $authUser->sub;
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $rs = $this->db->query("SELECT enabled FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]);
        if (empty($rs)) { Response::error('Referral nicht aktiv.', 403); return; }

        $aff = $this->db->query(
            "SELECT promo_code, welcome_gift_ref FROM affiliates WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        if (empty($aff)) { Response::error('Kein Referral-Link.', 404); return; }

        $webapp = $this->db->query("SELECT subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        $subdomain = $webapp[0]->subdomain ?? 'glulando';
        $communityName = $webapp[0]->name ?? 'die Community';
        $referralLink = "https://{$subdomain}.glulando.de/ref/{$aff[0]->promo_code}";

        // Geschenk-Kontext: der Einladungstext soll bewerben, was der
        // Eingeladene konkret bekommt — sonst fehlt der Grund beizutreten.
        $gift = ReferralGiftService::sanitizeChoice($webappId, $aff[0]->welcome_gift_ref ?? null);
        $giftLabel = $gift ? ReferralGiftService::label($gift) : null;
        $giftType  = $gift['type'] ?? '';
        if ($gift) {
            $referralLink .= '?g=' . rawurlencode($gift['ref']);
        }

        $u = $this->db->query("SELECT first_name, name FROM users WHERE id = ?", [$userId]);
        $memberName = $u[0]->first_name ?: explode(' ', $u[0]->name ?? 'du')[0];

        // Fallback ohne KI — nennt das Geschenk ebenfalls, sonst waere der
        // Ausfallpfad schwaecher als der Normalfall.
        $giftSentence = $giftLabel
            ? ($giftType === 'preview'
                ? " Als Willkommensgeschenk bekommst du einen kostenlosen Einblick in den Kurs \u{201E}" . ($gift['title'] ?? '') . "\u{201C}."
                : ' Als Willkommensgeschenk bekommst du ' . $giftLabel . '.')
            : '';

        $fbMsg = $giftLabel ? 'Dein Geschenk wartet: ' . mb_substr((string) ($gift['title'] ?? ''), 0, 40)
                            : 'Komm in ' . mb_substr($communityName, 0, 40);

        $fbBullets = "\u{1F4A1} Praxisnahe Inhalte statt leerer Theorie\n"
                   . "\u{1F91D} Austausch mit Menschen, die dasselbe Ziel haben\n"
                   . "\u{23F0} Du entscheidest, wann und wie viel du machst";
        $fbGift = $giftLabel ? "\u{1F381} Dein Willkommensgeschenk:" . $giftSentence . "\n\n" : '';

        $fallback = [
            ['kanal' => 'WhatsApp', 'botschaft' => $fbMsg,
             'text' => $fbMsg . "\n\n\u{1F44B} Hey! Ich bin gerade in {$communityName} und dachte sofort an dich.\n\n"
                     . "Es geht dort um konkrete Schritte, nicht um Geschwafel. Genau das, was ich lange gesucht habe.\n\n"
                     . $fbBullets . "\n\n" . $fbGift
                     . "Schau einfach mal rein:\n{$referralLink}"],
            ['kanal' => 'Instagram', 'botschaft' => $fbMsg,
             'text' => $fbMsg . "\n\n\u{1F680} Ich bin in {$communityName} \u{2014} und es lohnt sich wirklich.\n\n"
                     . $fbBullets . "\n\n" . $fbGift
                     . "\u{1F447} Hier gehts rein:\n{$referralLink}"],
            ['kanal' => 'Allgemein', 'botschaft' => $fbMsg,
             'text' => $fbMsg . "\n\n\u{2728} Ich moechte dir {$communityName} empfehlen.\n\n"
                     . "Der Fokus liegt auf umsetzbaren Schritten und echtem Austausch.\n\n"
                     . $fbBullets . "\n\n" . $fbGift
                     . "Hier kannst du beitreten:\n{$referralLink}"],
        ];

        try {
            $ai = new \Glulando\Services\AiService();
            $model = $ai->resolveModel($webappId, 'coaching');

            $sys = 'Du bist Werbetexter fuer Social Media. Erstelle 3 ausfuehrliche Einladungen '
                 . 'nach der AIDA-Formel (Attention, Interest, Desire, Action). '
                 . 'Jede Einladung hat zwei Teile: '
                 . '"botschaft" = Werbebotschaft, EINE Zeile, max 10 Woerter, mit passendem Emoji. '
                 . '"text" = ausfuehrlicher Werbetext, 120-180 Woerter, in diesem Aufbau: '
                 . '(1) Emoji-Einstieg als Aufhaenger, (2) Leerzeile, (3) 2-3 Saetze worum es geht, '
                 . '(4) Leerzeile, (5) genau 3 kurze Bullet-Punkte, jeder beginnt mit einem passenden Emoji, '
                 . '(6) Leerzeile, (7) Geschenk-Zeile mit Geschenk-Emoji, (8) Leerzeile, '
                 . '(9) Aufforderung + der Link in einer eigenen letzten Zeile. '
                 . 'Nutze echte Zeilenumbrueche (\n) im Text, KEIN Markdown, keine Sternchen, keine Ueberschriften. '
                 . 'Emojis sparsam und passend, nicht in jeder Zeile. '
                 . 'Das Willkommensgeschenk MUSS konkret vorkommen. '
                 . 'Der Einladungslink MUSS unveraendert in der letzten Zeile JEDES Textes stehen. '
                 . 'Erfinde keine Inhalte, Preise, Zahlen oder Versprechen, die nicht im Briefing stehen. '
                 . 'Antworte NUR als JSON-Array ohne Backticks: '
                 . '[{"kanal":"WhatsApp","botschaft":"...","text":"..."},'
                 . '{"kanal":"Instagram","botschaft":"...","text":"..."},'
                 . '{"kanal":"Allgemein","botschaft":"...","text":"..."}]';

            $giftBlock = '';
            if ($giftLabel) {
                $giftBlock = "Willkommensgeschenk fuer den Eingeladenen: {$giftLabel}\n";
                if ($giftType === 'preview') {
                    $giftBlock .= "WICHTIG: Das ist ein kostenloser EINBLICK in den Kurs (nur die Gratis-Lektionen), "
                                . "NICHT der komplette Kurs. Bewirb es als kostenlosen Einblick zum Reinschnuppern, "
                                . "niemals als Vollzugang.\n";
                } elseif ($giftType === 'course') {
                    $giftBlock .= "Das ist der komplette Kurs mit allen Lektionen, geschenkt.\n";
                }
            } else {
                $giftBlock = "Kein Willkommensgeschenk aktiv — wirb mit der Community selbst.\n";
            }

            $prompt = "Name: {$memberName}\nCommunity: {$communityName}\n{$giftBlock}Link: {$referralLink}\n\n"
                    . "WhatsApp: persoenlich, Du-Form, wie an einen Bekannten geschrieben. "
                    . "Instagram: energiegeladen, kurze Zeilen, am Ende 3-5 passende Hashtags. "
                    . "Allgemein (Facebook/Forum/E-Mail): sachlicher Ton, trotzdem mit Struktur und Emojis.";

            $result = $ai->chat($sys, [['role' => 'user', 'content' => $prompt]], $model, $webappId, 0.9, 1400);
            $raw = preg_replace('/```json\s*|```\s*/i', '', trim($result['content'] ?? ''));
            $texts = json_decode($raw, true);
            if (empty($texts) || !is_array($texts)) throw new \Exception('JSON leer');
            $texts = $this->ensureLink($texts, $referralLink);
            if (empty($texts)) throw new \Exception('Texte unbrauchbar');
            Response::success(['texts' => $texts, 'link' => $referralLink, 'gift' => $giftLabel]);
        } catch (\Throwable $e) {
            Response::success(['texts' => $fallback, 'link' => $referralLink, 'gift' => $giftLabel]);
        }
    }

    /**
     * Botschaft + Text zusammenfuehren und den Link erzwingen.
     * Ohne Link ist ein Einladungstext wertlos — die KI laesst ihn
     * gelegentlich weg, dann wird er hier angehaengt.
     */
    private function ensureLink(array $texts, string $link): array
    {
        $out = [];
        foreach ($texts as $t) {
            if (!is_array($t)) continue;
            $body = trim((string) ($t['text'] ?? ''));
            if ($body === '') continue;
            if (strpos($body, $link) === false) {
                $body = rtrim($body) . "\n" . $link;
            }
            $msg = trim((string) ($t['botschaft'] ?? ''));
            $out[] = [
                'kanal'     => (string) ($t['kanal'] ?? 'Allgemein'),
                'botschaft' => $msg,
                'text'      => $msg !== '' ? $msg . "\n\n" . $body : $body,
            ];
        }
        return $out;
    }

    // ═══════════════════════════════════════════════════════════
    // MEMBER: DS24-Affiliate-ID (optional, fuer echte Provision)
    // ═══════════════════════════════════════════════════════════

    /** GET /referral/ds24-status — aktuelle DS24-ID + Erklaertext */
    public function ds24Status(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); return; }
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $aff = $this->db->query(
            "SELECT digistore_vendor_id FROM affiliates WHERE user_id = ? AND webapp_id = ?",
            [$authUser->sub, $webappId]
        );
        $current = $aff[0]->digistore_vendor_id ?? null;

        Response::success([
            'ds24_affiliate_id' => $current,
            'is_linked'         => !empty($current),
            'info'              => 'Hinterlege deinen Digistore24-Affiliate-Namen, um zusaetzlich '
                                 . '10% Provision auf Kaeufe deiner geworbenen Mitglieder zu erhalten. '
                                 . 'Ohne Verknuepfung sammelst du weiterhin Punkte.',
        ]);
    }

    /** POST /referral/ds24-link — DS24-Affiliate-ID setzen/aktualisieren/loeschen */
    public function ds24Link(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); return; }
        $userId = (int)$authUser->sub;
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $raw = trim((string)($data['ds24_affiliate_id'] ?? ''));

        // Leer = Verknuepfung entfernen (zurueck zu "nur Punkte").
        if ($raw === '') {
            $this->ensureAffiliate($userId, $webappId);
            $this->db->query(
                "UPDATE affiliates SET digistore_vendor_id = NULL WHERE user_id = ? AND webapp_id = ?",
                [$userId, $webappId]
            );
            Response::success(['ds24_affiliate_id' => null, 'is_linked' => false, 'message' => 'Verknuepfung entfernt.']);
            return;
        }

        // Normalisieren + validieren (identisch zu Ds24VendorLinkTagger).
        $dsid = strtolower(preg_replace('/\s+/', '', $raw));
        if (!preg_match(self::DS24_ID_REGEX, $dsid)) {
            Response::error('Ungueltiger DS24-Affiliate-Name. Erlaubt: 3-100 Zeichen, nur Buchstaben, Zahlen, _ und -.', 422);
            return;
        }

        $this->ensureAffiliate($userId, $webappId);
        $this->db->query(
            "UPDATE affiliates SET digistore_vendor_id = ? WHERE user_id = ? AND webapp_id = ?",
            [$dsid, $userId, $webappId]
        );

        Response::success(['ds24_affiliate_id' => $dsid, 'is_linked' => true, 'message' => 'DS24-Affiliate-Name gespeichert.']);
    }

    /** Stellt sicher, dass ein affiliates-Eintrag existiert (legt sonst einen an). */
    private function ensureAffiliate(int $userId, int $webappId): void
    {
        $ex = $this->db->query(
            "SELECT id FROM affiliates WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        if (!empty($ex)) return;

        $user = $this->db->query("SELECT first_name, last_name FROM users WHERE id = ?", [$userId]);
        $baseName = strtolower(preg_replace('/[^a-z0-9]/', '', ($user[0]->first_name ?? '') . ($user[0]->last_name ?? '')));
        $promoCode = ($baseName ?: 'ref') . rand(100, 999);
        for ($i = 0; $i < 10; $i++) {
            $dup = $this->db->query("SELECT id FROM affiliates WHERE promo_code = ?", [$promoCode]);
            if (empty($dup)) break;
            $promoCode = ($baseName ?: 'ref') . rand(1000, 9999);
        }
        $this->db->query(
            "INSERT INTO affiliates (user_id, webapp_id, promo_code, status) VALUES (?, ?, ?, 'active')",
            [$userId, $webappId, $promoCode]
        );
    }
}
