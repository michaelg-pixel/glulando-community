<?php
/**
 * glulando — ESP Adapter (Autoresponder-Connector)
 *
 * HINWEIS (16.07.2026): Diese Sammeldatei wurde in einzelne, PSR-4-konforme
 * Dateien aufgeteilt (Composer-Autoloader laedt nur 1 Klasse pro Datei,
 * Dateiname = Klassenname). Die Klassen liegen jetzt in:
 *
 *   EspAdapterInterface.php   — Interface
 *   EspAdapterBase.php        — abstrakte Basis (HTTP-Helfer)
 *   BrevoAdapter.php
 *   QuentnAdapter.php
 *   GetResponseAdapter.php
 *   MailjetAdapter.php
 *   GenericWebhookAdapter.php
 *   EspAdapterFactory.php     — Factory (EspAdapterFactory::make / PROVIDERS)
 *
 * Diese Datei ist bewusst leer (keine Klassendefinitionen mehr), damit es
 * keine "Cannot redeclare class"-Fehler gibt. Nicht wieder befuellen.
 */

namespace Glulando\Services;
