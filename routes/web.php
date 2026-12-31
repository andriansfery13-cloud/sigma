<?php

use App\Http\Controllers\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::get('/login', fn () => inertia('Login'))->name('login');
Route::post('/login', function (Request $r) {
    if (! Auth::attempt($r->validate(['email' => 'required|email', 'password' => 'required|string']))) {
        return back()->withErrors(['email' => 'Email atau kata sandi keliru.']);
    }
    $r->session()->regenerate();

    return redirect('/dashboard');
})->middleware('throttle:6,1');
Route::middleware('auth')->group(function () {
    Route::post('/logout', function (Request $r) {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/login');
    });
    Route::post('/switch', [Workspace::class, 'change']);
    Route::post('/action/{action}', [Workspace::class, 'act'])->middleware('throttle:90,1');
    Route::get('/media/{id}', [Workspace::class, 'file'])->middleware('signed')->name('asset.private');
    Route::get('/{page}', [Workspace::class, 'show'])->where('page', 'dashboard|contents|calendar|media|inbox|categories|analytics|viral|trends|alerts|complaints|reports|assistant|settings|audit|export');
});
