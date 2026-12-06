<?php

namespace App\Models;

use App\Enums\ContactType;
use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StoreContact extends Model
{
    use BelongsToOwner, SoftDeletes;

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
