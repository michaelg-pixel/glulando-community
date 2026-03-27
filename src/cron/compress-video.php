<?php
/**
 * compress-video.php — CLI-Script fuer async Video-Komprimierung
 * Aufruf: php compress-video.php /path/to/video.mp4
 */
if (php_sapi_name() !== 'cli') exit(1);
require_once __DIR__ . '/../../vendor/autoload.php';
$path = $argv[1] ?? '';
if (!$path || !file_exists($path)) { echo "File not found: {$path}\n"; exit(1); }
echo "Compressing: {$path}\n";
$result = \Glulando\Services\VideoCompressService::compress($path);
echo $result ? "Done.\n" : "Failed.\n";
