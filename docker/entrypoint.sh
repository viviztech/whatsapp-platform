#!/bin/sh
set -e

# Idempotent — safe to run on every container boot across all services
# (app, horizon, reverb, scheduler) sharing this image.
php artisan storage:link --force > /dev/null 2>&1 || true

exec "$@"
