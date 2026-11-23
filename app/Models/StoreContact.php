<?php

namespace App\Models;

use App\Enums\ContactType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreContact extends Model
{
    protected $fillable = [
        'store_id',
        'type',
        'name',
        'email',
    ];

    protected function casts(): array
    {
        return [
            'type' => ContactType::class,
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
