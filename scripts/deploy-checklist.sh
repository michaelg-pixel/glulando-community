#!/bin/bash
#═══════════════════════════════════════════════════════════════
# glulando — Server Deploy & Launch Checklist v1.5
# Datum: 28.02.2026
#
# Dieses Script prüft und konfiguriert alle Server-Komponenten
# die für den Launch benötigt werden.
#
# Nutzung:
#   chmod +x scripts/deploy-checklist.sh
#   sudo bash scripts/deploy-checklist.sh
#
# Das Script ist interaktiv — es fragt bei jedem Schritt nach.
#═══════════════════════════════════════════════════════════════

set -e

# Farben
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
CYAN='\033[0;36m'
NC='\033[0m'
BOLD='\033[1m'

# Pfade — anpassen falls nötig
APP_DIR="/var/www/glulando"
ENV_FILE="$APP_DIR/.env"
NGINX_CONF="/etc/nginx/sites-available/glulando.conf"
BRIDGE_DIR="$APP_DIR/bridge"

PASS=0
FAIL=0
SKIP=0
WARNINGS=""

#───────────────────────────────────────────────────
# Hilfsfunktionen
#───────────────────────────────────────────────────
ok()   { echo -e "  ${GREEN}✅ $1${NC}"; PASS=$((PASS+1)); }
fail() { echo -e "  ${RED}❌ $1${NC}"; FAIL=$((FAIL+1)); WARNINGS="$WARNINGS\n  ❌ $1"; }
warn() { echo -e "  ${YELLOW}⚠️  $1${NC}"; WARNINGS="$WARNINGS\n  ⚠️  $1"; }
info() { echo -e "  ${CYAN}ℹ️  $1${NC}"; }
skip() { echo -e "  ${BLUE}⏭️  $1${NC}"; SKIP=$((SKIP+1)); }
header() { echo -e "\n${BOLD}${BLUE}═══════════════════════════════════════════════════${NC}"; echo -e "${BOLD} $1${NC}"; echo -e "${BOLD}${BLUE}═══════════════════════════════════════════════════${NC}"; }
ask() { read -p "  → $1 (j/n): " choice; [[ "$choice" =~ ^[jJyY] ]]; }

check_env() {
    if [ -f "$ENV_FILE" ]; then
        grep -q "^$1=" "$ENV_FILE" && grep -q "^$1=.\+" "$ENV_FILE" && return 0
    fi
    return 1
}

get_env() {
    if [ -f "$ENV_FILE" ]; then
        grep "^$1=" "$ENV_FILE" 2>/dev/null | cut -d'=' -f2- | tr -d '"' | tr -d "'"
    fi
}

set_env() {
    local key="$1"
    local value="$2"
    if grep -q "^$key=" "$ENV_FILE" 2>/dev/null; then
        sed -i "s|^$key=.*|$key=$value|" "$ENV_FILE"
    else
        echo "$key=$value" >> "$ENV_FILE"
    fi
    ok "$key in .env gesetzt"
}

#═══════════════════════════════════════════════════
echo -e "${BOLD}${CYAN}"
echo "   ╔═══════════════════════════════════════════╗"
echo "   ║   glulando — Deploy & Launch Checklist    ║"
echo "   ║   Version 1.5 — 28.02.2026               ║"
echo "   ╚═══════════════════════════════════════════╝"
echo -e "${NC}"

if [ ! -d "$APP_DIR" ]; then
    echo -e "${RED}FEHLER: App-Verzeichnis $APP_DIR nicht gefunden!${NC}"
    echo "Bitte APP_DIR Variable oben im Script anpassen."
    exit 1
fi

cd "$APP_DIR"

#═══════════════════════════════════════════════════
header "0. VORAUSSETZUNGEN"
#═══════════════════════════════════════════════════

# PHP
if command -v php &>/dev/null; then
    PHP_VER=$(php -v | head -1 | awk '{print $2}')
    ok "PHP $PHP_VER installiert"
else
    fail "PHP nicht gefunden"
fi

# Node.js
if command -v node &>/dev/null; then
    NODE_VER=$(node -v)
    ok "Node.js $NODE_VER installiert"
