<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\DigitalProductCredential;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductType;
use App\Models\User;
use App\Services\ProductImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function __construct(
        protected ProductImageService $imageService
    ) {}

    public function index()
    {
        $user = auth()->user();

        // التحقق من وجود رقم جوال
        if (! $user->hasPhone()) {
            return redirect()->route('settings.index')
                ->with('error', 'يجب إضافة رقم جوال للوصول إلى المنتجات. يرجى تقديم طلب إضافة رقم جوال من صفحة الإعدادات.');
        }

        $products = Product::with(['productType', 'images', 'primaryImage'])
            ->where('user_id', auth()->id())
            ->latest()
            ->get();

        $productTypes = ProductType::active()->orderBy('sort_order')->get();

        return view('admin.products', compact('products', 'productTypes'));
    }

    public function create()
    {
        $user = auth()->user();

        // التحقق من وجود رقم جوال
        if (! $user->hasPhone()) {
            return redirect()->route('settings.index')
                ->with('error', 'يجب إضافة رقم جوال للوصول إلى المنتجات. يرجى تقديم طلب إضافة رقم جوال من صفحة الإعدادات.');
        }

        $productTypes = ProductType::active()->orderBy('sort_order')->get();

        return view('admin.products.create', compact('productTypes'));
    }

    public function edit(Product $product)
    {
        $this->authorize('update', $product);

        $user = auth()->user();

        // التحقق من وجود رقم جوال
        if (! $user->hasPhone()) {
            return redirect()->route('settings.index')
                ->with('error', 'يجب إضافة رقم جوال للوصول إلى المنتجات. يرجى تقديم طلب إضافة رقم جوال من صفحة الإعدادات.');
        }

        $productTypes = ProductType::active()->orderBy('sort_order')->get();
        $product->load(['productType', 'images', 'digitalCredentials']);

        return view('admin.products.edit', compact('product', 'productTypes'));
    }

    public function store(StoreProductRequest $request)
    {
        // التحقق من نوع المنتج
        $productType = ProductType::findOrFail($request->product_type_id);
        $isDigital = $productType->is_digital ?? false;

        $validated = $request->validated();

        return DB::transaction(function () use ($validated, $request, $isDigital) {
        \Log::info('Product Store Request:', [
            'inputs' => $request->except(['password', 'digital_password']),
            'has_file_images' => $request->hasFile('images'),
            'files_count' => $request->hasFile('images') ? count($request->file('images')) : 0,
            'files_indices' => $request->hasFile('images') ? array_keys($request->file('images')) : [],
        ]);

        // إنشاء المنتج
            $product = Product::create([
                'user_id' => auth()->id(),
                'product_type_id' => $validated['product_type_id'],
                'name' => $validated['name'],
                'slug' => Str::slug($validated['name']).'-'.uniqid(),
                'description' => $validated['description'] ?? null,
                'price' => $validated['price'],
                'status' => 'active',
            ]);

            // حفظ بيانات المنتج الرقمي إذا كان منتجاً رقمياً
            if ($isDigital && $request->filled('digital_email') && $request->filled('digital_password')) {
                DigitalProductCredential::create([
                    'user_id' => auth()->id(),
                    'product_id' => $product->id,
                    'email' => $validated['digital_email'],
                    'password' => $validated['digital_password'],
                ]);
            }

            // حفظ الصور باستخدام ProductImageService
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $index => $image) {
                    // حساب رقم الصورة (يبدأ من 1)
                    $imageNumber = $index + 1;

                    $imagePath = $this->imageService->uploadAndProcess(
                        $image,
                        $product->id,
                        $product->user_id,
                        $imageNumber
                    );

                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_path' => $imagePath,
                        'is_primary' => $index === 0,
                        'sort_order' => $index,
                    ]);
                }
            }

            return redirect()->route('products.index')->with('success', 'تم إضافة المنتج بنجاح');
        });
    }

    public function show(Product $product)
    {
        $this->authorize('view', $product);

        $product->load(['productType', 'images', 'digitalCredentials']);

        // إعداد البيانات للإرجاع بدون استخدام primaryImage accessor
        $data = $product->toArray();
        $data['product_type'] = $product->productType ? [
            'id' => $product->productType->id,
            'name' => $product->productType->name,
            'is_digital' => $product->productType->is_digital ?? false,
        ] : null;

        // إضافة بيانات المنتج الرقمي (إذا كان موجوداً)
        if ($product->digitalCredentials && $product->digitalCredentials->canViewCredentials(auth()->id())) {
            $credentials = $product->digitalCredentials;

            // البائع (قبل البيع) يمكنه رؤية كلمة المرور
            // التحقق من أن المستخدم هو البائع الأصلي قبل البيع
            // بعد البيع، user_id في digitalCredentials يُنقل للمشتري، لذا نتحقق من product->user_id
            $isOriginalSeller = $product->user_id === auth()->id() && ! $credentials->is_sold;

            $data['digital_credentials'] = [
                'email' => $credentials->email, // يتم فك التشفير تلقائياً
                'has_credentials' => true,
                'has_password' => ! empty($credentials->password),
            ];

            // إضافة كلمة المرور فقط للبائع الأصلي (قبل البيع) عند التعديل
            if ($isOriginalSeller && ! empty($credentials->password)) {
                $data['digital_credentials']['password'] = $credentials->password; // يتم فك التشفير تلقائياً
            }
        } else {
            $data['digital_credentials'] = [
                'has_credentials' => false,
                'has_password' => false,
            ];
        }

        // إضافة الصور
        $data['images'] = $product->images->map(function ($image) {
            return [
                'id' => $image->id,
                'image_path' => $image->image_path,
                'thumbnail_path' => $image->thumbnail_path,
                'is_primary' => $image->is_primary,
                'sort_order' => $image->sort_order,
            ];
        })->toArray();

        // إذا كان الطلب AJAX أو يريد JSON، نرجع JSON
        if (request()->wantsJson() || request()->ajax()) {
            return response()->json($data);
        }

        // خلاف ذلك نرجع View
        return view('admin.products.show', compact('product'));
    }

    public function update(UpdateProductRequest $request, Product $product)
    {
        $this->authorize('update', $product);

        // التحقق من نوع المنتج
        $isDigital = $product->isDigital();

        $validated = $request->validated();

        // التحقق من كلمة المرور قبل بدء Transaction
        if ($isDigital && $request->filled('digital_password') && ! empty(trim($request->input('digital_password')))) {
            $passwordValue = trim($request->input('digital_password'));
            if (strlen($passwordValue) < 6) {
                return back()->withErrors(['digital_password' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل']);
            }
        }

        return DB::transaction(function () use ($product, $validated, $request, $isDigital) {
            // تحديث بيانات المنتج الأساسية (بدون تغيير product_type_id)
            $product->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'price' => $validated['price'],
                // لا نغير product_type_id - تم إخفاؤه في النموذج
            ]);

            // تحديث بيانات المنتج الرقمي إذا كان منتجاً رقمياً
            if ($isDigital) {
                $credentials = $product->digitalCredentials;

                if ($credentials && $credentials->canBeEdited()) {
                    // تحديث البريد الإلكتروني إذا تم إرساله
                    if ($request->filled('digital_email')) {
                        $credentials->email = $validated['digital_email'];
                    }

                    // تحديث كلمة المرور فقط إذا تم إرسالها (غير فارغة)
                    if ($request->filled('digital_password') && ! empty(trim($validated['digital_password'] ?? ''))) {
                        $passwordValue = trim($validated['digital_password']);
                        $credentials->password = $passwordValue;
                    }

                    // حفظ التغييرات وتسجيل التعديل
                    $credentials->save();
                    $credentials->markAsEdited();
                } elseif (! $credentials && $request->filled('digital_email')) {
                    // إنشاء بيانات جديدة إذا لم تكن موجودة
                    // كلمة المرور مطلوبة فقط عند الإنشاء
                    if (! $request->filled('digital_password') || empty(trim($validated['digital_password'] ?? ''))) {
                        throw new \Illuminate\Validation\ValidationException(
                            validator([], [], ['digital_password' => 'كلمة المرور مطلوبة عند إنشاء بيانات جديدة'])
                        );
                    }

                    $passwordValue = trim($validated['digital_password']);

                    DigitalProductCredential::create([
                        'user_id' => auth()->id(),
                        'product_id' => $product->id,
                        'email' => $validated['digital_email'],
                        'password' => $passwordValue,
                    ]);
                }
            }

            // حذف الصور المحددة للحذف
            if ($request->filled('delete_image_ids')) {
                $deleteIds = array_filter(explode(',', $request->delete_image_ids));
                if (! empty($deleteIds)) {
                    $imagesToDelete = $product->images()->whereIn('id', $deleteIds)->get();

                    foreach ($imagesToDelete as $image) {
                        // حذف الملف من السيرفر باستخدام ProductImageService
                        $this->imageService->deleteImage($image->image_path);

                        // حذف من قاعدة البيانات
                        $image->delete();
                    }
                }
            }

            // إضافة صور جديدة إذا وجدت
            if ($request->hasFile('images')) {
                // حساب رقم الصورة الأول بناءً على عدد الصور الحالية
                $currentImageCount = $product->images()->count();

                foreach ($request->file('images') as $index => $image) {
                    // حساب رقم الصورة (يبدأ من عدد الصور الحالية + 1)
                    $imageNumber = $currentImageCount + $index + 1;

                    $imagePath = $this->imageService->uploadAndProcess(
                        $image,
                        $product->id,
                        $product->user_id,
                        $imageNumber
                    );

                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_path' => $imagePath,
                        'sort_order' => $currentImageCount + $index,
                    ]);
                }
            }

            $product->load(['productType', 'images']);

            if (request()->wantsJson() || request()->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'تم تحديث المنتج بنجاح',
                    'product' => $product,
                ]);
            }

            return redirect()->route('products.index')->with('success', 'تم تحديث المنتج بنجاح');
        });
    }

    public function destroy(Product $product)
    {
        $this->authorize('delete', $product);

        return DB::transaction(function () use ($product) {
            try {
                // تحميل الصور بشكل صريح
                $product->load('images');

                // حذف جميع الصور من السيرفر
                $deletedImagesCount = 0;
                $failedImagesCount = 0;

                if ($product->images->isNotEmpty()) {
                    foreach ($product->images as $image) {
                        // حذف الصورة من السيرفر
                        $deleted = $this->imageService->deleteImage($image->image_path);

                        if ($deleted) {
                            $deletedImagesCount++;
                        } else {
                            $failedImagesCount++;
                            \Log::warning('Failed to delete product image file', [
                                'product_id' => $product->id,
                                'image_id' => $image->id,
                                'image_path' => $image->image_path,
                            ]);
                        }

                        // حذف سجل الصورة من قاعدة البيانات
                        $image->delete();
                    }
                }

                // حذف بيانات المنتج الرقمي إذا كانت موجودة
                if ($product->digitalCredentials) {
                    $product->digitalCredentials->delete();
                }

                // حذف المنتج نفسه
                $product->delete();

                // إعداد رسالة النجاح
                $message = 'تم حذف المنتج بنجاح';
                if ($deletedImagesCount > 0) {
                    $message .= " (تم حذف {$deletedImagesCount} صورة)";
                }
                if ($failedImagesCount > 0) {
                    $message .= " (فشل في حذف {$failedImagesCount} صورة)";
                }

                if (request()->wantsJson() || request()->ajax()) {
                    return response()->json([
                        'success' => true,
                        'message' => $message,
                        'deleted_images' => $deletedImagesCount,
                        'failed_images' => $failedImagesCount,
                    ]);
                }

                return redirect()->route('products.index')->with('success', $message);
            } catch (\Exception $e) {
                \Log::error('Error deleting product', [
                    'product_id' => $product->id,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);

                if (request()->wantsJson() || request()->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'حدث خطأ أثناء حذف المنتج',
                    ], 500);
                }

                return redirect()->route('products.index')
                    ->with('error', 'حدث خطأ أثناء حذف المنتج. يرجى المحاولة مرة أخرى.');
            }
        });
    }

    public function toggleStatus(Product $product)
    {
        $this->authorize('update', $product);

        $product->update([
            'status' => $product->status === 'active' ? 'hidden' : 'active',
        ]);

        $product->load(['productType', 'images']);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'تم تغيير حالة المنتج',
                'product' => $product,
            ]);
        }

        return back()->with('success', 'تم تغيير حالة المنتج');
    }

    /**
     * عرض المنتجات حسب النوع (صفحة عامة)
     */
    public function byType(Request $request, ProductType $productType)
    {
        $query = Product::with(['productType', 'images', 'user'])
            ->where('status', 'active')
            ->where('is_private', false)
            ->where('product_type_id', $productType->id);

        // البحث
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

        $products = $query->paginate(24);

        return view('products.by-type', compact('productType', 'products'));
    }

    /**
     * عرض تفاصيل المنتج (صفحة عامة)
     */
    public function publicShow(Product $product)
    {
        // التحقق من أن المنتج نشط وعام
        if ($product->status !== 'active' || $product->is_private) {
            abort(404, 'المنتج غير موجود أو غير متاح');
        }

        // زيادة عدد المشاهدات
        $product->incrementViews();

        // تحميل العلاقات
        $product->load(['productType', 'images', 'user']);

        // جلب منتجات مشابهة (نفس النوع)
        $relatedProducts = Product::with(['productType', 'images'])
            ->where('status', 'active')
            ->where('is_private', false)
            ->where('product_type_id', $product->product_type_id)
            ->where('id', '!=', $product->id)
            ->limit(6)
            ->get();

        return view('products.show', compact('product', 'relatedProducts'));
    }

    /**
     * عرض صفحة التاجر مع منتجاته (صفحة عامة)
     */
    public function merchantShow(User $user, Request $request)
    {
        // جلب منتجات التاجر النشطة والعامة فقط
        $query = Product::with(['productType', 'images'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('is_private', false);

        // البحث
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

        $products = $query->paginate(24);

        // إحصائيات التاجر
        $totalProducts = $user->products()->where('status', 'active')->where('is_private', false)->count();
        $totalViews = $user->products()->where('status', 'active')->where('is_private', false)->sum('views_count');

        return view('merchant.show', compact('user', 'products', 'totalProducts', 'totalViews'));
    }
}
