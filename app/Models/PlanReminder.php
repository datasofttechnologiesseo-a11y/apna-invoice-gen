<?php

namespace App\Models;

use App\Mail\PlanMail;
use App\Services\PlanService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Mail;

/** A subscription reminder email: sent by itself each morning, or by an admin. */
class PlanReminder extends Model
{
    private const LABELS = [
        'ending' => 'Subscription ending', 'ended' => 'Subscription ended',
        'early_ending' => 'Early access ending', 'early_over' => 'Early access ended',
        'used_up' => 'Included invoices used', 'notice' => 'New pricing',
    ];

    protected $fillable = ['user_id', 'kind', 'sent', 'sent_by'];

    protected $casts = ['sent' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->kind] ?? $this->kind;
    }

    /** Which reminder fits the account today. */
    public static function kindFor(User $user): string
    {
        return match (true) {
            $user->plan_ends_on !== null => $user->plan_ends_on->lt(now()->startOfDay()) ? 'ended' : 'ending',
            PlanService::earlyUntil($user) === null => 'used_up',
            default => now()->toDateString() > config('billing.early_until') ? 'early_over' : 'early_ending',
        };
    }

    /** Email it and note it, whether it went out or not. */
    public static function deliver(User $user, string $kind, ?User $by = null): bool
    {
        try {
            Mail::to($user->email)->send(match ($kind) {
                'notice' => PlanMail::introduced($user),
                'ending' => PlanMail::endingSoon($user),
                'ended' => PlanMail::ended($user),
                'early_ending' => PlanMail::earlyEnding($user),
                'early_over' => PlanMail::earlyOver($user),
                'used_up' => PlanMail::usedUp($user),
            });
            $sent = true;
        } catch (\Throwable $e) {
            report($e);
            $sent = false;
        }
        self::create(['user_id' => $user->id, 'kind' => $kind, 'sent' => $sent, 'sent_by' => $by?->id]);

        return $sent;
    }
}
