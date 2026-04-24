<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;

class MerchantController extends Controller
{
    public function show(Request $request, $id)
    {
        $user = User::findOrFail($id);
        
        // Basic merchant stats
        $totalProducts = $user->products()->where('status', 'active')->where('is_private', false)->count();
        $totalViews = $user->products()->where('status', 'active')->where('is_private', false)->sum('views_count');

        // Products query
        $query = Product::with(['productType', 'images'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('is_private', false);

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $products = $query->latest()->paginate(20);

        return response()->json([
            'success' => true,
            'data' => [
                'merchant' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'profile_photo_url' => $user->profile_photo_url,
                    'is_verified' => $user->isFullyVerified(),
                    'created_at' => $user->created_at,
                    'stats' => [
                        'total_products' => $totalProducts,
                        'total_views' => $totalViews,
                    ]
                ],
                'products' => $products
            ]
        ]);
    }
}
