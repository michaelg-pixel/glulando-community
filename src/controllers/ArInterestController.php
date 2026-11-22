<?php
/**
 * ArInterestController v1.0 (22.11.2026)
 *
 * GET  /api/v1/i/{token}?t=<thema>&s=<signatur>  Seite "Dieses Thema waehlen?" (setzt NICHTS)
 * POST /api/v1/i/{token}                         t, s -> Tag setzen, Dank-Seite
 * POST /api/v1/member/autoresponder/flows/interests  -> Entwurfs-Kampagne anlegen (angemeldet)
 *
 * Die Seite ist oeffentlich (steht in Mails), zeigt aber nie Daten des
 * Kontakts: weder Name noch Adresse. Gesetzt wird nur per POST (siehe
 * ArInterestService: Scanner rufen jeden Link per GET auf).
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArInterestService as Interest;
use Glulando\Services\AutoresponderAccountService;

class ArInterestController
{
    public function page(array $params = []): void
    {
        $token = (string)($params['token'] ?? '');
        $post  = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $key   = (string)($post ? ($_POST['t'] ?? '') : ($_GET['t'] ?? ''));
        $sig   = (string)($post ? ($_POST['s'] ?? '') : ($_GET['s'] ?? ''));

        if (!Interest::validRequest($token, $key, $sig)) {
            $this->html(400, 'Link nicht g\u{00FC}ltig', '<p>Dieser Link ist nicht (mehr) g\u{00FC}ltig.</p>');
            return;
        }

        $label = Interest::TOPICS[$key];
        $l = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');

        if ($post) {
            if (!Interest::choose($token, $key)) {
                $this->html(500, 'Hat nicht geklappt', '<p>Das konnte gerade nicht gespeichert werden. Bitte tippe den Link in der Mail noch einmal an.</p>');
                return;
            }
            $this->html(200, 'Danke!', '<p>Notiert: <strong>' . $l . '</strong>.</p>'
                . '<p>Du bekommst ab jetzt vor allem Beitr\u{00E4}ge zu diesem Thema. '
                . 'Mehrere Themen sind m\u{00F6}glich \u{2014} tippe in der Mail einfach noch ein weiteres an.</p>');
            return;
        }

        $already = in_array($key, Interest::chosen($token), true);
        $this->html(200, 'Dein Interesse', '<p>Soll ich dir mehr zu diesem Thema schicken?</p><p class="t">' . $l . '</p>'
            . ($already ? '<p class="s">Das hast du schon gew\u{00E4}hlt.</p>' : '')
            . '<form method="post" action=""><input type="hidden" name="t" value="' . htmlspecialchars($key, ENT_QUOTES) . '">'
            . '<input type="hidden" name="s" value="' . htmlspecialchars($sig, ENT_QUOTES) . '">'
            . '<button type="submit">Ja, das interessiert mich</button></form>');
    }

    /** POST /flows/interests — Entwurf der Abfrage-Kampagne. */
    public function createFlow(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $acc = AutoresponderAccountService::forUser((int)$user->sub);
        if (!$acc) { Response::error('Kein Autoresponder-Zugang vorhanden.', 403); return; }

        $res = Interest::createDraftFlow((int)$acc->webapp_id, (int)$user->sub);
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }
        Response::success(['id' => $res['id']], $res['msg'], 201);
    }

    private function html(int $status, string $title, string $body): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex');
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $t . '</title>'
            . '<style>body{font:16px/1.6 system-ui,sans-serif;background:#f8fafc;color:#1e293b;margin:0;'
            . 'display:flex;min-height:100vh;align-items:center;justify-content:center;padding:20px}'
            . '.c{background:#fff;border-radius:16px;padding:28px;max-width:420px;width:100%;'
            . 'box-shadow:0 10px 30px rgba(15,23,42,.1);text-align:center}h1{font-size:20px;margin:0 0 12px}'
            . '.t{font-weight:700;font-size:18px;color:#0E7490}.s{color:#64748b;font-size:14px}'
            . 'button{margin-top:14px;min-height:48px;padding:0 22px;border:0;border-radius:12px;'
            . 'background:#0891B2;color:#fff;font:600 16px inherit;cursor:pointer}</style></head>'
            . '<body><div class="c"><h1>' . $t . '</h1>' . $body . '</div></body></html>';
        exit;
    }
}
