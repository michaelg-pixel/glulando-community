<?php
/**
 * generate-briefing.php — KI-Briefing fuer alle aktiven WebApps
 *
 * Cronjobs:
 *   0 6 * * *  php8.5 /home/glulando/htdocs/glulando.de/scripts/generate-briefing.php --type=morning
 *   0 13 * * * php8.5 /home/glulando/htdocs/glulando.de/scripts/generate-briefing.php --type=midday
 *   0 19 * * * php8.5 /home/glulando/htdocs/glulando.de/scripts/generate-briefing.php --type=evening
 *
 * Push-Regel:
 *   - morning:  Kein Push wenn Admin in letzten 30 Min aktiv (Admin liest Briefing eh direkt im Dashboard)
 *   - midday:   IMMER Push (Tagesueberblick zur Mittagszeit ist wichtig, auch wenn Admin arbeitet)
 *   - evening:  IMMER Push (Tages-Zusammenfassung, auch wenn Admin gerade aktiv)
 *
 * v1.5 (2026-10-13): Briefing-Push respektiert die Admin-Preference
 *   'admin_pushes' (users.notification_preferences). Ist sie aus, wird kein
 *   Push gesendet (Briefing wird weiter erzeugt und im Dashboard gezeigt),
 *   push_sent=1 verhindert Nachsenden.
 * v1.4 (2026-07-31): PUSH-FALLBACK + Selbstheilung. Ursache eines stillen
 *   Totalausfalls: PushService::sendToUser() sucht Abos strikt nach
 *   (user_id, webapp_id). Registriert der Admin sein Abo unter einer anderen
 *   (z.B. spaeter geloeschten) webapp_id, findet der Versand 0 Abos, das
 *   hasSub-Zaehlwerk (ebenfalls webapp-gescoped) meldet 0 -> push_sent=1
 *   ("nichts zuzustellen") -> nie ein Push, nie ein Retry, kein Fehler im Log.
 *   Neu: (a) Bei 0 gesendeten wird auf Abos des Admins auf ANDEREN WebApps
 *   zurueckgefallen; klappt der Versand, wird die webapp_id dauerhaft
 *   korrigiert (Selbstheilung). (b) hasSub zaehlt jetzt WebApp-uebergreifend.
 *   (c) Der "kein Abo"-Fall wird als WARN geloggt, nicht mehr stillschweigend.
 * v1.3 (2026-05-22): push_sent wird NICHT mehr blind auf 1 gesetzt. Bisher wurde
 *   das Flag "auch bei 0 gesendeten" gesetzt -> ein Admin OHNE gueltiges Push-Abo
 *   bekam nie ein Briefing, ohne dass es auffiel (push_sent=1 maskierte den
 *   Fehlversand). Neu: Flag nur, wenn (a) wirklich >=1 Push rausging ODER (b) der
 *   Admin gar kein Abo hat (nichts zuzustellen -> kein Endlos-Retry). Bei
 *   vorhandenem Abo + 0 gesendet (transienter Fehler) bleibt push_sent=0 -> der
 *   naechste Lauf holt nach. Abgelaufene Abos heilen sich selbst, da
 *   sendToSubscriptions() expired Subscriptions automatisch loescht.
 * v1.2 (2026-05-02): Anti-Halluzination-Regel fuer Affiliate-Chancen verschaerft.
 * v1.1 (2026-05-02): + AffiliateGapAnalyzer (nur morning) — schlaegt fehlende
 * Affiliate-Produkte vor, wenn Community-Themen unbeantwortet bleiben.
 */

$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (strpos($line, '=') !== false) putenv($line);
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\AiService;
use Glulando\Services\PushService;
use Glulando\Services\AffiliateGapAnalyzer;
use Glulando\Controllers\PushPreferencesController;

$db   = Database::getInstance();
$ai   = new AiService();
$push = new PushService();

// CLI-Argument: --type=morning|midday|evening
$type = 'morning';
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--type=')) {
        $t = substr($arg, 7);
        if (in_array($t, ['morning', 'midday', 'evening'])) $type = $t;
    }
}

// Auto-Erkennung falls kein Argument
if (!isset($argv[1])) {
    $hour = (int) date('G');
    if ($hour >= 17)     $type = 'evening';
    elseif ($hour >= 11) $type = 'midday';
    else                 $type = 'morning';
}

