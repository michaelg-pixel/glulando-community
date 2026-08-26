<?php
/**
 * glulando.de — ArFormCatalog v1.0 (26.08.2026)
 *
 * Der Bausatz des Formular-Editors: welche Felder es gibt, welche
 * Gestaltungselemente, und womit ein neues Formular startet.
 *
 * DAS IST EINE WEISSE LISTE. Der Editor darf nur auf die Buehne legen, was
 * hier steht. Grund: jeder Wert landet spaeter in `contacts.meta` und in
 * einer Mail — ein frei erfundener Feldschluessel waere eine offene Tuer
 * fuer beliebige Daten. Neue Felder kommen HIER dazu, nie im Frontend.
 *
 * `store` sagt, wohin der Wert geht:
 *   email → contacts.email, name → contacts.name, meta → contacts.meta
 *
 * DATENSPARSAMKEIT (Art. 5 DSGVO): erhoben werden darf nur, was fuer den
 * Zweck noetig ist. Deshalb traegt ein Teil der Felder ein `hint`, das im
 * Editor sichtbar wird, und nur `email` ist Pflicht. Ein Formular mit zehn
 * Pflichtfeldern ist nicht nur rechtlich heikel — es konvertiert auch
 * schlechter.
 *
 * Herausgeloest aus ArFormService, damit dort nur die Logik steht.
 */

namespace Glulando\Services;

class ArFormCatalog
{
    /** Erlaubte Eingabefelder. */
    public static function catalog(): array
    {
        return [
            // ── Kontakt ────────────────────────────────────────────
            ['key'=>'email','label'=>'E-Mail-Adresse','type'=>'email','store'=>'email',
             'group'=>'Kontakt','required'=>true,'fixed'=>true,
             'hint'=>'Pflicht und nicht entfernbar — ohne sie gibt es keine Anmeldung.'],
            ['key'=>'first_name','label'=>'Vorname','type'=>'text','store'=>'meta','group'=>'Kontakt',
             'hint'=>'Für die persönliche Anrede in deinen Mails.'],
            ['key'=>'last_name','label'=>'Nachname','type'=>'text','store'=>'meta','group'=>'Kontakt'],
            ['key'=>'name','label'=>'Vollständiger Name','type'=>'text','store'=>'name','group'=>'Kontakt',
             'hint'=>'Alternative zu Vor- und Nachname — nicht beides nehmen.'],
            ['key'=>'salutation','label'=>'Anrede','type'=>'select','store'=>'meta','group'=>'Kontakt',
             'options'=>['Frau','Herr','Keine Angabe']],
            ['key'=>'phone','label'=>'Telefon','type'=>'tel','store'=>'meta','group'=>'Kontakt',
             'hint'=>'Werbeanrufe brauchen eine eigene Einwilligung (§ 7 UWG).'],
            ['key'=>'mobile','label'=>'Mobilnummer','type'=>'tel','store'=>'meta','group'=>'Kontakt'],

            // ── Anschrift ──────────────────────────────────────────
            ['key'=>'street','label'=>'Straße','type'=>'text','store'=>'meta','group'=>'Anschrift'],
            ['key'=>'house_no','label'=>'Hausnummer','type'=>'text','store'=>'meta','group'=>'Anschrift'],
            ['key'=>'zip','label'=>'PLZ','type'=>'text','store'=>'meta','group'=>'Anschrift'],
            ['key'=>'city','label'=>'Ort','type'=>'text','store'=>'meta','group'=>'Anschrift'],
            ['key'=>'country','label'=>'Land','type'=>'select','store'=>'meta','group'=>'Anschrift',
             'options'=>['Deutschland','Österreich','Schweiz','Anderes Land']],

            // ── Geschäftlich ───────────────────────────────────────
            ['key'=>'company','label'=>'Firma','type'=>'text','store'=>'meta','group'=>'Geschäftlich'],
            ['key'=>'position','label'=>'Position','type'=>'text','store'=>'meta','group'=>'Geschäftlich'],
            ['key'=>'homepage','label'=>'Webseite','type'=>'url','store'=>'meta','group'=>'Geschäftlich'],

            // ── Weitere ────────────────────────────────────────────
            ['key'=>'birthday','label'=>'Geburtsdatum','type'=>'date','store'=>'meta','group'=>'Weitere',
             'hint'=>'Nur erheben, wenn du es wirklich brauchst.'],
            ['key'=>'message','label'=>'Nachricht','type'=>'textarea','store'=>'meta','group'=>'Weitere'],
            ['key'=>'custom_1','label'=>'Eigene Frage 1','type'=>'text','store'=>'meta','group'=>'Weitere',
             'hint'=>'Beschriftung frei wählbar.'],
            ['key'=>'custom_2','label'=>'Eigene Frage 2','type'=>'text','store'=>'meta','group'=>'Weitere'],
            ['key'=>'choice_1','label'=>'Eigene Auswahl','type'=>'select','store'=>'meta','group'=>'Weitere',
             'options'=>['Antwort A','Antwort B']],
            ['key'=>'check_1','label'=>'Eigenes Häkchen','type'=>'checkbox','store'=>'meta','group'=>'Weitere',
             'hint'=>'Für Zusatzeinwilligungen. Darf nie vorangehakt sein.'],
        ];
    }

    /** Reine Gestaltungselemente ohne Eingabe. */
    public static function blocks(): array
    {
        return [
            ['key'=>'headline','label'=>'Überschrift','type'=>'headline','group'=>'Gestaltung'],
            ['key'=>'text','label'=>'Textabsatz','type'=>'text_block','group'=>'Gestaltung'],
            ['key'=>'image','label'=>'Bild','type'=>'image','group'=>'Gestaltung'],
            ['key'=>'divider','label'=>'Trennlinie','type'=>'divider','group'=>'Gestaltung'],
            ['key'=>'spacer','label'=>'Abstand','type'=>'spacer','group'=>'Gestaltung'],
        ];
    }

    /** Voreinstellung der Gestaltung. */
    public static function defaultDesign(): array
    {
        return [
            'accent'      => '#0891B2',
            'background'  => '#FFFFFF',
            'text'        => '#0F172A',
            'radius'      => 12,
            'width'       => 460,
            'columns'     => 1,
            'button_text' => 'Jetzt eintragen',
            'button_full' => true,
            'shadow'      => true,
        ];
    }

    /**
     * Voreinstellungen des Verhaltens.
     *
     * `consent_text` ist bewusst vorbelegt: ein Formular ohne Hinweis auf
     * Zweck und Abmeldung waere nicht rechtssicher, und ein leeres Feld
     * wuerde in der Praxis leer bleiben.
     */
    public static function defaultSettings(): array
    {
        return [
            'tag'          => '',
            'redirect_url' => '',
            'success_text' => 'Fast geschafft: bitte bestätige den Link in deiner E-Mail.',
            'consent_text' => 'Ich möchte den kostenlosen Newsletter erhalten und akzeptiere '
                            . 'die Datenschutzerklärung. Abmeldung jederzeit möglich.',
            'privacy_url'  => '',
        ];
    }

    /** Womit ein neues Formular startet — bewusst minimal. */
    public static function starter(): array
    {
        return [
            ['id'=>'b1','type'=>'headline','text'=>'Trag dich ein'],
            ['id'=>'b2','type'=>'text_block','text'=>'Du bekommst eine E-Mail zur Bestätigung.'],
            ['id'=>'f1','type'=>'email','field'=>'email','store'=>'email','label'=>'E-Mail-Adresse',
             'placeholder'=>'name@beispiel.de','required'=>true,'options'=>[],'width'=>'full'],
        ];
    }
}