else
    fail "Node.js nicht gefunden (benötigt für MCP Bridge)"
fi

# PM2
if command -v pm2 &>/dev/null; then
    ok "PM2 installiert"
else
    warn "PM2 nicht installiert — wird für MCP Bridge benötigt"
    if ask "PM2 jetzt global installieren?"; then
        npm install -g pm2
        ok "PM2 installiert"
    fi
fi

# Nginx
if command -v nginx &>/dev/null; then
    ok "Nginx installiert"
else
    fail "Nginx nicht gefunden"
fi

# .env Datei
if [ -f "$ENV_FILE" ]; then
    ok ".env Datei existiert"
else
    fail ".env Datei fehlt — kopiere .env.example"
    if [ -f "$APP_DIR/.env.example" ]; then
        if ask ".env.example nach .env kopieren?"; then
            cp "$APP_DIR/.env.example" "$ENV_FILE"
            ok ".env erstellt aus .env.example"
        fi
    fi
fi

# Composer Dependencies
if [ -f "$APP_DIR/vendor/autoload.php" ]; then
    ok "Composer Dependencies installiert"
else
    warn "vendor/ fehlt"
    if ask "composer install ausführen?"; then
        cd "$APP_DIR" && composer install --no-dev --optimize-autoloader
        ok "Dependencies installiert"
    fi
fi

#═══════════════════════════════════════════════════
header "1. DATENBANK"
#═══════════════════════════════════════════════════

if check_env "DB_HOST"; then
    ok "DB_HOST konfiguriert: $(get_env DB_HOST)"
else
    fail "DB_HOST nicht in .env"
fi

if check_env "DB_NAME"; then
    ok "DB_NAME konfiguriert: $(get_env DB_NAME)"
else
    fail "DB_NAME nicht in .env"
fi

