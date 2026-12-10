<?php

namespace App\Filament\Support;

use App\Filament\Resources\{ContractResource, UnitReservationResource};
use App\Models\{Contract, Unit, UnitReservation};
use App\Services\QuickRentService;
use Filament\Actions\MountableAction;
use Illuminate\Support\Collection;

/** One timeline of everything that happened to a unit: contracts, reservations and status changes. */
class UnitHistoryAction
{
    /** @template T of MountableAction @param T $action @return T */
    public static function configure(MountableAction $action): MountableAction
    {
        return $action
            ->label(__('unit_history.action'))
            ->icon('heroicon-o-clock')
            ->color('gray')
            ->modalHeading(fn (Unit $record): string => __('unit_history.heading', ['unit' => $record->displayName()]))
            ->modalWidth('2xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('unit_history.close'))
            ->modalContent(fn (Unit $record) => view('filament.modals.unit-history', [
                'blocker' => app(QuickRentService::class)->blocker($record),
                'events' => self::events($record),
            ]));
    }

    /** Newest first. Contracts and reservations appear only to people allowed to list them. */
    private static function events(Unit $unit): Collection
    {
        $user = auth()->user();
        $events = collect();

        if ($user->can('viewAny', Contract::class)) {
            $contracts = Contract::withoutGlobalScopes()->where('unit_id', $unit->id)->with(['versions.parties'])->get();
            foreach ($contracts as $contract) {
                $version = $contract->versions->sortByDesc('version_number')->first();
                $customer = $version?->parties->first(fn ($party): bool => in_array($party->role, ['tenant', 'buyer'], true));
                $events->push([
                    'at' => $contract->created_at,
                    'title' => __('unit_history.contract', ['type' => $contract->contract_type->getLabel(), 'number' => $contract->contract_number]),
                    'status' => $contract->status->getLabel(),
                    'detail' => collect([
                        $customer?->snapshot['name'] ?? null,
                        $version?->start_date ? $version->start_date->format('d/m/Y').($version->end_date ? ' – '.$version->end_date->format('d/m/Y') : '') : null,
                    ])->filter()->implode(' · '),
                    'url' => $user->can('view', $contract) ? ContractResource::getUrl('view', ['record' => $contract]) : null,
                ]);
            }
        }

        if ($user->can('viewAny', UnitReservation::class)) {
            $reservations = UnitReservation::withoutGlobalScopes()->where('unit_id', $unit->id)->with('customer')->get();
            foreach ($reservations as $reservation) {
                $events->push([
                    'at' => $reservation->created_at,
                    'title' => __('unit_history.reservation', ['number' => $reservation->reservation_number]),
                    'status' => $reservation->status->getLabel(),
                    'detail' => collect([
                        $reservation->customer?->name,
                        $reservation->valid_until ? __('unit_history.valid_until', ['date' => $reservation->valid_until->format('d/m/Y')]) : null,
                    ])->filter()->implode(' · '),
                    'url' => $user->can('view', $reservation) ? UnitReservationResource::getUrl('view', ['record' => $reservation]) : null,
                ]);
            }
        }

        foreach ($unit->statusHistories()->withoutGlobalScopes()->with('changedBy')->get() as $change) {
            $events->push([
                'at' => $change->changed_at,
                'title' => __('unit_history.status_change', ['from' => status_label($change->from_status), 'to' => status_label($change->to_status)]),
                'status' => null,
                'detail' => collect([$change->changedBy?->name, $change->reason])->filter()->implode(' · '),
                'url' => null,
            ]);
        }

        return $events->sortByDesc('at')->values();
    }
}