$typeLabels = ['morning' => 'Morgen', 'midday' => 'Mittag', 'evening' => 'Abend'];
echo "[Briefing:{$type}] Start " . date('Y-m-d H:i:s') . "\n";

$webapps = $db->query(
    "SELECT w.id, w.name, w.tenant_id, wc.balance as credits
     FROM webapps w
     JOIN webapp_credits wc ON wc.webapp_id = w.id
     WHERE w.status = 'active' AND wc.balance > 5
     ORDER BY w.id"
);

if (empty($webapps)) {
    echo "[Briefing] Keine aktiven WebApps.\n";
    exit(0);
}

$today = date('Y-m-d');

foreach ($webapps as $wa) {
    $wid = (int) $wa->id;
    $tid = (int) $wa->tenant_id;

    // Bereits generiert?
    $existing = $db->queryOne(
        "SELECT id, push_sent FROM admin_daily_briefings WHERE webapp_id = ? AND briefing_date = ? AND briefing_type = ?",
        [$wid, $today, $type]
    );

    if ($existing) {
        // Falls bereits erzeugt aber Push noch nicht versendet wurde -> Push nachholen
        if ((int)$existing->push_sent === 0) {
            $row = $db->queryOne("SELECT briefing_text FROM admin_daily_briefings WHERE id = ?", [$existing->id]);
            $admin = $db->queryOne("SELECT id, first_name, name FROM users WHERE tenant_id = ? AND role = 'admin' LIMIT 1", [$tid]);
            if ($row && $admin) {
                echo "[Briefing] WebApp {$wid} — {$type} bereits vorhanden, aber Push noch offen. Sende nach...\n";
                sendBriefingPush($db, $push, $admin, $wid, $type, $typeLabels[$type], $row->briefing_text);
            }
        } else {
            echo "[Briefing] WebApp {$wid} ({$wa->name}) — {$type} bereits vorhanden, skip.\n";
        }
        continue;
    }

    echo "[Briefing] WebApp {$wid} ({$wa->name}) — sammle Daten...\n";

    try {
        $snapshot = collectSnapshot($db, $wid, $tid, $type);
        $prompt   = buildBriefingPrompt($snapshot, $wa->name, $type);
        $admin    = $db->queryOne(
            "SELECT id, first_name, name FROM users WHERE tenant_id = ? AND role = 'admin' LIMIT 1",
            [$tid]
        );
        $adminName = $admin->first_name ?? ($admin->name ?? 'Admin');

        $model  = $ai->resolveModel($wid, 'coaching');
        $result = $ai->chat(
            $prompt,
            [['role' => 'user', 'content' => "Erstelle das {$typeLabels[$type]}-Briefing fuer {$adminName}."]],
            $model, $wid, 0.75, 800
        );

        $db->insert(
            "INSERT INTO admin_daily_briefings (webapp_id, briefing_date, briefing_type, snapshot_json, briefing_text, model_used, tokens_used)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$wid, $today, $type, json_encode($snapshot, JSON_UNESCAPED_UNICODE), $result['content'], $result['model'], $result['tokens_used']]
        );

        echo "[OK] WebApp {$wid} — {$type}-Briefing gespeichert ({$result['model']}, {$result['tokens_used']} Tokens)\n";

        // Push-Notification senden
        sendBriefingPush($db, $push, $admin, $wid, $type, $typeLabels[$type], $result['content']);

    } catch (\Throwable $e) {
        echo "[FAIL] WebApp {$wid}: " . $e->getMessage() . "\n";
    }
}

echo "[Briefing:{$type}] Fertig " . date('Y-m-d H:i:s') . "\n";

/* ── Push-Notification ───────────────────────────────────────── */

