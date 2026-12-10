<?php

namespace App\Filament\Resources\SubscriptionResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only payment history. Payments are financial records: they are added only
 * through "Record payment" and never edited or deleted here.
 */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('subscriptions.payments.title');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('paid_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('paid_at')->label(__('subscriptions.record.paid_at'))->date('d/m/Y'),
                Tables\Columns\TextColumn::make('amount')->label(__('subscriptions.record.amount'))
                    ->formatStateUsing(fn ($state, $record): string => number_format((float) $state, 2).' '.$record->currency),
                Tables\Columns\TextColumn::make('months')->label(__('subscriptions.record.months'))->placeholder('—'),
                Tables\Columns\TextColumn::make('payment_method')->label(__('subscriptions.record.method'))
                    ->formatStateUsing(fn (?string $state): string => $state ? __('subscriptions.methods.'.$state) : '—'),
                Tables\Columns\TextColumn::make('transaction_reference')->label(__('subscriptions.record.reference'))->placeholder('—'),
                Tables\Columns\TextColumn::make('recordedBy.name')->label(__('subscriptions.payments.recorded_by'))->placeholder('—'),
                Tables\Columns\TextColumn::make('notes')->label(__('subscriptions.record.notes'))->limit(40)->placeholder('—'),
            ])
            ->emptyStateHeading(__('subscriptions.payments.empty'));
    }
}
