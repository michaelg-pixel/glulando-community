<?php
/**
 * glulando.de — Platform Purchase Mail Service v1.0
 *
 * Zentraler Mail-Versand fuer DS24-Plattform-Feature-Kaeufe.
 * Wird aufgerufen von:
 *   - PlatformDigistoreController (Upsell-Aktivierung + Pending-Logging)
 *   - PendingFeaturePurchaseResolver (Activation nach Signup)
 *
 * Zwei Mail-Typen:
 *   1. sendPendingActivation()   — "Kauf erhalten, Account einrichten"
 *      KEIN §356-Erloeschen-Hinweis, da Ausfuehrung noch nicht begonnen hat.
 *   2. sendActivationConfirmed() — "Feature aktiv"
 *      MIT §356 Abs. 5 BGB Hinweis + Aktivierungszeitpunkt + Login-Link.
 */

namespace Glulando\Services;

class PlatformPurchaseMailService
{
    private MailService $mail;

    public function __construct()
    {
        $this->mail = new MailService();
    }

    /**
     * Wird gerufen direkt nach DS24-IPN wenn der Kaeufer noch keinen Account hat.
     * Liefert Bestellbestaetigung + Setup-Link zum Account-Anlegen.
     */
    public function sendPendingActivation(string $email, object $feature, string $orderId, float $amount): bool
    {
        try {
            $signupUrl = 'https://glulando.de/admin/signup?email=' . urlencode($email);
            $amountFmt = number_format($amount, 2, ',', '.') . ' &euro;';
            $icon      = htmlspecialchars($feature->icon ?? '');
            $label     = htmlspecialchars($feature->label ?? '');
            $subject   = "\u{1F4E6} Kauf best\u{00E4}tigt: {$label} \u{2013} jetzt Account einrichten";
            $html      = $this->buildPendingHtml($email, $icon, $label, $orderId, $amountFmt, $signupUrl);
            $sent      = $this->mail->send($email, 'Hallo', $subject, $html);
            error_log("[PurchaseMail] Pending an {$email} (Order: {$orderId})");
            return (bool)$sent;
        } catch (\Throwable $e) {
            error_log('[PurchaseMail] Pending-Mail Fehler: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Wird gerufen wenn ein Feature aktiv wird (Upsell oder nach Pending-Resolve).
     * Liefert §356 Abs. 5 BGB rechtssichere Aktivierungsbestaetigung.
     */
    public function sendActivationConfirmed(object $user, object $feature, string $orderId, float $amount): bool
    {
        try {
            $name        = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'Hallo';
            $activatedAt = date('d.m.Y \u{2013} H:i:s') . ' Uhr (UTC)';
            $amountFmt   = number_format($amount, 2, ',', '.') . ' &euro;';
            $icon        = htmlspecialchars($feature->icon ?? '');
            $label       = htmlspecialchars($feature->label ?? '');
            $subject     = "\u{2705} Zugang aktiviert: {$label}";
            $html        = $this->buildActivationHtml($name, (string)($user->email ?? ''), $icon, $label, $orderId, $amountFmt, $activatedAt);
            $sent        = $this->mail->send($user->email, $name, $subject, $html);
            error_log("[PurchaseMail] Activation an {$user->email} (Order: {$orderId})");
            return (bool)$sent;
        } catch (\Throwable $e) {
            error_log('[PurchaseMail] Activation-Mail Fehler: ' . $e->getMessage());
            return false;
        }
    }

    private function buildPendingHtml(string $email, string $icon, string $label, string $orderId, string $amountFmt, string $signupUrl): string
    {
        $year = date('Y');
        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;max-width:560px;'>
  <tr><td style='background:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>
  <tr><td style='padding:32px 24px;'>
    <h1 style='margin:0 0 8px;font-size:22px;color:#1e293b;'>\u{1F4E6} Dein Kauf ist eingegangen</h1>
    <p style='margin:0 0 24px;font-size:15px;color:#475569;'>Hallo,<br>vielen Dank f&uuml;r deinen Kauf bei Digistore24. Damit wir dein Feature freischalten k&ouml;nnen, richte bitte jetzt deinen Account ein.</p>

    <table width='100%' cellspacing='0' cellpadding='0' style='background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;margin:0 0 20px;'>
      <tr><td style='padding:20px 24px;'>
        <p style='margin:0 0 4px;font-size:12px;color:#2563eb;font-weight:700;text-transform:uppercase;letter-spacing:.5px;'>Dein gekauftes Feature</p>
        <p style='margin:0;font-size:20px;font-weight:700;color:#1e293b;'>{$icon} {$label}</p>
      </td></tr>
    </table>

    <table width='100%' cellspacing='0' cellpadding='0' style='border:1px solid #e2e8f0;border-radius:8px;margin:0 0 24px;'>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Bestellnummer</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;font-family:monospace;'>{$orderId}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Betrag</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$amountFmt}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Email</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$email}</span>
      </td></tr>
    </table>

    <p style='margin:0 0 16px;font-size:15px;color:#475569;'><strong>N&auml;chster Schritt:</strong> Erstelle deinen Account &mdash; danach wird dein Feature sofort aktiv.</p>

    <table cellspacing='0' cellpadding='0' style='margin:0 0 28px;'>
      <tr><td style='background:#4f46e5;border-radius:8px;padding:14px 28px;'>
        <a href='{$signupUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>\u{1F680} Jetzt Account einrichten</a>
      </td></tr>
    </table>

    <p style='margin:0;font-size:12px;color:#94a3b8;'>Falls der Button nicht funktioniert, nutze diesen Link:<br><span style='word-break:break-all;'>{$signupUrl}</span></p>
  </td></tr>
  <tr><td style='padding:16px 24px;background:#f8fafc;font-size:11px;color:#94a3b8;text-align:center;line-height:1.6;'>
    <a href='https://michael-gluska.de/Impressum' style='color:#64748b;text-decoration:underline;'>Impressum</a> &middot;
    <a href='https://michael-gluska.de/Datenschutz' style='color:#64748b;text-decoration:underline;'>Datenschutz</a><br>
    glulando.de &mdash; Michael Gluska &middot; &copy; {$year}
  </td></tr>
</table>
</td></tr>
</table>
</body></html>";
    }

    private function buildActivationHtml(string $name, string $email, string $icon, string $label, string $orderId, string $amountFmt, string $activatedAt): string
    {
        $loginUrl = 'https://community.glulando.de/admin/login';
        $year     = date('Y');
        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;max-width:560px;'>
  <tr><td style='background:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>
  <tr><td style='padding:32px 24px;'>
    <h1 style='margin:0 0 8px;font-size:22px;color:#1e293b;'>\u{2705} Dein Zugang ist aktiv</h1>
    <p style='margin:0 0 24px;font-size:15px;color:#475569;'>Hallo {$name},<br>dein Account ist eingerichtet und das Feature ist sofort freigeschaltet.</p>

    <table width='100%' cellspacing='0' cellpadding='0' style='background:#f0fdf4;border:1px solid #86efac;border-radius:8px;margin:0 0 20px;'>
      <tr><td style='padding:20px 24px;'>
        <p style='margin:0 0 4px;font-size:12px;color:#16a34a;font-weight:700;text-transform:uppercase;letter-spacing:.5px;'>Freigeschaltetes Feature</p>
        <p style='margin:0;font-size:20px;font-weight:700;color:#1e293b;'>{$icon} {$label}</p>
      </td></tr>
    </table>

    <table width='100%' cellspacing='0' cellpadding='0' style='border:1px solid #e2e8f0;border-radius:8px;margin:0 0 24px;'>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Bestellnummer</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;font-family:monospace;'>{$orderId}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Betrag</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$amountFmt}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Aktiviert am</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$activatedAt}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Dein Login (Email)</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$email}</span>
      </td></tr>
    </table>

    <p style='margin:0 0 12px;font-size:15px;color:#475569;'>Du kannst dich jederzeit mit deiner Email-Adresse und dem von dir gew&auml;hlten Passwort einloggen.</p>

    <table cellspacing='0' cellpadding='0' style='margin:0 0 28px;'>
      <tr><td style='background:#4f46e5;border-radius:8px;padding:14px 28px;'>
        <a href='{$loginUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Zum Login</a>
      </td></tr>
    </table>

    <table width='100%' cellspacing='0' cellpadding='0' style='background:#fef9ec;border:1px solid #fcd34d;border-radius:8px;'>
      <tr><td style='padding:16px 20px;'>
        <p style='margin:0 0 6px;font-size:13px;font-weight:700;color:#92400e;'>\u{26A0}\u{FE0F} Hinweis zum Widerrufsrecht</p>
        <p style='margin:0;font-size:12px;line-height:1.6;color:#78350f;'>
          Du hast der sofortigen Bereitstellung des digitalen Inhalts ausdr&uuml;cklich zugestimmt
          und zur Kenntnis genommen, dass du mit Beginn der Ausf&uuml;hrung dein Widerrufsrecht verlierst
          (&sect;356 Abs. 5 BGB). Der Zugang wurde zum oben genannten Zeitpunkt aktiviert
          und in unserem System protokolliert.
        </p>
      </td></tr>
    </table>
  </td></tr>
  <tr><td style='padding:16px 24px;background:#f8fafc;font-size:11px;color:#94a3b8;text-align:center;line-height:1.6;'>
    <a href='https://michael-gluska.de/Impressum' style='color:#64748b;text-decoration:underline;'>Impressum</a> &middot;
    <a href='https://michael-gluska.de/Datenschutz' style='color:#64748b;text-decoration:underline;'>Datenschutz</a><br>
    glulando.de &mdash; Michael Gluska &middot; &copy; {$year}
  </td></tr>
</table>
</td></tr>
</table>
</body></html>";
    }
}
