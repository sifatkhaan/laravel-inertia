<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\ArtworkController as AdminArtworkController;
use App\Http\Controllers\Artist\ApplicationController as ArtistApplicationController;
use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SellController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Loaded by bootstrap/app.php with the "web" middleware group.
|
*/

Route::get('/', HomeController::class)->name('index');
Route::post('/locale', [LocaleController::class, 'update'])->middleware('throttle:30,1')->name('locale.update');

// Sign up, log in, password reset
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:6,1');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']); // rate limited per account in LoginRequest

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')->name('verification.send');

    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:6,1');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1')->name('profile.password');
});

// Becoming an artist (step 1.1). Needs a confirmed email: artists are paid, so the account must be real.
Route::get('/artists/join', [ArtistApplicationController::class, 'join'])->name('artist.join');
Route::middleware(['auth', 'verified'])->prefix('artist/apply')->name('artist.apply.')->controller(ArtistApplicationController::class)->group(function () {
    Route::get('/', 'resume')->name('resume');
    Route::get('/profile', 'profile')->name('profile');
    Route::post('/profile', 'saveProfile')->name('profile.save');
    Route::get('/samples', 'samples')->name('samples');
    Route::post('/samples', 'saveSamples')->name('samples.save');
    Route::post('/media', 'upload')->middleware('throttle:60,1')->name('media');
    Route::delete('/media/{media}', 'removeUpload')->name('media.destroy');
    // Where money goes and who the artist is: password asked again first (config auth.password_timeout).
    Route::middleware('password.confirm')->group(function () {
        Route::get('/payout', 'payout')->name('payout');
        Route::post('/payout', 'savePayout')->middleware('throttle:10,1')->name('payout.save');
        Route::get('/identity', 'identity')->name('identity');
        Route::post('/identity', 'saveIdentity')->middleware('throttle:10,1')->name('identity.save');
        Route::get('/identity/document/{side}', 'identityDocument')->middleware('throttle:30,1')->name('identity.document');
    });
    Route::get('/agreement', 'agreement')->name('agreement');
    Route::post('/agreement', 'submit')->middleware('throttle:10,1')->name('agreement.submit');
    Route::get('/status', 'status')->name('status');
});

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/dashboard', function () {
        return Inertia::render('Admin/Dashboard');
    })->name('admin.dashboard');
    Route::get('/admin/items', [AdminArtworkController::class, 'index'])->name('admin.item.index');
    Route::inertia('/admin/design', 'Admin/DesignSystem')->name('admin.design');
    Route::get('/admin/activity', [ActivityLogController::class, 'index'])
        ->middleware('permission:' . Permission::ViewActivityLog->value)->name('admin.activity');

    Route::middleware('permission:' . Permission::ManageCatalog->value)->group(function () {
        Route::get('/admin/item/create', [AdminArtworkController::class, 'create'])->name('admin.item.create');
        Route::post('/admin/item/store', [AdminArtworkController::class, 'store'])->name('admin.item.store');
        Route::post('/admin/item/upload-video', [AdminArtworkController::class, 'uploadVideo'])->name('admin.item.uploadVideo');
    });

    Route::middleware('permission:' . Permission::ManageContent->value)->group(function () {
        Route::get('/blogs/create', [BlogController::class, 'create'])->name('blogs.create');
        Route::post('/blogs', [BlogController::class, 'store'])->name('blogs.store');
    });
});

// Public pages
Route::get('/blog-list', [BlogController::class, 'blogs'])->name('blogs.list');
Route::get('/blogs/{blog}', [BlogController::class, 'show'])->name('blogs.show');
Route::get('/items/{artwork}', [ArtworkController::class, 'show'])->whereNumber('artwork')->name('items.show');
Route::get('/category/{category}', [CategoryController::class, 'index'])->whereNumber('category')->name('categories.index');
// Quick sale (replaced by the real cart in Phase 3). Signed-in buyers only, so nobody can empty stock anonymously.
Route::middleware('auth')->group(function () {
    Route::get('/sell-item/{artwork}', [SellController::class, 'show'])->whereNumber('artwork')->name('sell.show');
    Route::post('/sell-item', [SellController::class, 'sellItem'])->middleware('throttle:10,1')->name('sell.store');
});
