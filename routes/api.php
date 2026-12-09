<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ComputerGameController;
use App\Http\Controllers\GameApiController;
use App\Http\Controllers\ResearchExportController;
use App\Http\Controllers\RoomController;
use Illuminate\Support\Facades\Route;

Route::post('/game/round', [GameApiController::class, 'round'])->middleware('throttle:60,1');
Route::post('/game/validate', [GameApiController::class, 'validate'])->middleware('throttle:120,1');

Route::post('/accounts', [AccountController::class, 'claim'])->middleware('throttle:30,1');
Route::get('/accounts/me', [AccountController::class, 'me']);
Route::get('/accounts/search', [AccountController::class, 'search'])->middleware('throttle:60,1');
Route::get('/leaderboard', [AccountController::class, 'leaderboard']);
Route::get('/research/records.csv', ResearchExportController::class)->middleware('throttle:10,1');

Route::post('/computer/matches', [ComputerGameController::class, 'createMatch'])->middleware('throttle:30,1');
Route::get('/computer/matches/{id}', [ComputerGameController::class, 'showMatch'])->whereNumber('id');
Route::post('/computer/matches/{id}/continue', [ComputerGameController::class, 'continueMatch'])->middleware('throttle:30,1')->whereNumber('id');
Route::post('/computer/matches/{id}/quit', [ComputerGameController::class, 'quitMatch'])->middleware('throttle:30,1')->whereNumber('id');
Route::post('/computer/games', [ComputerGameController::class, 'create'])->middleware('throttle:30,1');
Route::get('/computer/games/{id}', [ComputerGameController::class, 'show'])->whereNumber('id');
Route::post('/computer/games/{id}/submit', [ComputerGameController::class, 'submit'])->middleware('throttle:60,1')->whereNumber('id');

Route::post('/rooms', [RoomController::class, 'create'])->middleware('throttle:30,1');
Route::post('/rooms/{code}/join', [RoomController::class, 'join'])->middleware('throttle:30,1');
Route::get('/rooms/{code}/state', [RoomController::class, 'state']);
Route::post('/rooms/{code}/start', [RoomController::class, 'start'])->middleware('throttle:30,1');
Route::post('/rooms/{code}/submit', [RoomController::class, 'submit'])->middleware('throttle:60,1');
Route::post('/rooms/{code}/leave', [RoomController::class, 'leave'])->middleware('throttle:60,1');
Route::post('/rooms/{code}/settings', [RoomController::class, 'updateSettings'])->middleware('throttle:30,1');
Route::post('/rooms/{code}/cancel', [RoomController::class, 'cancel'])->middleware('throttle:30,1');
Route::post('/rooms/{code}/end', [RoomController::class, 'end'])->middleware('throttle:30,1');
Route::post('/rooms/{code}/reset', [RoomController::class, 'reset'])->middleware('throttle:30,1');
Route::get('/rooms/{code}/history', [RoomController::class, 'history']);
Route::post('/rooms/{code}/ready', [RoomController::class, 'ready'])->middleware('throttle:60,1');
Route::post('/rooms/{code}/mic', [RoomController::class, 'mic'])->middleware('throttle:60,1');
Route::post('/rooms/{code}/signals', [RoomController::class, 'sendSignal'])->middleware('throttle:180,1');
Route::get('/rooms/{code}/signals', [RoomController::class, 'signals']);
