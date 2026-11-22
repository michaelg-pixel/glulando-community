<?php
/**
 * glulando.de — Lead-Token fuer die Social-Media-Software v1.0 (22.11.2026)
 *
 * Erzeugt den Zugangsschluessel, mit dem die Social-Media-Software Leads an
 * POST /api/v1/webhooks/leads schickt. Der Klartext erscheint NUR hier, einmal.
 *
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/ar-lead-token.php                       # neuer Token fuer Webapp 140
 *   php cli/ar-lead-token.php --webapp=140 --label=social-media-software
 *   php cli/ar-lead-token.php --list                # vorhandene Token (ohne Klartext)
 *   php cli/ar-lead-token.php --revoke=3            # Token mit dieser Nummer sperren
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Core\Database;

$envFile = __DIR__ . '/../.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (!str_contains($line, '=')) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        $v = trim($v, '"\'');
        if (!getenv($k)) putenv("{$k}={$v}");
    }
}

$webappId = 140;
$label    = 'social-media-software';
$list     = false;
$revoke   = 0;
foreach (array_slice($argv, 1) as $a) {
    if ($a === '--list') $list = true;
    elseif (str_starts_with($a, '--webapp=')) $webappId = (int)substr($a, 9);
    elseif (str_starts_with($a, '--label='))  $label = mb_substr(substr($a, 8), 0, 80);
    elseif (str_starts_with($a, '--revoke='))  $revoke = (int)substr($a, 9);
}

$db = Database::getInstance();
$db->execute(
    "CREATE TABLE IF NOT EXISTS ar_lead_tokens (
       id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
       webapp_id    INT UNSIGNED NOT NULL,
       label        VARCHAR(80)  NOT NULL,
       token_hash   CHAR(64)     NOT NULL,
       active       TINYINT(1)   NOT NULL DEFAULT 1,
       created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
       last_used_at DATETIME     NULL,
       UNIQUE KEY uq_ar_lead_token (token_hash),
       KEY idx_ar_lead_webapp (webapp_id)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

if ($list) {
    foreach ($db->query('SELECT id, webapp_id, label, active, created_at, last_used_at FROM ar_lead_tokens ORDER BY id') as $r) {
        printf("#%d  webapp=%d  %s  %s  erstellt=%s  zuletzt=%s\n", $r->id, $r->webapp_id, $r->label,
            $r->active ? 'aktiv' : 'GESPERRT', $r->created_at, $r->last_used_at ?? '-');
    }
    exit(0);
}

if ($revoke > 0) {
    $db->execute('UPDATE ar_lead_tokens SET active = 0 WHERE id = ?', [$revoke]);
    echo "Token #{$revoke} gesperrt.\n";
    exit(0);
}

$acc = $db->queryOne('SELECT id FROM autoresponder_accounts WHERE webapp_id = ? LIMIT 1', [$webappId]);
if (!$acc) {
    fwrite(STDERR, "Webapp {$webappId} gehoert zu keinem Autoresponder-Konto. Abbruch.\n");
    exit(1);
}

$token = bin2hex(random_bytes(32));
$db->execute(
    'INSERT INTO ar_lead_tokens (webapp_id, label, token_hash) VALUES (?,?,?)',
    [$webappId, $label, hash('sha256', $token)]
);

echo "\nNeuer Token fuer Webapp {$webappId} ({$label}). Wird nicht noch einmal angezeigt:\n\n";
echo "  AUTORESPONDER_URL=https://community.glulando.de/api/v1/webhooks/leads\n";
echo "  AUTORESPONDER_TOKEN={$token}\n\n";
echo "In die .env der Social-Media-Software auf dem Server eintragen, nie in den Chat.\n";
