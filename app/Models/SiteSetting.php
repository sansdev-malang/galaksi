<?php

namespace App\Models;

use App\Services\Settings\SiteSettingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteSetting extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saved(fn () => SiteSettingService::forgetAllCaches());
        static::deleted(fn () => SiteSettingService::forgetAllCaches());
    }

    protected function casts(): array
    {
        return [
            'is_secret' => 'boolean',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
