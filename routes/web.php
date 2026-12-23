<?php

use Illuminate\Support\Facades\Route;
use JuggleGaming\OpenInIde\Http\Controllers\ExchangeController;

// Deliberately outside the "web" and "api" groups: the caller is the IDE, which has no session,
// CSRF token or API key yet. The one-time code is the credential.
Route::post('/open-in-ide/exchange', ExchangeController::class)
    ->middleware('throttle:10,1,open-in-ide')
    ->name('open-in-ide.exchange');

// Compatibility aliases for IDE extensions released before this endpoint existed: the JetBrains plugin and
// the VS Code extension still call these paths. Remove them once both call /open-in-ide/exchange.
Route::post('/api/intellij-open/exchange', ExchangeController::class)
    ->middleware('throttle:10,1,open-in-ide')
    ->name('open-in-ide.exchange.legacy-jetbrains');

Route::post('/vscode-open/exchange', ExchangeController::class)
    ->middleware('throttle:10,1,open-in-ide')
    ->name('open-in-ide.exchange.legacy-vscode');
