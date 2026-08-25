<?php
/**
 * ArTrackController v1.0 (25.08.2026)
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

        // Ohne gueltiges Ziel zur Startseite statt auf eine Fehlerseite —
        // ein Klick in der Mail soll nie in einer Sackgasse enden.
        if (!preg_match('~^https?://~i', $to)) $to = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de');

        header('Cache-Control: no-store');
        header('Location: ' . $to, true, 302);
        exit;
    }
}
