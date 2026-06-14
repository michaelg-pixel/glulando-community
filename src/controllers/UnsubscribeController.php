<?php
/**
 * glulando.de — Unsubscribe Controller v1.2
 *
 * v1.2 14.06.2026: Scope 'all' -> 'marketing'. Der Abmeldelink stoppt nur noch
 *       Werbung + Reaktivierung (UWG-konform). Transaktionale System-Mails
 *       (Passwort-Reset, Zugangsdaten, Verifizierung, Bestaetigungen) laufen
 *       weiter. Re-Subscribe entfernt nur den 'marketing'-Scope.
 * v1.1: + handlePost() fuer RFC 8058 One-Click Unsubscribe (Mailjet/Gmail).
 *       + JS-Fix: Re-Subscribe nutzt jetzt j.message (Response::error) statt j.error.
 *
 * GET  /unsubscribe?t={token}        Bestaetigungsseite (User-Klick im Footer)
 * POST /unsubscribe?t={token}        RFC 8058 One-Click (Mail-Client/Gmail)
 * POST /api/v1/unsubscribe/resub     Re-Subscribe per Token (JSON)
 *
 * Antwortet mit selbsttragender HTML-Seite (kein SPA-Bootstrap noetig),
 * mobil-optimiert, Glulando-Branding.
 */

namespace Glulando\Controllers;

use Glulando\Services\UnsubscribeService;

class UnsubscribeController
{
    /** Scope, den der Abmeldelink setzt: nur Werbung/Newsletter + Reaktivierung. */
    private const UNSUB_SCOPE = 'marketing';

    /** GET /unsubscribe?t=... — User klickt Link im Footer. */
    public function show(array $params = []): void
    {
        // RFC 8058: gleicher URI muss POST akzeptieren. Wenn POST → handlePost().
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->handlePost();
            return;
        }

        $token = $_GET['t'] ?? '';
        $email = UnsubscribeService::verifyToken($token);

        if (!$email) {
            $this->render(false, null, 'Der Abmelde-Link ist ung&uuml;ltig oder abgelaufen.');
            return;
        }

