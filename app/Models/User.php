<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'is_active',
        'buyer_account_type',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        $current = $this->role?->value ?? (string) $this->role;

        foreach ($roles as $r) {
            $val = $r instanceof UserRole ? $r->value : $r;
            if ($current === $val) {
                return true;
            }
        }

        return false;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(UserRole::SUPER_ADMIN, UserRole::ADMIN);
    }

    public function tenant(): HasOne
    {
        return $this->hasOne(Tenant::class);
    }

    public function runner(): HasOne
    {
        return $this->hasOne(Runner::class);
    }

    public function supervisedHubs(): HasMany
    {
        return $this->hasMany(Hub::class, 'pic_user_id');
    }

    public function activeTenant(?int $eventId = null): ?Tenant
    {
        $eventId ??= Event::where('is_active', true)->value('id');
        if ($eventId) {
            $tenant = Tenant::where('user_id', $this->id)->where('event_id', $eventId)->first();
            if ($tenant) {
                return $tenant;
            }
        }

        return Tenant::where('user_id', $this->id)->latest('id')->first();
    }

    public function families(): BelongsToMany
    {
        return $this->belongsToMany(Family::class, 'family_user')
            ->withPivot(['relationship_label', 'linked_at'])
            ->withTimestamps();
    }

    public function linkedFamilyForEvent(?int $eventId = null): ?Family
    {
        $eventId ??= Event::where('is_active', true)->value('id');
        if (! $eventId) {
            return null;
        }

        return $this->families()
            ->where('families.event_id', $eventId)
            ->where('families.is_active', true)
            ->first();
    }
}
