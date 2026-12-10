<?php

namespace Tests\Feature;

use App\Enums\{ContractPaymentScheduleStatus, ContractStatus, ContractType};
use App\Filament\Resources\UnitResource\Pages\{ListUnits, ViewUnit};
use App\Services\QuickRentService;
use App\Models\{Company, Contract, ContractTemplate, ContractTemplateVersion, Location, Party, Property, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class QuickRentTest extends TestCase
{
    use RefreshDatabase;

    private const CREATE_ONLY = ['view_any_unit', 'view_unit', 'create_contract', 'view_contract'];

    private const FULL = [...self::CREATE_ONLY, 'submit_contract_version', 'approve_contract_version', 'record_contract_signature', 'generate_contract_pdf', 'activate_contract'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
    }

    public function test_a_signed_lease_is_activated_from_one_form(): void
    {
        [$user, $unit, $data] = $this->fixture(self::FULL);

        Livewire::test(ViewUnit::class, ['record' => $unit->getRouteKey()])
            ->callAction('quickRent', [...$data, 'signed' => true])
            ->assertHasNoActionErrors();

        $contract = Contract::firstOrFail();
        $this->assertSame(ContractStatus::Active, $contract->status);
        $this->assertSame('rented', $unit->fresh()->status);

        $schedule = $contract->paymentSchedules()->firstOrFail();
        $this->assertSame(ContractPaymentScheduleStatus::Issued, $schedule->status);
        $this->assertSame(12, $schedule->installments()->count());
        $this->assertSame('6000.0000', $schedule->total_amount);
    }

    public function test_without_a_signature_only_a_draft_is_saved(): void
    {
        [$user, $unit, $data] = $this->fixture(self::CREATE_ONLY);

        Livewire::test(ListUnits::class)
            ->callTableAction('quickRent', $unit, $data)
            ->assertHasNoTableActionErrors();

        $this->assertSame(ContractStatus::Draft, Contract::firstOrFail()->status);
        $this->assertSame('ready', $unit->fresh()->status);
    }

    public function test_a_term_that_is_not_whole_periods_saves_nothing_and_says_why(): void
    {
        [$user, $unit, $data] = $this->fixture(self::FULL);

        Livewire::test(ViewUnit::class, ['record' => $unit->getRouteKey()])
            ->callAction('quickRent', [...$data, 'rent_frequency' => 'quarterly', 'term_months' => 10])
            ->assertNotified(__('quick_rent.failed'));

        $this->assertSame(0, Contract::count());
    }

    public function test_the_button_needs_permission_to_create_contracts(): void
    {
        [$user, $unit] = $this->fixture(['view_any_unit', 'view_unit']);

        Livewire::test(ViewUnit::class, ['record' => $unit->getRouteKey()])->assertActionHidden('quickRent');
    }

    public function test_a_taken_unit_says_what_is_in_the_way_and_shows_it_in_the_history(): void
    {
        [$user, $unit, $data] = $this->fixture([...self::FULL, 'view_any_contract']);
        Livewire::test(ViewUnit::class, ['record' => $unit->getRouteKey()])->callAction('quickRent', [...$data, 'signed' => true]);
        $number = Contract::firstOrFail()->contract_number;
        // Reproduce a stale status: the unit says ready while a contract is still in force.
        $unit->fresh()->forceFill(['status' => 'ready'])->save();

        $this->assertStringContainsString($number, app(QuickRentService::class)->blocker($unit->fresh()));

        Livewire::test(ListUnits::class)->assertTableActionDisabled('quickRent', $unit);
        Livewire::test(ViewUnit::class, ['record' => $unit->getRouteKey()])
            ->assertActionDisabled('quickRent')
            ->mountAction('history')
            ->assertSee($number)
            ->assertSee('Sami');
    }

    /** @return array{0: User, 1: Unit, 2: array<string, mixed>} */
    private function fixture(array $permissions): array
    {
        $company = Company::create(['name' => 'Rent Co', 'email' => 'rent@example.test']);
        $user = User::factory()->create(['company_id' => $company->id]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($user);

        $location = Location::create(['company_id' => $company->id, 'name' => 'City', 'type' => 'city']);
        $property = Property::create(['company_id' => $company->id, 'location_id' => $location->id, 'name' => 'Property', 'address' => 'Address']);
        $unit = Unit::create(['company_id' => $company->id, 'property_id' => $property->id, 'unit_number' => 'A-1', 'status' => 'ready', 'type' => 'apartment']);
        $tenant = Party::create(['company_id' => $company->id, 'type' => 'person', 'name' => 'Sami', 'is_active' => true]);

        $template = ContractTemplate::create(['company_id' => $company->id, 'name' => 'Lease', 'contract_type' => ContractType::Lease, 'is_active' => true]);
        $version = ContractTemplateVersion::create([
            'company_id' => $company->id, 'contract_template_id' => $template->id, 'version_number' => 1,
            'body' => '<p>{{contract_number}}</p>', 'clauses' => [['type' => 'legal', 'title' => 'Term', 'text' => 'Legal term.']],
            'created_by' => $user->id,
        ]);

        return [$user, $unit, [
            'tenant_party_id' => $tenant->id,
            'template_version_id' => $version->id,
            'rent_amount' => 500,
            'currency' => 'USD',
            'rent_frequency' => 'monthly',
            'start_date' => today()->toDateString(),
            'term_months' => 12,
        ]];
    }
}
