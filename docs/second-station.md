# Run a second capture station (for example with Codex)

<!--
Table of Contents:
1. How two stations share the work  - why they never take the same website
2. Before you start                  - what Philippe does on the server Mac
3. Set up the new machine             - install, .env, connection check
4. Run it                             - one website at a time
5. Prompt for Codex                   - paste this into Codex on the new machine
6. Troubleshooting

Related: specs/003-capture-station/quickstart.md (station basics),
app/Services/Station/StationClaimer.php (the claim), config/uigarage.php "station".
-->

## 1. How two stations share the work

Every station asks the server for work with `POST /api/station/next`. The server hands out the oldest queued website and marks it as claimed by that station, inside a locked transaction. So:

- Two stations asking at the same moment get two different websites.
- A station can only send pages, masters and "finish" for a website it claimed. Anything else gets 409.
- If a station dies mid-capture, its website goes back in the queue after `STATION_CLAIM_TIMEOUT_MINUTES` (120 by default). A capture is killed after `STATION_CAPTURE_TIMEOUT` (110 minutes), so a live station never loses its website.

Each station has its own token, so the admin shows which station took which website and when it was last seen.

## 2. Before you start (on the server Mac)

1. In `/admin`, open **Stations**, create a station named after the machine (for example "Codex PC") and copy the token. It is shown once.
2. Find the server Mac's address on your network: `ipconfig getifaddr en0` (Wi-Fi). The station will use `http://THAT-IP:8090`.
3. Both machines must be on the same network. If they are not, put both on Tailscale and use the Tailscale address instead.
4. If macOS asks whether Docker may accept incoming connections, click Allow.

## 3. Set up the new machine

Needs: git, PHP 8.3+ with Composer, Node 22, Google Chrome. Codex CLI signed in (`codex login`) if the station should run the AI steps.

```bash
git clone https://github.com/philippehong/uigarage.git
cd uigarage
composer install
npm ci
npx playwright install chromium   # fallback browser; Google Chrome is used when installed
cp .env.example .env
php artisan key:generate
```

Then set these lines in `.env` (the station needs no database, Redis or Docker):

```dotenv
UIGARAGE_ROLE=station
STATION_SERVER_URL=http://SERVER-MAC-IP:8090
STATION_TOKEN=ugs_...
STATION_AI_DRIVER=codex-cli
DB_CONNECTION=sqlite
CACHE_STORE=file
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
```

Check the connection without taking any work:

```bash
curl -s -o /dev/null -w "%{http_code}\n" http://SERVER-MAC-IP:8090/up   # expect 200
```

## 4. Run it

Captures go one website at a time, and Philippe reviews each site before the next one. So for now, always run with `--once`, and only when Philippe says to:

```bash
php artisan station:work --once
```

It takes one website, captures it, uploads the results, runs the AI steps with Codex, and stops. Without `--once` it keeps taking websites until the queue is empty, so do not run that until Philippe lifts the one-at-a-time rule.

To update the station later: `git pull && composer install && npm ci`.

## 5. Prompt for Codex

Paste this into Codex on the new machine. Fill in the two values first.

```text
Set up a UI Garage capture station on this machine. Do not capture anything yet.

Server URL: http://SERVER-MAC-IP:8090
Station token: ugs_PASTE_TOKEN_HERE

1. Clone https://github.com/philippehong/uigarage into ~/Projects/uigarage (or git pull if it is there).
2. Follow docs/second-station.md sections 3 and 4 exactly. Install what is missing (PHP 8.3+, Composer, Node 22, Google Chrome) and tell me before you install anything system-wide.
3. Put the server URL and token in .env with STATION_AI_DRIVER=codex-cli. Never commit .env or print the token.
4. Check: curl the server's /up (must be 200), `php artisan about` runs, `node -e "require('sharp'); require('playwright')"` works, `codex --version` works.
5. Stop there and report what you installed and the check results.
6. Only when I say "capture one", run `php artisan station:work --once`, then report the website, how many pages it sent, and any errors. Never run station:work without --once.
Do not change any code in the repo.
```

## 6. Troubleshooting

| Symptom | Fix |
|---|---|
| `curl .../up` times out | Wrong IP, different network, or the Mac firewall blocks Docker. See section 2. |
| `401 Unauthenticated` | Token wrong or revoked. Create a new one in /admin > Stations. |
| `409 This website is not claimed by this station` | Another station took over after a timeout. Nothing to do; the work is not lost. |
| `Could not load the "sharp" module` | Run `npm ci` on this machine itself, not in Docker. |
| AI steps say "codex failed" | Run `codex login`, then `codex exec "say hi"` to check it works. The captures are already saved; only the AI suggestions are skipped. |
