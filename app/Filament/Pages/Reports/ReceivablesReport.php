<?php

namespace App\Filament\Pages\Reports;

use App\Enums\ContractType;
use App\Services\RentRollQuery;

/** What every active sale and rental contract is worth, has paid, and still owes. */
class ReceivablesReport extends ReportPage
{
    protected static string $report = 'receivables';
    protected static string $permission = 'view_any_contract';
    protected static ?string $navigationIcon = 'heroicon-o-scale';
    protected static ?int $navigationSort = 3;
    protected bool $usesDates = false;

    public function numericColumns(): array
    {
        return [5, 6, 7, 8];
    }

    public function headings(): array
    {
        return array_map(fn (string $key): string => $this->column($key), ['contract', 'type', 'customer', 'property', 'unit', 'value', 'collected', 'outstanding', 'overdue']);
    }

    protected function build(): array
    {
        $contracts = (new RentRollQuery(auth()->user()))->receivables()
            ->when($this->propertyId(), fn ($q, $id) => $q->where('contracts.property_id', $id))
            ->orderByDesc('overdue_amount')
            ->orderByDesc('outstanding_amount')
            ->get();

        $rows = $contracts->map(function ($contract): array {
            $type = $contract->contract_type instanceof ContractType ? $contract->contract_type : ContractType::tryFrom((string) $contract->contract_type);

            return [
                (string) $contract->contract_number,
                (string) $type?->getLabel(),
                (string) ($contract->customer_name ?? '—'),
                (string) ($contract->unit?->property?->name ?? '—'),
                (string) ($contract->unit?->unit_number ?? '—'),
                $this->money((float) $contract->total_amount, $contract->contract_currency),
                $this->money((float) $contract->total_amount - (float) $contract->outstanding_amount, $contract->contract_currency),
                $this->money((float) $contract->outstanding_amount, $contract->contract_currency),
                $this->money((float) $contract->overdue_amount, $contract->contract_currency),
            ];
        })->all();

        $totals = [];
        foreach ($contracts->groupBy(fn ($c) => $c->contract_currency ?: 'USD') as $currency => $group) {
            $totals[__('reports.totals.outstanding', ['currency' => $currency])] = $this->money((float) $group->sum('outstanding_amount'), $currency);
            $totals[__('reports.totals.overdue', ['currency' => $currency])] = $this->money((float) $group->sum('overdue_amount'), $currency);
        }

        return ['rows' => $rows, 'totals' => $totals];
    }
}
