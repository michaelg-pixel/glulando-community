/**
 * boot-stubs.js v1.0
 * Sichere No-Op Stubs fuer Funktionen aus spaet ladenden Scripts.
 * Verhindert ReferenceError wenn Boot-IIFE vor allen Scripts resolved.
 * Typisches Problem: Mobile Chrome, erste Navigation, langsame Script-Ladung.
 * Die echten Implementierungen ueberschreiben diese Stubs automatisch.
 */
if (typeof initAdminTutorialBanner === 'undefined') {
    window.initAdminTutorialBanner = async function() {};
}
