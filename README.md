# WhatsApp Platform

A single-vendor, white-label WhatsApp marketing platform built on the Meta WhatsApp Cloud API. One installation serves one business; branding and credentials are configurable per deployment via the `settings` table and `.env` — no code changes between clients.

**Stack:** Laravel 12 (PHP 8.3+), MySQL 8.4, Redis, FilamentPHP 4 (panel at `/app`), Laravel Horizon, Laravel Reverb, spatie/laravel-permission, spatie/laravel-medialibrary.

## Status

This repository is being built module by module. Completed so far:

- Skeleton + auth + Filament panel + white-label settings system
- Mandatory 2FA (authenticator app) for panel users
- i18n scaffolding: English + Tamil, switchable per user
- `tenant_id` groundwork on `users` for a future multi-tenant evolution (inert in v1 — see `App\Models\Concerns\BelongsToTenant`)
- Docker/Coolify deployment config
- WhatsApp Cloud API service (`App\Services\WhatsAppCloudApiService`) + webhook ingestion (signature-verified, queued processing of inbound messages and status updates)
- Filament admin UI for WhatsApp accounts (list/create/edit/delete, "Sync from Meta")
- Contacts / opt-out engine: inbound messages upsert a `Contact` per account, keyword-based opt-out detection (STOP/UNSUBSCRIBE/etc.), enforced at the send layer (`WhatsAppCloudApiService` refuses to message an opted-out contact); a Filament resource lists/searches/filters contacts with a manual opt-out/opt-in toggle for admins
- Message templates: submit templates to Meta for approval (`WhatsAppCloudApiService::submitTemplate()`), sync existing ones (`syncTemplates()`), approval status kept current via the `message_template_status_update` webhook field, and `sendTemplate()` refuses to send anything not locally recorded as `APPROVED`; a Filament resource submits new templates and lists them with status/rejection reason
- Broadcast campaigns: a Filament resource to pick an account + approved template + fixed component values, launch to every opted-in contact on that account via a batched, per-recipient queue job (`broadcasts` queue) that reuses the existing opt-out/template-approval enforcement, with live status/sent/failed counters
- Team inbox: a Filament page (`/app/inbox`) with a live conversation list (per `WhatsAppAccount`, filterable by open/closed and by assignment) and a per-contact thread with a free-form reply composer; agents can assign/unassign themselves and open/close conversations. Realtime delivery is powered by Laravel Reverb — `App\Events\WhatsAppMessageUpdated` broadcasts on an account-level and a per-conversation private channel whenever a message is created or its delivery status changes, and the panel's Livewire component listens live via `laravel-echo`/`pusher-js` (now wired into `resources/js/bootstrap.js`, loaded into the panel via a render hook in `AdminPanelProvider`). `WhatsAppMessage` now carries a `contact_id` FK for real threading, and `Contact` doubles as the conversation entity (`assigned_user_id`, `status`, `last_message_at`).
- Auto-replies: per-account `AutoReplyRule`s of two kinds — a one-time **welcome** message the first time a brand-new `Contact` messages an account, and **keyword** rules (case-insensitive substring match against inbound text, evaluated in `priority` order, first match wins). Triggered from `ProcessWhatsAppWebhook` right after an inbound message is persisted (skipped for opted-out contacts and non-text messages) and sent asynchronously via a new `SendAutoReply` job, reusing `WhatsAppCloudApiService::sendText()` as-is so replies show up live in the team inbox thread. A Filament resource manages rules per account with inline active/inactive toggling.
- Compliance engine: (1) WhatsApp's 24-hour customer-service-window rule is now enforced — `sendText()` refuses to send free-form text unless `Contact.last_inbound_at` (a new, inbound-only timestamp, distinct from the bidirectional `last_message_at`) is within the last 24 hours, throwing `SessionWindowExpiredException` otherwise; approved templates remain exempt via `sendTemplate()`, per Meta's rule. The team inbox composer surfaces this as a friendly notification instead of a crash. (2) A from-scratch `AuditLog` model/table records who (or "System", for automated actions) did what and when for consent-sensitive events — manual and keyword-triggered contact opt-out/opt-in, and campaign launches — viewable at `/app/audit-logs` (read-only, no edit/delete). Deliberately out of scope: contact data export/deletion, which needs a deliberate retention-vs-deletion policy decision before it's safe to build for a regulated deployment.
- Dashboard: three widgets on the panel's default Dashboard (`/app`) give an at-a-glance view of business activity — a stats row (30-day message volume with inbound/outbound split, outbound delivery rate, total/opted-out contacts, active campaigns with all-time sent count), a 14-day inbound/outbound message volume line chart, and a per-campaign sent/failed bar chart (latest 8 non-draft campaigns). Global aggregates, not scoped to a single `WhatsAppAccount` — this is a single-vendor app, so the dashboard reports on the whole business. No CSV/PDF export.

