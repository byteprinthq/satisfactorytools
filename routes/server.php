<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use ToolsforSatisfactory\ControlController;
use ToolsforSatisfactory\OverviewController;
use ToolsforSatisfactory\SavesController;
use ToolsforSatisfactory\SettingsController;

// /api/client/servers/{server}/extensions/satisfactorytools. The panel lets every person of a server through: each action checks its own rights.
Route::get('/here', [ControlController::class, 'here']);
Route::get('/', [OverviewController::class, 'show']);
Route::post('/trust', [OverviewController::class, 'trust']);
Route::post('/claim', [OverviewController::class, 'claim']);
Route::post('/signin', [OverviewController::class, 'signIn']);
Route::delete('/link', [OverviewController::class, 'forget']);
Route::post('/name', [OverviewController::class, 'rename']);
Route::post('/player-password', [OverviewController::class, 'playerPassword']);

Route::get('/saves', [SavesController::class, 'index']);
Route::post('/saves', [SavesController::class, 'store']);
Route::post('/saves/load', [SavesController::class, 'load']);
Route::post('/saves/new', [SavesController::class, 'create']);
Route::post('/saves/delete', [SavesController::class, 'delete']);
Route::post('/saves/delete-session', [SavesController::class, 'deleteSession']);
Route::post('/saves/autoload', [SavesController::class, 'autoload']);
Route::get('/saves/download', [SavesController::class, 'download']);
Route::post('/saves/upload', [SavesController::class, 'upload']);
Route::post('/copies/{copy}/restore', [SavesController::class, 'restore'])->whereNumber('copy');
Route::get('/copies/{copy}', [SavesController::class, 'copyDownload'])->whereNumber('copy');
Route::delete('/copies/{copy}', [SavesController::class, 'copyRemove'])->whereNumber('copy');

Route::get('/settings', [SettingsController::class, 'show']);
Route::put('/settings', [SettingsController::class, 'update']);
Route::put('/settings/world', [SettingsController::class, 'world']);

Route::post('/restart', [ControlController::class, 'restart']);
Route::post('/command', [ControlController::class, 'command']);
Route::get('/mods', [ControlController::class, 'mods']);