function sendBriefingPush(Database $db, PushService $push, ?object $admin, int $wid, string $type, string $label, string $briefingText): void
{
    if (!$admin || empty($admin->id)) return;
    $adminId = (int) $admin->id;

    // v1.5: Admin hat Briefing-Pushes abgeschaltet (Preference 'admin_pushes').
    // Briefing bleibt im Dashboard sichtbar; push_sent=1 verhindert Nachsenden.
    if (!PushPreferencesController::userWants($adminId, 'admin_pushes')) {
        $db->execute(
            "UPDATE admin_daily_briefings SET push_sent = 1 WHERE webapp_id = ? AND briefing_date = ? AND briefing_type = ?",
            [$wid, date('Y-m-d'), $type]
        );
        echo "[Push] Admin {$adminId}: Briefing-Push deaktiviert — kein Push.\n";
        return;
    }

    // FIX v2: Nur bei MORNING den Aktiv-Check machen (30 Min Toleranz),
    // Midday/Evening werden IMMER gepusht — das sind gezielte Tages-Updates
    if ($type === 'morning') {
        $recent = $db->queryOne(
            "SELECT id FROM users WHERE id = ? AND last_login_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)",
            [$adminId]
        );
        if ($recent) {
            echo "[Push] Admin {$adminId} ist gerade aktiv (morning) — kein Push.\n";
            return;
        }
    }

    // Ersten Satz des Briefings als Push-Body
    $firstSentence = strtok(strip_tags($briefingText), ".\n");
    $body = mb_substr(trim($firstSentence), 0, 120);

    $payload = [
        'title'   => "{$label}-Briefing bereit",
        'body'    => $body,
        'url'     => '/admin/home',
        'icon'    => '/assets/img/icon-192.png',
        'tag'     => "briefing-{$type}",
        'actions' => [
            ['action' => 'view', 'title' => 'Jetzt lesen'],
        ],
        'actionUrls' => ['view' => '/admin/home'],
    ];

    $result = $push->sendToUser($adminId, $wid, $payload);
    $sent   = (int)($result['sent'] ?? 0);

    // FIX v1.4: Fallback auf Abos des Admins auf ANDEREN WebApps.
    // Grund: Abo wurde unter alter/geloeschter webapp_id registriert -> der
    // webapp-gescopte Versand findet nichts. Klappt der Fallback, wird die
    // webapp_id dauerhaft korrigiert (Selbstheilung, einmalig).
    if ($sent === 0) {
        try {
            $foreign = $db->query(
                "SELECT * FROM push_subscriptions WHERE user_id = ? AND webapp_id <> ?",
                [$adminId, $wid]
            );
            if (!empty($foreign)) {
                $res2 = $push->sendToSubscriptionList($wid, $foreign, $payload);
                $sent = (int)($res2['sent'] ?? 0);
                if ($sent > 0) {
                    $db->execute(
                        "UPDATE push_subscriptions SET webapp_id = ? WHERE user_id = ? AND webapp_id <> ?",
                        [$wid, $adminId, $wid]
                    );
                    echo "[Push] Fallback: {$sent} Push(es) ueber Fremd-Abo gesendet — webapp_id auf {$wid} korrigiert.\n";
                } else {
                    echo "[Push] Fallback: " . count($foreign) . " Fremd-Abo(s) gefunden, aber 0 zustellbar.\n";
                }
            }
        } catch (\Throwable $e) {
            error_log('[Briefing] Push-Fallback fehlgeschlagen: ' . $e->getMessage());
        }
    }

    echo "[Push] Admin {$adminId}: {$sent} Push(es) gesendet.\n";

    // FIX v1.3/v1.4: push_sent nur setzen, wenn wirklich gesendet ODER der Admin
    // GAR KEIN Abo hat (webapp-uebergreifend geprueft, sonst Endlos-Nachsenden).
    // Bei vorhandenem Abo + 0 gesendet (transienter Fehler) Flag auf 0 lassen
    // -> naechster Lauf versucht erneut.
    $subRow = $db->queryOne(
        "SELECT COUNT(*) AS c FROM push_subscriptions WHERE user_id = ?",
        [$adminId]
    );
    $hasSub = (int)($subRow->c ?? 0);

    if ($sent > 0 || $hasSub === 0) {
        $db->execute(
            "UPDATE admin_daily_briefings SET push_sent = 1 WHERE webapp_id = ? AND briefing_date = ? AND briefing_type = ?",
            [$wid, date('Y-m-d'), $type]
        );
        if ($sent === 0 && $hasSub === 0) {
            echo "[WARN] Admin {$adminId} hat KEIN Push-Abo (keine WebApp) — Briefing als erledigt markiert, kein Retry. Admin muss Benachrichtigungen in der App aktivieren.\n";
            error_log("[Briefing] WARN: Admin {$adminId} (WebApp {$wid}) hat kein Push-Abo — {$type}-Briefing ohne Push.");
        }
    } else {
        echo "[Push] Admin {$adminId}: 0 gesendet trotz {$hasSub} Abo(s) — push_sent bleibt 0 (Retry naechster Lauf).\n";
    }
}

