<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Company;

class PlanAndSubscriptionSeeder extends Seeder
{
    /** Core modules every company gets on every plan — not gated. */
    private const CORE = [
        'maintenance_tracking' => true,
        'rental_requests'      => true,
        'expense_tracking'     => true,
    ];

    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'For a small developer or agency running up to two live projects.',
                'price' => 700.00,
                'annual_price' => 700.00,
                'trial_days' => 30,
                'billing_cycle' => 'yearly',
                'features' => self::CORE + [
                    'max_projects' => 2,
                    'max_properties' => 5,
                    'max_units' => 50,
                    'max_users' => 5,
                    'max_employees' => 5,
                    'construction_tracking' => false,
                    'due_diligence' => false,
                    'advanced_reports' => false,
                    'export_data' => true,
                ],
                'is_active' => true,
                'is_recommended' => false,
                'is_custom' => false,
                'sort_order' => 1,
            ],
            [
                'name' => 'Growth',
                'slug' => 'growth',
                'description' => 'Recommended for a developer running several projects with a full sales and finance team.',
                'price' => 1000.00,
                'annual_price' => 1000.00,
                'trial_days' => 30,
                'billing_cycle' => 'yearly',
                'features' => self::CORE + [
                    'max_projects' => 20,
                    'max_properties' => 50,
                    'max_units' => 600,
                    'max_users' => 30,
                    'max_employees' => 40,
                    'construction_tracking' => true,
                    'due_diligence' => false,
                    'advanced_reports' => false,
                    'export_data' => true,
                ],
                'is_active' => true,
                'is_recommended' => true,
                'is_custom' => false,
                'sort_order' => 2,
            ],
            [
                'name' => 'Unlimited',
                'slug' => 'unlimited',
                'description' => 'Every feature with no limits on projects, properties, units or users.',
                'price' => 1500.00,
                'annual_price' => 1500.00,
                'trial_days' => 30,
                'billing_cycle' => 'yearly',
                'features' => self::CORE + [
                    'max_projects' => null,
                    'max_properties' => null,
                    'max_units' => null,
                    'max_users' => null,
                    'max_employees' => null,
                    'construction_tracking' => true,
                    'due_diligence' => true,
                    'advanced_reports' => true,
                    'export_data' => true,
                ],
                'is_active' => true,
                'is_recommended' => false,
                'is_custom' => false,
                'sort_order' => 3,
            ],
            [
                // Agreed with the company directly; the price is set when its payment is recorded.
                'name' => 'Custom',
                'slug' => 'custom',
                'description' => 'Tailored limits, onboarding and support for large groups. Contact us.',
                'price' => 0,
                'annual_price' => null,
                'trial_days' => 0,
                'billing_cycle' => 'yearly',
                'features' => self::CORE + [
                    'max_projects' => null,
                    'max_properties' => null,
                    'max_units' => null,
                    'max_users' => null,
                    'max_employees' => null,
                    'construction_tracking' => true,
                    'due_diligence' => true,
                    'advanced_reports' => true,
                    'export_data' => true,
                ],
                'is_active' => true,
                'is_recommended' => false,
                'is_custom' => true,
                'sort_order' => 4,
            ],
        ];

        foreach ($plans as $planData) {
            Plan::updateOrCreate(['slug' => $planData['slug']], $planData);
        }

        // Drop the replaced plans; keep (inactive) only one a company is still subscribed to.
        $old = Plan::whereIn('slug', ['basic', 'professional', 'enterprise', 'business']);
        (clone $old)->doesntHave('subscriptions')->get()->each->delete();
        $old->update(['is_active' => false]);

        $growth = Plan::where('slug', 'growth')->first();
        $starter = Plan::where('slug', 'starter')->first();

        foreach (Company::all() as $company) {
            if ($company->subscription()->exists()) {
                continue;
            }

            if ($company->name === 'Emaar Properties') {
                Subscription::create([
                    'company_id' => $company->id,
                    'plan_id' => $growth->id,
                    'status' => 'active',
                    'starts_at' => now()->subMonths(1),
                    'ends_at' => now()->addMonths(11),
                ]);
            } elseif ($company->name === 'Damac Properties') {
                Subscription::create([
                    'company_id' => $company->id,
                    'plan_id' => $starter->id,
                    'status' => 'active',
                    'starts_at' => now()->subDays(5),
                    'ends_at' => now()->addDays(25),
                ]);
            }
        }
    }
}
