# AGENT.md — StoryToScene Engineering & AI Coding Agent Operating Manual

> **Scope & Ground Truth:** This document defines the **actual, current architecture, technology stack, database schema, API contracts, build/test commands, and operating rules** of the **StoryToScene** repository as verified directly from the codebase and configuration files.  
> **Rule #1 for All Agents:** Operate according to how the project **currently works**. Do not invent layers, directories, tables, or libraries that do not exist in the codebase. Proposed fixes and architectural improvements are isolated in **Section 17 (Known Technical Debt & Bugs)** and **Section 19 (Recommended Improvements)**.

---

## 1. Project Overview

**StoryToScene** is a full-stack AI-assisted pre-production and story-to-short-video creation platform built around an **8-stage creative pipeline**, paired with a server-side SEO-rendered public Blog and an Admin Blog CMS:

1. **Stage 1 — Truyện (`story`):** Import raw novel/story text (`.txt`, `.docx`, or pasted text), split into chapters, and extract narrative beats/events (`story_sources`, `chapters`, `events`).
2. **Stage 2 — Trợ lý kịch bản (`script-assistant`):** Multi-turn AI screenwriting assistant (Google Gemini) that generates and refines the logline, episode outline (`episodes`), adaptation strategy (`adaptation_strategies`), and structured scripts (`script_versions`, `scenes`, `script_lines`).
3. **Stage 3 — Kịch bản (`script`):** Manual/structured episode script management and block-level script editor (`Cảnh X. Title`, `△ Action`, `Speaker: Dialogue`, `Lời dẫn: Narration`).
4. **Stage 4 — Nhân vật (`characters`):** Character/asset registry (`project_assets`) with AI portrait generation via Cloudflare Workers AI (`project_asset_images`), version approval, and cross-scene visual locking (`is_locked`).
5. **Stage 5 — Phân cảnh (`storyboard`):** AI Storyboard Director (Google Gemini) that converts an episode's active `ScriptVersion` into numbered camera shots (`storyboards`, `shots`, `shot_assets`) plus an interactive Director Chat.
6. **Stage 6 — Khung hình (`frames`):** AI shot-frame image generation via Cloudflare Workers AI (`shot_image_variants`) using approved character references and project visual styles.
7. **Stage 7 — Lồng tiếng (`voice`):** Multi-character and narrator Vietnamese/English Text-to-Speech synthesis via Resona API v2 (`tts_voices`, `shot_audios`) with SHA-256 text-hash deduplication.
8. **Stage 8 — Video (`video`):** Frontend timeline/preview workspace (`VideoWorkspace.tsx`, `DraftPlayer.tsx`, `VideoTimeline.tsx`); database schema (`shot_video_variants`, `final_video_renders`) and HeyGen config exist, while backend video rendering endpoints are **not yet implemented**.

---

## 2. Technology Stack (Verified)

