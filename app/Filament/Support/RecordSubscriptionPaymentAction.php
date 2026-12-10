<?php

namespace App\Filament\Support;

use App\Models\{Company, Plan, Subscription};
use App\Services\SubscriptionService;
use Filament\Actions\MountableAction;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Platform admin records money a company paid (bank transfer for now) and the
 * subscription is extended by the months it covers.
 */
class RecordSubscriptionPaymentAction
{
    public static function configure(MountableAction $action): MountableAction
    {
        return $action
            ->label(__('subscriptions.record.action'))
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
            ->modalHeading(fn ($record): string => __('subscriptions.record.heading', ['company' => static::company($record)?->name]))
            ->modalSubmitActionLabel(__('subscriptions.record.submit'))
            ->modalWidth('2xl')
            ->fillForm(function ($record): array {
                $subscription = static::company($record)?->subscription;
                $plan = $subscription?->plan && ! $subscription->plan->is_custom ? $subscription->plan : Plan::query()->where('is_recommended', true)->first();

                return [
                    'plan_id' => $subscription?->plan_id ?? $plan?->id,
                    'months' => 12,
                    'amount' => ($subscription?->plan ?? $plan)?->priceForMonths(12),
                    'currency' => 'USD',
                    'payment_method' => 'bank_transfer',
                    'paid_at' => now()->toDateString(),
                ];
            })
            ->form([
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\Select::make('plan_id')
                        ->label(__('subscriptions.record.plan'))
                        ->options(fn (): array => Plan::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all())
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::fillAmount($get, $set)),
                    Forms\Components\TextInput::make('months')
                        ->label(__('subscriptions.record.months'))
                        ->numeric()->integer()->minValue(1)->maxValue(60)
                        ->required()
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::fillAmount($get, $set)),
                    Forms\Components\TextInput::make('amount')
                        ->label(__('subscriptions.record.amount'))
                        ->helperText(__('subscriptions.record.amount_help'))
                        ->numeric()->minValue(0)
                        ->required(),
                    Forms\Components\TextInput::make('currency')
                        ->label(__('subscriptions.record.currency'))
                        ->maxLength(3)
                        ->required(),
                    Forms\Components\Select::make('payment_method')
                        ->label(__('subscriptions.record.method'))
                        ->options(fn (): array => collect(SubscriptionService::METHODS)
                            ->reject(fn (string $method): bool => $method === 'stripe_card')
                            ->mapWithKeys(fn (string $method): array => [$method => __('subscriptions.methods.'.$method)])
                            ->all())
                        ->required(),
                    Forms\Components\DatePicker::make('paid_at')
                        ->label(__('subscriptions.record.paid_at'))
                        ->maxDate(now())
                        ->required(),
                    Forms\Components\TextInput::make('transaction_reference')
                        ->label(__('subscriptions.record.reference'))
                        ->helperText(__('subscriptions.record.reference_help'))
                        ->maxLength(255),
                    Forms\Components\Placeholder::make('new_end')
                        ->label(__('subscriptions.record.new_end'))
                        ->content(function (Get $get, $record): string {
                            $months = (int) $get('months');

                            return $months > 0
                                ? app(SubscriptionService::class)->extendedEnd(static::company($record)?->subscription, $months)->format('d/m/Y')
                                : '—';
                        }),
                    Forms\Components\Textarea::make('notes')
                        ->label(__('subscriptions.record.notes'))
                        ->rows(2)
                        ->columnSpanFull(),
                ]),
            ])
            ->action(function (array $data, $record, MountableAction $action): void {
                $company = static::company($record);

                try {
                    $payment = app(SubscriptionService::class)->recordPayment(auth()->user(), $company, $data);
                } catch (ValidationException $e) {
                    Notification::make()->danger()->persistent()
                        ->title(__('subscriptions.record.failed'))
                        ->body(collect($e->errors())->flatten()->implode(' '))
                        ->send();
                    $action->halt();
                } catch (AuthorizationException) {
                    Notification::make()->danger()->persistent()->title(__('subscriptions.record.unauthorized'))->send();
                    $action->halt();
                }

                Notification::make()->success()
                    ->title(__('subscriptions.record.done'))
                    ->body(__('subscriptions.record.done_body', [
                        'company' => $company->name,
                        'plan' => $payment->subscription->plan->name,
                        'date' => $payment->subscription->ends_at->format('d/m/Y'),
                    ]))
                    ->send();
            });
    }

    private static function company($record): ?Company
    {
        return $record instanceof Subscription ? $record->company : $record;
    }

    private static function fillAmount(Get $get, Set $set): void
    {
        $plan = Plan::query()->find($get('plan_id'));
        $months = (int) $get('months');

        if ($plan && $months > 0) {
            $set('amount', $plan->priceForMonths($months));
        }
    }
}
