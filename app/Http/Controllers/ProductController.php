<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductReview;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ProductReviewResource;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    private function salesConstraint(): \Closure
    {
        return fn ($q) => $q->whereHas('order', fn ($o) => $o->where('status', '!=', 'cancelled'));
    }

    public function index(Request $request)
    {
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return ProductResource::collection(
            Product::with(['category', 'photos', 'variants'])
                ->withAvg('reviews', 'rating')
                ->withCount('reviews')
                ->withSum(['orderProducts as total_sold' => $this->salesConstraint()], 'quantity')
                ->withSum(['orderProducts as total_revenue' => $this->salesConstraint()], 'total')
                ->latest()
                ->paginate($perPage)
        );
    }

    public function show(Product $product)
    {
        $product->load(['category', 'photos', 'variants'])
            ->loadAvg('reviews', 'rating')
            ->loadCount('reviews')
            ->loadSum(['orderProducts as total_sold' => $this->salesConstraint()], 'quantity')
            ->loadSum(['orderProducts as total_revenue' => $this->salesConstraint()], 'total');

        return new ProductResource($product);
    }

    // Public: a product's reviews, newest first, 10 per page.
    // Optional ?rating=1..5 filters to one star level; "summary" always counts every star level.
    public function reviews(Request $request, Product $product)
    {
        // Reviews with an empty status count as active (older rows)
        $visible = fn () => ProductReview::where('product_id', $product->id)
            ->where(fn ($q) => $q->where('status', 'active')->orWhereNull('status'));

        $counts = $visible()->selectRaw('rating, COUNT(*) as total')->groupBy('rating')->pluck('total', 'rating');

        $query = $visible()->with('user')->latest();
        if ($request->filled('rating')) {
            $query->where('rating', $request->integer('rating'));
        }

        return ProductReviewResource::collection($query->paginate(10))->additional([
            'summary' => [
                'total' => (int) $counts->sum(),
                'counts' => [
                    5 => (int) ($counts[5] ?? 0),
                    4 => (int) ($counts[4] ?? 0),
                    3 => (int) ($counts[3] ?? 0),
                    2 => (int) ($counts[2] ?? 0),
                    1 => (int) ($counts[1] ?? 0),
                ],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'required|string|max:255|unique:products,sku',
            'price' => 'required|numeric|min:0',
            'category' => 'required|string|max:100',
            'stock' => 'required|integer|min:0',
            'status' => 'nullable|string|max:50',
            'image' => 'nullable|string|max:255',
            'image_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'description' => 'nullable|string',
            'variants' => 'nullable|array',
            'variants.*.option1_name' => 'required_with:variants|string|max:100',
            'variants.*.option1_value' => 'required_with:variants|string|max:100',
            'variants.*.option2_name' => 'nullable|string|max:100',
            'variants.*.option2_value' => 'nullable|string|max:100',
            'variants.*.sku' => 'nullable|string|max:100',
            'variants.*.price' => 'nullable|numeric|min:0',
            'variants.*.stock' => 'nullable|integer|min:0',
        ]);

        $variants = $validated['variants'] ?? null;
        unset($validated['variants']);

        $validated['category_id'] = Category::firstOrCreate(
            ['name' => trim($validated['category'])],
            ['description' => null, 'status' => 'active']
        )->id;
        unset($validated['category']);

        $image = $this->resolveImage($request, $validated['image'] ?? null);
        unset($validated['image'], $validated['image_file']);

        $product = Product::create($validated);
        $this->savePhoto($product, $image);
        $this->saveVariants($product, $variants);

        return (new ProductResource($product->load(['category', 'photos', 'variants'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => ['required', 'string', 'max:255',
                      Rule::unique('products', 'sku')->ignore($product->id)],
            'price' => 'required|numeric|min:0',
            'category' => 'required|string|max:100',
            'stock' => 'required|integer|min:0',
            'status' => 'nullable|string|max:50',
            'image' => 'nullable|string|max:255',
            'image_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'description' => 'nullable|string',
            'variants' => 'nullable|array',
            'variants.*.option1_name' => 'required_with:variants|string|max:100',
            'variants.*.option1_value' => 'required_with:variants|string|max:100',
            'variants.*.option2_name' => 'nullable|string|max:100',
            'variants.*.option2_value' => 'nullable|string|max:100',
            'variants.*.sku' => 'nullable|string|max:100',
            'variants.*.price' => 'nullable|numeric|min:0',
            'variants.*.stock' => 'nullable|integer|min:0',
        ]);

        // Only touch variants when the request actually includes the key,
        // so other code paths that update a product don't wipe its variants
        $variantsProvided = array_key_exists('variants', $validated);
        $variants = $validated['variants'] ?? null;
        unset($validated['variants']);

        $validated['category_id'] = Category::firstOrCreate(
            ['name' => trim($validated['category'])],
            ['description' => null, 'status' => 'active']
        )->id;
        unset($validated['category']);

        $image = $this->resolveImage($request, $validated['image'] ?? null);
        unset($validated['image'], $validated['image_file']);

        $product->update($validated);
        $this->savePhoto($product, $image);

        if ($variantsProvided) {
            $product->variants()->delete();
            $this->saveVariants($product, $variants);
        }

        return new ProductResource($product->load(['category', 'photos', 'variants']));
    }

    public function destroy(Product $product)
    {
        $product->delete();

        return response()->json([
            'message' => 'Product deleted successfully'
        ]);
    }

    public function trendingProducts()
    {
        $products = Product::query()
            ->with(['category', 'photos'])
            ->withSum(['orderProducts as total_sold' => $this->salesConstraint()], 'quantity')
            ->having('total_sold', '>', 0)
            ->orderByDesc('total_sold')
            ->limit(10)
            ->get();

        return ProductResource::collection($products);
    }

    private function resolveImage(Request $request, ?string $image): ?string
    {
        if ($request->hasFile('image_file')) {
            $file = $request->file('image_file');
            $name = Str::uuid() . '.' . $file->extension();
            $file->move(public_path('images/products'), $name);
            return $name;
        }

        return $image;
    }

    private function savePhoto(Product $product, ?string $image): void
    {
        if (!filled($image)) {
            return;
        }

        $photo = $product->photos()->first();

        if ($photo) {
            $photo->update(['photo' => $image]);
        } else {
            $product->photos()->create(['photo' => $image]);
        }
    }

    private function saveVariants(Product $product, ?array $variants): void
    {
        if (!$variants) {
            return;
        }

        foreach ($variants as $v) {
            $product->variants()->create([
                'option1_name' => $v['option1_name'],
                'option1_value' => $v['option1_value'],
                'option2_name' => $v['option2_name'] ?? null,
                'option2_value' => $v['option2_value'] ?? null,
                'sku' => $v['sku'] ?? null,
                'price' => $v['price'] ?? null,
                'stock' => $v['stock'] ?? 0,
            ]);
        }
    }
}