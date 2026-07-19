#!/bin/bash
# glulando.de — Unified Cron Runner
# Usage:
#   cron.sh hourly   — Stündliche Aufgaben
#   cron.sh daily    — Tägliche Aufgaben
#   cron.sh weekly   — Wöchentliche Aufgaben (Stripe Fees → lexoffice)
#
# Crontab-Eintrag:
#   0 * * * * /home/glulando/htdocs/glulando.de/cron.sh hourly >> /var/log/glulando-cron.log 2>&1
#   0 6 * * * /home/glulando/htdocs/glulando.de/cron.sh daily >> /var/log/glulando-cron.log 2>&1
#   0 7 * * 0 /home/glulando/htdocs/glulando.de/cron.sh weekly >> /var/log/glulando-cron.log 2>&1

cd "$(dirname "$0")"
MODE="${1:-hourly}"
PHP="/usr/bin/php8.5"
SCRIPT="src/cron/run.php"

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Cron: $MODE"
$PHP $SCRIPT "$MODE"

# Tagesrezept-Post (v1.0, 19.07.2026): bewusst standalone NACH run.php —
# vollständig unabhängig von AutoPost/Experten-Logik. Zeitfenster + 1x/Tag-
# Grenze liegen im Service selbst.
if [ "$MODE" = "hourly" ]; then
  $PHP src/cron/daily-recipe-runner.php
fi

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Cron: $MODE fertig"
