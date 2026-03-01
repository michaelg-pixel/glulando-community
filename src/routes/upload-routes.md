<?php
/**
 * glulando.de — Upload Routes (Addon zu api.php)
 * Wird in api.php per require eingebunden.
 * 
 * HINWEIS: Dieses File muss in api.php eingebunden werden:
 * 
 * Im Admin-Group-Block hinzufügen:
 *   use Glulando\Controllers\UploadController;
 *   ...
 *   $r->post('/upload/image', [UploadController::class, 'uploadImage']);
 *   $r->post('/upload/media', [UploadController::class, 'uploadMedia']);
 *
 * ODER: Diese Datei direkt in der Admin-Group includen.
 *
 * Endpoints:
 *   POST /api/v1/admin/upload/image  → Bild (Logo, Thumbnail, max 5MB)
 *   POST /api/v1/admin/upload/media  → Video/Audio (max 500MB)
 *
 * Multipart Form Data:
 *   file     → Die Datei
 *   purpose  → logo|thumbnail|avatar|course_video|webinar|vsl|general
 *
 * Response:
 *   { url, filename, size, type, storage: "local"|"bunny" }
 *
 * Speicher-Logik:
 *   1. Bunny CDN wenn Admin bunny_api_key + bunny_library_id konfiguriert hat
 *   2. Lokal: /public/uploads/{webapp_id}/filename
 *   3. Fallback: Wenn Bunny fehlschlägt → lokal
 */

// Dieses File dient als Dokumentation.
// Die eigentlichen Routes werden in api.php hinzugefügt.
