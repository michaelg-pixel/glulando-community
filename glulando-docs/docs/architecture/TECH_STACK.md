# 🏗️ Technischer Stack

## Backend
- PHP 8.x / MySQL
- Node.js (MCP Bridge)
- Redis (Caching)

## AI APIs — Text / Chat
- Claude Sonnet 4 (Hauptmodell)
- Gemini 1.5 Flash (YouTube-Verarbeitung)

## AI APIs — Media (via Replicate)
- **Replicate** ← Unified Media API (ein API-Key, 600+ Modelle)
  - Bilder: FLUX 1.1 Pro (~$0.03/Bild)
  - Videos: Wan 2.2 480p (~$0.05), 720p (~$0.10)
  - Avatar/LipSync: sync/lipsync-2-pro, bytedance/omni-human
  - Voice/TTS: Minimax Speech 2.8 HD (ElevenLabs-Alternative)
  - STT: Whisper (identisch zu OpenAI Whisper)
  - Video-Processing: Topaz Upscale, Background Removal
  - API-Key-Format: `r8_...`
  - Endpoint: `https://api.replicate.com/v1`
  - Abrechnung: Pay-per-Use (kein Monatsabo)

## AI APIs — Voice / Cloning
- ElevenLabs (Voice Cloning — bleibt #1 für eigene Stimme)
- Replicate → Minimax Speech 2.8 HD (Standard-TTS, günstiger)
- Whisper (STT — über Replicate oder direkt)

## Media & Integration
- Bunny.net (Video CDN)
- Google Slides API
- FFmpeg
- Digistore24
- Mailgun

## Frontend
- HTML/CSS/JavaScript
- React (Complex Components)
- PWA Support

## Provider-System (dynamisch erweiterbar)
- SuperAdmin kann beliebige externe APIs registrieren
- KI analysiert API automatisch → Tool-Definition + Credit-Kalkulation
- Kunden-Admin kann eigenen Replicate-Key hinterlegen (zahlt direkt bei Replicate)
- Alternativ: Plattform-Key von glulando (mit Credit-Aufschlag)

Siehe [API_INTEGRATIONS.md](../api/API_INTEGRATIONS.md) für das vollständige Provider-System.
