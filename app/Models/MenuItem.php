<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItem extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'stock_qty' => 'integer',
            'reserved_qty' => 'integer',
            'is_available' => 'boolean',
        ];
    }

    public function availableStock(): ?int
    {
        if ($this->stock_qty === null) {
            return null;
        }

        return max(0, (int) $this->stock_qty - (int) ($this->reserved_qty ?? 0));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
