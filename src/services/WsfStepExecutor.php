<?php
/**
 * glulando.de — WsfStepExecutor v1.8 (02.09.2026)
 *
 * v1.8: FIX signupUrl() + neuer Platzhalter {{signup_url}}.
 *       signupUrl() nahm die JUENGSTE Kampagne des Webinars. An einem Webinar
 *       haengen aber auch Promo-Kampagnen (Affiliate-Aktionen), deren
 *       landing_url auf einen Digistore24-Checkout zeigt. Ab dem Anlegen der
 *       ersten solchen Kampagne gewann deren Link — und der Fallback von
 *       {{room_url}} (Lauf ohne Registrierung) fuehrte den Teilnehmer damit
 *       auf ein fremdes Verkaufsangebot statt in den Workshop-Raum.
 *       Jetzt: Checkout-Ziele werden ausgeschlossen, die AELTESTE passende
 *       Kampagne gewinnt. Die Anmeldeseite eines Workshops wird einmal
 *       festgelegt; spaeter angelegte Kampagnen sind Aktionen, keine neuen
 *       Anmeldeseiten. Identische Regel in WsfTestMailController::signupUrl()
 *       — laufen die beiden auseinander, testet man etwas anderes als man
 *       versendet, und genau das soll ein Test ausschliessen.
 *       Zusaetzlich ersetzt personalize() jetzt {{signup_url}}, damit Mails
 *       zur Terminwahl (mail_noshow, mail_noshow_24h) die Adresse nicht mehr
 *       fest im HTML tragen muessen.
 * v1.7: + custom-Kennung an DS24-Checkout-Links (withDs24Custom /
 *       tagCheckoutLinks). Jeder Kauf-Link traegt jetzt
 *       ?custom=wsf{run_id}; Digistore24 spiegelt diesen Wert unveraendert
 *       im IPN zurueck.
 *       WARUM: Der Kauf-Stopp erkannte einen Kaeufer bisher nur ueber
 *       Kurs-Einschreibung oder Produkt-ID + E-Mail-Adresse. Kauft jemand
 *       mit einer anderen Adresse als der, mit der er in der Community ist —
 *       PayPal-Adresse, Firmen-Adresse, Zweitkonto — griff keine der beiden
 *       Regeln. Folge: der Kunde bekam Einwand-Post, Last-Call und Push mit
 *       laufendem Countdown fuer ein Produkt, das er bereits bezahlt hat.
 *       Die custom-Kennung ist an den LAUF gebunden, nicht an eine Person,
 *       und damit unabhaengig von der verwendeten Adresse.
 *       Zwei Wege noetig, weil Kauf-Links an zwei Stellen entstehen:
 *       in buildMeta (Button am Post) und roh im HTML der Verkaufsmails.
 * v1.6: + reg-Token an Ressourcen-Links. Der Geschenk-Link zeigt auf
 *       /resources/{id} und war bisher anonym — es liess sich nicht sagen,
 *       WER das Freebie abgeholt hat, nur DASS die Datei ausgeliefert wurde.
 *       Jetzt haengt der Token an: in cta_url (withRegToken) und zusaetzlich
 *       in Beitrags- und Mailtexten (tagResourceLinks), weil der Link in
 *       mail_gift im HTML-Body steht und gar nicht durch buildMeta laeuft.
 *       ResourceDownloadLogger loest daraus Registrierung, Lauf und User auf.
 *       Ein bereits gesetztes reg= wird nie ueberschrieben.
 * v1.5: + Fallback fuer {{room_url}}. Laeuft ein Funnel ohne Registrierung
 *       (manuelles Enrollment, geloeschte Anmeldung), lieferte tokenUrl()
 *       einen LEEREN String — der Button in der Mail bekam href="" und fuehrte
 *       ins Nichts. Jetzt zeigt er in dem Fall auf die Anmeldeseite
 *       (wlc_campaigns.landing_url, sonst /webinarraum/{slug}), dieselbe
 *       Quelle wie WlcGoController und WsfTestMailController.
 *       {{stop_url}} bleibt bewusst leer: ohne Token laesst sich der Lauf
 *       nicht identifizieren, ein Ersatzziel waere geraten. Der von
 *       MailService angehaengte 1-Klick-Abmeldelink greift weiterhin.
 * v1.4: + reg-Token in Raum-Links. Zeigt eine CTA-URL auf /webinarraum/,
 *       wird der Registrierungs-Token automatisch angehaengt. Ohne ihn kennt
 *       der Raum die gebuchte Startzeit nicht, faellt auf den naechsten
 *       JIT-Slot zurueck und zeigt dem Teilnehmer einen Countdown statt
 *       seines laufenden Workshops. Zugleich meldet der Beacon ohne Token
 *       nichts — watch_pct bliebe 0 und jeder landete im No-Show-Zweig.
 *       Betrifft vor allem t0_post ("Workshop starten") und rewatch_post.
 * v1.3: + {{room_url}}. Erinnerungsmails brauchen einen Link, der den
 *       Teilnehmer eingeloggt in SEINEN Raum bringt — nur mit reg-Token
 *       meldet der Beacon die Sehquote zurueck. Ohne Token landet jeder
 *       im 0-4%-No-Show-Zweig, egal wie lange er zugesehen hat.
 *       stopUrl() ist zu tokenUrl($run, $to) verallgemeinert.
 * v1.2: + Platzhalter im Text. {{name}} und {{stop_url}} werden pro
 *       Teilnehmer ersetzt. {{stop_url}} ist der Ausstieg aus dem Funnel —
 *       ohne ihn haette ein Teilnehmer keinen Weg, die Beitraege loszuwerden:
 *       Push liesse sich in den Einstellungen abschalten und der Newsletter
 *       abbestellen, aber die Feed-Posts liefen weiter. Ein Automatismus ohne
 *       Ausstieg ist kein Funnel, sondern eine Zumutung.
 * v1.1: + Kurs-gesteuertes Angebot (wsf_sequences.course_id). Der
 *       Checkout-Link wird zur Laufzeit aus courses.digistore_product_id
 *       gebaut. Explizite payload.cta_url gewinnt weiterhin.
 *
 * Fuehrt EINEN faelligen Schritt eines Workshop-Funnels aus. Fuenf Kanaele:
 *   post / post_update / comment / push / email
 *
 * ZEITFELDER: Ablaufzeitpunkte als ISO-8601 MIT Offset (gmdate('c')).
 * posts.metadata wird an zwei Stellen unterschiedlich geparst —
 * resolveScarcity() ohne Zonen-Annahme (Server = Berlin), resolveCta()
 * explizit als UTC. Ein nacktes 'Y-m-d H:i:s' waere je nach Pfad versetzt.
 *
 * EU AI ACT Art. 50: KI-Posts/-Kommentare bekommen is_ai_generated bzw.
 * is_ai_reply = 1 plus fake_member_id — sonst fehlt das Pflicht-Badge.
 *
 * UWG: KI-Experten duerfen erklaeren und einordnen, aber sich NIE als
 * zufriedene Kaeufer ausgeben (Anhang Nr. 23b/23c).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WsfStepExecutor
{
    private Database $db;
    private array $offerCache = [];
    private array $signupCache = [];
    private const CTA_STYLES = ['classic','sunset','purple','gold','dark','outline','fire','neon'];
    /** v1.7: Praefix der custom-Kennung. Muss zu WsfRunnerService passen. */
    public const CUSTOM_PREFIX = 'wsf';

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return array{ok:bool, post_id:?int, error:?string} */
    public function execute(object $run, object $step, array $payload): array
    {
        try {
            return match ($step->channel) {
                'post'        => $this->doPost($run, $payload),
                'post_update' => $this->doPostUpdate($run, $step, $payload),
                'comment'     => $this->doComment($run, $step, $payload),
                'push'        => $this->doPush($run, $payload),
                'email'       => $this->doEmail($run, $step, $payload),
                default       => ['ok' => false, 'post_id' => null, 'error' => 'Unbekannter Kanal: ' . $step->channel],
            };
        } catch (\Throwable $e) {
            return ['ok' => false, 'post_id' => null, 'error' => mb_substr($e->getMessage(), 0, 240)];
        }
    }

    // ───────────────────────────────────────────────── post

    private function doPost(object $run, array $payload): array
    {
        $content = $this->personalize(trim((string)($payload['content'] ?? '')), $run);
        $mediaUrl = $payload['media_url'] ?? null;
        $mediaType = in_array($payload['media_type'] ?? 'none', ['image','video','bunny_video','none'], true)
            ? $payload['media_type'] : 'none';
        if ($mediaType !== 'none' && empty($mediaUrl)) $mediaType = 'none';
        if ($content === '' && empty($mediaUrl)) {
            return ['ok' => false, 'post_id' => null, 'error' => 'Post ohne Inhalt'];
        }

        $adminId = $this->adminUserId((int)$run->webapp_id);
        if (!$adminId) return ['ok' => false, 'post_id' => null, 'error' => 'Kein Admin-User'];

        $meta = $this->buildMeta($run, $payload);
        $meta['type'] = 'wsf';
        $meta['wsf_run'] = (int)$run->id;

        $isAi   = !empty($payload['ai']) ? 1 : 0;
        $author = $isAi ? $this->pickExpert((int)$run->webapp_id) : null;

        $postId = (int)$this->db->insert(
            "INSERT INTO posts
               (webapp_id, visible_user_id, user_id, content, media_url, media_type, image_url,
                likes_count, comments_count, is_pinned, is_ai_generated, metadata,
                fake_member_id, display_name_override, avatar_url_override, created_at, last_activity_at)
             VALUES (?,?,?,?,?,?,?,0,0,?,?,?,?,?,?,NOW(),NOW())",
            [
                (int)$run->webapp_id, (int)$run->user_id, $adminId,
                $content ?: null, $mediaUrl, $mediaType, $payload['image_url'] ?? null,
                !empty($payload['pinned']) ? 1 : 0, $isAi,
                json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $author['id'] ?? null, $author['name'] ?? null, $author['avatar'] ?? null,
            ]
        );
        return $postId
            ? ['ok' => true, 'post_id' => $postId, 'error' => null]
            : ['ok' => false, 'post_id' => null, 'error' => 'INSERT lieferte keine ID'];
    }

    // ────────────────────────────────────────── post_update

    private function doPostUpdate(object $run, object $step, array $payload): array
    {
        $anchorId = (new WsfRunService())->anchorPostId((int)$run->id, $step->anchor_key ?? null);
        if (!$anchorId) {
            return ['ok' => false, 'post_id' => null, 'error' => 'Anker-Post nicht gefunden: ' . ($step->anchor_key ?? '-')];
        }

        $row = $this->db->queryOne("SELECT metadata FROM posts WHERE id = ? AND visible_user_id = ?", [$anchorId, (int)$run->user_id]);
        if (!$row) return ['ok' => false, 'post_id' => null, 'error' => 'Anker-Post gehoert nicht zu diesem Lauf'];

        $meta = $row->metadata ? (json_decode($row->metadata, true) ?: []) : [];
        if (!is_array($meta)) $meta = [];

        if (!empty($payload['clear_offer'])) {
            unset($meta['cta'], $meta['scarcity'], $meta['countdown_target'],
                  $meta['countdown_url'], $meta['countdown_cta_expires'], $meta['countdown_label']);
            $meta['countdown_expired_text'] = (string)($payload['expired_text'] ?? 'Dieses Angebot ist abgelaufen.');
        } else {
            $meta = array_merge($meta, $this->buildMeta($run, $payload));
        }

        $sets = ['metadata = ?'];
        $vals = [json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];

        if (isset($payload['content']) && trim((string)$payload['content']) !== '') {
            $sets[] = 'content = ?';
            $vals[] = $this->personalize(trim((string)$payload['content']), $run);
        }
        if (array_key_exists('pinned', $payload)) {
            $sets[] = 'is_pinned = ?';
            $vals[] = !empty($payload['pinned']) ? 1 : 0;
        }
        // last_activity_at bewusst NICHT anfassen: der Post soll durch ein
        // stilles Update nicht im Feed nach oben springen.
        $vals[] = $anchorId;
        $this->db->execute("UPDATE posts SET " . implode(', ', $sets) . " WHERE id = ?", $vals);

        return ['ok' => true, 'post_id' => $anchorId, 'error' => null];
    }

    // ─────────────────────────────────────────────── comment

    private function doComment(object $run, object $step, array $payload): array
    {
        $content = $this->personalize(trim((string)($payload['content'] ?? '')), $run);
        if ($content === '') return ['ok' => false, 'post_id' => null, 'error' => 'Kommentar ohne Inhalt'];

        $anchorId = (new WsfRunService())->anchorPostId((int)$run->id, $step->anchor_key ?? null);
        if (!$anchorId) return ['ok' => false, 'post_id' => null, 'error' => 'Anker-Post nicht gefunden'];

        $adminId = $this->adminUserId((int)$run->webapp_id);
        if (!$adminId) return ['ok' => false, 'post_id' => null, 'error' => 'Kein Admin-User'];

        $expert = $this->pickExpert((int)$run->webapp_id, true);

        $this->db->insert(
            "INSERT INTO comments
               (post_id, user_id, parent_id, content, media_url, media_type, is_ai_reply,
                fake_member_id, display_name_override, avatar_url_override, created_at)
             VALUES (?,?,NULL,?,NULL,'none',1,?,?,?,NOW())",
            [$anchorId, $adminId, $content, $expert['id'] ?? null, $expert['name'] ?? null, $expert['avatar'] ?? null]
        );
        $this->db->execute(
            "UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?",
            [$anchorId]
        );
        return ['ok' => true, 'post_id' => $anchorId, 'error' => null];
    }

    // ────────────────────────────────────────────────── push

    private function doPush(object $run, array $payload): array
    {
        $title = trim((string)($payload['title'] ?? ''));
        $body  = trim((string)($payload['body'] ?? ''));
        if ($title === '') return ['ok' => false, 'post_id' => null, 'error' => 'Push ohne Titel'];

        (new PushService())->sendToUser((int)$run->user_id, (int)$run->webapp_id, [
            'title' => $this->personalize($title, $run),
            'body'  => $this->personalize($body, $run),
            'icon'  => $this->pushIcon((int)$run->webapp_id),
            'tag'   => 'wsf-' . (int)$run->id,
            'data'  => ['url' => (string)($payload['url'] ?? '/dashboard')],
        ], 'auto_posts');

        // 0 Empfaenger ist kein Fehler (Push nicht erlaubt / kein Endgeraet).
        return ['ok' => true, 'post_id' => null, 'error' => null];
    }

    // ───────────────────────────────────────────────── email

    /**
     * marketing-Flag: Erinnerungen VOR dem Termin (offset <= 0) sind
     * transaktional — der Teilnehmer hat den Termin gebucht und muss ihn auch
     * dann erhalten, wenn er den Newsletter abbestellt hat. Alles NACH dem
     * Workshop ist Werbung und respektiert die Abmeldung (UWG).
     */
    private function doEmail(object $run, object $step, array $payload): array
    {
        $subject = trim((string)($payload['subject'] ?? ''));
        $html    = trim((string)($payload['html'] ?? ''));
        if ($subject === '' || $html === '') return ['ok' => false, 'post_id' => null, 'error' => 'Mail ohne Betreff/Body'];

        $u = $this->db->queryOne("SELECT email FROM users WHERE id = ?", [(int)$run->user_id]);
        if (!$u || empty($u->email)) return ['ok' => false, 'post_id' => null, 'error' => 'Keine E-Mail-Adresse'];

        $marketing = array_key_exists('marketing', $payload)
            ? (bool)$payload['marketing']
            : ((int)$step->offset_minutes > 0);

        $ok = (new MailService())->send(
            (string)$u->email, $this->firstName($run),
            $this->personalize($subject, $run),
            $this->personalize($html, $run),
            '', $marketing
        );
        return ['ok' => $ok, 'post_id' => null, 'error' => $ok ? null : 'Mailversand fehlgeschlagen'];
    }

    // ────────────────────────────────────── Personalisierung

    /**
     * Ersetzt {{name}}, {{stop_url}}, {{room_url}}, {{signup_url}} und
     * markiert Geschenk- und Kauf-Links.
     */
    private function personalize(string $text, object $run): string
    {
        if ($text === '') return '';
        if (str_contains($text, '{{name}}')) {
            $text = str_replace('{{name}}', $this->firstName($run), $text);
        }
        if (str_contains($text, '{{stop_url}}')) {
            $text = str_replace('{{stop_url}}', $this->tokenUrl($run, 'stop'), $text);
        }
        if (str_contains($text, '{{room_url}}')) {
            $text = str_replace('{{room_url}}', $this->tokenUrl($run, 'room'), $text);
        }
        // v1.8: Anmeldeseite als eigener Platzhalter. Mails, die zur
        // Terminwahl fuehren (mail_noshow, mail_noshow_24h), trugen die
        // Adresse bisher fest im HTML — nach jeder Umstellung der
        // Anmeldeseite zeigten sie ins Leere, ohne dass es jemand merkt.
        if (str_contains($text, '{{signup_url}}')) {
            $text = str_replace('{{signup_url}}', $this->signupUrl($run), $text);
        }
        return $this->tagCheckoutLinks($this->tagResourceLinks($text, $run), $run);
    }

    /**
     * v1.6: Haengt den reg-Token an jeden /resources/{id}-Link im Text.
     * Betrifft vor allem den Geschenk-Button in der mail_gift-HTML — der steht
     * im Body und laeuft nie durch buildMeta(). Ohne Token waere die Abholung
     * anonym und die Abhol-Quote nicht berechenbar. Ein vorhandenes reg=
     * bleibt unangetastet.
     */
    private function tagResourceLinks(string $text, object $run): string
    {
        if ($text === '' || !str_contains($text, '/resources/')) return $text;
        $tok = $this->regToken($run);
        if ($tok === '') return $text;
        $enc = urlencode($tok);

        $out = preg_replace_callback(
            '#(https?://[A-Za-z0-9.\-]+/resources/\d+)((?:\?|&)[^"\'\s<>]*)?#',
            static function (array $m) use ($enc): string {
                $q = $m[2] ?? '';
                if ($q !== '' && preg_match('/[?&]reg=/', $q)) return $m[0];
                return $m[1] . $q . ($q === '' ? '?' : '&') . 'reg=' . $enc;
            },
            $text
        );
        return is_string($out) ? $out : $text;
    }

    /**
     * v1.7: Haengt die custom-Kennung an DS24-Kauf-Links im FLIESSTEXT an.
     * Notwendig, weil die Verkaufsmails (mail_gift, mail_lastcall,
     * mail_objection, mail_final) den Checkout-Link roh im HTML tragen — der
     * laeuft nie durch buildMeta(). Ohne diese Stelle waere der Kauf-Stopp
     * genau bei den Mails blind, ueber die die meisten Kaeufe laufen.
     */
    private function tagCheckoutLinks(string $text, object $run): string
    {
        if ($text === '' || !str_contains($text, 'digistore24.com') && !str_contains($text, 'checkout-ds24.com')) {
            return $text;
        }
        $tag = $this->ds24Custom($run);
        if ($tag === '') return $text;

        $out = preg_replace_callback(
            '#https?://(?:www\.)?(?:digistore24\.com|checkout-ds24\.com)/[^\s"\'<>]*#i',
            static function (array $m) use ($tag): string {
                $u = $m[0];
                if (preg_match('/[?&]custom=/i', $u)) return $u;
                return $u . (str_contains($u, '?') ? '&' : '?') . 'custom=' . $tag;
            },
            $text
        );
        return is_string($out) ? $out : $text;
    }

    /**
     * Kennung, die Digistore24 unveraendert im IPN zurueckliefert.
     * An den LAUF gebunden, nicht an eine Person — deshalb greift der
     * Kauf-Stopp auch, wenn mit einer fremden Adresse bezahlt wird.
     */
    private function ds24Custom(object $run): string
    {
        $id = (int)($run->id ?? 0);
        return $id > 0 ? self::CUSTOM_PREFIX . $id : '';
    }

    /** v1.7: custom-Kennung fuer eine einzelne (Button-)URL. */
    private function withDs24Custom(string $url, object $run): string
    {
        if ($url === '') return $url;
        if (!preg_match('#^https?://(?:www\.)?(?:digistore24\.com|checkout-ds24\.com)/#i', $url)) return $url;
        if (preg_match('/[?&]custom=/i', $url)) return $url;
        $tag = $this->ds24Custom($run);
        if ($tag === '') return $url;
        return $url . (str_contains($url, '?') ? '&' : '?') . 'custom=' . $tag;
    }

    private function firstName(object $run): string
    {
        $u = $this->db->queryOne("SELECT COALESCE(NULLIF(first_name,''), name) AS nm FROM users WHERE id = ?", [(int)$run->user_id]);
        $nm = trim((string)($u->nm ?? ''));
        return $nm !== '' ? $nm : 'Du';
    }

    /** Registrierungs-Token des Laufs, '' wenn keiner existiert. */
    private function regToken(object $run): string
    {
        $regId = (int)($run->registration_id ?? 0);
        if ($regId <= 0) return '';
        $r = $this->db->queryOne("SELECT optin_token FROM webinar_registrations WHERE id = ?", [$regId]);
        return trim((string)($r->optin_token ?? ''));
    }

    /**
     * Magic-Link auf Basis des Registrierungs-Tokens.
     *   to=room -> eingeloggt in den Workshop-Raum (Beacon meldet Sehquote)
     *   to=stop -> Ausstieg aus dem Funnel
     *
     * v1.5: Ohne Registrierung (manuelles Enrollment) zeigt to=room auf die
     * Anmeldeseite statt auf einen leeren href — ein Button ins Nichts ist
     * schlechter als ein Umweg ueber die Terminwahl. to=stop bleibt leer:
     * ohne Token ist der Lauf nicht identifizierbar.
     */
    private function tokenUrl(object $run, string $to): string
    {
        $to  = in_array($to, ['room','stop'], true) ? $to : 'room';
        $tok = $this->regToken($run);
        if ($tok === '') return $to === 'room' ? $this->signupUrl($run) : '';
        return 'https://' . $this->host((int)$run->webapp_id) . '/zugang?t=' . urlencode($tok) . '&to=' . $to;
    }

    /**
     * Anmeldeseite des Workshops. Vorrang hat die gepflegte Ziel-Seite
     * (wlc_campaigns.landing_url) — dieselbe Quelle, die WlcGoController und
     * WsfTestMailController lesen. Sonst der Webinarraum-Link aus dem Slug.
     * Nur https, wie dort. Cache je Sequenz: der Runner arbeitet mehrere
     * Laeufe in einem Durchgang ab.
     *
     * v1.8: Kampagnen mit Checkout-Ziel (digistore24 / checkout-ds24) sind
     * Verkaufsaktionen und niemals die Anmeldeseite — sie werden
     * ausgeschlossen. Und es gewinnt die AELTESTE passende Kampagne: die
     * Anmeldeseite wird einmal festgelegt, spaeter angelegte Kampagnen
     * duerfen sie nicht stillschweigend ueberschreiben.
     */
    private function signupUrl(object $run): string
    {
        $seqId = (int)($run->sequence_id ?? 0);
        if (array_key_exists($seqId, $this->signupCache)) return $this->signupCache[$seqId];
        if ($seqId <= 0) return $this->signupCache[$seqId] = '';

        $row = $this->db->queryOne(
            "SELECT w.slug,
                    (SELECT c.landing_url FROM wlc_campaigns c
                      WHERE c.webinar_id = w.id
                        AND c.landing_url IS NOT NULL AND c.landing_url <> ''
                        AND c.landing_url NOT LIKE '%digistore24.com%'
                        AND c.landing_url NOT LIKE '%checkout-ds24.com%'
                      ORDER BY c.id ASC LIMIT 1) AS landing_url
             FROM wsf_sequences s
             JOIN webinars w ON w.id = s.webinar_id
             WHERE s.id = ? LIMIT 1",
            [$seqId]
        );
        $u = trim((string)($row->landing_url ?? ''));
        if ($u !== '' && preg_match('#^https://#i', $u)) return $this->signupCache[$seqId] = $u;

        $slug = trim((string)($row->slug ?? ''));
        return $this->signupCache[$seqId] = $slug !== ''
            ? 'https://' . $this->host((int)$run->webapp_id) . '/webinarraum/' . rawurlencode($slug)
            : '';
    }

    /**
     * v1.4: Haengt den reg-Token an Raum-Links an. Ohne ihn laedt der Raum
     * ohne Registrierung — er kennt die gebuchte Startzeit nicht, springt auf
     * den naechsten JIT-Slot (Countdown statt laufendem Workshop) und der
     * Sehquoten-Beacon bleibt stumm.
     * v1.6: gilt zusaetzlich fuer /resources/ (Geschenk-Button im Post), damit
     * die Abholung einem Teilnehmer zugeordnet werden kann. Andere Ziele
     * (Checkout) bleiben unangetastet — die bekommen in v1.7 stattdessen die
     * custom-Kennung ueber withDs24Custom().
     */
    private function withRegToken(string $url, object $run): string
    {
        if ($url === '') return $url;
        if (!str_contains($url, '/webinarraum/') && !str_contains($url, '/resources/')) return $url;
        if (preg_match('/[?&]reg=/', $url)) return $url; // schon gesetzt
        $tok = $this->regToken($run);
        if ($tok === '') return $url;
        return $url . (str_contains($url, '?') ? '&' : '?') . 'reg=' . urlencode($tok);
    }

    private function host(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $sub = strtolower(trim((string)($wa->subdomain ?? '')));
        return ($sub === '' || $sub === 'glulando' || $sub === 'www') ? 'glulando.de' : "{$sub}.glulando.de";
    }

    // ───────────────────────────────────────────────── Meta

    /**
     * Angebot der Sequenz: DS24-Checkout des am Kurs hinterlegten Produkts.
     * @return array{url:string,title:string}|null
     */
    private function sequenceOffer(int $sequenceId): ?array
    {
        if ($sequenceId <= 0) return null;
        if (array_key_exists($sequenceId, $this->offerCache)) return $this->offerCache[$sequenceId];

        $row = $this->db->queryOne(
            "SELECT c.title, c.digistore_product_id
             FROM wsf_sequences s
             JOIN courses c ON c.id = s.course_id
             WHERE s.id = ? LIMIT 1",
            [$sequenceId]
        );
        $pid = trim((string)($row->digistore_product_id ?? ''));
        if ($pid === '' || !preg_match('/^[0-9]{3,12}$/', $pid)) {
            // Kurs ohne DS24-Produkt ist nicht kaufbar -> kein Angebot bauen,
            // sonst zeigt der Post einen Button ins Leere.
            return $this->offerCache[$sequenceId] = null;
        }
        return $this->offerCache[$sequenceId] = [
            'url'   => 'https://www.digistore24.com/product/' . $pid,
            'title' => (string)($row->title ?? ''),
        ];
    }

    /** Baut cta / scarcity / countdown. Alle Zeiten ISO+Offset. */
    private function buildMeta(object $run, array $payload): array
    {
        $meta = [];
        $baseTs = strtotime(((string)$run->start_at) . ' UTC') ?: time();

        $url = trim((string)($payload['cta_url'] ?? ''));
        if ($url === '' && !empty($payload['use_offer'])) {
            $offer = $this->sequenceOffer((int)($run->sequence_id ?? 0));
            if ($offer) $url = $offer['url'];
        }
        // v1.4/v1.6: Raum- und Ressourcen-Links brauchen den reg-Token.
        // v1.7: DS24-Kauf-Links bekommen stattdessen die custom-Kennung.
        // Beides VOR der URL-Validierung, damit der Zusatz mitgeprueft wird.
        $url = $this->withRegToken($url, $run);
        $url = $this->withDs24Custom($url, $run);

        if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url)) {
            $cta = ['primary' => [
                'url'  => mb_substr($url, 0, 500),
                'text' => mb_substr(trim((string)($payload['cta_text'] ?? '')) ?: 'Jetzt sichern', 0, 80),
            ]];
            $style = trim((string)($payload['cta_style'] ?? ''));
            if (in_array($style, self::CTA_STYLES, true)) $cta['style'] = $style;
            $meta['cta'] = $cta;
        }

        // Deadline in Stunden ab T0 — pro Teilnehmer individuell.
        $hours = (float)($payload['offer_hours'] ?? 0);
        if ($hours > 0) {
            $endTs = $baseTs + (int)round($hours * 3600);
            $iso = gmdate('c', $endTs);
            $meta['countdown_target']      = $iso;
            $meta['countdown_cta_expires'] = $iso;
            $meta['countdown_label']       = (string)($payload['countdown_label'] ?? 'Bonus endet');
            $meta['countdown_emoji']       = (string)($payload['countdown_emoji'] ?? "\xF0\x9F\x94\xA5");
            if (!empty($meta['cta']['primary']['url'])) {
                $meta['countdown_url'] = $meta['cta']['primary']['url'];
            }
            $scarcityText = trim((string)($payload['scarcity_text'] ?? ''));
            if ($scarcityText !== '') {
                $meta['scarcity'] = ['text' => mb_substr($scarcityText, 0, 200), 'expires_at' => $iso];
            }
        }
        return $meta;
    }

    // ────────────────────────────────────────────── Helpers

    /** Technischer Owner der Posts (FK). Anzeige kommt aus den Override-Spalten. */
    private function adminUserId(int $wid): int
    {
        $row = $this->db->queryOne(
            "SELECT t.owner_user_id AS id FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? AND t.owner_user_id IS NOT NULL LIMIT 1", [$wid]
        );
        if ($row && (int)$row->id) return (int)$row->id;
        $row = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        return $row ? (int)$row->id : 0;
    }

    /** $expertsOnly=true -> nur KI-Experten (specialty gesetzt), die reaktiv antworten. */
    private function pickExpert(int $wid, bool $expertsOnly = false): ?array
    {
        $cond = $expertsOnly ? 'AND specialty IS NOT NULL' : 'AND specialty IS NULL';
        $row = $this->db->queryOne(
            "SELECT id, display_name, avatar_url FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND is_ai_agent = 1 {$cond}
             ORDER BY RAND() LIMIT 1",
            [$wid]
        );
        if (!$row || empty($row->display_name)) return null;
        return ['id' => (int)$row->id, 'name' => $row->display_name, 'avatar' => $row->avatar_url ?: null];
    }

    private function pushIcon(int $wid): string
    {
        $row = $this->db->queryOne("SELECT push_icon_url FROM webapps WHERE id = ?", [$wid]);
        return ($row && !empty($row->push_icon_url)) ? $row->push_icon_url : '/assets/img/icon-192.png';
    }
}
