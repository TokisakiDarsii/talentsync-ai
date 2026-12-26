<?php

namespace App\Models;

use App\Enums\EmailStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailLog extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'to_email', 'mailable', 'subject', 'status', 'attempts', 'error', 'notification_id', 'sent_at'];

    protected function casts(): array
    {
        return ['status' => EmailStatus::class, 'sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}