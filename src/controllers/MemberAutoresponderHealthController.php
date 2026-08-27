<?php
/**
 * MemberAutoresponderHealthController v1.1 (27.08.2026)
 *
 * v1.1: + `warmup` in der Antwort (ArWarmupService::state). Das Aufwaermen
 *       begrenzt die Tagesmenge und stoppt bei schlechten Quoten. Ohne
 *       Anzeige waere genau das der Fall, in dem der Kunde "es kommt nichts
 *       an" meldet, obwohl das System absichtlich bremst. Der Aufruf sitzt
 *       hier und nicht in einem eigenen Endpunkt, weil er dieselbe Frage
 *       beantwortet wie der Rest der Seite.
 *
 * Bereich "Zustellbarkeit": Versandkontingent, Bounce- und Beschwerdequote,
 * Sperrliste, Aufwaermstufe.
 *
 * WARUM EIGENER BEREICH: ArMailSender pausiert den Versand bei erschoepftem
 * Monatskontingent und ueberspringt gesperrte Adressen. Beides passiert
 * bisher unsichtbar — der Kunde saehe nur, dass "nichts ankommt". Diese
 * Seite macht die Sperren aus dem Versandweg sichtbar, bevor sie greifen.
 *
 * NUR GEMESSENE WERTE: Quoten werden erst ab 20 einwilligenden Kontakten
 * berechnet (darunter ist jede Quote Zufall) und sonst als null geliefert.
 * Die Oberflaeche unterscheidet dadurch "noch keine Daten" von "0 Prozent".
 *
 * MANDANTENGRENZE: alles filtert auf die webapp_id aus dem
 * autoresponder_accounts-Eintrag des angemeldeten Nutzers. Die Sperrliste
 * ist systemweit eindeutig (eine Zeile je Adresse) — gezeigt werden aber
 * ausschliesslich Adressen, die als Kontakt im eigenen Mandanten liegen.
 * Sonst waeren fremde Adressen sichtbar.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArMailSender;
use Glulando\Services\ArWarmupService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderStatsService;

class MemberAutoresponderHealthController
{
    /** Unter dieser Zahl ist jede Quote Zufall (wie im AutoresponderStatsService). */
    private const MIN_BASE = 20;

    private const PAGE = 25;

    /** GET /member/autoresponder/health */
    public function show(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $wid    = (int)$acc->webapp_id;
        $status = (string)($_GET['status'] ?? '');
        if (!in_array($status, ['bounced', 'complained', 'unsubscribed'], true)) $status = '';

        $offset = max(0, (int)($_GET['offset'] ?? 0));
        $ready  = ArMailSender::ready($acc);
        $counts = $this->counts($wid);
        $list   = $this->blocked($wid, $status, $offset);

        Response::success([
            'mails'         => $this->mails($acc),
            'contacts'      => $counts,
            'rates'         => $this->rates($counts),
            'warmup'        => ArWarmupService::state($acc),
            'send_ready'    => !empty($ready['ok']),
            'reason'        => (string)($ready['reason'] ?? ''),
            'blocked'       => $list['rows'],
            'blocked_total' => $list['total'],
            'limit'         => self::PAGE,
        ]);
    }

    // ────────────────────────────────────────────── intern

    /** Versandkontingent des laufenden Monats. */
    private function mails(object $acc): array
    {
        $u = ArMailSender::usage($acc);
        $u['pct'] = $u['limit'] > 0
            ? min(100, (int)round($u['used'] / $u['limit'] * 100))
            : 0;
        $u['month'] = date('Y-m');
        return $u;
    }

    /**
     * Kontakte nach Status. `base` zaehlt nur Adressen mit Einwilligung —
     * das ist die Grundgesamtheit, auf die sich die Quoten beziehen.
     */
    private function counts(int $webappId): array
    {
        $out = ['total' => 0, 'base' => 0, 'confirmed' => 0,
                'unsubscribed' => 0, 'bounced' => 0, 'complained' => 0];
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT COUNT(*) AS total,
                        SUM(consent_at IS NOT NULL)    AS base,
                        SUM(status = 'confirmed')      AS confirmed,
                        SUM(status = 'unsubscribed')   AS unsub,
                        SUM(status = 'bounced')        AS bounced,
                        SUM(status = 'complained')     AS complained
                   FROM contacts WHERE webapp_id = ?",
                [$webappId]
            );
            if ($r) {
                $out = [
                    'total'        => (int)$r->total,
                    'base'         => (int)($r->base ?? 0),
                    'confirmed'    => (int)($r->confirmed ?? 0),
                    'unsubscribed' => (int)($r->unsub ?? 0),
                    'bounced'      => (int)($r->bounced ?? 0),
                    'complained'   => (int)($r->complained ?? 0),
                ];
            }
        } catch (\Throwable $e) {
            error_log('[ARHealth] counts: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Quoten aus den bereits geholten Zahlen — keine zweite Abfrage.
     * null bedeutet "noch nicht messbar", nicht "null Prozent".
     */
    private function rates(array $c): array
    {
        $base = (int)($c['base'] ?? 0);
        $out = [
            'bounce'         => null,
            'complaint'      => null,
            'warn'           => false,
            'measurable'     => $base >= self::MIN_BASE,
            'min_base'       => self::MIN_BASE,
            'bounce_warn'    => AutoresponderStatsService::BOUNCE_WARN,
            'complaint_warn' => AutoresponderStatsService::COMPLAINT_WARN,
        ];
        if (!$out['measurable']) return $out;

        $out['bounce']    = round(((int)$c['bounced'] / $base) * 100, 2);
        $out['complaint'] = round(((int)$c['complained'] / $base) * 100, 2);
        $out['warn'] = $out['bounce'] >= AutoresponderStatsService::BOUNCE_WARN
                    || $out['complaint'] >= AutoresponderStatsService::COMPLAINT_WARN;
        return $out;
    }

    /**
     * Gesperrte und abgemeldete Adressen des Mandanten, neueste zuerst.
     *
     * Der Grund kommt per LEFT JOIN aus der Sperrliste. Fehlt die Zeile
     * (z. B. Abmeldung ueber den Link, ohne Anbieter-Ereignis), bleibt das
     * Feld leer — der Status allein ist dann die Auskunft.
     */
    private function blocked(int $webappId, string $status, int $offset): array
    {
        $where = "c.webapp_id = ? AND c.status IN ('bounced','complained','unsubscribed')";
        $args  = [$webappId];
        if ($status !== '') {
            $where = "c.webapp_id = ? AND c.status = ?";
            $args  = [$webappId, $status];
        }

        $rows = [];
        $total = 0;
        try {
            $db = Database::getInstance();

            $t = $db->queryOne("SELECT COUNT(*) AS c FROM contacts c WHERE {$where}", $args);
            $total = $t ? (int)$t->c : 0;

            $limit = self::PAGE;
            $off   = (int)$offset;
            $res = $db->query(
                "SELECT c.id, c.email, c.name, c.status, c.updated_at,
                        s.reason AS s_reason, s.detail AS s_detail
                   FROM contacts c
                   LEFT JOIN mail_suppression s ON s.email = c.email
                  WHERE {$where}
                  ORDER BY c.updated_at DESC
                  LIMIT {$limit} OFFSET {$off}",
                $args
            ) ?: [];

            foreach ($res as $r) {
                $rows[] = [
                    'id'     => (int)$r->id,
                    'email'  => (string)$r->email,
                    'name'   => $r->name !== null ? (string)$r->name : '',
                    'status' => (string)$r->status,
                    'at'     => $r->updated_at !== null ? (string)$r->updated_at : null,
                    'reason' => $r->s_reason !== null ? (string)$r->s_reason : '',
                    'detail' => $r->s_detail !== null ? mb_substr((string)$r->s_detail, 0, 120) : '',
                ];
            }
        } catch (\Throwable $e) {
            error_log('[ARHealth] blocked: ' . $e->getMessage());
        }

        return ['rows' => $rows, 'total' => $total];
    }

    private function account(): ?object
    {
        $acc = AutoresponderAccountService::forUser($this->userId());
        if (!$acc) {
            Response::error('Kein Autoresponder-Zugang vorhanden.', 403);
            return null;
        }
        return $acc;
    }

    private function userId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        return (int)$user->sub;
    }
}
