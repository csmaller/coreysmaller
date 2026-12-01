<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\MusicController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\AudioController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\EpkController;
use App\Http\Controllers\HomePageController;
use App\Http\Controllers\GigController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Authentication routes
Route::prefix('auth')->middleware('rate.limit:auth')->group(function () {
    // Public routes
    Route::post('login', [AuthController::class, 'login']);

    // Protected routes
    Route::middleware('jwt.auth')->group(function () {
        Route::get('profile', [AuthController::class, 'profile']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('logout-all', [AuthController::class, 'logoutAll']);

        Route::middleware('admin')->group(function () {
            Route::get('users', [AuthController::class, 'users']);
            Route::post('users', [AuthController::class, 'storeUser']);
        });
    });
});

Route::post('analytics/views', [AnalyticsController::class, 'store'])->middleware('rate.limit:api');
Route::post('analytics/events', [AnalyticsController::class, 'storeEvent'])->middleware('rate.limit:api');
Route::post('contact', [ContactController::class, 'store'])->middleware('rate.limit:contact');
Route::middleware(['jwt.auth', 'admin'])->group(function () {
    Route::get('contact', [ContactController::class, 'index']);
    Route::post('contact/read', [ContactController::class, 'markReadMany']);
    Route::delete('contact', [ContactController::class, 'destroyMany']);
    Route::post('contact/{id}/read', [ContactController::class, 'markRead']);
});

Route::get('gigs', [GigController::class, 'index']);
Route::middleware(['jwt.auth', 'admin'])->group(function () {
    Route::post('gigs', [GigController::class, 'store']);
    Route::post('gigs/{id}', [GigController::class, 'update']);
    Route::delete('gigs/{id}', [GigController::class, 'destroy']);
});

Route::get('home', [HomePageController::class, 'show']);
Route::put('home', [HomePageController::class, 'update'])->middleware(['jwt.auth', 'admin']);

Route::get('epk', [EpkController::class, 'show']);
Route::get('epk/song-list', [EpkController::class, 'songList']);
Route::middleware(['jwt.auth', 'admin'])->group(function () {
    Route::put('epk', [EpkController::class, 'update']);
    Route::put('epk/songs', [EpkController::class, 'updateSongs']);
    Route::post('epk/images', [EpkController::class, 'storeImages']);
    Route::put('epk/images/order', [EpkController::class, 'reorderImages']);
    Route::post('epk/images/{id}/main', [EpkController::class, 'makeMain']);
    Route::delete('epk/images/{id}', [EpkController::class, 'destroyImage']);
});
Route::get('analytics', [AnalyticsController::class, 'show'])->middleware(['jwt.auth', 'admin']);

// Blog routes
Route::prefix('blog')->group(function () {
    // Public routes
    Route::get('/', [BlogController::class, 'index']);
    Route::get('/recent', [BlogController::class, 'recent']);
    Route::get('/stats', [BlogController::class, 'stats']);
    Route::get('/home', [BlogController::class, 'home']);
    Route::get('/volumes/{slug}', [BlogController::class, 'volume']);
    Route::middleware(['jwt.auth', 'admin'])->group(function () {
        Route::put('/home', [BlogController::class, 'updateHome']);
        Route::get('/volumes', [BlogController::class, 'volumes']);
        Route::put('/volumes', [BlogController::class, 'updateVolume']);
        Route::put('/volumes/order', [BlogController::class, 'reorderVolume']);
        Route::put('/order', [BlogController::class, 'setWordsOrder']);
    });
    Route::get('/{id}', [BlogController::class, 'show']);

    Route::middleware(['jwt.auth', 'rate.limit:write'])->group(function () {
        Route::post('/', [BlogController::class, 'store']);
        Route::patch('/{id}', [BlogController::class, 'update']);
        Route::delete('/{id}', [BlogController::class, 'destroy']);
    });
});


// Music routes
Route::prefix('music')->group(function () {
    // Public routes
    Route::get('/', [MusicController::class, 'index']);
    Route::get('/{id}', [MusicController::class, 'show']);
    Route::patch('/{id}/play', [MusicController::class, 'play']);
    
    // Protected routes
    Route::middleware(['jwt.auth', 'rate.limit:write'])->group(function () {
        Route::post('/', [MusicController::class, 'store']);
        Route::patch('/{id}', [MusicController::class, 'update']);
        Route::delete('/{id}', [MusicController::class, 'destroy']);
    });
});

// Video routes
Route::prefix('video')->group(function () {
    // Public routes
    Route::get('/', [VideoController::class, 'index']);
    Route::get('/validate-youtube', [VideoController::class, 'validateYoutube']);
    Route::get('/by-youtube-id/{youtubeId}', [VideoController::class, 'getByYoutubeId']);
    Route::get('/{id}', [VideoController::class, 'show']);
    Route::post('/{id}/view', [VideoController::class, 'incrementViewCount']);
    
    // Protected routes
    Route::middleware(['jwt.auth', 'rate.limit:write'])->group(function () {
        Route::post('/', [VideoController::class, 'store']);
        Route::patch('/{id}', [VideoController::class, 'update']);
        Route::delete('/{id}', [VideoController::class, 'destroy']);
    });
});

// Audio routes
Route::prefix('audio')->group(function () {
    // Public routes
    Route::get('/', [AudioController::class, 'index']);
    Route::get('/validate-soundcloud', [AudioController::class, 'validateSoundcloud']);
    Route::get('/by-soundcloud-id/{soundcloudId}', [AudioController::class, 'getBySoundcloudId'])
        ->where('soundcloudId', '.+');
    Route::get('/{id}', [AudioController::class, 'show']);
    Route::post('/{id}/play', [AudioController::class, 'play']);
    
    // Protected routes
    Route::middleware(['jwt.auth', 'rate.limit:write'])->group(function () {
        Route::post('/', [AudioController::class, 'store']);
        Route::patch('/{id}', [AudioController::class, 'update']);
        Route::delete('/{id}', [AudioController::class, 'destroy']);
    });
});



// SEO routes
Route::get('/sitemap.xml', [SitemapController::class, 'index']);
Route::get('/robots.txt', [SitemapController::class, 'robots']);
