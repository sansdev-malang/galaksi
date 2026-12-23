<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Runner extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function foodOrders(): HasMany
    {
        return $this->hasMany(FoodOrder::class);
    }

    public static function ensureForUser(int $eventId, User $user, ?string $zoneNote = null): self
    {
        $existing = self::where('user_id', $user->id)->first();
        if ($existing) {
            if ($user->phone && ! $existing->phone) {
                $existing->update(['phone' => $user->phone]);
            }

            return $existing;
        }

        $nextNumber = self::where('event_id', $eventId)->count() + 1;
        do {
            $code = 'RNR-'.str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);
            $nextNumber++;
        } while (self::where('event_id', $eventId)->where('code', $code)->exists());

        return self::create([
            'event_id' => $eventId,
            'user_id' => $user->id,
            'code' => $code,
            'phone' => $user->phone,
            'zone_note' => $zoneNote ?: 'Semua Area',
            'availability_status' => 'offline',
        ]);
    }
}
