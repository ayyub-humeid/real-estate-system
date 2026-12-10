<?php

namespace App\Filament\Pages\Reports;

use App\Enums\Currency;
use App\Models\Property;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

/**
 * A read-only report: filters on top, totals, one table, and a CSV download.
 * Access follows the right to see the underlying records, so no new permission is needed.
 */
abstract class ReportPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $view = 'filament.pages.report';

    /** Translation key under lang/{locale}/reports.php. */
    protected static string $report;

    /** Permission to view the records this report is made of. */
    protected static string $permission;

    /** Whether the from/to filter means anything for this report. */
    protected bool $usesDates = true;

    public ?array $data = [];

    private ?array $result = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->isSuperAdmin() || $user->can(static::$permission));
    }

    public static function getNavigationGroup(): ?string
    {
        return __('reports.group');
    }

    public static function getNavigationLabel(): string
    {
        return __('reports.'.static::$report.'.title');
    }

    public function getTitle(): string
    {
        return __('reports.'.static::$report.'.title');
    }

    public function getSubheading(): ?string
    {
        return __('reports.'.static::$report.'.subheading');
    }

    public function mount(): void
    {
        $this->form->fill($this->usesDates
            ? ['from' => now()->startOfYear()->toDateString(), 'to' => now()->toDateString()]
            : []);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Grid::make(3)->schema([
                    Forms\Components\Select::make('property_id')
                        ->label(__('reports.filters.property'))
                        ->options(fn (): array => Property::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder(__('reports.filters.all_properties'))
                        ->searchable()
                        ->live(),
                    Forms\Components\DatePicker::make('from')
                        ->label(__('reports.filters.from'))
                        ->displayFormat('d/m/Y')
                        ->visible(fn (): bool => $this->usesDates)
                        ->live(),
                    Forms\Components\DatePicker::make('to')
                        ->label(__('reports.filters.to'))
                        ->displayFormat('d/m/Y')
                        ->visible(fn (): bool => $this->usesDates)
                        ->live(),
                ]),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label(__('reports.download'))
                ->icon('heroicon-o-arrow-down-tray')
                ->visible(fn (): bool => auth()->user()->isSuperAdmin() || auth()->user()->companyHasFeature('export_data'))
                ->action(fn () => $this->download()),
        ];
    }

    /** Zero-based indices of columns that hold numbers or money. */
    public function numericColumns(): array
    {
        return [];
    }

    /** @return array<int, string> column headings */
    abstract public function headings(): array;

    /** @return array{rows: array<int, array<int, string|int>>, totals: array<string, string|int>} */
    abstract protected function build(): array;

    public function result(): array
    {
        return $this->result ??= $this->build();
    }

    protected function propertyId(): ?int
    {
        return filled($this->data['property_id'] ?? null) ? (int) $this->data['property_id'] : null;
    }

    protected function from(): ?string
    {
        return filled($this->data['from'] ?? null) ? substr((string) $this->data['from'], 0, 10) : null;
    }

    protected function to(): ?string
    {
        return filled($this->data['to'] ?? null) ? substr((string) $this->data['to'], 0, 10) : null;
    }

    protected function column(string $key): string
    {
        return __('reports.columns.'.$key);
    }

    protected function money(float $amount, ?string $currency): string
    {
        $code = $currency ?: Currency::USD->value;

        return number_format($amount, 2).' '.(Currency::tryFrom($code)?->getSymbol() ?? $code);
    }

    private function download()
    {
        $rows = [$this->headings(), ...$this->result()['rows']];

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            // Without the byte order mark Excel shows Arabic as unreadable characters.
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                // A cell starting like a formula must stay text when opened in a spreadsheet.
                fputcsv($out, array_map(fn ($cell) => preg_match('/^[=+@\t\r]|^-(?!\d)/', (string) $cell) ? "'".$cell : $cell, $row), escape: '');
            }
            fclose($out);
        }, static::$report.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
