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

## AI APIs — Video, Bild & Media (Unified API)

### 🥇 fal.ai — Primärer Unified Media Provider
- **Ein API-Key für 600+ Modelle** (Bilder, Videos, Avatar, TTS, STT)
- Endpoint: `https://fal.run` / `https://api.fal.ai`
- API-Key-Format: `fal_...`
- Abrechnung: Pay-per-Use (kein Monatsabo)
- **Schneller als Replicate** (proprietärer Inference Engine, 2-3× schneller)
- **Günstiger als Replicate** (besonders Video: Wan 2.5 bei $0,05/Sek vs $0,09 bei Replicate)
- GPU-Hosting: H100 ab $1,89/Std (Replicate: $5,49/Std → 3× teurer)
- Modelle:
  - Bilder: FLUX Kontext Pro ($0,04), Seedream V4 ($0,03), Nano Banana ($0,04)
  - Videos: Wan 2.5 ($0,05/Sek), Kling 2.5 Turbo ($0,07/Sek)
  - Avatar/LipSync: lipsync-2-pro, omni-human
  - TTS: Minimax Speech 2.8 HD
  - STT: Whisper

### 🥈 Kling AI — Direkt-API für Video
- Günstigster Video-Provider für Standard-Qualität
- 720p Clip (5 Sek): ~$0,13 direkt (günstiger als fal.ai Kling-Wrapper)
- Empfehlung: Direkt-API wenn Kunden-Admin eigenen Key einträgt

### 🥉 Replicate — Fallback
- API-Key-Format: `r8_...`
- Endpoint: `https://api.replicate.com/v1`
- Fallback wenn fal.ai nicht verfügbar oder spezifisches Modell nur dort vorhanden
- Bilder & Avatar bleiben ebenbürtig, Video teurer als fal.ai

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
