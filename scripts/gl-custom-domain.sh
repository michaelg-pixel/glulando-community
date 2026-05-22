#!/bin/bash
# gl-custom-domain.sh — Root-Wrapper fuer Custom-Domain SSL + nginx-vhost.
# Wird von CustomDomainController via sudo aufgerufen (php-user darf NUR dieses Script).
# Usage: gl-custom-domain.sh issue|revoke <domain> [webapp_id]
#
# Einrichtung (als root, einmalig):
#   sudo cp /home/glulando/htdocs/glulando.de/scripts/gl-custom-domain.sh /usr/local/bin/
#   sudo chown root:root /usr/local/bin/gl-custom-domain.sh
#   sudo chmod 750 /usr/local/bin/gl-custom-domain.sh
#   echo 'glulando ALL=(root) NOPASSWD: /usr/local/bin/gl-custom-domain.sh' | sudo tee /etc/sudoers.d/glulando-domain
#   sudo chmod 440 /etc/sudoers.d/glulando-domain
#   sudo visudo -c   # Syntax pruefen
set -euo pipefail

ACTION="${1:-}"; DOMAIN="${2:-}"; WEBAPP_ID="${3:-0}"
WEBROOT="/home/glulando/htdocs/glulando.de/public"
ACME="/root/.acme.sh/acme.sh"

# Sicherheit: nur valide Domain-Zeichen, niemals eigene Domain
if ! [[ "$DOMAIN" =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$ ]]; then echo "ERR invalid domain"; exit 1; fi
if [[ "$DOMAIN" == *.glulando.de ]] || [[ "$DOMAIN" == "glulando.de" ]]; then echo "ERR glulando domain not allowed"; exit 1; fi
if ! [[ "$WEBAPP_ID" =~ ^[0-9]+$ ]]; then echo "ERR invalid webapp_id"; exit 1; fi

VHOST="/etc/nginx/sites-enabled/custom_${DOMAIN}.conf"

case "$ACTION" in
  issue)
    "$ACME" --issue -d "$DOMAIN" --webroot "$WEBROOT" --keylength 2048 || true
    CERT="/root/.acme.sh/${DOMAIN}_ecc/fullchain.cer"
    KEY="/root/.acme.sh/${DOMAIN}_ecc/${DOMAIN}.key"
    if [ ! -f "$CERT" ]; then CERT="/root/.acme.sh/${DOMAIN}/fullchain.cer"; KEY="/root/.acme.sh/${DOMAIN}/${DOMAIN}.key"; fi
    if [ ! -f "$CERT" ]; then echo "ERR no certificate issued"; exit 2; fi
    cat > "$VHOST" <<NGINX
server {
    listen 80;
    server_name ${DOMAIN};
    location ^~ /.well-known/acme-challenge/ { root ${WEBROOT}; }
    location / { return 301 https://\$host\$request_uri; }
}
server {
    listen 443 ssl http2;
    server_name ${DOMAIN};
    ssl_certificate ${CERT};
    ssl_certificate_key ${KEY};
    ssl_protocols TLSv1.2 TLSv1.3;
    root ${WEBROOT};
    index index.php;
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location ~ \.php\$ {
        include fastcgi_params;
        fastcgi_pass unix:/var/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param HTTP_X_CUSTOM_DOMAIN ${DOMAIN};
        fastcgi_param HTTP_X_WEBAPP_ID ${WEBAPP_ID};
    }
    location ^~ /.well-known/acme-challenge/ { root ${WEBROOT}; }
}
NGINX
    nginx -t && systemctl reload nginx
    echo "OK ssl active"
    ;;
  revoke)
    "$ACME" --revoke -d "$DOMAIN" || true
    "$ACME" --remove -d "$DOMAIN" || true
    rm -f "$VHOST"
    nginx -t && systemctl reload nginx || true
    echo "OK revoked"
    ;;
  *)
    echo "ERR unknown action"; exit 1 ;;
esac
