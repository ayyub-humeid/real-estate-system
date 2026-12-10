<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use \App\Models\Concerns\PreventsDeletionWithHistory;

    protected function deletionChecks(): array
    {
        return [
            'subscriptions' => fn (): bool => \Illuminate\Support\Facades\DB::table('subscriptions')->where('plan_id', $this->id)->exists(),
        ];
    }

    protected $fillable = [
        'name',
        'slug',
        'description',
        'price',
        'annual_price',
        'trial_days',
        'billing_cycle',
        'features',
        'is_active',
        'is_recommended',
        'is_custom',
        'sort_order',
    ];

    protected $casts = [
        'features' => 'array',
        'is_active' => 'boolean',
        'is_recommended' => 'boolean',
        'is_custom' => 'boolean',
        'price' => 'decimal:2',
        'annual_price' => 'decimal:2',
        'trial_days' => 'integer',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        // Only one plan can carry the "Recommended" mark.
        static::saved(function (Plan $plan): void {
            if ($plan->is_recommended && $plan->wasChanged('is_recommended') || $plan->is_recommended && $plan->wasRecentlyCreated) {
                static::query()->whereKeyNot($plan->id)->where('is_recommended', true)->update(['is_recommended' => false]);
            }
        });
    }

    public function subscriptions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** The price of a full year on this plan. */
    public function yearlyPrice(): float
    {
        if ($this->annual_price !== null) {
            return (float) $this->annual_price;
        }

        return $this->billing_cycle === 'yearly' ? (float) $this->price : (float) $this->price * 12;
    }

    /** What a given number of months costs, pro rata from the yearly price. */
    public function priceForMonths(int $months): float
    {
        return round($this->yearlyPrice() * $months / 12, 2);
    }
}
