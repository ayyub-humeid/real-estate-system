<?php

namespace App\Filament\Resources;

use App\Enums\Currency;
use App\Filament\Resources\EmployeeResource\Pages;
use App\Models\Employee;
use App\Models\Company;
use App\Models\User;
use App\Models\Role;
use App\Services\CompanyRoleService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Filament\Notifications\Notification;

class EmployeeResource extends Resource
{
    use \App\Filament\Resources\Concerns\UsesLocalizedResourceLabels;
    protected static ?string $model = Employee::class;
    protected static ?string $navigationIcon = 'heroicon-o-briefcase';
    protected static ?string $navigationGroup = 'People';
    protected static ?int $navigationSort = 2;
    public static function getModelLabel(): string
    {
        return __('employee.resource.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('employee.resource.plural');
    }



    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'user:id,name,email,phone,company_id,role',
                'company:id,name',
            ]);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make(__('employee.sections.account'))
                    ->description(__('Login credentials for this employee'))
                    ->schema([
                        Forms\Components\TextInput::make('user.name')
                            ->label(__('employee.fields.full_name'))
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('user.email')
                            ->label(__('employee.fields.email'))
                            ->email()
                            ->required()
                            ->unique(
                                table: User::class,
                                column: 'email',
                                ignoreRecord: true,
                                modifyRuleUsing: function ($rule, $record) {
                                    return $record ? $rule->ignore($record->user_id) : $rule;
                                }
                            )
                            ->maxLength(255),

                        Forms\Components\TextInput::make('user.phone')
                            ->label(__('employee.fields.phone'))
                            ->tel()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('user.password')
                            ->label(__('employee.fields.password'))
                            ->password()
                            ->revealable()
                            ->required(fn(string $context) => $context === 'create')
                            ->dehydrated(fn($state) => filled($state))
                            ->minLength(8)
                            ->helperText(
                                fn(string $context) =>
                                $context === 'create'
                                    ? __('employee.help.login_password')
                                    : __('employee.help.keep_password')
                            ),

                        Forms\Components\Select::make('user.role_id')
                            ->label(__('employee.fields.system_role'))
                            ->options(function (Forms\Get $get): array {
                                $companyId = $get('user.company_id') ?: auth()->user()->company_id;
                                if (! $companyId) return [];

                                $company = Company::withoutGlobalScopes()->find($companyId);
                                if ($company) app(CompanyRoleService::class)->provisionDefaults($company);

                                return Role::forCompany((int) $companyId)
                                    ->pluck('name', 'id')
                                    ->map(fn ($name) => str_replace('_', ' ', ucwords($name, '_')))
                                    ->all();
                            })
                            ->live()
                            ->required()
                            ->native(false),

                        Forms\Components\Select::make('user.company_id')
                            ->label(__('employee.fields.company'))
                            ->relationship('company', 'name')
                            ->searchable()
                            ->preload()
                            ->required(fn() => auth()->user()->role === 'super_admin')
                            ->visible(fn() => auth()->user()->role === 'super_admin')
                            ->default(fn() => auth()->user()->company_id ?? null),

                        Forms\Components\Hidden::make('user.company_id')
                            ->default(fn() => auth()->user()->company_id)
                            ->visible(fn() => auth()->user()->role !== 'super_admin')
                            ->dehydrated(),

                        Forms\Components\FileUpload::make('avatar')
                            ->label(__('employee.fields.photo'))
                            ->image()
                            ->avatar()
                            ->directory('employees-avatars')
                            ->imageEditor(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make(__('employee.sections.employment'))
                    ->schema([
                        Forms\Components\TextInput::make('employee_id')
                            ->label(__('employee.fields.employee_number'))
                            ->placeholder(__('employee.help.number_generated'))
                            ->disabled()
                            ->dehydrated(false),

                        Forms\Components\TextInput::make('position')
                            ->label(__('employee.fields.position'))
                            ->maxLength(255)
                            ->placeholder(__('Property Manager, Accountant, etc.')),

                        Forms\Components\Select::make('department')
                            ->label(__('employee.fields.department'))
                            ->options(static::departmentOptions())
                            ->native(false)
                            ->searchable(),

                        Forms\Components\DatePicker::make('hire_date')
                            ->label(__('employee.fields.hire_date'))
                            ->native(false)
                            ->default(now()),

                        Forms\Components\TextInput::make('salary')
                            ->label(__('employee.fields.salary'))
                            ->numeric()
                            ->prefix(fn (Forms\Get $get, $record): string => Currency::symbolFor($get('company_id') ?: $record?->company_id))
                            ->step(0.01)
                            ->minValue(0)
                            ->visible(fn() => in_array(auth()->user()->role, ['super_admin', 'company_admin'])),
                    ])
                    ->columns(2),

                Forms\Components\Section::make(__('employee.sections.emergency'))
                    ->schema([
                        Forms\Components\TextInput::make('emergency_contact_name')
                            ->label(__('employee.fields.contact_name'))
                            ->maxLength(255),

                        Forms\Components\TextInput::make('emergency_contact_phone')
                            ->label(__('employee.fields.contact_phone'))
                            ->tel()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('emergency_contact_relationship')
                            ->label(__('employee.fields.relationship'))
                            ->maxLength(255)
                            ->placeholder(__('Father, Mother, Spouse, etc.')),
                    ])
                    ->columns(3)
                    ->collapsible(),

                Forms\Components\Section::make(__('employee.sections.additional'))
                    ->schema([
                        Forms\Components\Select::make('status')
                            ->label(__('employee.fields.status'))
                            ->options(static::statusOptions())
                            ->default('active')
                            ->required()
                            ->native(false),

                        Forms\Components\Textarea::make('notes')
                            ->label(__('employee.fields.notes'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->collapsible(),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make()
                    ->schema([
                        Infolists\Components\Split::make([
                            Infolists\Components\Group::make([
                                Infolists\Components\ImageEntry::make('avatar')
                                    ->circular()
                                    ->size(120)
                                    ->defaultImageUrl(fn($record) => 
                                        "https://ui-avatars.com/api/?name=" . urlencode($record->user->name ?? 'E') . 
                                        "&size=200&background=6366f1&color=fff&bold=true"
                                    ),
                            ]),

                            Infolists\Components\Group::make([
                                Infolists\Components\TextEntry::make('user.name')
                                    ->label(__('employee.fields.full_name'))
                                    ->size(Infolists\Components\TextEntry\TextEntrySize::Large)
                                    ->weight('bold')
                                    ->icon('heroicon-m-user')
                                    ->color('primary'),

                                Infolists\Components\TextEntry::make('user.email')
                                    ->label(__('employee.fields.email'))
                                    ->icon('heroicon-m-envelope')
                                    ->copyable(),

                                Infolists\Components\TextEntry::make('user.phone')
                                    ->label(__('employee.fields.phone'))
                                    ->icon('heroicon-m-phone')
                                    ->placeholder(__('—'))
                                    ->copyable(),

                                Infolists\Components\TextEntry::make('user.role')
                                    ->label(__('employee.fields.system_role'))
                                    ->badge()
                                    ->colors([
                                        'danger' => 'super_admin',
                                        'warning' => 'company_admin',
                                        'success' => 'property_manager',
                                    ])
                                    ->formatStateUsing(fn(string $state): string =>
                                        str_replace('_', ' ', ucwords($state, '_'))
                                    ),
                            ])->columns(2),
                        ])->from('md'),
                    ])
                    ->columnSpanFull(),

                Infolists\Components\Section::make(__('employee.sections.employment'))
                    ->schema([
                        Infolists\Components\TextEntry::make('employee_id')
                            ->label(__('employee.fields.employee_number'))
                            ->badge()
                            ->color('info')
                            ->placeholder(__('—')),

                        Infolists\Components\TextEntry::make('position')
                            ->label(__('employee.fields.position'))
                            ->placeholder(__('—')),

                        Infolists\Components\TextEntry::make('department')
                            ->label(__('employee.fields.department'))
                            ->badge()
                            ->formatStateUsing(fn(?string $state) => $state ? __('employee.departments.'.$state) : __('—')),

                        Infolists\Components\TextEntry::make('company.name')
                            ->label(__('employee.fields.company'))
                            ->icon('heroicon-m-building-office')
                            ->badge()
                            ->color('primary'),

                        Infolists\Components\TextEntry::make('hire_date')
                            ->label(__('employee.fields.hire_date'))
                            ->date()
                            ->icon('heroicon-m-calendar'),

                        Infolists\Components\TextEntry::make('salary')
                            ->label(__('employee.fields.salary'))
                            ->money(fn ($record): string => Currency::forCompany($record->company_id))
                            ->badge()
                            ->color('success')
                            ->visible(fn() => in_array(auth()->user()->role, ['super_admin', 'company_admin'])),
                    ])
                    ->columns(3)
                    ->collapsible(),

                Infolists\Components\Section::make(__('employee.sections.emergency'))
                    ->schema([
                        Infolists\Components\TextEntry::make('emergency_contact_name')
                            ->label(__('employee.fields.contact_name'))
                            ->placeholder(__('—')),

                        Infolists\Components\TextEntry::make('emergency_contact_phone')
                            ->label(__('employee.fields.contact_phone'))
                            ->placeholder(__('—'))
                            ->copyable(),

                        Infolists\Components\TextEntry::make('emergency_contact_relationship')
                            ->label(__('employee.fields.relationship'))
                            ->placeholder(__('—')),
                    ])
                    ->columns(3)
                    ->collapsible()
                    ->collapsed(),

                Infolists\Components\Section::make(__('employee.sections.additional'))
                    ->schema([
                        Infolists\Components\TextEntry::make('status')
                            ->label(__('employee.fields.status'))
                            ->badge()
                            ->colors([
                                'success' => 'active',
                                'gray' => 'inactive',
                                'warning' => 'on_leave',
                                'danger' => 'terminated',
                            ])
                            ->formatStateUsing(fn (?string $state) => $state ? __('employee.statuses.'.$state) : __('—')),

                        Infolists\Components\TextEntry::make('notes')
                            ->label(__('employee.fields.notes'))
                            ->placeholder(__('No notes added'))
                            ->columnSpanFull(),
                    ])
                    ->collapsible(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label(__('ID'))
                    ->sortable()
                    ->searchable(),

                Tables\Columns\ImageColumn::make('avatar')
                    ->circular()
                    ->defaultImageUrl(fn($record) => "https://ui-avatars.com/api/?name=" . urlencode($record->user->name ?? 'E') . "&background=6366f1&color=fff"),

                Tables\Columns\TextColumn::make('user.name')
                    ->label(__('employee.fields.full_name'))
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->icon('heroicon-m-user'),

                Tables\Columns\TextColumn::make('user.email')
                    ->label(__('employee.fields.email'))
                    ->searchable()
                    ->copyable()
                    ->icon('heroicon-m-envelope'),

                Tables\Columns\TextColumn::make('employee_id')
                    ->label(__('employee.fields.employee_number'))
                    ->searchable()
                    ->badge()
                    ->color('info')
                    ->placeholder(__('—')),

                Tables\Columns\TextColumn::make('position')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('department')
                    ->label(__('employee.fields.department'))
                    ->badge()
                    ->toggleable()
                    ->formatStateUsing(fn(?string $state) => $state ? __('employee.departments.'.$state) : __('—')),

                Tables\Columns\TextColumn::make('company.name')
                    ->label(__('employee.fields.company'))
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('hire_date')
                    ->label(__('employee.fields.hire_date'))
                    ->date()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('salary')
                    ->label(__('employee.fields.salary'))
                    ->money(fn ($record): string => Currency::forCompany($record->company_id))
                    ->sortable()
                    ->toggleable()
                    ->visible(fn() => in_array(auth()->user()->role, ['super_admin', 'company_admin'])),

                Tables\Columns\TextColumn::make('user.role')
                    ->label(__('employee.fields.system_role'))
                    ->badge()
                    ->colors([
                        'danger' => 'super_admin',
                        'warning' => 'company_admin',
                        'success' => 'property_manager',
                    ])
                    ->formatStateUsing(fn(string $state): string =>
                        str_replace('_', ' ', ucwords($state, '_'))
                    ),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('employee.fields.status'))
                    ->badge()
                    ->colors([
                        'success' => 'active',
                        'gray' => 'inactive',
                        'warning' => 'on_leave',
                        'danger' => 'terminated',
                    ])
                    ->formatStateUsing(fn (?string $state) => $state ? __('employee.statuses.'.$state) : __('—'))
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->since()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('employee.fields.status'))
                    ->options(static::statusOptions())
                    ->native(false)
                    ->multiple(),

                Tables\Filters\SelectFilter::make('department')
                    ->label(__('employee.fields.department'))
                    ->options(static::departmentOptions())
                    ->native(false),

                Tables\Filters\SelectFilter::make('company')
                    ->relationship('company', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn() => auth()->user()->role === 'super_admin'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([15, 25, 50, 100]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function departmentOptions(): array
    {
        return collect([
            'management', 'operations', 'finance', 'maintenance',
            'sales', 'customer_service', 'other',
        ])->mapWithKeys(fn (string $department): array => [
            $department => __('employee.departments.'.$department),
        ])->all();
    }

    public static function statusOptions(): array
    {
        return collect(['active', 'inactive', 'on_leave', 'terminated'])
            ->mapWithKeys(fn (string $status): array => [
                $status => __('employee.statuses.'.$status),
            ])->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'view' => Pages\ViewEmployee::route('/{record}'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }
}
