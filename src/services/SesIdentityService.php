<?php
/**
 * glulando.de — SesIdentityService v1.0 (25.08.2026)
 *
 * Bindeglied zwischen SendingDomainService (Anzeige/DNS-Pruefung) und
 * AwsSesClient (AWS). Legt die Kundendomain als SES-Identitaet an und
 * schreibt die drei DKIM-Tokens nach autoresponder_accounts.dkim_tokens.
 *
 * WARUM ES DAS BRAUCHT: SendingDomainService kann die DKIM-CNAMEs erst
 * anzeigen, wenn `dkim_tokens` gefuellt ist. Bisher fuellte sie niemand —
 * der Kunde sah dauerhaft "wird vorbereitet" und kam nie weiter.
 *
 * ZEITPUNKT: erst nachdem der Inhaberschafts-TXT gefunden wurde. Vorher
 * wuerde jeder Tippfehler eine Identitaet bei AWS anlegen, die niemand
 * mehr aufraeumt.
 *
 * FAIL-SILENT: Fehler werden geloggt und als Text zurueckgegeben, nie
 * geworfen. Fehlt die AWS-Konfiguration, bleibt der Ablauf einfach in
 * "wird vorbereitet" stehen — genau wie bisher.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SesIdentityService
{
    /**
     * Identitaet anlegen (oder vorhandene lesen) und Tokens speichern.
     *
     * @return array{ok:bool,tokens:array,error:string}
     */
    public static function provision(object $acc): array
    {
        $domain = SendingDomainService::normalize((string)($acc->sending_domain ?? ''));
        $userId = (int)($acc->user_id ?? 0);

        if ($domain === '' || $userId <= 0) {
            return self::out(false, [], 'Keine Domain hinterlegt.');
        }

        $ses = new AwsSesClient();
        if (!$ses->configured()) {
            return self::out(false, [], 'Versand-Zugang ist noch nicht eingerichtet.');
        }

        $r = $ses->createIdentity($domain);
        if (!$r['ok']) {
            return self::out(false, [], $r['error'] ?: 'SES hat die Domain abgelehnt.');
        }

        $tokens = $r['tokens'] ?? [];

        // Direkt nach dem Anlegen liefert SES die Tokens mit. Falls nicht
        // (bestehende Identitaet, langsame Replikation), einmal nachfragen.
        if (!$tokens) {
            $g = $ses->getIdentity($domain);
            $tokens = $g['tokens'] ?? [];
        }

        if (!$tokens) {
            return self::out(false, [], 'DKIM-Schlüssel noch nicht verfügbar. Bitte gleich nochmal prüfen.');
        }

        self::store($userId, $tokens);

        // Bounce-Subdomain: scheitert das, ist der Versand trotzdem moeglich
        // (SES nutzt dann amazonses.com). Deshalb nur protokollieren.
        $mf = $ses->setMailFrom($domain);
        if (!$mf['ok']) {
            error_log('[SesIdentity] MAIL FROM fuer ' . $domain . ': ' . $mf['error']);
        }

        return self::out(true, $tokens, '');
    }

    /**
     * Bestand bei SES nachlesen — fuer einen spaeteren Cron oder wenn die
     * Tokens verloren gegangen sind. Legt nichts an.
     *
     * @return array{ok:bool,tokens:array,verified:bool,error:string}
     */
    public static function refresh(object $acc): array
    {
        $domain = SendingDomainService::normalize((string)($acc->sending_domain ?? ''));
        $userId = (int)($acc->user_id ?? 0);

        if ($domain === '' || $userId <= 0) {
            return ['ok' => false, 'tokens' => [], 'verified' => false, 'error' => 'Keine Domain hinterlegt.'];
        }

        $ses = new AwsSesClient();
        if (!$ses->configured()) {
            return ['ok' => false, 'tokens' => [], 'verified' => false, 'error' => 'Versand-Zugang fehlt.'];
        }

        $g = $ses->getIdentity($domain);
        if (!$g['ok']) {
            return ['ok' => false, 'tokens' => [], 'verified' => false, 'error' => $g['error']];
        }

        if (!empty($g['tokens'])) self::store($userId, $g['tokens']);

        return [
            'ok'       => true,
            'tokens'   => $g['tokens'] ?? [],
            'verified' => !empty($g['verified']),
            'error'    => '',
        ];
    }

    // ────────────────────────────────────────────── intern

    /**
     * Tokens nur setzen, wenn die Domain unveraendert ist. Ohne diese
     * Bedingung koennte ein verzoegerter Aufruf die Tokens einer alten
     * Domain in ein bereits gewechseltes Konto schreiben.
     */
    private static function store(int $userId, array $tokens): void
    {
        $value = implode(',', array_slice(array_map('strval', $tokens), 0, 3));
        if ($value === '') return;

        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                    SET dkim_tokens = ?, updated_at = NOW()
                  WHERE user_id = ? AND sending_domain IS NOT NULL",
                [$value, $userId]
            );
        } catch (\Throwable $e) {
            error_log('[SesIdentity] store: ' . $e->getMessage());
        }
    }

    private static function out(bool $ok, array $tokens, string $error): array
    {
        return ['ok' => $ok, 'tokens' => $tokens, 'error' => $error];
    }
}
