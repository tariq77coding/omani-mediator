<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    /**
     * عرض لوحة التحكم التحليلية
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $dateRange = $request->input('range', '30'); // افتراضي: آخر 30 يوم

        // حساب تواريخ الفترة
        $endDate = Carbon::now();
        $startDate = Carbon::now()->subDays((int) $dateRange);

        // ========== إحصائيات المبيعات ==========
        // إجمالي المبيعات الكلية
        $totalSales = Product::where('user_id', $user->id)
            ->where('status', 'sold')
            ->sum('price');

        // مبيعات الفترة المحددة
        $periodSales = Product::where('user_id', $user->id)
            ->where('status', 'sold')
            ->whereBetween('products.updated_at', [$startDate, $endDate])
            ->sum('price');

        // عدد المنتجات المباعة في الفترة
        $soldCount = Product::where('user_id', $user->id)
            ->where('status', 'sold')
            ->whereBetween('products.updated_at', [$startDate, $endDate])
            ->count();

        // متوسط سعر المبيعات
        $avgSalePrice = Product::where('user_id', $user->id)
            ->where('status', 'sold')
            ->whereBetween('products.updated_at', [$startDate, $endDate])
            ->avg('price') ?? 0;

        // ========== إحصائيات المنتجات ==========
        $totalProducts = Product::where('user_id', $user->id)->count();
        $activeProducts = Product::where('user_id', $user->id)->where('status', 'active')->count();
        $draftProducts = Product::where('user_id', $user->id)->where('status', 'draft')->count();
        $soldProducts = Product::where('user_id', $user->id)->where('status', 'sold')->count();

        // ========== إحصائيات المشاهدات والإعجابات ==========
        $totalViews = Product::where('user_id', $user->id)->sum('views_count');
        $totalFavorites = Product::where('user_id', $user->id)->sum('favorites_count');
        $avgViewsPerProduct = $totalProducts > 0 ? round($totalViews / $totalProducts, 2) : 0;

        // ========== بيانات الرسم البياني الخطي (المبيعات اليومية) ==========
        $dailySales = Product::where('user_id', $user->id)
            ->where('status', 'sold')
            ->whereBetween('products.updated_at', [$startDate, $endDate])
            ->select(
                DB::raw('DATE(products.updated_at) as date'),
                DB::raw('SUM(products.price) as total'),
                DB::raw('COUNT(*) as count')
            )
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $salesChartLabels = [];
        $salesChartData = [];
        $salesChartCount = [];

        // ملء البيانات للفترة الكاملة (حتى لو لم تكن هناك مبيعات)
        $currentDate = $startDate->copy();
        while ($currentDate <= $endDate) {
            $dateStr = $currentDate->format('Y-m-d');
            $salesChartLabels[] = $currentDate->format('d/m');
            $dailyData = $dailySales->firstWhere('date', $dateStr);
            $salesChartData[] = $dailyData ? (float) $dailyData->total : 0;
            $salesChartCount[] = $dailyData ? (int) $dailyData->count : 0;
            $currentDate->addDay();
        }

        // ========== بيانات الرسم البياني الدائري (المبيعات حسب نوع المنتج) ==========
        $salesByType = Product::where('products.user_id', $user->id)
            ->where('products.status', 'sold')
            ->whereBetween('products.updated_at', [$startDate, $endDate])
            ->join('product_types', 'products.product_type_id', '=', 'product_types.id')
            ->select(
                'product_types.name as type_name',
                DB::raw('SUM(products.price) as total'),
                DB::raw('COUNT(*) as count')
            )
            ->groupBy('product_types.id', 'product_types.name')
            ->orderByDesc('total')
            ->get();

        $typeChartLabels = $salesByType->pluck('type_name')->toArray();
        $typeChartData = $salesByType->pluck('total')->map(fn ($value) => (float) $value)->toArray();
        $typeChartCount = $salesByType->pluck('count')->toArray();

        // ========== أفضل المنتجات مبيعاً ==========
        $topSellingProducts = Product::where('user_id', $user->id)
            ->where('status', 'sold')
            ->whereBetween('products.updated_at', [$startDate, $endDate])
            ->select('products.name', 'products.price', 'products.views_count', 'products.updated_at')
            ->orderByDesc('products.price')
            ->limit(10)
            ->get();

        // ========== إحصائيات حسب الشهر (آخر 6 أشهر) ==========
        $monthlySales = Product::where('user_id', $user->id)
            ->where('status', 'sold')
            ->where('products.updated_at', '>=', Carbon::now()->subMonths(6))
            ->select(
                DB::raw('YEAR(products.updated_at) as year'),
                DB::raw('MONTH(products.updated_at) as month'),
                DB::raw('SUM(products.price) as total'),
                DB::raw('COUNT(*) as count')
            )
            ->groupBy('year', 'month')
            ->orderBy('year')
            ->orderBy('month')
            ->get();

        $monthlyChartLabels = [];
        $monthlyChartData = [];

        foreach ($monthlySales as $monthly) {
            $monthName = Carbon::create($monthly->year, $monthly->month, 1)->format('M Y');
            $monthlyChartLabels[] = $monthName;
            $monthlyChartData[] = (float) $monthly->total;
        }

        return view('analytics.dashboard', compact(
            'totalSales',
            'periodSales',
            'soldCount',
            'avgSalePrice',
            'totalProducts',
            'activeProducts',
            'draftProducts',
            'soldProducts',
            'totalViews',
            'totalFavorites',
            'avgViewsPerProduct',
            'salesChartLabels',
            'salesChartData',
            'salesChartCount',
            'typeChartLabels',
            'typeChartData',
            'typeChartCount',
            'topSellingProducts',
            'monthlyChartLabels',
            'monthlyChartData',
            'dateRange',
            'startDate',
            'endDate'
        ));
    }
}
