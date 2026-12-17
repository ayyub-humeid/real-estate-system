<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Filament\Pages\Reports\ExpensesReport;
use App\Filament\Resources\MaintenanceRequestResource\Pages\ListMaintenanceRequests;
use App\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Filament\Resources\UnitResource\Pages\CreateUnit;
use App\Filament\Widgets\FinancialVarianceWidget;
use App\Models\{Company, CompanySetting, Expense, Location, MaintenanceRequest, Project, ProjectBudget, Property, Unit, User};
use App\Support\AmountInWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MultiCurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_currency_has_a_name_and_legal_wording_in_both_languages(): void
    {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (Currency::cases() as $currency) {
                $this->assertStringNotContainsString('enums.', (string) $currency->getLabel());
                $this->assertStringNotContainsString($currency->value, AmountInWords::format('1250', $currency->value, $locale));
            }
        }

        $this->assertSame('فقط خمسة ريالات سعودية لا غير', AmountInWords::format('5', 'SAR', 'ar'));
    }

    public function test_new_records_start_in_the_company_currency_and_unknown_companies_use_dollars(): void
    {
        $this->assertSame('USD', Currency::forCompany($this->company('No settings', null)->id));
        $this->assertSame('SAR', Currency::forCompany($this->company('Riyadh', 'SAR')->id));

        $this->actingAs($this->admin($this->company('Amman', 'JOD')));

        Livewire::test(CreateUnit::class)->assertFormSet(['sale_currency' => 'JOD', 'rent_currency' => 'JOD']);
        Livewire::test(CreateProject::class)->assertFormSet(['currency' => 'JOD']);
    }

    public function test_unit_prices_are_saved_with_their_own_currencies(): void
    {
        $company = $this->company('Prices', 'SAR');
        $this->actingAs($this->admin($company));
        $property = Property::create(['company_id' => $company->id, 'name' => 'P', 'address' => 'A',
            'location_id' => Location::create(['company_id' => $company->id, 'name' => 'City', 'type' => 'city'])->id]);

        Livewire::test(CreateUnit::class)
            ->fillForm(['property_id' => $property->id, 'unit_number' => 'A-1', 'sale_price' => 385000, 'sale_currency' => 'USD', 'rent_price' => 6500, 'notes' => 'Corner unit'])
            ->call('create')->assertHasNoFormErrors();

        $this->assertDatabaseHas('units', ['unit_number' => 'A-1', 'sale_price' => 385000, 'sale_currency' => 'USD',
            'rent_price' => 6500, 'rent_currency' => 'SAR', 'notes' => 'Corner unit']);
    }

    public function test_dashboard_budgets_are_kept_apart_per_currency(): void
    {
        $company = $this->company('Two currencies', 'SAR');
        $this->actingAs($this->admin($company));

        foreach (['SAR' => 5000, 'USD' => 700] as $currency => $planned) {
            $project = Project::create(['company_id' => $company->id, 'name' => $currency, 'project_type' => 'residential', 'currency' => $currency]);
            $budget = ProjectBudget::create(['company_id' => $company->id, 'project_id' => $project->id, 'version_number' => 1, 'name' => 'Main']);
            $category = $budget->categories()->create(['company_id' => $company->id, 'name' => 'Works', 'sort_order' => 1]);
            $category->items()->create(['company_id' => $company->id, 'name' => 'Item', 'planned_amount' => $planned,
                'budget_line_id' => \App\Models\BudgetLine::create(['company_id' => $company->id, 'project_id' => $project->id])->id]);
            $budget->forceFill(['status' => 'approved'])->saveQuietly();
        }

        $widget = new FinancialVarianceWidget;
        $stats = (new ReflectionMethod($widget, 'getStats'))->invoke($widget);

        $this->assertSame('5,000.00 SAR | 700.00 USD', (string) $stats[0]->getValue());
        $this->assertSame('5,000.00 SAR | 700.00 USD', (string) $stats[3]->getValue());
    }

    public function test_maintenance_costs_and_reports_total_per_currency(): void
    {
        $admin = null;
        foreach (['SAR' => 300, 'EUR' => 40] as $currency => $cost) {
            $company = $this->company($currency.' company', $currency);
            $admin ??= $this->admin($company);
            $property = Property::create(['company_id' => $company->id, 'name' => 'P', 'address' => 'A',
                'location_id' => Location::create(['company_id' => $company->id, 'name' => 'City', 'type' => 'city'])->id]);
            $unit = Unit::create(['company_id' => $company->id, 'property_id' => $property->id, 'unit_number' => '1']);
            MaintenanceRequest::create(['company_id' => $company->id, 'unit_id' => $unit->id, 'reported_by_id' => $admin->id,
                'title' => 'AC', 'description' => 'AC', 'priority' => 'low', 'status' => 'resolved', 'actual_cost' => $cost]);
        }
        $super = User::factory()->create(['role' => 'super_admin']);
        $super->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($super);
        Livewire::test(ListMaintenanceRequests::class)->assertSee('300.00 SAR | 40.00 EUR');

        foreach (['SAR' => 10, 'EUR' => 20] as $currency => $amount) {
            Expense::create(['company_id' => $admin->company_id, 'category' => 'utilities', 'title' => 'Bill', 'amount' => $amount,
                'currency' => $currency, 'expense_date' => now()->toDateString(), 'status' => 'paid']);
        }
        $totals = array_values(Livewire::test(ExpensesReport::class)->instance()->result()['totals']);
        $this->assertEqualsCanonicalizing(['10.00 SAR', '20.00 €'], $totals);
    }

    private function company(string $name, ?string $currency): Company
    {
        $company = Company::create(['name' => $name, 'email' => str($name)->slug().'@example.test', 'is_active' => true]);
        if ($currency) {
            CompanySetting::withoutGlobalScopes()->updateOrCreate(['company_id' => $company->id], ['currency' => $currency]);
        }

        return $company;
    }

    private function admin(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'company_admin']);
        foreach (['create_unit', 'view_any_unit', 'create_project', 'view_any_project'] as $permission) {
            $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($permission, 'web'));
        }

        return $user;
    }
}
