<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\ArtworkController as AdminArtworkController;
use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CategoryController;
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

Route::get('/', [BlogController::class, 'index'])->name('index');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/dashboard', function () {
        return Inertia::render('Admin/Dashboard');
    })->name('admin.dashboard');
    Route::get('/admin/items', [AdminArtworkController::class, 'index'])->name('admin.item.index');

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
Route::get('/sell-item/{artwork}', [SellController::class, 'show'])->whereNumber('artwork')->name('sell.show');
Route::post('/sell-item', [SellController::class, 'sellItem'])->middleware('throttle:10,1')->name('sell.store');
