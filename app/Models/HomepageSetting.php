<?php

/**
 * HomepageSetting holds the public hero copy edited on the Filament Homepage page.
 * 1. current() reads the single record created by the homepage settings migration.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomepageSetting extends Model
{
    public $timestamps = false;

    protected $fillable = ['tagline', 'description', 'banner_badge', 'banner_copy', 'banner_path'];

    // The row exists before the first edit, so the public page only needs a read.
    public static function current(): self
    {
        return static::query()->findOrFail(1);
    }
}
