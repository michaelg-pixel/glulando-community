<?php
/**
 * glulando.de — ToolLimitBadge v1.0
 *
 * Zeigt dem Member im geoeffneten KI-Tool an, wie viele Analysen er heute
 * noch hat (generated_tools.daily_ai_limit, durchgesetzt in ToolAiController).
 * Ohne diese Anzeige laeuft der Member unangekuendigt in einen 429 und sieht
 * nur die generische Fehlermeldung des Tools.
 *
 * Wird aus ToolGeneratorController::renderPublic vor </body> injiziert.
 * Rein additiv: das gespeicherte html_content bleibt unveraendert.
 *
 * Der kleine Script-Block haengt sich an window.fetch und aktualisiert den
 * Zaehler nach jedem KI-Call (daily_remaining aus der Antwort bzw. 0 bei 429)
 * — ohne dass das generierte Tool-HTML etwas davon wissen muss.
 *
 * HINWEIS: usageKey() muss identisch zu ToolAiController::usageKey() bleiben
 * (HMAC aus Zugangs-Token + Client-IP), sonst zaehlt die Anzeige einen
 * anderen Schluessel als die Durchsetzung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ToolLimitBadge
{
    /** Injiziert die Rest-Anzeige. Gibt das HTML unveraendert zurueck, wenn kein Limit gilt. */
    public static function inject(string $html, int $toolId, int $limit, string $token, string $primary): string
    {
        if ($limit <= 0 || $toolId <= 0) return $html;
        $pos = strripos($html, '</body>');
        if ($pos === false) return $html;

        $used      = self::usedToday($toolId, $token);
        $remaining = max(0, $limit - $used);
        $p = preg_match('/^#[0-9a-f]{6}$/i', $primary) ? $primary : '#6366f1';

        $badge = '<div id="gl-ai-limit" role="status" style="position:fixed;'
            . 'top:calc(8px + env(safe-area-inset-top,0px));left:12px;z-index:2147482000;'
            . 'display:inline-flex;align-items:center;gap:6px;max-width:calc(100vw - 84px);'
            . 'padding:7px 12px;border-radius:99px;font:600 12px/1.25 -apple-system,BlinkMacSystemFont,'
            . '\'Segoe UI\',Roboto,sans-serif;color:#fff;background:rgba(15,23,42,.72);'
            . 'border:1px solid ' . $p . '55;box-shadow:0 2px 10px rgba(0,0,0,.28);'
            . '-webkit-backdrop-filter:blur(6px);backdrop-filter:blur(6px);'
            . 'white-space:nowrap;overflow:hidden;text-overflow:ellipsis"></div>';

        $js = '<script>(function(){'
            . 'var L=' . $limit . ',R=' . $remaining . ';'
            . 'var el=document.getElementById("gl-ai-limit");if(!el)return;'
            . 'function paint(){'
            . 'if(R>0){el.textContent="\u26A1 Heute noch "+R+" von "+L+" Analysen";'
            . 'el.style.background="rgba(15,23,42,.72)";}'
            . 'else{el.textContent="\u23F3 Tages-Limit erreicht \u2014 morgen wieder verf\u00FCgbar";'
            . 'el.style.background="#b91c1c";}}'
            . 'paint();'
            . 'var of=window.fetch;if(typeof of!=="function")return;'
            . 'window.fetch=function(){'
            . 'var u="";try{var a=arguments[0];u=String(a&&a.url?a.url:a||"");}catch(e){}'
            . 'var p=of.apply(this,arguments);'
            . 'if(u.indexOf("/ai")===-1)return p;'
            . 'try{p.then(function(r){'
            . 'if(r.status===429){R=0;paint();return;}'
            . 'r.clone().json().then(function(j){'
            . 'var d=(j&&j.data)||{};'
            . 'if(typeof d.daily_remaining==="number"){R=d.daily_remaining;paint();}'
            . '}).catch(function(){});'
            . '}).catch(function(){});}catch(e){}'
            . 'return p;};'
            . '})();</script>';

        return substr($html, 0, $pos) . $badge . $js . substr($html, $pos);
    }

    /** Heutige Nutzung fuer (Tool, Zugangs-Schluessel). Fail-silent -> 0. */
    private static function usedToday(int $toolId, string $token): int
    {
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT hits FROM tool_ai_usage WHERE tool_id = ? AND usage_day = CURDATE() AND usage_key = ?",
                [$toolId, self::usageKey($token)]
            );
            return (int)($row->hits ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Spiegelt ToolAiController::usageKey() — HMAC aus Token + Client-IP. */
    private static function usageKey(string $token): string
    {
        $ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP']
            ?? $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['REMOTE_ADDR']
            ?? '');
        if (str_contains($ip, ',')) { $ip = trim(explode(',', $ip)[0]); }
        $secret = getenv('JWT_SECRET') ?: ($_ENV['JWT_SECRET'] ?? 'gl-tool-fallback');
        return substr(hash_hmac('sha256', $token . '|' . $ip, $secret), 0, 40);
    }
}