### 2.1. Backend (`backend/`)
- **Language & Runtime:** PHP `^8.3` (Symfony `v8.1.x` dependencies in `composer.lock` require PHP `>= 8.4.1`).
- **Framework:** Laravel Framework `^13.17` (locked at `v13.42.0`).
- **Authentication:** Laravel Sanctum `^4.5` (`v4.5.0`) using Bearer `PersonalAccessToken` (`auth:sanctum`), custom HMAC-SHA256 Email OTP (`App\Services\Auth\OtpService`), 2FA challenge tokens (`2fa-challenge` ability) + hashed recovery codes (`App\Services\Auth\TwoFactorService`), and Google ID Token verification (`App\Services\GoogleIdentityService` via `https://oauth2.googleapis.com/tokeninfo`).
- **Database Engine:** MySQL (`DB_CONNECTION=mysql`, database `storytoscene`, host `mysql` in Docker; `phpunit.xml` also explicitly runs tests on `DB_CONNECTION=mysql`).
- **Cache, Session & Queue:**
  - Redis (`phpredis` client, host `redis`, port `6379`) used for `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, and `QUEUE_CONNECTION=redis` (with a dedicated `queue` worker service running `queue:work`).
  - `SendOtpMailJob` implements `ShouldQueue` and `ShouldBeEncrypted`.
- **Media & File Storage:**
  - Cloudinary PHP SDK `^3.3` (`v3.3.0` via `App\Services\Media\CloudinaryService`) for character images, frame images, TTS audio (`resource_type = 'video'`), and style images, with automatic fallback to local `public` disk (`storage/app/public`).
  - PHP GD (`App\Services\Blog\BlogImageStorage`) for resizing blog uploads (max `1920px` width, `8192 KB`) and re-encoding to WebP on `Storage::disk('public')`.
- **Markdown & Server-Side SEO:**
  - `league/commonmark` `v2.10.7` (`GithubFlavoredMarkdownConverter` with `html_input => 'strip'`, `allow_unsafe_links => false`).
  - PHP `DOMDocument` / `DOMXPath` (`App\Services\Blog\BlogContentRenderer`) for heading IDs/TOC, lazy images, external `rel="noopener noreferrer"`, responsive table wrappers, and automated internal linking (up to 3 links/post).
  - `App\Services\Blog\SpaTemplate` fetches `SPA_INDEX_URL` (`http://frontend:5173/` in dev, `http://web/index.html` in prod) and injects server-rendered SEO tags (`<title>`, meta, canonical, Open Graph, Twitter Card, JSON-LD) and pre-rendered HTML into `<div id="root">`.
- **External AI Integrations (`config/services.php`):**
  - **Google Gemini API** (`App\Services\Ai\GeminiService`): `GEMINI_MODEL` (default `gemini-3.5-flash-lite`), `GEMINI_IMAGE_MODEL` (default `gemini-3.1-flash-image`), `GEMINI_BASE_URL` (`https://generativelanguage.googleapis.com/v1beta`).
  - **Cloudflare Workers AI** (`App\Services\Ai\CloudflareImageService`): `CLOUDFLARE_IMAGE_MODEL` (default `@cf/black-forest-labs/flux-1-schnell`).
  - **Resona API v2** (`App\Services\Ai\ResonaService`): Primary TTS synthesis & voice catalog (`RESONA_API_URL`, default `https://resona.live`).
  - **ElevenLabs** (`App\Services\Ai\ElevenLabsService`): Legacy TTS service retained in codebase; superseded by Resona in `VoiceService`.
  - **HeyGen:** Configured in `config/services.php` (`HEYGEN_API_KEY`, `HEYGEN_BASE_URL`), not yet implemented.
- **Testing & Code Quality:** PHPUnit `v12.5.43`, Laravel Pint `v1.32.1`, Mockery `v1.6.15`, Collision `v8.9.5`.

### 2.2. Frontend (`frontend/`)
- **Package Manager:** `npm` (`package-lock.json` `lockfileVersion: 3`).
- **Language & Runtime:** TypeScript `~7.0.2` (`tsc -b`), React `^19.3.1`, React DOM `^19.3.1`.
- **Build & Dev Server:** Vite `^8.3.6` (locked `v8.3.7` powered by `rolldown` `v1.2.18`) + `@vitejs/plugin-react` `^6.1.2`.
- **Styling & UI Primitives:**
  - Tailwind CSS `^4.3.5` (`@tailwindcss/vite` `^4.3.5`) + `tw-animate-css` `^1.4.0`.
  - `@base-ui/react` `^1.9.0` + `shadcn` `^4.23.0` + `class-variance-authority` `^0.7.1` + `lucide-react` `^1.73.0` + `sonner` `^2.0.8`.
- **Routing, Data Fetching & Forms:**
  - `react-router-dom` `^7.18.5`
  - `@tanstack/react-query` `^5.107.1`, `@tanstack/react-table` `^9.3.1`, `axios` `^1.21.1`
  - `react-hook-form` `^7.92.0`, `@hookform/resolvers` `^7.0.6`, `zod` `^4.6.7` (Zod v4)
- **Linter:** `oxlint` `^1.90.0` (`npm run lint`).

