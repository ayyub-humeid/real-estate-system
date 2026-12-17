<?php

namespace App\Filament\Support;

use App\Enums\{ContractType, Currency, RentFrequency};
use App\Filament\Resources\ContractResource;
use App\Models\{Contract, ContractTemplate, Party, Unit};
use App\Services\QuickRentService;
use App\Support\RentTerms;
use Filament\Actions\MountableAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** The "Quick rent" button, shared by the unit list and the unit page. */
class QuickRentAction
{
    /** @template T of MountableAction @param T $action @return T */
    public static function configure(MountableAction $action): MountableAction
    {
        return $action
            ->label(__('quick_rent.action'))
            ->icon('heroicon-o-key')
            ->color('success')
            ->visible(fn (Unit $record): bool => $record->isOperationallyReady() && auth()->user()->can('create', Contract::class))
            // Say why before the form is filled in, not after.
            ->disabled(fn (Unit $record): bool => app(QuickRentService::class)->blocker($record) !== null)
            ->tooltip(fn (Unit $record): ?string => app(QuickRentService::class)->blocker($record))
            ->modalHeading(fn (Unit $record): string => __('quick_rent.heading', ['unit' => $record->displayName()]))
            ->modalWidth('3xl')
            ->modalSubmitActionLabel(__('quick_rent.submit'))
            ->form(fn (Unit $record): array => self::form($record))
            ->action(fn (Unit $record, array $data, MountableAction $action) => self::run($record, $data, $action));
    }

    private static function run(Unit $record, array $data, MountableAction $action): void
    {
        try {
            $contract = app(QuickRentService::class)->rent(auth()->user(), $record, [...$data, 'signed' => (bool) ($data['signed'] ?? false)]);
        } catch (ValidationException $exception) {
            self::fail(collect($exception->errors())->flatten()->first());
            $action->halt();
        } catch (AuthorizationException) {
            self::fail(__('quick_rent.unauthorized'));
            $action->halt();
        }

        Notification::make()->success()
            ->title(__(($data['signed'] ?? false) ? 'quick_rent.done_active' : 'quick_rent.done_draft', ['number' => $contract->contract_number]))
            ->send();

        $action->redirect(ContractResource::getUrl('view', ['record' => $contract]));
    }

    private static function fail(string $message): void
    {
        Notification::make()->danger()->persistent()->title(__('quick_rent.failed'))->body($message)->send();
    }

    /** @return array<int, Forms\Components\Component> */
    private static function form(Unit $unit): array
    {
        $templates = self::templateOptions((int) $unit->company_id);

        return [
            Forms\Components\Select::make('tenant_party_id')
                ->label(__('quick_rent.tenant'))
                ->options(fn (): array => Party::withoutGlobalScopes()->where('company_id', $unit->company_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->required()
                ->createOptionForm(auth()->user()->can('create', Party::class) ? [
                    Forms\Components\TextInput::make('name')->label(__('quick_rent.tenant_name'))->required()->maxLength(255),
                    Forms\Components\TextInput::make('phone')->label(__('quick_rent.phone'))->tel()->maxLength(50),
                    Forms\Components\TextInput::make('national_id')->label(__('quick_rent.national_id'))->maxLength(50),
                ] : null)
                ->createOptionUsing(fn (array $data): int => Party::create([...$data, 'company_id' => $unit->company_id, 'type' => 'person', 'is_active' => true])->getKey())
                ->columnSpanFull(),
            Forms\Components\Grid::make(['default' => 1, 'md' => 3])->schema([
                Forms\Components\TextInput::make('rent_amount')->label(__('quick_rent.rent_amount'))->numeric()->minValue(0.01)->required()->default($unit->rent_price)->live(onBlur: true),
                Forms\Components\Select::make('currency')->label(__('quick_rent.currency'))->options(Currency::options())->default($unit->rent_currency ?: Currency::forCompany($unit->company_id))->required()->native(false),
                Forms\Components\Select::make('rent_frequency')->label(__('quick_rent.frequency'))->options(RentFrequency::class)->default(RentFrequency::Monthly->value)->required()->native(false)->live(),
                Forms\Components\DatePicker::make('start_date')->label(__('quick_rent.start_date'))->displayFormat('d/m/Y')->default(today())->required(),
                Forms\Components\TextInput::make('term_months')->label(__('quick_rent.term_months'))->integer()->minValue(1)->maxValue(600)->default(12)->required()->live(onBlur: true),
                Forms\Components\Placeholder::make('total')->label(__('quick_rent.total'))->content(fn (Forms\Get $get): string => self::total($get)),
            ]),
            Forms\Components\Select::make('template_version_id')
                ->label(__('quick_rent.template'))
                ->options($templates)
                ->default(array_key_first($templates))
                ->required()
                ->helperText($templates === [] ? __('quick_rent.no_template') : null)
                ->native(false),
            Forms\Components\Toggle::make('signed')
                ->label(__('quick_rent.signed'))
                ->helperText(__('quick_rent.signed_help'))
                ->visible(fn (): bool => collect(QuickRentService::ACTIVATION_PERMISSIONS)->every(fn (string $permission): bool => auth()->user()->can($permission))),
        ];
    }

    /** The newest version of each active lease template, keyed by version id. */
    private static function templateOptions(int $companyId): array
    {
        return ContractTemplate::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('contract_type', ContractType::Lease->value)
            ->where('is_active', true)
            ->get()
            ->mapWithKeys(function (ContractTemplate $template): array {
                $version = $template->versions()->withoutGlobalScopes()->orderByDesc('version_number')->first();

                return $version ? [$version->id => $template->name] : [];
            })
            ->all();
    }

    private static function total(Forms\Get $get): string
    {
        $frequency = $get('rent_frequency');
        $frequency = $frequency instanceof RentFrequency ? $frequency : RentFrequency::tryFrom((string) $frequency);
        $periods = $frequency ? RentTerms::periods($frequency, (int) $get('term_months')) : null;
        $total = RentTerms::total($get('rent_amount'), $periods);

        return $total
            ? __('quick_rent.total_value', ['total' => number_format((float) $total, 2), 'count' => $periods])
            : '—';
    }
}
