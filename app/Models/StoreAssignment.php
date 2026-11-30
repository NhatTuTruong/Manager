<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAssignee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreAssignment extends Model
{
    use BelongsToAssignee;

    protected $fillable = [
        'assignee_user_id',
        'store_id',
        'assigned_at',
        'handed_over_at',
        'is_active',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'date',
            'handed_over_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
