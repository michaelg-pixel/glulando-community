<?php
/**
 * ArInterestService v1.0 (22.11.2026)
 *
 * INTERESSEN-ABFRAGE. Die Kontakte tragen bisher nur das Tag ihrer
 * Anmelde-Kampagne — wofuer sie sich interessieren, weiss niemand. Diese
 * Mail fragt es: je Thema ein Link, ein Tipp setzt das Tag `thema-<key>`.
 * Daraus entstehen die Gruppen fuer die fortlaufenden Themen-Newsletter.
 *
 * WARUM EINE BESTAETIGUNGSSEITE: Sicherheitsfilter der Postfaecher rufen
 * JEDEN Link einer Mail auf (siehe ArTrackingService v1.4). Taetigte schon
 * der GET das Tag, bekaeme jeder Firmenkontakt ALLE Themen. Deshalb zeigt
 * der Link nur eine Seite; gesetzt wird erst durch einen Tipp auf den Knopf
 * (POST), den kein Scanner ausfuehrt.
 *
 * Der Link traegt den Sendungs-Token der Mail (ar_mail_sends) — daraus
 * folgt der Kontakt; eine Adresse oder Kontakt-Id steht nie in der URL.
 * Zusaetzlich signiert: ein erfundenes Thema mit gueltigem Token wird
 * abgelehnt.
 *
 * Mail-Platzhalter: {interessen} (ersetzt ArFlowRunnerService::sendMail).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArInterestService
{
    public const TAG_PREFIX = 'thema-';

    /** Voreingestellte Themen: Schluessel => Anzeigename. */
    public const TOPICS = [
        'einstieg'  => 'Einstieg: wie fange ich an?',
        'ki-tools'  => 'KI-Tools & Automatisierung',
        'content'   => 'Content & Social Media',
        'verkaufen' => 'Eigene Produkte & Angebote verkaufen',
        'email'     => 'E-Mail-Marketing & Liste aufbauen',
    ];

    // ────────────────────────────────────────────── Links

    /** Link-Liste fuer die Mail. Leer, wenn kein Token (Zaehlung ausgefallen). */
    public static function linksHtml(string $token): string
    {
        if (!preg_match('~^[a-f0-9]{32}$~', $token)) return '';
        $out = '<ul style="padding-left:18px;margin:14px 0">';
        foreach (self::TOPICS as $key => $label) {
            $out .= '<li style="margin:8px 0"><a href="' . htmlspecialchars(self::url($token, $key), ENT_QUOTES)
                . '" style="font-weight:600">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></li>';
        }
        return $out . '</ul>';
    }

    public static function url(string $token, string $key): string
    {
        $host = $_ENV['APP_HOST'] ?? getenv('APP_HOST') ?: ($_SERVER['HTTP_HOST'] ?? 'glulando.de');
        return 'https://' . $host . '/api/v1/i/' . $token . '?t=' . rawurlencode($key) . '&s=' . self::sig($token, $key);
    }

    private static function sig(string $token, string $key): string
    {
        $root = (string)($_ENV['ENCRYPTION_KEY'] ?? getenv('ENCRYPTION_KEY') ?: '');
        if ($root === '') $root = (string)($_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET') ?: '');
        if ($root === '') return '';
        $k = hash_hmac('sha256', 'ar-interest-v1', $root);
        return substr(hash_hmac('sha256', $token . '|' . $key, $k), 0, 20);
    }

    public static function validRequest(string $token, string $key, string $sig): bool
    {
        if (!preg_match('~^[a-f0-9]{32}$~', $token) || !isset(self::TOPICS[$key])) return false;
        $want = self::sig($token, $key);
        // Ohne Schluessel kann nicht signiert worden sein: dann gilt nur der Token.
        return $want === '' || ($sig !== '' && hash_equals($want, $sig));
    }

    // ────────────────────────────────────────────── Tag setzen

    /** @return array{wid:int,cid:int}|null */
    private static function contactOf(string $token): ?array
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT webapp_id, contact_id FROM ar_mail_sends WHERE token = ? LIMIT 1", [$token]);
            return $r ? ['wid' => (int)$r->webapp_id, 'cid' => (int)$r->contact_id] : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Themen, die der Kontakt schon gewaehlt hat (Schluessel). */
    public static function chosen(string $token): array
    {
        $c = self::contactOf($token);
        if (!$c) return [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT t.tag_key FROM contact_tag_assignments a
                   JOIN contact_tags t ON t.id = a.tag_id
                  WHERE a.contact_id = ? AND t.webapp_id = ? AND t.tag_key LIKE ?",
                [$c['cid'], $c['wid'], self::TAG_PREFIX . '%']) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $k = substr((string)$r->tag_key, strlen(self::TAG_PREFIX));
            if (isset(self::TOPICS[$k])) $out[] = $k;
        }
        return $out;
    }

    /** Thema waehlen. Idempotent. @return bool true, wenn das Tag jetzt gesetzt ist */
    public static function choose(string $token, string $key): bool
    {
        $c = self::contactOf($token);
        if (!$c || !isset(self::TOPICS[$key])) return false;
        $tid = TagService::ensureTag($c['wid'], self::TAG_PREFIX . $key, self::TOPICS[$key]);
        if (!$tid) return false;
        try {
            Database::getInstance()->execute(
                "INSERT IGNORE INTO contact_tag_assignments (tag_id, contact_id, webapp_id, source, created_at)
                 VALUES (?, ?, ?, 'interest', NOW())", [$tid, $c['cid'], $c['wid']]);
            return true;
        } catch (\Throwable $e) {
            error_log('[ArInterest] choose: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── Entwurfs-Kampagne

    /**
     * Legt die Kampagne "Interessen-Abfrage" als ENTWURF an: Start von Hand,
     * eine Mail, Ende. Nichts wird versendet, bevor der Nutzer sie startet.
     *
     * @return array{ok:bool,msg:string,id?:int}
     */
    public static function createDraftFlow(int $wid, int $uid): array
    {
        $id = AutoresponderFlowService::create($wid, $uid, [
            'name' => 'Interessen-Abfrage', 'start' => 'start_manual',
        ]);
        if ($id <= 0) return ['ok' => false, 'msg' => 'Kampagne konnte nicht angelegt werden.'];

        $body = '<p>Hallo {name},</p>'
            . '<p>damit ich dir künftig vor allem das schicke, was dich wirklich weiterbringt, '
            . 'eine kurze Frage: Welches Thema interessiert dich am meisten? '
            . 'Tippe einfach auf eins (mehrere sind möglich).</p>'
            . '{interessen}'
            . '<p>Das dauert zehn Sekunden und du kannst es jederzeit ändern.</p>';

        $nodes = [
            ['key' => 'n1', 'type' => 'start_manual', 'config' => [], 'x' => 300, 'y' => 40],
            ['key' => 'n2', 'type' => 'mail', 'config' => [
                'subject' => 'Was interessiert dich am meisten?', 'body_html' => $body,
                'cta_url' => '', 'cta_text' => ''], 'x' => 300, 'y' => 180],
            ['key' => 'n3', 'type' => 'end', 'config' => [], 'x' => 300, 'y' => 320],
        ];
        $edges = [
            ['from' => 'n1', 'port' => 'out', 'to' => 'n2'],
            ['from' => 'n2', 'port' => 'out', 'to' => 'n3'],
        ];
        $save = AutoresponderFlowService::saveGraph($id, $wid, $nodes, $edges);
        if (!$save['ok']) {
            AutoresponderFlowService::delete($id, $wid);
            return ['ok' => false, 'msg' => (string)$save['msg']];
        }
        return ['ok' => true, 'msg' => 'Entwurf angelegt.', 'id' => $id];
    }
}
