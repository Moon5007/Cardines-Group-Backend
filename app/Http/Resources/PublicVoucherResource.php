<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

// What shoppers get: the offer, but never the secret code
class PublicVoucherResource extends VoucherResource
{
    public function toArray(Request $request): array
    {
        return Arr::except(parent::toArray($request), ['code']);
    }
}