/* ── Daten sammeln ───────────────────────────────────────────── */

function collectSnapshot(Database $db, int $wid, int $tid, string $type): array
{
    // Zeitfenster je nach Typ
    $sinceHours = match($type) {
        'morning' => 12, // Nacht: 19:00-06:00
        'midday'  => 7,  // Morgen: 06:00-13:00
        'evening' => 6,  // Nachmittag: 13:00-19:00
    };

    $m = $db->queryOne(
        "SELECT COUNT(*) as total,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL {$sinceHours} HOUR) THEN 1 ELSE 0 END) as new_period,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) as new_24h,
                SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL {$sinceHours} HOUR) THEN 1 ELSE 0 END) as active_period,
                SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) as active_24h,
                SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d,
                SUM(CASE WHEN last_login_at < DATE_SUB(NOW(), INTERVAL 14 DAY) OR last_login_at IS NULL THEN 1 ELSE 0 END) as inactive_14d
         FROM users WHERE tenant_id = ? AND role IN ('member','free')", [$tid]
    );

    $newMembers = $db->query(
        "SELECT name, first_name, email FROM users
         WHERE tenant_id = ? AND role IN ('member','free') AND created_at >= DATE_SUB(NOW(), INTERVAL {$sinceHours} HOUR)
         ORDER BY created_at DESC LIMIT 5", [$tid]
    );
    $newNames = array_map(fn($r) => ($r->first_name ?? $r->name ?? $r->email), $newMembers ?: []);

    $c = $db->queryOne(
        "SELECT (SELECT COUNT(*) FROM courses WHERE webapp_id=? AND status='published') as courses,
                (SELECT COUNT(*) FROM webinars WHERE webapp_id=?) as webinars,
                (SELECT COUNT(*) FROM funnels WHERE webapp_id=?) as funnels,
                (SELECT COUNT(*) FROM landing_pages WHERE webapp_id=?) as lps",
        [$wid, $wid, $wid, $wid]
    );

    $act = $db->queryOne(
        "SELECT (SELECT COUNT(*) FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL {$sinceHours} HOUR)) as posts,
                (SELECT COUNT(*) FROM comments WHERE post_id IN (SELECT id FROM posts WHERE webapp_id=?) AND created_at>=DATE_SUB(NOW(),INTERVAL {$sinceHours} HOUR)) as comments,
                (SELECT COUNT(*) FROM chat_messages WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL {$sinceHours} HOUR)) as chats,
                (SELECT COUNT(*) FROM support_tickets WHERE webapp_id=? AND status='open') as open_tickets",
        [$wid, $wid, $wid, $wid]
    );

    $cr = $db->queryOne(
        "SELECT wc.balance,
                COALESCE(SUM(CASE WHEN ct.type='usage' AND ct.created_at>=DATE_SUB(NOW(),INTERVAL {$sinceHours} HOUR) THEN ABS(ct.amount) ELSE 0 END),0) as used_period,
                COALESCE(SUM(CASE WHEN ct.type='usage' AND ct.created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR) THEN ABS(ct.amount) ELSE 0 END),0) as used_24h
         FROM webapp_credits wc
         LEFT JOIN credit_transactions ct ON ct.webapp_id=wc.webapp_id
         WHERE wc.webapp_id=? GROUP BY wc.balance", [$wid]
    );

    $topFeatures = $db->query(
        "SELECT feature_key, SUM(ABS(amount)) as total_used, COUNT(*) as cnt
         FROM credit_transactions
         WHERE webapp_id=? AND type='usage' AND created_at>=DATE_SUB(NOW(),INTERVAL {$sinceHours} HOUR)
         GROUP BY feature_key ORDER BY total_used DESC LIMIT 5", [$wid]
    );

    $fl = $db->queryOne(
        "SELECT COUNT(*) as leads FROM funnel_leads WHERE webapp_id=? AND entered_at>=DATE_SUB(NOW(),INTERVAL {$sinceHours} HOUR)", [$wid]
    );

    $prevBriefing = $db->queryOne(
        "SELECT snapshot_json FROM admin_daily_briefings WHERE webapp_id = ? AND NOT (briefing_date = ? AND briefing_type = ?) ORDER BY created_at DESC LIMIT 1",
        [$wid, date('Y-m-d'), $type]
    );
    $prevSnapshot = $prevBriefing ? (json_decode($prevBriefing->snapshot_json, true) ?: []) : [];

    // Affiliate-Luecken nur beim Morning-Briefing — analysiert letzte 7 Tage Member-Posts
    $affiliateGaps = [];
    if ($type === 'morning') {
        try {
            $affiliateGaps = (new AffiliateGapAnalyzer())->getGapsForBriefing($wid);
        } catch (\Throwable $e) {
            error_log('[Briefing] AffiliateGapAnalyzer fehlgeschlagen: ' . $e->getMessage());
        }
    }

    $anomalies = [];
    $bal = (int)($cr->balance ?? 0);
    if ($bal === 0)                $anomalies[] = "DRINGEND: 0 Credits — KI-Features gesperrt.";
    elseif ($bal > 0 && $bal < 50) $anomalies[] = "Nur {$bal} Credits verbleibend!";
    if ((int)($act->open_tickets ?? 0) > 0) $anomalies[] = (int)$act->open_tickets . " offene Support-Tickets.";
    $inactive = (int)($m->inactive_14d ?? 0);
    if ($inactive > 0) $anomalies[] = "{$inactive} Members seit 14+ Tagen inaktiv.";
    if ((int)($m->active_period ?? 0) === 0 && (int)($m->total ?? 0) > 0) $anomalies[] = "Keine Member-Aktivitaet im Zeitfenster.";

    return [
        'type'              => $type,
        'since_hours'       => $sinceHours,
        'members_total'     => (int)($m->total ?? 0),
        'members_new'       => (int)($m->new_period ?? 0),
        'members_new_24h'   => (int)($m->new_24h ?? 0),
        'members_active'    => (int)($m->active_period ?? 0),
        'members_active_24h'=> (int)($m->active_24h ?? 0),
        'members_inactive'  => $inactive,
        'new_member_names'  => $newNames,
        'courses'           => (int)($c->courses ?? 0),
        'webinars'          => (int)($c->webinars ?? 0),
        'funnels'           => (int)($c->funnels ?? 0),
        'landing_pages'     => (int)($c->lps ?? 0),
        'posts'             => (int)($act->posts ?? 0),
        'comments'          => (int)($act->comments ?? 0),
        'chats'             => (int)($act->chats ?? 0),
        'leads'             => (int)($fl->leads ?? 0),
        'open_tickets'      => (int)($act->open_tickets ?? 0),
        'credits_balance'   => $bal,
        'credits_used'      => (int)($cr->used_period ?? 0),
        'credits_used_24h'  => (int)($cr->used_24h ?? 0),
        'top_features'      => array_map(fn($f) => $f->feature_key.': '.(int)$f->total_used.' Cr ('.(int)$f->cnt.'x)', $topFeatures ?: []),
        'anomalies'         => $anomalies,
        'affiliate_gaps'    => $affiliateGaps,
        'prev_members_total'=> (int)($prevSnapshot['members_total'] ?? 0),
        'prev_credits'      => (int)($prevSnapshot['credits_balance'] ?? 0),
    ];
}

