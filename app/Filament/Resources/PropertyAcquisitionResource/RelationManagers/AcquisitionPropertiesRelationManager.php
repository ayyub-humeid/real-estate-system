<?php

namespace App\Filament\Resources\PropertyAcquisitionResource\RelationManagers;

use App\Enums\Currency;
use App\Models\Property;
use App\Services\PropertyAcquisitionService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class AcquisitionPropertiesRelationManager extends RelationManager
{
    protected static string $relationship = 'acquisitionProperties';

    protected static function getModelLabel(): ?string
    {
        return __('Acquisition Property');
    }

    protected static function getPluralModelLabel(): ?string
    {
        return __('Properties');
    }

    public static function getTitle(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): string
    {
        return __('Properties');
    }

    private function currencyCode(): string
    {
        return $this->getOwnerRecord()->currency ?: Currency::USD->value;
    }

    private function currencySymbol(): string
    {
        return Currency::tryFrom($this->currencyCode())?->getSymbol() ?? $this->currencyCode();
    }

    private function propertyOptions(): array
    {
        return Property::withoutGlobalScopes()
            ->where('company_id', $this->getOwnerRecord()->company_id)
            ->pluck('name', 'id')
            ->all();
    }

    private function shareField(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('share_percentage')
            ->label(__('Share Percentage (%)'))
            ->numeric()
            ->minValue(0)
            ->maxValue(100)
            ->suffix('%');
    }

    private function allocatedValueField(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('allocated_value')
            ->label(__('Allocated Value'))
            ->numeric()
            ->prefix(fn (): string => $this->currencySymbol());
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('property_id')
                ->label(__('Property'))
                ->options(fn (): array => $this->propertyOptions())
                ->searchable()
                ->preload()
                ->required(),
            $this->shareField(),
            $this->allocatedValueField(),
            Forms\Components\Textarea::make('notes')->label(__('Notes')),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('property.name')
                    ->label(__('Property')),
                Tables\Columns\TextColumn::make('share_percentage')
                    ->label(__('Share %'))
                    ->suffix('%'),
                Tables\Columns\TextColumn::make('allocated_value')
                    ->label(__('Allocated Value'))
                    ->money(fn (): string => $this->currencyCode()),
            ])
            ->headerActions([
                Tables\Actions\Action::make('addProperty')
                    ->label(__('Add Property'))
                    ->visible(fn(): bool => auth()->user()->can('create_acquisition_property'))
                    ->form([
                        Forms\Components\Select::make('property_id')
                            ->label(__('Property'))
                            ->options(fn (): array => $this->propertyOptions())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->rules([
                                function () {
                                    return function (string $attribute, $value, \Closure $fail) {
                                        if ($this->getOwnerRecord()->acquisitionProperties()->where('property_id', $value)->exists()) {
                                            $fail(__('acquisition.errors.property_already_attached'));
                                        }
                                    };
                                }
                            ]),
                        $this->shareField(),
                        $this->allocatedValueField(),
                        Forms\Components\Textarea::make('notes')->label(__('Notes')),
                    ])
                    ->action(function (array $data) {
                        try {
                            $property = Property::withoutGlobalScopes()->findOrFail($data['property_id']);

                            return app(PropertyAcquisitionService::class)->attachProperty(
                                auth()->user(),
                                $this->getOwnerRecord(),
                                $property,
                                collect($data)->except('property_id')->all(),
                            );
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title(__('Cannot Add Property'))
                                ->body(collect($e->errors())->flatten()->first())
                                ->send();

                            return null;
                        } catch (AuthorizationException) {
                            Notification::make()
                                ->danger()
                                ->title(__('Unauthorized'))
                                ->body(__('You do not have permission to add properties to this acquisition.'))
                                ->send();

                            return null;
                        }
                    }),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make(),
            ]);
    }
}
