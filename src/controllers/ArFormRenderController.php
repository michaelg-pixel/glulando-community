<?php
/**
 * ArFormRenderController v1.3 (27.08.2026)
 *
 * v1.3: DIE EINSTELLUNG "SPALTEN" HATTE KEINE WIRKUNG. Der Editor bot
 *       "1 Spalte / 2 Spalten" an, `design.columns` wurde beim Ausliefern
 *       aber nie gelesen — die Breite entschied allein `width` je Feld.
 *       Jetzt gilt: bei zwei Spalten stehen Eingabefelder paarweise
 *       nebeneinander. Ueberschrift, Textabsatz, Bild, Trennlinie,
 *       Abstand, mehrzeilige Felder und Haekchen bleiben ganzzeilig —
 *       nebeneinander wirken sie auf dem Telefon zerrissen. Eine
 *       ausdrueckliche halbe Breite am Feld gilt weiterhin auch bei einer
 *       Spalte.
 *       DIESELBE REGEL STEHT IN member-ar-form-view.js (isHalf). Weichen
 *       beide auseinander, luegt die Vorschau — und ein Editor, dessen
 *       Vorschau luegt, ist schlimmer als keiner.
 * v1.2: Das Formular schickt seine eigene Nummer als `form_id` mit. Damit
 *       kann eine Kampagne mit dem Startelement "Anmeldung bestaetigt" an
 *       GENAU dieses Formular gebunden werden. Ohne die Nummer startete
 *       jede solche Kampagne fuer jede Anmeldung des Mandanten — wer zwei
 *       Freebies betreibt, verschickte beide Abfolgen an jeden Kontakt.
 *       Gespeichert wird sie in `contacts.source_detail` als `form:{id}`
 *       (ArOptinController v1.3).
 * v1.1: + Weiterleitung auf die interne Dankeseite (/api/v1/ar/danke/{id}).
 *       Bisher blieb der Besucher nach dem Absenden auf der fremden Seite
 *       und sah eine Zeile Text — der entscheidende Hinweis auf den SPAM-
 *       Ordner fehlte, und ohne Klick auf den Bestaetigungslink bleibt der
 *       Kontakt `pending` (§ 7 UWG: kein Versand ohne Nachweis).
 *       Eine eigene Ziel-Adresse im Formular (`redirect_url`) hat weiterhin
 *       Vorrang — wer eine eigene Dankeseite gebaut hat, behaelt sie.
 *       FIX dabei: Weiterleitung und Zaehlung liefen frueher AUCH bei einer
 *       abgelehnten Anmeldung (z. B. ungueltige Adresse, 422). Der Besucher
 *       landete auf der Dankeseite, ohne eingetragen zu sein. Jetzt zaehlt
 *       und leitet nur, was der Server bestaetigt hat.
 * v1.0: Liefert die im Editor gebauten Anmeldeformulare nach draussen.
 *
 * ZWEI WEGE, EIN AUFBAU:
 *   GET /api/v1/ar/f/{id}      → JavaScript-Einbettung fuer fremde Seiten
 *   GET /api/v1/ar/form/{id}   → eigenstaendige Seite zum Verlinken
 * Beide erzeugen dasselbe Markup aus derselben Definition. Eine zweite
 * Darstellung waere eine zweite Wahrheit.
 *
 * WARUM JS-EINBETTUNG UND KEIN IFRAME: ein iframe kann seine Hoehe nicht
 * melden, schneidet lange Formulare ab und erbt weder Schrift noch Breite
 * der Zielseite. Der eingefuegte Block passt sich dagegen an.
 *
 * DIE ANMELDUNG SELBST NIMMT ArOptinController ENTGEGEN (/api/v1/ar/optin/
 * {webappId}) — samt Double-Opt-in, Sperrliste und Kontingent. Hier wird
 * nichts davon nachgebaut; dieser Controller zeigt nur an.
 *
 * ALLES UNTER /api/v1/: nur dieser Praefix wird in index.php zuverlaessig
 * an den Router gegeben (siehe routes-space-webhook.php v2.0).
 *
 * Nur lesend, kein Auth — die Formulare stehen auf oeffentlichen Seiten.
 */

namespace Glulando\Controllers;

use Glulando\Services\ArFormService;

class ArFormRenderController
{
    /** Feldarten, die sich paarweise nebeneinander vertragen. */
    private const PAIRABLE = ['text', 'email', 'tel', 'url', 'date', 'select'];

