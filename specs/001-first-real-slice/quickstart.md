# Quickstart: validate the first real slice

## Setup

```bash
composer install && npm install
php artisan migrate
php artisan db:seed --class=TaxonomySeeder
php artisan storage:link
```

Create an editor: `php artisan tinker` then `User::factory()->create(['email' => 'you@example.com', 'role' => 'admin'])`.

## 1. Queue a website

Sign in at `/admin`, open Websites, add `linear.app`. It shows as Queued.

## 2. Make a station token

Admin, Stations, New station. Copy the token shown once.

## 3. Run the station by hand

```bash
TOKEN=...; BASE=http://localhost/api/station
curl -s -X POST -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $BASE/next
curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F master=@desktop.png -F css_width=1440 -F density=2 $BASE/pages/1/masters/desktop
curl -s -X POST -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  --data @result.json $BASE/pages/1/result
curl -s -X POST -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $BASE/websites/1/finish
```

Or on the Mac mini, with `UIGARAGE_ROLE=station`, `STATION_SERVER_URL` and `STATION_TOKEN` set: `php artisan station:work --once`.

Expected: the page appears in Admin, Review queue.

## 4. Review and approve

Open the page, check the boxes on the master, change one type, hide one section, Approve. Expected: status Approved, then Published once Horizon runs `PublishPageJob` (or `php artisan queue:work --once`).

## 5. Public pages

- `/sections` and `/sections/{type}` show the published sections, watermarked.
- Open a card: the Section page shows image, tags, colors, links.
- `curl -s localhost/sections | grep -c '<img'` with SSR running (`php artisan inertia:start-ssr`) returns the card count, proving server rendering.

## 6. Checks

```bash
npm run check
php artisan test
```
