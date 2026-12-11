# publish-images script contract

`node resources/node/publish-images.mjs` reads one JSON object on stdin and writes one JSON object on stdout. Exit code 0 on success, 1 on any failure with `{"error": "..."}` on stdout.

## Input

```json
{
  "master": "/tmp/ug-publish-41/desktop.png",
  "density": 2,
  "watermark": "UI Garage",
  "crops": [
    {
      "key": "12-desktop",
      "box": {"x": 0, "y": 720, "width": 1440, "height": 860},
      "outputs": [
        {"width": 480, "path": "/tmp/ug-publish-41/12-desktop-thumb.webp", "pattern": false},
        {"width": 1440, "path": "/tmp/ug-publish-41/12-desktop-large.webp", "pattern": true}
      ]
    }
  ]
}
```

`box` is in CSS px. The script multiplies by `density` to cut device pixels, clamps to the image bounds, then resizes to `width` (never upscales past the crop width), adds the corner mark unless the output has `"badge": false`, and adds the faint tiled pattern when `pattern` is true. WebP quality 85. Since spec 004 the app sends `badge: false, pattern: false` for every public image.

## Output

```json
{"outputs": [{"key": "12-desktop", "path": "/tmp/.../12-desktop-thumb.webp", "width": 480, "height": 287}]}
```