    /** GET /api/v1/ar/f/{id} — JavaScript-Einbettung. */
    public function script(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        header('Content-Type: application/javascript; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        // Kurz zwischenspeichern: Aenderungen im Editor sollen zeitnah
        // ankommen, aber jeder Seitenaufruf muss nicht die Datenbank fragen.
        header('Cache-Control: public, max-age=300');

        $f = $id > 0 ? ArFormService::live($id) : null;
        if (!$f) {
            echo '/* glulando: Formular nicht verfuegbar */';
            return;
        }
        ArFormService::countUp($id, 'view');
        echo $this->js($id, $f);
    }

    /** GET /api/v1/ar/form/{id} — eigenstaendige Seite. */
    public function page(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $f  = $id > 0 ? ArFormService::live($id) : null;
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');

        if (!$f) {
            echo '<!doctype html><meta charset="utf-8"><title>Nicht verf&uuml;gbar</title>'
                . '<p style="font:15px/1.6 sans-serif;padding:30px">Dieses Formular ist '
                . 'nicht mehr verf&uuml;gbar.</p>';
            return;
        }
        ArFormService::countUp($id, 'view');

        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>'
            . htmlspecialchars((string)$f->name, ENT_QUOTES, 'UTF-8') . '</title></head>'
            . '<body style="margin:0;padding:22px;font-family:-apple-system,BlinkMacSystemFont,'
            . '\'Segoe UI\',sans-serif;background:#f1f5f9;display:flex;justify-content:center">'
            . '<div id="glf-' . $id . '" style="width:100%"></div>'
            . '<script>' . $this->js($id, $f) . '</script></body></html>';
    }

    /**
     * GET /api/v1/ar/f/{id}/hit — zaehlt eine erfolgreiche Anmeldung.
     *
     * Getrennt vom Optin-Endpunkt, damit dort nichts angefasst werden muss.
     * Eine Statistik darf keinen Versand blockieren: die Antwort ist immer
     * dieselbe, Fehler werden verschluckt.
     */
    public function hit(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id > 0) ArFormService::countUp($id, 'submit');
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        echo '{"ok":true}';
    }

    // ────────────────────────────────────────────── Erzeugung

    private function js(int $id, object $f): string
    {
        $p    = ArFormService::present($f, true);
        $wid  = (int)($f->webapp_id ?? 0);
        $base = rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/');
        $s    = is_array($p['settings'] ?? null) ? $p['settings'] : [];

        $cfg = [
            'id'  => $id,
            'url' => $base . '/api/v1/ar/optin/' . $wid,
            'hit' => $base . '/api/v1/ar/f/' . $id . '/hit',
            'thx' => $base . '/api/v1/ar/danke/' . $id,
            'tag' => (string)($s['tag'] ?? ''),
            'red' => (string)($s['redirect_url'] ?? ''),
            'okt' => (string)($s['success_text'] ?? 'Bitte bestätige den Link in deiner E-Mail.'),
        ];

        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;

        return '(function(){var C=' . json_encode($cfg, $flags) . ','
            . 'H=' . json_encode($this->html($id, $p), $flags) . ';' . self::RUNTIME . '})();';
    }

    /**
     * Der Ablauf im Browser des Besuchers. Bewusst ohne Abhaengigkeiten und
     * ohne modernes Sprachniveau — der Code laeuft auf fremden Seiten und
     * darf dort nichts voraussetzen.
     *
     * `form_id` ist die Nummer DIESES Formulars (C.id). Der Server prueft
     * sie gegen den Mandanten — sie ist ein Hinweis, keine Vollmacht.
     */
    private const RUNTIME = <<<'JS'
var m=document.getElementById('glf-'+C.id);
if(!m){m=document.createElement('div');
 var sc=document.currentScript;
 ((sc&&sc.parentNode)||document.body).appendChild(m);}
m.innerHTML=H;
var fo=m.querySelector('form');if(!fo){return;}
var ms=m.querySelector('[data-glf-msg]');
function say(t){if(ms){ms.textContent=t;}}
fo.addEventListener('submit',function(e){
 e.preventDefault();
 var body={website:'',tag:C.tag,form_id:C.id,source:location.hostname},meta={};
 var d=new FormData(fo);
 d.forEach(function(v,k){
  if(k==='website'){body.website=v;return;}
  if(k==='email'){body.email=v;return;}
  if(k==='name'){body.name=v;return;}
  if(k==='consent'){return;}
  meta[k]=(v==='on')?'Ja':v;
 });
 if(!body.name&&meta.first_name){
  body.name=meta.first_name+(meta.last_name?' '+meta.last_name:'');}
 body.meta=meta;
 var b=fo.querySelector('button[type="submit"]');
 if(b){b.disabled=true;}
 say('Wird gesendet\u2026');
 fetch(C.url,{method:'POST',headers:{'Content-Type':'application/json'},
  body:JSON.stringify(body)})
 .then(function(r){
  return r.json().catch(function(){return null;})
   .then(function(j){return {ok:r.ok,j:j};});})
 .then(function(res){
  var j=res.j;
  if(b){b.disabled=false;}
  if(!res.ok||(j&&j.success===false)){
   say((j&&j.message)||'Bitte pr\u00fcfe deine Eingaben.');return;}
  try{if(navigator.sendBeacon){navigator.sendBeacon(C.hit);}
   else{fetch(C.hit,{mode:'no-cors'});}}catch(x){}
  fo.reset();
  say((j&&j.message)||C.okt);
  var go=C.red||C.thx;
  if(go){location.href=go;}})
 .catch(function(){
  if(b){b.disabled=false;}
  say('Gerade nicht m\u00f6glich. Bitte sp\u00e4ter erneut.');});
});
JS;

