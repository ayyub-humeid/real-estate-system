<?php

namespace App\Filament\Pages\Reports;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/** Money received from customers, month by month. Refunds are taken off the net. */
class CollectionsReport extends ReportPage
{
    protected static string $report = 'collections';
    protected static string $permission = 'view_any_payment';
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?int $navigationSort = 2;

    public function numericColumns(): array
    {
        return [2, 3, 4, 5];
    }

    public function headings(): array
    {
        return [$this->column('month'), $this->column('currency'), $this->column('payments'), $this->column('received'), $this->column('refunded'), $this->column('net')];
    }

    protected function build(): array
    {
        $payments = Payment::query()
            ->whereNotNull('contract_id')
            ->where('status', PaymentStatus::Completed->value)
            ->when($this->from(), fn ($q, $from) => $q->whereDate('payment_date', '>=', $from))
            ->when($this->to(), fn ($q, $to) => $q->whereDate('payment_date', '<=', $to))
            ->when($this->propertyId(), fn ($q, $id) => $q->whereHas('contract', fn ($c) => $c->where('property_id', $id)))
            ->get(['payment_date', 'currency', 'direction', 'amount']);

        $rows = $payments
            ->groupBy(fn (Payment $p): string => Carbon::parse($p->payment_date)->format('Y-m').'|'.$this->code($p))
            ->sortKeys()
            ->map(function ($group, string $key): array {
                [$month, $currency] = explode('|', $key);
                $in = (float) $group->where('direction', 'incoming')->sum('amount');
                $out = (float) $group->where('direction', 'outgoing')->sum('amount');

                return [Carbon::parse($month.'-01')->translatedFormat('F Y'), $currency, $group->count(), $this->money($in, $currency), $this->money($out, $currency), $this->money($in - $out, $currency)];
            })
            ->values()
            ->all();

        $totals = $payments
            ->groupBy(fn (Payment $p): string => $this->code($p))
            ->mapWithKeys(fn ($group, string $currency): array => [
                __('reports.totals.net', ['currency' => $currency]) => $this->money(
                    (float) $group->where('direction', 'incoming')->sum('amount') - (float) $group->where('direction', 'outgoing')->sum('amount'),
                    $currency,
                ),
            ])
            ->all();

        return ['rows' => $rows, 'totals' => $totals];
    }

    private function code(Payment $payment): string
    {
        return (string) ($payment->currency instanceof \BackedEnum ? $payment->currency->value : $payment->currency);
    }
}
