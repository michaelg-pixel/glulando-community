<?php
/**
 * ArFormRenderController v1.6 (25.09.2026)
 *
 * v1.6: LANDINGPAGE. Quiz-Seiten laufen zusaetzlich unter der Kurz-URL
 *       /q/{slug} (Dispatch in public/index.php v3.56) und bekommen einen
 *       Footer mit Meta-Hinweis, Impressum, Datenschutz, Teilnahme-
 *       bedingungen und Cookie-Einstellungen. /q/{slug}/teilnahme liefert
 *       die erzeugten Teilnahmebedingungen. Titel, Beschreibung und
 *       Vorschaubild (og:) kommen aus dem Quiz-Start.
 *
 * v1.5: QUIZ-MODUS. Ist am Formular ein Quiz aktiv (ar_forms.quiz), wird
 *       statt des schlichten Formulars ein Schritt-fuer-Schritt-Quiz
 *       ausgeliefert (ArQuizService::html); das Formular selbst steckt im
 *       letzten Schritt. Die Antworten gehen als `quiz` mit, dazu `t`
 *       (Zeit bis zum Absenden) fuer die Bot-Zeitfalle. Auf der eigenen
 *       Seite fuellt das Quiz den ganzen Bildschirm in der Themenfarbe.
 *       Doppeltipp-Sperre: waehrend des Uebergangs werden weitere Tipps
 *       ignoriert — sonst sprang ein schneller Doppeltipp eine Frage weiter.
 *
 * v1.4: META-ANBINDUNG.
 *       HERKUNFT: das Formular schickt `attr` mit — fbclid und UTM aus der
 *       Adresse der Seite, _fbc/_fbp aus den Cookies (falls ein Pixel sie
 *       gesetzt hat), die Seiten-URL und eine event_id. Das gilt fuer
 *       Einbettung UND eigene Seite. Ausgewertet in ArMetaService.
 *       EINWILLIGUNG: `mc` (Marketing-Consent) ist nur 1, wenn
 *         - auf der eigenen Formularseite der Banner akzeptiert wurde, oder
 *         - die einbettende Seite window.glfMarketingConsent = true setzt
 *           (ihr eigenes Consent-Tool weiss, ob der Besucher zugestimmt hat).
 *       Ohne Einwilligung geht nichts an Meta.
 *       PIXEL IM BROWSER nur auf der eigenen Seite und erst nach Klick auf
 *       "Akzeptieren". Auf fremden Seiten laedt das Formular nie einen
 *       Pixel — das ist Sache der einbettenden Seite.
 *       Beide Knoepfe des Banners sind gleich gross und gleich gestaltet:
 *       ein versteckter "Ablehnen"-Link waere keine freiwillige Einwilligung.
 * v1.3: Einstellung "Spalten" wirkt (siehe member-ar-form-view.js isHalf).
 * v1.2: Das Formular schickt seine eigene Nummer als `form_id` mit.
 * v1.1: Weiterleitung auf die interne Dankeseite (/api/v1/ar/danke/{id}).
 * v1.0: Liefert die im Editor gebauten Anmeldeformulare nach draussen.
 *
 * DREI WEGE, EIN AUFBAU:
 *   GET /api/v1/ar/f/{id}      → JavaScript-Einbettung fuer fremde Seiten
 *   GET /api/v1/ar/form/{id}   → eigenstaendige Seite zum Verlinken
 *   GET /q/{slug}              → Quiz-Landingpage (Kurz-URL)
 *
 * DIE ANMELDUNG SELBST NIMMT ArOptinController ENTGEGEN.
 * Nur lesend, kein Auth — die Formulare stehen auf oeffentlichen Seiten.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\ArFormService;
use Glulando\Services\ArQuizService;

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
        header('Cache-Control: public, max-age=300');

        $f = $id > 0 ? ArFormService::live($id) : null;
        if (!$f) {
            echo '/* glulando: Formular nicht verfuegbar */';
            return;
        }
        ArFormService::countUp($id, 'view');
        echo $this->js($id, $f, false);
    }

    /** GET /api/v1/ar/form/{id} — eigenstaendige Seite. */
    public function page(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $f  = $id > 0 ? ArFormService::live($id) : null;
        if (!$f) { $this->gone(); return; }
        $this->render($f);
    }

    /** /q/{slug} — Quiz-Landingpage (Dispatch in public/index.php). */
    public function quizPage(string $slug): void
    {
        $f = $this->bySlug($slug);
        if (!$f || !$this->quiz($f)) { $this->gone(); return; }
        $this->render($f);
    }

    /** /q/{slug}/teilnahme — erzeugte Teilnahmebedingungen. */
    public function quizTerms(string $slug): void
    {
        $f = $this->bySlug($slug);
        $q = $f ? ArQuizService::decode($f->quiz ?? null) : null;
        if (!$f || !$q || (int)($q['legal']['raffle_id'] ?? 0) <= 0) { $this->gone(); return; }
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');
        echo ArQuizService::termsPage($f, $q);
    }

    private function bySlug(string $slug): ?object
    {
        if (!preg_match('~^[a-z0-9][a-z0-9-]{1,62}[a-z0-9]$~', $slug)) return null;
        try {
            return Database::getInstance()->queryOne(
                "SELECT * FROM ar_forms WHERE quiz_slug = ? AND status = 'live' LIMIT 1", [$slug]
            ) ?: null;
        } catch (\Throwable $e) {
            error_log('[ArFormRender] bySlug: ' . $e->getMessage());
            return null;
        }
    }

    private function gone(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex">'
            . '<title>Nicht verf&uuml;gbar</title><p style="font:15px/1.6 sans-serif;padding:30px">'
            . 'Diese Seite ist nicht mehr verf&uuml;gbar.</p>';
    }

    /** Eigene Seite fuer ein Formular — mit Quiz randlos, Footer und Einwilligung. */
    private function render(object $f): void
    {
        $id = (int)$f->id;
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');
        ArFormService::countUp($id, 'view');

        $pixel = $this->pixelId($id, (int)($f->webapp_id ?? 0));
        $quiz  = $this->quiz($f);
        $e = static function (string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); };

        // Quiz: randlos in der Themenfarbe, sonst die bisherige graue Buehne.
        $body = $quiz
            ? 'margin:0;padding:0;background:' . ArQuizService::pageBackground($quiz)
            : 'margin:0;padding:22px;background:#f1f5f9;display:flex;justify-content:center';

        $title = $quiz ? $quiz['intro']['title'] : (string)$f->name;
        $head  = '<title>' . $e($title) . '</title>';
        if ($quiz) {
            $head .= '<meta property="og:title" content="' . $e($title) . '">';
            if ($quiz['intro']['text'] !== '') {
                $head .= '<meta name="description" content="' . $e($quiz['intro']['text']) . '">'
                    . '<meta property="og:description" content="' . $e($quiz['intro']['text']) . '">';
            }
            if ($quiz['intro']['image'] !== '') {
                $head .= '<meta property="og:image" content="' . $e($quiz['intro']['image']) . '">';
            }
            $url = ArQuizService::publicUrl($quiz);
            if ($url !== '') $head .= '<meta property="og:url" content="' . $e($url) . '">';
        }

        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
            . '<meta name="robots" content="noindex">' . $head . '</head>'
            . '<body style="' . $body . ';font-family:-apple-system,BlinkMacSystemFont,'
            . '\'Segoe UI\',sans-serif">'
            . '<div id="glf-' . $id . '" style="width:100%"></div>'
            . ($quiz ? ArQuizService::footer($quiz, $pixel !== '') : '')
            . ($pixel !== '' ? $this->consent($pixel, !$quiz) : '')
            . '<script>' . $this->js($id, $f, true) . '</script></body></html>';
    }

    /** GET /api/v1/ar/f/{id}/hit — zaehlt eine erfolgreiche Anmeldung. */
    public function hit(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id > 0) ArFormService::countUp($id, 'submit');
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        echo '{"ok":true}';
    }

    /** Aktives Quiz des Formulars oder null. */
    private function quiz(object $f): ?array
    {
        $q = ArQuizService::decode($f->quiz ?? null);
        return ($q && !empty($q['enabled'])) ? $q : null;
    }

    // ────────────────────────────────────────────── Pixel und Einwilligung

    /** Pixel-ID des Formulars — nur gueltige Ziffernfolgen, nur eigener Mandant. */
    private function pixelId(int $id, int $wid): string
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT meta_pixel_id FROM ar_forms WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]
            );
            $p = $r ? (string)($r->meta_pixel_id ?? '') : '';
            return preg_match('~^\d{10,20}$~', $p) ? $p : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Banner und Pixel-Lader fuer die eigene Seite.
     *
     * Die Entscheidung liegt in localStorage (glf_mc = 1|0) auf glulando.de —
     * dieselbe Stelle liest die Bestaetigungsseite, bevor sie den Lead im
     * Browser meldet. Vor der Entscheidung wird NICHTS von Meta geladen.
     *
     * @param bool $ownLink Link "Cookie-Einstellungen" selbst setzen (ohne Quiz-Footer).
     */
    private function consent(string $pixel, bool $ownLink = true): string
    {
        $f = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $btn = 'flex:1;padding:11px;border-radius:9px;font-weight:700;font-size:14px;font-family:inherit;cursor:pointer;'
             . 'border:1px solid #0f172a;background:#fff;color:#0f172a';
        return '<div id="glf-cb" style="display:none;position:fixed;left:12px;right:12px;bottom:12px;'
            . 'z-index:99;max-width:520px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;'
            . 'border-radius:14px;padding:16px;box-shadow:0 10px 30px rgba(15,23,42,.18);'
            . 'font-size:13px;line-height:1.55;color:#334155">'
            . '<b style="display:block;font-size:14px;color:#0f172a;margin-bottom:6px">Cookies f&uuml;r Werbung?</b>'
            . 'Mit deiner Zustimmung nutzen wir das Meta-Pixel, um den Erfolg unserer Werbung auf '
            . 'Facebook und Instagram zu messen. Dabei werden Daten an Meta Platforms Ireland '
            . 'übermittelt. Ohne Zustimmung funktioniert die Seite genauso. Widerruf jederzeit '
            . '&uuml;ber den Link unten.'
            . '<div style="display:flex;gap:8px;margin-top:12px">'
            . '<button type="button" data-glf-cb="0" style="' . $btn . '">Ablehnen</button>'
            . '<button type="button" data-glf-cb="1" style="' . $btn . '">Akzeptieren</button>'
            . '</div></div>'
            . ($ownLink ? '<p style="position:fixed;bottom:4px;left:0;right:0;text-align:center;margin:0;font-size:11px">'
                . '<a href="#" id="glf-cb-open" style="color:#94a3b8">Cookie-Einstellungen</a></p>' : '')
            . '<script>(function(){var P=' . json_encode($pixel, $f) . ';'
            . 'function load(){if(window.fbq)return;'
            . '!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?'
            . 'n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;'
            . 'n.push=n;n.loaded=!0;n.version="2.0";n.queue=[];t=b.createElement(e);t.async=!0;'
            . 't.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}'
            . '(window,document,"script","https://connect.facebook.net/en_US/fbevents.js");'
            . 'fbq("init",P);fbq("track","PageView");}'
            . 'var cb=document.getElementById("glf-cb"),v=null;'
            . 'try{v=localStorage.getItem("glf_mc");}catch(e){}'
            . 'if(v==="1"){window.glfMarketingConsent=true;load();}else if(v!=="0"){cb.style.display="block";}'
            . 'cb.addEventListener("click",function(e){var b=e.target.closest?e.target.closest("[data-glf-cb]"):null;'
            . 'if(!b)return;var ok=b.getAttribute("data-glf-cb")==="1";'
            . 'try{localStorage.setItem("glf_mc",ok?"1":"0");}catch(x){}'
            . 'cb.style.display="none";window.glfMarketingConsent=ok;if(ok)load();});'
            . 'var op=document.getElementById("glf-cb-open");if(op)op.addEventListener("click",function(e){'
            . 'e.preventDefault();cb.style.display="block";'
            // Widerruf: bereits geladener Pixel bleibt bis zum Neuladen aktiv —
            // deshalb nach einem "Ablehnen" die Seite neu laden.
            . 'cb.setAttribute("data-reload","1");});'
            . 'cb.addEventListener("click",function(e){var b=e.target.closest?e.target.closest("[data-glf-cb=\'0\']"):null;'
            . 'if(b&&cb.getAttribute("data-reload")==="1"&&window.fbq){location.reload();}});'
            . '})();</script>';
    }

    // ────────────────────────────────────────────── Erzeugung

    private function js(int $id, object $f, bool $page): string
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

        $form = $this->html($id, $p);
        $quiz = $this->quiz($f);
        $h    = $quiz ? ArQuizService::html($id, $quiz, $form, $page) : $form;

        return '(function(){var C=' . json_encode($cfg, $flags) . ','
            . 'H=' . json_encode($h, $flags) . ';' . self::RUNTIME . '})();';
    }

    /**
     * Der Ablauf im Browser des Besuchers. Bewusst ohne Abhaengigkeiten und
     * ohne modernes Sprachniveau — der Code laeuft auf fremden Seiten.
     *
     * attr (v1.4): fbclid/UTM aus der Adresse, _fbc/_fbp aus Cookies,
     * Seiten-URL ohne Fragment, event_id, Einwilligung (mc).
     * quiz/t (v1.5): Antworten {frage: antwort} und Zeit bis zum Absenden.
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
var T0=Date.now(),QA={},Q=m.querySelector('[data-glq]');
if(Q){(function(){
 var S=Q.querySelectorAll('[data-glq-step]'),cur=0,lock=false,bar=Q.querySelector('.glq-bar i');
 function show(i){if(i<0||i>=S.length){return;}
  S[cur].classList.remove('on');cur=i;S[cur].classList.add('on');
  if(bar){bar.style.width=Math.round(cur/(S.length-1)*100)+'%';}
  var r=Q.getBoundingClientRect();if(r.top<0){try{Q.scrollIntoView({behavior:'smooth',block:'start'});}catch(x){Q.scrollIntoView();}}
  if(cur===S.length-1&&!('ontouchstart' in window)){var em=Q.querySelector('input[type="email"]');
   if(em){setTimeout(function(){try{em.focus({preventScroll:true});}catch(x){}},350);}}}
 Q.addEventListener('click',function(e){var t=e.target;if(!t||!t.closest){return;}
  var a=t.closest('[data-a]');
  if(a){if(lock){return;}var s=a.closest('[data-q]');if(!s){return;}
   QA[s.getAttribute('data-q')]=a.getAttribute('data-a');
   var bs=s.querySelectorAll('[data-a]');for(var k=0;k<bs.length;k++){bs[k].classList.remove('sel');}
   a.classList.add('sel');lock=true;setTimeout(function(){lock=false;show(cur+1);},220);return;}
  if(t.closest('[data-glq-next]')){show(cur+1);return;}
  if(t.closest('[data-glq-back]')){show(cur-1);}});
})();}
function qp(k){var r=new RegExp('[?&]'+k+'=([^&#]*)').exec(location.search);
 if(!r){return '';}try{return decodeURIComponent(r[1].replace(/\+/g,' '));}catch(x){return '';}}
function ck(k){var r=new RegExp('(?:^|; )'+k+'=([^;]*)').exec(document.cookie);return r?r[1]:'';}
function uid(){var c=window.crypto||window.msCrypto,a=new Uint8Array(16),i,h='';
 if(c&&c.getRandomValues){c.getRandomValues(a);}else{for(i=0;i<16;i++){a[i]=Math.floor(Math.random()*256);}}
 a[6]=(a[6]&15)|64;a[8]=(a[8]&63)|128;
 for(i=0;i<16;i++){h+=(a[i]+256).toString(16).slice(1);if(i===3||i===5||i===7||i===9){h+='-';}}
 return h;}
var FB=qp('fbclid');
if(FB){try{sessionStorage.setItem('glf_fbclid',FB);}catch(x){}}
else{try{FB=sessionStorage.getItem('glf_fbclid')||'';}catch(x){}}
fo.addEventListener('submit',function(e){
 e.preventDefault();
 var eid=uid();
 var body={website:'',tag:C.tag,form_id:C.id,source:location.hostname},meta={};
 body.attr={fbclid:FB,fbc:ck('_fbc'),fbp:ck('_fbp'),
  utm_source:qp('utm_source'),utm_medium:qp('utm_medium'),utm_campaign:qp('utm_campaign'),
  utm_content:qp('utm_content'),utm_term:qp('utm_term'),
  url:location.href.split('#')[0].slice(0,500),eid:eid,mc:window.glfMarketingConsent===true?1:0};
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
 body.quiz=QA;body.t=Date.now()-T0;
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
  try{if(window.fbq&&window.glfMarketingConsent===true){
   window.fbq('trackCustom','OptinSubmit',{form_id:C.id});}}catch(x){}
  fo.reset();
  say((j&&j.message)||C.okt);
  var go=C.red||C.thx;
  if(go){setTimeout(function(){location.href=go;},250);}})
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

    private function isHalf(string $type, string $width, int $cols): bool
    {
        if (!in_array($type, self::PAIRABLE, true)) return false;
        if ($width === 'half') return true;
        return $cols === 2;
    }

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
