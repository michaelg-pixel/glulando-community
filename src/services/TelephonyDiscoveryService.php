<?php
/**
 * glulando.de — Telephony Discovery Service v1.0
 * Liefert kontextuelle Telefonie-Hinweise fuer Wizards und Agents.
 * Nur aktiv wenn SuperAdmin Telefonie konfiguriert hat.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class TelephonyDiscoveryService
{
    private static ?bool $cache = null;

    /**
     * Prueft ob Telefonie fuer eine WebApp konfiguriert ist (vom SuperAdmin)
     */
    public static function isConfigured(int $webappId): bool
    {
        if (self::$cache !== null) return self::$cache;
        try {
            $db = Database::getInstance();
            $row = $db->queryOne(
                "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'telephony_config'",
                [$webappId]
            );
            if (!$row || empty($row->setting_value)) { self::$cache = false; return false; }
            $cfg = json_decode($row->setting_value, true);
            self::$cache = !empty($cfg['provider']);
            return self::$cache;
        } catch (\Throwable) { self::$cache = false; return false; }
    }

    /**
     * Kontextuelle Telefonie-Tipps fuer Wizards.
     * Gibt null zurueck wenn Telefonie nicht konfiguriert.
     */
    public static function getWizardHint(int $webappId, string $wizardType): ?string
    {
        if (!self::isConfigured($webappId)) return null;

        return match ($wizardType) {
            'webinar' => "💡 **Tipp:** KI-Telefonie ist aktiv! Du kannst automatische Follow-Up-Anrufe an Webinar-Teilnehmer einrichten, die nicht gekauft haben. Das steigert die Conversion um bis zu 30%.",
            'landing_page' => "💡 **Tipp:** KI-Telefonie ist aktiv! Eine KI-Sales-Hotline auf deiner Landing Page kann Besucher direkt beraten und Conversions steigern.",
            'course' => "💡 **Tipp:** KI-Telefonie ist aktiv! Du kannst automatische Feedback-Anrufe nach Kursabschluss einrichten — das steigert Zufriedenheit und Bewertungen.",
            'vsl' => "💡 **Tipp:** KI-Telefonie ist aktiv! Exit-Intent-Anrufe an VSL-Abbrecher koennen verlorene Leads zurueckholen.",
            default => null,
        };
    }

    /**
     * System-Prompt-Block fuer KI-Wizards (wird in den Wizard-Prompt injiziert).
     * Gibt dem KI-Wizard Kontext damit er Telefonie kontextuell erwaehnen kann.
     */
    public static function getWizardPromptBlock(int $webappId, string $wizardType): string
    {
        if (!self::isConfigured($webappId)) return '';

        $base = "\nTELEFONIE-FEATURE (verfuegbar):\n";
        $base .= "Die Plattform hat KI-Telefonie. Erwaehne es nur EINMAL und nur wenn es passt:\n";

        $base .= match ($wizardType) {
            'webinar' => "- Follow-Up-Anrufe an Teilnehmer die nicht gekauft haben\n- Reminder-Anrufe vor dem Webinar\n- Accountability-Anrufe fuer Coaching-Webinare\n",
            'landing_page' => "- KI-Sales-Hotline auf der Landing Page (Besucher koennen anrufen)\n- Lead-Qualify-Anrufe fuer Opt-in-Seiten\n",
            'course' => "- Feedback-Anrufe nach Kursabschluss\n- Accountability-Anrufe waehrend des Kurses\n- Reminder bei Inaktivitaet\n",
            'vsl' => "- Exit-Intent-Anrufe an VSL-Abbrecher\n- Follow-Up-Anrufe an Nicht-Kaeufer\n",
            default => '',
        };

        $base .= "Erwaehne es beilaeufig als Tipp, nicht als Hauptthema. Maximal 1x pro Wizard-Durchlauf.\n";
        return $base;
    }
}
