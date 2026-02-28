#!/bin/bash
# ─────────────────────────────────────────────────────
# glulando.de — Crontab + Backup Setup
# Einmalig auf dem Server ausführen.
#
# Aufruf: sudo bash scripts/setup-crons.sh
# (aus dem Repo-Root /home/glulando/htdocs/glulando.de/)
# ─────────────────────────────────────────────────────

set -euo pipefail

# Dynamischer Base-Path: Eltern-Verzeichnis dieses Scripts
BASE_DIR="$(cd "$(dirname "$0")/.." && pwd)"
SCRIPT_DIR="${BASE_DIR}/scripts"
LOG_DIR="/var/log/glulando"

echo "═══ glulando Cronjob-Setup ═══"
echo "Base: ${BASE_DIR}"
echo ""

# 1. Log-Verzeichnis erstellen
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

# 5. Crontab einrichten (für root, da Hostinger-Setup)
echo "→ Crontab konfigurieren..."

CRON_MARKER="# === glulando cronjobs ==="
EXISTING=$(crontab -l 2>/dev/null || echo "")

if echo "$EXISTING" | grep -q "$CRON_MARKER"; then
    echo "  ⚠️  glulando-Cronjobs bereits vorhanden — überspringe."
    echo "  Manuell bearbeiten: crontab -e"
else
    (echo "$EXISTING"; cat <<EOF

${CRON_MARKER}
# Täglich 08:00 — Nurture + Credit-Warnungen + Re-Engage
0 8 * * * ${SCRIPT_DIR}/cron.sh daily >> ${LOG_DIR}/cron.log 2>&1

# Stündlich — Booking-Reminder
0 * * * * ${SCRIPT_DIR}/cron.sh hourly >> ${LOG_DIR}/cron.log 2>&1

# Wöchentlich Sonntag 03:00 — Subscription-Check
0 3 * * 0 ${SCRIPT_DIR}/cron.sh weekly >> ${LOG_DIR}/cron.log 2>&1

# Täglich 03:30 — MySQL Backup + Rotation (14 Tage)
30 3 * * * ${SCRIPT_DIR}/backup.sh >> ${LOG_DIR}/backup.log 2>&1

# Log-Rotation: Monatlich Cron-Log truncaten (max 50MB)
0 0 1 * * find ${LOG_DIR} -name "*.log" -size +50M -exec truncate -s 0 {} \;
${CRON_MARKER}
EOF
) | crontab -

    echo "  ✅ Crontab eingerichtet"
fi

# 6. Verifizieren
echo ""
echo "═══ Aktive Cronjobs ═══"
crontab -l 2>/dev/null | grep -v "^#" | grep -v "^$" || echo "(keine)"

echo ""
echo "═══ SETUP DONE ═══"
echo ""
echo "Nächste Schritte:"
echo "  1. Testen: ${SCRIPT_DIR}/cron.sh daily"
echo "  2. Testen: ${SCRIPT_DIR}/backup.sh"
echo "  3. Logs prüfen: tail -f ${LOG_DIR}/cron.log"
echo "  4. Backup prüfen: ls -la /var/backups/glulando/"
