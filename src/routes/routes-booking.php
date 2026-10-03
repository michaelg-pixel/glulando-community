<?php
/**
 * routes-booking.php — Terminbuchung (Calendly-Clone) v1.9
 * v1.9: Datenschutz Abschnitt 6: Absatz zum erweiterten Abgleich entfernt (war im
 *       Pixel-Code nie umgesetzt, es gehen keine Formulardaten an Meta). Neuer Absatz
 *       zur eingebetteten Buchung (kein Pixel/Cookie im iframe, Einbetter misst selbst).
 * v1.8: Embed-Modus /termin/{slug}?embed=1 fuer das iframe aus booking-embed.js
 *       (Einbindung auf fremden Webseiten). Transparenter Hintergrund, kein
 *       eigener Pixel/Einwilligungsbanner (die Conversion feuert die
 *       einbettende Seite per postMessage mit ihrem eigenen Pixel),
 *       CSP frame-ancestors *, laedt booking-embed-frame.js (Auto-Hoehe +
 *       Buchungsmeldung). Normale Seite unveraendert.
 * v1.7: Datenschutz: erweiterter Abgleich (gehashte E-Mail/Telefon an Meta, nur mit
 *       Einwilligung) in Abschnitt 6 beschrieben; Abschnitte 3 und 4 widersprechen
 *       bei aktivem Pixel nicht mehr der Uebermittlung an Meta.
 * v1.6: Meta-Pixel erst nach Einwilligung. Die Shell liefert nur noch die
 *       Konfiguration plus Einwilligungsbanner (Akzeptieren/Ablehnen); das
 *       Meta-Snippet laedt erst nach Klick auf "Akzeptieren". Wahl pro Pixel-ID
 *       im Browser gespeichert, Widerruf ueber "Cookie-Einstellungen" im Footer.
 *       Datenschutz-Abschnitt 6 nennt den Widerrufsweg. JS-Cache-Bust booking-pixel v=2.
 * v1.5: + Meta-Pixel (Facebook) optional pro Community. Basis-Snippet + PageView
 *       werden nur ausgeliefert, wenn eine Pixel-ID hinterlegt ist; das
 *       Conversion-Event feuert booking-pixel.js auf der Bestaetigungsseite.
 *       Datenschutz-Abschnitt 6 passt sich automatisch an (Pixel aktiv/inaktiv).
 *       + Admin-Routen /api/v1/admin/booking/pixel [GET|POST].
 * v1.4: + EIGENE Datenschutzseite des Buchungstools unter
 *       /termin/{slug}?legal=datenschutz — unabhaengig von der Community-
 *       Datenschutzerklaerung, damit das Tool auch ausserhalb der Community
 *       genutzt werden kann. Inhalt wird pro Termin-Typ gerendert (Video-
 *       Dienst haengt an location_type). Footer: Impressum + diese Seite,
 *       AGB-Link entfernt (Plattform-AGB gelten fuer die Buchung nicht).
 *       Query-Parameter statt Unterpfad, weil index.php nur
 *       ^/termin/[a-z0-9-]*$ dispatcht. JS-Cache-Bust v=5.
 * v1.3: + Rechts-Footer + CSS fuer die DSGVO-Checkbox (.bk-consent).
 * v1.2: JS-Cache-Bust v=3 (booking-public v1.3: Custom-Fragen im Formular).
 * v1.1: FIX Layout — Skeleton als inneres Element statt Klasse auf #bk-app.
 *
 * Public:
 *   GET  /termin/{slug}                          — Buchungsseite (HTML-Shell, mobil-first)
 *   GET  /termin/{slug}?embed=1                  — Embed-Modus fuer iframe (v1.8)
 *   GET  /termin/{slug}?legal=datenschutz        — Datenschutz der Buchungsseite
 *   GET  /api/v1/booking/public/{slug}           — Konfig (inkl. questions)
 *   GET  /api/v1/booking/public/{slug}/slots     — freie Slots (?month=YYYY-MM)
 *   POST /api/v1/booking/public/{slug}/book      — buchen (inkl. answers[])
 *   GET  /api/v1/booking/cancel/{token}          — Gast-Storno
 *
 * Admin (Auth):
 *   /api/v1/admin/booking/event-types [GET|POST]
 *   /api/v1/admin/booking/event-types/{id} [PATCH|DELETE]
 *   /api/v1/admin/booking/appointments [GET]
 *   /api/v1/admin/booking/appointments/{id}/cancel [POST]
 *   /api/v1/admin/booking/pixel [GET|POST]
 */

