# 🚀 Deployment Guide

## CI/CD Pipeline
GitHub Actions → Auto-Deploy zu Hostinger

## Steps
1. Push to main branch
2. Tests run
3. Build assets
4. SSH Deploy
5. Restart services (PM2)

## Manual Deploy
```bash
ssh user@glulando.de
cd /var/www/glulando
git pull
composer install
php artisan migrate
pm2 restart glulando-bridge
```
