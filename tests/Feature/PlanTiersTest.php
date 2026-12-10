<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use Database\Seeders\PlanAndSubscriptionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanTiersTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_three_tiers_with_yearly_price_and_trial(): void
    {
        $this->seed(PlanAndSubscriptionSeeder::class);

        // The "Custom" plan is contact-us and sits outside the sold tiers.
        $active = Plan::where('is_active', true)->where('is_custom', false)->orderBy('price')->get();

        $this->assertSame(['starter', 'growth', 'unlimited'], $active->pluck('slug')->all());
        $this->assertSame([700.0, 1000.0, 1500.0], $active->map(fn ($p) => (float) $p->price)->all());
        $this->assertTrue($active->every(fn ($p) => $p->billing_cycle === 'yearly' && (float) $p->annual_price === (float) $p->price));
        $this->assertTrue($active->every(fn ($p) => $p->trial_days === 30));
        $this->assertSame([2, 20, null], $active->map(fn ($p) => $p->features['max_projects'])->all());
    }

    public function test_every_plan_includes_the_core_modules(): void
    {
        $this->seed(PlanAndSubscriptionSeeder::class);

        foreach (Plan::where('is_active', true)->get() as $plan) {
            foreach (['maintenance_tracking', 'rental_requests', 'expense_tracking'] as $feature) {
                $this->assertTrue($plan->features[$feature], "{$plan->slug} must include {$feature}");
            }
            // Documents are wired into contracts, acquisitions and units, so they are never plan-gated.
            $this->assertArrayNotHasKey('document_management', $plan->features);
        }
    }

    public function test_unlimited_has_no_property_or_unit_limit_and_starter_does(): void
    {
        $this->seed(PlanAndSubscriptionSeeder::class);

        $unlimited = Company::create(['name' => 'Big Co', 'email' => 'big@example.test']);
        $starter = Company::create(['name' => 'Small Co', 'email' => 'small@example.test']);

        foreach ([[$unlimited, 'unlimited'], [$starter, 'starter']] as [$company, $slug]) {
            Subscription::create([
                'company_id' => $company->id,
                'plan_id' => Plan::where('slug', $slug)->value('id'),
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => now()->addMonth(),
            ]);
        }

        $this->assertNull($unlimited->fresh()->getPlanFeature('max_units'));
        $this->assertSame(50, $starter->fresh()->getPlanFeature('max_units'));
        $this->assertSame(2, $starter->fresh()->getPlanFeature('max_projects'));
        $this->assertTrue($starter->fresh()->hasFeature('export_data'));
    }
}