use Glulando\Controllers\BookingController;
use Glulando\Controllers\BookingPixelController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {

    // ─── Gemeinsames Seiten-CSS (Buchungsseite + Datenschutzseite) ───
    $bkCss = ':root{--p:#6366f1}*{box-sizing:border-box;margin:0;padding:0}'
       . 'body{font-family:system-ui,-apple-system,sans-serif;background:#f1f5f9;color:#1e293b;min-height:100vh}'
       . '.bk-wrap{max-width:520px;margin:0 auto;padding:16px}'
       . '.bk-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px;margin-top:16px;box-shadow:0 1px 3px rgba(0,0,0,.05)}'
       . '.bk-head{text-align:center;padding-top:20px}.bk-head img{max-height:44px;border-radius:8px}'
       . '.bk-title{font-size:20px;font-weight:700;margin-top:10px}.bk-sub{font-size:13px;color:#64748b;margin-top:6px;line-height:1.5}'
       . '.bk-meta{display:flex;gap:12px;justify-content:center;margin-top:10px;font-size:12.5px;color:#475569;flex-wrap:wrap}'
       . '.bk-cal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}'
       . '.bk-cal-head b{font-size:15px}'
       . '.bk-nav{width:36px;height:36px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;font-size:16px;cursor:pointer}'
       . '.bk-nav:disabled{opacity:.35;cursor:default}'
       . '.bk-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:4px;text-align:center}'
       . '.bk-dow{font-size:11px;color:#94a3b8;font-weight:600;padding:4px 0}'
       . '.bk-day{aspect-ratio:1;border:none;border-radius:10px;background:transparent;font-size:14px;cursor:default;color:#cbd5e1}'
       . '.bk-day.on{background:#eef2ff;color:var(--p);font-weight:700;cursor:pointer}'
       . '.bk-day.on:hover{background:var(--p);color:#fff}'
       . '.bk-day.sel{background:var(--p);color:#fff;font-weight:700}'
       . '.bk-slots{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:14px}'
       . '.bk-slot{padding:11px 4px;border:1.5px solid var(--p);border-radius:10px;background:#fff;color:var(--p);font-weight:600;font-size:13.5px;cursor:pointer}'
       . '.bk-slot:hover,.bk-slot.sel{background:var(--p);color:#fff}'
       . '.bk-lbl{font-size:12.5px;font-weight:600;margin:12px 0 4px;display:block}'
       . '.bk-in{width:100%;padding:12px;border:1px solid #e2e8f0;border-radius:10px;font-size:15px;font-family:inherit}'
       . '.bk-consent{display:flex;align-items:flex-start;gap:10px;margin-top:16px;padding:11px 12px;border:1px solid #e2e8f0;border-radius:10px;font-size:12.5px;line-height:1.5;color:#475569;cursor:pointer;transition:border-color .2s,background .2s}'
       . '.bk-consent input{width:18px;height:18px;flex-shrink:0;margin-top:1px;accent-color:var(--p);cursor:pointer}'
       . '.bk-consent a{color:var(--p)}'
       . '.bk-consent.bad{border-color:#dc2626;background:rgba(220,38,38,.05)}'
       . '.bk-btn{width:100%;padding:14px;margin-top:16px;border:none;border-radius:12px;background:var(--p);color:#fff;font-size:15px;font-weight:700;cursor:pointer}'
       . '.bk-btn:disabled{opacity:.5;cursor:default}'
       . '.bk-back{background:none;border:none;color:#64748b;font-size:13px;cursor:pointer;padding:6px 0;margin-bottom:6px}'
       . '.bk-err{color:#dc2626;font-size:13px;margin-top:10px;text-align:center}'
       . '.bk-ok{text-align:center;padding:12px 0}.bk-ok .big{font-size:44px}'
       . '.bk-meet{display:inline-block;margin-top:14px;padding:12px 18px;background:var(--p);color:#fff;border-radius:12px;text-decoration:none;font-weight:700;font-size:14px}'
       . '.bk-ics{display:inline-block;margin-top:10px;color:var(--p);font-size:13px;text-decoration:underline;cursor:pointer}'
       . '.bk-skel{height:220px;border-radius:12px;background:linear-gradient(90deg,#f1f5f9,#e2e8f0,#f1f5f9);background-size:200% 100%;animation:bk-sh 1.2s infinite}'
       . '@keyframes bk-sh{0%{background-position:200% 0}100%{background-position:-200% 0}}'
       . '.bk-foot{text-align:center;font-size:11.5px;color:#94a3b8;padding:20px 0;line-height:1.9}'
       . '.bk-foot a{color:#64748b;text-decoration:underline;margin:0 7px;white-space:nowrap}'
       . '.bk-legal h1{font-size:19px;margin-bottom:4px}'
       . '.bk-legal h2{font-size:14.5px;margin:18px 0 6px;color:#0f172a}'
       . '.bk-legal p,.bk-legal li{font-size:13.5px;line-height:1.65;color:#475569}'
       . '.bk-legal ul{margin:6px 0 0 18px}.bk-legal li{margin-bottom:5px}'
       . '.bk-legal a{color:var(--p)}';

    // ─── Datenschutz der Buchungsseite (eigenstaendig, ohne Community-Bezug) ───
    $bkLegal = function (string $rawSlug) use ($bkCss) {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $loc = 'jitsi'; $hostName = '';
        try {
            $db = \Glulando\Core\Database::getInstance();
            $et = $db->queryOne(
                "SELECT location_type FROM booking_event_types WHERE slug = ? AND webapp_id = ? LIMIT 1",
                [$rawSlug, $wid]
            );
            if ($et) { $loc = (string)$et->location_type; }
            $w = $db->queryOne("SELECT name FROM webapps WHERE id = ?", [$wid]);
            if ($w) { $hostName = (string)$w->name; }
        } catch (\Throwable $e) { error_log('[Booking Legal] ' . $e->getMessage()); }

        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $slug = $esc($rawSlug);

        // v1.5: Tracking-Abschnitt haengt davon ab, ob ein Meta-Pixel aktiv ist
        // v1.6: Pixel laedt nur nach Einwilligung; Widerruf ueber "Cookie-Einstellungen"
        // v1.7: erweiterter Abgleich beschrieben; Abschnitte 3 und 4 passen sich an
        // v1.9: erweiterter Abgleich entfernt (nicht implementiert) + Embed-Hinweis
        $pxOn = BookingPixelController::forWebapp($wid)['id'] !== '';
        if ($pxOn) {
            $tracking = '<p>Mit Ihrer Einwilligung binden wir auf dieser Buchungsseite den Meta-Pixel der Meta '
                      . 'Platforms Ireland Ltd., Dublin, ein. Damit messen wir, ob &uuml;ber eine Werbeanzeige eine '
                      . 'Terminbuchung zustande kommt, und optimieren unsere Anzeigen. Dabei werden Ihre IP-Adresse, '
                      . 'Angaben zu Browser und Endger&auml;t sowie Cookie-Kennungen an Meta &uuml;bermittelt; eine '
                      . 'Verarbeitung in den USA ist dabei m&ouml;glich. Ohne Ihre Einwilligung wird der Meta-Pixel '
                      . 'nicht geladen, die Buchung funktioniert trotzdem vollst&auml;ndig.</p>'
                      . '<p>Gemessen wird nur, dass eine Buchung stattgefunden hat (Ereignis und ggf. ein festgelegter '
                      . 'Wert). Ihre Formularangaben wie Name, E-Mail-Adresse oder Telefonnummer werden nicht an Meta '
                      . '&uuml;bermittelt.</p>'
                      . '<p>Rechtsgrundlage ist Ihre Einwilligung nach Art. 6 Abs. 1 lit. a DSGVO und &sect; 25 Abs. 1 '
                      . 'TDDDG. Sie k&ouml;nnen Ihre Einwilligung jederzeit mit Wirkung f&uuml;r die Zukunft widerrufen '
                      . '&uuml;ber den Link &bdquo;Cookie-Einstellungen&ldquo; am Ende der Buchungsseite.</p>'
                      . '<p>Dar&uuml;ber hinaus werden keine Analyse- oder Social-Media-Dienste eingebunden.</p>';
            $adsNote = '<p>Eine Nutzung Ihrer Daten f&uuml;r Newsletter findet nicht statt. Zur Messung unserer '
                     . 'Werbung mit Ihrer Einwilligung siehe Abschnitt 6.</p>';
            $thirdNote = '<p>Mit Ihrer Einwilligung erfolgt zudem eine &Uuml;bermittlung an Meta (siehe Abschnitt 6). '
                       . 'Eine dar&uuml;ber hinausgehende Weitergabe an Dritte erfolgt nicht.</p>';
        } else {
            $tracking = '<p>Diese Buchungsseite setzt keine Cookies und bindet keine Analyse-, Werbe- oder '
                      . 'Social-Media-Dienste ein. Es findet kein Profiling statt.</p>';
            $adsNote = '<p>Eine Nutzung Ihrer Daten f&uuml;r Werbung oder Newsletter findet nicht statt. Daf&uuml;r w&uuml;rden '
                     . 'wir Sie gesondert um Ihre Einwilligung bitten.</p>';
            $thirdNote = '<p>Eine dar&uuml;ber hinausgehende Weitergabe an Dritte erfolgt nicht.</p>';
        }
        // v1.9: Hinweis fuer die eingebettete Buchung (booking-embed.js)
        $tracking .= '<p><strong>Eingebettete Buchung:</strong> Ist diese Buchungsseite in eine andere Webseite '
                   . 'eingebunden, setzt sie selbst keine Cookies und l&auml;dt keinen Meta-Pixel. Die einbettende '
                   . 'Webseite erh&auml;lt lediglich die Information, dass eine Buchung abgeschlossen wurde &ndash; ohne '
                   . 'Ihre Formularangaben. Ob und wie sie diese Information (z.&nbsp;B. f&uuml;r Werbemessung) nutzt, '
                   . 'richtet sich nach der Datenschutzerkl&auml;rung und Ihrer Einwilligung auf der einbettenden '
                   . 'Webseite.</p>';

        if ($loc === 'jitsi') {
            $meet = '<li><strong>Video-Meeting:</strong> Das Gespr&auml;ch findet in einem Raum von Jitsi Meet '
                  . '(meet.jit.si) statt, betrieben von 8x8, Inc., USA. Beim Betreten des Raums verarbeitet dieser '
                  . 'Anbieter Ihre IP-Adresse sowie die von Ihnen &uuml;bertragenen Audio- und Videodaten. Der Raum-Link '
                  . 'wird zuf&auml;llig erzeugt und enth&auml;lt Ihren Namen nicht. Es findet ein Daten&uuml;bermittlung '
                  . 'in die USA statt.</li>';
        } elseif ($loc === 'custom') {
            $meet = '<li><strong>Video-Meeting:</strong> Das Gespr&auml;ch findet &uuml;ber den in der Best&auml;tigung '
                  . 'verlinkten Video-Dienst statt. Beim Betreten des Meetings gelten zus&auml;tzlich die '
                  . 'Datenschutzhinweise dieses Anbieters.</li>';
        } elseif ($loc === 'phone') {
            $meet = '<li><strong>Telefon:</strong> Das Gespr&auml;ch findet telefonisch statt. Eine &Uuml;bermittlung '
                  . 'an einen Video-Dienst erfolgt nicht.</li>';
        } else {
            $meet = '<li><strong>Vor Ort:</strong> Das Gespr&auml;ch findet pers&ouml;nlich statt. Eine &Uuml;bermittlung '
                  . 'an einen Video-Dienst erfolgt nicht.</li>';
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<meta name="robots" content="noindex">'
           . '<title>Datenschutz &ndash; Terminbuchung</title>'
           . '<style>' . $bkCss . '</style></head><body>'
           . '<div class="bk-wrap">'
           . '<div class="bk-card bk-legal">'
           . '<h1>Datenschutz bei der Terminbuchung</h1>'
           . '<p class="bk-sub" style="margin-top:2px">Diese Hinweise gelten ausschlie&szlig;lich f&uuml;r die Buchung '
           . 'eines Termins &uuml;ber diese Seite.</p>'

           . '<h2>1. Verantwortlicher</h2>'
           . '<p>Verantwortlich f&uuml;r die Verarbeitung ist der Anbieter dieser Buchungsseite'
           . ($hostName !== '' ? ' (' . $esc($hostName) . ')' : '')
           . '. Die vollst&auml;ndigen Kontaktdaten finden Sie im <a href="/legal/impressum" target="_blank" '
           . 'rel="noopener">Impressum</a>.</p>'

           . '<h2>2. Welche Daten verarbeitet werden</h2>'
           . '<ul>'
           . '<li><strong>Pflichtangaben:</strong> Name und E-Mail-Adresse sowie das gew&auml;hlte Datum und die '
           . 'gew&auml;hlte Uhrzeit.</li>'
           . '<li><strong>Freiwillige Angaben:</strong> Telefonnummer und Ihre Nachricht.</li>'
           . '<li><strong>Antworten auf die Fragen im Formular,</strong> soweit auf dieser Buchungsseite Fragen '
           . 'gestellt werden.</li>'
           . '<li><strong>Technische Daten:</strong> Beim Aufruf der Seite fallen in den Server-Logfiles IP-Adresse, '
           . 'Zeitpunkt und Browserkennung an.</li>'
           . '</ul>'

           . '<h2>3. Zweck und Rechtsgrundlage</h2>'
           . '<p>Die Angaben aus dem Formular werden ausschlie&szlig;lich verwendet, um den von Ihnen angefragten '
           . 'Termin zu vereinbaren, durchzuf&uuml;hren und Ihnen die Best&auml;tigung zuzusenden. Rechtsgrundlage ist '
           . 'Art. 6 Abs. 1 lit. b DSGVO (Durchf&uuml;hrung vorvertraglicher Ma&szlig;nahmen auf Ihre Anfrage). Die '
           . 'Server-Logfiles werden auf Grundlage berechtigter Interessen an einem sicheren Betrieb verarbeitet '
           . '(Art. 6 Abs. 1 lit. f DSGVO).</p>'
           . $adsNote

           . '<h2>4. Empf&auml;nger</h2>'
           . '<ul>'
           . '<li><strong>Hosting:</strong> Hostinger International Ltd.; die Server stehen in der EU. Es besteht ein '
           . 'Auftragsverarbeitungsvertrag.</li>'
           . '<li><strong>E-Mail-Versand:</strong> Die Best&auml;tigungs- und Benachrichtigungsmails werden &uuml;ber '
           . 'einen Auftragsverarbeiter mit Servern in der EU versendet.</li>'
           . $meet
           . '</ul>'
           . $thirdNote

           . '<h2>5. Speicherdauer</h2>'
           . '<p>Die Termindaten werden gel&ouml;scht, sobald sie f&uuml;r den genannten Zweck nicht mehr '
           . 'erforderlich sind &mdash; sp&auml;testens sechs Monate nach dem Termin, sofern daraus kein '
           . 'Vertragsverh&auml;ltnis entsteht. Entsteht ein Vertrag, gelten die gesetzlichen Aufbewahrungsfristen '
           . '(bis zu zehn Jahre nach &sect; 147 AO). Server-Logfiles werden nach sieben Tagen gel&ouml;scht.</p>'
           . '<p>Sie k&ouml;nnen Ihren Termin jederzeit selbst &uuml;ber den Storno-Link aus der Best&auml;tigungsmail '
           . 'absagen.</p>'

           . '<h2>6. Cookies und Tracking</h2>'
           . $tracking

           . '<h2>7. Ihre Rechte</h2>'
           . '<p>Sie haben das Recht auf Auskunft, Berichtigung, L&ouml;schung, Einschr&auml;nkung der Verarbeitung, '
           . 'Daten&uuml;bertragbarkeit sowie das Recht, der Verarbeitung zu widersprechen (Art. 15&ndash;21 DSGVO). '
           . 'Wenden Sie sich dazu an die im <a href="/legal/impressum" target="_blank" rel="noopener">Impressum</a> '
           . 'genannten Kontaktdaten.</p>'
           . '<p>Unabh&auml;ngig davon steht Ihnen ein Beschwerderecht bei einer Datenschutz-Aufsichtsbeh&ouml;rde zu.</p>'

           . '</div>'
           . '<div class="bk-foot">'
           . '<a href="/termin/' . $slug . '">&#8249; Zur&uuml;ck zur Terminbuchung</a>'
           . '<div style="margin-top:8px"><a href="/legal/impressum" target="_blank" rel="noopener">Impressum</a></div>'
           . '</div>'
           . '</div></body></html>';
    };

    // ─── v1.6: Einwilligungsbanner fuer den Meta-Pixel ───
    // Liefert [head, banner, footLink, scripts]. Das Meta-Snippet laedt erst nach Klick auf
    // "Akzeptieren"; die Wahl gilt pro Pixel-ID und liegt im Browser (localStorage).
    $bkConsent = function (array $px, string $slug): array {
        $cfg = json_encode($px, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        $head = '<style>'
              . '.bk-cc{position:fixed;left:0;right:0;bottom:0;z-index:50;padding:12px}'
              . '.bk-cc-box{max-width:520px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px;box-shadow:0 -4px 24px rgba(0,0,0,.12)}'
              . '.bk-cc p{font-size:12.5px;line-height:1.55;color:#475569}.bk-cc a{color:var(--p)}'
              . '.bk-cc-btns{display:flex;gap:8px;margin-top:12px}'
              . '.bk-cc-btns button{flex:1;padding:11px;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit}'
              . '.bk-cc-no{background:#fff;color:#1e293b;border:1.5px solid #cbd5e1}'
              . '.bk-cc-yes{background:var(--p);color:#fff;border:1.5px solid var(--p)}'
              . '</style>'
              . '<script>window.GL_BK_PIXEL=' . $cfg . ';</script>';
        $banner = '<div class="bk-cc" id="bk-cc" style="display:none" role="dialog" aria-label="Einwilligung"><div class="bk-cc-box">'
                . '<p>Wir m&ouml;chten mit dem Meta-Pixel messen, ob unsere Werbung zu Terminbuchungen f&uuml;hrt. '
                . 'Dabei werden Daten an Meta &uuml;bermittelt, auch in die USA. Das geschieht nur mit Ihrer '
                . 'Einwilligung, die Buchung funktioniert auch ohne. '
                . '<a href="/termin/' . $slug . '?legal=datenschutz" target="_blank" rel="noopener">Mehr erfahren</a></p>'
                . '<div class="bk-cc-btns"><button type="button" class="bk-cc-no" id="bk-cc-no">Ablehnen</button>'
                . '<button type="button" class="bk-cc-yes" id="bk-cc-yes">Akzeptieren</button></div>'
                . '</div></div>';
        $footLink = '<a href="#" id="bk-cc-open">Cookie-Einstellungen</a>';
        $js = '<script>(function(){var p=window.GL_BK_PIXEL;if(!p||!p.id)return;var K="gl_bk_px_"+p.id;'
            . 'function rd(){try{return localStorage.getItem(K)}catch(e){return null}}'
            . 'function wr(v){try{localStorage.setItem(K,v)}catch(e){}}'
            . 'function load(){if(window.fbq){try{fbq("consent","grant")}catch(e){}return}'
            . '!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?'
            . 'n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;'
            . 'n.loaded=!0;n.version="2.0";n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;'
            . 's=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,"script",'
            . '"https://connect.facebook.net/en_US/fbevents.js");fbq("init",p.id);fbq("track","PageView")}'
            . 'var el=document.getElementById("bk-cc");if(!el)return;'
            . 'function show(){el.style.display="block"}function hide(){el.style.display="none"}'
            . 'document.getElementById("bk-cc-yes").onclick=function(){wr("1");hide();load()};'
            . 'document.getElementById("bk-cc-no").onclick=function(){wr("0");hide();if(window.fbq){try{fbq("consent","revoke")}catch(e){}}};'
            . 'var o=document.getElementById("bk-cc-open");if(o)o.onclick=function(e){e.preventDefault();show()};'
            . 'var c=rd();if(c==="1")load();else if(c!=="0")show()})();</script>'
            . '<script src="/assets/js/booking-pixel.js?v=2"></script>';
        return [$head, $banner, $footLink, $js];
    };

    // ─── Public Buchungsseite (Shell, JS macht den Rest) ───
    $router->get('/termin/{slug}', function (array $params) use ($bkCss, $bkLegal, $bkConsent) {
        $rawSlug = (string)($params['slug'] ?? '');

        // v1.4: eigene Datenschutzseite des Buchungstools
        if (($_GET['legal'] ?? '') === 'datenschutz') { $bkLegal($rawSlug); return; }

        $slug = htmlspecialchars($rawSlug, ENT_QUOTES, 'UTF-8');

        // v1.8: Embed-Modus (iframe auf fremder Webseite, booking-embed.js)
        $embed = (($_GET['embed'] ?? '') === '1');

        // v1.6: Meta-Pixel nur mit hinterlegter ID, geladen erst nach Einwilligung
        // v1.8: im Embed-Modus kein eigener Pixel/Banner — die Conversion feuert
        //       die einbettende Seite mit ihrem eigenen Pixel (First-Party).
        $pxHead = ''; $pxBanner = ''; $pxLink = ''; $pxFoot = '';
        $px = BookingPixelController::forWebapp((int)($GLOBALS['webapp_id'] ?? 0));
        if (!$embed && $px['id'] !== '') {
            [$pxHead, $pxBanner, $pxLink, $pxFoot] = $bkConsent($px, $slug);
        }

        $embHead = ''; $embFoot = ''; $bodyCls = '';
        if ($embed) {
            header('Content-Security-Policy: frame-ancestors *');
            $embCfg = json_encode(
                ['event' => $px['event'], 'value' => $px['value'], 'currency' => $px['currency']],
                JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
            );
            $embHead = '<style>body.gl-bk-embed{background:transparent;min-height:0}'
                     . '.gl-bk-embed .bk-wrap{padding:4px 4px 0}'
                     . '.gl-bk-embed .bk-head{padding-top:6px}'
                     . '.gl-bk-embed .bk-foot{padding:10px 0 4px}</style>'
                     . '<script>window.GL_BK_EMBED=' . $embCfg . ';</script>';
            $embFoot = '<script src="/assets/js/booking-embed-frame.js?v=1"></script>';
            $bodyCls = ' class="gl-bk-embed"';
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<meta name="robots" content="noindex">'
           . '<title>Termin buchen</title>'
           . '<style>' . $bkCss . '</style>'
           . $pxHead . $embHead
           . '</head><body' . $bodyCls . '>'
           . '<div class="bk-wrap" id="gl-booking" data-slug="' . $slug . '">'
           . '<div class="bk-head" id="bk-head"></div>'
           . '<div class="bk-card"><div id="bk-app"><div class="bk-skel"></div></div></div>'
           . '<div class="bk-foot">'
           . '<a href="/legal/impressum" target="_blank" rel="noopener">Impressum</a>'
           . '<a href="/termin/' . $slug . '?legal=datenschutz" target="_blank" rel="noopener">Datenschutz</a>'
           . $pxLink
           . '<div style="margin-top:8px">Powered by glulando</div>'
           . '</div>'
           . '</div>'
           . $pxBanner
           . '<script src="/assets/js/booking-public.js?v=5"></script>'
           . $pxFoot . $embFoot
           . '</body></html>';
    });

    // ─── Public API ───
    $router->get('/api/v1/booking/public/{slug}/slots', [BookingController::class, 'publicSlots']);
    $router->get('/api/v1/booking/public/{slug}',        [BookingController::class, 'publicConfig']);
    $router->post('/api/v1/booking/public/{slug}/book',  [BookingController::class, 'publicBook']);
    $router->get('/api/v1/booking/cancel/{token}',       [BookingController::class, 'publicCancel']);

    // ─── Admin API (Auth) ───
    $router->group('/api/v1/admin/booking', function ($r) {
        // Statische Routen VOR Wildcards
        $r->get('/event-types',    [BookingController::class, 'adminList']);
        $r->post('/event-types',   [BookingController::class, 'adminCreate']);
        $r->get('/appointments',   [BookingController::class, 'adminAppointments']);
        $r->get('/pixel',          [BookingPixelController::class, 'get']);
        $r->post('/pixel',         [BookingPixelController::class, 'save']);
        $r->patch('/event-types/{id}',  [BookingController::class, 'adminUpdate']);
        $r->delete('/event-types/{id}', [BookingController::class, 'adminDelete']);
        $r->post('/appointments/{id}/cancel', [BookingController::class, 'adminCancelAppointment']);
    }, [new AuthMiddleware()]);
};
