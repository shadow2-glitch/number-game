<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('home');
})->name('home');

Route::view('/status', 'welcome')->name('status');

Route::view('/username', 'username')->name('username.create');

Route::view('/create', 'create')->name('create');
Route::view('/join', 'join')->name('join');
Route::view('/computer', 'computer')->name('computer');

Route::get('/lobby', function (Request $request) {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->query('code', '')));
    $code = mb_substr($code, 0, 6) ?: '------';

    // Player data is loaded by the authenticated polling request. The HTML
    // shell intentionally does not trust names supplied in the URL.
    return view('lobby', [
        'code' => $code,
        'host' => 'You',
        'players' => [],
    ]);
})->name('lobby');

Route::get('/settings', function (Request $request) {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->query('code', '')));
    $code = mb_substr($code, 0, 6) ?: '------';

    $host = mb_substr(trim((string) $request->query('host', '')), 0, 20) ?: 'You';

    return view('settings', [
        'code' => $code,
        'host' => $host,
    ]);
})->name('settings');
