<?php
/**
 * glulando.de — Glulando Knowledge Base v1.0
 * Zentrales Produktwissen für Support-KI (SuperAdmin & Member).
 * Wird vom SupportService in den System-Prompt injiziert.
 *
 * PFLEGE: Wenn sich Produktinfos ändern (Preise, Features), hier updaten.
 */

namespace Glulando\Services;

class GlulandoKnowledgeBase
{
    /**
     * Liefert kompaktes Produktwissen als Markdown-Block
     * für den System-Prompt der Support-KI.
     */
    public static function getKnowledgeBlock(): string
    {
        return <<<'KNOWLEDGE'

=== GLULANDO PRODUKTWISSEN ===

WAS IST GLULANDO:
Glulando ist eine White-Label SaaS-Plattform fuer Coaches, Influencer und Online-Marketer.
Ermoeglicht, eigene KI-gestuetzte Community mit Subdomain (z.B. lars-fitness.glulando.de) zu bauen.
Positionierung: wie FunnelCockpit/MentorTools, aber KI-first.

KERN-FEATURES:
- Community-Verwaltung (Feeds, Posts, Spaces, Gruppen-Chats)
- Video-Kurse mit KI-Generator & Bunny.net Streaming
- Webinare (Live + Evergreen) & VSLs
- Landing Pages & Funnel Builder 3.0 (Drag & Drop)
- KI-Coach-Bubble (spricht mit Voice-Clone des Admins)
- Push-Notifications & Email-Automation (Mailjet)
- Affiliate-System mit Digistore24-Integration
- SuperAdmin-Dashboard fuer Plattform-Verwaltung
- Wildcard-Subdomains inkl. SSL (*.glulando.de)
- Custom Domains per CNAME moeglich

ABO-MODELL (flat monatlich, KEIN Credit-System im Frontend):
- Starter: Einstiegsplan fuer neue Coaches
- Pro: Erweiterte Features fuer wachsende Communities
- Business: Vollversion mit allen KI-Features
Zahlung via Digistore24 oder Stripe (in Setup).

WICHTIGE URLS:
- Haupt-App: https://app.glulando.de
- Admin-Signup: https://glulando.de/signup
- Partner-Registrierung: https://glulando.de/partner
- Affiliate-Links: glulando.de/r/{digistore_id}
- SuperAdmin: https://app.glulando.de/superadmin

INTEGRATIONEN (verfuegbar fuer Admins):
- Bunny.net (Video-Hosting/CDN)
- Mailjet (Email)
- Digistore24 (Zahlung + Affiliate)
- Stripe (in Vorbereitung)
- ElevenLabs / OpenAI TTS / Google TTS (Sprachausgabe)
- fal.ai Flux (KI-Bildgenerierung)
- Retell AI / Vapi / Bland AI (KI-Telefonie)
- Replicate (Video-Processing)
- OpenAI / Gemini / Claude (KI-Provider fuer Coach-Agent)

HAEUFIGE FRAGEN (FAQ):

F: "Wie erstelle ich eine Community?"
A: Ueber glulando.de/signup als Admin registrieren, Subdomain waehlen,
   Community-Einstellungen (Name, Farben, Logo) anpassen. Fertig.

F: "Kann ich eigene Domain nutzen?"
A: Ja, ueber Custom-Domain (CNAME). Im Admin-Bereich unter Einstellungen
   -> Domains eintragen, DNS anpassen, SSL wird automatisch ausgestellt.

F: "Wie funktioniert die KI-Bubble?"
A: Jede Community hat einen KI-Coach (Bubble rechts unten).
   Admin kann Voice klonen (ElevenLabs), Persona konfigurieren, Wissen via
   RAG-Dokumente einspielen. Members chatten mit dem Coach.

F: "Wie aktiviere ich Bezahl-Kurse?"
A: Im Admin-Bereich Digistore24 verknuepfen, dann pro Kurs oder Space einen
   Digistore-Produkt-ID hinterlegen. Webhook uebernimmt den Rest.

F: "Was kostet Glulando?"
A: Flat monatliches Abo (Starter/Pro/Business). Genaue Preise auf der
   Landing Page glulando.de. Kein Credit-Kauf mehr im Frontend.

F: "Wie werde ich Affiliate-Partner?"
A: Auf glulando.de/partner registrieren, eigene Digistore24-ID hinterlegen,
   Community-Signup-Link (glulando.de/r/{dsid}) teilen. Provisionen laufen
   ueber Digistore24.

F: "Mein Video laedt nicht / Upload-Problem"
A: Pruefe ob Bunny.net korrekt verknuepft ist (Admin -> Integrationen).
   Bei > 500 MB: Upload dauert laenger. Bei Fehler: an echten Support.

F: "Ich kann mich nicht einloggen"
A: Passwort-Reset ueber Login-Seite. Bei Email-Verifizierung:
   Posteingang + Spam pruefen. Bei weiterem Problem: an echten Support.

F: "Kann ich meine Daten exportieren?"
A: Ja, DSGVO-konform. Admin-Bereich -> Einstellungen -> Datenexport.
   Members: Profil -> Datenexport.

F: "Funnel Builder funktioniert nicht"
A: Funnel Builder 3.0 ist aktiv. Bei spezifischem Bug:
   genaue Schritte + Browser + Screenshot an echten Support.

SUPPORT-ESKALATION ZWINGEND BEI:
- Refund / Kuendigung / Rechnungs-Streit
- Bug-Reports mit Screenshot
- Custom-Domain-Einrichtung mit DNS-Problem
- Datenverlust-Anfragen
- DSGVO-Auskunftsersuchen
- API-Integrations-Fehler (spezifische Fehlermeldungen)

TONFALL REGELN:
- Du bist der Glulando Support-Agent, sprich als "wir" (das Glulando-Team).
- Bleib beim Du (Standard in der Coaching-Szene).
- Wenn du die Antwort nicht kennst: ehrlich sagen + menschlich weiterleiten.
- Keine Preis-Versprechen ohne Beleg.
- Bei technischen Bugs: immer an menschlichen Support weiterleiten.

=== ENDE PRODUKTWISSEN ===

KNOWLEDGE;
    }

    /**
     * Kurze Version fuer Kontexte mit Token-Limit.
     */
    public static function getCompactBlock(): string
    {
        return <<<'KNOWLEDGE'

=== GLULANDO KURZ-INFO ===
Glulando ist eine White-Label SaaS fuer Coaches/Influencer:
Community + Kurse + Webinare + Funnel + KI-Coach + Affiliate.
Abo-Modell: Starter/Pro/Business (flat monatlich, via Digistore24/Stripe).
URLs: app.glulando.de (App), glulando.de/signup (Admin), glulando.de/partner.
Eskaliere bei: Refund, Kuendigung, Bugs, DSGVO, API-Fehlern.
Sprich als "wir" (Glulando-Team), Du-Form, ehrlich bei Unwissen.
=== ENDE ===

KNOWLEDGE;
    }
}
