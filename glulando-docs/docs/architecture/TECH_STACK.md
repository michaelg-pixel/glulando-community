# 🏗️ Technischer Stack

## Backend
- PHP 8.x / MySQL
- Node.js (MCP Bridge)
- Redis (Caching, Session, Rate Limiting)

## AI APIs — Text / Chat / Reasoning
- Claude Sonnet 4 (Orchestrator, komplexe Aufgaben)
- Gemini 2.0 Flash (Standard Coaching — günstig, schnell, YouTube-Verarbeitung)
- OpenAI GPT-4o-mini (Fallback)
- Groq Llama/Mixtral (Sehr schnell, günstig für Simple Tasks)

## AI APIs — Embeddings & RAG
- OpenAI Embeddings API (text-embedding-3-large)
- Qdrant (selbstgehostet, eine Collection pro Tenant)
- Cohere Reranker API

## AI APIs — Bild-Generierung
- Gemini Image API (Standard — Werbematerial, Thumbnails)
- DALL-E 3 (Kreative Bilder)
- Stable Diffusion (Illustrationen, optional)

## AI APIs — Voice / TTS / Cloning
- ElevenLabs (Premium, Voice Cloning — #1 für eigene Stimme)
- Google TTS WaveNet (Günstig, mehrsprachig, Standard-Vertonung)
- OpenAI TTS (Mittelklasse, Fallback)

## AI APIs — Speech-to-Text
- OpenAI Whisper (Standard)
- Groq Whisper (Schneller, günstiger)

## AI APIs — Video & Media (via Replicate)
- **Replicate** ← Unified Media API (ein API-Key, 600+ Modelle)
  - Videos: Wan 2.2 480p (~$0.05), 720p (~$0.10)
  - Avatar/LipSync: sync/lipsync-2-pro, bytedance/omni-human
  - Video-Processing: Topaz Upscale, Background Removal
  - API-Key-Format: `r8_...`
  - Endpoint: `https://api.replicate.com/v1`
  - Abrechnung: Pay-per-Use (kein Monatsabo)

## Video-Rendering
- Remotion (Animierte Social-Media-Videos)
- FFmpeg (Render Slides + Voice → Video)
- Bunny.net (CDN, Storage, Streaming)

## Präsentationen
- Google Slides API (Automatische Präsentationen für Kurse)

## E-Mail
- Mailjet (Transaktional + Marketing)

## Push-Notifications
- Eigener VAPID-Key (Kein Drittanbieter, DSGVO-konform)

## Payments
- Stripe (Primärer Checkout — Credits, Upgrades)
- Digistore24 (Affiliate-Tracking, DACH-Bekanntheit)

## Frontend
- HTML/CSS/JavaScript
- jQuery
- React (Komplexe Komponenten)
- PWA Support

## Provider-System (dynamisch erweiterbar)
- SuperAdmin kann beliebige externe APIs registrieren
- KI analysiert API automatisch → Tool-Definition + Credit-Kalkulation
- Kunden-Admin kann eigene API-Keys hinterlegen
- Alternativ: Plattform-Key von glulando (mit Credit-Aufschlag)

Siehe [API_INTEGRATIONS.md](../api/API_INTEGRATIONS.md) für das vollständige Provider-System.
