<?php
/**
 * TEMP Debug — letzte php-error.log Zeilen. NACH GEBRAUCH LOESCHEN!
 * Aufruf: /debug-toollog.php?secret=tglog2026
 */
if (($_GET['secret'] ?? '') !== 'tglog2026') { http_response_code(403); die('Forbidden'); }
header('Content-Type: text/plain; charset=utf-8');
$file = __DIR__ . '/../storage/logs/php-error.log';
if (!file_exists($file)) { die('log nicht gefunden: ' . $file); }
$lines = file($file, FILE_IGNORE_NEW_LINES);
$tail = array_slice($lines, -80);
echo implode("\n", $tail);
