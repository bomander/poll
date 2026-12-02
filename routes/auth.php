<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Lärarinloggning med boma.nu-kontot (bomander/boma-laravel): GET /auth/boma
// och /auth/boma/callback. Vem som släpps in avgör App\Identity\EnkatUserResolver.
Route::bomaIdentity();

Route::middleware('guest')->group(function () {
    Route::get('login', function () {
        return redirect()->route('boma.identity.redirect');
    })->name('login');

    Route::post('login', function () {
        abort(404);
    });
});

Route::middleware('auth')->group(function () {
    Route::post('logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    })->name('logout');
});
