# UI Garage

A library of real website UI, split into sections and tagged, with public SEO
pages for every website, page and section, and MCP access for Pro members.

## Stack

Laravel 13, Inertia 3, React 19, TypeScript, Tailwind 4, Filament 5 (admin),
Pennant (release flags), Cashier (Pro billing), laravel/mcp + Passport (MCP),
Horizon (queues), Sail (local), Forge + Hetzner (hosting).

## First run

Needs Docker Desktop only. No PHP or Composer on the Mac.

```bash
cp .env.example .env
docker run --rm -v "$(pwd)":/var/www/html -w /var/www/html laravelsail/php84-composer:latest composer install --ignore-platform-reqs
./vendor/bin/sail up -d                  # starts the app, MySQL, Redis, Horizon, scheduler, Vite...
./vendor/bin/sail npm install
./vendor/bin/sail artisan key:generate   # before restarting Vite: writing .env makes Vite restart itself
./vendor/bin/sail restart vite           # Vite waits for node_modules, so start it again once
./vendor/bin/sail artisan migrate
```

Ports are moved off the defaults (see `.env.example`), so this runs next to another Sail project such as Cromojo.

- Site: http://localhost:8090
- Admin: http://localhost:8090/admin (Editor or Admin role, verified email)
- Mail: http://localhost:8091
- Screenshots: local disks (`storage/app/masters` private, `storage/app/public` public). No S3 needed locally.

### Try it with demo data

No Mac mini needed. This adds 4 fake websites: 3 published, 1 waiting in the review queue.

```bash
./vendor/bin/sail artisan db:seed        # category lists (section types, industries...)
./vendor/bin/sail artisan storage:link   # serves the public section images
./vendor/bin/sail artisan demo:seed      # demo websites and a demo admin
```

Log in at http://localhost:8090/login with `demo-admin@example.test` / `password`. Then:

- http://localhost:8090/admin: approve Initech in the review queue (Horizon must be running, Sail starts it)
- http://localhost:8090/pages: every published page, with filters
- Click a card for the page view: full screenshot, outlined sections and a "Copy to AI" button per section
- http://localhost:8090/sites/{website}: all pages of one website

Pages published before page tiles existed have no full-page image yet. Build them once:

```bash
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan pages:rebuild-images            # all published pages
./vendor/bin/sail artisan pages:rebuild-images --page=12  # one page
```

`demo:seed` only runs when `APP_ENV=local` and skips websites that already exist.

### After pulling spec 004 (review feedback)

```bash
./vendor/bin/sail artisan migrate                           # section rejection columns
./vendor/bin/sail artisan db:seed --class=TaxonomySeeder    # adds the new styles (safe to re-run)
./vendor/bin/sail artisan pages:rebuild-images              # clean images: no tiled watermark, no badge
```

### Review lessons

In the review screen, set a "Reject reason" on any section that is wrong. The page can still be approved; that section is never published. Then:

```bash
./vendor/bin/sail artisan review:lessons            # writes storage/app/review-lessons.md
./vendor/bin/sail artisan review:lessons --days=7   # last week only
```

Hand the report to Claude: it turns repeat mistakes into lessons in `.ai/rules/lessons-apis.md` and fixes `station/capture.mjs`.

Promote yourself to admin after signing up:

```bash
./vendor/bin/sail artisan tinker --execute="App\Models\User::where('email', 'you@example.com')->update(['role' => 'admin']);"
```

## Where things are

| What | Where |
|---|---|
| Rules for people and AI agents | `.ai/rules/` (synced into `CLAUDE.md`, `AGENTS.md`, `.cursor/rules/`) |
| Design system | `DESIGN.md`, tokens in `resources/css/app.css` |
| Feature specs | `specs/` (Spec Kit, constitution in `.specify/memory/`) |
| Admin panel | `app/Providers/Filament/AdminPanelProvider.php`, `app/Filament/` |

After editing a rule in `.ai/rules/`, run `./scripts/sync-ai-rules.sh`.

## Still to do after the first `composer install`

- `php artisan vendor:publish --tag=pennant-migrations` and `--tag=cashier-migrations`, then migrate.
- `php artisan horizon:install`, `php artisan passport:install`, `php artisan filament:assets`.
- `php artisan chisel` (or `install:features`) to keep or drop the starter's 2FA and passkey screens.
- `npm run build` and `npm run types:check` to confirm the front end.
