<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Http\Resources\CategoryResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index()
    {
        return CategoryResource::collection(
            Category::withCount('products')->orderBy('name')->get()
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories,name',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'status' => 'nullable|string|in:active,inactive',
        ]);

        $validated['status'] = $validated['status'] ?? 'active';

        if ($request->hasFile('image')) {
            $validated['image'] = $this->saveImage($request);
        } else {
            unset($validated['image']);
        }

        $category = Category::create($validated);

        return (new CategoryResource($category))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Category $category)
    {
        return new CategoryResource($category->loadCount('products'));
    }

    public function update(Request $request, Category $category)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255',
                       Rule::unique('categories', 'name')->ignore($category->id)],
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'status' => 'nullable|string|in:active,inactive',
        ]);

        $validated['status'] = $validated['status'] ?? ($category->status ?: 'active');

        if ($request->hasFile('image')) {
            $this->deleteImage($category->image);
            $validated['image'] = $this->saveImage($request);
        } else {
            // no new file uploaded: keep the existing image
            unset($validated['image']);
        }

        $category->update($validated);

        return new CategoryResource($category->loadCount('products'));
    }

    public function destroy(Category $category)
    {
        // products.category_id cascades on delete, so deleting would wipe the products too
        if ($category->products()->exists()) {
            return response()->json([
                'message' => 'This category still has products. Move or delete them first.',
            ], 422);
        }

        $this->deleteImage($category->image);
        $category->delete();

        return response()->json([
            'message' => 'Category deleted successfully'
        ]);
    }

    private function saveImage(Request $request): string
    {
        $file = $request->file('image');
        $name = Str::uuid() . '.' . $file->extension();
        $file->move(public_path('images/categories'), $name);

        return $name;
    }

    private function deleteImage(?string $image): void
    {
        if (!filled($image) || str_starts_with($image, 'http')) {
            return;
        }

        if (str_contains($image, '/')) {
            // older uploads saved on the public disk (e.g. categories/abc.jpg)
            Storage::disk('public')->delete($image);
            return;
        }

        $path = public_path('images/categories/' . $image);
        if (is_file($path)) {
            unlink($path);
        }
    }
}