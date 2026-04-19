# AVV Deployment-Anleitung

## Dateistruktur auf Server

PDF muss vorhanden sein unter:
```
/home/glulando/htdocs/glulando.de/public/assets/legal/avv-v1.0.pdf
```

Das Verzeichnis wird vom Download-Endpoint `GET /api/v1/admin/legal/avv-pdf` und vom Direkt-Link `/assets/legal/avv-v1.0.pdf` (statisch über Nginx) bedient.

## Einmalige Installation

1. **DOCX-Quelle hochladen** (aus dem Claude-Output auf deinem Rechner):
   ```bash
   scp ~/Downloads/AVV-Glulando-Art28-DSGVO.docx \
       root@srv1183920:/home/glulando/htdocs/glulando.de/public/assets/legal/
   ```

2. **Auf dem Server verbinden und PDF generieren**:
   ```bash
   ssh root@srv1183920
   cd /home/glulando/htdocs/glulando.de
   git pull origin main
   
   mkdir -p public/assets/legal
   cd public/assets/legal
   
   # LibreOffice-Konvertierung
   which soffice || apt-get install -y libreoffice-core libreoffice-writer
   soffice --headless --convert-to pdf AVV-Glulando-Art28-DSGVO.docx
   mv AVV-Glulando-Art28-DSGVO.pdf avv-v1.0.pdf
   
   # Rechte setzen
   chown www-data:www-data avv-v1.0.pdf AVV-Glulando-Art28-DSGVO.docx
   chmod 644 avv-v1.0.pdf AVV-Glulando-Art28-DSGVO.docx
   ```

3. **PHP-FPM neu starten**:
   ```bash
   cd /home/glulando/htdocs/glulando.de
   sudo systemctl restart php8.5-fpm
   ```

4. **Cloudflare Cache leeren** (Dashboard → Caching → Purge Everything)

## Verifizieren

- Browse zu `https://app.glulando.de/admin/legal` — zeigt AVV-Download + Signierungs-Historie
- Download-Link prüfen: `https://app.glulando.de/assets/legal/avv-v1.0.pdf` → PDF öffnet sich
- API testen: `GET https://app.glulando.de/api/v1/admin/legal/status` → JSON mit Contracts + Consent

## Bei neuer AVV-Version

1. AVV-DOCX anpassen, als `avv-v1.1.pdf` ablegen
2. `legal_pages` neue Version eintragen (`INSERT`, nicht UPDATE, wegen Nachweispflicht)
3. In `admin-legal.js` den Link auf `/assets/legal/avv-v1.1.pdf` anpassen
4. Bestandskunden via E-Mail informieren, 14 Tage Widerspruchsfrist
5. Beim nächsten Login: Akzeptanz-Dialog → `contracts` INSERT mit `version = '1.1'`
