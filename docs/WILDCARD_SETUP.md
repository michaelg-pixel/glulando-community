# 🌐 Wildcard-Setup: *.glulando.de Subdomains

## Status
- ✅ TenantMiddleware.php — löst Subdomains + Custom Domains auf
- ✅ custom_domains Tabelle + CustomDomainController
- ✅ webapps.subdomain Feld
- ⬜ DNS Wildcard A-Record
- ⬜ SSL Wildcard-Zertifikat
- ⬜ Nginx Wildcard Server-Block

## Schritt 1: DNS

```
Typ: A | Host: * | Ziel: [SERVER-IP] | TTL: 300
```

Test: `dig lars-fitness.glulando.de A +short`

## Schritt 2: SSL (acme.sh + DNS Challenge)

```bash
# Cloudflare:
export CF_Token="..." CF_Zone_ID="..."
/root/.acme.sh/acme.sh --issue -d glulando.de -d '*.glulando.de' --dns dns_cf --keylength ec-256

# IONOS:
export IONOS_PREFIX="..." IONOS_SECRET="..."
/root/.acme.sh/acme.sh --issue -d glulando.de -d '*.glulando.de' --dns dns_ionos

# Manuell:
/root/.acme.sh/acme.sh --issue -d glulando.de -d '*.glulando.de' --dns --yes-I-know-dns-manual-mode-enough-go-ahead-please
```

Cert-Pfad: `/root/.acme.sh/glulando.de_ecc/fullchain.cer`

## Schritt 3: Nginx

Datei: `/etc/nginx/sites-enabled/glulando-wildcard.conf`

```nginx
server {
    listen 80;
    server_name *.glulando.de;
    location ^~ /.well-known/acme-challenge/ { root /home/glulando/htdocs/glulando.de/public; }
    location / { return 301 https://$host$request_uri; }
}

server {
    listen 443 ssl http2;
    server_name *.glulando.de;

    ssl_certificate     /root/.acme.sh/glulando.de_ecc/fullchain.cer;
    ssl_certificate_key /root/.acme.sh/glulando.de_ecc/glulando.de.key;
    ssl_protocols       TLSv1.2 TLSv1.3;

    root /home/glulando/htdocs/glulando.de/public;
    index index.php;
    client_max_body_size 64M;

    location ~* \.(css|js|png|jpg|jpeg|gif|svg|ico|woff2?|ttf|eot|map)$ {
        expires 30d;
        try_files $uri =404;
    }

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param SERVER_NAME $host;
        fastcgi_read_timeout 120;
    }

    location ~ /\. { deny all; }
}
```

```bash
sudo nginx -t && sudo systemctl reload nginx
```

## Schritt 4: Test

```bash
dig lars-fitness.glulando.de A +short         # → Server-IP
curl -I https://lars-fitness.glulando.de       # → HTTP 200/301
curl -s https://lars-fitness.glulando.de/api/v1/platform/info | jq
```

## Flow

```
lars-fitness.glulando.de
→ DNS *.glulando.de → Server
→ Nginx Wildcard SSL → PHP
→ TenantMiddleware: subdomain=lars-fitness → webapp_id=2
→ SPA + API im Kontext von FitLife Community
```
