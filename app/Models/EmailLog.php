<?php

namespace App\Models;

use App\Enums\EmailLogStatus;
use App\Enums\EmailProvider;
use App\Enums\EmailTrigger;
use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailLog extends Model
{
    use BelongsToOwner, SoftDeletes;

    protected $fillable = [
        'store_id',
        'email_template_id',
        'gmail_account_id',
        'to_email',
        'from_email',
        'provider',
        'trigger',
        'subject',
        'body',
        'status',
        'scheduled_for',
        'sent_at',
        'error_message',
        'gmail_message_id',
        'attempt_count',
    ];

    protected function casts(): array
    {
        return [
            'status' => EmailLogStatus::class,
            'provider' => EmailProvider::class,
            'trigger' => EmailTrigger::class,
            'scheduled_for' => 'datetime',
            'sent_at' => 'datetime',
            'attempt_count' => 'integer',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    public function gmailAccount(): BelongsTo
    {
        return $this->belongsTo(GmailAccount::class);
    }
}
