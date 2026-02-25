# 🚀 glulando.de - KI-Community-Platform

**Die revolutionäre All-in-One Business-Platform mit KI-Coaching, Voice Clone und automatischer Content-Erstellung.**

> "ChatGPT gibt dir Antworten. Wir geben dir Ergebnisse."

## 📋 Projekt-Übersicht

**Domain:** glulando.de  
**Bridge-Server:** bridge.glulando.de  
**Hosting:** Hostinger VPS  
**Datenbank:** MySQL (via Claude Panel)  
**Email:** Mailgun  
**Status:** 🟡 In Entwicklung

---

## 🎯 Vision

Eine KI-gesteuerte Community-Platform, die aus deiner Idee automatisch fertige Kurse, Webinare, Content und Sales-Funnels erstellt - während der KI-Agent deine Community 24/7 coached mit DEINER eigenen Stimme.

**Kernprinzip:** Flenski gibt Werkzeuge. Wir geben Ergebnisse.

---

## 📚 Dokumentations-Navigation

### 🏗️ Architektur & Setup
- [Technische Architektur](docs/architecture/TECH_STACK.md)
- [Domain-Struktur](docs/architecture/DOMAIN_SETUP.md)
- [MCP Server Integration](docs/architecture/MCP_INTEGRATION.md)
- [Datenbank Schema](docs/architecture/DATABASE_SCHEMA.md)
- [Security & Auth](docs/architecture/SECURITY.md)

### 🎨 Features
- [KI-Agent System](docs/features/AI_AGENT.md)
- [Voice Clone Integration](docs/features/VOICE_CLONE.md)
- [Community Feed](docs/features/COMMUNITY.md)
- [Video-Kurse](docs/features/COURSES.md)
- [Webinar-System](docs/features/WEBINARS.md)
- [Asset-Upload System](docs/features/ASSETS.md)
- [Gamification](docs/features/GAMIFICATION.md)
- [Remotion Video Studio](docs/features/REMOTION.md)

### 🛠️ Premium Tools
- [SmartBooking](docs/tools/SMARTBOOKING.md)
- [ContentFlow](docs/tools/CONTENTFLOW.md)
- [SmartCRM](docs/tools/SMARTCRM.md)
- [EmailForge](docs/tools/EMAILFORGE.md)
- [QuickPage](docs/tools/QUICKPAGE.md)
- [VideoClip](docs/tools/VIDEOCLIP.md)

### 💰 Business & Monetarisierung
- [Pricing-Strategie](docs/business/PRICING.md)
- [Launch-Plan](docs/business/LAUNCH.md)
- [Revenue-Streams](docs/business/REVENUE.md)
- [Competitive Analysis](docs/business/COMPETITION.md)

### 🚀 Entwicklung
- [Roadmap](docs/roadmap/ROADMAP.md)
- [Phase 1: MVP](docs/roadmap/PHASE_1_MVP.md)
- [Phase 2: Launch](docs/roadmap/PHASE_2_LAUNCH.md)
- [Phase 3: Skalierung](docs/roadmap/PHASE_3_SCALE.md)

### 📡 API & Integration
- [REST API](docs/api/REST_API.md)
- [Webhooks](docs/api/WEBHOOKS.md)
- [Digistore24 Integration](docs/api/DIGISTORE24.md)
- [Mailgun Integration](docs/api/MAILGUN.md)
- [Bunny.net Integration](docs/api/BUNNY.md)

---

## 🏗️ Quick Start

### Voraussetzungen
```bash
- PHP 8.x
- MySQL 8.0+
- Node.js 18+
- Redis
- Composer
- NPM
```

### Installation
```bash
# 1. Repository klonen
git clone https://github.com/michaelg-pixel/glulando-community.git
cd glulando-community

# 2. Dependencies installieren
composer install
npm install

# 3. Environment konfigurieren
cp .env.example .env
# .env bearbeiten mit deinen Credentials

# 4. Datenbank migrieren
php artisan migrate

# 5. MCP Bridge starten
cd bridge
npm start

# 6. Development Server
php artisan serve
```

---

## 🎯 Kernfeatures

### ✅ Phase 1 (LAUNCH)
- Community Feed mit Gruppen & Spaces
- 3-Ebenen Zugangssystem (Free/Member/Premium)
- KI-Agent (Claude Sonnet 4) mit RAG
- Video-Kurse mit Bunny.net
- Webinar-System (Evergreen)
- Asset-Upload & Auto-Integration
- Digistore24 Payment-Integration

### 🟡 Phase 2 (READY)
- SmartBooking (KI-Terminbuchung)
- ContentFlow (Content-Kalender)
- SmartCRM (Lead-Management)
- EmailForge (Email-Marketing)

### ⚫ Phase 3 (DEVELOPMENT)
- QuickPage (Landing-Page-Builder)
- VideoClip (KI Video-Editor mit Remotion)
- FunnelFlow (Visual Funnel Builder)
- LeadMagnet (Lead-Magnet Creator)

---

## 💡 Unique Selling Points

1. **KI-Agent mit RAG-System** - 20 Jahre Erfahrung eingebaut, nicht kopierbar
2. **Voice Clone** - DEINE echte Stimme via ElevenLabs, 24/7 verfügbar
3. **Asset-Upload + Auto-Integration** - Echte Erfolge automatisch in Content
4. **Gemini Video-Analyse** - Sieht Videos direkt, präzise Timestamps
5. **Webinar Live-Chat mit KI** - 3-4x höhere Conversion
6. **Zwei-Ebenen-Tool-System** - Admin-UI + Agent-Workflow

---

## 🔒 Security & Compliance

- ✅ DSGVO-konform
- ✅ SSL/TLS Encryption
- ✅ API-Key Management
- ✅ IP-Whitelisting
- ✅ Rate Limiting
- ✅ Audit Logging

---

## 📊 Tech Stack

**Backend:**
- PHP 8.x / MySQL
- Node.js (MCP Bridge)
- Redis (Caching)

**AI & APIs:**
- Claude Sonnet 4 (Coaching)
- Gemini 1.5 Flash (Video-Analyse)
- ElevenLabs (Voice Clone)
- Whisper (Transkription)

**Media & Integration:**
- Bunny.net (Video-Hosting)
- Google Slides API
- FFmpeg
- Digistore24
- Mailgun

**Frontend:**
- HTML/CSS/JavaScript
- React (Complex Components)
- PWA Support

---

## 👥 Team & Kontakt

**Projekt-Lead:** Michael  
**Community:** 1000+ Mitglieder  
**Support:** support@glulando.de

---

## 📄 Lizenz

Proprietary - Alle Rechte vorbehalten

---

## 🗺️ Nächste Schritte

1. [Setup-Guide lesen](docs/architecture/SETUP.md)
2. [Datenbank migrieren](docs/database/MIGRATIONS.md)
3. [MCP Server konfigurieren](docs/architecture/MCP_INTEGRATION.md)
4. [Erste Features entwickeln](docs/roadmap/PHASE_1_MVP.md)

---

**Let's build something amazing! 🚀**
