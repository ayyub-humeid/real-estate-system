<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterCompanyRequest;
use App\Http\Resources\AgencyResource;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\CompanyRoleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AgencyController extends Controller
{
    /**
     * عرض قائمة الشركات (agencies) مع دعم الفلترة والبحث.
     * نستخدم withoutGlobalScopes() لضمان عدم تطبيق أي scope يقيّد النتائج
     * عندما لا يكون هناك مستخدم مسجّل دخول (public API).
     */
    public function index(Request $request)
    {
        $query = Company::withoutGlobalScopes()->whereRaw('is_active = true');

        // فلترة بالبحث: الاسم، البريد، الهاتف، العنوان، الشركاء
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('partner_developers', 'like', "%{$search}%");
            });
        }

        // فلترة حجم الشركة بناءً على عدد الوحدات
        if ($request->filled('size') && $request->input('size') !== 'Agency Size') {
            $size = $request->input('size');
            $query->withCount('units');
            if ($size === 'Boutique') {
                $query->having('units_count', '<', 200);
            } elseif ($size === 'Enterprise') {
                $query->having('units_count', '>=', 200);
            }
        }

        // فلترة منطقة الخدمة (serviceArea)
        if ($request->filled('serviceArea') && $request->input('serviceArea') !== 'Service Area') {
            $area = $request->input('serviceArea');
            $query->where(function ($q) use ($area) {
                $q->where('hq', 'like', "%{$area}%")
                    ->orWhere('branches', 'like', "%{$area}%");
            });
        }

        // فلترة نوع الشراكة (type)
        if ($request->filled('type')) {
            $type = $request->input('type');
            if (strtolower($type) === 'exclusive') {
                $query->where('badge_type', 'exclusive');
            } elseif (strtolower($type) === 'independent') {
                $query->where('relation', 'like', '%independent%');
            } elseif (strtolower($type) === 'elite developer alliance') {
                $query->where(function ($q) {
                    $q->where('badge_type', 'elite')
                        ->orWhere('partner_developers', 'like', '%Emaar%');
                });
            }
        }

        $companies = $query
            ->withCount(['employees', 'units'])
            ->with([
                'employees' => fn($q) => $q->select('id', 'company_id', 'user_id', 'avatar')->limit(3),
            ])
            ->paginate((int) $request->input('per_page', 10));

        return AgencyResource::collection($companies);
    }

    /**
     * عرض تفاصيل شركة واحدة مع علاقاتها.
     */
    public function show(Company $agency)
    {
        $agency->loadCount(['employees', 'units']);
        $agency->load([
            'employees' => fn($q) => $q->select('id', 'company_id', 'user_id', 'avatar', 'position', 'department', 'status'),
            'units' => fn($q) => $q->with(['property:id,name,address', 'primaryImage'])->limit(20),
        ]);

        return new AgencyResource($agency);
    }
    public function store(RegisterCompanyRequest $request)
    {
        try {
            DB::beginTransaction();

            $data = $request->validated();
            $data['is_active'] = true;

            $authUser = auth('sanctum')->user();

            if ($authUser) {
                if ($authUser->company_id) {
                    return response()->json([
                        'message' => 'You already have an active company associated with your account.',
                    ], 403);
                }
                
                $adminEmail = $authUser->email;
                $adminPhone = $authUser->phone;
                unset($data['password'], $data['password_confirmation']);
            } else {
                $password = $request->post('password');
                unset($data['password'], $data['password_confirmation']);
                
                $adminEmail = $data['email'];
                $adminPhone = $data['phone'];
            }

            // Handle logo upload
            if ($request->hasFile('logo')) {
                $path = $request->file('logo')->store('companies-logos', env('FILESYSTEM_DISK', 's3'));
                $data['logo'] = $path;
            }

            // Prepare company data
            $companyData = $data;
            // Set company email/phone to specific ones if provided, else fallback to admin's
            $companyData['email'] = $data['agency_email'] ?? $adminEmail;
            $companyData['phone'] = $data['agency_phone'] ?? $adminPhone;

            unset($companyData['agency_email'], $companyData['agency_phone']);

            $company = Company::create($companyData);
            $roles = app(CompanyRoleService::class)->provisionDefaults($company);
            app(\App\Services\SubscriptionService::class)->startTrial($company);

            if ($authUser) {
                // Link existing user to the new company
                $authUser->update([
                    'company_id' => $company->id,
                    'role' => 'company_admin',
                ]);
                $authUser->syncRoles([$roles['company_admin']]);
            } else {
                // Create Company Admin User
                $user = User::create([
                    'company_id' => $company->id,
                    'name' => $data['admin_name'],
                    'email' => $adminEmail,
                    'phone' => $adminPhone,
                    'password' => Hash::make($password),
                    'role' => 'company_admin',
                ]);

                // Assign company admin role
                $user->syncRoles([$roles['company_admin']]);
            }

            // Find professional plan or fallback to the first active plan
            $withTrial = filter_var($request->input('with_trial', true), FILTER_VALIDATE_BOOLEAN);

            if ($withTrial) {
                $plan = Plan::where('slug', 'professional')->first() ?? Plan::whereRaw('is_active = true')->first();

                if ($plan) {
                    Subscription::create([
                        'company_id' => $company->id,
                        'plan_id' => $plan->id,
                        'status' => 'trialing',
                        'starts_at' => now(),
                        'trial_ends_at' => now()->addDays(14),
                        'ends_at' => now()->addDays(14),
                    ]);
                }
            }

            DB::commit();

            $company->load('subscription.plan');

            return response()->json([
                'message' => 'Company registered successfully with a 14-day professional subscription.',
                'dashboard_url' => rtrim(env('APP_URL', 'http://localhost'), '/') . '/admin',
                'data' => new AgencyResource($company),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Failed to register company.',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
