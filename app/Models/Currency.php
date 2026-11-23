<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $fillable = [
        'code',
        'name',
        'symbol',
        'usd_rate',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'usd_rate' => 'decimal:8',
            'is_active' => 'boolean',
        ];
    }
}
