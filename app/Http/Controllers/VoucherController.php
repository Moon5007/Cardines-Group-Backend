<?php

namespace App\Http\Controllers;

use App\Models\Voucher;
use App\Http\Resources\VoucherResource;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VoucherController extends Controller
{
    // Public: only the vouchers a customer can actually use right now
    public function index()
    {
        $vouchers = Voucher::where('active', true)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest()
            ->get();

        return VoucherResource::collection($vouchers);
    }

    // Admin: every voucher, active or not
    public function adminIndex()
    {
        return VoucherResource::collection(Voucher::latest()->get());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50|unique:vouchers,code',
            'discount_type' => ['required', Rule::in(['fixed', 'percent'])],
            'discount_value' => 'required|numeric|min:0.01',
            'min_spend' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'expires_at' => 'nullable|date',
            'active' => 'boolean',
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $voucher = Voucher::create($validated);

        return (new VoucherResource($voucher))->response()->setStatusCode(201);
    }

    public function update(Request $request, Voucher $voucher)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('vouchers', 'code')->ignore($voucher->id)],
            'discount_type' => ['required', Rule::in(['fixed', 'percent'])],
            'discount_value' => 'required|numeric|min:0.01',
            'min_spend' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'expires_at' => 'nullable|date',
            'active' => 'boolean',
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $voucher->update($validated);

        return new VoucherResource($voucher);
    }

    public function destroy(Voucher $voucher)
    {
        $voucher->delete();

        return response()->json(['message' => 'Voucher deleted successfully']);
    }
}