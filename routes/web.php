<?php

use App\Http\Controllers\OrderController;
use App\Models\Order;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\LoginController;

Route::get('/', function () {
    return view('home');
})->name('home');

Route::get('/menu', function () {
    return view('menu.index');
})->name('menu.index');

Route::get('/login', function () {
    return view('auth.login');
})->middleware('guest')->name('login');

// Process login form submission.
Route::post('/login', [LoginController::class, 'store'])
    ->middleware('guest', 'throttle:10,1')
    ->name('login.store');

// Sign out an authenticated user.
Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

 // Display customer registration form
Route::get('/register', function () {
    return view('auth.register');
})
    ->middleware('guest')
    ->name('register');

        // Customer registration
Route::post('/register', [RegisteredUserController::class, 'store'])
    ->middleware('guest', 'throttle:5,1')
    ->name('register.store');

// All order routes require an authenticated user.
Route::middleware('auth')->group(function () {

    // View permitted orders.
    Route::get('/orders', [OrderController::class, 'index'])
        ->middleware('can:viewAny,' . Order::class)
        ->name('orders.index');

    // View one order.
    Route::get('/orders/{order}', [OrderController::class, 'show'])
        ->whereNumber('order')
        ->middleware('can:view,order')
        ->name('orders.show');

    // Update an order's status.
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])
        ->whereNumber('order')
        ->middleware('can:update,order')
        ->name('orders.update-status');

       
});