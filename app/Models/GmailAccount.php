<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class GmailAccount extends Model
{
    protected $fillable = [
        'email',
        'name',
        'app_password',
        'is_default',
        'is_active',
        'last_error',
        'connected_at',
        'last_used_at',
        'ads_imap_last_uid',
    ];

    protected function casts(): array
    {
        return [
            'app_password' => 'encrypted',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'connected_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function markAsDefault(): void
    {
        DB::transaction(function (): void {
            static::query()->whereKeyNot($this->id)->update(['is_default' => false]);
            $this->forceFill(['is_default' => true, 'is_active' => true])->save();
        });
    }

    public static function defaultActive(): ?self
    {
        return static::query()
            ->where('is_active', true)
            ->whereNotNull('app_password')
            ->orderByDesc('is_default')
            ->orderByDesc('connected_at')
            ->first();
    }

    public static function normalizeAppPassword(string $password): string
    {
        return preg_replace('/\s+/', '', $password) ?? '';
    }
}
