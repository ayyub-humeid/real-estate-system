<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return
        [
            'id' => $this->id,
            'name' => $this->name,
            'slug' =>$this->slug,
            'price'=>$this->price,
            'annual_price'=>$this->annual_price,
            'billing_cycle'=>$this->billing_cycle,
            'trial_days'=>$this->trial_days,
            'is_recommended'=>$this->is_recommended,
            'is_custom'=>$this->is_custom,
            'description' => $this->description,
            'features' => $this->features,
            'subscriptions_count' => $this->whenCounted('subscriptions'),
        ];
    }
}