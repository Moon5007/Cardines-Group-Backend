<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VoucherResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $label = $this->discount_type === 'percent'
            ? rtrim(rtrim(number_format($this->discount_value, 2), '0'), '.') . '% OFF'
            : '₱' . number_format($this->discount_value, 0) . ' OFF';

        return [
            'id' => $this->id,
            'code' => $this->code,
            'discount_type' => $this->discount_type,
            'discount_value' => (float) $this->discount_value,
            'min_spend' => $this->min_spend !== null ? (float) $this->min_spend : null,
            'max_discount' => $this->max_discount !== null ? (float) $this->max_discount : null,
            'expires_at' => $this->expires_at,
            'active' => $this->active,
            'label' => $label,
        ];
    }
}