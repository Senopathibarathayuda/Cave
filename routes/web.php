<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CafeController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\KategoriController;
use App\Http\Controllers\BahanController;
use App\Http\Controllers\SatuanController;
use App\Http\Controllers\VendorController;
use App\Http\Middleware\RoleMiddleware;

Route::get('/', [CafeController::class,'home']);
Route::get('/login', fn()=>redirect('/cafe/guest/login'))->name('login');
Route::get('/cafe/{role}/{page}', [CafeController::class,'page']);
Route::get('/data/state', [CafeController::class,'state']);
Route::middleware('guest')->group(function(){
    Route::post('/data/login',[CafeController::class,'login'])->middleware('throttle:10,1');
    Route::post('/data/register',[CafeController::class,'register'])->middleware('throttle:5,1');
});
Route::post('/data/logout',[CafeController::class,'logout']);
Route::middleware(RoleMiddleware::class.':owner,warehouse,cashier,customer')->prefix('data')->group(function(){
    Route::post('/profile',[CafeController::class,'profile']);
    Route::post('/password',[CafeController::class,'password']);
    Route::post('/action/{action}',[CafeController::class,'action'])->middleware('throttle:120,1');
});
Route::prefix('data')->middleware(RoleMiddleware::class.':owner')->group(function(){
    Route::apiResource('menu',MenuController::class);
    Route::apiResource('category',KategoriController::class);
    Route::get('/report',[CafeController::class,'report']);
});
Route::prefix('data')->middleware(RoleMiddleware::class.':warehouse')->group(function(){
    Route::apiResource('ingredient',BahanController::class);
    Route::apiResource('unit',SatuanController::class);
    Route::apiResource('vendor',VendorController::class);
});
