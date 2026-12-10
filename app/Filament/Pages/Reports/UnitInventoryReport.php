<?php

namespace App\Filament\Pages\Reports;

use App\Enums\UnitStatus;
use App\Models\Unit;

/** How many units each property has in each state, today. */
class UnitInventoryReport extends ReportPage
{
    protected static string $report = 'inventory';
    protected static string $permission = 'view_any_unit';
    protected static ?string $navigationIcon = 'heroicon-o-home-modern';
    protected static ?int $navigationSort = 4;
    protected bool $usesDates = false;

    public function numericColumns(): array
    {
        return range(1, 1 + count(UnitStatus::cases()));
    }

    public function headings(): array
    {
        return [
            $this->column('property'),
            $this->column('units'),
            ...array_map(fn (UnitStatus $status): string => (string) $status->getLabel(), UnitStatus::cases()),
        ];
    }

    protected function build(): array
    {
        $units = Unit::query()
            ->with('property:id,name')
            ->when($this->propertyId(), fn ($q, $id) => $q->where('property_id', $id))
            ->get(['id', 'property_id', 'status']);

        $status = fn (Unit $unit): string => (string) ($unit->status instanceof UnitStatus ? $unit->status->value : $unit->status);
        $count = fn ($group, UnitStatus $case): int => $group->filter(fn (Unit $u): bool => $status($u) === $case->value)->count();

        $rows = $units
            ->groupBy(fn (Unit $u): string => (string) ($u->property?->name ?? '—'))
            ->sortKeys()
            ->map(fn ($group, string $property): array => [$property, $group->count(), ...array_map(fn (UnitStatus $case): int => $count($group, $case), UnitStatus::cases())])
            ->values()
            ->all();

        $totals = [__('reports.totals.units') => $units->count()];
        foreach (UnitStatus::cases() as $case) {
            $totals[(string) $case->getLabel()] = $count($units, $case);
        }

        return ['rows' => $rows, 'totals' => $totals];
    }
}
