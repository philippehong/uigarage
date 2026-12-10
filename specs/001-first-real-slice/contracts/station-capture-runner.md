# Station capture runner contract

The station worker (`php artisan station:work`) calls the capture script from the Mac mini prototype. The command is set in `config/uigarage.php` (`station.capture_command`, default `node station/capture.mjs`). JSON in on stdin, JSON out on stdout, exit code 0 when the run finished (even if some pages failed).

## Input

```json
{
  "website": {"id": 12, "domain": "linear.app", "name": "Linear"},
  "pages": [{"id": 40, "url": "https://linear.app/"}],
  "work_dir": "/Users/.../storage/app/station/12",
  "devices": ["desktop", "tablet", "mobile"],
  "max_pages": 8
}
```

`pages` holds what the server already knows. The script discovers more pages itself (up to `max_pages`).

## Output

```json
{
  "pages": [
    {
      "url": "https://linear.app/pricing",
      "status": "ok",
      "masters": {
        "desktop": {"path": "/abs/desktop.png", "css_width": 1440, "density": 2, "browser_version": "131.0.6778.33"}
      },
      "result": { "...": "the body of POST /pages/{page}/result, see station-api.md" }
    },
    {
      "url": "https://linear.app/careers",
      "status": "failed",
      "failure": {"step": "capture", "reason": "blocked", "message": "HTTP 403"}
    }
  ]
}
```

The worker registers each page URL, uploads the masters, posts the result or the failure, then calls finish. Exit code other than 0, or invalid JSON, marks every page of the run failed with the reason `timeout` and the script error as message.
