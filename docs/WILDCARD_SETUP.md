# 🌐 Wildcard-Setup: *.glulando.de Subdomains

**Stand:** 02.03.2026 — **KOMPLETT UMGESETZT** ✅

## Status
- ✅ TenantMiddleware.php — löst Subdomains + Custom Domains auf
- ✅ custom_domains Tabelle + CustomDomainController
- ✅ webapps.subdomain Feld
- ✅ DNS: Cloudflare (migriert von Hostinger) mit Wildcard A-Record
- ✅ SSL: acme.sh Wildcard-Zertifikat via Cloudflare DNS-API (auto-renewal)
- ✅ Nginx: Wildcard Server-Block direkt zu PHP-FPM
- ✅ Getestet: lars-fitness.glulando.de, sabine-kurse.glulando.de — beide live

## DNS-Provider
- **Cloudflare** (Free Plan) — migriert von Hostinger am 02.03.2026
- Nameserver: adam.ns.cloudflare.com, melody.ns.cloudflare.com
- Zone-ID: c1471f6bf294563b7efa598269b480ac
- API-Token: gespeichert in /root/.acme.sh/account.conf
- Proxy: OFF (DNS only / graue Wolke) für alle Records

## DNS-Records (Cloudflare)
```
A      glulando.de       72.62.62.26    DNS only
A      *                 72.62.62.26    DNS only  ← Wildcard
CNAME  bridge            glulando.de    DNS only
CNAME  cname             glulando.de    DNS only  ← für Custom Domains
```

## SSL-Zertifikat
- Methode: acme.sh + Cloudflare DNS-01 Challenge
- Zertifikat: `/root/.acme.sh/glulando.de_ecc/fullchain.cer`
- Key: `/root/.acme.sh/glulando.de_ecc/glulando.de.key`
- Typ: ECC (ec-256)
- Domains: glulando.de + *.glulando.de
- Auto-Renewal: Cronjob alle 60 Tage via Cloudflare API
- Reload: `--reloadcmd "systemctl reload nginx"`

## Nginx Config
- Datei: `/etc/nginx/sites-enabled/glulando-wildcard.conf`
- **Direkt zu PHP-FPM** (Port 127.0.0.1:20002) — NICHT über Varnish/8080
- PHP-Version: 8.5 (CloudPanel Pool: `/etc/php/8.5/fpm/pool.d/glulando.de.conf`)
- CloudPanel-Config (`glulando.de.conf`) bleibt unverändert für Hauptdomain

## Flow
```
lars-fitness.glulando.de
→ Cloudflare DNS: *.glulando.de → 72.62.62.26
→ Nginx: glulando-wildcard.conf (SSL 443)
→ PHP-FPM 8.5 (Port 20002) direkt
→ index.php → TenantMiddleware
→ Host: lars-fitness.glulando.de
→ Regex: subdomain = "lars-fitness"
→ DB: webapps WHERE subdomain = 'lars-fitness'
→ $GLOBALS['webapp_id'] = 2
→ SPA + API im Kontext von FitLife Community
```

## Aktive WebApp-Subdomains
| Subdomain | WebApp | Status |
|-----------|--------|--------|
| app.glulando.de | Glulando KI Community | active |
| lars-fitness.glulando.de | FitLife Community | active |
| sabine-kurse.glulando.de | Sabines Kurs-Welt | active |
| marco-coaching.glulando.de | Marco Coaching Hub | active |
| julia-academy.glulando.de | Julia Digital Academy | active |
| tom-mastermind.glulando.de | Tom Business Mastermind | active |
| nina-mindset.glulando.de | Nina Mindset | suspended |
| patrick-ecom.glulando.de | Patrick E-Com Schule | active |
| lena-social.glulando.de | Lena Social Media Pro | active |

## Wichtige Hinweise
- CloudPanel verwaltet NUR glulando.de (Hauptdomain)
- Wildcard-Config ist NICHT von CloudPanel verwaltet
- Bei CloudPanel SSL-Änderungen: Wildcard-Config nicht anfassen
- Varnish Cache wird nur für Hauptdomain genutzt, nicht für Subdomains
- Spezial-Subdomains (bridge, api, www, mail, admin) werden in TenantMiddleware übersprungen

## Bugfix während Setup
- api.php wurde durch Commit 57ccc92 auf 5 Zeilen zerstört → wiederhergestellt aus 7566493 (484 Zeilen)
- app.php wurde durch Commit 88949fd auf 4 Zeilen zerstört → wiederhergestellt aus 5a35842 (144 Zeilen)
- Ursache: MCP github_update_file hat nur das Diff geschrieben statt die vollständige Datei
