<?php
/**
 * ArTrackController v1.2 (25.09.2026)
 *
 * v1.2: KEINE OFFENE WEITERLEITUNG MEHR. Bisher sprang /t/c/ auf jede
 *       Adresse in `u` — auch mit erfundenem Token, und bei einem Fehler
 *       sogar ganz ohne Pruefung. Jetzt nur noch mit gueltiger Signatur
 *       (`s`, siehe ArTrackingService v1.4). Alles andere landet auf der
 *       Startseite: keine Sackgasse, aber auch kein Sprungbrett.
 *       Methode und User-Agent gehen an den Bot-Filter. Gespeichert wird
 *       davon nichts.
 * v1.1: Klick-Kennung (`cid`) fuer Digistore24.
 *
 * Zaehlpixel und Klick-Weiterleitung fuer Kampagnen-Mails.
 * Beide Endpunkte muessen unter allen Umstaenden antworten.
 */

namespace Glulando\Controllers;

use Glulando\Services\ArTrackingService;
use Glulando\Services\ArSalesService;
use Glulando\Services\ArClickCountService;

class ArTrackController
{
    /** 1x1-Pixel, transparent. */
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

    /** GET /t/k/{token} — anonyme Klickzaehlung; das Ziel kommt nur aus der Datenbank. */
    public function count(array $params = []): void
    {
        $to = ArClickCountService::hit(
            (string)($params['token'] ?? ''),
            (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            (string)($_SERVER['HTTP_USER_AGENT'] ?? '')
        );
        if (!preg_match('~^https?://~i', $to)) $to = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('Location: ' . $to, true, 302);
        exit;
    }

    /** GET|HEAD /t/c/{token}?u=…&s=… */
    public function click(array $params = []): void
    {
        $t = (string)($params['token'] ?? '');
        $u = (string)($_GET['u'] ?? '');
        $s = (string)($_GET['s'] ?? '');
        $client = [
            'method' => (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            'ua'     => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
        ];

        $to = '';
        try {
            $to = ArTrackingService::click($t, $u, $s, $client);
        } catch (\Throwable $e) {
            // Zaehlung kaputt: weiterleiten nur, wenn das Ziel signiert ist.
            try { $to = ArTrackingService::verified($t, $u, $s) ? $u : ''; } catch (\Throwable $x) { $to = ''; }
        }

        if ($to !== '') {
            try { $to = ArSalesService::withCid($to, $t); } catch (\Throwable $e) { /* Ziel bleibt */ }
        }

        if (!preg_match('~^https?://~i', $to)) $to = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de');

        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('Location: ' . $to, true, 302);
        exit;
    }
}
