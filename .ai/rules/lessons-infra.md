<!-- rule-meta
description: Lessons learned for Docker, Sail, Forge, Hetzner and the Mac mini station. Check this file first when debugging.
alwaysApply: true
-->

# Lessons Learned: Docker, Sail, Forge, Hetzner and the Mac mini station

> **PURPOSE:** This is a living knowledge base. Every solved bug, gotcha, or workaround in this domain gets logged here so we never re-solve the same issue. Check this file FIRST when debugging.

---

## How to Use

Before debugging, search this file for keywords from the error message or symptom.
After fixing, add a new entry using the format below.

### Entry Format

### [Short descriptive title]
- **Problem:** [Exact error message or symptom — be specific]
- **Root Cause:** [Why it happened]
- **Fix:** [What was changed]
- **Files Affected:** [File paths]
- **Date:** [YYYY-MM-DD]

---

## Entries

### CI fails at "Setup Application": getaddrinfo for mysql failed
- **Problem:** GitHub Actions failed before any check ran: `SQLSTATE[HY000] [2002] php_network_getaddresses: getaddrinfo for mysql failed` during `php artisan migrate --force`.
- **Root Cause:** `composer setup` copies `.env.example`, which points at the Sail `mysql` host. That host only exists inside Docker.
- **Fix:** Set `DB_CONNECTION: sqlite` as env on the Setup Application step. `migrate --force` creates `database/database.sqlite`. Tests still use in-memory SQLite from `phpunit.xml`.
- **Files Affected:** `.github/workflows/tests.yml`
- **Date:** 2026-12-10

### Composer install in a Claude cloud session: dist zips return 403
- **Problem:** `composer install` failed downloading package zips from api.github.com with HTTP 403.
- **Root Cause:** The cloud proxy blocks GitHub's zipball API, but plain git clones work.
- **Fix:** `composer install --prefer-source`. Also `apt-get install -y php8.3-bcmath` first. `phpstan/phpstan` has no source repo: fetch its locked commit with git, `git archive --format=zip` it to `/tmp/phpstan.zip`, point the lock's dist url there for the install, then restore `composer.lock`.
- **Files Affected:** none (environment only)
- **Date:** 2026-12-10

### `sail up` fails: pull access denied for minio/minio
- **Problem:** `./vendor/bin/sail up -d` stopped with `minio Error pull access denied for minio/minio, repository does not exist or may require 'docker login'`. Nothing started.
- **Root Cause:** MinIO stopped publishing its free image. `minio/minio` no longer exists on Docker Hub, and `quay.io/minio/minio` answers 401. `laravel.test` depended on the `minio` service, so the whole stack failed.
- **Fix:** Removed MinIO from `docker-compose.yml` and set `FILESYSTEM_DISK=local`. Nothing used S3 yet: masters and public images use local disks. Add object storage back when production storage is chosen. Community forks (`pgsty/minio`) exist but were not adopted.
- **Files Affected:** `docker-compose.yml`, `.env.example`, `README.md`
- **Date:** 2026-12-10

### Approved pages never publish: jobs wait on the `publish` queue
- **Problem:** After approving pages (Approve button or `demo:seed`), `/sections` showed 0 sections. Three `PublishPageJob`s sat in Redis on the `publish` queue.
- **Root Cause:** `PublishPageJob` calls `onQueue('publish')`, but the Horizon supervisor in `config/horizon.php` only listened to `['default']`. Tests use the sync queue, so they never noticed.
- **Fix:** Supervisor queues are now `['default', 'publish']`. `HorizonQueuesTest` scans `app/` for `onQueue('...')` and fails if a named queue has no supervisor. To drain stuck jobs once: `sail artisan queue:work redis --queue=publish --stop-when-empty`.
- **Files Affected:** `config/horizon.php`, `app/Jobs/PublishPageJob.php`, `tests/Feature/HorizonQueuesTest.php`
- **Date:** 2026-12-10

### First setup: every page 500s with "Vite manifest not found" after key:generate
- **Problem:** Right after `sail artisan key:generate`, every page returned 500 `Vite manifest not found`, and the vite container log showed `Port 5190 is already in use`.
- **Root Cause:** Writing `APP_KEY` changes `.env`. Vite watches `.env`, restarts itself inside the container, finds its own port still held, exits, and deletes `public/hot`. Laravel then looks for a production manifest that does not exist.
- **Fix:** Run `key:generate` before `sail restart vite` (README order changed). If it happens anyway, `sail restart vite` again.
- **Files Affected:** `README.md`
- **Date:** 2026-12-10

