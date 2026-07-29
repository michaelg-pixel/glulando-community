<?php
/**
 * RiddleCommentGuard v1.0 (29.07.2026)
 *
 * Zentrale Sperre fuer Kommentare an Raetsel-Posts.
 * Solange ein Raetsel laeuft, darf NIEMAND kommentieren — auch Admins nicht.
 * Erst nach Ablauf (metadata.riddle.expires_at) wird die Kommentarfunktion
 * geoeffnet, damit der Coach dort die Loesung posten kann.
 *
 * Zweck: Spoiler-Schutz. Ohne die Sperre koennte ein Mitglied die Loesung
 * in die Kommentare schreiben und das Raetsel fuer alle entwerten.
 *
 * Bewusst als eigene Klasse (statt Logik in CommentController), damit die
 * KI-Pfade (FakeMemberCronService, SpaceAutoReplyService, autoreply-queue)
 * dieselbe Pruefung mit einer Zeile nutzen koennen.
 *
 * Nutzung:
 *   if (RiddleCommentGuard::isLocked($postId)) { ...blockieren... }
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class RiddleCommentGuard
{
    /** Laufendes Raetsel am Post? -> Kommentare gesperrt. */
    public static function isLocked(int $postId): bool
    {
        if ($postId <= 0) return false;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.riddle.expires_at')) AS exp
                   FROM posts
                  WHERE id = ? AND JSON_EXTRACT(metadata, '$.riddle') IS NOT NULL",
                [$postId]
            );
            if (!$row) return false;                  // kein Raetsel -> frei

            $exp = $row->exp ?? null;
            if ($exp === null || $exp === '' || $exp === 'null') return true; // ohne Ablauf: gesperrt

            $ts = strtotime((string)$exp);
            if ($ts === false) return true;           // unlesbares Datum -> sicherheitshalber gesperrt

            return $ts > time();                      // laeuft noch -> gesperrt
        } catch (\Throwable $e) {
            error_log('[RiddleCommentGuard] ' . $e->getMessage());
            return false;                             // im Fehlerfall nicht blockieren
        }
    }

    /** Nutzertext fuer die Sperre (inkl. Restzeit). */
    public static function message(int $postId): string
    {
        $default = 'Kommentare sind bis zum Ende des R' . "\u{00E4}" . 'tsels deaktiviert.';
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.riddle.expires_at')) AS exp FROM posts WHERE id = ?",
                [$postId]
            );
            $ts = $row && $row->exp ? strtotime((string)$row->exp) : false;
            if ($ts === false) return $default;
            return $default . ' Freigabe: ' . date('d.m.Y H:i', $ts) . ' Uhr.';
        } catch (\Throwable $e) {
            return $default;
        }
    }
}
