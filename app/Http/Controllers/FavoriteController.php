<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFavoriteRequest;
use App\Models\Favorite;
use App\Models\Product;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    public function index()
    {
        $favorites = Favorite::with(['product.productType', 'product.primaryImage', 'product.images'])
            ->where('user_id', auth()->id())
            ->latest()
            ->get();

        return view('favorites.index', compact('favorites'));
    }

    public function store(StoreFavoriteRequest $request)
    {
        $validated = $request->validated();

        $product = Product::findOrFail($validated['product_id']);

        // التحقق من عدم وجود المنتج في المفضلة
        $exists = Favorite::where('user_id', auth()->id())
            ->where('product_id', $product->id)
            ->exists();

        if ($exists) {
            return back()->with('info', 'المنتج موجود بالفعل في المفضلة');
        }

        Favorite::create([
            'user_id' => auth()->id(),
            'product_id' => $product->id,
        ]);

        // تحديث عداد الإعجابات
        $product->increment('favorites_count');

        return back()->with('success', 'تم إضافة المنتج إلى المفضلة بنجاح');
    }

    public function destroy(Favorite $favorite)
    {
        // التحقق من أن العنصر يخص المستخدم الحالي
        if ($favorite->user_id !== auth()->id()) {
            abort(403);
        }

        $product = $favorite->product;

        $favorite->delete();

        // تحديث عداد الإعجابات
        if ($product && $product->favorites_count > 0) {
            $product->decrement('favorites_count');
        }

        return back()->with('success', 'تم إزالة المنتج من المفضلة بنجاح');
    }

    public function toggle(Request $request)
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
        ]);

        $favorite = Favorite::where('user_id', auth()->id())
            ->where('product_id', $validated['product_id'])
            ->first();

        $product = Product::findOrFail($validated['product_id']);

        if ($favorite) {
            $favorite->delete();
            if ($product->favorites_count > 0) {
                $product->decrement('favorites_count');
            }

            return response()->json(['status' => 'removed', 'message' => 'تم إزالة المنتج من المفضلة']);
        } else {
            Favorite::create([
                'user_id' => auth()->id(),
                'product_id' => $product->id,
            ]);
            $product->increment('favorites_count');

            return response()->json(['status' => 'added', 'message' => 'تم إضافة المنتج إلى المفضلة']);
        }
    }
}
