<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'items_snapshot' => 'array',
        'excluded_snapshot' => 'array',
        'is_preliminary' => 'boolean',
        'is_actual' => 'boolean',
        'total_kopecks' => 'integer',
        'version' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function filename(): string
    {
        return sprintf('invoice-%s-v%d.pdf', $this->number, $this->version);
    }
}
