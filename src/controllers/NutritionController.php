<?php
/**
 * NutritionController v1.0 (31.07.2026)
 * Ernaehrungs-Journal als Erweiterung des Erfolgs-Tagebuchs. Schreibt in die
 * BESTEHENDE Zeile in diary_entries (Spalten meals, water_ml, nutrition_ai) —
 * kein zweites Modul, kein zweiter Check-in, ein Streak.
 *
 * DSGVO Art. 9: Ernaehrungsdaten sind Gesundheitsdaten. Ohne protokollierte
 * Einwilligung (consent_log, Typ 'health_nutrition') wird NICHTS geschrieben
 * und nichts an die KI gegeben. Widerruf jederzeit; Art. 17 ueber deleteData()
 * — loescht nur die Ernaehrungsdaten, das Tagebuch bleibt bestehen.
 *
 * EU AI Act Art. 50: Die Wochenanalyse ist KI-generiert; das Frontend labelt
 * sie mit dem KI-Badge. Alle Prompts laufen ueber DiarySafetyHelper (keine
 * Kalorien, keine Bewertung, kein Lob fuer Restriktion).
 *
 * Endpoints (Auth):
 *   GET    /nutrition/status   Einwilligung + heutiger Eintrag
 *   POST   /nutrition/consent  Einwilligung erteilen/widerrufen
 *   POST   /nutrition/entry    Mahlzeiten + Wasser speichern (Upsert pro Tag)
 *   GET    /nutrition/week     KI-Wochenanalyse (1x taeglich gecacht)
 *   DELETE /nutrition/data     Alle Ernaehrungsdaten loeschen (Art. 17)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiServiceHelper;
use Glulando\Services\DiarySafetyHelper;

class NutritionController
{
    /** Version des Einwilligungstextes — bei Textaenderung hochzaehlen. */
    private const CONSENT_VERSION = '1.0';
    private const CONSENT_TYPE    = 'health_nutrition';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ── STATUS ──
    public function status(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;

        $consent = $this->hasConsent($uid);
        $today = null; $hasData = false;

        if ($consent) {
            $row = $this->db->queryOne(
                "SELECT meals, water_ml, nutrition_ai FROM diary_entries
                 WHERE user_id = ? AND webapp_id = ? AND entry_date = CURDATE()",
                [$uid, $wid]
            );
            if ($row) {
                $today = [
                    'meals'    => $this->decodeMeals($row->meals ?? null),
                    'water_ml' => $row->water_ml !== null ? (int)$row->water_ml : null,
                ];
            }
            $cnt = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM diary_entries
                 WHERE user_id = ? AND webapp_id = ? AND meals IS NOT NULL",
                [$uid, $wid]
            );
            $hasData = (int)($cnt->c ?? 0) > 0;
        }

        Response::success([
            'consent'         => $consent,
            'consent_version' => self::CONSENT_VERSION,
            'today'           => $today,
            'has_data'        => $hasData,
        ]);
    }

    // ── EINWILLIGUNG ──
    public function consent(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub;
        $d = $this->json();
        $accept = !empty($d['accept']);

        $this->db->execute(
            "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $uid,
                (int)($webapp->tenant_id ?? 0) ?: null,
                self::CONSENT_TYPE,
                self::CONSENT_VERSION,
                $accept ? 'accepted' : 'revoked',
                mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500) ?: null,
            ]
        );

        // Widerruf: Daten sofort entfernen — Einwilligung ist die einzige
        // Rechtsgrundlage, ohne sie duerfen sie nicht weiter gespeichert bleiben.
        if (!$accept) $this->purge($uid, (int)$webapp->id);

        Response::success(
            ['consent' => $accept],
            $accept ? 'Einwilligung gespeichert.' : 'Einwilligung widerrufen — deine Ernährungsdaten wurden gelöscht.'
        );
    }

    // ── EINTRAG (Upsert pro Tag) ──
    public function entry(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;

        if (!$this->hasConsent($uid)) {
            Response::error('Bitte willige zuerst in die Verarbeitung deiner Ernährungsdaten ein.', 403);
            return;
        }

        $d = $this->json();
        $in = is_array($d['meals'] ?? null) ? $d['meals'] : [];
        $meals = [];
        foreach (['b', 'l', 'd', 's'] as $k) {
            $v = $this->txt($in[$k] ?? null);
            if ($v !== null) $meals[$k] = $v;
        }
        $water = null;
        if (isset($d['water_ml']) && $d['water_ml'] !== '') {
            $w = (int)$d['water_ml'];
            if ($w >= 0 && $w <= 10000) $water = $w;
        }
        if (!$meals && $water === null) { Response::error('Nichts zu speichern.', 422); return; }

        $mealsJson = $meals ? json_encode($meals, JSON_UNESCAPED_UNICODE) : null;

        $existing = $this->db->queryOne(
            "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = CURDATE()",
            [$uid, $wid]
        );
        if ($existing) {
            $this->db->execute(
                "UPDATE diary_entries SET meals = COALESCE(?, meals), water_ml = COALESCE(?, water_ml) WHERE id = ?",
                [$mealsJson, $water, (int)$existing->id]
            );
            $entryId = (int)$existing->id;
        } else {
            $entryId = $this->db->insert(
                "INSERT INTO diary_entries (webapp_id, user_id, entry_date, meals, water_ml)
                 VALUES (?, ?, CURDATE(), ?, ?)",
                [$wid, $uid, $mealsJson, $water]
            );
        }

        Response::success(['entry_id' => $entryId], 'Gespeichert.');
    }

    // ── KI-WOCHENANALYSE (1x taeglich gecacht) ──
    public function week(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;

        if (!$this->hasConsent($uid)) { Response::error('Keine Einwilligung.', 403); return; }

        // Cache: nutrition_ai des heutigen Eintrags
        $today = $this->db->queryOne(
            "SELECT id, nutrition_ai FROM diary_entries
             WHERE user_id = ? AND webapp_id = ? AND entry_date = CURDATE()",
            [$uid, $wid]
        );
        if ($today && !empty($today->nutrition_ai)) {
            Response::success(['analysis' => $today->nutrition_ai, 'cached' => true]);
            return;
        }

        $rows = $this->db->query(
            "SELECT entry_date, meals, water_ml, weight, energy, mood, hunger, sleep
             FROM diary_entries
             WHERE user_id = ? AND webapp_id = ? AND entry_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
               AND meals IS NOT NULL
             ORDER BY entry_date ASC",
            [$uid, $wid]
        );
        if (count($rows) < 3) {
            Response::success(['analysis' => null, 'cached' => false],
                "Ab 3 Tagen mit Einträgen erkennen wir erste Muster.");
            return;
        }

        $lines = [];
        foreach ($rows as $r) {
            $m = $this->decodeMeals($r->meals);
            $lines[] = sprintf(
                "%s | Früh: %s | Mittag: %s | Abend: %s | Snacks: %s | Wasser: %s ml | Energie: %s/5 | Stimmung: %s/5 | Hunger: %s/5 | Schlaf: %s/5",
                $r->entry_date,
                $m['b'] ?: '-', $m['l'] ?: '-', $m['d'] ?: '-', $m['s'] ?: '-',
                $r->water_ml ?? '-', $r->energy ?? '-', $r->mood ?? '-', $r->hunger ?? '-', $r->sleep ?? '-'
            );
        }

        // Sicherheits-Kontext (Tempo/Restriktion) aus denselben Zeilen
        $goalSafe = true;
        try {
            $g = $this->db->queryOne(
                "SELECT start_weight, target_weight, height_cm FROM diary_goals WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
            if ($g) {
                $chk = DiarySafetyHelper::targetCheck(
                    $g->start_weight !== null ? (float)$g->start_weight : null,
                    $g->target_weight !== null ? (float)$g->target_weight : null,
                    $g->height_cm !== null ? (int)$g->height_cm : null
                );
                $goalSafe = $chk['safe'];
            }
        } catch (\Throwable $e) { /* Default true */ }
        $note = DiarySafetyHelper::aiContextNote($goalSafe, $rows);
        if ($note !== '') $lines[] = $note;

        $system = "Du bist ein empathischer Ernährungs-Begleiter in einer Community. "
            . "Analysiere die Einträge der letzten Tage auf Deutsch (max. 130 Wörter): "
            . "1) EIN erkennbares Muster im Zusammenspiel von Essen, Energie, Schlaf und Hunger "
            . "(z.B. 'an Tagen ohne Frühstück war deine Energie niedriger'), "
            . "2) EINE Sache, die gut läuft, 3) EINE offene, freundliche Frage zum Nachdenken. "
            . "Direkte Anrede (Du), warm und wertfrei, kein Markdown, keine Aufzählung von Speisen.";

        $analysis = null;
        try {
            $r = AiServiceHelper::callRaw($wid, DiarySafetyHelper::withGuardrail($system), implode("\n", $lines), 0.7, 500);
            if (($r['success'] ?? false) && trim($r['content'] ?? '') !== '') {
                $analysis = trim(str_replace(['**', '##'], '', $r['content']));
            }
        } catch (\Throwable $e) { /* fail-silent */ }

        if ($analysis && $today) {
            $this->db->execute("UPDATE diary_entries SET nutrition_ai = ? WHERE id = ?", [$analysis, (int)$today->id]);
        }
        Response::success(['analysis' => $analysis, 'cached' => false]);
    }

    // ── LOESCHUNG (Art. 17) ──
    public function deleteData(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $this->purge((int)$user->sub, (int)$webapp->id);
        Response::success(['deleted' => true], 'Alle Ernährungsdaten wurden gelöscht.');
    }

    // ── INTERN ──

    /** Letzter Eintrag im consent_log entscheidet (accepted vs. revoked). */
    private function hasConsent(int $uid): bool
    {
        try {
            $r = $this->db->queryOne(
                "SELECT action FROM consent_log
                 WHERE user_id = ? AND consent_type = ?
                 ORDER BY created_at DESC, id DESC LIMIT 1",
                [$uid, self::CONSENT_TYPE]
            );
            return $r && $r->action === 'accepted';
        } catch (\Throwable $e) { return false; }
    }

    /** Entfernt alle Ernaehrungsdaten, laesst das Tagebuch unberuehrt. */
    private function purge(int $uid, int $wid): void
    {
        try {
            $this->db->execute(
                "UPDATE diary_entries SET meals = NULL, water_ml = NULL, nutrition_ai = NULL
                 WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
        } catch (\Throwable $e) { error_log('[Nutrition] purge: ' . $e->getMessage()); }
    }

    private function decodeMeals($json): array
    {
        $out = ['b' => '', 'l' => '', 'd' => '', 's' => ''];
        if (!$json) return $out;
        $a = json_decode((string)$json, true);
        if (!is_array($a)) return $out;
        foreach (array_keys($out) as $k) {
            if (!empty($a[$k]) && is_string($a[$k])) $out[$k] = $a[$k];
        }
        return $out;
    }

    private function txt($v): ?string
    {
        if ($v === null) return null;
        $s = trim((string)$v);
        return $s !== '' ? mb_substr($s, 0, 500) : null;
    }

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $userId = (int)$user->sub;
        $wid = $GLOBALS['webapp_id'] ?? null;
        $webapp = $wid
            ? $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid])
            : $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$userId]);
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
