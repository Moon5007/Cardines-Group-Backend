<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $image = $this->image;

        if (!$image) {
            $imageUrl = null;
        } elseif (str_starts_with($image, 'http')) {
            $imageUrl = $image;
        } elseif (str_contains($image, '/')) {
            // older uploads saved on the public disk
            $imageUrl = Storage::disk('public')->url($image);
        } else {
            $imageUrl = asset('images/categories/' . $image);
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'status' => $this->status ?: 'active',
            'image' => $image,
            'image_url' => $imageUrl,
            'products_count' => $this->whenCounted('products'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}