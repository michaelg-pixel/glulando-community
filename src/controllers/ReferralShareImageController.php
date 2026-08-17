<?php
/**
 * glulando — ReferralShareImageController v1.0 (17.08.2026)
 *
 * POST /api/v1/referral/ai-image
 * Body: { format: "story"|"post", hook?: "..." }
 *
 * Erzeugt EIN teilbares Werbebild fuer den Einladungslink. Der Hook kommt
 * aus der KI und bezieht sich auf das gewaehlte Willkommensgeschenk — ohne
 * konkretes Angebot ist ein Werbebild beliebig. Uebergibt der Aufrufer einen
 * eigenen Hook, wird dieser verwendet (max. 90 Zeichen).
 *
 * Eigener Controller statt Erweiterung von ReferralController: Bild-Erzeugung
 * dauert 10-30s und soll die schlanken Text-Endpunkte nicht mitbelasten.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ReferralGiftService;
use Glulando\Services\ReferralShareImageService;

class ReferralShareImageController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /api/v1/referral/ai-image */
    public function create(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }
        $userId = (int) $auth->sub;
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $on = $this->db->queryOne("SELECT enabled FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$wid]);
        if (!$on) { Response::error('Referral nicht aktiv.', 403); return; }

        $aff = $this->db->queryOne(
            "SELECT promo_code, welcome_gift_ref FROM affiliates WHERE user_id = ? AND webapp_id = ?",
            [$userId, $wid]
        );
        if (!$aff) { Response::error('Kein Referral-Link.', 404); return; }

        $data   = json_decode(file_get_contents('php://input'), true) ?: [];
        $format = (isset($data['format']) && $data['format'] === 'post') ? 'post' : 'story';

        $wa  = $this->db->queryOne("SELECT subdomain, name FROM webapps WHERE id = ?", [$wid]);
        $sub = $wa->subdomain ?? 'app';
        $communityName = $wa->name ?? 'unsere Community';

        $gift = ReferralGiftService::sanitizeChoice($wid, $aff->welcome_gift_ref ?? null);
        $link = $sub . '.glulando.de/ref/' . $aff->promo_code;

        $hook = isset($data['hook']) && is_string($data['hook']) ? trim($data['hook']) : '';
        if ($hook === '') $hook = $this->buildHook($wid, $communityName, $gift);
        $hook = mb_substr($hook, 0, 90);

        $res = ReferralShareImageService::generate($wid, $format, $hook, $link, $communityName, $gift);
        if (empty($res['success'])) {
            Response::error($res['error'] ?? 'Bild konnte nicht erstellt werden.', 502);
            return;
        }

        Response::success([
            'url'      => $res['url'],
            'width'    => $res['width'],
            'height'   => $res['height'],
            'format'   => $format,
            'hook'     => $hook,
            'gift'     => ReferralGiftService::label($gift),
            'ai_label' => true,
        ]);
    }

    /**
     * Kurzer Hook. Faellt bei jedem Fehler auf eine feste Variante zurueck —
     * ein Bild ohne Hook waere wertlos, ein Fehler dem Member gegenueber
     * unnoetig.
     */
    private function buildHook(int $webappId, string $communityName, ?array $gift): string
    {
        $title = $gift['title'] ?? '';
        $isPreview = (($gift['type'] ?? '') === 'preview');

        $fallback = $title !== ''
            ? ($isPreview
                ? 'Schau kostenlos rein: ' . mb_substr($title, 0, 40)
                : 'Hol dir gratis: ' . mb_substr($title, 0, 40))
            : 'Komm in ' . mb_substr($communityName, 0, 40);

        try {
            $ai = new \Glulando\Services\AiService();
            $model = $ai->resolveModel($webappId, 'coaching');

            $sys = 'Du schreibst Werbe-Hooks fuer Social-Media-Bilder auf Deutsch. '
                 . 'Antworte NUR mit dem Hook-Text, ohne Anfuehrungszeichen, ohne Emojis, ohne Hashtags. '
                 . 'Maximal 8 Woerter. Kein Versprechen, das nicht im Briefing steht.';

            $brief = "Community: {$communityName}\n";
            if ($title !== '') {
                $brief .= $isPreview
                    ? "Geschenk: kostenloser Einblick in den Kurs \"{$title}\" (nicht der ganze Kurs)\n"
                    : "Geschenk: kompletter Kurs \"{$title}\" gratis\n";
            }
            $brief .= "Ziel: Neugier wecken, damit jemand dem Link folgt und beitritt.";

            $r = $ai->chat($sys, [['role' => 'user', 'content' => $brief]], $model, $webappId, 0.9, 60);
            $hook = trim((string) ($r['content'] ?? ''));
            $hook = trim(str_replace(['"', "\n", "\r", '*'], [' ', ' ', ' ', ''], $hook));
            $hook = trim(preg_replace('/\s+/u', ' ', $hook));

            return ($hook !== '' && mb_strlen($hook) <= 90) ? $hook : $fallback;
        } catch (\Throwable $e) {
            error_log('[ReferralShareImage] hook failed: ' . $e->getMessage());
            return $fallback;
        }
    }
}
