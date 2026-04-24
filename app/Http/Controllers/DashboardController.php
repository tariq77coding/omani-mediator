<?php

namespace App\Http\Controllers;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $account = $user->account;

        // إحصائيات المنتجات - استعلام واحد محسّن
        $productStats = $user->products()
            ->selectRaw('
                COUNT(*) as total_products,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as active_products,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as sold_products,
                SUM(CASE WHEN status = ? AND updated_at >= ? THEN price ELSE 0 END) as last_month_sales,
                SUM(CASE WHEN status = ? THEN price ELSE 0 END) as total_sales
            ', ['active', 'sold', 'sold', now()->subMonth(), 'sold'])
            ->first();

        $totalProducts = $productStats->total_products ?? 0;
        $activeProducts = $productStats->active_products ?? 0;
        $soldProducts = $productStats->sold_products ?? 0;
        $lastMonthSales = $productStats->last_month_sales ?? 0;
        $totalSales = $productStats->total_sales ?? 0;

        return view('dashboard', compact(
            'user',
            'account',
            'totalProducts',
            'activeProducts',
            'soldProducts',
            'lastMonthSales',
            'totalSales'
        ));
    }
}
