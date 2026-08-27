<?php
/**
 * ArTrackController v1.1 (27.08.2026)
 *
 * v1.1: Fuehrt zu Digistore24 weitergeleitete Klicks eine Klick-Kennung
 *       mit (`cid`). Ohne sie kann Digistore24 einen spaeteren Kauf nicht
 *       zurueckmelden — die Messung endet sonst beim Klick.
 *       Bewusst hier und nicht in ArTrackingService: die Zaehlung selbst
 *       bleibt unberuehrt, und faellt die Kennung aus, geht der Klick
 *       trotzdem ans Ziel (siehe ArSalesService::withCid).
 *
 * Zaehlpixel und Klick-Weiterleitung fuer Kampagnen-Mails.
 *
 * Beide Endpunkte sind oeffentlich und muessen unter allen Umstaenden
 * antworten: das Pixel immer mit einem Bild, die Weiterleitung immer mit
 * einem Sprung ans Ziel. Ein Fehler in der Zaehlung darf einen Klick nie
 * ins Leere laufen lassen — der Empfaenger kann nichts dafuer.
 *
 * KEIN CACHING. Wird das Pixel zwischengespeichert, zaehlt nur die erste
 * Oeffnung und Zwischenspeicher der Anbieter verfaelschen den Rest.
 */

namespace Glulando\Controllers;

use Glulando\Services\ArTrackingService;
use Glulando\Services\ArSalesService;

class ArTrackController
{
    /** 1x1-Pixel, transparent. Bewusst im Code statt als Datei. */
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    /** GET /t/o/{token}.gif */
    public function open(array $params = []): void
    {
        $t = (string)($params['token'] ?? '');
        $t = preg_replace('/\.gif$/i', '', $t);
        try { ArTrackingService::open($t); } catch (\Throwable $e) { /* Bild geht trotzdem raus */ }

        header('Content-Type: image/gif');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo base64_decode(self::GIF);
        exit;
    }

    /** GET /t/c/{token}?u=… */
    public function click(array $params = []): void
    {
        $t = (string)($params['token'] ?? '');
        $u = (string)($_GET['u'] ?? '');
        $to = '';
        try { $to = ArTrackingService::click($t, $u); } catch (\Throwable $e) { $to = $u; }

        // v1.1: Klick-Kennung fuer Digistore24. Fehlertolerant — der
        // Dienst gibt das Ziel unveraendert zurueck, wenn etwas klemmt.
        try { $to = ArSalesService::withCid($to, $t); } catch (\Throwable $e) { /* Ziel bleibt */ }

        // Ohne gueltiges Ziel zur Startseite statt auf eine Fehlerseite —
        // ein Klick in der Mail soll nie in einer Sackgasse enden.
        if (!preg_match('~^https?://~i', $to)) $to = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de');

        header('Cache-Control: no-store');
        header('Location: ' . $to, true, 302);
        exit;
    }
}
