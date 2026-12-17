<?php

namespace App\Enums;

use App\Models\CompanySetting;
use Filament\Support\Contracts\HasLabel;

enum Currency: string implements HasLabel
{
    case USD = 'USD';
    case ILS = 'ILS';
    case SAR = 'SAR';
    case JOD = 'JOD';
    case AED = 'AED';
    case EUR = 'EUR';

    public function getLabel(): ?string
    {
        return __('enums.currency.' . $this->value);
    }

    public function getSymbol(): string
    {
        return match ($this) {
            self::USD => '$',
            self::ILS => '₪',
            self::EUR => '€',
            // Written as the code: their Arabic symbols read badly inside English text.
            self::SAR, self::JOD, self::AED => $this->value,
        };
    }

    /**
     * The currency a company works in, from its settings. Used for new records and for
     * amounts stored without their own currency, such as salaries and maintenance costs.
     */
    public static function forCompany(int|string|null $companyId = null): string
    {
        $companyId = (int) ($companyId ?: auth()->user()?->company_id);

        return once(fn (): string => self::tryFrom((string) ($companyId
            ? CompanySetting::withoutGlobalScopes()->where('company_id', $companyId)->value('currency')
            : null))?->value ?? self::USD->value);
    }

    public static function symbolFor(int|string|null $companyId = null): string
    {
        return self::from(self::forCompany($companyId))->getSymbol();
    }

    /**
     * Totals in different currencies, side by side. They are never added together.
     *
     * @param iterable<string, float|int|string|null> $totals amounts keyed by currency code
     */
    public static function formatTotals(iterable $totals): string
    {
        return collect($totals)
            ->map(fn ($total, string $currency): string => number_format((float) $total, 2).' '.$currency)
            ->implode(' | ');
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn(self $case) => [$case->value => $case->getLabel()])
            ->all();
    }

    public static function symbols(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn(self $case) => [$case->value => $case->getSymbol()])
            ->all();
    }
}