> **Note on Dual `package.json`:** The backend repository root also contains a minimal `package.json` (`laravel-vite-plugin` `^3.1`, `tailwindcss` `^4.0.0`, `vite` `^8.0.0`, `concurrently` `^10.0.3`) solely for Laravel's default `resources/views/welcome.blade.php` (`resources/css/app.css`, `resources/js/app.js`). All SPA frontend work happens in the standalone `frontend` package (`package.json` + `vite.config.ts` + `src/`).

---

## 3. Project Structure & Directory Responsibilities

### 3.1. Backend Directory Map
```text
app/
├── Console/Commands/          # Artisan CLI commands (CreateAdminCommand.php -> blog:create-admin)
├── Exceptions/                # Custom renderable exceptions (QuotaExceededException.php)
├── Http/
│   ├── Controllers/
│   │   ├── Api/               # Admin Sanctum auth & Blog JSON API controllers
│   │   │   ├── Admin/         # BlogPostController, BlogTaxonomyController, BlogUploadController
│   │   │   └── Blog/          # PublicBlogController
│   │   ├── Auth/              # Primary v1 user AuthController (/api/v1/auth/*)
│   │   ├── Plan/              # PlanController (/api/v1/plans)
│   │   ├── Project/           # Core 8-stage pipeline controllers (Project, Story, ScriptAssistant, Script, Character, Storyboard, Frame, Voice)
│   │   ├── Web/               # Server-rendered SEO HTML/XML/TXT controller (BlogPageController)
│   │   ├── AuthController.php # LEGACY unrouted session auth controller (DO NOT USE)
│   │   ├── StorytellingStyleController.php
│   │   └── VisualStyleController.php
│   ├── Middleware/            # EnsureUserIsAdmin.php
│   ├── Requests/              # FormRequest validation classes grouped by domain
│   └── Resources/             # Eloquent JsonResource transformers (+ Resources/Blog/*)
├── Jobs/                      # Queued jobs (SendOtpMailJob.php, TestQueueJob.php)
├── Mail/                      # Mailables (OtpMail.php, SecurityAlertMail.php)
├── Models/                    # 41 Eloquent models
├── Providers/                 # AppServiceProvider.php (RateLimiter definitions)
├── Services/                  # Business logic & external API clients
│   ├── Ai/                    # AiQuotaService, GeminiService, CloudflareImageService, ResonaService, ElevenLabsService
│   ├── Auth/                  # AuthService, GoogleAuthService, OtpService, TokenService, TwoFactorService, AuthErrorCode, AuthException
│   ├── Blog/                  # BlogService, BlogPageData, BlogSeo, BlogContentRenderer, BlogImageStorage, SpaTemplate
│   ├── Character/             # CharacterService
│   ├── Media/                 # CloudinaryService
│   ├── Plan/                  # PlanService
│   ├── Project/               # ProjectService
│   ├── ScriptAssistant/       # ScriptAssistantService
│   ├── Story/                 # StoryService, StoryAnalysisService
│   ├── Storyboard/            # StoryboardService, FrameService, VoiceService
│   ├── GoogleIdentityService.php
│   ├── StorytellingStyleService.php
│   └── VisualStyleService.php
└── Support/                   # Stateless utilities (Slug.php)
bootstrap/                     # app.php (routing, middleware, JSON exception rendering), providers.php
config/                        # Laravel configs + blog.php, cloudinary.php, cors.php
database/
├── factories/                 # UserFactory.php
├── migrations/                # 45 sequential schema migrations (0001_01_01_* through 2026_12_07_*)
└── seeders/                   # DatabaseSeeder, PlanSeeder, TtsVoiceSeeder, BlogSeeder + markdown/webp seed assets
resources/views/               # blog/{index,show,sitemap}.blade.php, emails/otp.blade.php, welcome.blade.php
routes/                        # api.php, web.php, seo.php, console.php
tests/                         # Feature/ (incl. Feature/Blog/) and Unit/ PHPUnit test suites