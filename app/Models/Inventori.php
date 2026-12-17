<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventori extends Model
{
    protected $table = 'inventori';

    protected $fillable = [
        'name',
        'category',
        'stock',
        'capacity',
        'min_stock',
        'unit',
        'cost_per_unit',
    ];

    protected function casts(): array
    {
        return [
            'stock' => 'float',
            'capacity' => 'float',
            'min_stock' => 'float',
            'cost_per_unit' => 'integer',
        ];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoriMovement::class, 'inventori_id');
    }
}
