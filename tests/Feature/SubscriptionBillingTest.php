<?php

namespace Tests\Feature;

use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\PlanResource\Pages\ViewPlan;
use App\Filament\Resources\SubscriptionResource\Pages\ViewSubscription;
use App\Filament\Resources\SubscriptionResource\RelationManagers\PaymentsRelationManager;
use App\Models\{Company, Plan, Subscription, SubscriptionPayment, User};
use App\Notifications\WorkflowNotification;
use App\Services\SubscriptionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\{Permission, Role};
use Tests\TestCase;

class SubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
    }

    private function plan(string $slug, float $yearly, array $extra = []): Plan
    {
        return Plan::create($extra + [
            'name' => ucfirst($slug), 'slug' => $slug, 'price' => $yearly, 'annual_price' => $yearly,
            'billing_cycle' => 'yearly', 'trial_days' => 30, 'features' => ['max_units' => 50], 'is_active' => true,
        ]);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super_admin', 'web'));

        return $user;
    }

    private function companyEnding(?\DateTimeInterface $endsAt, Plan $plan, string $status = 'active'): Company
    {
        $company = Company::create(['name' => 'Co '.uniqid(), 'email' => uniqid().'@example.test']);
        Subscription::create(['company_id' => $company->id, 'plan_id' => $plan->id, 'status' => $status, 'starts_at' => now()->subYear(), 'ends_at' => $endsAt]);

        return $company;
    }

    public function test_a_bank_transfer_extends_from_the_current_end_date_and_is_recorded_once(): void
    {
        $growth = $this->plan('growth', 1000);
        $company = $this->companyEnding(now()->addDays(10), $this->plan('starter', 700));
        $admin = $this->superAdmin();
        $data = ['plan_id' => $growth->id, 'months' => 12, 'amount' => 1000, 'payment_method' => 'bank_transfer', 'transaction_reference' => 'TRX-1'];

        $payment = app(SubscriptionService::class)->recordPayment($admin, $company, $data);
        app(SubscriptionService::class)->recordPayment($admin, $company, $data);

        $subscription = $company->fresh()->subscription;
        $this->assertSame($growth->id, $subscription->plan_id);
        $this->assertSame('active', $subscription->status);
        // Paying early keeps the 10 days that were left.
        $this->assertSame(now()->addDays(10)->addMonthsNoOverflow(12)->toDateString(), $subscription->ends_at->toDateString());
        $this->assertSame(1, SubscriptionPayment::query()->count());
        $this->assertSame($admin->id, $payment->recorded_by);
        $this->assertSame(12, $payment->months);
    }

    public function test_only_a_platform_admin_can_record_a_payment(): void
    {
        $plan = $this->plan('growth', 1000);
        $company = $this->companyEnding(now()->addDays(10), $plan);
        $user = User::factory()->create(['company_id' => $company->id]);

        $this->expectException(AuthorizationException::class);
        app(SubscriptionService::class)->recordPayment($user, $company, ['plan_id' => $plan->id, 'months' => 12, 'amount' => 1000, 'payment_method' => 'bank_transfer']);
    }

    public function test_record_payment_from_the_companies_list_revives_an_expired_company(): void
    {
        $growth = $this->plan('growth', 1000, ['is_recommended' => true]);
        $company = $this->companyEnding(now()->subMonths(2), $growth, 'expired');
        $this->actingAs($this->superAdmin());

        Livewire::test(ListCompanies::class)
            ->assertTableActionVisible('record_payment', $company)
            ->mountTableAction('record_payment', $company)
            ->assertTableActionDataSet(['plan_id' => $growth->id, 'months' => 12, 'amount' => '1000.00', 'payment_method' => 'bank_transfer'])
            ->setTableActionData(['months' => 6, 'transaction_reference' => 'BANK-77'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors()
            ->assertNotified(__('subscriptions.record.done'));

        $subscription = $company->fresh()->subscription;
        $this->assertSame('active', $subscription->status);
        $this->assertTrue($subscription->isActive());
        $this->assertSame(now()->addMonthsNoOverflow(6)->toDateString(), $subscription->ends_at->toDateString());
        $this->assertSame('500.00', $subscription->payments()->first()->amount);

        // The payment history on the subscription page shows it.
        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $subscription, 'pageClass' => ViewSubscription::class])
            ->assertSuccessful()
            ->assertSee('BANK-77')
            ->assertSee('Bank transfer');
    }

    public function test_a_company_keeps_working_during_the_grace_days_with_a_warning(): void
    {
        $company = $this->companyEnding(now()->subDays(3), $this->plan('growth', 1000));
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole(Role::findOrCreate('plan_test_role', 'web'));

        $this->assertSame('grace', $company->subscription->accessState());
        $this->assertSame(50, $company->getPlanFeature('max_units'));

        $this->actingAs($user)->withSession(['locale' => 'en'])
            ->followingRedirects()
            ->get('/admin')
            ->assertDontSee('Your subscription has expired or is inactive')
            ->assertSee('Your subscription has ended. Access stops on');
    }

    public function test_daily_sync_reminds_admins_once_per_stage_and_expires_after_grace(): void
    {
        Notification::fake();
        $plan = $this->plan('growth', 1000);
        $ending = $this->companyEnding(now()->addDays(6), $plan);
        $admin = User::factory()->create(['company_id' => $ending->id]);
        $admin->assignRole(Role::findOrCreate('company_admin', 'web'));
        $staff = User::factory()->create(['company_id' => $ending->id]);
        $over = $this->companyEnding(now()->subDays(config('subscriptions.grace_days') + 1), $plan);

        $this->artisan('subscriptions:sync')->assertSuccessful();
        $this->artisan('subscriptions:sync')->assertSuccessful();

        Notification::assertSentToTimes($admin, WorkflowNotification::class, 1);
        Notification::assertNotSentTo($staff, WorkflowNotification::class);
        $this->assertSame(7, $ending->subscription->fresh()->reminder_stage);
        $this->assertSame('expired', $over->subscription->fresh()->status);
    }

    public function test_a_new_company_starts_on_the_recommended_plans_trial(): void
    {
        $this->plan('starter', 700);
        $growth = $this->plan('growth', 1000, ['is_recommended' => true, 'trial_days' => 30]);
        $company = Company::create(['name' => 'Fresh', 'email' => 'fresh@example.test']);

        $subscription = app(SubscriptionService::class)->startTrial($company);

        $this->assertSame($growth->id, $subscription->plan_id);
        $this->assertSame('trialing', $subscription->accessState());
        $this->assertSame(30, $subscription->remaining_days);
        // A second call does nothing: one trial per company.
        $this->assertNull(app(SubscriptionService::class)->startTrial($company));
    }

    public function test_the_plan_page_lists_the_features_the_plan_really_has(): void
    {
        $plan = $this->plan('growth', 1000, ['features' => ['max_projects' => 20, 'construction_tracking' => true]]);
        $admin = $this->superAdmin();
        foreach (['view_any_plan', 'view_plan'] as $permission) {
            $admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($admin);

        Livewire::test(ViewPlan::class, ['record' => $plan->getRouteKey()])
            ->assertSuccessful()
            ->assertSee('Construction Tracking')
            ->assertSee('Due Diligence & Acquisition')
            ->assertSee('Max Active Projects')
            ->assertDontSee('Document Management');
    }

    public function test_only_one_plan_is_recommended(): void
    {
        $starter = $this->plan('starter', 700, ['is_recommended' => true]);
        $growth = $this->plan('growth', 1000, ['is_recommended' => true]);

        $this->assertFalse($starter->fresh()->is_recommended);
        $this->assertTrue($growth->fresh()->is_recommended);
    }

    public function test_a_repeated_stripe_confirmation_does_not_double_the_subscription(): void
    {
        $plan = $this->plan('growth', 1000);
        $company = $this->companyEnding(now()->addDays(5), $plan);

        app(SubscriptionService::class)->recordStripePayment($company->id, $plan, 1000, 'USD', 'pi_123');
        app(SubscriptionService::class)->recordStripePayment($company->id, $plan, 1000, 'USD', 'pi_123');

        $this->assertSame(1, SubscriptionPayment::query()->count());
        $this->assertSame(now()->addDays(5)->addMonthsNoOverflow(12)->toDateString(), $company->fresh()->subscription->ends_at->toDateString());
    }
}