    // ────────────────────────────────────────────── Markup

    private function html(int $id, array $p): string
    {
        $d = is_array($p['design'] ?? null) ? $p['design'] : [];
        $s = is_array($p['settings'] ?? null) ? $p['settings'] : [];

        $ac  = $this->color($d['accent'] ?? '', '#0891B2');
        $bg  = $this->color($d['background'] ?? '', '#FFFFFF');
        $tx  = $this->color($d['text'] ?? '', '#0F172A');
        $rad = max(0, min(28, (int)($d['radius'] ?? 12)));
        $w   = max(280, min(760, (int)($d['width'] ?? 460)));
        $sh  = !empty($d['shadow']) ? 'box-shadow:0 8px 28px rgba(15,23,42,.10);' : '';
        $cols = ((int)($d['columns'] ?? 1) === 2) ? 2 : 1;

        $body = '';
        foreach ((array)($p['fields'] ?? []) as $el) {
            if (is_array($el)) $body .= $this->element($el, $ac, $rad, $cols);
        }

        // Einwilligung und Knopf haengen fest am Ende: ein Formular ohne sie
        // waere weder absendbar noch rechtssicher.
        $priv = trim((string)($s['privacy_url'] ?? ''));
        $cons = $this->e((string)($s['consent_text'] ?? ''));
        if ($priv !== '') {
            $cons .= ' <a href="' . $this->e($priv) . '" target="_blank" rel="noopener" '
                . 'style="color:inherit">Datenschutz</a>';
        }

        $body .= '<label style="display:flex;gap:8px;align-items:flex-start;font-size:12px;'
            . 'line-height:1.55;margin:6px 0 12px;opacity:.9">'
            . '<input type="checkbox" name="consent" required style="margin-top:2px;flex:0 0 auto">'
            . '<span>' . $cons . '</span></label>';

        $body .= '<button type="submit" style="' . (empty($d['button_full']) ? '' : 'width:100%;')
            . 'background:' . $ac . ';color:#fff;border:0;font-family:inherit;font-size:15px;'
            . 'font-weight:700;padding:13px 20px;border-radius:' . $rad . 'px;cursor:pointer">'
            . $this->e((string)($d['button_text'] ?? 'Jetzt eintragen')) . '</button>';

        $body .= '<p data-glf-msg style="font-size:13px;line-height:1.6;margin:10px 0 0"></p>';

        // Honigfalle: nur automatische Ausfueller befuellen dieses Feld.
        $body .= '<input type="text" name="website" tabindex="-1" autocomplete="off" '
            . 'aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px">';

        return '<form style="position:relative;max-width:' . $w . 'px;margin:0 auto;'
            . 'background:' . $bg . ';color:' . $tx . ';padding:20px;border-radius:' . ($rad + 4) . 'px;'
            . $sh . 'box-sizing:border-box;text-align:left">' . $body . '</form>';
    }

