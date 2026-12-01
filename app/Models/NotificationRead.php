<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Database\Factories\NotificationReadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NotificationRead extends Model
{
    /** @use HasFactory<NotificationReadFactory> */
    use BelongsToOwner, HasFactory;

    public static function isPersonalToOwner(): bool
    {
        return true;
    }

    protected $fillable = [
        'fingerprint',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }
}
