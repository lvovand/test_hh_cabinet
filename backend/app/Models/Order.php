<?php

namespace App\Models;

use App\Enums\ItemStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Order extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'processing_status' => ProcessingStatus::class,
        'payment_status' => PaymentStatus::class,
        'status_before_cancel' => ProcessingStatus::class,
        'payment_before_cancel' => PaymentStatus::class,
        'paid_kopecks' => 'integer',
        'demo_scenario' => 'integer',
        'shipped_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->public_token ??= Str::random(32);
        });
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('position');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderByDesc('version');
    }

    public function actualInvoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->where('is_actual', true)->latestOfMany('version');
    }

    /** Итог по подобранным позициям, в копейках. */
    public function pricedTotalKopecks(): int
    {
        return (int) $this->items->where('status', ItemStatus::Matched)->sum('line_total_kopecks');
    }

    public function countByStatus(ItemStatus $status): int
    {
        return $this->items->where('status', $status)->count();
    }

    public function decisionCount(): int
    {
        return $this->items->filter(fn (OrderItem $i) => $i->status->needsDecision())->count();
    }

    public function buyerUrl(): string
    {
        return url('/o/'.$this->public_token);
    }
}
