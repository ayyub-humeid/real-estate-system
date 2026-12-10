<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Unit;
use App\Models\Property;




class Company extends Model
{
    use \App\Models\Concerns\PreventsDeletionWithHistory;

    /** Every company table cascades from companies.id, so a company with business data is deactivated, never deleted. */
    protected function deletionChecks(): array
    {
        $has = fn (string $table): \Closure => fn (): bool => \Illuminate\Support\Facades\DB::table($table)->where('company_id', $this->id)->exists();

        return [
            'properties' => $has('properties'),
            'units' => $has('units'),
            'projects' => $has('projects'),
            'contracts' => $has('contracts'),
            'leases' => $has('leases'),
            'payments' => $has('payments'),
            'acquisitions' => $has('property_acquisitions'),
            'expenses' => $has('expenses'),
            'subscriptions' => $has('subscriptions'),
        ];
    }

    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'logo',
        'is_active',
        'verified',
        'relation',
        'badge',
        'badge_type',
        'hq',
        'branches',
        'rating',
        'years_active',
        'partner_developers',
        'about_title',
        'about_description',
        'about_sub_description',
    ];
    protected $casts = [
        'is_active' => 'boolean',
        'verified' => 'boolean',
        'rating' => 'float',
        'years_active' => 'integer',
    ];

    // Attributes

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function selfParty(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'self_party_id');
    }
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
    public function crmPipelines(): HasMany
    {
        return $this->hasMany(CrmPipeline::class);
    }
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }
    public function offers(): HasMany
    {
        return $this->hasMany(CrmOffer::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(UnitReservation::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function rentalRequests(): HasMany
    {
        return $this->hasMany(RentalRequest::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
    public function units(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(
            Unit::class,      // Final model
            Property::class,  // Intermediate model
            'company_id',     // Foreign key on properties table
            'property_id',    // Foreign key on units table
            'id',             // Local key on companies table
            'id'              // Local key on properties table
        );
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
    public function settings(): HasOne
    {
        return $this->hasOne(CompanySetting::class);
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    public function subscriptionPayments(): HasMany
    {
        return $this->hasManyThrough(SubscriptionPayment::class, Subscription::class);
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscription && $this->subscription->isActive();
    }

    /** Active, in trial, or in the grace days after the end date. */
    public function hasSubscriptionAccess(): bool
    {
        return $this->subscription && $this->subscription->grantsAccess();
    }

    public function getPlanFeature(string $feature, $default = null)
    {
        // Limits keep applying during the grace days.
        if (!$this->hasSubscriptionAccess()) {
            return $default;
        }

        return $this->subscription->plan?->features[$feature] ?? $default;
    }

    public function canAddProperty(): bool
    {
        $limit = $this->getPlanFeature('max_properties');

        if ($limit === null) {
            return true; // Unlimited
        }

        return $this->properties()->count() < $limit;
    }


    public function canAddEmployee(): bool
    {
        $limit = $this->getPlanFeature('max_employees');

        if ($limit === null) {
            return true; // Unlimited
        }

        return $this->employees()->count() < $limit;
    }

    public function canAddUnit(): bool
    {
        $limit = $this->getPlanFeature('max_units');

        if ($limit === null) {
            return true; // Unlimited
        }

        // Count every unit the company owns, including project units that have no property.
        return Unit::withoutGlobalScopes()->where('company_id', $this->id)->count() < $limit;
    }

    /**
     * Only live projects consume a plan slot. A completed, closed or cancelled project
     * stays readable for ever without counting against the limit.
     */
    public function canAddProject(): bool
    {
        $limit = $this->getPlanFeature('max_projects');

        if ($limit === null) {
            return true; // Unlimited
        }

        return Project::withoutGlobalScopes()
            ->where('company_id', $this->id)
            ->whereIn('status', \App\Enums\ProjectStatus::activeValues())
            ->count() < $limit;
    }

    public function canAddUser(): bool
    {
        $limit = $this->getPlanFeature('max_users');

        if ($limit === null) {
            return true; // Unlimited
        }

        return $this->users()->count() < $limit;
    }

    /**
     * Check if the company's active plan includes a boolean feature.
     * Used for feature flags like: maintenance_tracking, rental_requests, etc.
     */
    public function hasFeature(string $feature): bool
    {
        return (bool) $this->getPlanFeature($feature, false);
    }
}
