<?php

namespace App\Http\Controllers;

use App\Models\Advertisement;

class AdvertisementController extends Controller
{
    /**
     * عرض تفاصيل الإعلان
     */
    public function show(Advertisement $advertisement)
    {
        // تحميل العلاقات
        $advertisement->load(['user', 'linkable']);

        return view('advertisements.show', compact('advertisement'));
    }
}
