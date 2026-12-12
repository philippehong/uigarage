# Quickstart: run the capture station on a Mac

The station runs on the Mac itself (not inside Sail), because it drives a real Chromium.

## 1. One-time setup

```bash
npm ci
npx playwright install chromium
```

On the Mac mini, run `npm ci` on the Mac itself, so `sharp` gets its macOS build.

On a dev Mac where `node_modules` was installed inside Sail (Linux), the script fails with `Could not load the "sharp" module using the darwin-arm64 runtime`. Add the macOS build next to the Linux one, without touching `package.json` or the lock file (this is what was used on 2026-12-11):

```bash
V=$(node -p "require('./node_modules/sharp/package.json').optionalDependencies['@img/sharp-darwin-arm64']")
L=$(node -p "require('./node_modules/sharp/package.json').optionalDependencies['@img/sharp-libvips-darwin-arm64']")
mkdir -p /tmp/sharp-mac && (cd /tmp/sharp-mac && npm init -y >/dev/null && npm install @img/sharp-darwin-arm64@$V @img/sharp-libvips-darwin-arm64@$L)
cp -R /tmp/sharp-mac/node_modules/@img/sharp-darwin-arm64 /tmp/sharp-mac/node_modules/@img/sharp-libvips-darwin-arm64 node_modules/@img/
```

## 2. Get a station token

In `/admin`, open **Stations** and create a token. It is shown once.

## 3. Run

```bash
UIGARAGE_ROLE=station \
STATION_SERVER_URL=http://localhost:8090 \
STATION_TOKEN=ugs_... \
php artisan station:work --once
```

`--once` takes one website and stops. Without it the worker keeps polling. Masters are written to `storage/app/station/{website_id}/`.

## 4. Try the script alone

```bash
echo '{"website":{"id":1,"domain":"stripe.com","name":"Stripe"},"pages":[{"id":1,"url":"https://stripe.com/"}],"work_dir":"/tmp/cap","devices":["desktop","tablet","mobile"],"max_pages":1}' \
  | node station/capture.mjs > /tmp/cap.json
```

Progress goes to the terminal (stderr), the result to `/tmp/cap.json`.

## 5. More than one station

To add a second machine (for example one run by Codex), see `docs/second-station.md`.
