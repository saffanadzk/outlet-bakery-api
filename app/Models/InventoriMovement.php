<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoriMovement extends Model
{
    protected $table = 'inventori_movement';

    protected $fillable = [
        'inventori_id',
        'user_id',
        'type',
        'qty',
        'stock_before',
        'stock_after',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'stock_before' => 'float',
            'stock_after' => 'float',
        ];
    }

    public function inventori(): BelongsTo
    {
        return $this->belongsTo(Inventori::class, 'inventori_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
