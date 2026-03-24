# Multi-Community Architektur — Context-Switch

**Stand:** 24. März 2026
**Status:** Architektur-Entscheidung

---

## Das Problem

Aktuell: TenantMiddleware setzt `$GLOBALS['webapp_id']` aus der Subdomain.
→ `glulando.de` = webapp_id 1, immer.
→ Alle Seiten (Branding, Members, Kurse, Funnels) arbeiten mit dieser ID.
→ Admin kann rechts Community wechseln, aber Server ignoriert das.

Ein Admin mit 10 Communities sieht ueberall nur Community 1.

---

## Die Loesung: Admin-Context-Switch

### Prinzip

Der Admin kann seine "aktive Community" wechseln. Das wird:
1. Per API-Call an den Server gesendet
2. In der Session/DB gespeichert
3. Von der TenantMiddleware als Override gelesen

### Ablauf

```
Admin klickt "gfjgfj" im Community-Panel
  → JS: POST /api/v1/admin/switch-context { webapp_id: 19 }
  → PHP: Speichert in users.active_webapp_id = 19
  → PHP: Alle nachfolgenden Requests lesen active_webapp_id
  → TenantMiddleware: Wenn Admin + active_webapp_id gesetzt → nutze DIESEN statt Subdomain
  → Branding zeigt gfjgfj-Farben
  → Members zeigt gfjgfj-Members
  → Kurse zeigt gfjgfj-Kurse
  → Alles isoliert
```

### TenantMiddleware Aenderung

```php
// VORHER:
$GLOBALS['webapp_id'] = $this->resolveFromSubdomain($host);

// NACHHER:
$webappId = $this->resolveFromSubdomain($host);
$user = $GLOBALS['auth_user'] ?? null;

// Admin-Override: Wenn Admin eine andere Community aktiv hat
if ($user && in_array($user->role, ['admin', 'superadmin'])) {
    $override = $user->active_webapp_id ?? null;
    if ($override && $this->userHasAccess($user->id, $override)) {
        $webappId = (int)$override;
    }
}

$GLOBALS['webapp_id'] = $webappId;
```

### Datenbank

```sql
ALTER TABLE users ADD COLUMN active_webapp_id BIGINT NULL;
```

Ein einziges Feld. Kein Session-Management, keine Cookies — direkt in der users-Tabelle.
Wird beim Login zurueckgesetzt auf die Standard-Community des Users.

### API-Endpoint

```
POST /api/v1/admin/switch-context
Body: { webapp_id: 19 }
Response: { success: true, active_webapp_id: 19, community_name: "gfjgfj" }
```

Prueft:
- Ist der User Admin/SuperAdmin?
- Hat er Zugriff auf diese Community (via user_community_memberships)?
- Webapp existiert und ist aktiv?

### Frontend-Aenderung

```javascript
// admin-home-communities.js → switchCommunity()
async function switchCommunity(c) {
    // Server-seitig wechseln
    await API.post('/admin/switch-context', { webapp_id: c.id });
    
    // State aktualisieren (damit alle JS-Komponenten den neuen Kontext kennen)
    if (State.webapp) State.webapp.id = c.id;
    
    // UI aktualisieren
    _active = c;
    renderList();
    renderFooter();
    injectContextBadge();
    setGlobalContext();
    
    // Briefing neu laden
    window.dispatchEvent(new CustomEvent('community-switch', ...));
}
```

### Was sich automatisch aendert (ohne weitere Code-Aenderungen)

Weil ALLE bestehenden Controller `$GLOBALS['webapp_id']` nutzen, funktionieren
nach dem Context-Switch automatisch:

| Bereich | Funktioniert sofort |
|---------|-------------------|
| /admin/branding | Ja — laedt Farben der aktiven Community |
| /admin/members | Ja — zeigt Members der aktiven Community |
| /admin/courses | Ja — zeigt Kurse der aktiven Community |
| /admin/webinars | Ja — zeigt Webinare der aktiven Community |
| /admin/funnels | Ja — zeigt Funnels der aktiven Community |
| /admin/credits | Ja — zeigt Credit-Balance der aktiven Community |
| /admin/analytics | Ja — zeigt Analytics der aktiven Community |
| /admin/spaces | Ja — zeigt Spaces der aktiven Community |
| /admin/support | Ja — zeigt Tickets der aktiven Community |
| KI-Chat/Bubble | Ja — nutzt RAG + Kontext der aktiven Community |
| Kurs-Wizard | Ja — erstellt Kurs fuer aktive Community |
| Funnel-Wizard | Ja — erstellt Funnel fuer aktive Community |

Das ist der Clou: Weil das System von Anfang an auf webapp_id-Isolation gebaut ist,
reicht es, EINE Stelle zu aendern (TenantMiddleware), und alles funktioniert.

### Was NICHT automatisch funktioniert

| Bereich | Muss angepasst werden |
|---------|----------------------|
| Sidebar Stats (Credits, Members) | Muessen sich bei Switch aktualisieren |
| Header/Title | Muss Community-Name zeigen |
| Login-Redirect | Muss active_webapp_id beruecksichtigen |

### Fuer Members

Members brauchen keinen Context-Switch — sie sehen alle Communities im Hub
und navigieren per Klick in die jeweilige Community. Der Hub-View (WhatsApp-Style)
laedt Daten cross-community ueber die Hub-API.

---

## Umsetzungs-Schritte

| # | Was | Aufwand |
|---|-----|---------|
| 1 | ALTER TABLE users ADD active_webapp_id | 1 Min |
| 2 | POST /admin/switch-context Endpoint | 30 Min |
| 3 | TenantMiddleware Override | 30 Min |
| 4 | admin-home-communities.js → API-Call bei Switch | 15 Min |
| 5 | Sidebar Stats bei Switch aktualisieren | 15 Min |
| 6 | Testen: Branding, Members, Kurse nach Switch | 30 Min |
| **Gesamt** | | **~2 Stunden** |

---

## Sicherheit

- Admin kann NUR Communities switchen wo er Moderator ist (geprueft via user_community_memberships)
- SuperAdmin kann alle aktiven Communities switchen
- Members koennen NICHT switchen (nur Hub-View)
- active_webapp_id wird beim Logout zurueckgesetzt
- Bei Subdomain-Zugriff (z.B. lars-fitness.glulando.de) wird der Override IGNORIERT — Subdomain hat Vorrang
