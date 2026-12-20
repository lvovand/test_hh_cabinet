<?php

namespace App\Models;

use App\Enums\ItemStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'status' => ItemStatus::class,
        'previous_status' => ItemStatus::class,
        'quantity' => 'integer',
        'unit_price_kopecks' => 'integer',
        'line_total_kopecks' => 'integer',
        'is_analog' => 'boolean',
        'decided_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Сумма строки всегда считается на сервере: цена × количество.
        static::saving(function (OrderItem $item) {
            $item->line_total_kopecks = $item->unit_price_kopecks === null
                ? null
                : $item->unit_price_kopecks * $item->quantity;
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function hasOffer(): bool
    {
        return in_array($this->status, [ItemStatus::Matched, ItemStatus::AnalogOffered], true)
            && $this->unit_price_kopecks !== null;
    }
}
