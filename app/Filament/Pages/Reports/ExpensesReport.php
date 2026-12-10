<?php

namespace App\Filament\Pages\Reports;

use App\Enums\ExpenseCategory;
use App\Models\Expense;

/** Paid expenses by property and category. */
class ExpensesReport extends ReportPage
{
    protected static string $report = 'expenses';
    protected static string $permission = 'view_any_expense';
    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';
    protected static ?int $navigationSort = 5;

    public function numericColumns(): array
    {
        return [3, 4];
    }

    public function headings(): array
    {
        return array_map(fn (string $key): string => $this->column($key), ['property', 'category', 'currency', 'expenses', 'total']);
    }

    protected function build(): array
    {
        $expenses = Expense::query()
            ->paid()
            ->with(['property:id,name', 'unit:id,property_id', 'unit.property:id,name'])
            ->when($this->from(), fn ($q, $from) => $q->whereDate('expense_date', '>=', $from))
            ->when($this->to(), fn ($q, $to) => $q->whereDate('expense_date', '<=', $to))
            ->when($this->propertyId(), fn ($q, $id) => $q->where(fn ($w) => $w->where('property_id', $id)->orWhereHas('unit', fn ($u) => $u->where('property_id', $id))))
            ->get();

        $value = fn (mixed $raw): string => (string) ($raw instanceof \BackedEnum ? $raw->value : $raw);

        $rows = $expenses
            ->groupBy(fn (Expense $e): string => implode('|', [$e->property?->name ?? $e->unit?->property?->name ?? '—', $value($e->category), $value($e->currency) ?: 'USD']))
            ->sortKeys()
            ->map(function ($group, string $key): array {
                [$property, $category, $currency] = explode('|', $key);

                return [$property, (string) (ExpenseCategory::tryFrom($category)?->getLabel() ?? $category), $currency, $group->count(), $this->money((float) $group->sum('amount'), $currency)];
            })
            ->values()
            ->all();

        $totals = $expenses
            ->groupBy(fn (Expense $e): string => $value($e->currency) ?: 'USD')
            ->mapWithKeys(fn ($group, string $currency): array => [__('reports.totals.spent', ['currency' => $currency]) => $this->money((float) $group->sum('amount'), $currency)])
            ->all();

        return ['rows' => $rows, 'totals' => $totals];
    }
}
