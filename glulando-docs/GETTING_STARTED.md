# 🚀 Getting Started - glulando.de

## Quick Setup (5 Minuten)

### 1. Clone Repository
```bash
git clone https://github.com/michaelg-pixel/glulando-community.git
cd glulando-community
```

### 2. Dependencies installieren
```bash
# PHP
composer install

# Node.js (MCP Bridge)
npm install
```

### 3. Environment konfigurieren
```bash
cp .env.example .env
nano .env  # Deine Keys eintragen
```

### 4. Datenbank setup
```bash
mysql -u root -p
> CREATE DATABASE glulando_main;
> CREATE USER 'glulando_user'@'localhost' IDENTIFIED BY 'password';
> GRANT ALL ON glulando_main.* TO 'glulando_user'@'localhost';
> FLUSH PRIVILEGES;

php artisan migrate
```

### 5. MCP Bridge starten
```bash
cd bridge
npm start  # Oder: pm2 start server.js --name glulando-bridge
```

### 6. Web Server
```bash
# Development
php -S localhost:8000 -t public/

# Production (Nginx bereits konfiguriert)
# Siehe docs/deployment/NGINX_SETUP.md
```

### 7. Testen
```
https://glulando.de
https://bridge.glulando.de/health
```

---

## Nächste Schritte

1. [Architektur verstehen](docs/architecture/TECH_STACK.md)
2. [Features erkunden](docs/features/)
3. [Entwicklungs-Roadmap](docs/roadmap/ROADMAP.md)
4. [API-Dokumentation](docs/api/REST_API.md)

---

## Support

- 📧 Email: support@glulando.de
- 📚 Docs: Siehe `/docs` Verzeichnis
- 🐛 Issues: GitHub Issues

**Let's build! 🚀**