/* ── Prompt bauen ────────────────────────────────────────────── */

function buildBriefingPrompt(array $s, string $appName, string $type): string
{
    $now  = new DateTime('now', new DateTimeZone('Europe/Berlin'));
    $days = ['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];
    $timeLabel = $days[(int)$now->format('w')] . ', ' . $now->format('d.m.Y');

    $periodLabel = match($type) {
        'morning' => 'Ueber Nacht (letzte 12h)',
        'midday'  => 'Heute Vormittag (letzte 7h)',
        'evening' => 'Heute Nachmittag (letzte 6h)',
    };

    $typeInstruction = match($type) {
        'morning' => 'Starte mit der wichtigsten Zahl. Was ist ueber Nacht passiert? 2-3 priorisierte Handlungsempfehlungen fuer den Tag. Wenn AFFILIATE-CHANCEN vorhanden sind: erwaehne EINE davon konkret als Tipp.',
        'midday'  => 'Wie laeuft der Tag bisher? Was wurde erreicht seit heute Morgen? Worauf soll der Admin heute Nachmittag fokussieren? Vergleiche mit den Morgendaten.',
        'evening' => 'Tages-Zusammenfassung: Was lief gut, was nicht? Kennzahlen des Tages. Was sollte morgen angegangen werden? Kurze Anerkennung wenn etwas gut lief.',
    };

    $delta = '';
    if ($s['prev_members_total'] > 0) {
        $diff = $s['members_total'] - $s['prev_members_total'];
        if ($diff !== 0) $delta .= "Members-Delta: " . ($diff > 0 ? "+{$diff}" : $diff) . " seit letztem Briefing. ";
    }
    if ($s['prev_credits'] > 0) {
        $cdiff = $s['credits_balance'] - $s['prev_credits'];
        if ($cdiff !== 0) $delta .= "Credits-Delta: " . ($cdiff > 0 ? "+{$cdiff}" : $cdiff) . ". ";
    }

    $lines = [
        "=== {$appName} — {$periodLabel} ({$timeLabel}) ===",
        "",
        "MEMBERS: {$s['members_total']} gesamt | {$s['members_new']} neu | {$s['members_active']} aktiv (Zeitfenster) | {$s['members_active_24h']} aktiv (24h) | {$s['members_inactive']} inaktiv (14d+)",
    ];
    if (!empty($s['new_member_names'])) $lines[] = "Neue Members: " . implode(', ', $s['new_member_names']);
    $lines[] = "CONTENT: {$s['courses']} Kurse | {$s['webinars']} Webinare | {$s['funnels']} Funnels | {$s['landing_pages']} LPs";
    $lines[] = "AKTIVITAET ({$periodLabel}): {$s['posts']} Posts | {$s['comments']} Kommentare | {$s['chats']} KI-Chats | {$s['leads']} Leads";
    $lines[] = "CREDITS: {$s['credits_balance']} Guthaben | {$s['credits_used']} verbraucht (Zeitfenster) | {$s['credits_used_24h']} gesamt heute";
    if (!empty($s['top_features'])) $lines[] = "TOP-FEATURES: " . implode(' | ', $s['top_features']);
    if ($delta) $lines[] = "VERAENDERUNG: {$delta}";
    if (!empty($s['anomalies'])) $lines[] = "!!! PRIORITAETEN: " . implode(' | ', $s['anomalies']);

    if (!empty($s['affiliate_gaps'])) {
        $gapLines = ["AFFILIATE-CHANCEN (Themen aus Community ohne passendes Produkt im Katalog):"];
        foreach ($s['affiliate_gaps'] as $g) {
            $gapLines[] = "  - {$g['theme']} | {$g['reason']} | DS24-Suche: {$g['search_terms']}";
        }
        $lines[] = implode("\n", $gapLines);
    }

    $dataBlock = implode("\n", $lines);

    return <<<PROMPT
Du bist ein Business-Intelligence-Assistent fuer einen Online-Coach/Creator.
Erstelle ein kurzes, priorisiertes Briefing basierend auf den aktuellen Daten.

KONTEXT: Dies ist das {$periodLabel}-Briefing.
{$typeInstruction}

REGELN:
- Deutsch, du-Form. Direkt, keine generischen Floskeln.
- Anomalien/Probleme ZUERST nennen.
- Konkrete Zahlen verwenden, nicht vage sein.
- Vergleiche mit vorherigen Daten wo moeglich.
- Max 200 Woerter. Kein Markdown-Header-Spam.
- Affiliate-Chancen (falls vorhanden) als konkreten Tipp einbauen, nicht als reine Aufzaehlung.
- KRITISCH bei Affiliate-Chancen: Verwende AUSSCHLIESSLICH die Begriffe aus "DS24-Suche". Erfinde KEINE konkreten Produktnamen, Hersteller oder Marken. Der Admin sucht selbst auf Digistore24. Beispielformulierung: "Members fragen oft zu {{theme}} — du koenntest auf DS24 nach '{{search_terms}}' suchen und ein passendes Produkt aufnehmen."
- Abschluss: 2-3 Aktions-Chips als ##ACTIONS##[{{"label":"...","action":"navigate","target":"ROUTE"}}]##ACTIONS##
- Erlaubte Routen: /admin/members, /admin/courses, /admin/funnels, /admin/credits, /admin/analytics, /admin/support, /admin/webinars, /admin/push, /admin/contentflow, /admin/affiliate-products
- action="followup": target ist ein Folgeprompt-Text.
- Max 3 Aktionen.
- Wenn Affiliate-Chancen vorhanden: EINE Action soll target="/admin/affiliate-products" mit Label wie "Produkt aufnehmen" oder "Affiliate-Liste".

{$dataBlock}
PROMPT;
}
