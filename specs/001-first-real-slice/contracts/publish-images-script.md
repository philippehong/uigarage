# publish-images script contract

`node resources/node/publish-images.mjs` reads one JSON object on stdin and writes one JSON object on stdout. Exit code 0 on success, 1 on any failure with `{"error": "..."}` on stdout.

## Input

```json
{
  "master": "/tmp/ug-publish-41/desktop.png",
  "density": 2,
  "footer": "Found on UI Garage",
  "crops": [
    {
      "key": "12-desktop",
      "box": {"x": 0, "y": 720, "width": 1440, "height": 860},
      "outputs": [
        {"width": 480, "path": "/tmp/ug-publish-41/12-desktop-thumb.avif", "mark": "none"},
        {"width": 1440, "path": "/tmp/ug-publish-41/12-desktop-large.avif", "mark": "footer"}
      ]
    }
  ]
}
```

`box` is in CSS px. The script multiplies by `density` to cut device pixels, clamps to the image bounds, then resizes to `width` (never upscales past the crop width), and, when `mark` is `footer`, adds a dark bar below the image with the `footer` text (the returned height includes the bar). `mark: none` writes the crop as it is. AVIF quality 60 (changed 2026-12-11 from WebP 85). Outputs wider or taller than 16,383 px (with the bar) are scaled down to fit. (Changed in spec 004: no corner mark or tiled pattern any more.)

## Output

```json
{"outputs": [{"key": "12-desktop", "path": "/tmp/.../12-desktop-thumb.avif", "width": 480, "height": 287}]}
```
