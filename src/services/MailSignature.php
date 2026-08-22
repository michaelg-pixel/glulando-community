<?php
/**
 * glulando.de — Mail Signature v1.0
 * v1.0 22.08.2026: Persoenliche Absender-Signatur (Foto + Gruss) fuer JEDE
 *         ausgehende Mail. Eingebunden an genau zwei Stellen in MailService:
 *           - buildEmailHtml()    -> Fallback-/System-Mails (innerhalb der Karte)
 *           - ensureLegalFooter() -> Payload-Mails (WSF, WLC) ohne eigene Huelle
 *         Der Marker gl-mail-sig verhindert doppeltes Einfuegen.
 *
 * WICHTIG — Bild:
 *   Gmail, Outlook und die meisten Clients blockieren externe Bilder per
 *   Default. Deshalb ist alt= gesetzt: statt eines leeren Kastens steht dann
 *   der Name da. Aus demselben Grund darf die Signatur NIE alleiniger Traeger
 *   einer Information sein — der Gruss steht als Text daneben, nicht im Bild.
 *   width/height als HTML-Attribute (nicht nur CSS), weil Outlook das
 *   style-Attribut bei Bildern teilweise ignoriert und sonst die volle
 *   Dateigroesse (160px) rendert.
 */

namespace Glulando\Services;

class MailSignature
{
    /** Datei liegt unter public/uploads/avatars/ — Hauptdomain, nicht community. */
    private const PHOTO_URL = 'https://glulando.de/uploads/avatars/user_avatar_18_1786118191.png';
    private const SENDER    = 'Michael Gluska';
    private const MARKER    = 'gl-mail-sig';

    /** Ist die Signatur in diesem HTML schon enthalten? */
    public static function isPresent(string $html): bool
    {
        return str_contains($html, self::MARKER);
    }

    /**
     * @param string $greeting Grussformel ueber dem Namen.
     */
    public static function html(string $greeting = 'Viele Gr&uuml;&szlig;e'): string
    {
        $photo  = self::PHOTO_URL;
        $sender = self::SENDER;
        $marker = self::MARKER;

        return '
<table role="presentation" class="' . $marker . '" width="100%" cellspacing="0" cellpadding="0" style="margin:28px 0 0;">
<tr><td style="padding:0;">
  <table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:collapse;">
  <tr>
    <td width="56" valign="middle" style="padding:0 12px 0 0;">
      <img src="' . $photo . '" alt="' . $sender . '" width="56" height="56"
           style="display:block;width:56px;height:56px;border-radius:28px;border:0;outline:none;text-decoration:none;">
    </td>
    <td valign="middle" style="padding:0;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;">
      <span style="display:block;font-size:14px;line-height:1.5;color:#64748b;">' . $greeting . '</span>
      <span style="display:block;font-size:15px;line-height:1.5;color:#1e293b;font-weight:700;">' . $sender . '</span>
      <span style="display:block;font-size:12px;line-height:1.5;color:#94a3b8;">glulando.de</span>
    </td>
  </tr>
  </table>
</td></tr>
</table>';
    }
}
