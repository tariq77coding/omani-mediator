<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;
}
// php artisan serve

// php artisan migrate:fresh



// curl -X POST https://whatsapp.hesabaty.app/send-message \
// -H "Content-Type: application/json" \
// -H "x-api-key: my-secret-key" \
// -d '{"number":"96898881054","message":"📲 تم إرسال الرسالة من البوت الأول ✅"}'
// advertisementـid1ـuser_id2.png



// git pull origin main



// git status
// git add .
// git commit -m "message"
// git push origin main