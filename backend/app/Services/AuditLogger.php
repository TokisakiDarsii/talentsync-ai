<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class AuditLogger
{
    public function __construct(private readonly Request $request)
    {
    }

    /**
     * Writes one audit row. Never pass passwords, tokens or other secrets in $old or $new.
     * A failure to write is reported but never breaks the action being audited.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function record(string $action, ?User $user = null, ?Model $subject = null, array $old = [], array $new = []): ?AuditLog
    {
        try {
            return AuditLog::query()->create([
                'user_id' => $user?->id,
                'action' => $action,
                'auditable_type' => $subject?->getMorphClass(),
                'auditable_id' => $subject?->getKey(),
                'old_values' => $old ?: null,
                'new_values' => $new ?: null,
                'ip_address' => $this->request->ip(),
                'user_agent' => Str::limit((string) $this->request->userAgent(), 250, ''),
            ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}