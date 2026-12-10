# UI Garage

A library of real website UI, split into sections and tagged, with public SEO
pages for every website, page and section, and MCP access for Pro members.

## Stack

Laravel 13, Inertia 3, React 19, TypeScript, Tailwind 4, Filament 5 (admin),
Pennant (release flags), Cashier (Pro billing), laravel/mcp + Passport (MCP),
Horizon (queues), Sail (local), Forge + Hetzner (hosting).

## First run

```bash
cp .env.example .env
composer install
php artisan key:generate
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate
npm install
npm run dev
```

- Site: http://localhost
- Admin: http://localhost/admin (Editor or Admin role, verified email)
- Mail: http://localhost:8025
- Screenshot storage (MinIO): http://localhost:8900, create a bucket named `uigarage`

### Try it with demo data

No Mac mini needed. This adds 4 fake websites: 3 published, 1 waiting in the review queue.

```bash
./vendor/bin/sail artisan db:seed        # category lists (section types, industries...)
./vendor/bin/sail artisan storage:link   # serves the public section images
./vendor/bin/sail artisan demo:seed      # demo websites and a demo admin
```

Log in at http://localhost/login with `demo-admin@example.test` / `password`. Then:

- http://localhost/admin: approve Initech in the review queue (Horizon must be running, Sail starts it)
- http://localhost/sections: the public Hub, with filters
- Click any card for its section page

`demo:seed` only runs when `APP_ENV=local` and skips websites that already exist.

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
