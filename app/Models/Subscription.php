<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Subscription extends Model
{
    use \App\Models\Concerns\PreventsDeletionWithHistory;

    protected function deletionChecks(): array
    {
        return [
            'subscription_payments' => fn (): bool => \Illuminate\Support\Facades\DB::table('subscription_payments')->where('subscription_id', $this->id)->exists(),
        ];
    }

    protected $fillable = [
        'company_id',
        'plan_id',
        'status',
        'starts_at',
        'ends_at',
        'trial_ends_at',
        'canceled_at',
        'reminder_stage',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'trial_ends_at' => 'datetime',
        'canceled_at' => 'datetime',
        'reminder_stage' => 'integer',
    ];

    public function company(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /** Paid for (or in trial) and not past its end date. */
    public function isActive(): bool
    {
        return $this->isCurrentStatus() && ! $this->isExpired();
    }

    public function isExpired(): bool
    {
        return $this->ends_at && $this->ends_at->isPast();
    }

    /** Ended, but still inside the grace days: the company keeps working, with a warning. */
    public function isInGrace(): bool
    {
        return $this->isCurrentStatus() && $this->isExpired() && $this->graceEndsAt()?->isFuture();
    }

    /** Whether the company may use the system now: active, in trial, or in grace. */
    public function grantsAccess(): bool
    {
        return $this->isActive() || $this->isInGrace();
    }

    public function graceEndsAt(): ?Carbon
    {
        return $this->ends_at?->copy()->addDays((int) config('subscriptions.grace_days', 14));
    }

    /** trialing, active, grace or expired: how the subscription stands today, in one word. */
    public function accessState(): string
    {
        return match (true) {
            $this->isActive() && $this->status === 'trialing' => 'trialing',
            $this->isActive() => 'active',
            $this->isInGrace() => 'grace',
            $this->status === 'canceled' => 'canceled',
            default => 'expired',
        };
    }

    /**
     * Returns the number of days remaining until the subscription expires.
     * Returns null if no end date is set (unlimited / lifetime).
     * Returns 0 if already expired.
     */
    public function getRemainingDaysAttribute(): ?int
    {
        if (! $this->ends_at) {
            return null;
        }

        if ($this->ends_at->isPast()) {
            return 0;
        }

        return (int) now()->startOfDay()->diffInDays($this->ends_at->copy()->startOfDay());
    }

    private function isCurrentStatus(): bool
    {
        return in_array($this->status, ['active', 'trialing'], true);
    }
}
