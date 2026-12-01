<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'option1_name' => $this->option1_name,
            'option1_value' => $this->option1_value,
            'option2_name' => $this->option2_name,
            'option2_value' => $this->option2_value,
            'sku' => $this->sku,
            // null price means "use the product's price"
            'price' => $this->price !== null ? (float) $this->price : (float) $this->product?->price,
            'stock' => $this->stock,
        ];
    }
}