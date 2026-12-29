<?php
/**
 * glulando.de — ArMailSender v1.4 (27.08.2026)
 *
 * v1.4: FUENFTE SPERRE — automatisches Aufwaermen (ArWarmupService).
 *       Jedes Konto hat eine Tagesmenge, die ueber Stufen waechst und bei
 *       schlechten Quoten einfriert oder stoppt. Grund: eine frische
 *       Absenderdomain hat bei den Anbietern keinen Ruf. Wer am ersten Tag
 *       eine importierte Liste mit 25.000 Adressen anschreibt, wird nicht
 *       langsamer zugestellt, sondern dauerhaft als Massenversender
 *       eingestuft. Die Bremse sitzt bewusst HIER und nicht im Ablauf einer
 *       einzelnen Kampagne — sonst wuerde sie umgangen, sobald jemand einen
 *       zweiten Versandweg baut.
 *       Der Zaehler laeuft nur bei tatsaechlich abgeschicktem Versand hoch,
 *       nicht bei Fehlversuchen.
 *
 * v1.3: Der Versandweg ist nicht mehr fest auf Amazon SES verdrahtet.
 *       ArTransport entscheidet je Konto (Spalte `provider`, sonst
 *       .env AR_PROVIDER, sonst 'ses'), ob SES oder ein eigener
 *       Postal-Server sendet. Bestehende Konten aendern ihr Verhalten
 *       NICHT — ohne gesetzten Wert bleibt es bei SES.
 *       Grund: SES verweigert derzeit den Produktionszugriff. Ohne Weiche
 *       waere ein Anbieterwechsel ein Umbau statt einer Einstellung.
 *       Dabei erledigt: der Abmelde-Link wird einmal gebaut und sowohl in
 *       den Fuss als auch — sofern der Weg es kann — in den
 *       List-Unsubscribe-Kopf (RFC 8058) gegeben. Gmail und Yahoo
 *       erwarten ihn bei Werbemails; er senkt Beschwerden, weil Abmelden
 *       leichter wird als der Spam-Knopf.
 *       Mailjet und Mailgun sind davon nicht beruehrt.
 *
 * v1.2: Mehrere Absender je Konto. Wer sendet, entscheidet jetzt
 *       ArSenderService::resolve() — wahlweise eine bestimmte Adresse
 *       (`$senderId`, z. B. die einer Sequenz) oder der Standard des
 *       Kontos. Hat ein Konto noch keine Zeile in `ar_senders`, greift
 *       dort der Altbestand aus autoresponder_accounts; der Versand
 *       bestehender Kampagnen aendert sich dadurch NICHT.
 *       Das Impressum kommt aus derselben Quelle: eine Domain darf ein
 *       eigenes fuehren (zwei Marken, zwei Anbieter), sonst gilt das des
 *       Kontos. Der Fuss baut nur noch auf einem fertigen Text auf und
 *       kennt die Herkunft nicht mehr.
 *
 * v1.1: Der Abmeldelink zeigt auf /api/v1/ab/… statt auf /ab/…. Grund:
 *       index.php gibt Nicht-/api/-Pfade nur an den Router weiter, wenn
 *       dort ein eigener Dispatch-Block steht — fuer /ab/ fehlte er. Der
 *       Klick waere in der App-Huelle gelandet und die Abmeldung waere
 *       wirkungslos geblieben. Ein nicht funktionierender Abmeldelink ist
 *       der teuerste Fehler im ganzen Versandweg (§ 7 UWG, Beschwerden
 *       statt Abmeldungen).
 *
 * Versendet Kampagnenmails EINES Autoresponder-Kunden unter dessen eigener
 * Absenderdomain und mit dessen Impressum.
 *
 * ABGRENZUNG zu MailService: der sendet unter glulando.de ueber Mailjet und
 * haengt das glulando-Impressum an. Fuer Kundenkampagnen ist beides falsch —
 * rechtlich (fremdes Impressum unter fremder Werbung) und fuer die
 * Zustellbarkeit (Beschwerden wuerden auf unsere Domain schlagen).
 * MailService bleibt unveraendert und weiter zustaendig fuer alles
 * Transaktionale.
 *
 * FUENF SPERREN VOR JEDEM VERSAND — jede einzelne bricht ab:
 *   1. Kein sendefaehiger Absender (Domain nicht bestaetigt)
 *   2. Adresse auf der Sperrliste (Bounce/Beschwerde)
 *   3. Versandweg nicht eingerichtet
 *   4. Monatskontingent erschoepft → Versand PAUSIERT, nicht still verworfen
 *   5. Tagesmenge des Aufwaermens erreicht oder Quoten ueber der Grenze
 *
 * Der Grund kommt als Text zurueck (`reason`), damit die Oberflaeche dem
 * Kunden sagen kann, WARUM nichts passiert ist.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArMailSender
{
    /** Praefix des Abmeldepfads. Siehe Kopfkommentar v1.1. */
    private const UNSUB_PATH = '/api/v1/ab/';

    private static array $accCache = [];

    /**
     * Eine Kampagnenmail senden.
     *
     * @param int|null $senderId Bestimmte Absenderadresse (z. B. die einer
     *                           Sequenz). null = Standard des Kontos.
     * @return array{ok:bool,reason:string,message_id:string}
     */
    public static function send(int $webappId, array $to, string $subject, string $html, ?int $senderId = null, ?string $lang = null): array
    {
        // Testversand (to['test']): gleicher Weg, gleicher Fuss, gleicher Absender — aber ohne Kontingent- und Aufwaermsperre
        // und ohne Zaehler, damit eine Vorschau nie an einer Tagesgrenze scheitert oder sie verbraucht.
        $test = !empty($to['test']);
        $email = strtolower(trim((string)($to['email'] ?? '')));
        $cid   = (int)($to['contact_id'] ?? 0);

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return self::out(false, 'Empfängeradresse ungültig.');
        }
        if (trim($subject) === '' || trim($html) === '') {
            return self::out(false, 'Betreff oder Inhalt fehlt.');
        }

        $acc = self::account($webappId);
        if (!$acc) return self::out(false, 'Kein Autoresponder-Konto zu diesem Bereich.');

        if ($test) {
            $rs = ArSenderService::resolve($acc, $senderId);
            if (empty($rs['ok'])) return self::out(false, (string)$rs['reason']);
            if (!ArTransport::client($acc)->configured()) return self::out(false, 'Versand ist derzeit nicht verfügbar.');
        } else {
            $ready = self::ready($acc, $senderId);
            if (!$ready['ok']) return self::out(false, $ready['reason']);
        }
        $lang = $lang === 'en' || $lang === 'de' ? $lang : self::guessLang($html);

        // Sperrliste: eine tote oder beschwerdefuehrende Adresse wird nie
        // wieder angeschrieben — auch nicht von einem anderen Mandanten.
        // Die Reputation haengt an unserem Versandweg, nicht am Kunden.
        if (MailSuppressionService::isSuppressed($email, 'marketing')) {
            return self::out(false, 'Adresse steht auf der Sperrliste.');
        }

        $s = ArSenderService::resolve($acc, $senderId);
        if (empty($s['ok'])) return self::out(false, (string)$s['reason']);

        // Einmal gebaut, zweimal verwendet: sichtbar im Fuss (Pflicht) und
        // im List-Unsubscribe-Kopf (Zustellbarkeit). Zwei getrennte Links
        // waeren eine Fehlerquelle — abmelden muss ueberall dasselbe tun.
        $unsubUrl = self::unsubUrl($cid, $email, $lang, $test);

        $body = self::withFooter($html, self::imprintFor($acc, $s), $unsubUrl, $lang);

        $res = ArTransport::client($acc)->send([
            'from'      => (string)$s['from'],
            'from_name' => (string)$s['from_name'],
            'reply_to'  => (string)($s['reply_to'] ?? ''),
            'to'        => $email,
            'subject'   => $subject,
            'html'      => $body,
            'text'      => self::plain($body),
            'unsub_url' => $unsubUrl,
        ]);

        if (empty($res['ok'])) {
            return self::out(false, $res['error'] ?: 'Versand fehlgeschlagen.');
        }

        if (!$test) {
            self::countUp((int)$acc->user_id);
            ArWarmupService::countUp((int)$acc->webapp_id);
        }
        return self::out(true, '', (string)($res['message_id'] ?? ''));
    }

    /**
     * Transaktionsmail (Bestaetigung, Freebie-Link) der Social-Media-Software, Ereignis `mail.transactional`.
     * Reiner Text, Links unveraendert, kein Abmeldelink-Zusatz, KEIN Kontakt, keine Kampagne.
     * Zaehlt nicht zum Kontingent und nicht zum Aufwaermen; laeuft auch bei pausiertem Newsletter.
     *
     * @param string|null $from "Name <adresse>" oder "adresse": gilt nur, wenn es eine Absenderzeile des Kontos mit
     *                          bestaetigter Domain ist; sonst der Standardabsender.
     * @param string|null $bodyHtml Fertige HTML-Fassung, nur bei Meldungen an den Inhaber (kind owner.*). Zu lang = Textfassung.
     * @return array{ok:bool,reason:string,message_id:string,code:int} code = passender HTTP-Status
     */
    public static function sendTransactional(int $webappId, string $email, string $subject, string $text, ?string $from = null, string $kind = '', ?string $bodyHtml = null): array
    {
        $fail = static fn(int $code, string $why): array => ['ok' => false, 'reason' => $why, 'message_id' => '', 'code' => $code];
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return $fail(422, 'invalid_email');
        $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject) ?? '');
        if ($subject === '' || trim($text) === '') return $fail(422, 'subject_or_body_missing');

        $acc = self::account($webappId);
        if (!$acc || (string)($acc->status ?? '') !== 'active') return $fail(503, 'Konto ist nicht aktiv.');

        $senderId = null;
        if ($from !== null && preg_match('/<([^<>\s]+@[^<>\s]+)>|^\s*([^<>\s]+@[^<>\s]+)\s*$/', $from, $m)) {
            $addr = strtolower($m[1] !== '' ? $m[1] : ($m[2] ?? ''));
            [$local, $domain] = array_pad(explode('@', $addr, 2), 2, '');
            try {
                $row = Database::getInstance()->queryOne(
                    "SELECT s.id FROM ar_senders s JOIN ar_domains d ON d.id = s.domain_id
                      WHERE s.user_id = ? AND s.webapp_id = ? AND LOWER(s.from_local) = ? AND LOWER(d.domain) = ? LIMIT 1",
                    [(int)$acc->user_id, $webappId, $local, $domain]
                );
                if ($row) $senderId = (int)$row->id;
            } catch (\Throwable $e) {
                error_log('[ArMail] transactional sender: ' . $e->getMessage());
            }
        }

        $s = ArSenderService::resolve($acc, $senderId);
        if (empty($s['ok'])) return $fail(503, (string)$s['reason']);
        if (!ArTransport::client($acc)->configured()) return $fail(503, 'Versand ist derzeit nicht verfügbar.');
        if (MailSuppressionService::isSuppressed($email, 'transactional') || MailSuppressionService::isSuppressed($email, 'marketing')) {
            return $fail(409, 'suppressed');
        }
        // Serien- und Werbemails der Software (Comic, Empfehlungsprogramm) gehen nicht an Abgemeldete.
        // Bestaetigungs- und Download-Mails bleiben moeglich: die hat die Person gerade selbst angefordert.
        if (in_array($kind, ['comic', 'friend-joined', 'points-expiry'], true) && UnsubscribeService::isUnsubscribed($email, 'marketing')) {
            return $fail(409, 'unsubscribed');
        }

        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $linked = preg_replace('#(https?://[^\s<]+[^\s<.,;:!?)])#i', '<a href="$1">$1</a>', $e(str_replace("\r", '', $text)));
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . $e($subject) . '</title></head>'
            . '<body style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#0f172a;">'
            . nl2br((string)$linked) . '</body></html>';
        if ($bodyHtml !== null && trim($bodyHtml) !== '' && strlen($bodyHtml) <= 200000 && str_starts_with($kind, 'owner.')) {
            $html = $bodyHtml;
        }

        try {
            $res = ArTransport::client($acc)->send([
                'from'      => (string)$s['from'],
                'from_name' => (string)$s['from_name'],
                'reply_to'  => (string)($s['reply_to'] ?? ''),
                'to'        => $email,
                'subject'   => $subject,
                'html'      => $html,
                'text'      => str_replace("\r", '', $text),
            ]);
        } catch (\Throwable $ex) {
            error_log('[ArMail] transactional: ' . $ex->getMessage());
            return $fail(500, 'send_failed');
        }
        if (empty($res['ok'])) return $fail(500, (string)($res['error'] ?? 'send_failed'));
        return ['ok' => true, 'reason' => '', 'message_id' => (string)($res['message_id'] ?? ''), 'code' => 200];
    }

    /**
     * Darf dieses Konto gerade senden? Auch fuer die Oberflaeche gedacht —
     * der Kunde soll den Grund VOR dem Start einer Kampagne sehen.
     *
     * @return array{ok:bool,reason:string}
     */
    public static function ready(object $acc, ?int $senderId = null): array
    {
        if ((string)($acc->status ?? '') !== 'active') {
            return ['ok' => false, 'reason' => 'Konto ist nicht aktiv.'];
        }

        // Prueft in einem Schritt: gibt es einen Absender, und ist dessen
        // Domain bestaetigt? Der Altbestand wird dort mit abgedeckt.
        $s = ArSenderService::resolve($acc, $senderId);
        if (empty($s['ok'])) {
            return ['ok' => false, 'reason' => (string)$s['reason']];
        }

        if (!ArTransport::client($acc)->configured()) {
            return ['ok' => false, 'reason' => 'Versand ist derzeit nicht verfügbar.'];
        }
        if (self::quotaExceeded($acc)) {
            return ['ok' => false, 'reason' => 'Monatskontingent erreicht. Versand pausiert.'];
        }

        // Zuletzt geprueft, weil diese Sperre taeglich von selbst faellt —
        // sie soll die dauerhaften Einrichtungsfehler nicht verdecken.
        $w = ArWarmupService::gate($acc);
        if (!$w['ok']) {
            return ['ok' => false, 'reason' => $w['reason']];
        }
        return ['ok' => true, 'reason' => ''];
    }

    /** Verbrauch des laufenden Monats. Fuer Anzeige und Warnhinweis. */
    public static function usage(object $acc): array
    {
        $limit = (int)($acc->mails_limit_month ?? 0);
        $used  = ((string)($acc->mails_month ?? '') === date('Y-m'))
            ? (int)($acc->mails_sent_month ?? 0)
            : 0;
        return [
            'used'     => $used,
            'limit'    => $limit,
            'left'     => max(0, $limit - $used),
            'exceeded' => $limit > 0 && $used >= $limit,
        ];
    }

    // ────────────────────────────────────────────── Abmeldung

    /** Signierter, mandantensicherer Abmelde-Schluessel je Kontakt. */
    public static function unsubToken(int $contactId): string
    {
        if ($contactId <= 0) return '';
        return $contactId . '.' . substr(hash_hmac('sha256', 'ar-unsub-' . $contactId, self::secret()), 0, 24);
    }

    /** @return int Kontakt-Id bei gueltigem Schluessel, sonst 0. */
    public static function verifyUnsub(string $token): int
    {
        if (!str_contains($token, '.')) return 0;
        [$id, $sig] = explode('.', $token, 2);
        $id = (int)$id;
        if ($id <= 0) return 0;
        return hash_equals(substr(hash_hmac('sha256', 'ar-unsub-' . $id, self::secret()), 0, 24), $sig) ? $id : 0;
    }

    /**
     * Voller Abmelde-Link. Ohne Kontakt-Id (z. B. Testversand) faellt er auf
     * den adressbasierten Weg zurueck, damit nie eine Mail ohne Abmeldung
     * hinausgeht.
     */
    public static function unsubUrl(int $contactId, string $email, string $lang = 'de', bool $test = false): string
    {
        $base  = rtrim(getenv('APP_URL') ?: 'https://glulando.de', '/');
        $q     = $lang === 'en' ? '?l=en' : '';
        // Testmail: der Link fuehrt auf die Seite "Link ungueltig" und meldet niemanden ab (auch nicht die eigene Adresse).
        if ($test) return $base . self::UNSUB_PATH . 'test' . $q;
        $token = self::unsubToken($contactId);
        return $token !== ''
            ? $base . self::UNSUB_PATH . rawurlencode($token) . $q
            : $base . '/unsubscribe?t=' . urlencode(UnsubscribeService::makeToken($email));
    }

    /** Sprache der Mail grob erkennen (de/en) – fuer Fusszeile und Abmeldeseite. */
    public static function guessLang(string $html): string
    {
        $t = strtolower(strip_tags($html));
        $de = preg_match_all('/\b(und|der|die|das|nicht|ist|ich|du|mit|für|fuer|wir|ein|eine|dein|deine)\b|[äöüß]/u', $t);
        $en = preg_match_all('/\b(the|and|you|your|is|with|for|that|this|are|was|have|my|it)\b/', $t);
        return $en > $de ? 'en' : 'de';
    }

    // ────────────────────────────────────────────── intern

    private static function account(int $webappId): ?object
    {
        if ($webappId <= 0) return null;
        if (array_key_exists($webappId, self::$accCache)) return self::$accCache[$webappId];
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT * FROM autoresponder_accounts WHERE webapp_id = ? LIMIT 1",
                [$webappId]
            );
            return self::$accCache[$webappId] = ($row ?: null);
        } catch (\Throwable $e) {
            error_log('[ArMail] account: ' . $e->getMessage());
            return self::$accCache[$webappId] = null;
        }
    }

    /**
     * Welches Impressum unter diese Mail gehoert. Ein eigenes an der Domain
     * schlaegt das des Kontos — wer unter zwei Marken sendet, braucht zwei
     * Anschriften. Ohne beides bleibt der Text leer und der Fuss weist
     * sichtbar darauf hin.
     */
    private static function imprintFor(object $acc, array $sender): string
    {
        $own = trim((string)($sender['imprint'] ?? ''));
        if ($own !== '') return $own;
        return trim((string)($acc->imprint ?? ''));
    }

    private static function quotaExceeded(object $acc): bool
    {
        $u = self::usage($acc);
        return $u['exceeded'];
    }

    /**
     * Zaehler hochsetzen. Der Monatswechsel setzt still zurueck — ohne
     * eigenen Cron und ohne dass ein vergessener Job den Versand blockiert.
     */
    private static function countUp(int $userId): void
    {
        if ($userId <= 0) return;
        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                    SET mails_sent_month = IF(mails_month = ?, mails_sent_month + 1, 1),
                        mails_month = ?,
                        updated_at = NOW()
                  WHERE user_id = ?",
                [date('Y-m'), date('Y-m'), $userId]
            );
        } catch (\Throwable $e) {
            error_log('[ArMail] countUp: ' . $e->getMessage());
        }
    }

    /**
     * Abmeldelink und Impressum anhaengen. Beides ist Pflicht in jeder
     * Werbemail (§ 7 UWG, § 5 DDG). Fehlt das Impressum, wird trotzdem
     * gesendet — aber mit deutlichem Hinweis im Fuss, damit die Luecke
     * auffaellt und nicht unbemerkt bleibt.
     */
    private static function withFooter(string $html, string $imprint, string $unsubUrl, string $lang = 'de'): string
    {
        $url = $unsubUrl !== '' ? htmlspecialchars($unsubUrl, ENT_QUOTES, 'UTF-8') : '#';
        $en  = $lang === 'en';

        $imprint = trim($imprint) !== ''
            ? nl2br(htmlspecialchars($imprint, ENT_QUOTES, 'UTF-8'))
            : ($en ? '<em>Imprint not set yet.</em>' : '<em>Impressum noch nicht hinterlegt.</em>');
        // Ein Hinweis der Mail selbst (z. B. "… ist eine KI-Figur …", class="gl-footnote") gehoert in den Fuss, direkt ueber Abmeldung und Impressum.
        $note = '';
        if (preg_match('#<p\s+class="gl-footnote"[^>]*>.*?</p>#is', $html, $m)) {
            $note = $m[0];
            $html = str_replace($m[0], '', $html);
        }
        $why  = $en ? 'You are receiving this email because you signed up for our list.' : 'Du erhältst diese E-Mail, weil du dich in unsere Liste eingetragen hast.';
        $unsub = $en ? 'Unsubscribe in one click' : 'Abmelden';

        $footer = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" '
            . 'style="margin-top:28px;"><tr><td align="center" style="padding:16px;border-top:1px solid #e2e8f0;">'
            . $note
            . '<p style="margin:0 0 8px;font-size:11px;line-height:1.6;color:#94a3b8;'
            . 'font-family:-apple-system,BlinkMacSystemFont,sans-serif;">' . $why . '<br>'
            . '<a href="' . $url . '" style="color:#64748b;text-decoration:underline;">' . $unsub . '</a></p>'
            . '<p style="margin:0;font-size:11px;line-height:1.6;color:#94a3b8;'
            . 'font-family:-apple-system,BlinkMacSystemFont,sans-serif;">' . $imprint . '</p>'
            . '</td></tr></table>';

        return str_contains($html, '</body>')
            ? str_replace('</body>', $footer . '</body>', $html)
            : $html . $footer;
    }

    /** Textfassung — ohne sie landen HTML-only-Mails schneller im Spam. */
    private static function plain(string $html): string
    {
        $t = preg_replace('#<(br|/p|/div|/tr)[^>]*>#i', "\n", $html);
        $t = strip_tags((string)$t);
        $t = html_entity_decode($t, ENT_QUOTES, 'UTF-8');
        $t = preg_replace("/\n{3,}/", "\n\n", (string)$t);
        return trim((string)$t);
    }

    private static function secret(): string
    {
        return (string)(getenv('ENCRYPTION_KEY') ?: getenv('JWT_SECRET') ?: 'glulando-ar');
    }

    private static function out(bool $ok, string $reason, string $id = ''): array
    {
        return ['ok' => $ok, 'reason' => $reason, 'message_id' => $id];
    }
}
