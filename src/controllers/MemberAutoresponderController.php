<?php
/**
 * MemberAutoresponderController v1.6 (25.08.2026)
 * v1.6: addTag() meldet die Tag-Vergabe an AutoresponderSequenceService —
 *       das ist der Ausloeser fuer Sequenzen vom Typ `tag_added`. Bewusst
 *       hier und nicht in ContactService::tag(): dort haengen auch Importe
 *       und Systemvorgaenge dran, die keine Serie starten sollen. Der
 *       Rueckgabewert wird mitgeschickt, damit die Oberflaeche einen
 *       Hinweis zeigen kann statt still etwas anzustossen.
 * v1.5: contacts() reicht `days` durch — damit fuehren die Kennzahlen der
 *       Startseite ("Neu, 7 Tage") direkt in die gefilterte Liste.
 * v1.4: overview() liefert zusaetzlich `campaigns` — die letzten
 *       Aussendungen mit ihren Kennzahlen.
 * v1.3: + overview() — Kennzahlen der Startseite. Liefert Kontakt-, Wachstums-
 *       und Zustellbarkeitswerte plus Verlauf und groesste Tags.
 * v1.2: status() meldet Hermes ueber hermesRuns() statt ueber das Flag —
 *       das Flag allein wuerde nach dem letzten bezahlten Monat weiterhin
 *       "aktiv" melden. Zusaetzlich hermes_until im Status.
 * v1.1: + activate() — Free-Tier wird bewusst per Klick angelegt, nicht
 *       automatisch beim Oeffnen.
 *
 * Kunden-Oberflaeche des Autoresponders im Mitgliederbereich.
 *
 * UNTERSCHIED ZU ContactController: dort greift RoleMiddleware::admin() und
 * die webapp_id kommt aus der Session. Hier ist der Nutzer ein normales
 * Mitglied — die webapp_id kommt ausschliesslich aus seinem
 * autoresponder_accounts-Eintrag. Er kann also nur seinen eigenen Mandanten
 * sehen, unabhaengig davon, was der Request behauptet.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderSequenceService;
use Glulando\Services\AutoresponderStatsService;
use Glulando\Services\ContactService;
use Glulando\Services\ContactQueryService;
use Glulando\Services\TagService;

class MemberAutoresponderController
{
    /**
     * GET /member/autoresponder/status
     *
     * Einstiegspunkt der Oberflaeche. Liefert auch dann eine Antwort, wenn
     * noch kein Konto existiert — das Frontend zeigt dann den Startbildschirm
     * statt eines Fehlers.
     */
    public function status(array $params): void
    {
        $userId = $this->userId();
        $acc = AutoresponderAccountService::forUser($userId);

        if (!$acc) {
            Response::success([
                'active'         => false,
                'free_contacts'  => AutoresponderAccountService::FREE_CONTACTS,
                'free_mails'     => AutoresponderAccountService::FREE_MAILS,
            ]);
            return;
        }

        Response::success([
            'active'          => true,
            'tier'            => $acc->tier,
            // hermesRuns() prueft auch das Ablaufdatum — das Flag allein
            // wuerde nach dem letzten bezahlten Monat weiter "aktiv" melden.
            'hermes'          => AutoresponderAccountService::hermesRuns($acc),
            'hermes_until'    => $acc->hermes_until,
            'domain'          => $acc->sending_domain,
            'domain_verified' => $acc->domain_verified_at !== null,
            'usage'           => AutoresponderAccountService::contactUsage($acc),
            'counts'          => ContactQueryService::counts((int)$acc->webapp_id),
        ]);
    }

    /**
     * GET /member/autoresponder/overview — Kennzahlen der Startseite.
     *
     * `sending` sagt der Oberflaeche, ob Versand-Kennzahlen ueberhaupt
     * existieren koennen. Solange nichts versendet wurde, zeigt sie einen
     * Hinweis statt Nullen.
     */
    public function overview(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $wid = (int)$acc->webapp_id;

        Response::success([
            'usage'     => AutoresponderAccountService::contactUsage($acc),
            'stats'     => AutoresponderStatsService::overview($wid),
            'series'    => AutoresponderStatsService::growthSeries($wid, 30),
            'tags'      => AutoresponderStatsService::topTags($wid, 6),
            'campaigns' => AutoresponderStatsService::recentCampaigns($wid, 5),
            'hermes'    => AutoresponderAccountService::hermesRuns($acc),
            'domain'    => [
                'name'     => $acc->sending_domain,
                'verified' => $acc->domain_verified_at !== null,
            ],
        ]);
    }

    /**
     * POST /member/autoresponder/activate
     *
     * Legt den kostenlosen Zugang an. Idempotent — ein zweiter Aufruf gibt
     * das bestehende Konto zurueck und erzeugt keinen zweiten Mandanten.
     */
    public function activate(array $params): void
    {
        $acc = AutoresponderAccountService::ensureFor(
            $this->userId(),
            (int)($GLOBALS['webapp_id'] ?? 0)
        );

        if (!$acc) {
            Response::error('Zugang konnte nicht angelegt werden.', 500);
            return;
        }

        Response::success([
            'tier'  => $acc->tier,
            'usage' => AutoresponderAccountService::contactUsage($acc),
        ], 'Autoresponder aktiviert.', 201);
    }

    /** GET /member/autoresponder/contacts */
    public function contacts(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $res = ContactQueryService::search((int)$acc->webapp_id, [
            'q'      => $_GET['q']      ?? '',
            'status' => $_GET['status'] ?? '',
            'tag'    => $_GET['tag']    ?? '',
            'days'   => (int)($_GET['days']   ?? 0),
            'limit'  => (int)($_GET['limit']  ?? 50),
            'offset' => (int)($_GET['offset'] ?? 0),
        ]);

        Response::success([
            'contacts' => $res['rows'],
            'total'    => $res['total'],
            'usage'    => AutoresponderAccountService::contactUsage($acc),
        ]);
    }

    /** GET /member/autoresponder/tags */
    public function tags(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success(['tags' => TagService::listTags((int)$acc->webapp_id)]);
    }

    /** GET /member/autoresponder/contacts/{id} */
    public function show(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $c = $this->owned((int)($params['id'] ?? 0), (int)$acc->webapp_id);
        if (!$c) return;

        Response::success([
            'contact' => $c,
            'tags'    => ContactService::tagsOf((int)$c->id, (int)$acc->webapp_id),
        ]);
    }

    /**
     * POST /member/autoresponder/contacts
     *
     * Hier greift die Kontingentgrenze. Bewusst VOR dem Schreiben geprueft
     * und mit Klartext beantwortet — ein stiller Fehlschlag waere als
     * Ausfall wahrgenommen.
     */
    public function store(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $usage = AutoresponderAccountService::contactUsage($acc);
        if ($usage['exceeded']) {
            Response::error(
                "Kontaktgrenze erreicht ({$usage['limit']}). Bitte Stufe wechseln.",
                402
            );
            return;
        }

        $d = $this->json();
        $email = trim((string)($d['email'] ?? ''));
        if (!ContactService::isValidEmail(ContactService::normalizeEmail($email))) {
            Response::error("Ung\u{00FC}ltige E-Mail-Adresse.", 422);
            return;
        }

        $id = ContactService::upsert((int)$acc->webapp_id, $email, [
            'name'   => $d['name'] ?? null,
            'status' => 'pending',
            'source' => 'manual',
        ]);

        if (!$id) { Response::error('Kontakt konnte nicht angelegt werden.', 422); return; }
        Response::success(['id' => $id], 'Kontakt angelegt.', 201);
    }

    /** PATCH /member/autoresponder/contacts/{id} */
    public function update(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $c = $this->owned((int)($params['id'] ?? 0), (int)$acc->webapp_id);
        if (!$c) return;

        $status = (string)($this->json()['status'] ?? '');
        // Bewusst eingeschraenkt: 'bounced' und 'complained' entstehen nur
        // aus echten Zustellereignissen, nie durch einen Klick im UI.
        if (!in_array($status, ['pending','confirmed','unsubscribed'], true)) {
            Response::error('Unbekannter Status.', 422);
            return;
        }

        ContactService::setStatus((int)$acc->webapp_id, (string)$c->email, $status);
        Response::success(['status' => $status], 'Status aktualisiert.');
    }

    /**
     * POST /member/autoresponder/contacts/{id}/tag
     *
     * v1.6: Nach dem Setzen wird geprueft, ob eine aktive Sequenz auf genau
     * diesen Tag hoert. `started` sagt der Oberflaeche, wie viele Serien
     * dadurch angelaufen sind — sonst waere der Versand eine unsichtbare
     * Nebenwirkung eines harmlos wirkenden Klicks.
     */
    public function addTag(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $c = $this->owned((int)($params['id'] ?? 0), (int)$acc->webapp_id);
        if (!$c) return;

        $d = $this->json();
        $key = TagService::normalizeKey((string)($d['key'] ?? ''));
        if ($key === '') { Response::error('Tag fehlt.', 422); return; }

        ContactService::tag((int)$c->id, (int)$acc->webapp_id, $key, 'member', $d['label'] ?? null);

        $started = AutoresponderSequenceService::onTagAdded(
            (int)$c->id, (int)$acc->webapp_id, $key
        );

        Response::success(
            [
                'tags'    => ContactService::tagsOf((int)$c->id, (int)$acc->webapp_id),
                'started' => $started,
            ],
            $started > 0 ? 'Tag gesetzt. Sequenz gestartet.' : 'Tag gesetzt.'
        );
    }

    /** DELETE /member/autoresponder/contacts/{id}/tag/{key} */
    public function removeTag(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $c = $this->owned((int)($params['id'] ?? 0), (int)$acc->webapp_id);
        if (!$c) return;

        $key = TagService::normalizeKey((string)($params['key'] ?? ''));
        if ($key === '') { Response::error('Tag fehlt.', 422); return; }

        ContactService::untag((int)$c->id, (int)$acc->webapp_id, $key);
        Response::success(
            ['tags' => ContactService::tagsOf((int)$c->id, (int)$acc->webapp_id)],
            'Tag entfernt.'
        );
    }

    // ────────────────────────────────────────────── intern

    /**
     * Konto des angemeldeten Nutzers. Antwortet selbst mit 403, wenn keins
     * existiert — nicht aktiviert, kein Zugang.
     */
    private function account(): ?object
    {
        $acc = AutoresponderAccountService::forUser($this->userId());
        if (!$acc) {
            Response::error('Kein Autoresponder-Zugang vorhanden.', 403);
            return null;
        }
        return $acc;
    }

    /** Kontakt laden und gegen den eigenen Mandanten pruefen. */
    private function owned(int $id, int $wid): ?object
    {
        if ($id <= 0) { Response::error('Kontakt nicht gefunden.', 404); return null; }
        $c = ContactService::get($id);
        if (!$c || (int)$c->webapp_id !== $wid) {
            Response::error('Kontakt nicht gefunden.', 404);
            return null;
        }
        return $c;
    }

    private function userId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        return (int)$user->sub;
    }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
