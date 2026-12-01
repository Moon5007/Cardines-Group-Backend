<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $items = $this->relationLoaded('orderProducts') ? $this->orderProducts : null;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'customer' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null),
            'date' => $this->date,
            'status' => $this->status,
            'address' => $this->address,
            'contact_number' => $this->contact_number,
            'created_at' => $this->created_at,
            'subtotal' => $items ? (float) $items->sum('total') : null,
            // Only admins see which code was used; customers just see the discount
            'voucher_code' => $request->user()?->isAdmin() ? $this->voucher_code : null,
            'discount_amount' => (float) $this->discount_amount,
            // What the customer pays: items minus the voucher
            'total' => $items ? max(0, (float) $items->sum('total') - (float) $this->discount_amount) : null,
            'payment_method' => $this->relationLoaded('payment') ? $this->payment?->payment_type : null,
            'payment_status' => $this->relationLoaded('payment') ? $this->payment?->status : null,
            'items' => $items ? OrderProductResource::collection($items) : [],
        ];
    }
}