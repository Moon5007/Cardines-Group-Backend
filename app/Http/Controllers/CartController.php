<?php

namespace App\Http\Controllers;

use App\Http\Resources\CartResource;
use App\Models\Cart;
use Illuminate\Http\Request;

class CartController extends Controller
{
    // The logged-in user's cart id (created on first use). The React cart calls this.
    public function current(Request $request)
    {
        $cart = Cart::firstOrCreate(['user_id' => $request->user()->id]);

        return response()->json(['id' => $cart->id]);
    }

    // The logged-in user's cart with its items
    public function index(Request $request)
    {
        $cart = Cart::firstOrCreate(['user_id' => $request->user()->id]);

        return new CartResource($cart->load('cartProducts.product'));
    }

    public function show(Request $request, Cart $cart)
    {
        $this->authorizeOwner($request, $cart);

        return new CartResource($cart->load('cartProducts.product'));
    }

    public function destroy(Request $request, Cart $cart)
    {
        $this->authorizeOwner($request, $cart);

        $cart->delete();

        return response()->json([
            'message' => 'Cart deleted successfully',
        ]);
    }

    private function authorizeOwner(Request $request, Cart $cart): void
    {
        abort_unless(
            (int) $cart->user_id === (int) $request->user()->id,
            403,
            'This cart does not belong to you.'
        );
    }
}