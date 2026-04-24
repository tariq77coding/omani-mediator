<?php

namespace App\Http\Controllers;

use App\Models\Advertisement;
use App\Models\Product;
use App\Models\ProductType;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        // جلب أنواع المنتجات النشطة
        $productTypes = ProductType::active()->orderBy('sort_order')->get();

        // جلب أفضل 3 أنواع حسب عدد المنتجات
        $topProductTypes = ProductType::active()
            ->withCount(['products' => function ($query) {
                $query->where('status', 'active')
                    ->where('is_private', false);
            }])
            ->orderBy('products_count', 'desc')
            ->orderBy('sort_order', 'asc')
            ->take(3)
            ->get();

        // إذا كان عدد الأنواع أقل من 3، أضف المزيد حتى نصل إلى 3
        if ($topProductTypes->count() < 3) {
            $remainingCount = 3 - $topProductTypes->count();
            $excludedIds = $topProductTypes->pluck('id')->toArray();

            $additionalTypes = ProductType::active()
                ->withCount(['products' => function ($query) {
                    $query->where('status', 'active')
                        ->where('is_private', false);
                }])
                ->whereNotIn('id', $excludedIds)
                ->orderBy('sort_order', 'asc')
                ->take($remainingCount)
                ->get();

            $topProductTypes = $topProductTypes->merge($additionalTypes)->take(3);
        }

        // جلب المنتجات المميزة
        $featuredProducts = Product::with(['productType', 'images', 'user'])
            ->where('status', 'active')
            ->where('is_private', false)
            ->where('is_featured', true)
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->limit(8)
            ->get();

        // جلب المنتجات الجديدة
        $newProducts = Product::with(['productType', 'images', 'user'])
            ->where('status', 'active')
            ->where('is_private', false)
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->limit(12)
            ->get();

        // جلب الأكثر شعبية (حسب views_count)
        $popularProducts = Product::with(['productType', 'images', 'user'])
            ->where('status', 'active')
            ->where('is_private', false)
            ->orderBy('views_count', 'desc')
            ->limit(8)
            ->get();

        // البحث والفلترة
        $query = Product::with(['productType', 'images', 'user'])
            ->where('status', 'active')
            ->where('is_private', false);

        // فلترة حسب النوع
        if ($request->has('type') && $request->type) {
            $query->where('product_type_id', $request->type);
        }

        // البحث في الاسم والوصف
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // الترتيب
        $sortBy = $request->get('sort', 'latest');
        match ($sortBy) {
            'price_low' => $query->orderBy('price', 'asc'),
            'price_high' => $query->orderBy('price', 'desc'),
            'popular' => $query->orderBy('views_count', 'desc'),
            'featured' => $query->orderBy('is_featured', 'desc')->orderByRaw('COALESCE(published_at, created_at) DESC'),
            default => $query->orderByRaw('COALESCE(published_at, created_at) DESC'),
        };

        $allProducts = $query->paginate(24);

        // جلب الإعلانات النشطة للعرض في Hero Section
        $advertisements = Advertisement::active()
            ->ordered()
            ->whereNotNull('image')
            ->take(10)
            ->get();

        return view('welcome', compact(
            'productTypes',
            'topProductTypes',
            'featuredProducts',
            'newProducts',
            'popularProducts',
            'allProducts',
            'advertisements'
        ));
    }

    public function searchSuggestions(Request $request)
    {
        $search = $request->get('search');
        
        if (!$search || strlen($search) < 2) {
            return response()->json([]);
        }

        $products = Product::with(['productType', 'images'])
            ->where('status', 'active')
            ->where('is_private', false)
            ->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('productType', function($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%");
                    });
            })
            ->orderBy('views_count', 'desc')
            ->take(6)
            ->get();

        $suggestions = $products->map(function ($product) {
            // الحصول على الصورة
            $primaryImage = $product->images->where('is_primary', true)->first()
                ?? $product->images->sortBy('sort_order')->first();
            
            $imageUrl = null;
            if ($primaryImage && $primaryImage->image_path) {
                $imageUrl = asset($primaryImage->image_path);
            } else {
                $imageUrl = 'data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'50\' height=\'50\'%3E%3Crect fill=\'%23111827\' width=\'50\' height=\'50\'/%3E%3C/svg%3E';
            }

            return [
                'id' => $product->id,
                'name' => $product->name,
                'price' => number_format($product->price, 3),
                'url' => route('products.public-show', $product),
                'image' => $imageUrl,
                'type' => $product->productType->name ?? 'منتج',
            ];
        });

        return response()->json($suggestions);
    }
}