# DB-Verbindung testen
if check_env "DB_HOST"; then
    DB_HOST=$(get_env DB_HOST)
    DB_NAME=$(get_env DB_NAME)
    DB_USER=$(get_env DB_USER)
    DB_PASS=$(get_env DB_PASS)
    
    if mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" -e "USE $DB_NAME; SELECT COUNT(*) FROM users;" &>/dev/null; then
        USER_COUNT=$(mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" -sN -e "USE $DB_NAME; SELECT COUNT(*) FROM users;")
        ok "DB-Verbindung OK — $USER_COUNT User in Datenbank"
    else
        fail "DB-Verbindung fehlgeschlagen"
    fi
fi

# Wichtige Tabellen prüfen
REQUIRED_TABLES="users tenants webapps contracts credit_packages credit_transactions chat_messages support_tickets booking_slots custom_domains affiliates digistore_product_mappings"
if check_env "DB_HOST"; then
    for TBL in $REQUIRED_TABLES; do
        if mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" -sN -e "USE $DB_NAME; SELECT 1 FROM $TBL LIMIT 1;" &>/dev/null; then
            true  # Tabelle existiert
        else
            fail "Tabelle '$TBL' fehlt oder ist leer"
        fi
    done
    ok "Alle $( echo $REQUIRED_TABLES | wc -w) kritischen Tabellen vorhanden"
fi

#═══════════════════════════════════════════════════
header "2. APP-KONFIGURATION (.env)"
#═══════════════════════════════════════════════════

# APP_DEBUG
APP_DEBUG=$(get_env APP_DEBUG)
if [ "$APP_DEBUG" = "false" ] || [ "$APP_DEBUG" = "0" ]; then
    ok "APP_DEBUG=false (Produktion)"
else
    warn "APP_DEBUG=$APP_DEBUG — Sollte 'false' sein in Produktion!"
    if ask "APP_DEBUG auf false setzen?"; then
        set_env "APP_DEBUG" "false"
    fi
fi

# APP_ENV
APP_ENV=$(get_env APP_ENV)
if [ "$APP_ENV" = "production" ]; then
    ok "APP_ENV=production"
else
    warn "APP_ENV=$APP_ENV — Sollte 'production' sein!"
    if ask "APP_ENV auf production setzen?"; then
        set_env "APP_ENV" "production"
    fi
fi

# JWT_SECRET
if check_env "JWT_SECRET"; then
    JWT_LEN=$(get_env JWT_SECRET | wc -c)
    if [ "$JWT_LEN" -ge 32 ]; then
        ok "JWT_SECRET konfiguriert ($JWT_LEN Zeichen)"
    else
        warn "JWT_SECRET zu kurz ($JWT_LEN Zeichen, mindestens 32 empfohlen)"
    fi
else
    fail "JWT_SECRET fehlt!"
    if ask "Zufälligen JWT_SECRET generieren?"; then
        SECRET=$(openssl rand -hex 32)
        set_env "JWT_SECRET" "$SECRET"
    fi
fi

# ENCRYPTION_KEY
if check_env "ENCRYPTION_KEY"; then
    ok "ENCRYPTION_KEY konfiguriert"
else
    fail "ENCRYPTION_KEY fehlt (benötigt für API-Key-Verschlüsselung)"
    if ask "Zufälligen ENCRYPTION_KEY generieren?"; then
        KEY=$(openssl rand -hex 16)
        set_env "ENCRYPTION_KEY" "$KEY"
    fi
fi

#═══════════════════════════════════════════════════
header "3. STRIPE SETUP (#33)"
#═══════════════════════════════════════════════════

if check_env "STRIPE_SECRET_KEY"; then
    STRIPE_KEY=$(get_env STRIPE_SECRET_KEY)
    if [[ "$STRIPE_KEY" == sk_live_* ]]; then
        ok "STRIPE_SECRET_KEY konfiguriert (LIVE)"
    elif [[ "$STRIPE_KEY" == sk_test_* ]]; then
        warn "STRIPE_SECRET_KEY konfiguriert (TEST-Modus)"
    else
        fail "STRIPE_SECRET_KEY hat unbekanntes Format"
    fi
else
    fail "STRIPE_SECRET_KEY fehlt"
    echo ""
    info "So gehst du vor:"
    info "1. Gehe zu https://dashboard.stripe.com/apikeys"
    info "2. Kopiere den Secret Key (sk_live_... oder sk_test_...)"
    info "3. Trage ihn hier ein:"
    if ask "STRIPE_SECRET_KEY jetzt eingeben?"; then
        read -sp "  Stripe Secret Key: " STRIPE_KEY
        echo ""
        set_env "STRIPE_SECRET_KEY" "$STRIPE_KEY"
    fi
fi

if check_env "STRIPE_WEBHOOK_SECRET"; then
    ok "STRIPE_WEBHOOK_SECRET konfiguriert"
else
    fail "STRIPE_WEBHOOK_SECRET fehlt"
    echo ""
    info "So richtest du den Webhook ein:"
    info "1. Gehe zu https://dashboard.stripe.com/webhooks"
    info "2. Klicke 'Add endpoint'"
    info "3. URL: https://glulando.de/api/v1/webhooks/stripe"
    info "4. Events: checkout.session.completed, customer.subscription.updated,"
    info "           customer.subscription.deleted, invoice.payment_succeeded"
    info "5. Kopiere den Signing Secret (whsec_...)"
    if ask "STRIPE_WEBHOOK_SECRET jetzt eingeben?"; then
        read -sp "  Stripe Webhook Secret: " STRIPE_WH
        echo ""
        set_env "STRIPE_WEBHOOK_SECRET" "$STRIPE_WH"
    fi
fi

# Stripe Produkte anlegen
if check_env "STRIPE_SECRET_KEY"; then
    if [ -f "$APP_DIR/scripts/stripe-setup.php" ]; then
        info "Stripe-Setup-Script gefunden"
        if ask "Stripe Produkte & Preise jetzt anlegen? (stripe-setup.php)"; then
            php "$APP_DIR/scripts/stripe-setup.php"
            ok "Stripe Setup ausgeführt"
        fi
    else
        info "scripts/stripe-setup.php nicht gefunden — überspringe"
    fi
fi

#═══════════════════════════════════════════════════
header "4. DIGISTORE24 SETUP (#34)"
#═══════════════════════════════════════════════════

if check_env "DIGISTORE_IPN_PASSWORD"; then
    ok "DIGISTORE_IPN_PASSWORD konfiguriert"
else
    warn "DIGISTORE_IPN_PASSWORD fehlt (optional, für Digistore24 IPN)"
    info "IPN-URL für Digistore24: https://glulando.de/api/v1/webhooks/digistore24"
    info ""
    info "Digistore24 Setup:"
    info "1. Produkte anlegen:"
    info "   • Starter Lifetime — €499"
    info "   • Pro Lifetime     — €999"
    info "   • Enterprise Lifetime — €1.999"
    info "2. IPN-URL eintragen: https://glulando.de/api/v1/webhooks/digistore24"
    info "3. IPN-Passwort festlegen"
    if ask "DIGISTORE_IPN_PASSWORD jetzt eingeben?"; then
        read -sp "  Digistore24 IPN Passwort: " DIGI_PW
        echo ""
        set_env "DIGISTORE_IPN_PASSWORD" "$DIGI_PW"
    fi
fi

echo ""
info "📝 Digistore24 Produkt-Mapping (manuell in Admin-Panel unter Einstellungen → Digistore24)"

#═══════════════════════════════════════════════════
header "5. CRONJOBS (#35)"
#═══════════════════════════════════════════════════

CRON_EXISTS=$(crontab -l 2>/dev/null | grep -c "glulando" || true)
if [ "$CRON_EXISTS" -gt 0 ]; then
    ok "$CRON_EXISTS glulando Cronjob(s) aktiv"
    crontab -l 2>/dev/null | grep "glulando" | while read -r line; do
        info "  $line"
    done
else
    warn "Keine glulando Cronjobs gefunden"
    
    if [ -f "$APP_DIR/scripts/setup-crons.sh" ]; then
        if ask "Cronjobs jetzt einrichten (setup-crons.sh)?"; then
            bash "$APP_DIR/scripts/setup-crons.sh"
            ok "Cronjobs eingerichtet"
        fi
    else
        info "Cronjobs manuell einrichten:"
        echo ""
        echo '  # Cronjobs für glulando:'
        echo '  # Stündlich: Credit-Abgleich, Session-Cleanup'
        echo "  0 * * * * cd $APP_DIR && php scripts/cron-hourly.php >> storage/logs/cron.log 2>&1"
        echo '  # Täglich 03:00: Backups, Stats-Aggregation, Notifications'
        echo "  0 3 * * * cd $APP_DIR && php scripts/cron-daily.php >> storage/logs/cron.log 2>&1"
        echo '  # Wöchentlich So 04:00: Reports, Cleanup'
        echo "  0 4 * * 0 cd $APP_DIR && php scripts/cron-weekly.php >> storage/logs/cron.log 2>&1"
        echo ""
        
        if ask "Diese Cronjobs jetzt automatisch eintragen?"; then
            (crontab -l 2>/dev/null || true; echo "") | cat - <(cat <<EOF
# ─── glulando Cronjobs ───
0 * * * * cd $APP_DIR && php scripts/cron-hourly.php >> storage/logs/cron.log 2>&1
0 3 * * * cd $APP_DIR && php scripts/cron-daily.php >> storage/logs/cron.log 2>&1
0 4 * * 0 cd $APP_DIR && php scripts/cron-weekly.php >> storage/logs/cron.log 2>&1
EOF
) | crontab -
            ok "3 Cronjobs eingetragen"
        fi
    fi
fi

# Backup-Verzeichnis
if [ -d "$APP_DIR/storage/backups" ]; then
    ok "Backup-Verzeichnis existiert"
else
    mkdir -p "$APP_DIR/storage/backups"
    ok "Backup-Verzeichnis erstellt"
fi

# Log-Verzeichnis
if [ -d "$APP_DIR/storage/logs" ]; then
    ok "Log-Verzeichnis existiert"
else
    mkdir -p "$APP_DIR/storage/logs"
    ok "Log-Verzeichnis erstellt"
fi

#═══════════════════════════════════════════════════
header "6. SSL & CUSTOM DOMAINS (#36)"
#═══════════════════════════════════════════════════

# Haupt-SSL
if [ -f "/etc/letsencrypt/live/glulando.de/fullchain.pem" ] || [ -f "/root/.acme.sh/glulando.de/fullchain.cer" ]; then
    ok "SSL-Zertifikat für glulando.de gefunden"
else
    # CloudPanel SSL Check
    if [ -f "/etc/nginx/ssl-certificates/glulando.de.crt" ]; then
        ok "CloudPanel SSL-Zertifikat gefunden"
    else
        warn "Kein SSL-Zertifikat für glulando.de gefunden"
        info "Falls CloudPanel: SSL wird automatisch verwaltet"
        info "Falls manuell: certbot certonly --nginx -d glulando.de -d *.glulando.de"
    fi
fi

# acme.sh für Custom Domains
if command -v acme.sh &>/dev/null || [ -f "/root/.acme.sh/acme.sh" ]; then
    ok "acme.sh installiert (für Custom Domain SSL)"
else
    warn "acme.sh nicht installiert"
    info "Für automatisches SSL bei Custom Domains:"
    info "  curl https://get.acme.sh | sh"
    if ask "acme.sh jetzt installieren?"; then
        curl https://get.acme.sh | sh -s email=admin@glulando.de
        ok "acme.sh installiert"
    fi
fi

# SSL Auto-Renewal Script
if [ -f "$APP_DIR/scripts/ssl-custom-domain.sh" ]; then
    ok "Custom-Domain SSL-Script vorhanden"
else
    info "SSL-Script für Custom Domains erstellen..."
    cat > "$APP_DIR/scripts/ssl-custom-domain.sh" << 'SSLEOF'
#!/bin/bash
# SSL-Zertifikat für eine Custom Domain erstellen
# Nutzung: bash scripts/ssl-custom-domain.sh meinedomain.de

DOMAIN=$1
if [ -z "$DOMAIN" ]; then
    echo "Nutzung: $0 <domain>"
    exit 1
fi

echo "Erstelle SSL-Zertifikat für $DOMAIN..."

# Option 1: acme.sh (empfohlen)
if [ -f "/root/.acme.sh/acme.sh" ]; then
    /root/.acme.sh/acme.sh --issue -d "$DOMAIN" --webroot /var/www/glulando/public
    /root/.acme.sh/acme.sh --install-cert -d "$DOMAIN" \
        --cert-file /etc/ssl/certs/${DOMAIN}.crt \
        --key-file /etc/ssl/private/${DOMAIN}.key \
        --reloadcmd "systemctl reload nginx"
    echo "✅ SSL für $DOMAIN erstellt"
# Option 2: certbot
elif command -v certbot &>/dev/null; then
    certbot certonly --nginx -d "$DOMAIN" --non-interactive --agree-tos
    echo "✅ SSL für $DOMAIN erstellt via certbot"
else
    echo "❌ Weder acme.sh noch certbot gefunden"
    exit 1
fi
SSLEOF
    chmod +x "$APP_DIR/scripts/ssl-custom-domain.sh"
    ok "Custom-Domain SSL-Script erstellt"
fi

#═══════════════════════════════════════════════════
header "7. NGINX KONFIGURATION"
#═══════════════════════════════════════════════════

# Nginx Config prüfen
if nginx -t 2>/dev/null; then
    ok "Nginx Konfiguration gültig"
else
    fail "Nginx Konfigurationsfehler!"
    nginx -t 2>&1 | tail -5
fi

# API Health Check
API_STATUS=$(curl -s -o /dev/null -w "%{http_code}" "http://localhost/api/v1/health" 2>/dev/null || echo "000")
if [ "$API_STATUS" = "200" ]; then
    ok "API Health-Check: HTTP 200"
elif [ "$API_STATUS" = "000" ]; then
    warn "API nicht erreichbar (localhost)"
else
    warn "API Health-Check: HTTP $API_STATUS"
fi

#═══════════════════════════════════════════════════
header "8. MCP BRIDGE SERVER"
#═══════════════════════════════════════════════════

if [ -d "$BRIDGE_DIR" ]; then
    ok "Bridge-Verzeichnis existiert: $BRIDGE_DIR"
    
    # Node modules
    if [ -d "$BRIDGE_DIR/node_modules" ]; then
        ok "Bridge Dependencies installiert"
    else
        warn "Bridge node_modules fehlen"
        if ask "npm install im Bridge-Verzeichnis ausführen?"; then
            cd "$BRIDGE_DIR" && npm install --production
            cd "$APP_DIR"
            ok "Bridge Dependencies installiert"
        fi
    fi
    
    # PM2 Status
    if pm2 list 2>/dev/null | grep -q "glulando"; then
        ok "Bridge läuft in PM2"
        pm2 show glulando-bridge 2>/dev/null | grep -E "status|uptime|restarts" | head -3 | while read -r line; do
            info "  $line"
        done
    else
        warn "Bridge nicht in PM2 aktiv"
        if ask "Bridge jetzt mit PM2 starten?"; then
            cd "$BRIDGE_DIR"
            pm2 start index.js --name glulando-bridge --max-memory-restart 256M
            pm2 save
            cd "$APP_DIR"
            ok "Bridge gestartet"
        fi
    fi
else
    warn "Bridge-Verzeichnis nicht gefunden: $BRIDGE_DIR"
fi

# Bridge Health
BRIDGE_STATUS=$(curl -s -o /dev/null -w "%{http_code}" "http://localhost:3099/health" 2>/dev/null || echo "000")
if [ "$BRIDGE_STATUS" = "200" ]; then
    ok "Bridge Health-Check: HTTP 200"
elif [ "$BRIDGE_STATUS" = "000" ]; then
    warn "Bridge nicht erreichbar auf Port 3099"
else
    warn "Bridge Health-Check: HTTP $BRIDGE_STATUS"
fi

#═══════════════════════════════════════════════════
header "9. MONITORING (#37)"
#═══════════════════════════════════════════════════

info "Empfohlenes Monitoring-Setup:"
echo ""
info "UptimeRobot (kostenlos, 5-Minuten-Intervall):"
info "  Monitor 1: https://glulando.de/api/v1/health"
info "  Monitor 2: https://bridge.glulando.de/health"
echo ""

# Error-Logging
PHP_LOG=$(php -i 2>/dev/null | grep "error_log" | head -1 | awk '{print $NF}')
if [ -n "$PHP_LOG" ] && [ "$PHP_LOG" != "no" ]; then
    ok "PHP error_log: $PHP_LOG"
else
    warn "PHP error_log nicht konfiguriert"
fi

# Log-Rotation
if [ -f "/etc/logrotate.d/glulando" ]; then
    ok "Log-Rotation konfiguriert"
else
    info "Log-Rotation einrichten..."
    cat > /etc/logrotate.d/glulando << LOGEOF
$APP_DIR/storage/logs/*.log {
    weekly
    rotate 12
    compress
    missingok
    notifempty
    create 0640 www-data www-data
}
LOGEOF
    ok "Log-Rotation erstellt: /etc/logrotate.d/glulando"
fi

#═══════════════════════════════════════════════════
header "10. DATEIBERECHTIGUNGEN"
#═══════════════════════════════════════════════════

# Storage-Verzeichnisse
for DIR in storage storage/logs storage/backups storage/cache; do
    FULL="$APP_DIR/$DIR"
    if [ -d "$FULL" ]; then
        OWNER=$(stat -c '%U' "$FULL" 2>/dev/null)
        if [ "$OWNER" = "www-data" ] || [ "$OWNER" = "clp" ]; then
            true
        else
            warn "$DIR gehört $OWNER (sollte www-data/clp sein)"
        fi
    else
        mkdir -p "$FULL"
        info "$DIR erstellt"
    fi
done

if ask "Berechtigungen für storage/ und public/ jetzt setzen?"; then
    chown -R www-data:www-data "$APP_DIR/storage" 2>/dev/null || chown -R clp:clp "$APP_DIR/storage" 2>/dev/null
    chmod -R 775 "$APP_DIR/storage"
    chmod -R 755 "$APP_DIR/public"
    ok "Berechtigungen gesetzt"
fi

#═══════════════════════════════════════════════════
header "11. FINALER FUNKTIONSTEST"
#═══════════════════════════════════════════════════

echo ""
info "Teste kritische API-Endpunkte..."

# Health
HEALTH=$(curl -s "http://localhost/api/v1/health" 2>/dev/null)
if echo "$HEALTH" | grep -qi "ok\|healthy\|running"; then
    ok "GET /api/v1/health → OK"
else
    fail "GET /api/v1/health → Fehler"
fi

# Login-Endpunkt erreichbar
LOGIN_STATUS=$(curl -s -o /dev/null -w "%{http_code}" -X POST "http://localhost/api/v1/auth/login" -H "Content-Type: application/json" -d '{"email":"test","password":"test"}' 2>/dev/null)
if [ "$LOGIN_STATUS" = "401" ] || [ "$LOGIN_STATUS" = "422" ] || [ "$LOGIN_STATUS" = "400" ]; then
    ok "POST /api/v1/auth/login → Endpunkt antwortet (HTTP $LOGIN_STATUS)"
elif [ "$LOGIN_STATUS" = "200" ]; then
    ok "POST /api/v1/auth/login → Endpunkt antwortet"
else
    fail "POST /api/v1/auth/login → HTTP $LOGIN_STATUS"
fi

# Frontend
FRONTEND_STATUS=$(curl -s -o /dev/null -w "%{http_code}" "http://localhost/" 2>/dev/null)
if [ "$FRONTEND_STATUS" = "200" ]; then
    ok "GET / → Frontend erreichbar (HTTP 200)"
else
    fail "GET / → HTTP $FRONTEND_STATUS"
fi

# Extern
EXT_STATUS=$(curl -s -o /dev/null -w "%{http_code}" "https://glulando.de/api/v1/health" 2>/dev/null)
if [ "$EXT_STATUS" = "200" ]; then
    ok "EXTERN: https://glulando.de → erreichbar"
elif [ "$EXT_STATUS" = "000" ]; then
    warn "EXTERN: https://glulando.de → DNS/SSL Problem oder nicht erreichbar"
else
    warn "EXTERN: https://glulando.de → HTTP $EXT_STATUS"
fi

#═══════════════════════════════════════════════════
header "📊 ZUSAMMENFASSUNG"
#═══════════════════════════════════════════════════

TOTAL=$((PASS+FAIL+SKIP))
echo ""
echo -e "  ${GREEN}✅ Bestanden:  $PASS${NC}"
echo -e "  ${RED}❌ Fehlgeschlagen: $FAIL${NC}"
echo -e "  ${BLUE}⏭️  Übersprungen: $SKIP${NC}"
echo -e "  ─────────────────────"
echo -e "  ${BOLD}   Gesamt:       $TOTAL${NC}"
echo ""

if [ "$FAIL" -eq 0 ]; then
    echo -e "  ${GREEN}${BOLD}🚀 LAUNCH-READY! Alles konfiguriert.${NC}"
else
    echo -e "  ${YELLOW}${BOLD}⚠️  $FAIL Punkte müssen noch behoben werden:${NC}"
    echo -e "$WARNINGS"
fi

echo ""
echo -e "${CYAN}──────────────────────────────────────────────────${NC}"
echo -e "${BOLD} Nächste manuelle Schritte:${NC}"
echo ""
echo "  1. SuperAdmin-Account erstellen/prüfen:"
echo "     UPDATE users SET role='superadmin' WHERE email='deine@email.de';"
echo ""
echo "  2. Test-Login auf https://glulando.de"
echo ""
echo "  3. Admin-Panel → Einstellungen → API-Keys eintragen"
echo ""
echo "  4. Admin-Panel → Einstellungen → Digistore24 verbinden"
echo ""
echo "  5. UptimeRobot Monitors einrichten:"
echo "     • https://glulando.de/api/v1/health"
echo "     • https://bridge.glulando.de/health"
echo ""
echo "  6. Erster Kunden-Test:"
echo "     • Registrierung → Login → KI-Coach → Credit-Kauf"
echo ""
echo -e "${CYAN}──────────────────────────────────────────────────${NC}"
echo -e "${BOLD} Log: $(date '+%Y-%m-%d %H:%M:%S') — $PASS/$TOTAL checks passed${NC}"
echo ""
