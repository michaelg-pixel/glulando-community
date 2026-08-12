#!/bin/bash
# glulando.de — Unified Cron Runner
# Usage:
#   cron.sh hourly   — Stündliche Aufgaben
#   cron.sh daily    — Tägliche Aufgaben
#   cron.sh weekly   — Wöchentliche Aufgaben (Stripe Fees → lexoffice, Insights)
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

# WP-Plugin Lizenz-Erinnerungen (v1.0, 06.08.2026): T-14 / T-3 / nach Ablauf.
# Standalone, damit Verlängerungs-Mails unabhängig vom übrigen Cron-Stack
# laufen. Dedup liegt in wp_plugin_license_reminders — Mehrfachlauf ist safe.
if [ "$MODE" = "daily" ]; then
  $PHP src/cron/wp-license-reminder.php
fi

# Community-Insights / Bedarfsanalyse (v1.0, 12.08.2026): 1x pro Woche je
# Tenant. Standalone NACH run.php, damit ein Fehler (oder ein KI-Timeout)
# den restlichen Weekly-Stack nicht kippt. Idempotent über
# community_insights(webapp_id, period_start) — Mehrfachlauf ist safe.
if [ "$MODE" = "weekly" ]; then
  $PHP src/cron/community-insights.php
fi

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Cron: $MODE fertig"
