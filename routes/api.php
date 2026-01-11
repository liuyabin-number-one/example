<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AuthController;


Route::prefix('auth')->group(function () {
    Route::post('sms/send', [AuthController::class, 'sendSms']);

    // 手机号+验证码登录
    Route::get('login', [AuthController::class, 'login']);

});

// 需要认证的路由
Route::prefix('auth')->group(function () {
    Route::get('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
    Route::get('refresh', [AuthController::class, 'refresh']);
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
