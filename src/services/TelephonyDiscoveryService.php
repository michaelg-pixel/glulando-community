<?php
/**
 * glulando.de — Telephony Discovery Service v2.0
 * v2.0: Prueft platform_settings statt webapp_settings (2-Stufen-Architektur)
 * Liefert kontextuelle Telefonie-Hinweise fuer Wizards und Agents.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class TelephonyDiscoveryService
{
    private static ?bool $cache = null;

    /**
     * Prueft ob Telefonie PLATTFORMWEIT aktiviert ist (SuperAdmin)
     * UND ob die WebApp einen Agent ausgewaehlt hat (Admin)
     */
    public static function isConfigured(int $webappId): bool
    {
        if (self::$cache !== null) return self::$cache;
        try {
            $db = Database::getInstance();

            // 1. Plattform-Level: Provider + Key + enabled?
            $enabled = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'telephony_enabled'");
            if (!$enabled || $enabled->value !== 'true') { self::$cache = false; return false; }

            $hasKey = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'telephony_api_key_enc'");
            if (!$hasKey || empty($hasKey->value)) { self::$cache = false; return false; }

            // 2. WebApp-Level: Hat Admin einen Agent gewaehlt?
            $agent = $db->queryOne(
                "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'telephony_agent_id'",
                [$webappId]
            );
            self::$cache = !empty($agent->setting_value ?? '');
            return self::$cache;
        } catch (\Throwable) { self::$cache = false; return false; }
    }

    /** Kontextuelle Telefonie-Tipps fuer Wizards */
    public static function getWizardHint(int $webappId, string $wizardType): ?string
    {
        if (!self::isConfigured($webappId)) return null;

        return match ($wizardType) {
            'webinar' => "💡 **Tipp:** KI-Telefonie ist aktiv! Du kannst automatische Follow-Up-Anrufe an Webinar-Teilnehmer einrichten, die nicht gekauft haben. Das steigert die Conversion um bis zu 30%.",
            'landing_page' => "💡 **Tipp:** KI-Telefonie ist aktiv! Eine KI-Sales-Hotline auf deiner Landing Page kann Besucher direkt beraten und Conversions steigern.",
            'course' => "💡 **Tipp:** KI-Telefonie ist aktiv! Du kannst automatische Feedback-Anrufe nach Kursabschluss einrichten.",
            'vsl' => "💡 **Tipp:** KI-Telefonie ist aktiv! Exit-Intent-Anrufe an VSL-Abbrecher koennen verlorene Leads zurueckholen.",
            default => null,
        };
    }

    /** System-Prompt-Block fuer KI-Wizards */
    public static function getWizardPromptBlock(int $webappId, string $wizardType): string
    {
        if (!self::isConfigured($webappId)) return '';

        $base = "\nTELEFONIE-FEATURE (verfuegbar):\n";
        $base .= "Die Plattform hat KI-Telefonie. Erwaehne es nur EINMAL und nur wenn es passt:\n";

        $base .= match ($wizardType) {
            'webinar' => "- Follow-Up-Anrufe an Teilnehmer die nicht gekauft haben\n- Reminder-Anrufe vor dem Webinar\n",
            'landing_page' => "- KI-Sales-Hotline auf der Landing Page\n- Lead-Qualify-Anrufe fuer Opt-in-Seiten\n",
            'course' => "- Feedback-Anrufe nach Kursabschluss\n- Accountability-Anrufe waehrend des Kurses\n",
            'vsl' => "- Exit-Intent-Anrufe an VSL-Abbrecher\n- Follow-Up-Anrufe an Nicht-Kaeufer\n",
            default => '',
        };

        $base .= "Erwaehne es beilaeufig als Tipp, nicht als Hauptthema. Maximal 1x pro Wizard-Durchlauf.\n";
        return $base;
    }
}
