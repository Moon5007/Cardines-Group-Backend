<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'product_id' => $this->product_id,
            'product_variant_id' => $this->product_variant_id,
            'quantity' => $this->quantity,
            'total' => $this->total,
            'price' => $this->quantity > 0
                ? round($this->total / $this->quantity, 2)
                : 0,
            'contact_number' => $this->contact_number,
            'product' => $this->whenLoaded('product', fn () => new ProductResource($this->product)),
            'variant' => $this->whenLoaded('variant', fn () => $this->variant ? [
                'id' => $this->variant->id,
                'label' => trim(
                    ($this->variant->option1_name ? "{$this->variant->option1_name}: {$this->variant->option1_value}" : '') .
                    ($this->variant->option2_name ? " / {$this->variant->option2_name}: {$this->variant->option2_value}" : '')
                ),
            ] : null),
        ];
    }
}