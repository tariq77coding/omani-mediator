<?php

namespace App\Http\Controllers;

use App\Models\ProductType;
use App\Services\ProductImageService;
use Illuminate\Http\Request;

class ProductTypeController extends Controller
{
    public function __construct(
        protected ProductImageService $imageService
    ) {}

    public function index()
    {
        if (! auth()->user()->isAdmin() && ! auth()->user()->isAssistant()) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        $types = ProductType::orderBy('sort_order')->paginate(15);

        return view('Administration.producttypes', compact('types'));
    }

    public function store(Request $request)
    {
        if (! auth()->user()->isAdmin() && ! auth()->user()->isAssistant()) {
            abort(403, 'غير مصرح لك بإضافة أنواع المنتجات');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:product_types,slug',
            'image' => 'required|image|mimes:jpg,jpeg,png,gif,webp|max:5120',
            'max_free_images' => 'integer|min:0',
            'sort_order' => 'integer|min:0',
            'is_digital' => 'nullable',
            'requires_privacy' => 'nullable',
        ]);

        $validated['is_digital'] = $request->has('is_digital');
        $validated['requires_privacy'] = $request->has('requires_privacy');

        // إنشاء نوع المنتج أولاً للحصول على ID
        $productType = ProductType::create($validated);

        // Handle image upload using ProductImageService مع معرف نوع المنتج والمستخدم
        if ($request->hasFile('image')) {
            $userId = auth()->id();
            $imagePath = $this->imageService->uploadProductTypeImage(
                $request->file('image'),
                $productType->id,
                $userId
            );
            $productType->update(['image' => $imagePath]);
        }

        // إضافة 5 نقاط للمساعد عند إضافة نوع منتج جديد
        if (auth()->user()->account_type === 'assistant') {
            auth()->user()->increment('promotion_score', 5);
        }

        return redirect()->route('producttypes.index')->with('success', 'تم إضافة نوع المنتج بنجاح');
    }

    public function update(Request $request, ProductType $productType)
    {
        if (! auth()->user()->isAdmin() && ! auth()->user()->isAssistant()) {
            abort(403, 'غير مصرح لك بتحديث أنواع المنتجات');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:product_types,slug,'.$productType->id,
            'image' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:5120',
            'max_free_images' => 'integer|min:0',
            'sort_order' => 'integer|min:0',
            'is_digital' => 'nullable',
            'requires_privacy' => 'nullable',
        ]);

        $validated['is_digital'] = $request->has('is_digital');
        $validated['requires_privacy'] = $request->has('requires_privacy');

        // Handle image upload using ProductImageService
        if ($request->hasFile('image')) {
            // Delete old image if exists
            if ($productType->image) {
                $this->imageService->deleteImage($productType->image);
            }

            $userId = auth()->id();
            $imagePath = $this->imageService->uploadProductTypeImage(
                $request->file('image'),
                $productType->id,
                $userId
            );
            $validated['image'] = $imagePath;
        }

        $productType->update($validated);

        return redirect()->route('producttypes.index')->with('success', 'تم تحديث نوع المنتج بنجاح');
    }

    public function destroy(ProductType $productType)
    {
        if (! auth()->user()->isAdmin() && ! auth()->user()->isAssistant()) {
            abort(403, 'غير مصرح لك بحذف أنواع المنتجات');
        }

        // حذف ملف الصورة المرتبط بنوع المنتج
        if ($productType->image) {
            $this->imageService->deleteImage($productType->image);
        }

        // حذف نوع المنتج
        $productType->delete();

        return redirect()->route('producttypes.index')->with('success', 'تم حذف نوع المنتج وصورته بنجاح');
    }

    /**
     * عرض جميع أنواع المنتجات للعامة
     */
    public function publicIndex()
    {
        $productTypes = ProductType::active()
            ->withCount(['products' => function ($query) {
                $query->where('status', 'active')
                    ->where('is_private', false);
            }])
            ->orderBy('sort_order')
            ->get();

        return view('product-types.index', compact('productTypes'));
    }
}
