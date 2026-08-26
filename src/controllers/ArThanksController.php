<?php
/**
 * glulando.de — ArThanksController v1.0 (26.08.2026)
 *
 * Die interne Dankeseite nach dem Absenden eines Anmeldeformulars.
 *
 * WARUM SIE NOETIG IST: bis hierher blieb der Besucher auf der fremden
 * Seite stehen und sah eine Zeile Text unter dem Knopf. Die
 * Bestaetigungsmail landet aber haeufig im Spam- oder Werbeordner — wer
 * darauf nicht ausdruecklich hingewiesen wird, bestaetigt nie. Jede nicht
 * bestaetigte Anmeldung ist ein verlorener Kontakt: ohne Klick darf nach
 * § 7 UWG nichts versendet werden.
 *
 * KEIN ZWEITER GESTALTUNGSBAUKASTEN: Farbe und Einstiegstext kommen aus
 * dem Formular selbst (ArFormService::present). Eine eigene Verwaltung
 * waere eine zweite Wahrheit ueber dasselbe Aussehen.
 *
 * KEINE PERSONENBEZOGENEN DATEN IN DER ADRESSE: die eingetragene E-Mail
 * wird bewusst NICHT uebergeben. Sie stuende sonst im Zugriffsprotokoll
 * jedes einzelnen Aufrufs — ein vermeidbarer Datenbestand.
 *
 * Genannt wird dagegen die ABSENDERADRESSE des Kontos: danach kann der
 * Empfaenger im Spamordner suchen. Sie ist ohnehin oeffentlich, sie steht
 * in jeder versendeten Mail.
 *
 * Oeffentlich, nur lesend, noindex. Fehler werden verschluckt — eine
 * Dankeseite darf nie mit einem Fehler enden.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\ArFormService;

class ArThanksController
{
    /** GET /api/v1/ar/danke/{id} */
    public function page(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $f  = $id > 0 ? ArFormService::live($id) : null;

        $accent = '#0891B2';
        $intro  = 'Fast geschafft — jetzt fehlt nur noch deine Bestätigung.';

        if ($f) {
            $p = ArFormService::present($f, true);
            $d = is_array($p['design'] ?? null) ? $p['design'] : [];
            $s = is_array($p['settings'] ?? null) ? $p['settings'] : [];
            $accent = $this->color((string)($d['accent'] ?? ''), $accent);
            $t = trim((string)($s['success_text'] ?? ''));
            if ($t !== '') $intro = $t;
        }

        $from = $f ? $this->sender((int)($f->webapp_id ?? 0)) : '';

        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');
        header('Cache-Control: no-store');
        echo $this->html($accent, $intro, $from);
    }

    // ────────────────────────────────────────────── intern

    /** Absenderadresse des Kontos — als Suchbegriff fuer den Spamordner. */
    private function sender(int $wid): string
    {
        if ($wid <= 0) return '';
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT from_local, sending_domain FROM autoresponder_accounts
                  WHERE webapp_id = ? AND status = 'active' LIMIT 1",
                [$wid]
            );
            if (!$r) return '';
            $local = trim((string)($r->from_local ?? '')) ?: 'kontakt';
            $dom   = trim((string)($r->sending_domain ?? ''));
            return $dom !== '' ? $local . '@' . $dom : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Eine Spalte, grosse Schrift, keine Abhaengigkeiten. Die Seite wird zu
     * ueber 80 % auf dem Handy geoeffnet — direkt aus dem Formular heraus.
     */
    private function html(string $accent, string $intro, string $from): string
    {
        $a = $this->e($accent);
        $steps = [
            ['E-Mail-Postfach öffnen',
             'Wir haben dir gerade eine Nachricht mit dem Bestätigungslink geschickt.'],
            ['Auch in Spam und Werbung schauen',
             'Die erste Mail landet dort besonders oft. '
             . ($from !== ''
                ? 'Suche nach dem Absender <strong>' . $this->e($from) . '</strong>.'
                : 'Suche nach dem Betreff „Bitte bestätige deine Anmeldung“.')],
            ['Auf den Bestätigungslink klicken',
             'Erst danach bist du eingetragen — ohne Klick bekommst du nichts von uns.'],
        ];

        $list = '';
        $n = 0;
        foreach ($steps as $s) {
            $n++;
            $list .= '<li style="display:flex;gap:12px;align-items:flex-start;margin:0 0 16px">'
                . '<span style="flex:0 0 26px;width:26px;height:26px;border-radius:50%;'
                . 'background:' . $a . ';color:#fff;font-size:13px;font-weight:700;'
                . 'display:flex;align-items:center;justify-content:center;margin-top:1px">'
                . $n . '</span><span><strong style="display:block;font-size:15px;'
                . 'line-height:1.4;margin:0 0 3px">' . $this->e($s[0]) . '</strong>'
                . '<span style="font-size:13.5px;line-height:1.6;color:#475569">'
                . $s[1] . '</span></span></li>';
        }

        return '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex">'
            . '<title>Fast geschafft — bitte E-Mail bestätigen</title></head>'
            . '<body style="margin:0;padding:18px;background:#f1f5f9;color:#0f172a;'
            . 'font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;'
            . '-webkit-text-size-adjust:100%">'
            . '<main style="max-width:440px;margin:0 auto;background:#fff;'
            . 'border:1px solid #e2e8f0;border-radius:16px;padding:24px 20px;'
            . 'box-shadow:0 8px 28px rgba(15,23,42,.08);box-sizing:border-box">'
            . '<div style="width:52px;height:52px;border-radius:50%;background:' . $a . '18;'
            . 'display:flex;align-items:center;justify-content:center;margin:0 auto 14px">'
            . '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="' . $a . '" '
            . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<rect x="2" y="4" width="20" height="16" rx="2"></rect>'
            . '<path d="m22 7-10 6L2 7"></path></svg></div>'
            . '<h1 style="font-size:20px;line-height:1.3;font-weight:800;margin:0 0 8px;'
            . 'text-align:center">Fast geschafft!</h1>'
            . '<p style="font-size:14.5px;line-height:1.6;color:#475569;margin:0 0 20px;'
            . 'text-align:center">' . $this->e($intro) . '</p>'
            . '<ul style="list-style:none;margin:0;padding:0">' . $list . '</ul>'
            . '<p style="font-size:12.5px;line-height:1.6;color:#64748b;margin:18px 0 0;'
            . 'padding-top:14px;border-top:1px solid #e2e8f0">'
            . 'Keine Mail erhalten? Prüfe die Schreibweise deiner Adresse und trage dich '
            . 'einfach erneut ein. Der Link ist 14 Tage gültig.</p>'
            . '</main></body></html>';
    }

    private function color(string $v, string $def): string
    {
        $v = strtoupper(trim($v));
        return preg_match('/^#[0-9A-F]{6}$/', $v) ? $v : $def;
    }

    private function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }
}
