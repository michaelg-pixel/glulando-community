#!/bin/bash
# ─────────────────────────────────────────────────────
# glulando.de — Crontab + Backup Setup v2.0
# v2.0: + minutely Cron für Community Auto-Reply
#
# Aufruf: sudo bash scripts/setup-crons.sh
# (aus dem Repo-Root /home/glulando/htdocs/glulando.de/)
# ─────────────────────────────────────────────────────

set -euo pipefail

BASE_DIR="$(cd "$(dirname "$0")/.." && pwd)"
SCRIPT_DIR="${BASE_DIR}/scripts"
CRON_PHP="${BASE_DIR}/src/cron/run.php"
LOG_DIR="/var/log/glulando"

echo "═══ glulando Cronjob-Setup v2.0 ═══"
echo "Base: ${BASE_DIR}"
echo ""

# 1. Log-Verzeichnis
echo "→ Log-Verzeichnis..."
mkdir -p "${LOG_DIR}"
chmod 755 "${LOG_DIR}"
echo "  ✅ ${LOG_DIR}"

# 2. Scripts ausführbar machen
echo "→ Scripts ausführbar machen..."
chmod +x "${SCRIPT_DIR}/cron.sh"
chmod +x "${SCRIPT_DIR}/backup.sh"
echo "  ✅ cron.sh + backup.sh"

# 3. Cron-Token generieren
echo "→ Cron-JWT-Token generieren..."
php "${SCRIPT_DIR}/generate-cron-token.php"

# 4. Backup-Verzeichnis
echo "→ Backup-Verzeichnis..."
mkdir -p /var/backups/glulando
chmod 700 /var/backups/glulando
echo "  ✅ /var/backups/glulando"

# 5. Crontab einrichten
echo "→ Crontab konfigurieren..."

CRON_MARKER="# === glulando cronjobs ==="
EXISTING=$(crontab -l 2>/dev/null || echo "")

if echo "$EXISTING" | grep -q "$CRON_MARKER"; then
    echo "  ⚠️  glulando-Cronjobs bereits vorhanden."
    echo ""
    echo "  Zum Aktualisieren erst entfernen:"
    echo "    crontab -e → Alles zwischen den Markern löschen"
    echo "  Dann erneut ausführen: sudo bash scripts/setup-crons.sh"
    echo ""
    echo "  Oder manuell hinzufügen:"
    echo "    * * * * * php ${CRON_PHP} minutely >> ${LOG_DIR}/cron-minutely.log 2>&1"
else
    (echo "$EXISTING"; cat <<EOF

${CRON_MARKER}
# ── Minütlich — Community Auto-Reply Queue ──
* * * * * php ${CRON_PHP} minutely >> ${LOG_DIR}/cron-minutely.log 2>&1

# ── Stündlich — Sessions, Reminders, Scheduled Posts, Calls ──
0 * * * * php ${CRON_PHP} hourly >> ${LOG_DIR}/cron-hourly.log 2>&1

# ── Täglich 08:00 — Nurture, Credits, Re-Engage ──
0 8 * * * ${SCRIPT_DIR}/cron.sh daily >> ${LOG_DIR}/cron.log 2>&1

# ── Täglich 04:00 — Sessions, Bookings, DSGVO, fal.ai ──
0 4 * * * php ${CRON_PHP} daily >> ${LOG_DIR}/cron-daily.log 2>&1

# ── Wöchentlich So 03:00 — Stripe Fees ──
0 3 * * 0 php ${CRON_PHP} weekly >> ${LOG_DIR}/cron-weekly.log 2>&1

# ── Täglich 03:30 — MySQL Backup ──
30 3 * * * ${SCRIPT_DIR}/backup.sh >> ${LOG_DIR}/backup.log 2>&1

# ── Log-Rotation: Monatlich >50MB truncaten ──
0 0 1 * * find ${LOG_DIR} -name "*.log" -size +50M -exec truncate -s 0 {} \;
${CRON_MARKER}
EOF
) | crontab -

    echo "  ✅ Crontab eingerichtet (inkl. minutely)"
fi

# 6. Verifizieren
echo ""
echo "═══ Aktive Cronjobs ═══"
crontab -l 2>/dev/null | grep -v "^$" || echo "(keine)"

echo ""
echo "═══ SETUP DONE ═══"
echo ""
echo "Cron-Modi:"
echo "  minutely → Community Auto-Reply (alle 60 Sek)"
echo "  hourly   → Sessions, Reminders, Scheduled Posts"
echo "  daily    → DSGVO, fal.ai, Queue-Cleanup"
echo "  weekly   → Stripe Payout Fees"
echo ""
echo "Logs prüfen:"
echo "  tail -f ${LOG_DIR}/cron-minutely.log"
echo "  tail -f ${LOG_DIR}/cron-hourly.log"
echo ""
echo "Manuell testen:"
echo "  php ${CRON_PHP} minutely"
echo "  php ${CRON_PHP} hourly"