This completes the module-by-module roadmap. Future work (team inbox roles/permissions, business-hours auto-replies, contact data export/retention tooling, multi-account dashboard filtering, etc.) would build on this foundation as separately-scoped phases.

## Local setup

Prerequisites: PHP 8.3+, Composer, MySQL 8.4, Redis (optional for local dev — see note below), Node 20+.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

- `DB_*` — point at your local MySQL. Create the database first: `CREATE DATABASE whatsapp_platform;`
- `QUEUE_CONNECTION` / `CACHE_STORE` — default to `database` for local dev so you don't need Redis running just to boot the app. Switch both to `redis` (and start a local Redis) when you need to exercise Horizon or test queue behavior that matches production.
- `BROADCAST_CONNECTION=reverb` — Reverb works standalone without Redis for a single-server setup.

Then:

```bash
npm install && npm run build
php artisan app:install
```

`app:install` is interactive (branding prompts, admin user, and optionally a WhatsApp Cloud API account — phone number ID, WABA ID, access token, app secret, webhook verify token — validated live against the Graph API before it's saved). It requires a real terminal (it uses Laravel Prompts); running it through a non-interactive pipe will hang.

Serve the app:

```bash
php artisan serve
```

Sign in at `http://localhost:8000/app`. First login forces authenticator-app 2FA setup (Filament's built-in multi-factor auth, required for every user in this panel).

To run the full local stack (queues, broadcasting):

```bash
php artisan horizon      # requires QUEUE_CONNECTION=redis
php artisan reverb:start
```

## Per-client deployment (branding + env)

Each client gets their own deployment from the same Docker image — nothing is hardcoded.

1. Copy `.env.example` to `.env` for the client, set `DB_*`, `REDIS_*`, `APP_URL`, mail credentials, and S3-compatible storage (`AWS_*`, `FILESYSTEM_DISK=s3`).
2. Deploy (see below), then run `php artisan app:install` once against the running container (`docker compose exec app php artisan app:install` locally, or via Coolify's terminal/one-off command) to set the product name, logo, colors, footer text, email sender, and create the admin user. All of this is stored in the `settings` table, not in code, and is editable afterward from the panel's Settings page.
3. Logo/favicon/login-background uploads and color pickers are also editable anytime from **Settings** in the panel — no redeploy needed for a branding change.

## Docker / Coolify deployment

`docker-compose.yml` defines five services built from the same image (`Dockerfile`):

- `app` — nginx + php-fpm (via supervisord), serves the panel and web routes
- `horizon` — queue worker supervisor (`broadcasts`, `webhooks`, `media`, `default` queues)
- `reverb` — realtime broadcasting server for the team inbox
- `scheduler` — runs `schedule:work` (quality-rating polling, digests, log pruning, etc.)
- `mysql`, `redis` — data stores

All five app-image services run `docker/entrypoint.sh` on boot, which idempotently symlinks `storage:link` before executing their actual command — safe across all four regardless of start order.

Deploying on Coolify:

1. Point Coolify at this repo with `docker-compose.yml` as the compose file.
2. Set the `.env` variables as Coolify environment variables for the stack (at minimum: `APP_KEY`, `DB_*`, `REDIS_*`, `AWS_*`/S3 vars, `MAIL_*`, `REVERB_*`, `REVERB_PUBLIC_*`). `DB_HOST`/`DB_PORT`/`REDIS_HOST`/`REDIS_PORT`/`QUEUE_CONNECTION`/`CACHE_STORE`/`REVERB_HOST`/`REVERB_PORT`/`REVERB_SCHEME` are pinned inside `docker-compose.yml` itself (they must point at the `mysql`/`redis`/`reverb` service names on the internal docker network, not `127.0.0.1`/`localhost` as in local dev) — don't override them per-client. **`DB_PASSWORD` must be non-empty and `DB_USERNAME` must not be `root`** — the official `mysql` image's entrypoint rejects `MYSQL_USER=root` (root is already managed separately via `MYSQL_ROOT_PASSWORD`), unlike the blank-password root setup this repo's `.env.example` uses for bare-metal local dev.
3. Set `REVERB_PUBLIC_HOST`/`REVERB_PUBLIC_PORT`/`REVERB_PUBLIC_SCHEME` to whatever host/port/scheme a **browser** can actually reach Reverb on (e.g. your domain + the exposed port from step 5, `https`) — these are different from the internal `REVERB_HOST=reverb` above, which a browser can't resolve. They're compiled into the team inbox's JS bundle at **image build time** (`docker-compose.yml`'s `build.args`, consumed by the Dockerfile's `assets` stage), not read at container runtime — changing them requires a rebuild (Coolify's "Redeploy", not just "Restart").
4. After the first deploy, run `php artisan migrate --force` and `php artisan app:install` as a one-off command (Coolify's "Execute Command" on the `app` service) — deliberately **not** baked into container startup, since four containers booting in parallel racing a migration is worse than one manual/hook-triggered run.
5. Expose the `app` service's port 8080 behind Coolify's proxy on your domain; expose `reverb`'s port 8080 (mapped to `REVERB_PORT`, default 8081) behind a domain/port a browser can reach if the team inbox needs realtime updates — whatever you expose it as here is what `REVERB_PUBLIC_HOST`/`REVERB_PUBLIC_PORT`/`REVERB_PUBLIC_SCHEME` in step 3 must point at.

## Meta app configuration checklist

1. Create/select a Meta App at [developers.facebook.com](https://developers.facebook.com) and add the **WhatsApp** product.
2. Under WhatsApp → **Configuration**, set:
   - **Callback URL**: `{APP_URL}/api/webhooks/whatsapp`
   - **Verify token**: the value you enter as "Webhook verify token" during `app:install` for that account (or `WHATSAPP_WEBHOOK_VERIFY_TOKEN` in `.env`, used as a global fallback before any account exists).
3. Subscribe the app to the **`messages`** webhook field — this single field covers both inbound messages and outbound delivery/read/failure status updates in the current Graph API.
4. The access token used needs the `whatsapp_business_messaging` and `whatsapp_business_management` permissions.
5. Note the App Secret (Settings → Basic) — this is what's entered as "App secret" per account.
6. Add the phone number to the WhatsApp Business Account (WABA) and note its **phone number ID** and the **WABA ID** — both are required by `app:install`.

## Webhook / token runbook

- **Endpoint**: `GET`/`POST /api/webhooks/whatsapp` (`App\Http\Controllers\WhatsAppWebhookController`), registered in `routes/api.php` — no CSRF token required (it's under Laravel's `api` middleware group).
- **Verify-token resolution** (GET handshake): checked against `WHATSAPP_WEBHOOK_VERIFY_TOKEN` (global fallback, used for first-time setup) first, then against every active `WhatsAppAccount.webhook_verify_token`. A match returns `hub.challenge`; anything else returns 403.
- **Signature verification** (POST): the `X-Hub-Signature-256` header is an HMAC-SHA256 of the raw request body. It's checked (`App\Support\WhatsAppSignatureVerifier`) against the `app_secret` of the `WhatsAppAccount` resolved from the payload's `phone_number_id`, falling back to `WHATSAPP_APP_SECRET` if no account matches.
- **On invalid signature**: the request is logged to `whatsapp_webhook_logs` with `signature_valid=false` for forensic review, but no processing job is dispatched — and the endpoint still returns 200, so Meta won't retry-storm a permanently misconfigured secret.
- **On valid signature**: a `whatsapp_webhook_logs` row is written and `App\Jobs\ProcessWhatsAppWebhook` is dispatched onto the `webhooks` queue. It upserts `WhatsAppMessage` rows keyed by `wamid` (idempotent against Meta's redelivery-on-timeout behavior) and applies status updates (`sent`/`delivered`/`read`/`failed`) with a rank guard so an out-of-order status can't regress a message backwards. Processing failures are recorded on the log row's `processing_error` and surface as a normal failed job in Horizon.
- **Rotating credentials**: update the relevant `WhatsAppAccount` row's `access_token`/`app_secret`/`webhook_verify_token` (stored encrypted at rest) — no code change or redeploy needed.
