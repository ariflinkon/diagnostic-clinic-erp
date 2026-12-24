<?php

use App\Http\Controllers\MachineController;
use Illuminate\Support\Facades\Route;

// The small connector of a laboratory machine. It can only hand in results: there is nothing here that reads.
Route::post('machine/pair', [MachineController::class, 'pair'])->middleware('throttle:10,1');
Route::post('machine/results', [MachineController::class, 'results']);
Route::get('machine/version', [MachineController::class, 'version']);
