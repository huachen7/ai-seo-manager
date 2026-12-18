<?php

use App\Http\Controllers\GoogleOAuthController;
use Illuminate\Support\Facades\Route;

Route::get('/integrations/google/redirect', [GoogleOAuthController::class, 'redirect']);
Route::get('/integrations/google/callback', [GoogleOAuthController::class, 'callback']);

Route::get('/{any?}', function () {
    $index = public_path('index.html');
    if (! is_file($index)) {
        return response('前端尚未构建。请先运行 npm run build。', 503);
    }

    return response()->file($index);
})->where('any', '^(?!api|horizon|up|integrations).*$');