    private function element(array $el, string $ac, int $rad, int $cols = 1): string
    {
        $t = (string)($el['type'] ?? '');

        if ($t === 'headline') {
            return '<p style="font-size:' . $this->px($el, 22) . 'px;font-weight:800;line-height:1.3;'
                . 'margin:0 0 8px">' . $this->e((string)($el['text'] ?? '')) . '</p>';
        }
        if ($t === 'text_block') {
            return '<p style="font-size:' . $this->px($el, 16) . 'px;line-height:1.6;margin:0 0 10px;'
                . 'opacity:.85">' . $this->e((string)($el['text'] ?? '')) . '</p>';
        }
        if ($t === 'divider') {
            return '<hr style="border:0;border-top:1px solid currentColor;opacity:.18;margin:12px 0">';
        }
        if ($t === 'spacer') {
            return '<div style="height:' . $this->px($el, 16) . 'px"></div>';
        }
        if ($t === 'image') {
            $u = trim((string)($el['url'] ?? ''));
            return $u === '' ? '' : '<img src="' . $this->e($u) . '" alt="" '
                . 'style="width:100%;border-radius:8px;display:block;margin:0 0 12px">';
        }

        $key = (string)($el['field'] ?? '');
        if ($key === '') return '';

        $lbl  = $this->e((string)($el['label'] ?? ''));
        $req  = !empty($el['required']) || $key === 'email';
        $ph   = $this->e((string)($el['placeholder'] ?? ''));
        $half = $this->isHalf($t, (string)($el['width'] ?? 'full'), $cols);

        $st = 'width:100%;box-sizing:border-box;padding:11px 12px;font-size:16px;'
            . 'font-family:inherit;border:1px solid #CBD5E1;border-radius:' . $rad . 'px;'
            . 'background:#fff;color:#0f172a';

        if ($t === 'checkbox') {
            $in = '<label style="display:flex;gap:8px;align-items:flex-start;font-size:12.5px;'
                . 'line-height:1.55;margin:0 0 10px">'
                . '<input type="checkbox" name="' . $this->e($key) . '"' . ($req ? ' required' : '')
                . ' style="margin-top:2px;flex:0 0 auto"><span>' . $lbl . '</span></label>';
            return $this->wrap($in, $half);
        }

        $head = '<label style="display:block;font-size:12.5px;font-weight:600;margin:0 0 5px">'
            . $lbl . ($req ? ' <span style="color:#DC2626">*</span>' : '') . '</label>';

        if ($t === 'textarea') {
            $in = '<textarea name="' . $this->e($key) . '" rows="3" placeholder="' . $ph . '"'
                . ($req ? ' required' : '') . ' style="' . $st . ';resize:vertical"></textarea>';
        } elseif ($t === 'select') {
            $o = '<option value="">Bitte wählen</option>';
            foreach (array_slice((array)($el['options'] ?? []), 0, 12) as $x) {
                $x = $this->e((string)$x);
                $o .= '<option value="' . $x . '">' . $x . '</option>';
            }
            $in = '<select name="' . $this->e($key) . '"' . ($req ? ' required' : '')
                . ' style="' . $st . '">' . $o . '</select>';
        } else {
            $it = in_array($t, ['email', 'tel', 'url', 'date'], true) ? $t : 'text';
            $in = '<input type="' . $it . '" name="' . $this->e($key) . '" placeholder="' . $ph . '"'
                . ($req ? ' required' : '') . ' style="' . $st . ';border-color:' . $ac . '55">';
        }

        return $this->wrap($head . $in . '<div style="height:10px"></div>', $half);
    }

    /**
     * Halbe Breite? Ausdrueckliche Feldbreite zuerst, sonst entscheidet die
     * Spalteneinstellung. Mehrzeilige Felder und Haekchen bleiben immer
     * ganzzeilig. Gleiche Regel wie member-ar-form-view.js::isHalf.
     */
    private function isHalf(string $type, string $width, int $cols): bool
    {
        if (!in_array($type, self::PAIRABLE, true)) return false;
        if ($width === 'half') return true;
        return $cols === 2;
    }

    /** Halbe Breite ohne Flexbox — inline-block ueberlebt fremdes CSS besser. */
    private function wrap(string $in, bool $half): string
    {
        return $half
            ? '<div style="display:inline-block;width:calc(50% - 4px);vertical-align:top;'
                . 'padding-right:4px;box-sizing:border-box">' . $in . '</div>'
            : '<div>' . $in . '</div>';
    }

    private function px(array $el, int $def): int
    {
        return max(4, min(80, (int)($el['size'] ?? $def)));
    }

    private function color($v, string $def): string
    {
        $v = strtoupper(trim((string)$v));
        return preg_match('/^#[0-9A-F]{6}$/', $v) ? $v : $def;
    }

    private function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }
}
