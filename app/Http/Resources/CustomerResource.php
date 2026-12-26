<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'gstin' => $this->gstin,
            'has_gstin' => ! empty($this->gstin),
            'address_line1' => $this->address_line1,
            'address_line2' => $this->address_line2,
            'city' => $this->city,
            'state_id' => $this->state_id,
            'state' => $this->whenLoaded('state', fn () => $this->state ? [
                'id' => $this->state->id,
                'name' => $this->state->name,
                'gst_code' => $this->state->gst_code,
            ] : null),
            'postal_code' => $this->postal_code,
            'country' => $this->country,
            'phone' => $this->phone,
            'email' => $this->email,
            // Only in the list (Customer::scopeWithDues).
            'outstanding' => $this->when($this->hasAttribute('outstanding'), fn () => round((float) $this->outstanding, 2)),
            'overdue_days' => $this->when($this->hasAttribute('oldest_overdue_due'), fn () => $this->oldest_overdue_due
                ? (int) \Illuminate\Support\Carbon::parse($this->oldest_overdue_due)->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse(\App\Models\Invoice::todayInIndia()))
                : 0),
        ];
    }
}
