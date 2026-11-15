<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tokens = $this->resource->getAttribute('tokens_count');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'birthday' => $this->birthday ? Carbon::parse($this->birthday)->format('Y-m-d') : null,
            'gender' => $this->gender,
            // Active = logged in: login creates a token and logout deletes it
            'is_active' => $tokens !== null ? $tokens > 0 : false,
            'created_at' => $this->created_at,
        ];
    }
}