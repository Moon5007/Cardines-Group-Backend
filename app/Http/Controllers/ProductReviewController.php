<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductReview;
use App\Http\Resources\ProductReviewResource;
use Illuminate\Http\Request;

class ProductReviewController extends Controller
{
    // Order statuses that unlock reviewing. Keep in sync with REVIEWABLE_STATUSES in OrderPage.jsx.
    private const REVIEWABLE_STATUSES = ['shipped', 'delivered'];

    public function index()
    {
        return ProductReviewResource::collection(
            ProductReview::with(['user', 'product'])->latest()->get()
        );
    }

    // The signed-in customer's own reviews (the order history page uses this)
    public function mine(Request $request)
    {
        return ProductReviewResource::collection(
            ProductReview::where('user_id', $request->user()->id)->latest()->get()
        );
    }

    // Create a review, or update the customer's existing one for that product.
    // The reviewer is always the signed-in user, never an id sent by the client.
    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'required|string|max:2000',
        ]);

        $user = $request->user();

        $hasOrderedIt = Order::where('user_id', $user->id)
            ->whereIn('status', self::REVIEWABLE_STATUSES)
            ->whereHas('orderProducts', fn ($q) => $q->where('product_id', $validated['product_id']))
            ->exists();

        if (! $hasOrderedIt) {
            return response()->json([
                'message' => 'You can review a product once its order has been shipped or delivered.',
            ], 422);
        }

        $review = ProductReview::updateOrCreate(
            ['user_id' => $user->id, 'product_id' => $validated['product_id']],
            ['rating' => $validated['rating'], 'comment' => $validated['comment']]
        );

        return (new ProductReviewResource($review->load('user')))
            ->response()
            ->setStatusCode($review->wasRecentlyCreated ? 201 : 200);
    }

    public function show(ProductReview $productReview)
    {
        return new ProductReviewResource($productReview->load(['user', 'product']));
    }

    public function update(Request $request, ProductReview $productReview)
    {
        abort_unless($productReview->user_id === $request->user()->id, 403, 'You can only edit your own review.');

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'required|string|max:2000',
        ]);

        $productReview->update($validated);

        return new ProductReviewResource($productReview->load('user'));
    }

    // Admin: post or update a response
    public function respond(Request $request, ProductReview $productReview)
    {
        $validated = $request->validate([
            'response' => 'required|string|max:2000',
        ]);

        $productReview->update(['admin_response' => $validated['response']]);

        return new ProductReviewResource($productReview->load(['user', 'product']));
    }

    // Used by the admin route and by the customer route, so owners and admins only
    public function destroy(Request $request, ProductReview $productReview)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $productReview->user_id === $user->id, 403, 'You can only delete your own review.');

        $productReview->delete();

        return response()->json([
            'message' => 'Product review deleted successfully'
        ]);
    }
}