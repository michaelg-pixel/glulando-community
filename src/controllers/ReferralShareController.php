<?php
/**
 * glulando — ReferralShareController v1.0
 *
 * Baustein 5: Teilen aus dem Kurs heraus. Wer gerade eine Lektion beendet
 * hat, ist im Moment hoechster Ueberzeugung — dort gehoert der Empfehlungs-
 * Button hin, nicht nur ins Referral-Dashboard.
 *
 * ZWEI FAELLE, bewusst unterschiedlich formuliert:
 *  a) Der Kurs steht im Geschenk-Pool des Admins  -> "verschenken".
 *     Beim Bestaetigen wird er als aktuelles Geschenk des Werbers gesetzt,
 *     damit Text und tatsaechliche Einloesung uebereinstimmen.
 *  b) Der Kurs steht NICHT im Pool -> "empfehlen". Der Werber bewirbt den
 *     Kurs inhaltlich, das Geschenk bleibt sein bisheriges. Der Text nennt
 *     dann bewusst KEIN Geschenk — sonst waere es ein leeres Versprechen.
 *
 * Fertige Texte kommen aus Vorlagen, nicht aus der KI: sofort da, keine
 * Kosten, keine Halluzination und keine Kennzeichnungspflicht.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ReferralGiftService;

class ReferralShareController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/referral/share-context?slug=...  (oder ?course_id=) */
    public function context(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $course = $this->resolveCourse($wid);
        if (!$course) { Response::success(['available' => false]); return; }

        $code = $this->ensureAffiliate((int) $auth->sub, $wid);
        if (!$code) { Response::success(['available' => false]); return; }

        $ref    = 'course_' . (int) $course->id;
        $inPool = ReferralGiftService::resolve($wid, $ref) !== null
                  && $this->isInPool($wid, $ref);

        $link = $this->link($wid, $code, $inPool ? $ref : null);
        $community = $this->communityName($wid);

        Response::success([
            'available'   => true,
            'course'      => ['id' => (int) $course->id, 'title' => $course->title],
            'in_pool'     => $inPool,
            'link'        => $link,
            'gift_label'  => $inPool ? ReferralGiftService::label(ReferralGiftService::resolve($wid, $ref)) : null,
            'texts'       => $this->texts($inPool, (string) $course->title, $community, $link),
        ]);
    }

    /**
     * POST /api/v1/referral/share-gift  Body: { slug } oder { course_id }
     * Setzt den Kurs als aktuelles Willkommensgeschenk des Werbers —
     * nur moeglich, wenn er im Admin-Pool steht.
     */
    public function setGift(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $course = $this->resolveCourse($wid, true);
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        $ref = 'course_' . (int) $course->id;
        if (!$this->isInPool($wid, $ref)) {
            Response::error('Dieser Kurs ist nicht als Geschenk freigegeben.', 422);
            return;
        }

        $code = $this->ensureAffiliate((int) $auth->sub, $wid);
        if (!$code) { Response::error('Referral-Konto konnte nicht angelegt werden.', 500); return; }

        $this->db->execute(
            "UPDATE affiliates SET welcome_gift_ref = ? WHERE user_id = ? AND webapp_id = ?",
            [$ref, (int) $auth->sub, $wid]
        );

        $gift = ReferralGiftService::resolve($wid, $ref);
        Response::success([
            'link'  => $this->link($wid, $code, $ref),
            'label' => ReferralGiftService::label($gift),
        ], 'Neue Mitglieder bekommen ab jetzt diesen Kurs geschenkt.');
    }

    // ═══════════════════════════════════════════════

    /** Kurs aus slug oder id — immer auf die eigene Webapp begrenzt. */
    private function resolveCourse(int $wid, bool $fromBody = false): ?object
    {
        $slug = ''; $id = 0;
        if ($fromBody) {
            $d = json_decode(file_get_contents('php://input'), true) ?: [];
            $slug = isset($d['slug']) ? (string) $d['slug'] : '';
            $id   = (int) ($d['course_id'] ?? 0);
        } else {
            $slug = (string) ($_GET['slug'] ?? '');
            $id   = (int) ($_GET['course_id'] ?? 0);
        }

        try {
            if ($id > 0) {
                return $this->db->queryOne(
                    "SELECT id, title FROM courses WHERE id = ? AND webapp_id = ? AND status = 'published'",
                    [$id, $wid]
                );
            }
            if ($slug !== '' && preg_match('/^[a-z0-9][a-z0-9\-]{0,199}$/i', $slug)) {
                return $this->db->queryOne(
                    "SELECT id, title FROM courses WHERE slug = ? AND webapp_id = ? AND status = 'published'",
                    [strtolower($slug), $wid]
                );
            }
        } catch (\Throwable $e) {
            error_log('[ReferralShare] course lookup failed: ' . $e->getMessage());
        }
        return null;
    }

    private function isInPool(int $wid, string $ref): bool
    {
        $pool = ReferralGiftService::pool($wid);
        if (!$pool['enabled']) return false;
        foreach ($pool['items'] as $i) {
            if ($i['ref'] === $ref) return true;
        }
        return false;
    }

    private function link(int $wid, string $code, ?string $giftRef): string
    {
        $w = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
        $url = 'https://' . ($w->subdomain ?? 'app') . '.glulando.de/ref/' . rawurlencode($code);
        if ($giftRef) $url .= '?g=' . rawurlencode($giftRef);
        return $url;
    }

    private function communityName(int $wid): string
    {
        $w = $this->db->queryOne("SELECT name FROM webapps WHERE id = ?", [$wid]);
        return (string) ($w->name ?? 'unserer Community');
    }

    /** Fertige Vorlagen — der Werber soll nichts formulieren muessen. */
    private function texts(bool $inPool, string $course, string $community, string $link): array
    {
        if ($inPool) {
            return [
                ['kanal' => 'WhatsApp', 'text' => "Hey! Ich mache gerade den Kurs \"{$course}\" in {$community} — richtig gut. Ueber meinen Link bekommst du ihn geschenkt: {$link}"],
                ['kanal' => 'Social',   'text' => "Ich verschenke meinen Zugang zu \"{$course}\" \u{1F381} Wer will? Hier entlang: {$link}"],
                ['kanal' => 'E-Mail',   'text' => "Hallo,\n\nich bin gerade im Kurs \"{$course}\" bei {$community} und dachte, das passt zu dir. Ueber diesen Link bekommst du den Kurs kostenlos dazu:\n{$link}\n\nViele Gruesse"],
            ];
        }
        return [
            ['kanal' => 'WhatsApp', 'text' => "Hey! Ich mache gerade den Kurs \"{$course}\" in {$community} — kann ich echt empfehlen. Schau mal rein: {$link}"],
            ['kanal' => 'Social',   'text' => "Gerade begeistert von \"{$course}\" in {$community}. Wer mitmachen will: {$link}"],
            ['kanal' => 'E-Mail',   'text' => "Hallo,\n\nich bin gerade im Kurs \"{$course}\" bei {$community} und dachte, das koennte dich interessieren:\n{$link}\n\nViele Gruesse"],
        ];
    }

    /** Legt bei Bedarf einen affiliates-Eintrag an. Gibt den Promo-Code zurueck. */
    private function ensureAffiliate(int $userId, int $webappId): ?string
    {
        try {
            $ex = $this->db->queryOne(
                "SELECT promo_code FROM affiliates WHERE user_id = ? AND webapp_id = ?",
                [$userId, $webappId]
            );
            if ($ex) return (string) $ex->promo_code;

            $u = $this->db->queryOne("SELECT first_name, last_name FROM users WHERE id = ?", [$userId]);
            $base = strtolower(preg_replace('/[^a-z0-9]/', '', ($u->first_name ?? '') . ($u->last_name ?? '')));
            $code = ($base ?: 'ref') . rand(100, 999);
            for ($i = 0; $i < 10; $i++) {
                $dup = $this->db->queryOne("SELECT id FROM affiliates WHERE promo_code = ?", [$code]);
                if (!$dup) break;
                $code = ($base ?: 'ref') . rand(1000, 9999);
            }
            $this->db->execute(
                "INSERT INTO affiliates (user_id, webapp_id, promo_code, status) VALUES (?, ?, ?, 'active')",
                [$userId, $webappId, $code]
            );
            return $code;
        } catch (\Throwable $e) {
            error_log('[ReferralShare] ensureAffiliate failed u#' . $userId . ': ' . $e->getMessage());
            return null;
        }
    }
}
