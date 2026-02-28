#!/bin/bash
# ─────────────────────────────────────────────────────
# glulando.de — Cronjob Runner
# Ruft alle täglichen/stündlichen Trigger-Endpunkte auf.
#
# Crontab-Einträge (auf Server einrichten):
#   # Täglich 08:00 — Nurture-Mails + Re-Engage + Credit-Warnings
#   0 8 * * * /var/www/glulando/scripts/cron.sh daily >> /var/log/glulando/cron.log 2>&1
#
#   # Stündlich — Booking-Reminder
#   0 * * * * /var/www/glulando/scripts/cron.sh hourly >> /var/log/glulando/cron.log 2>&1
#
#   # Wöchentlich Sonntag 03:00 — Subscription-Check
#   0 3 * * 0 /var/www/glulando/scripts/cron.sh weekly >> /var/log/glulando/cron.log 2>&1
# ─────────────────────────────────────────────────────

set -euo pipefail

# ─── Konfiguration ───────────────────────────────────
BASE_URL="${GLULANDO_URL:-https://glulando.de}"
API_BASE="${BASE_URL}/api/v1"

# Admin-Auth: JWT-Token für Cronjob-User
# Generiert beim Setup und in /etc/glulando/cron.env gespeichert
CRON_ENV="/etc/glulando/cron.env"
if [ -f "$CRON_ENV" ]; then
    source "$CRON_ENV"
fi

# Fallback: Token aus Umgebungsvariable
AUTH_TOKEN="${CRON_JWT_TOKEN:-}"

LOG_PREFIX="[$(date '+%Y-%m-%d %H:%M:%S')] CRON"

# ─── Logging Helper ─────────────────────────────────
log() {
    echo "${LOG_PREFIX} [$1] $2"
}

# ─── API Call Helper ─────────────────────────────────
api_call() {
    local method="$1"
    local endpoint="$2"
    local description="$3"

    log "INFO" "→ ${description} (${method} ${endpoint})"

    local response
    local http_code

    http_code=$(curl -s -o /tmp/glulando_cron_response.json -w "%{http_code}" \
        -X "${method}" \
        "${API_BASE}${endpoint}" \
        -H "Content-Type: application/json" \
        -H "Authorization: Bearer ${AUTH_TOKEN}" \
        --max-time 60 \
        --connect-timeout 10 \
    ) || true

    response=$(cat /tmp/glulando_cron_response.json 2>/dev/null || echo '{}')

    if [ "$http_code" -ge 200 ] && [ "$http_code" -lt 300 ]; then
        log "OK" "✅ ${description} — HTTP ${http_code}"
        # Extrahiere sent-Count wenn vorhanden
        local sent=$(echo "$response" | grep -o '"sent":[0-9]*' | head -1 | cut -d: -f2)
        if [ -n "$sent" ]; then
            log "INFO" "   Gesendet: ${sent}"
        fi
    else
        log "ERROR" "❌ ${description} — HTTP ${http_code}"
        log "ERROR" "   Response: $(echo "$response" | head -c 200)"
    fi
}

# ─── Health Check ────────────────────────────────────
health_check() {
    log "INFO" "Health Check..."
    local http_code
    http_code=$(curl -s -o /dev/null -w "%{http_code}" \
        "${BASE_URL}/api/health" \
        --max-time 10 \
        --connect-timeout 5 \
    ) || true

    if [ "$http_code" == "200" ]; then
        log "OK" "✅ Platform erreichbar"
        return 0
    else
        log "ERROR" "❌ Platform nicht erreichbar (HTTP ${http_code})"
        return 1
    fi
}

# ─── Task: Daily (08:00) ────────────────────────────
run_daily() {
    log "INFO" "═══ DAILY JOBS START ═══"

    # 1. Nurture-Sequenz (Tag 1, 2, 3, 5, 7 nach Registrierung)
    api_call "POST" "/admin/mail/nurture" "Nurture-Mails (7-Tage-Sequenz)"

    # 2. Credit-Warnungen (Balance < 10)
    api_call "POST" "/admin/mail/credit-warning" "Credit-Warnungen"

    # 3. Re-Engagement (7+ Tage inaktiv)
    api_call "POST" "/admin/mail/re-engage" "Re-Engagement-Mails"

    log "INFO" "═══ DAILY JOBS DONE ═══"
}

# ─── Task: Hourly ────────────────────────────────────
run_hourly() {
    log "INFO" "═══ HOURLY JOBS START ═══"

    # Booking-Reminder (Termine in den nächsten 24h)
    # Wird über eigenen PHP-Script ausgeführt da kein REST-Endpunkt
    local PHP_SCRIPT="/var/www/glulando/scripts/booking-reminder.php"
    if [ -f "$PHP_SCRIPT" ]; then
        log "INFO" "→ Booking-Reminder..."
        php "$PHP_SCRIPT" 2>&1 && \
            log "OK" "✅ Booking-Reminder ausgeführt" || \
            log "ERROR" "❌ Booking-Reminder fehlgeschlagen"
    fi

    log "INFO" "═══ HOURLY JOBS DONE ═══"
}

# ─── Task: Weekly (Sonntag 03:00) ───────────────────
run_weekly() {
    log "INFO" "═══ WEEKLY JOBS START ═══"

    # Subscription-Prüfung: Abgelaufene Monatskunden deaktivieren
    local PHP_SCRIPT="/var/www/glulando/scripts/subscription-check.php"
    if [ -f "$PHP_SCRIPT" ]; then
        log "INFO" "→ Subscription-Check..."
        php "$PHP_SCRIPT" 2>&1 && \
            log "OK" "✅ Subscription-Check ausgeführt" || \
            log "ERROR" "❌ Subscription-Check fehlgeschlagen"
    fi

    log "INFO" "═══ WEEKLY JOBS DONE ═══"
}

# ─── Main ────────────────────────────────────────────
main() {
    local mode="${1:-daily}"

    log "INFO" "Starte Cronjob-Runner (Modus: ${mode})"

    # Health Check
    if ! health_check; then
        log "ERROR" "Abbruch — Platform nicht erreichbar."
        exit 1
    fi

    # Auth Token Check
    if [ -z "$AUTH_TOKEN" ]; then
        log "WARN" "Kein CRON_JWT_TOKEN gesetzt — API-Calls werden 401 zurückgeben."
        log "WARN" "Token generieren: php /var/www/glulando/scripts/generate-cron-token.php"
    fi

    case "$mode" in
        daily)   run_daily   ;;
        hourly)  run_hourly  ;;
        weekly)  run_weekly  ;;
        all)     run_daily; run_hourly; run_weekly ;;
        *)
            log "ERROR" "Unbekannter Modus: ${mode}"
            echo "Usage: $0 {daily|hourly|weekly|all}"
            exit 1
            ;;
    esac

    log "INFO" "Cronjob-Runner beendet."
}

main "$@"
