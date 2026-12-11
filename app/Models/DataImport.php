<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DataImport extends Model
{
    use BelongsToOwner, SoftDeletes;

    public const TYPES = [
        'stores' => 'Store',
        'commissions' => 'Hoa hồng',
        'payments' => 'Thanh toán',
        'google_ads' => 'Google Ads',
        'work_schedules' => 'Lịch làm việc',
    ];

    protected $fillable = ['type', 'filename', 'affected_records', 'changes', 'errors', 'user_id', 'restored_by', 'restored_at'];

    protected $hidden = ['changes'];

    protected function casts(): array
    {
        return [
            'affected_records' => 'integer',
            'changes' => 'encrypted:array',
            'errors' => 'array',
            'restored_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
