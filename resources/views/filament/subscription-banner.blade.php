@php
    // Warns the company while it can still act: in trial, in the last 30 days, or in the grace days.
    $subscription = auth()->user()?->company?->subscription;
    $state = $subscription?->accessState();
    $days = $subscription?->remaining_days;
    $message = match (true) {
        ! $subscription, auth()->user()->isSuperAdmin() => null,
        $state === 'grace' => __('subscriptions.banner.grace', ['date' => $subscription->graceEndsAt()->format('d/m/Y')]),
        $state === 'trialing' => __('subscriptions.banner.trial', ['days' => $days, 'date' => $subscription->ends_at?->format('d/m/Y')]),
        $state === 'active' && $days !== null && $days <= 30 => __('subscriptions.banner.ending', ['days' => $days, 'date' => $subscription->ends_at->format('d/m/Y')]),
        default => null,
    };
@endphp
@if ($message)
    <div role="status" @class([
        'mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
        'border-danger-300 bg-danger-50 text-danger-800 dark:border-danger-500/40 dark:bg-danger-500/10 dark:text-danger-200' => $state === 'grace',
        'border-warning-300 bg-warning-50 text-warning-800 dark:border-warning-500/40 dark:bg-warning-500/10 dark:text-warning-200' => $state !== 'grace',
    ])>
        <span>{{ $message }}</span>
        <a href="{{ \App\Filament\Pages\CompanySubscriptionOverview::getUrl() }}" class="font-semibold underline underline-offset-2">{{ __('subscriptions.banner.details') }}</a>
    </div>
@endif
