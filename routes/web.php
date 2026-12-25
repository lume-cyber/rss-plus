<?php

use App\Http\Controllers\FeedController;
use App\Http\Controllers\PostViewController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PostViewController::class, 'home']);
Route::get('/t/{tag}', [PostViewController::class, 'tag']);
Route::get('/f/{feed}', [PostViewController::class, 'feed']);

Route::get('/feed', [FeedController::class, 'get']);

Route::middleware([
    'throttle:30,1',
    \App\Http\Middleware\RssPlusAdmin::class,
])->prefix('manage')->group(function () {
    Route::get('/feeds', [
        \App\Http\Controllers\FeedManagementController::class, 'index',
    ])->name('rssplus.feeds.index');

    Route::post('/feeds/refresh', [
        \App\Http\Controllers\FeedManagementController::class, 'refresh',
    ])->name('rssplus.feeds.refresh');

    Route::post('/feeds', [
        \App\Http\Controllers\FeedManagementController::class, 'save',
    ]);

    Route::delete('/feeds', [
        \App\Http\Controllers\FeedManagementController::class, 'remove',
    ]);
});
