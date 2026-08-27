<?php
/**
 * glulando.de — Route Loader v10.53 (Lite)
 * v10.53 27.08.2026: + routes-mail-spamcheck.php (POST /api/v1/member/mail/
 *         spamcheck). Prueft eine Mail vor dem Versand auf Spam-Merkmale.
 *         Bewusst NICHT unter /member/autoresponder/ — dieselbe Pruefung
 *         wird auch dort gebraucht, wo jemand ohne eigenen Autoresponder
 *         eine Mail schreibt. Steht VOR routes-member.php, damit der
 *         statische Pfad nicht von einer dortigen Wildcard gefangen wird.
 * v10.52 26.08.2026: + routes-hermes.php (KI-Agent Hermes im Mitgliederbereich:
 *         /api/v1/member/hermes/*). Nur AuthMiddleware — die Freischaltung
 *         wird NICHT ueber eine Rolle geprueft, sondern im Controller ueber
 *         member_agent_state. Ohne Zeile kein Zugang, ohne Zugang 403.
 *         Eigener Praefix, daher keine Kollision mit den /api/v1-Wildcards
 *         aus routes-member.php.
 * v10.51 25.08.2026: + routes-member-autoresponder.php (Kundenzugang zum
 *         Autoresponder im Mitgliederbereich: /api/v1/member/autoresponder/*).
 *         Nur AuthMiddleware — der Zugang wird NICHT ueber eine Rolle,
 *         sondern im Controller ueber autoresponder_accounts geprueft.
 *         Ohne Kauf kein Konto, ohne Konto 403. Eigener Praefix, daher
 *         keine Kollision mit den /api/v1-Wildcards aus routes-member.php.
 * v10.50 18.08.2026: + routes-superadmin-mail-quota.php (Mailjet-Kontingent:
 *         GET/PATCH /api/v1/superadmin/mailjet/quota). Zeigt Ist-Verbrauch
 *         des Monats aus der Mailjet-API gegen das gebuchte Kontingent,
 *         plus Prognose und bereits eingeplante Funnel-/Kampagnen-Mails.
 *         BEWUSST vor routes-superadmin.php — dort liegen die bestehenden
 *         /superadmin/mailjet-Pfade, statisch soll zuerst greifen.
 * v10.49 17.08.2026: + routes-referral-share.php (Kurs weiterempfehlen /
 *         verschenken + Geschenk-Wahl des Werbers). Die Controller
 *         ReferralShareController und die Member-Methoden des
 *         ReferralGiftController existierten, waren aber NIE registriert —
 *         alle vier Endpoints liefen ins 404, die Karte im Kursbereich
 *         verschwand daher still. Statische Pfade im MEMBER-Block.
 * v10.48 13.08.2026: + routes-ds24-referral.php (GET /api/v1/me/ds24-referral,
 *         Auth). Gibt dem eingeloggten Mitglied die serverseitig gespeicherte
 *         DS24-Partnerkennung zurueck, damit der Kauf-Link in der Community
 *         auch ohne Cookie korrekt zugeordnet bleibt. Statischer Pfad im
 *         MEMBER-Block.
 * v10.47 07.08.2026: + routes-marketing-consent.php (nachgelagertes
 *         Newsletter-Opt-in: GET/POST /api/v1/consent/marketing, Auth).
 *         Ersetzt die Checkbox, die mit dem Magic-Link-Zugang aus dem
 *         Registrierungsformular gefallen ist — ohne sie landete kein neuer
 *         Member mehr im Autoresponder. Im MEMBER-Block, statische Pfade.
 * v10.46 07.08.2026: + routes-magic-link.php (passwortloser Zugang:
 *         POST /api/v1/auth/magic Link anfordern + /magic/verify einloesen).
 *         Statische Pfade im PUBLIC-Block, kein Auth-Middleware — der
 *         Endpoint IST die Anmeldung. Der Passwort-Login in routes-public.php
 *         bleibt unveraendert bestehen, Magic Link kommt additiv dazu.
 * v10.45 06.08.2026: + routes-wsf.php (Workshop-Funnel: Cron-Runner
 *         GET /api/v1/cron/wsf-runner?secret=... und Watch-Beacon
 *         POST /api/v1/wsf/watch). Beide bewusst ohne Auth-Middleware —
 *         Cron per CRON_SECRET, Beacon per optin_token. Im PUBLIC-Block,
 *         statische Pfade, daher keine Kollision mit {id}-Wildcards.
 * v10.44 31.07.2026: + routes-superadmin-consents.php (Nachweis der
 *         Einwilligungen nach Art. 7 Abs. 1 DSGVO: Liste, Kennzahlen,
 *         CSV-Export. GET /api/v1/superadmin/consents[/stats|/export],
 *         Auth + Superadmin, read-only).
 * v10.43 31.07.2026: + routes-nutrition.php (Ernaehrungs-Journal als
 *         Erweiterung des Erfolgs-Tagebuchs: Art.9-Einwilligung, Mahlzeiten-
 *         Eintrag, KI-Wochenanalyse, Art.17-Loeschung. GET /api/v1/nutrition/
 *         status, /week + POST /nutrition/consent, /entry, /delete).
 *         Direkt hinter routes-diary.php — schreibt in dieselbe Tabelle.
 * v10.42 24.07.2026: + routes-feed-takeover.php (Feed-Takeover, Top-Belohnung
 *         5.000 P: eigener Post steht 7 Tage ganz oben. Registriert im Block
 *         STATISCHE POST-ROUTEN, damit /posts/{id}/takeover vor den
 *         generischen Post-Routen aus routes-member.php greift).
 * v10.41 23.07.2026: + routes-fridge-thanks.php (oeffentliche DS24-Dankesseite
 *         /danke/kuehlschrank-check nach Kauf des Kuehlschrank-Checks;
 *         leitet den bereits registrierten Member zurueck in den Space).
 * v10.40 20.07.2026: + routes-diary.php (Erfolgs-Tagebuch: Member Check-in
 *         mit Streak, KI-Feedback, Wochen-Rueckblick. GET /api/v1/diary/status,
 *         /entries, /week-summary + POST /api/v1/diary/checkin).
 * v10.39 19.07.2026: + routes-fridge-scan.php (Kuehlschrank-Check: Member
 *         fotografiert Kuehlschrank -> Vision-KI Ampel-Bewertung, Tageslimit.
 *         GET /api/v1/fridge-scan/status + POST /api/v1/fridge-scan).
 * v10.38 18.07.2026: + routes-tools.php (KI Tool-Generator: Admin+Member
 *         /api/v1/admin/tools/* bzw. /api/v1/tools/* + /api/v1/community/tools).
 *         War NIE hier registriert -> alle Tool-Generator-Endpoints liefen ins
 *         Leere (404 ohne message) -> Frontend zeigte "Fehler bei der
 *         Generierung" beim Generieren und leeren Empty-State beim Laden.
 * v10.37 13.07.2026: + routes-esp.php (ESP-Bridge / Autoresponder-Connector:
 *         Admin-Config /api/v1/admin/esp, public Inbound-Webhook
 *         /api/esp/in/{token}, Cron-Worker /api/esp/worker).
 * v10.36 08.07.2026: REVERT routes-admin-webinars.php wieder entfernt.
 *         Webinar-Verwaltung bleibt SuperAdmin-only (routes-superadmin-
 *         webinars.php). Tenant-Admins erhalten KEINEN Webinar-Zugang.
 * v10.34 08.07.2026: + routes-booking.php (Terminbuchung / Calendly-Clone:
 *         public /termin/{slug} + Slots/Buchen/Storno-API + Admin-CRUD
 *         /api/v1/admin/booking/*; Jitsi-Meets pro Buchung).
 * v10.33 05.07.2026: + routes-course-rag-sync.php (KI-Wissensbasis
 *         /admin/knowledge + Course-RAG-Sync). File existierte seit v1.1,
 *         war aber NIE hier registriert -> 404 "Route not found" auf allen
 *         /admin/knowledge-Endpoints.
 * v10.32 02.07.2026: + routes-builder-public.php (Rendering /p/{slug} + CTA-
 *         Tracking) und routes-builder-admin.php (CRUD builder_pages).
 *         KI-Funnel/Page-Builder Phase 1.
 * v10.31 25.06.2026: + routes-superadmin-member-courses.php (SuperAdmin-
 *         Verwaltung der Mitglieder-Kurse fuer den tenant-losen /mitglied-
 *         Bereich; courses-Tabelle webapp_id=1; Auth+Superadmin).
 * v10.30 25.06.2026: + routes-webinar-chat.php (public Live-Chat im Webinarraum:
 *         POST /api/v1/webinar-chat/{id} mit Rate-Limit + Logging).
 * v10.29 25.06.2026: + routes-superadmin-webinars.php (SuperAdmin-Webinar-
 *         Verwaltung: CRUD, Splittest-Stats, Fake-Chats; Auth+Superadmin).
 * v10.28 25.06.2026: + routes-webinar-embed.php (public Embed-API fuer
 *         einbettbare Webinar-Anmeldeformulare auf eigenen Landeseiten:
 *         GET config, POST register, POST wa-click). Splittest + WhatsApp.
 * v10.27 15.06.2026: + routes-admin-bunny-upload.php (Admin laedt Kurs-Videos
 *         direkt zu Bunny hoch; TUS-Signatur-Endpoint fuer Direct-Upload).
 * v10.26 15.06.2026: + routes-video-heartbeat.php (Member meldet Watch-Sekunden
 *         pro Video -> Bunny-Traffic-Schaetzung pro Tenant; SuperAdmin-Kosten).
 * v10.25 23.05.2026: + routes-superadmin-seo.php (SEO-Leadgen-Steuerung:
 *         Seiten/Generierung/DataForSEO + Freebie-Kurs-CRUD, Superadmin).
 * v10.24 23.05.2026: + routes-seo-lead.php (public Conversion-Funnel der
 *         Ratgeber-Seiten: POST /api/seo-lead Opt-in + GET /api/seo-lead/confirm
 *         DOI-Bestätigung -> Freebie). Isoliert vom Signup-DOI.
 * v10.23 21.05.2026: + routes-member-spaces-ext.php (POST /spaces/{id}/checkout,
 *         /redeem-points, GET /spaces/{id}/preview). Behebt HTTP 404 beim
 *         Freischalten kostenpflichtiger Spaces (Paywall-Checkout).
 * v10.22 21.05.2026: + routes-space-webhook.php (DS24-IPN fuer kostenpflichtige
 *         Spaces: POST /api/webhooks/digistore -> SpaceDigistoreController).
 *         Behebt HTTP 404 beim DS24-Verbindungstest + fehlende Freischaltung.
 * v10.21 21.05.2026: + routes-wp-plugin-member.php (eingeloggter Kaeufer:
 *         eigene Plugin-Lizenzen + Download "Meine Plugins").
 * v10.20 20.05.2026: + routes-wp-plugin-affiliate.php (One-Click Affiliate
 *         fuer Plugin-Kaeufer mit share_token-Auth).
 * v10.19: + routes-wp-plugin-verify.php
 * v10.18: + routes-wp-plugin-thanks.php
 * v10.17: + routes-admin-link-validator.php
 * v10.16: + routes-resources.php
 * v10.15: + routes-community-slots-thanks.php
 * v10.14: + routes-superadmin-platform-courses.php
 * v10.13: + routes-poll-posts.php
 * v10.12: + routes-feature-thanks.php
 * v10.11: + routes-testimonials.php
 * v10.10: + routes-certificate-public.php
 * v10.9: + routes-course-thanks.php
 * v10.8: + routes-admin-courses.php
 * v10.7: + routes-community-schedule.php
 * v10.6: routes-post-boost + routes-super-like VOR routes-member.php
 * v10.5: + routes-rewards-batch4.php
 * v10.4: + routes-super-like.php
 * v10.3: + routes-coach-dm.php
 * v10.2: + routes-post-boost.php
 * v10.1: + routes-space-thanks.php
 * v10.0: + routes-admin-compliance.php
 * v9.0: Lite-Cleanup
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    // === PUBLIC / MARKETING ===
    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-magic-link.php')($router); // v10.46 passwortloser Zugang
    (require $dir . '/routes-marketing.php')($router);
    (require $dir . '/routes-partner-ref.php')($router);
    (require $dir . '/routes-unsubscribe.php')($router);
    (require $dir . '/routes-testimonials.php')($router);
    (require $dir . '/routes-space-thanks.php')($router);
    (require $dir . '/routes-space-webhook.php')($router); // v10.22
    (require $dir . '/routes-course-thanks.php')($router);
    (require $dir . '/routes-feature-thanks.php')($router);
    (require $dir . '/routes-fridge-thanks.php')($router); // v10.41
    (require $dir . '/routes-community-slots-thanks.php')($router);
    (require $dir . '/routes-wp-plugin-thanks.php')($router);
    (require $dir . '/routes-wp-plugin-verify.php')($router);
    (require $dir . '/routes-wp-plugin-affiliate.php')($router); // v10.20
    (require $dir . '/routes-certificate-public.php')($router);
    (require $dir . '/routes-resources.php')($router);
    (require $dir . '/routes-seo-lead.php')($router); // v10.24
    (require $dir . '/routes-webinar-embed.php')($router); // v10.28
    (require $dir . '/routes-webinar-chat.php')($router); // v10.30
    (require $dir . '/routes-builder-public.php')($router); // v10.32
    (require $dir . '/routes-booking.php')($router); // v10.34 Terminbuchung
    (require $dir . '/routes-esp.php')($router); // v10.37 ESP-Bridge (Inbound + Worker + Admin)
    (require $dir . '/routes-wsf.php')($router); // v10.45 Workshop-Funnel (Cron + Watch-Beacon)

    // === STATISCHE POST-ROUTEN ===
    (require $dir . '/routes-post-boost.php')($router);
    (require $dir . '/routes-feed-takeover.php')($router); // v10.42
    (require $dir . '/routes-super-like.php')($router);
    (require $dir . '/routes-coach-dm.php')($router);

    // === MEMBER ===
    // Statischer Pfad VOR routes-member.php — sonst faengt ihn dort eine
    // Wildcard ein.
    (require $dir . '/routes-mail-spamcheck.php')($router); // v10.53 Spam-Pruefung
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-member-spaces-ext.php')($router); // v10.23
    (require $dir . '/routes-member-upload.php')($router);
    (require $dir . '/routes-member-actions.php')($router);
    (require $dir . '/routes-rewards-batch4.php')($router);
    (require $dir . '/routes-wp-plugin-member.php')($router); // v10.21
    (require $dir . '/routes-marketing-consent.php')($router); // v10.47 Newsletter-Opt-in
    (require $dir . '/routes-ds24-referral.php')($router); // v10.48 Partnerkennung des Mitglieds
    (require $dir . '/routes-referral-share.php')($router); // v10.49 Kurs empfehlen/verschenken
    (require $dir . '/routes-member-autoresponder.php')($router); // v10.51 Autoresponder-Kundenzugang
    (require $dir . '/routes-hermes.php')($router); // v10.52 KI-Agent Hermes

    // === COMMUNITY ===
    (require $dir . '/routes-community-intel-member.php')($router);
    (require $dir . '/routes-community-schedule.php')($router);
    (require $dir . '/routes-countdown-posts.php')($router);
    (require $dir . '/routes-poll-posts.php')($router);
    (require $dir . '/routes-comment-feedback.php')($router);
    (require $dir . '/routes-gamification-earn.php')($router);
    (require $dir . '/routes-hub.php')($router);
    (require $dir . '/routes-group-invitations.php')($router);
    (require $dir . '/routes-cross-community.php')($router);

    // === TOOLS (KI Tool-Generator) === v10.38
    (require $dir . '/routes-tools.php')($router);

    // === KUEHLSCHRANK-CHECK === v10.39
    (require $dir . '/routes-fridge-scan.php')($router);

    // === ERFOLGS-TAGEBUCH === v10.40
    (require $dir . '/routes-diary.php')($router);

    // === ERNAEHRUNGS-JOURNAL === v10.43
    (require $dir . '/routes-nutrition.php')($router);

    // === COURSES ===
    (require $dir . '/routes-courses-stub.php')($router);
    (require $dir . '/routes-video-heartbeat.php')($router); // v10.26

    // === PUSH / NOTIFICATIONS ===
    (require $dir . '/routes-push.php')($router);

    // === EU AI ACT ===
    (require $dir . '/routes-ai-labels.php')($router);

    // === BILLING (DS24) + AFFILIATE-SETUP ===
    (require $dir . '/routes-sales.php')($router);
    (require $dir . '/routes-refund.php')($router);
    (require $dir . '/routes-affiliate-setup.php')($router);
    (require $dir . '/routes-affiliate-clicks.php')($router);

    // === LITE-CHAT (Admin-Home) ===
    (require $dir . '/routes-bubble-lite.php')($router);

    // === ADMIN / SUPERADMIN ===
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-admin-affiliate-sales.php')($router);
    (require $dir . '/routes-admin-own-offers.php')($router);
    (require $dir . '/routes-admin-courses.php')($router);
    (require $dir . '/routes-course-rag-sync.php')($router); // v10.33 KI-Wissensbasis
    (require $dir . '/routes-admin-bunny-upload.php')($router); // v10.27
    (require $dir . '/routes-builder-admin.php')($router); // v10.32
    (require $dir . '/routes-admin-audit-pdf.php')($router);
    (require $dir . '/routes-admin-platform-support.php')($router);
    (require $dir . '/routes-admin-compliance.php')($router);
    (require $dir . '/routes-admin-link-validator.php')($router);
    (require $dir . '/routes-superadmin-mail-quota.php')($router); // v10.50 Mailjet-Kontingent
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-superadmin-consents.php')($router); // v10.44 Einwilligungs-Nachweis
    (require $dir . '/routes-superadmin-platform-courses.php')($router);
    (require $dir . '/routes-superadmin-member-courses.php')($router); // v10.31
    (require $dir . '/routes-superadmin-seo.php')($router); // v10.25
    (require $dir . '/routes-superadmin-webinars.php')($router); // v10.29

    // === UPLOADS ===
    (require $dir . '/routes-avatar.php')($router);
};
