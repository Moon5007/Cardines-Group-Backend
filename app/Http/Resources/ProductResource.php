<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $photo = $this->photos->first()?->photo;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'price' => $this->price,
            'category' => $this->relationLoaded('category')
                ? $this->getRelation('category')?->name
                : $this->getAttribute('category'),
            'category_id' => $this->category_id,
            'stock' => $this->stock,
            'status' => $this->status,
            'image' => $photo,
            'image_url' => $photo
                ? (str_starts_with($photo, 'http') ? $photo : asset('images/products/' . $photo))
                : null,
            'photos' => $this->photos->map(fn ($p) => [
                'id' => $p->id,
                'url' => str_starts_with($p->photo, 'http') ? $p->photo : asset('images/products/' . $p->photo),
            ])->values(),

            'description' => $this->description,

            // null when no reviews exist yet, so the frontend can show "No ratings yet"
            'rating' => $this->reviews_avg_rating !== null ? round((float) $this->reviews_avg_rating, 1) : null,
            'reviews_count' => (int) ($this->reviews_count ?? 0),

            // 0 when nothing has sold yet
             // 0 when nothing has sold yet
            'total_sold' => (int) ($this->total_sold ?? 0),
            'total_revenue' => (float) ($this->total_revenue ?? 0),

            'variants' => $this->whenLoaded('variants', fn () => ProductVariantResource::collection($this->variants)),

        ];
    }
}