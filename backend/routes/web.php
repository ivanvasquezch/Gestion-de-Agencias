<?php

use App\Http\Controllers\Identity\SessionController;
use App\Http\Middleware\AssignApiTrace;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/login', [SessionController::class, 'login'])
    ->middleware([AssignApiTrace::class, 'throttle:login'])->name('session.login');
Route::post('/logout', [SessionController::class, 'logout'])
    ->middleware([AssignApiTrace::class, 'auth:web'])->name('session.logout');
