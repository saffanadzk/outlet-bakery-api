<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Kategori;
use App\Models\Produk;
use App\Support\ApiMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = Kategori::orderBy('sort_order')->orderBy('name')->get();

        return response()->json([
            'categories' => $categories->map(fn (Kategori $cat) => [
                'id' => (string) $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'description' => $cat->description,
                'sort_order' => (int) $cat->sort_order,
            ])->values(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user();
        $isStaff = $user && $user->hasRole('cashier', 'owner');
        $includeUnpublished = $isStaff && $request->boolean('include_unpublished');

        $query = Produk::with('kategori')->orderBy('name');

        if (! $includeUnpublished) {
            $query->where('is_published', true);
        }

        if ($category = trim((string) $request->query('category', ''))) {
            $query->whereHas('kategori', function ($q) use ($category) {
                $q->where('name', $category)->orWhere('slug', $category);
            });
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where('name', 'like', '%' . $search . '%');
        }

        $products = $query->get();

        return response()->json([
            'products' => $products->map(fn (Produk $p) => ApiMapper::product($p))->values(),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $user = auth('sanctum')->user();
        $isStaff = $user && $user->hasRole('cashier', 'owner');

        $product = Produk::with('kategori')->find($id);
        if (! $product || (! $product->is_published && ! $isStaff)) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        return response()->json([
            'product' => ApiMapper::product($product),
        ]);
    }
}
