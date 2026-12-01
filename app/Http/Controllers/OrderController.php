<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Voucher;
use App\Http\Resources\OrderResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    private const STATUSES = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

    // The only payment method for now: the customer pays in cash when the order arrives
    private const PAYMENT_COD = 'cash_on_delivery';

    public function index(Request $request)
    {
        $query = Order::with(['user', 'payment', 'orderProducts.product.photos', 'orderProducts.variant'])->latest();

        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        return OrderResource::collection($query->get());
    }

    public function myOrders(Request $request)
    {
        $orders = Order::with('payment', 'orderProducts.product.photos', 'orderProducts.variant')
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
            'voucher_id' => 'nullable|integer',
            'voucher_code' => 'nullable|string|max:50', // still accepted, but the website sends voucher_id
            'payment_method' => ['nullable', Rule::in(['cod'])], // cash on delivery is the only option
        ]);

        $order = DB::transaction(function () use ($request, $validated) {
            $order = Order::create([
                'user_id' => $request->user()->id,
                'date' => now()->toDateString(),
                'status' => 'pending',
                'address' => $validated['address'],
                'contact_number' => $validated['contact_number'],
            ]);

            $subtotal = 0;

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

                $subtotal += $unitPrice * $quantity;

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

            // Voucher: the server decides the discount, never the browser
            $discount = 0.0;
            $voucherCode = null;

            if (! empty($validated['voucher_id']) || ! empty($validated['voucher_code'])) {
                $voucher = ! empty($validated['voucher_id'])
                    ? Voucher::find($validated['voucher_id'])
                    : Voucher::whereRaw('LOWER(code) = ?', [strtolower(trim($validated['voucher_code']))])->first();

                if (! $voucher) {
                    throw ValidationException::withMessages(['voucher_id' => 'This voucher does not exist.']);
                }

                if (! $voucher->isUsable()) {
                    throw ValidationException::withMessages([
                        'voucher_id' => $voucher->active ? 'This voucher has expired.' : 'This voucher is no longer active.',
                    ]);
                }

                $discount = $voucher->discountFor((float) $subtotal);

                if ($discount <= 0) {
                    throw ValidationException::withMessages([
                        'voucher_id' => 'Spend at least ₱' . number_format((float) $voucher->min_spend, 2) . ' to use this voucher.',
                    ]);
                }

                $voucherCode = $voucher->code;
            }

            $order->update(['voucher_code' => $voucherCode, 'discount_amount' => $discount]);

            // Cash on delivery: nothing is charged now; the payment is collected when the order arrives
            Payment::create([
                'order_id' => $order->id,
                'payment_type' => self::PAYMENT_COD,
                'amount' => max(0, $subtotal - $discount),
                'status' => 'pending',
            ]);

            return $order;
        });

        return (new OrderResource($order->load('payment', 'orderProducts.product.photos', 'orderProducts.variant')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Order $order)
    {
        $this->authorizeOwnerOrAdmin($request, $order);

        return new OrderResource($order->load(['user', 'payment', 'orderProducts.product.photos', 'orderProducts.variant']));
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

            // Cash on delivery is paid when the order is delivered; a cancelled order is never paid
            if ($next === 'delivered' && $current !== 'delivered') {
                Payment::where('order_id', $order->id)->where('payment_type', self::PAYMENT_COD)->update(['status' => 'paid']);
            } elseif ($next === 'cancelled' && $current !== 'cancelled') {
                Payment::where('order_id', $order->id)->where('status', 'pending')->update(['status' => 'cancelled']);
            }
        });

        return new OrderResource($order->fresh(['user', 'payment', 'orderProducts.product.photos', 'orderProducts.variant']));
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