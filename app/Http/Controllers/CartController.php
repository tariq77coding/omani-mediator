<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCartItemRequest;
use App\Http\Requests\UpdateCartItemRequest;
use App\Models\CartItem;
use App\Models\Product;

class CartController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        // التحقق من وجود رقم جوال
        if (! $user->hasPhone()) {
            return redirect()->route('settings.index')
                ->with('error', 'يجب إضافة رقم جوال لإتمام عملية الشراء. يرجى تقديم طلب إضافة رقم جوال من صفحة الإعدادات.');
        }

        $cartItems = CartItem::with(['product.productType', 'product.primaryImage', 'product.images'])
            ->where('user_id', auth()->id())
            ->latest()
            ->get();

        $subtotal = $cartItems->sum(function ($item) {
            return $item->price * $item->quantity;
        });

        $total = $subtotal; // يمكن إضافة الضرائب أو الرسوم هنا

        return view('cart.index', compact('cartItems', 'subtotal', 'total'));
    }

    public function store(StoreCartItemRequest $request)
    {
        $user = auth()->user();

        // التحقق من وجود رقم جوال
        if (! $user->hasPhone()) {
            return back()->withErrors(['phone' => 'يجب إضافة رقم جوال لإتمام عملية الشراء. يرجى تقديم طلب إضافة رقم جوال من صفحة الإعدادات.']);
        }

        $validated = $request->validated();

        $product = Product::findOrFail($validated['product_id']);

        // التحقق من أن المنتج نشط
        if ($product->status !== 'active') {
            return back()->withErrors(['product' => 'المنتج غير متاح حالياً']);
        }

        $quantity = $validated['quantity'] ?? 1;

        // التحقق من وجود المنتج في السلة
        $cartItem = CartItem::where('user_id', auth()->id())
            ->where('product_id', $product->id)
            ->first();

        if ($cartItem) {
            // تحديث الكمية
            $cartItem->update([
                'quantity' => $cartItem->quantity + $quantity,
            ]);
        } else {
            // إضافة جديد
            CartItem::create([
                'user_id' => auth()->id(),
                'product_id' => $product->id,
                'quantity' => $quantity,
                'price' => $product->price,
            ]);
        }

        return back()->with('success', 'تم إضافة المنتج إلى السلة بنجاح');
    }

    public function update(UpdateCartItemRequest $request, CartItem $cartItem)
    {
        $validated = $request->validated();

        $cartItem->update([
            'quantity' => $validated['quantity'],
        ]);

        return back()->with('success', 'تم تحديث الكمية بنجاح');
    }

    public function destroy(CartItem $cartItem)
    {
        // التحقق من أن العنصر يخص المستخدم الحالي
        if ($cartItem->user_id !== auth()->id()) {
            abort(403);
        }

        $cartItem->delete();

        return back()->with('success', 'تم حذف المنتج من السلة بنجاح');
    }

    public function clear()
    {
        CartItem::where('user_id', auth()->id())->delete();

        return back()->with('success', 'تم تفريغ السلة بنجاح');
    }
}
