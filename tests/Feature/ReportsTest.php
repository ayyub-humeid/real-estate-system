<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\{CollectionsReport, ExpensesReport, ReceivablesReport, UnitInventoryReport};
use App\Models\{Company, Contract, Expense, Party, Payment, Property, User};
use Database\Seeders\DemoRealEstateCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\{Permission, Role};
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private const REPORTS = [CollectionsReport::class, ReceivablesReport::class, UnitInventoryReport::class, ExpensesReport::class];

    public function test_every_report_renders_in_arabic_and_english_and_downloads(): void
    {
        $this->seed(DemoRealEstateCompanySeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($admin);

        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (self::REPORTS as $report) {
                $page = Livewire::test($report)->assertSuccessful()->assertDontSee('reports.');
                // The demo company has contracts and units; payments and expenses are covered below.
                if (in_array($report, [ReceivablesReport::class, UnitInventoryReport::class], true)) {
                    $this->assertNotEmpty($page->instance()->result()['rows'], $report.' has no rows for the demo company');
                }
                $page->callAction('download')->assertFileDownloaded();
            }
        }
    }

    public function test_money_reports_total_per_currency_and_stay_inside_the_company(): void
    {
        $this->seed(DemoRealEstateCompanySeeder::class);
        $contract = Contract::withoutGlobalScopes()->firstOrFail();
        $property = Property::withoutGlobalScopes()->where('company_id', $contract->company_id)->firstOrFail();

        foreach ([['incoming', 1000], ['outgoing', 200]] as [$direction, $amount]) {
            Payment::create([
                'company_id' => $contract->company_id, 'contract_id' => $contract->id, 'direction' => $direction,
                'party_id' => Party::withoutGlobalScopes()->where('company_id', $contract->company_id)->value('id'),
                'amount' => $amount, 'currency' => 'USD', 'payment_date' => now()->toDateString(),
                'payment_method' => 'cash', 'status' => 'completed',
            ]);
        }
        $user = User::factory()->create(['company_id' => $contract->company_id]);
        foreach (['view_any_payment', 'view_any_expense'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($user);
        Expense::create([
            'company_id' => $contract->company_id, 'property_id' => $property->id, 'category' => 'utilities', 'title' => 'Electricity',
            'amount' => 75, 'currency' => 'USD', 'expense_date' => now()->toDateString(), 'status' => 'paid',
        ]);

        $collections = Livewire::test(CollectionsReport::class)->instance()->result();
        $this->assertSame('800.00 $', array_values($collections['totals'])[0]);
        $this->assertSame('1,000.00 $', $collections['rows'][0][3]);
        $this->assertSame('75.00 $', array_values(Livewire::test(ExpensesReport::class)->instance()->result()['totals'])[0]);

        // Another company's user sees none of it.
        $outsider = User::factory()->create(['company_id' => Company::create(['name' => 'Other', 'email' => 'other@example.test'])->id]);
        $outsider->givePermissionTo('view_any_payment');
        $this->actingAs($outsider);
        $this->assertSame([], Livewire::test(CollectionsReport::class)->instance()->result()['rows']);
    }

    public function test_reports_are_hidden_without_the_right_to_see_the_records(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (self::REPORTS as $report) {
            $this->assertFalse($report::canAccess(), $report);
        }
    }
}
