<?php

use App\Http\Controllers\FeedController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\PostViewController;
use App\Http\Controllers\OpmlController;
use App\Http\Controllers\ReaderSessionController;
use App\Http\Controllers\ReadingController;
use App\Http\Controllers\ThumbnailController;
use App\Http\Middleware\ReaderAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(ReaderAccess::class.':public')->group(function () {
    Route::get('/', [PostViewController::class, 'home']);
    Route::get('/t/{tag}', [PostViewController::class, 'tag']);
    Route::get('/f/{feed}', [PostViewController::class, 'feed']);
});
Route::get('/feed', [FeedController::class, 'get'])->middleware(ReaderAccess::class.':status');
Route::get('/storage/thumbs/{feed}/{file}', ThumbnailController::class)
    ->whereNumber('feed')->where('file', '[0-9]+\.(png|jpg|jpeg|webp|gif)')
    ->middleware(ReaderAccess::class.':thumbnail');

Route::prefix('reader')->name('reader.')->group(function () {
    Route::middleware(ReaderAccess::class.':login')->group(function () {
        Route::get('login', [ReaderSessionController::class, 'show'])->name('login');
        Route::post('login', [ReaderSessionController::class, 'login']);
    });
    Route::middleware(ReaderAccess::class.':workspace')->group(function () {
        Route::get('/', [PostViewController::class, 'home'])->name('home');
        Route::get('t/{tag}', [PostViewController::class, 'tag'])->name('tag');
        Route::get('f/{feed}', [PostViewController::class, 'feed'])->whereNumber('feed')->name('feed');
        Route::get('folder/{folder}', [PostViewController::class, 'folder'])->where('folder', '[0-9]+|unfiled');
        Route::post('folders', [OrganizationController::class, 'folders']);
        Route::match(['patch', 'delete'], 'folders/{id}', [OrganizationController::class, 'folders'])->whereNumber('id');
        Route::patch('preferences', [OrganizationController::class, 'preferences']);
        Route::get('article/{kind}/{id}', [ReadingController::class, 'article'])
            ->whereIn('kind', ['posts', 'saves'])->whereNumber('id');
        Route::patch('posts/{id}/state', [ReadingController::class, 'change'])->whereNumber('id')->name('state');
        Route::patch('saves/{id}', [ReadingController::class, 'change'])->whereNumber('id')->name('saved');
        Route::post('mark-read', [ReadingController::class, 'bulk'])->middleware('throttle:12,1,reader-bulk:');
        Route::post('logout', [ReaderSessionController::class, 'logout']);
    });
    Route::get('library/version', [ReadingController::class, 'version'])->middleware(ReaderAccess::class.':poll');
    Route::get('feed/{id}', [FeedController::class, 'get'])->whereNumber('id')
        ->middleware(ReaderAccess::class.':poll');
});

Route::middleware([
    'throttle:30,1',
    \App\Http\Middleware\RssPlusAdmin::class,
])->prefix('manage')->group(function () {
    Route::get('/feeds/opml', [OpmlController::class, 'export']);
    Route::post('/feeds/opml/preview', [OpmlController::class, 'preview']);
    Route::post('/feeds/opml/import', [OpmlController::class, 'import']);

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