        UnsubscribeService::unsubscribe($email, self::UNSUB_SCOPE, 'email_link');
        $this->render(true, $email, null, $token);
    }

    /** RFC 8058 One-Click Unsubscribe via POST (Header List-Unsubscribe). */
    private function handlePost(): void
    {
        $token = $_GET['t'] ?? ($_POST['t'] ?? '');
        $email = UnsubscribeService::verifyToken($token);

        if ($email) {
            UnsubscribeService::unsubscribe($email, self::UNSUB_SCOPE, 'one_click_post');
        }
        // RFC 8058: 200 OK auch wenn Token ungueltig (kein Info-Leak fuer Crawler).
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        echo "OK\n";
    }

    public function resubscribe(array $params = []): void
    {
        $body  = json_decode(file_get_contents('php://input'), true) ?? [];
        $token = trim($body['token'] ?? '');
        $email = UnsubscribeService::verifyToken($token);

        if (!$email) {
            \Glulando\Core\Response::error('Ung&uuml;ltiger Token.', 422); return;
        }
        UnsubscribeService::resubscribe($email, self::UNSUB_SCOPE);
        \Glulando\Core\Response::success(['email' => $email, 'resubscribed' => true]);
    }

    private function render(bool $success, ?string $email, ?string $errorMsg = null, ?string $token = null): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');

        $title = $success ? 'Abmeldung best&auml;tigt' : 'Abmeldung fehlgeschlagen';
        $emailEsc = $email ? htmlspecialchars($email, ENT_QUOTES, 'UTF-8') : '';

        $body = $success
            ? $this->successBlock($emailEsc, htmlspecialchars((string)$token, ENT_QUOTES, 'UTF-8'))
            : $this->errorBlock(htmlspecialchars((string)$errorMsg, ENT_QUOTES, 'UTF-8'));

        echo $this->html($title, $body);
    }

    private function successBlock(string $email, string $token): string
    {
        return '
<div class="card">
  <div class="icon ok">&#10003;</div>
  <h1>Abmeldung best&auml;tigt</h1>
  <p>Die E-Mail-Adresse <strong>' . $email . '</strong> wurde erfolgreich von Werbe- und Newsletter-Mails abgemeldet.</p>
  <p class="muted">Du erh&auml;ltst keine Werbung mehr von uns. Wichtige System-E-Mails (z.&nbsp;B. Passwort zur&uuml;cksetzen oder Bestellbest&auml;tigungen) bekommst du weiterhin. Falls die Abmeldung ein Versehen war, kannst du sie r&uuml;ckg&auml;ngig machen:</p>
  <button id="resub" data-token="' . $token . '" class="btn-secondary">Doch wieder anmelden</button>
  <div id="resub-msg" class="muted" style="margin-top:12px;"></div>
</div>
<script>
document.getElementById("resub").addEventListener("click", async (e) => {
  const btn = e.currentTarget;
  btn.disabled = true; btn.textContent = "Wird verarbeitet...";
  try {
    const res = await fetch("/api/v1/unsubscribe/resub", {
      method: "POST",
      headers: {"Content-Type": "application/json"},
      body: JSON.stringify({token: btn.dataset.token})
    });
    const j = await res.json();
    if (j && j.success) {
      document.getElementById("resub-msg").textContent = "\u2713 Du bist wieder angemeldet.";
      btn.style.display = "none";
    } else {
      document.getElementById("resub-msg").textContent = "Fehler: " + ((j && j.message) || "unbekannt");
      btn.disabled = false; btn.textContent = "Doch wieder anmelden";
    }
  } catch (err) {
    document.getElementById("resub-msg").textContent = "Netzwerkfehler.";
    btn.disabled = false; btn.textContent = "Doch wieder anmelden";
  }
});
</script>';
    }

    private function errorBlock(string $msg): string
    {
        return '
<div class="card">
  <div class="icon err">!</div>
  <h1>Abmeldung fehlgeschlagen</h1>
  <p>' . $msg . '</p>
  <p class="muted">Bitte versuche es erneut &uuml;ber den Link in einer aktuellen E-Mail oder kontaktiere uns unter <a href="mailto:kontakt@glulando.de">kontakt@glulando.de</a>.</p>
</div>';
    }

    private function html(string $title, string $body): string
    {
        return '<!DOCTYPE html>
<html lang="de"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>' . $title . ' &mdash; Glulando</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#0f0f0f;color:#e8e8e8;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
.card{background:#1a1a1a;border:1px solid #2a2a2a;border-radius:14px;padding:28px 24px;max-width:480px;width:100%;text-align:center}
.icon{width:56px;height:56px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:30px;font-weight:700;margin-bottom:16px}
.icon.ok{background:#0f3a1f;color:#7ee398}
.icon.err{background:#3a0f0f;color:#ff8a8a}
h1{margin:0 0 12px;font-size:22px;color:#e8c97a}
p{margin:0 0 12px;font-size:15px;line-height:1.55;color:#cfcfcf}
.muted{color:#8a8a8a;font-size:13px}
.btn-secondary{margin-top:8px;padding:10px 18px;border:1px solid #3a3a3a;background:#222;color:#e8e8e8;border-radius:8px;font-size:14px;cursor:pointer}
.btn-secondary:hover{background:#2a2a2a}
.btn-secondary:disabled{opacity:.6;cursor:wait}
a{color:#e8c97a}
.footer{margin-top:18px;font-size:11px;color:#666;text-align:center}
.footer a{color:#888;text-decoration:underline;margin:0 6px}
</style>
</head><body>
<div style="width:100%;max-width:480px">
' . $body . '
<div class="footer">
  <a href="https://glulando.de/legal/impressum">Impressum</a> &middot;
  <a href="https://glulando.de/legal/datenschutz">Datenschutz</a><br>
  glulando.de &mdash; &copy; ' . date('Y') . '
</div>
</div>
</body></html>';
    }
}
