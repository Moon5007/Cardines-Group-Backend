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
            'total' => $items ? (float) $items->sum('total') : null,
            'items' => $items ? OrderProductResource::collection($items) : [],
        ];
    }
}