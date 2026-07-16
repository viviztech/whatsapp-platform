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

Not yet built (tracked in the project plan): WhatsApp Cloud API service + webhook ingestion, contacts/opt-out engine, templates, broadcast campaigns, team inbox, auto-replies, compliance engine, dashboard/reports. The Meta app configuration checklist and webhook/token runbook below will be filled in once the Cloud API module lands.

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

`app:install` is interactive (branding prompts, admin user, and — once Module 2 ships — WhatsApp Cloud API credential validation). It requires a real terminal (it uses Laravel Prompts); running it through a non-interactive pipe will hang.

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
2. Set the `.env` variables as Coolify environment variables for the stack (at minimum: `APP_KEY`, `DB_*`, `REDIS_*`, `AWS_*`/S3 vars, `MAIL_*`, `REVERB_*`). `DB_HOST`/`DB_PORT`/`REDIS_HOST`/`REDIS_PORT`/`QUEUE_CONNECTION`/`CACHE_STORE` are pinned inside `docker-compose.yml` itself (they must point at the `mysql`/`redis` service names, not `127.0.0.1` as in local dev) — don't override them per-client. **`DB_PASSWORD` must be non-empty and `DB_USERNAME` must not be `root`** — the official `mysql` image's entrypoint rejects `MYSQL_USER=root` (root is already managed separately via `MYSQL_ROOT_PASSWORD`), unlike the blank-password root setup this repo's `.env.example` uses for bare-metal local dev.
3. After the first deploy, run `php artisan migrate --force` and `php artisan app:install` as a one-off command (Coolify's "Execute Command" on the `app` service) — deliberately **not** baked into container startup, since four containers booting in parallel racing a migration is worse than one manual/hook-triggered run.
4. Expose the `app` service's port 8080 behind Coolify's proxy on your domain; expose `reverb`'s port 8080 (mapped to `REVERB_PORT`, default 8081) if the team inbox needs realtime updates from outside the cluster.

## Meta app configuration checklist

_To be completed alongside Module 2 (Cloud API service + webhook ingestion)._

## Webhook / token runbook

_To be completed alongside Module 2 (Cloud API service + webhook ingestion)._
