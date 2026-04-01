<?php
/**
 * glulando.de — WebinarPlayerRenderer v1.0
 * Rendert webinar_embed + webinar_optin auf publizierten Seiten
 * Features: Bunny/YT/MP4 Player, Countdown-Autostart, Download-Schutz
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarPlayerRenderer
{
    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Rendert den Webinar-Player (webinar_embed Element)
     */
    public static function renderEmbed(array $c, array $s = []): string
    {
        $wid = (int)($c['webinar_id'] ?? 0);
        if (!$wid) {
            return '<div style="padding:40px;text-align:center;color:#94a3b8;border:2px dashed #e2e8f0;border-radius:12px;">Kein Webinar ausgew&auml;hlt</div>';
        }

        $db = Database::getInstance();
        $w = $db->queryOne(
            "SELECT id, title, video_url, thumbnail_url, duration_minutes, status,
                    cta_timestamp, cta_text, cta_button_text, cta_url,
                    chat_enabled, fake_viewer_count, evergreen_schedule
             FROM webinars WHERE id = ?", [$wid]
        );
        if (!$w) {
            return '<div style="padding:40px;text-align:center;color:#ef4444;">Webinar nicht gefunden.</div>';
        }

        $url = $w->video_url ?? '';
        $title = self::e($w->title ?? '');
        $thumb = self::e($w->thumbnail_url ?? '');
        $rad = $s['borderRadius'] ?? '12px';
        $showChat = ($c['show_chat'] ?? true) && $w->chat_enabled;
        $showCta = ($c['show_cta'] ?? true) && $w->cta_url;
        $aspect = ($c['aspect'] ?? '16:9') === '4:3' ? '75%' : '56.25%';
        $uid = 'wpl_' . substr(md5((string)$wid . microtime()), 0, 6);

        // Video-HTML basierend auf URL-Typ
        $videoHtml = self::buildVideoHtml($url, $uid, $aspect, $thumb);

        // Countdown bis zum n&auml;chsten Slot
        $countdownHtml = self::buildCountdown($w, $uid);

        // CTA-Overlay (erscheint nach X Sekunden)
        $ctaHtml = '';
        if ($showCta) {
            $ctaSec = (int)($w->cta_timestamp ?? 0);
            $ctaText = self::e($w->cta_text ?? '');
            $ctaBtn = self::e($w->cta_button_text ?? 'Jetzt sichern');
            $ctaUrl = self::e($w->cta_url ?? '#');
            $ctaHtml = '<div id="' . $uid . '-cta" style="display:none;margin-top:12px;background:linear-gradient(135deg,#8b5cf6,#6d28d9);border-radius:12px;padding:16px;text-align:center;animation:glFadeIn .5s ease">'
                . '<div style="color:#fff;font-weight:600;margin-bottom:8px">' . $ctaText . '</div>'
                . '<a href="' . $ctaUrl . '" target="_blank" rel="noopener" style="display:inline-block;background:#fff;color:#6d28d9;padding:12px 28px;border-radius:8px;font-weight:700;text-decoration:none;font-size:16px">' . $ctaBtn . '</a></div>'
                . '<script>(function(){var v=document.querySelector("#' . $uid . ' video,#' . $uid . ' iframe");if(!v)return;'
                . 'var cta=document.getElementById("' . $uid . '-cta"),sec=' . $ctaSec . ';'
                . 'if(v.tagName==="VIDEO"){v.addEventListener("timeupdate",function(){if(v.currentTime>=sec&&cta)cta.style.display="block"})}'
                . 'else{setTimeout(function(){if(cta)cta.style.display="block"},sec*1000)}'
                . '})()</script>';
        }

        // Viewer-Counter
        $viewerHtml = '';
        if ($w->fake_viewer_count > 0) {
            $vc = (int)$w->fake_viewer_count + rand(3, 15);
            $viewerHtml = '<div style="display:flex;align-items:center;gap:6px;margin-top:8px;font-size:13px;color:#64748b"><span style="width:8px;height:8px;border-radius:50%;background:#ef4444;display:inline-block;animation:glPulse 2s infinite"></span><span id="' . $uid . '-vc">' . $vc . '</span> Zuschauer</div>'
                . '<script>(function(){var el=document.getElementById("' . $uid . '-vc"),c=' . $vc . ';setInterval(function(){c+=Math.floor(Math.random()*3)-1;if(c<1)c=1;el.textContent=c},8000)})()</script>';
        }

        return '<div id="' . $uid . '" style="border-radius:' . $rad . ';overflow:hidden;">'
            . '<style>@keyframes glFadeIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}@keyframes glPulse{0%,100%{opacity:1}50%{opacity:.4}}</style>'
            . $countdownHtml
            . $videoHtml
            . '<div style="padding:12px 0">'
            . '<div style="font-weight:700;font-size:16px;color:#1f2937">' . $title . '</div>'
            . $viewerHtml
            . '</div>'
            . $ctaHtml
            . '</div>' . "\n";
    }

    /**
     * Rendert das Webinar-Anmeldeformular (webinar_optin Element)
     */
    public static function renderOptin(array $c, array $s = []): string
    {
        $wid = (int)($c['webinar_id'] ?? 0);
        if (!$wid) {
            return '<div style="padding:40px;text-align:center;color:#94a3b8;border:2px dashed #e2e8f0;border-radius:12px;">Kein Webinar ausgew&auml;hlt</div>';
        }

        $hl = self::e($c['headline'] ?? 'Sichere dir deinen Platz!');
        $sub = self::e($c['subtext'] ?? '');
        $btn = self::e($c['button_text'] ?? 'Jetzt anmelden');
        $gdpr = self::e($c['gdpr_text'] ?? 'Ich stimme der Verarbeitung meiner Daten zu.');
        $suc = self::e($c['success_text'] ?? 'Geschafft!');
        $rad = $s['borderRadius'] ?? '16px';
        $acc = $s['accentColor'] ?? '#8b5cf6';
        $uid = 'wop_' . substr(md5((string)$wid . microtime()), 0, 6);

        $phoneField = !empty($c['show_phone'])
            ? '<input type="tel" name="phone" placeholder="Telefon (optional)" style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14px;margin-bottom:8px;box-sizing:border-box">'
            : '';

        return '<div id="' . $uid . '" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:' . $rad . ';padding:24px;max-width:440px;margin:0 auto">'
            . '<div style="text-align:center;margin-bottom:16px"><div style="font-size:18px;font-weight:700">' . $hl . '</div>'
            . ($sub ? '<div style="font-size:13px;color:#64748b;margin-top:4px">' . $sub . '</div>' : '')
            . '</div>'
            . '<input type="text" name="name" placeholder="Dein Name" required style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14px;margin-bottom:8px;box-sizing:border-box">'
            . '<input type="email" name="email" placeholder="Deine E-Mail-Adresse" required style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14px;margin-bottom:8px;box-sizing:border-box">'
            . $phoneField
            . '<label style="display:flex;align-items:flex-start;gap:8px;font-size:11px;color:#64748b;margin-bottom:12px;cursor:pointer"><input type="checkbox" name="gdpr" required style="margin-top:2px"><span>' . $gdpr . '</span></label>'
            . '<button type="button" id="' . $uid . '-btn" style="width:100%;padding:14px;border:none;border-radius:12px;background:' . $acc . ';color:#fff;font-size:16px;font-weight:700;cursor:pointer">' . $btn . '</button>'
            . '<div style="text-align:center;margin-top:8px;font-size:10px;color:#94a3b8">&#128274; Deine Daten sind sicher.</div>'
            . '</div>'
            . '<script>(function(){var b=document.getElementById("' . $uid . '-btn"),w=document.getElementById("' . $uid . '");'
            . 'b.addEventListener("click",function(){var n=w.querySelector("[name=name]").value,e=w.querySelector("[name=email]").value,g=w.querySelector("[name=gdpr]");'
            . 'if(!n||!e){alert("Bitte Name und E-Mail eingeben.");return}'
            . 'if(g&&!g.checked){alert("Bitte Datenschutz best\\u00e4tigen.");return}'
            . 'b.disabled=true;b.textContent="\\u23f3 Wird angemeldet...";'
            . 'fetch("/api/v1/webinars/' . $wid . '/register",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({name:n,email:e})})'
            . '.then(function(r){return r.json()}).then(function(d){'
            . 'w.innerHTML="<div style=\\"text-align:center;padding:32px\\"><div style=\\"font-size:48px;margin-bottom:8px\\">\\ud83c\\udf89</div><div style=\\"font-weight:700;font-size:18px\\">' . $suc . '</div></div>"'
            . '}).catch(function(){b.disabled=false;b.textContent="' . $btn . '";alert("Fehler. Bitte erneut versuchen.")})'
            . '})})()</script>' . "\n";
    }

    /**
     * Baut Video-HTML basierend auf URL-Typ (mit Download-Schutz)
     */
    private static function buildVideoHtml(string $url, string $uid, string $aspect, string $thumb): string
    {
        if (!$url) {
            return '<div style="position:relative;padding-bottom:' . $aspect . ';background:#1e1b4b;border-radius:12px"><div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;font-size:18px">Kein Video hinterlegt</div></div>';
        }

        // Bunny.net Stream → iframe
        if (str_contains($url, 'iframe.mediadelivery.net') || str_contains($url, 'video.bunnycdn.com')) {
            $src = self::e($url);
            if (!str_contains($url, '?')) $src .= '?autoplay=false&preload=true';
            return '<div style="position:relative;padding-bottom:' . $aspect . ';background:#000;border-radius:12px;overflow:hidden">'
                . '<iframe src="' . $src . '" style="position:absolute;inset:0;width:100%;height:100%;border:none" loading="lazy" allow="accelerometer;gyroscope;autoplay;encrypted-media;picture-in-picture" allowfullscreen></iframe></div>';
        }

        // YouTube → iframe
        if (str_contains($url, 'youtube.com') || str_contains($url, 'youtu.be')) {
            $vid = '';
            if (preg_match('/[?&]v=([a-zA-Z0-9_-]{11})/', $url, $m)) $vid = $m[1];
            elseif (preg_match('/youtu\.be\/([a-zA-Z0-9_-]{11})/', $url, $m)) $vid = $m[1];
            if ($vid) {
                return '<div style="position:relative;padding-bottom:' . $aspect . ';background:#000;border-radius:12px;overflow:hidden">'
                    . '<iframe src="https://www.youtube-nocookie.com/embed/' . self::e($vid) . '?modestbranding=1&rel=0" style="position:absolute;inset:0;width:100%;height:100%;border:none" loading="lazy" allow="autoplay;encrypted-media" allowfullscreen></iframe></div>';
            }
        }

        // Vimeo → iframe
        if (str_contains($url, 'vimeo.com')) {
            if (preg_match('/vimeo\.com\/(\d+)/', $url, $m)) {
                return '<div style="position:relative;padding-bottom:' . $aspect . ';background:#000;border-radius:12px;overflow:hidden">'
                    . '<iframe src="https://player.vimeo.com/video/' . self::e($m[1]) . '" style="position:absolute;inset:0;width:100%;height:100%;border:none" loading="lazy" allow="autoplay;encrypted-media" allowfullscreen></iframe></div>';
            }
        }

        // MP4/direkt → <video> mit Download-Schutz
        $posterAttr = $thumb ? ' poster="' . $thumb . '"' : '';
        return '<div style="position:relative;border-radius:12px;overflow:hidden;background:#000" oncontextmenu="return false">'
            . '<video id="' . $uid . '-vid" src="' . self::e($url) . '"' . $posterAttr
            . ' controls controlsList="nodownload noremoteplayback" disablePictureInPicture'
            . ' style="width:100%;display:block;border-radius:12px" preload="metadata"></video>'
            . '<div style="position:absolute;top:0;left:0;right:0;bottom:44px;z-index:1" onclick="var v=document.getElementById(\'' . $uid . '-vid\');v.paused?v.play():v.pause()"></div>'
            . '</div>';
    }

    /**
     * Baut Countdown bis zum nächsten Webinar-Slot + Autostart
     */
    private static function buildCountdown($w, string $uid): string
    {
        if (empty($w->evergreen_schedule)) return '';

        $schedule = json_decode($w->evergreen_schedule, true);
        if (!$schedule || empty($schedule['times']) || empty($schedule['days'])) return '';

        $scheduleJson = self::e(json_encode($schedule));
        $dur = (int)($w->duration_minutes ?? 60);

        return '<div id="' . $uid . '-cd" style="display:none;background:linear-gradient(135deg,#1e1b4b,#312e81);border-radius:12px;padding:24px;text-align:center;color:#fff;margin-bottom:12px">'
            . '<div style="font-size:13px;opacity:.7;margin-bottom:8px">Das Webinar startet in</div>'
            . '<div id="' . $uid . '-cd-display" style="font-family:monospace;font-size:32px;font-weight:700;letter-spacing:2px">--:--:--</div>'
            . '<div style="font-size:12px;opacity:.5;margin-top:8px">N&auml;chste Session wird automatisch geladen</div>'
            . '</div>'
            . '<script>(function(){'
            . 'var sc=' . $scheduleJson . ',dur=' . $dur . ',dayMap={sun:0,mon:1,tue:2,wed:3,thu:4,fri:5,sat:6};'
            . 'function nextSlot(){'
            . 'var now=new Date(),best=null;'
            . 'for(var d=0;d<8;d++){var check=new Date(now.getTime()+d*86400000);var wd=check.getDay();'
            . 'var dayKey=Object.keys(dayMap).find(function(k){return dayMap[k]===wd});'
            . 'if(!dayKey||sc.days.indexOf(dayKey)===-1)continue;'
            . 'for(var i=0;i<sc.times.length;i++){var p=sc.times[i].split(":");'
            . 'var slot=new Date(check);slot.setHours(parseInt(p[0]),parseInt(p[1]),0,0);'
            . 'if(slot>now&&(!best||slot<best))best=slot;'
            . 'var endSlot=new Date(slot.getTime()+dur*60000);'
            . 'if(now>=slot&&now<endSlot)return{start:slot,live:true}'
            . '}}return best?{start:best,live:false}:null}'
            . 'var info=nextSlot();if(!info)return;'
            . 'var cdEl=document.getElementById("' . $uid . '-cd"),dEl=document.getElementById("' . $uid . '-cd-display");'
            . 'var vidWrap=document.querySelector("#' . $uid . ' video, #' . $uid . ' iframe");'
            . 'if(info.live){if(cdEl)cdEl.style.display="none";return}'
            . 'if(cdEl)cdEl.style.display="block";'
            . 'if(vidWrap&&vidWrap.parentElement)vidWrap.parentElement.style.display="none";'
            . 'var iv=setInterval(function(){'
            . 'var diff=Math.max(0,Math.floor((info.start.getTime()-Date.now())/1000));'
            . 'var h=Math.floor(diff/3600),m=Math.floor((diff%3600)/60),s=diff%60;'
            . 'if(dEl)dEl.textContent=String(h).padStart(2,"0")+":"+String(m).padStart(2,"0")+":"+String(s).padStart(2,"0");'
            . 'if(diff<=0){clearInterval(iv);if(cdEl)cdEl.style.display="none";'
            . 'if(vidWrap&&vidWrap.parentElement)vidWrap.parentElement.style.display="";'
            . 'if(vidWrap&&vidWrap.tagName==="VIDEO"){vidWrap.currentTime=0;vidWrap.play()}'
            . '}},1000)'
            . '})()</script>';
    }
}
