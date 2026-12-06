<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAssignee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeReport extends Model
{
    use BelongsToAssignee, SoftDeletes;

    protected $fillable = [
        'assignee_user_id',
        'period_month',
        'stores_assigned',
        'stores_checked',
        'commissions_updated',
        'commissions_missing',
        'issues_found',
        'issues_resolved',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'stores_assigned' => 'integer',
            'stores_checked' => 'integer',
            'commissions_updated' => 'integer',
            'commissions_missing' => 'integer',
            'issues_found' => 'integer',
            'issues_resolved' => 'integer',
        ];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }
}
