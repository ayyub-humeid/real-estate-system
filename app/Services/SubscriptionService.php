<?php

namespace App\Services;

use App\Models\{Company, Plan, Subscription, SubscriptionPayment, User};
use App\Filament\Pages\CompanySubscriptionOverview;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change to a company's subscription goes through here: the free trial, a
 * recorded payment (bank transfer, cash or card), reminders and expiry.
 */
class SubscriptionService
{
    public const METHODS = ['bank_transfer', 'cash', 'card', 'stripe_card', 'other'];

    /** A new company starts on the recommended plan's free trial, if that plan offers one. */
    public function startTrial(Company $company): ?Subscription
    {
        $plan = Plan::query()->where('is_active', true)->where('is_recommended', true)->where('trial_days', '>', 0)->first();

        if (! $plan || Subscription::query()->where('company_id', $company->id)->exists()) {
            return null;
        }

        return Subscription::create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'status' => 'trialing',
            'starts_at' => now(),
            'ends_at' => now()->addDays($plan->trial_days),
            'trial_ends_at' => now()->addDays($plan->trial_days),
        ]);
    }

    /**
     * Records a payment a platform admin received, and extends the subscription by the
     * months it covers.
     *
     * @param array{plan_id: int, months: int, amount: mixed, currency?: string, payment_method: string, transaction_reference?: ?string, notes?: ?string, paid_at?: mixed} $data
     */
    public function recordPayment(User $actor, Company $company, array $data): SubscriptionPayment
    {
        if (! $actor->isSuperAdmin()) {
            throw new AuthorizationException;
        }

        $plan = Plan::query()->find($data['plan_id'] ?? null);
        if (! $plan) {
            $this->invalid('plan_id', __('subscriptions.errors.plan_required'));
        }
        if (! in_array($data['payment_method'] ?? null, self::METHODS, true)) {
            $this->invalid('payment_method', __('subscriptions.errors.method_invalid'));
        }

        return $this->apply($company, $plan, $data + ['recorded_by' => $actor->id]);
    }

    /** A completed Stripe checkout. Safe to call twice for the same session: the second call changes nothing. */
    public function recordStripePayment(int $companyId, Plan $plan, float $amount, string $currency, string $reference): ?SubscriptionPayment
    {
        $company = Company::query()->find($companyId);
        if (! $company) {
            return null;
        }

        return $this->apply($company, $plan, [
            'months' => $plan->billing_cycle === 'yearly' ? 12 : 1,
            'amount' => $amount,
            'currency' => $currency,
            'payment_method' => 'stripe_card',
            'transaction_reference' => $reference,
        ]);
    }

    /** The end date a payment of $months would give, starting from today or the current end date, whichever is later. */
    public function extendedEnd(?Subscription $subscription, int $months): Carbon
    {
        $base = $subscription?->ends_at && $subscription->ends_at->isFuture() ? $subscription->ends_at->copy() : now();

        return $base->addMonthsNoOverflow($months);
    }

    /**
     * Daily: reminds company admins before the end date, and marks subscriptions whose
     * grace days are over as expired. Returns how many reminders were sent.
     */
    public function sync(): int
    {
        Subscription::query()
            ->whereIn('status', ['active', 'trialing'])
            ->where('ends_at', '<', now()->subDays((int) config('subscriptions.grace_days', 14)))
            ->update(['status' => 'expired']);

        $sent = 0;
        $latest = Subscription::query()->selectRaw('max(id)')->groupBy('company_id');
        $subscriptions = Subscription::query()
            ->with(['company', 'plan'])
            ->whereIn('id', $latest)
            ->whereIn('status', ['active', 'trialing'])
            ->whereNotNull('ends_at')
            ->get();

        foreach ($subscriptions as $subscription) {
            $stage = $this->dueStage($subscription);
            if ($stage === null || ($subscription->reminder_stage !== null && $stage >= $subscription->reminder_stage)) {
                continue;
            }

            $subscription->forceFill(['reminder_stage' => $stage])->save();
            $sent += $this->remind($subscription, $stage);
        }

        return $sent;
    }

    private function apply(Company $company, Plan $plan, array $data): SubscriptionPayment
    {
        $months = (int) ($data['months'] ?? 0);
        if ($months < 1 || $months > 60) {
            $this->invalid('months', __('subscriptions.errors.months_invalid'));
        }
        if (! is_numeric($data['amount'] ?? null) || (float) $data['amount'] < 0) {
            $this->invalid('amount', __('subscriptions.errors.amount_invalid'));
        }

        return DB::transaction(function () use ($company, $plan, $data, $months): SubscriptionPayment {
            Company::query()->lockForUpdate()->findOrFail($company->id);

            $reference = filled($data['transaction_reference'] ?? null) ? trim((string) $data['transaction_reference']) : null;
            if ($reference && $existing = SubscriptionPayment::query()
                ->where('transaction_reference', $reference)
                ->whereHas('subscription', fn ($query) => $query->where('company_id', $company->id))
                ->first()) {
                return $existing;
            }

            $subscription = Subscription::query()->where('company_id', $company->id)->latest('id')->lockForUpdate()->first();
            $endsAt = $this->extendedEnd($subscription, $months);

            $attributes = ['plan_id' => $plan->id, 'status' => 'active', 'ends_at' => $endsAt, 'canceled_at' => null, 'reminder_stage' => null];
            if ($subscription) {
                $subscription->update($attributes);
            } else {
                $subscription = Subscription::create($attributes + ['company_id' => $company->id, 'starts_at' => now()]);
            }

            return $subscription->payments()->create([
                'amount' => $data['amount'],
                'months' => $months,
                'currency' => strtoupper((string) ($data['currency'] ?? 'USD')),
                'payment_method' => $data['payment_method'],
                'status' => 'paid',
                'transaction_reference' => $reference,
                'notes' => $data['notes'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
                'recorded_by' => $data['recorded_by'] ?? null,
            ]);
        });
    }

    /** The reminder due today: the smallest of 30/7/1 days that has been reached, or 0 once it has ended. */
    private function dueStage(Subscription $subscription): ?int
    {
        if ($subscription->ends_at->isPast()) {
            return $subscription->isInGrace() ? 0 : null;
        }

        $days = (int) now()->startOfDay()->diffInDays($subscription->ends_at->copy()->startOfDay());
        $stages = collect(config('subscriptions.reminder_days', [30, 7, 1]))->sort()->values();

        return $stages->first(fn (int $stage): bool => $days <= $stage);
    }

    private function remind(Subscription $subscription, int $stage): int
    {
        $admins = User::query()
            ->where('company_id', $subscription->company_id)
            ->get()
            ->filter(fn (User $user): bool => $user->isCompanyAdmin());

        return app(WorkflowNotifier::class)->send(
            $admins,
            $stage === 0 ? 'notifications.subscription_in_grace' : 'notifications.subscription_expiring',
            [
                'plan' => $subscription->plan?->name,
                'date' => $subscription->ends_at->format('d/m/Y'),
                'days' => $stage,
                'grace_date' => $subscription->graceEndsAt()->format('d/m/Y'),
            ],
            CompanySubscriptionOverview::getUrl(),
        );
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
