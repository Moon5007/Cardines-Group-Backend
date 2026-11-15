<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Http\Resources\OrderResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    private const STATUSES = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

    // Admin sees every order; a regular user only sees their own
    public function index(Request $request)
    {
        $query = Order::with(['user', 'orderProducts.product.photos'])->latest();

        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        return OrderResource::collection($query->get());
    }

    // The logged-in user's orders, newest first, with their items
    public function myOrders(Request $request)
    {
        $orders = Order::with('orderProducts.product.photos')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return OrderResource::collection($orders);
    }

    // Checkout
    public function store(Request $request)
    {
        $validated = $request->validate([
            'address' => 'required|string|max:500',
            'contact_number' => 'required|string|max:30',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        // Merge duplicate lines of the same product
        $lines = collect($validated['items'])
            ->groupBy('product_id')
            ->map(fn ($group) => (int) $group->sum('quantity'));

        $order = DB::transaction(function () use ($request, $validated, $lines) {
            $products = Product::whereIn('id', $lines->keys())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Check stock for every line before saving anything
            foreach ($lines as $productId => $quantity) {
                $product = $products[$productId];

                if ($product->stock < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Not enough stock for {$product->name} (only {$product->stock} left).",
                    ]);
                }
            }

            $order = Order::create([
                'user_id' => $request->user()->id,
                'date' => now()->toDateString(),
                'status' => 'pending',
                'address' => $validated['address'],
                'contact_number' => $validated['contact_number'],
            ]);

            foreach ($lines as $productId => $quantity) {
                $product = $products[$productId];

                OrderProduct::create([
                    'order_id' => $order->id,
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'total' => $product->price * $quantity,
                    'contact_number' => $validated['contact_number'],
                ]);

                $product->decrement('stock', $quantity);
            }

            return $order;
        });

        return (new OrderResource($order->load('orderProducts.product.photos')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Order $order)
    {
        $this->authorizeOwnerOrAdmin($request, $order);

        return new OrderResource($order->load(['user', 'orderProducts.product.photos']));
    }

    // Admin: change any of the fields, e.g. just { "status": "shipped" }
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

            // Cancelling puts the items back in stock
            if ($next === 'cancelled' && $current !== 'cancelled') {
                foreach ($order->orderProducts as $line) {
                    Product::where('id', $line->product_id)->increment('stock', $line->quantity);
                }
            }

            $order->update($validated);
        });

        return new OrderResource($order->fresh(['user', 'orderProducts.product.photos']));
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