# Station API additions

`POST /api/station/pages/{page}/result` (existing). New optional fields; an older station that omits them still passes.

```json
{
  "fonts": [
    {
      "family": "Inter",
      "raw_family": "__Inter_a1b2c3",
      "role": "body",
      "weights": [400, 500, 600],
      "uses": 142,
      "source": "google",
      "file_host": "fonts.gstatic.com",
      "uncertain": false
    }
  ],
  "sections": [
    { "...": "existing fields", "structured_data": { "text": "Start your free trial ..." } }
  ]
}
```

Validation: `fonts` max 20; `family` string max 120; `role` in heading, body, button, code, other; `weights.*` integer 1-1000; `uses` integer min 0; `source` in the R2 list; `file_host` max 255; `structured_data.text` string max 5,000.
