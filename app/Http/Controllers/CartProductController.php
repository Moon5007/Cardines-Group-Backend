<?php

namespace App\Http\Controllers;

use App\Http\Resources\CartProductResource;
use App\Models\Cart;
use App\Models\CartProduct;
use App\Models\Product;
use Illuminate\Http\Request;

class CartProductController extends Controller
{
    // Only the logged-in user's cart items
    public function index(Request $request)
    {
        $items = CartProduct::whereHas('cart', fn ($q) => $q->where('user_id', $request->user()->id))
            ->with('product')
            ->get();

        return CartProductResource::collection($items);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'cart_id' => 'required|exists:carts,id',
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
        ]);

        // The cart must belong to the logged-in user
        $cart = Cart::where('id', $validated['cart_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $product = Product::findOrFail($validated['product_id']);

        if ($product->stock < $validated['quantity']) {
            return response()->json(['message' => 'Not enough stock'], 422);
        }

        // Sets the quantity if the product is already in the cart; total is computed here
        $item = CartProduct::updateOrCreate(
            ['cart_id' => $cart->id, 'product_id' => $product->id],
            [
                'quantity' => $validated['quantity'],
                'total' => $product->price * $validated['quantity'],
            ]
        );

        return new CartProductResource($item->load('product'));
    }

    public function show(Request $request, CartProduct $cartProduct)
    {
        $this->authorizeOwner($request, $cartProduct);

        return new CartProductResource($cartProduct->load('product'));
    }

    public function update(Request $request, CartProduct $cartProduct)
    {
        $this->authorizeOwner($request, $cartProduct);

        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $product = $cartProduct->product;

        if ($product->stock < $validated['quantity']) {
            return response()->json(['message' => 'Not enough stock'], 422);
        }

        $cartProduct->update([
            'quantity' => $validated['quantity'],
            'total' => $product->price * $validated['quantity'],
        ]);

        return new CartProductResource($cartProduct->load('product'));
    }

    public function destroy(Request $request, CartProduct $cartProduct)
    {
        $this->authorizeOwner($request, $cartProduct);

        $cartProduct->delete();

        return response()->json([
            'message' => 'Cart product deleted successfully',
        ]);
    }

    // 403 if this item isn't in one of the user's carts
    private function authorizeOwner(Request $request, CartProduct $cartProduct): void
    {
        abort_unless(
            $cartProduct->cart && $cartProduct->cart->user_id === $request->user()->id,
            403,
            'This cart item does not belong to you.'
        );
    }
}