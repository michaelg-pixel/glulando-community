<?php
/**
 * MemberArFormFlowsController v1.0 (27.08.2026)
 *
 * Eine einzige Frage: welche Kampagne startet fuer welches Anmeldeformular?
 *
 * WARUM UEBERHAUPT: der Formular-Editor sagte bisher nicht, was nach der
 * Anmeldung passiert. Die Bindung entsteht an ganz anderer Stelle — im
 * Startelement "Anmeldung bestaetigt" einer Kampagne, ueber dessen
 * `form_id` (AutoresponderFlowSchema v1.3). Wer nur den Editor kennt, baut
 * ein Formular, veroeffentlicht es und wundert sich, dass nichts passiert.
 *
 * WARUM EIN SAMMELAUFRUF statt einer Abfrage je Formular: dreissig
 * Formulare waeren dreissig Anfragen. Die Zuordnung uebernimmt die
 * Oberflaeche, hier kommt die ganze Landkarte in einer Antwort.
 *
 * form_id = 0 heisst: die Kampagne startet fuer JEDE bestaetigte Anmeldung
 * des Mandanten, nicht nur fuer eines der Formulare. Das ist ein wichtiger
 * Unterschied und wird deshalb unveraendert durchgereicht.
 *
 * WARUM json_decode IN PHP und kein JSON_EXTRACT: `config` ist je nach
 * Migrationsstand TEXT oder JSON. JSON_EXTRACT auf TEXT ist in MySQL 8
 * ohne CAST nicht verlaesslich — und eine Kennzahlenanzeige darf nie an
 * einem Spaltentyp scheitern.
 *
 * Nur lesend, gegen webapp_id abgesichert, fail-silent.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;

class MemberArFormFlowsController
{
    /** GET /member/autoresponder/forms/flows */
    public function index(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $acc = AutoresponderAccountService::forUser((int)$user->sub);
        if (!$acc) { Response::error('Kein Autoresponder-Zugang vorhanden.', 403); return; }

        $links = [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT f.id, f.name, f.status, n.config
                   FROM ar_flow_nodes n
                   JOIN ar_flows f ON f.id = n.flow_id
                  WHERE f.webapp_id = ? AND n.type = 'start_doi'
                  ORDER BY f.id DESC",
                [(int)$acc->webapp_id]
            ) ?: [];

            foreach ($rows as $r) {
                $cfg = json_decode((string)($r->config ?? '{}'), true);
                $links[] = [
                    'id'      => (int)$r->id,
                    'name'    => (string)$r->name,
                    'status'  => (string)$r->status,
                    'form_id' => is_array($cfg) ? max(0, (int)($cfg['form_id'] ?? 0)) : 0,
                ];
            }
        } catch (\Throwable $e) {
            error_log('[ArFormFlows] index: ' . $e->getMessage());
        }

        Response::success(['links' => $links]);
    }
}
