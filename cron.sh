#!/bin/bash
# glulando.de — Unified Cron Runner
# Usage:
#   cron.sh minutely — Minütliche Aufgaben (run.php minutely + Kampagnen-Runner)
#   cron.sh hourly   — Stündliche Aufgaben
#   cron.sh daily    — Tägliche Aufgaben
#   cron.sh weekly   — Wöchentliche Aufgaben (Stripe Fees → lexoffice, Insights)
#
# Crontab-Eintrag:
#   * * * * * /home/glulando/htdocs/glulando.de/cron.sh minutely >> /var/log/glulando-cron.log 2>&1
#   0 * * * * /home/glulando/htdocs/glulando.de/cron.sh hourly >> /var/log/glulando-cron.log 2>&1
#   0 6 * * * /home/glulando/htdocs/glulando.de/cron.sh daily >> /var/log/glulando-cron.log 2>&1
#   0 7 * * 0 /home/glulando/htdocs/glulando.de/cron.sh weekly >> /var/log/glulando-cron.log 2>&1
#
# Läuft der minütliche Eintrag noch direkt gegen src/cron/run.php, bleibt das
# gültig — die grafischen Kampagnen laufen dann über den stündlichen Zweig
# unten. Wartezeiten in Minuten greifen erst, wenn der minütliche Eintrag auf
# diese Datei zeigt.

cd "$(dirname "$0")"
MODE="${1:-hourly}"
PHP="/usr/bin/php8.5"
SCRIPT="src/cron/run.php"

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Cron: $MODE"
$PHP $SCRIPT "$MODE"

# Grafische Kampagnen (v1.0, 25.08.2026): eigener Lauf NACH run.php.
# Standalone, weil ein Fehler im Kampagnen-Graphen den übrigen Cron-Stack
# nicht anfassen darf. File-Lock + atomarer Claim liegen im Runner, ein
# Mehrfachlauf ist deshalb ungefährlich — deshalb läuft er auch stündlich
# mit, falls der minütliche Eintrag noch auf run.php zeigt.
if [ "$MODE" = "minutely" ] || [ "$MODE" = "hourly" ]; then
  $PHP src/cron/ar-flow-cron.php
fi

# WLC-Purchase-Runner (v1.0, 03.09.2026): DS24-Kauf -> Kampagne stoppen +
# Uebergabe an Folgekampagne. Standalone-Poller ueber audit_log (faengt
# member_ds24_ipn UND platform_ds24_ipn). Idempotent via Cursor +
# UNIQUE(campaign_id,email) — Mehrfachlauf ist safe.
if [ "$MODE" = "minutely" ] || [ "$MODE" = "hourly" ]; then
  $PHP src/cron/wlc-purchase-runner.php
fi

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
