<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Models\{Contract, Unit};
use Database\Seeders\DemoRealEstateCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Demo data must obey the same rule as the app: a unit under an active contract is sold or rented. */
class DemoDataUnitStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_unit_with_an_active_contract_is_sold_or_rented(): void
    {
        $this->seed(DemoRealEstateCompanySeeder::class);

        $contracts = Contract::withoutGlobalScopes()->where('status', ContractStatus::Active->value)->whereNotNull('unit_id')->get();
        $this->assertNotEmpty($contracts);

        foreach ($contracts as $contract) {
            $unit = Unit::withoutGlobalScopes()->findOrFail($contract->unit_id);
            $this->assertSame($contract->contract_type->isSale() ? 'sold' : 'rented', $unit->status, "{$contract->contract_number} on {$unit->unit_number}");
        }
    }
}
