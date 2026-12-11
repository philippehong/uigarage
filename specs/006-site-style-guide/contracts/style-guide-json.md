# Style guide JSON (version 1)

Stored in `website_style_guides.data`. Also the `tokens.json` source and, later, the MCP payload.

```json
{
  "version": 1,
  "website": { "name": "Stripe", "domain": "stripe.com", "url": "https://uigarage.net/sites/stripe" },
  "built_from": { "pages": 8, "sections": 61, "styled_pages": 6, "styled_sections": 48 },
  "summary": "Stripe uses Söhne for headings and body text on a white surface, with a purple brand colour (#635BFF) and pill buttons.",
  "fonts": [
    { "name": "Söhne", "slug": "sohne", "source": "self_hosted", "roles": ["heading", "body"], "weights": [400, 500] }
  ],
  "type_scale": [
    { "role": "h1", "font": "Söhne", "size": 56, "weight": 500, "line_height": 1.07, "letter_spacing": -0.02, "case": null, "specimen": "https://…/style-guide/h1.avif", "sample": "Financial infrastructure to grow your revenue" }
  ],
  "colors": {
    "brand": [{ "hex": "#635BFF", "share": 0.06, "bucket": "violet-medium" }],
    "text": [], "surface": [], "border": [], "accent": []
  },
  "spacing": { "base": 4, "steps": [4, 8, 12, 16, 24, 32, 48, 64] },
  "radius": [{ "value": 999, "label": "pill", "uses": 40 }, { "value": 8, "uses": 22 }],
  "shadows": [{ "value": "0 2px 5px #3c425714", "uses": 9 }],
  "buttons": [
    { "variant": "filled", "background": "#635BFF", "color": "#FFFFFF", "radius": 999, "padding": [8, 16], "font_size": 15, "font_weight": 500 }
  ]
}
```

`styled_pages` / `styled_sections` count only sections with a layout tree (captured after the station recorded styles). Older guides lack them: read them as equal to `pages` / `sections`.

Rules: no storage paths (specimens are public URLs), no font file URLs, no `file_host`. Any shape change bumps `version`.
