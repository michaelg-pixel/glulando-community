<?php
/**
 * glulando — ESP Adapter Interface (Autoresponder-Connector)
 * 16.07.2026 — aus EspAdapter.php ausgelagert (PSR-4: 1 Klasse/Datei).
 */

namespace Glulando\Services;

interface EspAdapterInterface
{
    /** Verbindung pruefen. [ok:bool, message:string] */
    public function testConnection(): array;

    /** Listen fuer Dropdown. [['id'=>..,'name'=>..], ...] */
    public function getLists(): array;

    /** Tags fuer Dropdown. [['id'=>..,'name'=>..], ...] */
    public function getTags(): array;

    /** Kontakt anlegen/aktualisieren. [ok:bool, message:string] */
    public function upsertContact(array $contact, ?string $listId, ?string $tagId): array;
}
