# Copy to AI payload contract (version 1)

> **2026-12-12:** the button is now "Copy prompt". This JSON is no longer copied as is: `resources/js/lib/section-prompt.ts` turns it into a plain-text prompt, and the image is copied in a second step from the toast. The payload shape below is unchanged.

Copied as `text/plain` next to the PNG image, and downloaded as `{website}-{page}-{section}.json` in the fallback.

```json
{
  "uigarage": "section",
  "version": 1,
  "website": {"name": "Acme", "domain": "acme.test", "industry": "Fintech"},
  "page": {"title": "Pricing", "type": "Pricing", "url": "https://acme.test/pricing"},
  "section": {
    "type": "Pricing table",
    "title": "Simple pricing",
    "description": "Three plans side by side with a monthly/yearly toggle.",
    "position": 4,
    "layout_notes": "...",
    "palette": ["#0B1F3A", "#FFFFFF", "#3B82F6"],
    "styles": ["Minimal"],
    "keywords": ["toggle", "three columns"],
    "structured_data": null
  },
  "source": "https://uigarage.test/sites/acme/pricing#pricing-table",
  "image": {"device": "desktop", "width": 1440, "height": 860}
}
```

Rules:

- `version` changes only when a field is removed or changes meaning. New optional fields do not bump it.
- Fields with no value are `null` (objects) or `[]` (lists), never missing.
- No storage paths, master paths, internal ids or review data.
- `source` is the absolute page URL with the section anchor.
