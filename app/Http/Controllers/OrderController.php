<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Http\Resources\OrderResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    private const STATUSES = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

    public function index(Request $request)
    {
        $query = Order::with(['user', 'orderProducts.product.photos', 'orderProducts.variant'])->latest();

        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        return OrderResource::collection($query->get());
    }

    public function myOrders(Request $request)
    {
        $orders = Order::with('orderProducts.product.photos', 'orderProducts.variant')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return OrderResource::collection($orders);
    }

    // Checkout: each item may optionally include variant_id
    public function store(Request $request)
    {
        $validated = $request->validate([
            'address' => 'required|string|max:500',
            'contact_number' => 'required|string|max:30',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.variant_id' => 'nullable|integer|exists:product_variants,id',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $order = DB::transaction(function () use ($request, $validated) {
            $order = Order::create([
                'user_id' => $request->user()->id,
                'date' => now()->toDateString(),
                'status' => 'pending',
                'address' => $validated['address'],
                'contact_number' => $validated['contact_number'],
            ]);

            foreach ($validated['items'] as $line) {
                $product = Product::lockForUpdate()->findOrFail($line['product_id']);
                $variant = !empty($line['variant_id'])
                    ? ProductVariant::lockForUpdate()->where('product_id', $product->id)->findOrFail($line['variant_id'])
                    : null;

                $quantity = $line['quantity'];
                $availableStock = $variant ? $variant->stock : $product->stock;

                if ($availableStock < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Not enough stock for {$product->name} (only {$availableStock} left).",
                    ]);
                }

                $unitPrice = $variant && $variant->price !== null ? $variant->price : $product->price;

                OrderProduct::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'quantity' => $quantity,
                    'total' => $unitPrice * $quantity,
                    'contact_number' => $validated['contact_number'],
                ]);

                // Variant stock is tracked separately from the product's own stock figure
                if ($variant) {
                    $variant->decrement('stock', $quantity);
                } else {
                    $product->decrement('stock', $quantity);
                }
            }

            return $order;
        });

        return (new OrderResource($order->load('orderProducts.product.photos', 'orderProducts.variant')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Order $order)
    {
        $this->authorizeOwnerOrAdmin($request, $order);

        return new OrderResource($order->load(['user', 'orderProducts.product.photos', 'orderProducts.variant']));
    }

    public function update(Request $request, Order $order)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'date' => 'sometimes|required|date',
            'status' => ['sometimes', 'required', Rule::in(self::STATUSES)],
            'address' => 'sometimes|required|string',
            'contact_number' => 'sometimes|required|string|max:50',
        ]);

        DB::transaction(function () use ($order, $validated) {
            $current = strtolower((string) $order->status);
            $next = $validated['status'] ?? $current;

            if ($current === 'cancelled' && $next !== 'cancelled') {
                throw ValidationException::withMessages([
                    'status' => 'A cancelled order cannot be reopened.',
                ]);
            }

            if ($next === 'cancelled' && $current !== 'cancelled') {
                foreach ($order->orderProducts as $line) {
                    if ($line->product_variant_id) {
                        ProductVariant::where('id', $line->product_variant_id)->increment('stock', $line->quantity);
                    } else {
                        Product::where('id', $line->product_id)->increment('stock', $line->quantity);
                    }
                }
            }

            $order->update($validated);
        });

        return new OrderResource($order->fresh(['user', 'orderProducts.product.photos', 'orderProducts.variant']));
    }

    public function destroy(Request $request, Order $order)
    {
        $this->authorizeAdmin($request);

        $order->delete();

        return response()->json([
            'message' => 'Order deleted successfully'
        ]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403, 'Forbidden. Admins only.');
    }

    private function authorizeOwnerOrAdmin(Request $request, Order $order): void
    {
        abort_unless(
            $request->user()->isAdmin() || $order->user_id === $request->user()->id,
            403,
            'Forbidden.'
        );
    }
}