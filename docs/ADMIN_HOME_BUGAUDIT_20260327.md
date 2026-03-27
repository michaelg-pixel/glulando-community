# Admin Home `/admin/home` — Bug-Audit & KI-Logik
**Datum:** 27.03.2026  
**Geprüfte Dateien:** admin-home.js, admin-home-greeting-patch.js, admin-home-fix-patch.js, admin-home-mobile-fix.js, admin-home-widgets.js, admin-home-auto-tasks.js, admin-home-community-switch.js, admin-home-scroll-fix.js, AdminIntelligenceController.php, CustomerAdminController.php

---

## 🔴 BUGS (Funktional) — Priorität HOCH

### BUG-1: Umsatz-Berechnung falsch
**Dateien:** `admin-home.js` Z.~Mitte, `admin-home-widgets.js`  
**Problem:** `var rev=((cr.usage_30d??0)*0.09).toFixed(2)` berechnet Umsatz als `verbrauchte Credits × 0.09€`. Aber `usage_30d` kommt aus `credit_transactions WHERE type='usage'` (= API-Kosten-Seite). Echter Umsatz = `gekaufte Credits × 0.09€` (type='purchase').  
**Fix:** Backend `/admin/dashboard` muss `purchase_30d` separat liefern. Frontend nutzt diesen Wert.

### BUG-2: Voice Recording ist Fake
**Datei:** `admin-home.js` (`startRec()`/`stopRec()`)  
**Problem:** Zeigt nur Timer + "Sprachnachricht erhalten" Text — keine echte Audio-Aufnahme. Der echte `SpeechRecognition`-Fallback in `admin-home-fix-patch.js` wird über `#ah-wave` getriggert, das im DOM nicht existiert.  
**Fix:** Send-Button bei leerem Input soll den echten SpeechRecognition-Flow nutzen, nicht die Fake-Animation.

### BUG-3: Dashboard-API nutzt query() statt queryOne()
**Datei:** `CustomerAdminController.php` → `dashboard()`  
**Problem:** Alle Abfragen mit `$this->db->query()` (Array), Frontend liest direkt `d.credits.balance`. Funktioniert nur weil Response `[0]` übergibt — fragil.  
**Fix:** `queryOne()` verwenden für Single-Row-Queries.

### BUG-4: Community-Switch Event wird nie dispatched
**Dateien:** `admin-home.js` (Click auf `.ask-com`), `admin-home-community-switch.js`  
**Problem:** Click ruft nur `window.__ahcSwitch(com)` auf. Der CustomEvent `'community-switch'` wird nie gefeuert. `admin-home-community-switch.js` lauscht vergeblich.  
**Fix:** In `admin-home.js` bei Community-Click auch `window.dispatchEvent(new CustomEvent('community-switch', {detail:{webapp_id:com.id, community:com}}))` dispatchen.

### BUG-5: `#ah-wave` Element fehlt komplett
**Dateien:** `admin-home.js` (erstellt es nicht), `admin-home-fix-patch.js` (sucht danach)  
**Problem:** Voice-Fix-Patch sucht `#ah-wave` für Spracheingabe-Button. Element existiert nicht im DOM.  
**Fix:** Entweder `#ah-wave` im HTML einfügen oder Voice-Logic auf `#ah-send` umleiten.

---

## 🟡 BUGS (UI/UX) — Priorität MITTEL

### BUG-6: setInterval Body-Class-Toggle 100ms
**Datei:** `admin-home-fix-patch.js`  
**Problem:** `setInterval(..., 100)` toggled `body.ah-active` 10× pro Sekunde. Performance-Verschwendung.  
**Fix:** Auf 500ms erhöhen oder MutationObserver / popstate nutzen.

### BUG-7: Doppelter Skeleton-CSS-Inject
**Dateien:** `admin-home.js` + `admin-home-greeting-patch.js`  
**Problem:** Beide injecten `.ah-skel` CSS. Kein Fehler, aber unnötiger Code-Bloat.  
**Fix:** Nur an einer Stelle definieren.

### BUG-8: Cleanup-Interval Race Condition
**Datei:** `admin-home.js` (am Ende)  
**Problem:** 300ms Interval für Style-Cleanup bei Route-Wechsel kann bei schneller Navigation Styles zu früh/spät entfernen.  
**Fix:** Auf Router-Events oder `beforeunload` umstellen.

---

## 🔵 KI-LOGIK — Priorität HOCH

### KI-9: Intelligence-Briefing zeigt 0 Credits verbraucht
**Datei:** `AdminIntelligenceController.php`  
**Problem:** Response setzt immer `credits.used = 0`, auch bei Live-Analysen die `AiService::chat()` aufrufen. Der Admin sieht keinen Credit-Abzug für das Briefing.  
**Fix:** Credit-Verbrauch aus `AiService::chat()` Response extrahieren und in Response einfügen.

### KI-10: Focus-Rotation deterministisch statt datenbasiert
**Datei:** `AdminIntelligenceController.php` → `pickFocus()`  
**Problem:** Fokus = `(Wochentag + floor(Stunde/6)) % 7` — vorhersagbar, ignoriert echte Anomalien. Wenn Credits = 0, könnte trotzdem `content` als Fokus gewählt werden.  
**Fix:** Anomalien prüfen und Fokus priorisieren: Credits niedrig → `revenue`, viele Inaktive → `retention`, etc.

### KI-11: Gestriges Briefing wird ohne Hinweis gezeigt
**Datei:** `AdminIntelligenceController.php` → `getStoredBriefing()`  
**Problem:** Fallback auf gestriges Briefing wenn heute keins existiert. Admin denkt er sieht aktuelle Daten.  
**Fix:** `briefing_label` mit "(Gestern)" erweitern wenn `briefing_date < CURDATE()`.

### KI-12: Snapshot credits LEFT JOIN kann NULL liefern
**Datei:** `AdminIntelligenceController.php` → `collectSnapshot()`  
**Problem:** LEFT JOIN `webapp_credits` → wenn kein Eintrag existiert ist `balance` NULL. Anomalie meldet "0 Credits" obwohl einfach kein Datensatz vorhanden.  
**Fix:** COALESCE oder vorher prüfen ob webapp_credits Eintrag existiert.

---

## 🟢 WAS GUT FUNKTIONIERT

- Greeting-Patch: MutationObserver + Interval = robuste Erkennung
- Auto-Tasks Panel: Animierte Card-Removal, Approve/Reject Flow sauber
- Mobile-Fix CSS: Umfangreich, Safe-Area, kleine Phones berücksichtigt
- Scroll-Fix: Wheel-Event-Blocking korrekt, Auto-Scroll bei neuen Msgs
- Intelligence-Controller: Stored → Live → Fallback Kaskade ist solide
- Community-Switch Fallback mit Inline-Daten = guter UX-Fallback

---

## REIHENFOLGE FÜR FIXES (Empfehlung)

1. **BUG-1** Umsatz-Berechnung (Backend + Frontend)
2. **BUG-4** Community-Switch Event dispatchen (1 Zeile)
3. **KI-9** Credit-Tracking bei Intelligence
4. **BUG-2 + BUG-5** Voice Recording / #ah-wave vereinheitlichen
5. **KI-10** Smart Focus basierend auf Anomalien
6. **KI-11** Gestern-Hinweis bei altem Briefing
7. **BUG-6** setInterval Performance
8. Rest (BUG-3, BUG-7, BUG-8, KI-12) = niedrigere Priorität
