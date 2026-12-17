<?php

namespace App\Filament\Widgets;

use App\Enums\{ActualCostStatus, Currency, FinancialCommitmentStatus, ProjectBudgetStatus};
use App\Models\{ActualCost, FinancialCommitment, Project, ProjectBudget};
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class FinancialVarianceWidget extends BaseWidget
{
    public ?Model $record = null;

    protected static bool $isLazy = false;

    public function getHeading(): ?string
    {
        return __('dashboard.kpis.financial_variance');
    }

    public static function canView(): bool
    {
        if (! auth()->check()) {
            return false;
        }

        $user = auth()->user();

        return $user->isSuperAdmin() || $user->canAny([
            'view_any_financial::commitment',
            'view_any_actual::cost',
            'view_any_project',
        ]);
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $isSuperAdmin = $user && $user->isSuperAdmin();
        $companyId = $user?->company_id;

        if ($this->record instanceof Project) {
            return $this->projectStats($this->record);
        }

        // The cached Stat objects hold translated text, so the locale must be part of the key.
        $cacheKey = 'fin_variance_v4_' . app()->getLocale() . '_' . ($isSuperAdmin ? 'all' : ($companyId ?? '0'));

        return Cache::remember($cacheKey, 300, function () use ($isSuperAdmin, $companyId) {
            return $this->globalStats($isSuperAdmin, $companyId);
        });
    }

    private function projectStats(Project $project): array
    {
        $currency = $project->currency ?? 'USD';

        $budgetTotal = (float) ProjectBudget::withoutGlobalScopes()
            ->where('project_id', $project->id)
            ->where('status', ProjectBudgetStatus::Approved->value)
            ->withSum('items as planned_total', 'planned_amount')
            ->get()
            ->sum('planned_total');

        $commitmentTotal = (float) FinancialCommitment::withoutGlobalScopes()
            ->where('project_id', $project->id)
            ->where('status', FinancialCommitmentStatus::Committed->value)
            ->sum('budget_amount');

        $actualCostTotal = (float) ActualCost::withoutGlobalScopes()
            ->where('project_id', $project->id)
            ->where('status', ActualCostStatus::Approved->value)
            ->sum('budget_amount');

        $variance = $budgetTotal - $commitmentTotal - $actualCostTotal;

        return [
            Stat::make(__('dashboard.kpis.approved_budget'), number_format($budgetTotal, 2) . ' ' . $currency)
                ->description(__('dashboard.descriptions.budget_planned'))
                ->descriptionIcon('heroicon-m-calculator')
                ->color('info'),

            Stat::make(__('dashboard.kpis.committed_obligations'), number_format($commitmentTotal, 2) . ' ' . $currency)
                ->description(__('dashboard.descriptions.committed_obligations'))
                ->descriptionIcon('heroicon-m-document-currency-dollar')
                ->color('warning'),

            Stat::make(__('dashboard.kpis.approved_actual_costs'), number_format($actualCostTotal, 2) . ' ' . $currency)
                ->description(__('dashboard.descriptions.approved_actual_costs'))
                ->descriptionIcon('heroicon-m-receipt-percent')
                ->color('success'),

            Stat::make(__('dashboard.kpis.budget_variance'), number_format($variance, 2) . ' ' . $currency)
                ->description($variance >= 0 ? __('dashboard.kpis.under_budget') : __('dashboard.kpis.over_budget'))
                ->descriptionIcon('heroicon-m-arrow-trending-' . ($variance >= 0 ? 'down' : 'up'))
                ->color($variance >= 0 ? 'success' : 'danger'),
        ];
    }

    private function globalStats(bool $isSuperAdmin, ?int $companyId): array
    {
        $budgetQuery = ProjectBudget::withoutGlobalScopes()->where('status', ProjectBudgetStatus::Approved->value);
        $commitmentQuery = FinancialCommitment::withoutGlobalScopes()->where('status', FinancialCommitmentStatus::Committed->value);
        $actualCostQuery = ActualCost::withoutGlobalScopes()->where('status', ActualCostStatus::Approved->value);

        if (! $isSuperAdmin && $companyId) {
            $budgetQuery->where('company_id', $companyId);
            $commitmentQuery->where('company_id', $companyId);
            $actualCostQuery->where('company_id', $companyId);
        }

        // Amounts are stored in their project's currency; different currencies are never added together.
        $currencies = Project::withoutGlobalScopes()->pluck('currency', 'id');
        $byCurrency = fn ($rows) => $rows
            ->groupBy(fn ($row): string => $currencies[$row->project_id] ?? Currency::USD->value)
            ->map(fn ($group): float => (float) $group->sum('total'));

        $budgets = $byCurrency($budgetQuery->withSum('items as total', 'planned_amount')->get());

        $commitmentCount = (int) (clone $commitmentQuery)->count();
        $commitments = $byCurrency($commitmentQuery->selectRaw('project_id, SUM(budget_amount) as total')->groupBy('project_id')->get());

        $actualCostCount = (int) (clone $actualCostQuery)->count();
        $actualCosts = $byCurrency($actualCostQuery->selectRaw('project_id, SUM(budget_amount) as total')->groupBy('project_id')->get());

        $variance = $budgets->keys()->merge($commitments->keys())->merge($actualCosts->keys())->unique()
            ->mapWithKeys(fn (string $currency): array => [
                $currency => $budgets->get($currency, 0) - $commitments->get($currency, 0) - $actualCosts->get($currency, 0),
            ]);
        $withinBudget = $variance->every(fn (float $amount): bool => $amount >= 0);
        $format = fn ($totals): string => Currency::formatTotals($totals) ?: number_format(0, 2);

        return [
            Stat::make(__('dashboard.kpis.approved_budget'), $format($budgets))
                ->description(__('dashboard.descriptions.budget_planned'))
                ->descriptionIcon('heroicon-m-calculator')
                ->color('info'),

            Stat::make(
                __('dashboard.kpis.committed_obligations'),
                $format($commitments) . ' (' . $commitmentCount . ')'
            )
                ->description(__('dashboard.descriptions.committed_obligations'))
                ->descriptionIcon('heroicon-m-document-currency-dollar')
                ->color('warning'),

            Stat::make(
                __('dashboard.kpis.approved_actual_costs'),
                $format($actualCosts) . ' (' . $actualCostCount . ')'
            )
                ->description(__('dashboard.descriptions.approved_actual_costs'))
                ->descriptionIcon('heroicon-m-receipt-percent')
                ->color('success'),

            Stat::make(__('dashboard.kpis.budget_variance'), $format($variance))
                ->description($withinBudget ? __('dashboard.kpis.under_budget') : __('dashboard.kpis.over_budget'))
                ->descriptionIcon('heroicon-m-arrow-trending-' . ($withinBudget ? 'down' : 'up'))
                ->color($withinBudget ? 'success' : 'danger'),
        ];
    }
}
