#!/bin/bash
# ─────────────────────────────────────────────────────
# glulando.de — Täglicher Backup (mysqldump + Rotation)
#
# Crontab wird automatisch via setup-crons.sh eingerichtet.
# Speichert: /var/backups/glulando/
# Rotation:  Behält die letzten 14 Tage, löscht ältere.
# ─────────────────────────────────────────────────────

set -euo pipefail

# ─── Dynamischer Base-Path ───────────────────────────
BASE_DIR="$(cd "$(dirname "$0")/.." && pwd)"

# ─── Konfiguration ───────────────────────────────────
BACKUP_DIR="/var/backups/glulando"
RETENTION_DAYS=14
DATE=$(date '+%Y-%m-%d_%H%M')
LOG_PREFIX="[$(date '+%Y-%m-%d %H:%M:%S')] BACKUP"

# DB-Credentials aus .env laden
ENV_FILE="${BASE_DIR}/.env"
if [ -f "$ENV_FILE" ]; then
    DB_HOST=$(grep -E '^DB_HOST=' "$ENV_FILE" | cut -d= -f2 | tr -d '[:space:]"' || echo "localhost")
    DB_PORT=$(grep -E '^DB_PORT=' "$ENV_FILE" | cut -d= -f2 | tr -d '[:space:]"' || echo "3306")
    DB_NAME=$(grep -E '^DB_NAME=' "$ENV_FILE" | cut -d= -f2 | tr -d '[:space:]"' || echo "glulando")
    DB_USER=$(grep -E '^DB_USER=' "$ENV_FILE" | cut -d= -f2 | tr -d '[:space:]"' || echo "root")
    DB_PASS=$(grep -E '^DB_PASS=' "$ENV_FILE" | cut -d= -f2 | tr -d '"' || echo "")
else
    echo "${LOG_PREFIX} [ERROR] .env nicht gefunden: ${ENV_FILE}"
    exit 1
fi

# ─── Logging ─────────────────────────────────────────
log() {
    echo "${LOG_PREFIX} [$1] $2"
}

# ─── Backup-Verzeichnis erstellen ────────────────────
mkdir -p "${BACKUP_DIR}"

# ─── Dateinamen ──────────────────────────────────────
DUMP_FILE="${BACKUP_DIR}/glulando_${DATE}.sql.gz"
STRUCTURE_FILE="${BACKUP_DIR}/glulando_structure_${DATE}.sql.gz"

log "INFO" "═══ BACKUP START ═══"
log "INFO" "Datenbank: ${DB_NAME}@${DB_HOST}:${DB_PORT}"
log "INFO" "Ziel: ${DUMP_FILE}"

# ─── Voll-Dump (Daten + Struktur) ───────────────────
log "INFO" "→ mysqldump (komplett)..."

START_TIME=$(date +%s)

mysqldump \
    --host="${DB_HOST}" \
    --port="${DB_PORT}" \
    --user="${DB_USER}" \
    --password="${DB_PASS}" \
    --single-transaction \
    --routines \
    --triggers \
    --events \
    --quick \
    --lock-tables=false \
    --set-gtid-purged=OFF \
    "${DB_NAME}" 2>/dev/null | gzip > "${DUMP_FILE}"

END_TIME=$(date +%s)
DURATION=$((END_TIME - START_TIME))

if [ -f "${DUMP_FILE}" ] && [ -s "${DUMP_FILE}" ]; then
    SIZE=$(du -h "${DUMP_FILE}" | cut -f1)
    log "OK" "✅ Voll-Dump erstellt: ${SIZE} (${DURATION}s)"
else
    log "ERROR" "❌ Voll-Dump fehlgeschlagen oder leer!"
    exit 1
fi

# ─── Struktur-Only Dump (für schnelle Schema-Recovery) ──
log "INFO" "→ mysqldump (nur Struktur)..."

mysqldump \
    --host="${DB_HOST}" \
    --port="${DB_PORT}" \
    --user="${DB_USER}" \
    --password="${DB_PASS}" \
    --no-data \
    --routines \
    --triggers \
    "${DB_NAME}" 2>/dev/null | gzip > "${STRUCTURE_FILE}"

if [ -f "${STRUCTURE_FILE}" ] && [ -s "${STRUCTURE_FILE}" ]; then
    SIZE=$(du -h "${STRUCTURE_FILE}" | cut -f1)
    log "OK" "✅ Struktur-Dump erstellt: ${SIZE}"
else
    log "WARN" "⚠️  Struktur-Dump möglicherweise leer"
fi

# ─── Rotation: Alte Backups löschen ──────────────────
log "INFO" "→ Rotation (${RETENTION_DAYS} Tage behalten)..."

DELETED=0
while IFS= read -r -d '' file; do
    rm -f "$file"
    DELETED=$((DELETED + 1))
done < <(find "${BACKUP_DIR}" -name "glulando_*.sql.gz" -type f -mtime +${RETENTION_DAYS} -print0 2>/dev/null)

if [ "$DELETED" -gt 0 ]; then
    log "OK" "🗑️  ${DELETED} alte Backups gelöscht"
else
    log "INFO" "Keine alten Backups zu löschen"
fi

# ─── Übersicht ───────────────────────────────────────
TOTAL_BACKUPS=$(find "${BACKUP_DIR}" -name "glulando_*.sql.gz" -type f | wc -l)
TOTAL_SIZE=$(du -sh "${BACKUP_DIR}" | cut -f1)

log "INFO" "Backup-Verzeichnis: ${TOTAL_BACKUPS} Dateien, ${TOTAL_SIZE} gesamt"
log "INFO" "═══ BACKUP DONE ═══"
