<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::with(['productType', 'images', 'user'])
            ->where('status', 'active')
            ->where('is_private', false);

        // Filter by Type
        if ($request->has('product_type_id')) {
            $query->where('product_type_id', $request->product_type_id);
        }

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Sort
        $sortBy = $request->get('sort', 'latest');
        match ($sortBy) {
            'price_low' => $query->orderBy('price', 'asc'),
            'price_high' => $query->orderBy('price', 'desc'),
            'popular' => $query->orderBy('views_count', 'desc'),
            'featured' => $query->orderBy('is_featured', 'desc')->orderByRaw('COALESCE(published_at, created_at) DESC'),
            default => $query->orderByRaw('COALESCE(published_at, created_at) DESC'),
        };

        $products = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $products
        ]);
    }

    public function show($id)
    {
        $product = Product::with(['productType', 'images', 'user'])
            ->where('status', 'active')
            ->where('is_private', false)
            ->findOrFail($id);

        $product->incrementViews();

        // Related Products
        $relatedProducts = Product::with(['productType', 'images'])
            ->where('status', 'active')
            ->where('is_private', false)
            ->where('product_type_id', $product->product_type_id)
            ->where('id', '!=', $product->id)
            ->limit(6)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'product' => $product,
                'related_products' => $relatedProducts
            ]
        ]);
    }
}
