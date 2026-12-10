<?php

/**
 * Capture
 *
 * The current HD master image of one page on one device. The master is
 * private and is the source of truth: public crops are cut from it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes - fillable, hidden master path, casts
 * 2. Relations  - page()
 * 3. cssHeight() - page height in CSS px (device px / density)
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\Station\MasterUploadController - creates it
 */

namespace App\Models;

use App\Enums\Device;
use Carbon\CarbonImmutable;
use Database\Factories\CaptureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $page_id
 * @property Device $device
 * @property string $master_path
 * @property int $width
 * @property int $height
 * @property int $css_width
 * @property int $density
 * @property int $file_size
 * @property string|null $browser_version
 * @property CarbonImmutable $captured_at
 */
#[Fillable(['page_id', 'device', 'master_path', 'width', 'height', 'css_width', 'density', 'file_size', 'browser_version', 'captured_at'])]
#[Hidden(['master_path'])]
class Capture extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // master_path is hidden so it can never leak through toArray() or JSON,
    // even by accident in a public response.
    /** @use HasFactory<CaptureFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'device' => Device::class,
            'captured_at' => 'datetime',
        ];
    }

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    // ──────────────────────────────────────────────
    // 3. cssHeight()
    // ──────────────────────────────────────────────
    // Section boxes are stored in CSS px, so validation compares them with
    // this height, not with the raw image height.
    public function cssHeight(): int
    {
        return intdiv($this->height, max(1, $this->density));
    }
}
