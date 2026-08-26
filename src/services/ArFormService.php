<?php
/**
 * glulando.de — ArFormService v1.0 (26.08.2026)
 *
 * Anmeldeformulare des Autoresponders: speichern, laden, pruefen.
 *
 * WAS HIER NICHT STEHT: der Bausatz (Feldkatalog, Gestaltungselemente,
 * Voreinstellungen) liegt in ArFormCatalog. Das oeffentliche Ausliefern
 * macht ArFormRenderController, die Annahme der Eingaben ArOptinController.
 * Drei Zustaendigkeiten, drei Dateien — die Definition bleibt an EINER
 * Stelle.
 *
 * ALLES AUS DEM EDITOR IST UNGEPRUEFT. sanitizeFields() wirft jedes Feld
 * weg, das nicht im Katalog steht, und entfernt HTML aus jeder
 * Beschriftung: die Texte werden spaeter auf fremden Seiten ausgegeben.
 * `email` wird erzwungen — ein Anmeldeformular ohne Adressfeld waere
 * sinnlos, und der Editor koennte sie versehentlich entfernen.
 *
 * Fail-silent nach aussen: Fehler werden geloggt und als Text gemeldet,
 * nie geworfen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArFormService
{
    /** Obergrenze je Konto. */
    public const MAX_FORMS = 30;

    /** Hoechstens so viele Elemente auf einer Buehne. */
    public const MAX_FIELDS = 25;

    // ────────────────────────────────────────────── lesen

    /** @return array<int,object> */
    public static function all(int $userId): array
    {
        if ($userId <= 0) return [];
        try {
            return Database::getInstance()->query(
                "SELECT id, name, status, views, submits, updated_at
                   FROM ar_forms WHERE user_id = ? ORDER BY id DESC",
                [$userId]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[ArForm] all: ' . $e->getMessage());
            return [];
        }
    }

    public static function one(int $userId, int $id): ?object
    {
        if ($userId <= 0 || $id <= 0) return null;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT * FROM ar_forms WHERE id = ? AND user_id = ? LIMIT 1",
                [$id, $userId]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('[ArForm] one: ' . $e->getMessage());
            return null;
        }
    }

    /** Oeffentliche Sicht — ohne user_id, nur wenn das Formular live ist. */
    public static function live(int $id): ?object
    {
        if ($id <= 0) return null;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT * FROM ar_forms WHERE id = ? AND status = 'live' LIMIT 1",
                [$id]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('[ArForm] live: ' . $e->getMessage());
            return null;
        }
    }

    public static function present(object $f, bool $full = true): array
    {
        $out = [
            'id'      => (int)$f->id,
            'name'    => (string)$f->name,
            'status'  => (string)$f->status,
            'views'   => (int)($f->views ?? 0),
            'submits' => (int)($f->submits ?? 0),
            'updated' => $f->updated_at ?? null,
        ];
        if (!$full) return $out;

        $out['fields']   = self::decode($f->fields ?? null, ArFormCatalog::starter());
        $out['design']   = self::decode($f->design ?? null, []) + ArFormCatalog::defaultDesign();
        $out['settings'] = self::decode($f->settings ?? null, []) + ArFormCatalog::defaultSettings();
        return $out;
    }

    // ────────────────────────────────────────────── schreiben

    /**
     * Anlegen oder aendern.
     *
     * @param int $id 0 = neu
     * @return array{ok:bool,error?:string,id?:int}
     */
    public static function save(int $userId, int $webappId, int $id, array $in): array
    {
        $name = trim((string)($in['name'] ?? ''));
        $name = preg_replace('/[\r\n\t]+/', ' ', $name) ?? '';
        $name = mb_substr(trim($name), 0, 120);
        if ($name === '') $name = 'Anmeldeformular';

        $fields = self::sanitizeFields(is_array($in['fields'] ?? null) ? $in['fields'] : []);
        if (!$fields) return ['ok' => false, 'error' => 'Das Formular braucht mindestens das Feld E-Mail.'];

        $design   = self::sanitizeDesign(is_array($in['design'] ?? null) ? $in['design'] : []);
        $settings = self::sanitizeSettings(is_array($in['settings'] ?? null) ? $in['settings'] : []);
        $status   = ((string)($in['status'] ?? 'draft') === 'live') ? 'live' : 'draft';

        try {
            $db = Database::getInstance();

            if ($id > 0) {
                if (!self::one($userId, $id)) return ['ok' => false, 'error' => 'Formular nicht gefunden.'];
                $db->execute(
                    "UPDATE ar_forms SET name = ?, status = ?, fields = ?, design = ?,
                            settings = ?, updated_at = NOW()
                      WHERE id = ? AND user_id = ?",
                    [$name, $status, json_encode($fields), json_encode($design),
                     json_encode($settings), $id, $userId]
                );
                return ['ok' => true, 'id' => $id];
            }

            $cnt = $db->queryOne("SELECT COUNT(*) AS c FROM ar_forms WHERE user_id = ?", [$userId]);
            if ($cnt && (int)$cnt->c >= self::MAX_FORMS) {
                return ['ok' => false, 'error' => 'Mehr als ' . self::MAX_FORMS . ' Formulare sind nicht vorgesehen.'];
            }

            $newId = (int)$db->insert(
                "INSERT INTO ar_forms (user_id, webapp_id, name, status, fields, design, settings)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$userId, $webappId, $name, $status, json_encode($fields),
                 json_encode($design), json_encode($settings)]
            );
            return ['ok' => true, 'id' => $newId];
        } catch (\Throwable $e) {
            error_log('[ArForm] save: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Formular konnte nicht gespeichert werden.'];
        }
    }

    public static function remove(int $userId, int $id): bool
    {
        if (!self::one($userId, $id)) return false;
        try {
            Database::getInstance()->execute(
                "DELETE FROM ar_forms WHERE id = ? AND user_id = ?", [$id, $userId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ArForm] remove: ' . $e->getMessage());
            return false;
        }
    }

    /** Zaehler. Fehler werden verschluckt — eine Statistik darf nichts blockieren. */
    public static function countUp(int $id, string $what): void
    {
        $col = $what === 'submit' ? 'submits' : 'views';
        try {
            Database::getInstance()->execute(
                "UPDATE ar_forms SET {$col} = {$col} + 1 WHERE id = ?", [$id]
            );
        } catch (\Throwable $e) {
            // absichtlich still
        }
    }

    // ────────────────────────────────────────────── Pruefung

    /**
     * Buehne saeubern. Alles, was nicht im Katalog steht, fliegt raus.
     * Ein Feld kommt hoechstens einmal vor — zwei Eingaben auf dasselbe
     * Ziel wuerden sich beim Absenden gegenseitig ueberschreiben.
     */
    public static function sanitizeFields(array $rows): array
    {
        $cat = [];
        foreach (ArFormCatalog::catalog() as $c) $cat[$c['key']] = $c;
        $blocks = [];
        foreach (ArFormCatalog::blocks() as $b) $blocks[$b['type']] = $b;

        $out      = [];
        $seen     = [];
        $hasEmail = false;

        foreach (array_slice($rows, 0, self::MAX_FIELDS) as $i => $r) {
            if (!is_array($r)) continue;
            $type = (string)($r['type'] ?? '');

            if (isset($blocks[$type])) {
                $out[] = [
                    'id'   => 'b' . ($i + 1),
                    'type' => $type,
                    'text' => mb_substr(self::plain((string)($r['text'] ?? '')), 0, 400),
                    'url'  => filter_var((string)($r['url'] ?? ''), FILTER_VALIDATE_URL) ?: '',
                    'size' => max(4, min(80, (int)($r['size'] ?? 16))),
                ];
                continue;
            }

            $key = (string)($r['field'] ?? '');
            if (!isset($cat[$key]) || isset($seen[$key])) continue;
            $seen[$key] = true;
            $c = $cat[$key];
            if ($key === 'email') $hasEmail = true;

            $opts = [];
            foreach (array_slice((array)($r['options'] ?? $c['options'] ?? []), 0, 12) as $o) {
                $o = mb_substr(self::plain((string)$o), 0, 60);
                if ($o !== '') $opts[] = $o;
            }

            $out[] = [
                'id'          => 'f' . ($i + 1),
                'type'        => $c['type'],
                'field'       => $key,
                'store'       => $c['store'],
                'label'       => mb_substr(self::plain((string)($r['label'] ?? $c['label'])), 0, 80) ?: $c['label'],
                'placeholder' => mb_substr(self::plain((string)($r['placeholder'] ?? '')), 0, 80),
                'required'    => $key === 'email' ? true : !empty($r['required']),
                'options'     => $opts,
                'width'       => ((string)($r['width'] ?? 'full') === 'half') ? 'half' : 'full',
            ];
        }

        if (!$hasEmail) return [];
        return $out;
    }

    private static function sanitizeDesign(array $in): array
    {
        $d = ArFormCatalog::defaultDesign();
        foreach (['accent', 'background', 'text'] as $k) {
            $v = strtoupper(trim((string)($in[$k] ?? '')));
            if (preg_match('/^#[0-9A-F]{6}$/', $v)) $d[$k] = $v;
        }
        $d['radius']      = max(0, min(28, (int)($in['radius'] ?? $d['radius'])));
        $d['width']       = max(280, min(760, (int)($in['width'] ?? $d['width'])));
        $d['columns']     = ((int)($in['columns'] ?? 1) === 2) ? 2 : 1;
        $d['button_text'] = mb_substr(self::plain((string)($in['button_text'] ?? '')), 0, 40)
                            ?: $d['button_text'];
        $d['button_full'] = !empty($in['button_full']);
        $d['shadow']      = !empty($in['shadow']);
        return $d;
    }

    private static function sanitizeSettings(array $in): array
    {
        $s = ArFormCatalog::defaultSettings();
        $s['tag']          = TagService::normalizeKey((string)($in['tag'] ?? ''));
        $s['redirect_url'] = filter_var((string)($in['redirect_url'] ?? ''), FILTER_VALIDATE_URL) ?: '';
        $s['privacy_url']  = filter_var((string)($in['privacy_url'] ?? ''), FILTER_VALIDATE_URL) ?: '';
        $s['success_text'] = mb_substr(self::plain((string)($in['success_text'] ?? '')), 0, 200)
                             ?: $s['success_text'];
        $s['consent_text'] = mb_substr(self::plain((string)($in['consent_text'] ?? '')), 0, 400)
                             ?: $s['consent_text'];
        return $s;
    }

    /** Kein HTML in Beschriftungen — sie werden auf fremden Seiten ausgegeben. */
    private static function plain(string $raw): string
    {
        $v = strip_tags(trim($raw));
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $v) ?? '';
        return trim(preg_replace('/\s{2,}/u', ' ', $v) ?? '');
    }

    private static function decode($raw, array $fallback): array
    {
        if ($raw === null || $raw === '') return $fallback;
        $v = json_decode((string)$raw, true);
        return is_array($v) && $v ? $v : $fallback;
    }
}
