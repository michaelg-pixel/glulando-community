# 📁 Projekt-Struktur

```
glulando-community/
├── docs/                      # Dokumentation
│   ├── architecture/          # System-Architektur
│   ├── features/              # Feature-Specs
│   ├── tools/                 # Premium Tools
│   ├── business/              # Business & Pricing
│   ├── roadmap/               # Entwicklungs-Roadmap
│   ├── api/                   # API-Dokumentation
│   ├── database/              # DB Schema & Migrations
│   ├── deployment/            # Deployment Guides
│   └── wow-features/          # Innovative Features
│
├── src/                       # PHP Application
│   ├── core/                  # Core System
│   │   ├── Platform.php
│   │   ├── Auth/
│   │   ├── Database/
│   │   └── Router.php
│   │
│   ├── features/              # Feature Modules
│   │   ├── Community/
│   │   ├── Courses/
│   │   ├── Webinars/
│   │   └── AIAgent/
│   │
│   ├── tools/                 # Premium Add-Ons
│   │   ├── SmartBooking/
│   │   ├── ContentFlow/
│   │   ├── SmartCRM/
│   │   └── _ToolInterface.php
│   │
│   └── admin/                 # Admin Interfaces
│       ├── SuperAdmin/
│       └── CustomerAdmin/
│
├── bridge/                    # MCP Server (Node.js)
│   ├── server.js
│   ├── mcp/
│   │   ├── github.js
│   │   ├── database.js
│   │   ├── bunny.js
│   │   └── tools.js
│   └── package.json
│
├── public/                    # Public Web Root
│   ├── index.php
│   ├── assets/
│   │   ├── css/
│   │   ├── js/
│   │   └── images/
│   └── .htaccess
│
├── config/                    # Configuration
│   ├── database.php
│   ├── features.php
│   ├── mcp.php
│   └── services.php
│
├── database/                  # Database Files
│   ├── migrations/
│   └── seeds/
│
├── tests/                     # Tests
│   ├── Unit/
│   ├── Feature/
│   └── Integration/
│
├── .env                       # Environment Config
├── .env.example               # Example Config
├── composer.json              # PHP Dependencies
├── package.json               # Node Dependencies
└── README.md                  # Main Documentation
```
