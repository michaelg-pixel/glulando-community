<?php
/**
 * ArOfferFollowUp v1.0 (03.09.2026)
 *
 * Entscheidet, ob das zuletzt gesendete Angebot noch einmal gezeigt wird.
 *
 * WARUM ES DAS BRAUCHT: der Angebotsmotor hat bisher jedes Angebot genau
 * einmal gezeigt. Wer die Mail nicht geoeffnet hat, bekam beim naechsten
 * Termin ein anderes Thema — das Angebot war damit verbrannt, obwohl der
 * Empfaenger es nie gesehen hatte. Bei einer Oeffnungsrate um dreissig
 * Prozent heisst das: zwei von drei Angeboten der Bibliothek erreichen
 * niemanden, und die Reichweite der ganzen Kampagne sinkt auf ein Drittel.
 *
 * WANN NACHGEFASST WIRD — alle vier Bedingungen zusammen:
 *   1. Die letzte Sendung wurde weder geoeffnet noch geklickt.
 *   2. Sie liegt mindestens 72 Stunden zurueck. Frueher waere es
 *      aufdringlich, und viele oeffnen erst am Wochenende.
 *   3. Dieses Angebot ging an diesen Kontakt erst EINMAL raus. Zweimal
 *      nicht geoeffnet heisst: das Thema zieht nicht, weiter im Programm.
 *   4. Der Kontakt ist nicht ohnehin still. Wer zwoelf Mails am Stueck
 *      ignoriert hat, wird von einer dreizehnten nicht wach — dort greift
 *      die Drosselung des Pickers, und ein Nachfassen wuerde sie aushebeln.
 *
 * WARUM KEIN EIGENER MERKER IN DER DATENBANK: die Zahl der Sendungen
 * desselben Angebots steht bereits in ar_year_sends. Eine zusaetzliche
 * Spalte waere eine zweite Wahrheit, die irgendwann von der ersten
 * abweicht.
 *
 * WARUM DER TEXT DABEI EIN ANDERER IST: welche Mail-Fassung genommen wird,
 * entscheidet der Picker — er waehlt ohnehin nur Texte, die dieser Kontakt
 * noch nicht hatte. Das Nachfassen zeigt damit denselben Link mit einem
 * neuen Aufhaenger, nicht dieselbe Mail zweimal.
 */

namespace Glulando\Services;

class ArOfferFollowUp
{
    /** Fruehestens so viele Stunden nach der letzten Sendung. */
    private const AFTER_HOURS = 72;

    /** Hoechstens so oft geht dasselbe Angebot an denselben Kontakt. */
    private const MAX_TRIES = 2;

    /** Ab so vielen Mails ohne Reaktion wird nicht mehr nachgefasst. */
    private const SILENT_STOP = 12;

    /**
     * @param array $hist   Sendungen, juengste zuerst (ar_year_sends)
     * @param array $offers offer_id => Angebot
     * @return object|null  Das zu wiederholende Angebot, sonst null
     */
    public static function due(array $hist, array $offers): ?object
    {
        if (!$hist) return null;

        $last = $hist[0];
        if (!empty($last->opened_at) || !empty($last->clicked_at)) return null;

        $sent = strtotime((string)$last->sent_at);
        if (!$sent || $sent > time() - self::AFTER_HOURS * 3600) return null;

        $oid = (int)$last->offer_id;
        $offer = $offers[$oid] ?? null;
        if (!$offer) return null;   // zurueckgezogen oder bereits gekauft

        $tries  = 0;
        $silent = 0;
        $streak = true;
        foreach ($hist as $r) {
            if ((int)$r->offer_id === $oid) $tries++;
            if ($streak) {
                if (!empty($r->opened_at) || !empty($r->clicked_at)) $streak = false;
                else $silent++;
            }
        }
        if ($tries >= self::MAX_TRIES) return null;
        if ($silent >= self::SILENT_STOP) return null;

        return $offer;
    }
}
