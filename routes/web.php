<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\ArtistController as AdminArtistProfileController;
use App\Http\Controllers\Admin\CommissionSettingsController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Artist\OrderController as ArtistOrderController;
use App\Http\Controllers\CustomerOrderController;
use App\Http\Controllers\Admin\MessageReviewController;
use App\Http\Controllers\Admin\LedgerController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\PageController as AdminPageController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\Admin\MoneyRulesController;
use App\Http\Controllers\Admin\CommissionDepositController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Auth\StaffVerifyController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\ReturnController;
use App\Http\Controllers\Artist\EarningsController as ArtistEarningsController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\ViewingController;
use App\Http\Controllers\GuestCheckoutController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\ShippingSettingsController;
use App\Http\Controllers\Admin\ArtworkController as AdminArtworkController;
use App\Http\Controllers\Admin\ArtworkReviewController as AdminArtworkReviewController;
use App\Http\Controllers\Artist\ApplicationController as ArtistApplicationController;
use App\Http\Controllers\Artist\AgreementController as ArtistAgreementController;
use App\Http\Controllers\Artist\ArtworkController as ArtistArtworkController;
use App\Http\Controllers\Artist\ArtworkPrintController as ArtistArtworkPrintController;
use App\Http\Controllers\Artist\CommissionController as ArtistCommissionController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\Artist\ArtworkVideoController as ArtistArtworkVideoController;
use App\Http\Controllers\Artist\ArtworkObjectController as ArtistArtworkObjectController;
use App\Http\Controllers\Artist\DashboardController as ArtistDashboardController;
use App\Http\Controllers\ArtistPageController;
use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\AddressController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\CopyrightController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\Admin\CopyrightController as AdminCopyrightController;
use App\Http\Controllers\Admin\FeedbackController as AdminFeedbackController;
use App\Http\Controllers\Artist\FeedbackController as ArtistFeedbackController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\SitemapController;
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
Route::post('/locale', [LocaleController::class, 'update'])->middleware('throttle:30,1,locale')->name('locale.update');

// Sign up, log in, password reset
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:6,1,register');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1,login-ip'); // also 5 tries per account in LoginRequest

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:6,1,forgot')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1,reset')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1,verify'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1,verify-send')->name('verification.send');

    // The code step of a team member's sign-in (step 6.4).
    Route::get('/admin/verify', [StaffVerifyController::class, 'show'])->middleware('throttle:20,1,staff-verify-page')->name('staff.verify');
    Route::post('/admin/verify', [StaffVerifyController::class, 'store'])->middleware('throttle:10,1,staff-verify');
    Route::post('/admin/verify/resend', [StaffVerifyController::class, 'resend'])->middleware('throttle:3,1,staff-verify-resend')->name('staff.verify.resend');

    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:6,1,confirm-password');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->middleware('throttle:10,1,profile')->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1,password')->name('profile.password');
    // Ask for the account to be deleted, or take that back (privacy policy).
    Route::post('/profile/deletion', [\App\Http\Controllers\AccountDeletionController::class, 'store'])->middleware('throttle:5,1,account-deletion')->name('profile.deletion');
    Route::delete('/profile/deletion', [\App\Http\Controllers\AccountDeletionController::class, 'destroy'])->middleware('throttle:10,1,account-deletion-undo')->name('profile.deletion.undo');
});

// Becoming an artist (step 1.1). Needs a confirmed email: artists are paid, so the account must be real.
Route::get('/artists/join', [ArtistApplicationController::class, 'join'])->name('artist.join');
Route::middleware(['auth', 'verified'])->prefix('artist/apply')->name('artist.apply.')->controller(ArtistApplicationController::class)->group(function () {
    Route::get('/', 'resume')->name('resume');
    Route::get('/profile', 'profile')->name('profile');
    Route::post('/profile', 'saveProfile')->middleware('throttle:20,1,apply-profile')->name('profile.save');
    Route::get('/samples', 'samples')->name('samples');
    Route::post('/samples', 'saveSamples')->middleware('throttle:20,1,apply-samples')->name('samples.save');
    Route::post('/media', 'upload')->middleware('throttle:60,1,artist-media')->name('media');
    Route::delete('/media/{media}', 'removeUpload')->middleware('throttle:60,1,artist-media-remove')->name('media.destroy');
    // Where money goes and who the artist is: password asked again first (config auth.password_timeout).
    Route::middleware('password.confirm')->group(function () {
        Route::get('/payout', 'payout')->name('payout');
        Route::post('/payout', 'savePayout')->middleware('throttle:10,1,payout')->name('payout.save');
        Route::get('/identity', 'identity')->name('identity');
        Route::post('/identity', 'saveIdentity')->middleware('throttle:10,1,identity')->name('identity.save');
        Route::get('/identity/document/{side}', 'identityDocument')->middleware('throttle:30,1,identity-document')->name('identity.document');
    });
    Route::get('/fee', 'fee')->name('fee');
    Route::post('/fee', 'saveFee')->middleware('throttle:10,1,fee')->name('fee.save');
    // Few tries a minute, so coupon codes can't be guessed.
    Route::post('/fee/coupon', 'applyCoupon')->middleware('throttle:6,1,coupon')->name('fee.coupon');
    Route::delete('/fee/coupon', 'removeCoupon')->middleware('throttle:10,1,coupon-remove')->name('fee.coupon.remove');
    Route::get('/agreement', 'agreement')->name('agreement');
    Route::post('/agreement', 'submit')->middleware('throttle:10,1,agreement')->name('agreement.submit');
    Route::get('/status', 'status')->name('status');
});

// The artist's own panel (step 1.6): approved artists only, checked on every request.
Route::middleware(['auth', 'verified', 'artist'])->prefix('artist')->name('artist.')->group(function () {
    Route::get('/', [ArtistDashboardController::class, 'index'])->name('dashboard');
    Route::get('/agreement', [ArtistAgreementController::class, 'show'])->name('agreement');
    Route::post('/agreement', [ArtistAgreementController::class, 'store'])->middleware('throttle:10,1,artist-agreement')->name('agreement.accept');

    // The artist's own artworks (step 2.1). The controller scopes every query to this artist.
    Route::controller(ArtistArtworkController::class)->prefix('artworks')->name('artworks.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/earning', 'earning')->middleware('throttle:60,1,artist-earning')->name('earning');
        Route::post('/', 'store')->middleware('throttle:20,1,artist-artwork')->name('store');
        Route::get('/{artwork}/edit', 'edit')->whereNumber('artwork')->name('edit');
        Route::put('/{artwork}', 'update')->whereNumber('artwork')->middleware('throttle:30,1,artist-artwork')->name('update');
        Route::delete('/{artwork}', 'destroy')->whereNumber('artwork')->middleware('throttle:20,1,artist-artwork')->name('destroy');
        Route::post('/{artwork}/images', 'uploadImage')->whereNumber('artwork')->middleware('throttle:40,1,artist-artwork-image')->name('images.store');
        Route::delete('/{artwork}/images/{media}', 'removeImage')->whereNumber(['artwork', 'media'])->middleware('throttle:40,1,artist-artwork-image')->name('images.destroy');
        Route::post('/{artwork}/images/{media}/main', 'mainImage')->whereNumber(['artwork', 'media'])->middleware('throttle:40,1,artist-artwork-image')->name('images.main');
        Route::post('/{artwork}/submit', 'submit')->whereNumber('artwork')->middleware('throttle:10,1,artist-artwork-status')->name('submit');
        Route::post('/{artwork}/withdraw', 'withdraw')->whereNumber('artwork')->middleware('throttle:10,1,artist-artwork-status')->name('withdraw');
        Route::post('/{artwork}/archive', 'archive')->whereNumber('artwork')->middleware('throttle:10,1,artist-artwork-status')->name('archive');
        Route::post('/{artwork}/sold-elsewhere', 'soldElsewhere')->whereNumber('artwork')->middleware('throttle:10,1,artist-artwork-status')->name('sold-elsewhere');
        Route::delete('/{artwork}/sold-elsewhere', 'notSoldElsewhere')->whereNumber('artwork')->middleware('throttle:10,1,artist-artwork-status')->name('not-sold-elsewhere');
        Route::post('/{artwork}/restore', 'restore')->whereNumber('artwork')->middleware('throttle:10,1,artist-artwork-status')->name('restore');
    });

    // Custom artworks asked for by customers (step 5.5).
    Route::controller(ArtistCommissionController::class)->prefix('commissions')->name('commissions.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('throttle:30,1,artist-commission')->group(function () {
            Route::put('/settings', 'settings')->name('settings');
            Route::post('/{commission}/quote', 'quote')->whereNumber('commission')->name('quote');
            Route::post('/{commission}/decline', 'decline')->whereNumber('commission')->name('decline');
            Route::post('/{commission}/attach', 'attach')->whereNumber('commission')->name('attach');
            Route::post('/{commission}/withdraw', 'withdraw')->whereNumber('commission')->name('withdraw');
        });
    });

    // Prints of an artwork (step 5.5): open or numbered editions, sold and sent by the artist.
    Route::controller(ArtistArtworkPrintController::class)->prefix('artworks/{artwork}/prints')->whereNumber('artwork')->name('artworks.prints.')
        ->middleware('throttle:30,1,artist-print')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{print}', 'update')->whereNumber('print')->name('update');
        });

    // The artwork's video (step 2.3): sent in pieces, then made into a marked 720p copy by the queue.
    Route::controller(ArtistArtworkVideoController::class)->prefix('artworks/{artwork}/video')->whereNumber('artwork')->name('artworks.video.')->group(function () {
        Route::post('/uploads', 'start')->middleware('throttle:10,1,artist-video-start')->name('start');
        Route::get('/uploads/{upload}', 'show')->whereAlphaNumeric('upload')->middleware('throttle:60,1,artist-video-status')->name('show');
        Route::post('/uploads/{upload}', 'chunk')->whereAlphaNumeric('upload')->middleware('throttle:150,1,artist-video-chunk')->name('chunk');
        Route::delete('/{media}', 'destroy')->whereNumber('media')->middleware('throttle:20,1,artist-video-start')->name('destroy');
    });

    // Sculptures and crafts (step 2.4): a 3D model and 12-36 photos for the 360° view.
    Route::controller(ArtistArtworkObjectController::class)->prefix('artworks/{artwork}')->whereNumber('artwork')->name('artworks.')->group(function () {
        Route::post('/model', 'uploadModel')->middleware('throttle:10,1,artist-model')->name('model.store');
        Route::delete('/model', 'removeModel')->middleware('throttle:20,1,artist-model')->name('model.destroy');
        Route::post('/spin', 'uploadSpin')->middleware('throttle:120,1,artist-spin')->name('spin.store');
        Route::delete('/spin/{media}', 'removeSpin')->whereNumber('media')->middleware('throttle:120,1,artist-spin')->name('spin.destroy');
        Route::delete('/spin', 'clearSpin')->middleware('throttle:20,1,artist-spin')->name('spin.clear');
    });

    // The artist's orders (step 3.5): only their own parcels of orders that are going ahead.
    Route::middleware('permission:' . Permission::FulfilOwnOrders->value)->controller(ArtistOrderController::class)
        ->prefix('orders')->name('orders.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{shipment}', 'show')->whereNumber('shipment')->name('show');
            Route::get('/{shipment}/slip.pdf', 'slip')->whereNumber('shipment')->middleware('throttle:10,1,artist-slip')->name('slip');
            Route::get('/{shipment}/photos/{media}', 'photo')->whereNumber(['shipment', 'media'])->middleware('throttle:120,1,artist-parcel-photo')->name('photo');
            Route::middleware('throttle:30,1,artist-parcel')->group(function () {
                Route::post('/{shipment}/confirm', 'confirm')->whereNumber('shipment')->name('confirm');
                Route::post('/{shipment}/decline', 'decline')->whereNumber('shipment')->name('decline');
                Route::post('/{shipment}/pack', 'pack')->whereNumber('shipment')->name('pack');
                Route::post('/{shipment}/ship', 'ship')->whereNumber('shipment')->name('ship');
            });
            // White-glove (step 3.8): the artist hands it over and enters the customer's code. Tight limit; the code also counts tries.
            Route::post('/{shipment}/handover', 'handover')->whereNumber('shipment')->middleware('throttle:10,1,artist-handover')->name('handover');
        });

    // The artist's own money (step 4.1), read only.
    Route::get('/earnings', [ArtistEarningsController::class, 'index'])->name('earnings');
    Route::get('/earnings/export/{kind}', [ArtistEarningsController::class, 'export'])->whereIn('kind', ['sales', 'ledger'])
        ->middleware('throttle:10,1,artist-report')->name('earnings.export');
    // Withdrawals (step 4.2): only free money, one open request at a time.
    Route::middleware('permission:' . Permission::RequestPayouts->value)->group(function () {
        Route::post('/earnings/withdraw', [ArtistEarningsController::class, 'withdraw'])->middleware('throttle:5,1,artist-withdraw')->name('earnings.withdraw');
        Route::post('/payouts/{payout}/cancel', [ArtistEarningsController::class, 'cancel'])->whereNumber('payout')->middleware('throttle:10,1,artist-payout-cancel')->name('payouts.cancel');
        // Automatic withdrawals: send now with the emailed code, or stop it; turn them on or off.
        Route::post('/payouts/{payout}/confirm', [ArtistEarningsController::class, 'confirm'])->whereNumber('payout')->middleware('throttle:5,1,artist-payout-confirm')->name('payouts.confirm');
        Route::post('/payouts/{payout}/stop', [ArtistEarningsController::class, 'stop'])->whereNumber('payout')->middleware('throttle:10,1,artist-payout-cancel')->name('payouts.stop');
        Route::post('/earnings/automatic', [ArtistEarningsController::class, 'automatic'])->middleware('throttle:10,1,artist-payout-auto')->name('earnings.automatic');
    });

    // Reviews and questions about this artist's work (step 5.1).
    Route::get('/feedback', [ArtistFeedbackController::class, 'index'])->name('feedback.index');
    Route::middleware('throttle:30,1,artist-feedback')->group(function () {
        Route::post('/reviews/{review}/reply', [ArtistFeedbackController::class, 'reply'])->whereNumber('review')->name('reviews.reply');
        Route::post('/questions/{question}/answer', [ArtistFeedbackController::class, 'answer'])->whereNumber('question')->name('questions.answer');
        Route::post('/questions/{question}/set-aside', [ArtistFeedbackController::class, 'setAside'])->whereNumber('question')->name('questions.setAside');
    });

    // Talking and dealing on the platform (step 3.9). Every query is scoped to this artist.
    Route::get('/messages', [MessageController::class, 'artistIndex'])->name('messages.index');
    Route::get('/messages/{conversation}', [MessageController::class, 'artistShow'])->whereNumber('conversation')->name('messages.show');
    Route::post('/messages/{conversation}', [MessageController::class, 'artistReply'])->whereNumber('conversation')->middleware('throttle:20,1,artist-message')->name('messages.reply');
    Route::get('/offers', [OfferController::class, 'artistIndex'])->name('offers.index');
    Route::middleware('throttle:30,1,artist-offer')->group(function () {
        Route::post('/offers/{offer}/accept', [OfferController::class, 'accept'])->whereNumber('offer')->name('offers.accept');
        Route::post('/offers/{offer}/reject', [OfferController::class, 'reject'])->whereNumber('offer')->name('offers.reject');
        Route::post('/offers/{offer}/counter', [OfferController::class, 'counter'])->whereNumber('offer')->name('offers.counter');
    });
    Route::get('/viewings', [ViewingController::class, 'artistIndex'])->name('viewings.index');
    Route::middleware('throttle:30,1,artist-viewing')->group(function () {
        Route::post('/viewings/{viewing}/confirm', [ViewingController::class, 'confirm'])->whereNumber('viewing')->name('viewings.confirm');
        Route::post('/viewings/{viewing}/decline', [ViewingController::class, 'decline'])->whereNumber('viewing')->name('viewings.decline');
    });
});

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/dashboard', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('admin.dashboard');
    Route::get('/admin/items', [AdminArtworkController::class, 'index'])->name('admin.item.index');
    Route::inertia('/admin/design', 'Admin/DesignSystem')->name('admin.design');
    Route::get('/admin/activity', [ActivityLogController::class, 'index'])
        ->middleware('permission:' . Permission::ViewActivityLog->value)->name('admin.activity');

    Route::middleware('permission:' . Permission::ManageCatalog->value)->group(function () {
        Route::get('/admin/item/create', [AdminArtworkController::class, 'create'])->name('admin.item.create');
        Route::post('/admin/item/store', [AdminArtworkController::class, 'store'])->middleware('throttle:20,1,admin-item')->name('admin.item.store');
        Route::post('/admin/item/upload-video', [AdminArtworkController::class, 'uploadVideo'])->middleware('throttle:10,1,admin-item-video')->name('admin.item.uploadVideo');
    });

    // The shop's categories.
    Route::middleware('permission:' . Permission::ManageCatalog->value)->group(function () {
        Route::get('/admin/categories', [\App\Http\Controllers\Admin\CategoryController::class, 'index'])->name('admin.categories.index');
        Route::middleware('throttle:30,1,admin-category')->group(function () {
            Route::post('/admin/categories', [\App\Http\Controllers\Admin\CategoryController::class, 'store'])->name('admin.categories.store');
            Route::put('/admin/categories/{category}', [\App\Http\Controllers\Admin\CategoryController::class, 'update'])->whereNumber('category')->name('admin.categories.update');
            Route::delete('/admin/categories/{category}', [\App\Http\Controllers\Admin\CategoryController::class, 'destroy'])->whereNumber('category')->name('admin.categories.destroy');
        });
    });

    // Who is on the team, and requests to delete an account: password asked again first.
    Route::middleware(['permission:' . Permission::ManageUsers->value, 'password.confirm'])->group(function () {
        Route::get('/admin/team', [\App\Http\Controllers\Admin\TeamController::class, 'index'])->name('admin.team.index');
        Route::get('/admin/account-deletions', [\App\Http\Controllers\Admin\AccountDeletionController::class, 'index'])->name('admin.deletions.index');
        Route::middleware('throttle:10,1,admin-users')->group(function () {
            Route::post('/admin/team', [\App\Http\Controllers\Admin\TeamController::class, 'store'])->name('admin.team.store');
            Route::delete('/admin/team/{user}', [\App\Http\Controllers\Admin\TeamController::class, 'destroy'])->whereNumber('user')->name('admin.team.destroy');
            Route::post('/admin/account-deletions/{deletion}/erase', [\App\Http\Controllers\Admin\AccountDeletionController::class, 'erase'])->whereNumber('deletion')->name('admin.deletions.erase');
        });
    });

    // Buyers' reviews and questions about artworks (step 5.1): check reviews before they show, hide what breaks the rules.
    Route::middleware('permission:' . Permission::ModerateReviews->value)->group(function () {
        Route::get('/admin/feedback', [AdminFeedbackController::class, 'index'])->name('admin.feedback.index');
        Route::middleware('throttle:60,1,admin-feedback')->group(function () {
            Route::post('/admin/feedback/reviews/{review}/approve', [AdminFeedbackController::class, 'approve'])->whereNumber('review')->name('admin.feedback.approve');
            Route::post('/admin/feedback/reviews/{review}/hide', [AdminFeedbackController::class, 'hide'])->whereNumber('review')->name('admin.feedback.hide');
            Route::post('/admin/feedback/questions/{question}/hide', [AdminFeedbackController::class, 'hideQuestion'])->whereNumber('question')->name('admin.feedback.hideQuestion');
        });
    });

    // Copyright reports (step 5.2): look into them, take the artwork down, or close them.
    Route::middleware('permission:' . Permission::HandleCopyrightReports->value)->group(function () {
        Route::get('/admin/copyright', [AdminCopyrightController::class, 'index'])->name('admin.copyright.index');
        Route::middleware(['password.confirm', 'throttle:30,1,admin-copyright'])->group(function () {
            Route::post('/admin/copyright/{report}/investigate', [AdminCopyrightController::class, 'investigate'])->whereNumber('report')->name('admin.copyright.investigate');
            Route::post('/admin/copyright/{report}/uphold', [AdminCopyrightController::class, 'uphold'])->whereNumber('report')->name('admin.copyright.uphold');
            Route::post('/admin/copyright/{report}/dismiss', [AdminCopyrightController::class, 'dismiss'])->whereNumber('report')->name('admin.copyright.dismiss');
        });
    });

    // Artwork review queue (step 2.5): approve, ask for changes, or reject what artists send.
    Route::middleware('permission:' . Permission::ReviewArtworks->value)->prefix('/admin/reviews')->name('admin.reviews.')
        ->controller(AdminArtworkReviewController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{artwork}', 'show')->whereNumber('artwork')->name('show');
            Route::post('/{artwork}/approve', 'approve')->whereNumber('artwork')->middleware('throttle:60,1,admin-review')->name('approve');
            Route::post('/{artwork}/changes', 'requestChanges')->whereNumber('artwork')->middleware('throttle:60,1,admin-review')->name('changes');
            Route::post('/{artwork}/reject', 'reject')->whereNumber('artwork')->middleware('throttle:60,1,admin-review')->name('reject');
        });

    // Artist applications and accounts. The review page shows payout and NID details: password asked again first.
    Route::middleware('permission:' . Permission::ManageArtists->value)->prefix('/admin/artists')->name('admin.artists.')
        ->controller(AdminArtistProfileController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::middleware('password.confirm')->group(function () {
                Route::get('/{artist}', 'show')->whereNumber('artist')->name('show');
                Route::get('/{artist}/identity/{side}', 'document')->whereNumber('artist')->middleware('throttle:30,1,admin-nid')->name('document');
                Route::post('/{artist}/approve', 'approve')->whereNumber('artist')->middleware('throttle:20,1,admin-artist')->name('approve');
                Route::post('/{artist}/reject', 'reject')->whereNumber('artist')->middleware('throttle:20,1,admin-artist')->name('reject');
                Route::post('/{artist}/suspend', 'suspend')->whereNumber('artist')->middleware('throttle:20,1,admin-artist')->name('suspend');
                Route::post('/{artist}/reinstate', 'reinstate')->whereNumber('artist')->middleware('throttle:20,1,admin-artist')->name('reinstate');
                Route::put('/{artist}/commission', 'commission')->whereNumber('artist')->middleware('throttle:20,1,admin-artist')->name('commission');
                Route::put('/{artist}/fee', 'fee')->whereNumber('artist')->middleware('throttle:20,1,admin-artist')->name('fee');
            });
        });

    // Orders (step 3.4): customers' names, phones and addresses, so password asked again first.
    // Checking a bKash/Nagad payment also needs `verify payments`.
    // Advances for custom artworks: to check (verify payments) or send back (manage payouts). Checked again inside.
    Route::middleware(['permission:' . Permission::VerifyPayments->value . '|' . Permission::ManagePayouts->value, 'password.confirm'])->prefix('/admin/advances')->name('admin.deposits.')->group(function () {
        Route::get('/', [CommissionDepositController::class, 'index'])->name('index');
        Route::middleware('throttle:30,1,admin-advance')->group(function () {
            Route::post('/{commission}/verify', [CommissionDepositController::class, 'verify'])->whereNumber('commission')->name('verify');
            Route::post('/{commission}/reject', [CommissionDepositController::class, 'reject'])->whereNumber('commission')->name('reject');
            Route::post('/{commission}/refund', [CommissionDepositController::class, 'refund'])->whereNumber('commission')->name('refund');
        });
    });

    // Messages from the Contact page: people's emails and phones, so password asked again first.
    Route::middleware(['permission:' . Permission::ManageOrders->value, 'password.confirm'])->group(function () {
        Route::get('/admin/contact', [ContactMessageController::class, 'index'])->name('admin.contact.index');
        Route::post('/admin/contact/{message}/handled', [ContactMessageController::class, 'handled'])->whereNumber('message')->middleware('throttle:60,1,admin-contact')->name('admin.contact.handled');
    });

    Route::middleware(['permission:' . Permission::ManageOrders->value, 'password.confirm'])->prefix('/admin/orders')->name('admin.orders.')
        ->controller(AdminOrderController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{order}', 'show')->whereNumber('order')->name('show');
            Route::get('/{order}/shipments/{shipment}/photos/{media}', 'photo')->whereNumber(['order', 'shipment', 'media'])->name('photo');
            Route::middleware('throttle:30,1,admin-order')->group(function () {
                Route::post('/{order}/confirm', 'confirm')->whereNumber('order')->name('confirm');
                Route::post('/{order}/cancel', 'cancel')->whereNumber('order')->name('cancel');
                // Parcels (step 3.5): the shop team marks them delivered after checking the courier's tracking.
                Route::post('/{order}/shipments/{shipment}/delivered', 'delivered')->whereNumber(['order', 'shipment'])->name('delivered');
                Route::post('/{order}/shipments/{shipment}/failed', 'failed')->whereNumber(['order', 'shipment'])->name('failed');
                // Valuable parcels (step 3.8): a new handover code for the customer, and the insurance policy number.
                Route::post('/{order}/shipments/{shipment}/code', 'newCode')->whereNumber(['order', 'shipment'])->name('code');
                Route::post('/{order}/shipments/{shipment}/insurance', 'insurance')->whereNumber(['order', 'shipment'])->name('insurance');
                Route::middleware('permission:' . Permission::VerifyPayments->value)->group(function () {
                    Route::post('/{order}/payment/verify', 'verify')->whereNumber('order')->name('verify');
                    Route::post('/{order}/payment/reject', 'reject')->whereNumber('order')->name('reject');
                    // Online payments SSLCommerz flagged, or that came twice (step 6.2).
                    Route::post('/{order}/payment/held/accept', 'acceptHeld')->whereNumber('order')->name('held.accept');
                    Route::post('/{order}/payment/held/refuse', 'refuseHeld')->whereNumber('order')->name('held.refuse');
                    Route::post('/{order}/payment/held/sent-back', 'heldSentBack')->whereNumber('order')->name('held.sent-back');
                });
            });
        });

    // Returns and refunds (step 4.3): customers' photos and refund numbers, so password asked again first.
    // Sending money back also needs `manage payouts`.
    Route::middleware(['permission:' . Permission::ManageOrders->value, 'password.confirm'])->prefix('/admin/returns')->name('admin.returns.')
        ->controller(ReturnController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{return}/photos/{media}', 'photo')->whereNumber(['return', 'media'])->middleware('throttle:120,1,admin-return-photo')->name('photo');
            Route::middleware('throttle:30,1,admin-return')->group(function () {
                Route::post('/{return}/approve', 'approve')->whereNumber('return')->name('approve');
                Route::post('/{return}/received', 'received')->whereNumber('return')->name('received');
                Route::post('/{return}/courier-cost', 'courierCost')->whereNumber('return')->name('courier-cost');
                Route::post('/{return}/reject', 'reject')->whereNumber('return')->name('reject');
            });
            Route::middleware('permission:' . Permission::ManagePayouts->value)->group(function () {
                Route::post('/{return}/number', 'number')->whereNumber('return')->middleware('throttle:20,1,admin-refund-number')->name('number');
                Route::post('/parcels/{shipment}/number', 'parcelNumber')->whereNumber('shipment')->middleware('throttle:20,1,admin-refund-number')->name('parcel-number');
                Route::middleware('throttle:30,1,admin-refund')->group(function () {
                    Route::post('/{return}/refund', 'refund')->whereNumber('return')->name('refund');
                    Route::post('/parcels/{shipment}/refund', 'refundParcel')->whereNumber('shipment')->name('refund-parcel');
                });
            });
        });

    // Commission rules move money for every sale: password asked again first.
    Route::middleware(['permission:' . Permission::ManageSettings->value, 'password.confirm'])->group(function () {
        Route::get('/admin/settings/commission', [CommissionSettingsController::class, 'edit'])->name('admin.settings.commission');
        Route::put('/admin/settings/commission', [CommissionSettingsController::class, 'update'])->middleware('throttle:10,1,admin-commission')->name('admin.settings.commission.update');
        // Delivery charges (step 3.2).
        Route::get('/admin/settings/shipping', [ShippingSettingsController::class, 'edit'])->name('admin.settings.shipping');
        Route::put('/admin/settings/shipping', [ShippingSettingsController::class, 'update'])->middleware('throttle:10,1,admin-shipping')->name('admin.settings.shipping.update');
        // Smallest withdrawal and the custom artwork advance.
        Route::get('/admin/settings/money-rules', [MoneyRulesController::class, 'edit'])->name('admin.settings.money');
        Route::put('/admin/settings/money-rules', [MoneyRulesController::class, 'update'])->middleware('throttle:10,1,admin-money-rules')->name('admin.settings.money.update');
        // Where customers send bKash/Nagad, and the cash-on-delivery limit (step 3.3).
        Route::get('/admin/settings/payments', [PaymentSettingsController::class, 'edit'])->name('admin.settings.payments');
        Route::put('/admin/settings/payments', [PaymentSettingsController::class, 'update'])->middleware('throttle:10,1,admin-payments')->name('admin.settings.payments.update');
    });

    // Money reports (step 5.4). Downloads need the password again, are limited, and are logged.
    Route::middleware('permission:' . Permission::ViewReports->value)->group(function () {
        Route::get('/admin/reports', [ReportController::class, 'index'])->name('admin.reports.index');
        Route::get('/admin/reports/export/{kind}', [ReportController::class, 'export'])->whereIn('kind', ReportController::EXPORTS)
            ->middleware(['password.confirm', 'throttle:10,1,admin-report'])->name('admin.reports.export');
    });

    // Artists' money (step 4.1). Corrections need the password again and are logged with a reason.
    Route::middleware('permission:' . Permission::ManagePayouts->value)->group(function () {
        Route::get('/admin/ledger', [LedgerController::class, 'index'])->name('admin.ledger.index');
        Route::get('/admin/ledger/{artist}', [LedgerController::class, 'show'])->whereNumber('artist')->name('admin.ledger.show');
        Route::post('/admin/ledger/{artist}/adjust', [LedgerController::class, 'adjust'])->whereNumber('artist')
            ->middleware(['password.confirm', 'throttle:10,1,admin-ledger-adjust'])->name('admin.ledger.adjust');
    });

    // Sending artists their money (step 4.2): payouts permission and a fresh password for the whole page.
    Route::middleware(['permission:' . Permission::ManagePayouts->value, 'password.confirm'])->group(function () {
        Route::get('/admin/payouts', [PayoutController::class, 'index'])->name('admin.payouts.index');
        Route::post('/admin/payouts/{payout}/number', [PayoutController::class, 'number'])->whereNumber('payout')
            ->middleware('throttle:20,1,admin-payout-number')->name('admin.payouts.number');
        Route::middleware('throttle:30,1,admin-payout')->group(function () {
            Route::post('/admin/payouts/{payout}/start', [PayoutController::class, 'start'])->whereNumber('payout')->name('admin.payouts.start');
            Route::post('/admin/payouts/{payout}/paid', [PayoutController::class, 'paid'])->whereNumber('payout')->name('admin.payouts.paid');
            Route::post('/admin/payouts/{payout}/reject', [PayoutController::class, 'reject'])->whereNumber('payout')->name('admin.payouts.reject');
        });
    });

    // Messages where someone tried to share contact details or take payment outside (step 3.9).
    Route::middleware('permission:' . Permission::ModerateMessages->value)->group(function () {
        Route::get('/admin/messages', [MessageReviewController::class, 'index'])->name('admin.messages.index');
        Route::post('/admin/messages/{message}/reviewed', [MessageReviewController::class, 'review'])->whereNumber('message')
            ->middleware('throttle:60,1,admin-message-review')->name('admin.messages.review');
    });

    Route::middleware('permission:' . Permission::ManageCoupons->value)->group(function () {
        Route::get('/admin/coupons', [CouponController::class, 'index'])->name('admin.coupons.index');
        Route::post('/admin/coupons', [CouponController::class, 'store'])->middleware('throttle:20,1,admin-coupon')->name('admin.coupons.store');
        Route::patch('/admin/coupons/{coupon}/active', [CouponController::class, 'toggle'])->middleware('throttle:30,1,admin-coupon-toggle')->name('admin.coupons.toggle');
    });

    Route::middleware('permission:' . Permission::ManageContent->value)->group(function () {
        Route::get('/blogs/create', [BlogController::class, 'create'])->name('blogs.create');
        Route::middleware('throttle:20,1,admin-content')->group(function () {
            Route::post('/blogs', [BlogController::class, 'store'])->name('blogs.store');
            Route::put('/blogs/{blog}', [BlogController::class, 'update'])->whereNumber('blog')->name('blogs.update');
            Route::delete('/blogs/{blog}', [BlogController::class, 'destroy'])->whereNumber('blog')->name('blogs.destroy');
        });
        Route::get('/blogs/{blog}/edit', [BlogController::class, 'edit'])->whereNumber('blog')->name('blogs.edit');
        Route::get('/admin/journal', [BlogController::class, 'manage'])->name('admin.blogs.index');

        // Site pages and home banners (step 6.1). Saving a page needs the password again: these are legal texts.
        Route::get('/admin/pages', [AdminPageController::class, 'index'])->name('admin.pages.index');
        Route::get('/admin/pages/create', [AdminPageController::class, 'create'])->name('admin.pages.create');
        Route::get('/admin/pages/{page}/edit', [AdminPageController::class, 'edit'])->whereNumber('page')->name('admin.pages.edit');
        Route::post('/admin/pages/preview', [AdminPageController::class, 'preview'])->middleware('throttle:60,1,admin-page-preview')->name('admin.pages.preview');
        Route::middleware(['password.confirm', 'throttle:20,1,admin-content'])->group(function () {
            Route::post('/admin/pages', [AdminPageController::class, 'store'])->name('admin.pages.store');
            Route::put('/admin/pages/{page}', [AdminPageController::class, 'update'])->whereNumber('page')->name('admin.pages.update');
        });
        Route::get('/admin/banners', [BannerController::class, 'index'])->name('admin.banners.index');
        Route::middleware('throttle:20,1,admin-content')->group(function () {
            Route::post('/admin/banners', [BannerController::class, 'store'])->name('admin.banners.store');
            Route::put('/admin/banners/{banner}', [BannerController::class, 'update'])->whereNumber('banner')->name('admin.banners.update');
            Route::delete('/admin/banners/{banner}', [BannerController::class, 'destroy'])->whereNumber('banner')->name('admin.banners.destroy');
        });
    });
});

// Public pages
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:6,10,contact')->name('contact.store');
Route::get('/p/{slug}', [PageController::class, 'show'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('pages.show');
Route::get('/blog-list', [BlogController::class, 'blogs'])->name('blogs.list');
Route::get('/blogs/{blog}', [BlogController::class, 'show'])->name('blogs.show');
// Public artist page (after /artists/join, which is also a reserved slug).
Route::get('/artists/{slug}', [ArtistPageController::class, 'show'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('artists.show');
Route::middleware(['auth', 'throttle:30,1,follow'])->group(function () {
    Route::post('/artists/{slug}/follow', [ArtistPageController::class, 'follow'])->where('slug', '[a-z0-9-]+')->name('artists.follow');
    Route::delete('/artists/{slug}/follow', [ArtistPageController::class, 'unfollow'])->where('slug', '[a-z0-9-]+')->name('artists.unfollow');
});
// Artwork pages live at /art/{slug} (step 2.8); old /items/{id} links move there for good (301).
// Review photos (step 5.1): public once the review is shown; before that only its writer and the team.
Route::get('/review-photos/{review}/{media}', [FeedbackController::class, 'photo'])->whereNumber(['review', 'media'])
    ->middleware('throttle:120,1,review-photo')->name('reviews.photo');
// Copyright reports (step 5.2): anyone, logged in or not.
Route::get('/art/{slug}/report', [CopyrightController::class, 'create'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('copyright.create');
Route::post('/artworks/{artwork}/copyright-report', [CopyrightController::class, 'store'])->whereNumber('artwork')
    ->middleware('throttle:5,10,copyright-report')->name('copyright.store');
// Certificates of Authenticity (step 5.2): anyone can check a code; the page never shows the owner.
Route::get('/certificates', [CertificateController::class, 'lookup'])->middleware('throttle:30,1,certificate-check')->name('certificates.lookup');
Route::get('/certificates/{code}', [CertificateController::class, 'show'])->where('code', '[A-Za-z0-9-]{12,20}')
    ->middleware('throttle:30,1,certificate-check')->name('certificates.show');
Route::get('/art/{slug}', [ArtworkController::class, 'show'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('artworks.show');
Route::get('/items/{artwork}', [ArtworkController::class, 'legacy'])->whereNumber('artwork')->name('items.show');
// For search engines (step 2.8).
Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
// Suggestions while typing in the search box (JSON; public data only).
Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:120,1')->name('search.suggest');
// The shop (step 2.6): filters live in the address bar, so a filtered page can be shared.
Route::get('/shop', [ShopController::class, 'index'])->name('shop');
Route::get('/category/{category}', [ShopController::class, 'category'])->whereNumber('category')->name('categories.index');
// Cart (step 3.1): guests too; every line is looked up inside the visitor's own cart.
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::middleware('throttle:60,1')->group(function () {
    Route::post('/cart/items', [CartController::class, 'store'])->name('cart.store');
    Route::patch('/cart/items/{item}', [CartController::class, 'update'])->whereNumber('item')->name('cart.update');
    Route::delete('/cart/items/{item}', [CartController::class, 'destroy'])->whereNumber('item')->name('cart.destroy');
});
// Address book (step 3.2): signed-in visitors only, each person's own addresses.
Route::middleware('auth')->group(function () {
    Route::get('/addresses', [AddressController::class, 'index'])->name('addresses.index');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/addresses', [AddressController::class, 'store'])->name('addresses.store');
        Route::put('/addresses/{address}', [AddressController::class, 'update'])->whereNumber('address')->name('addresses.update');
        Route::patch('/addresses/{address}/default', [AddressController::class, 'makeDefault'])->whereNumber('address')->name('addresses.default');
        Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->whereNumber('address')->name('addresses.destroy');
    });
});
// Ordering without an account: prove the email with a 6-digit code, then a customer account is made.
Route::middleware('guest')->prefix('checkout/guest')->name('checkout.guest')->controller(GuestCheckoutController::class)->group(function () {
    Route::get('/', 'show');
    Route::post('/code', 'send')->middleware('throttle:6,1,guest-code')->name('.code');
    Route::post('/verify', 'verify')->middleware('throttle:10,1,guest-verify')->name('.verify');
    Route::post('/restart', 'restart')->middleware('throttle:20,1,guest-restart')->name('.restart');
});

// Checkout and the order page (step 3.3): signed-in, verified customers; each sees only their own orders.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');
    // Customer coupons (step 5.3): few tries a minute, so codes can't be guessed.
    Route::post('/checkout/coupon', [CheckoutController::class, 'applyCoupon'])->middleware('throttle:10,1,checkout-coupon')->name('checkout.coupon');
    Route::delete('/checkout/coupon', [CheckoutController::class, 'removeCoupon'])->middleware('throttle:20,1,checkout-coupon-remove')->name('checkout.coupon.remove');
    Route::get('/orders/{number}', [CheckoutController::class, 'order'])->where('number', 'ART-\d{4}-\d{5,}')->name('orders.show');
    // The bell: notices for the signed-in member.
    Route::controller(\App\Http\Controllers\NoticeController::class)->prefix('notifications')->name('notices.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/read-all', 'readAll')->middleware('throttle:20,1,notices-read')->name('read-all');
        Route::post('/{notice}/open', 'open')->whereUuid('notice')->middleware('throttle:60,1,notice-open')->name('open');
    });
    // The customer's own orders (step 3.6).
    Route::get('/orders', [CustomerOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{number}/invoice', [CustomerOrderController::class, 'invoice'])->where('number', 'ART-\d{4}-\d{5,}')
        ->middleware('throttle:30,1,invoice')->name('orders.invoice');
    Route::get('/orders/{number}/invoice.pdf', [CustomerOrderController::class, 'invoicePdf'])->where('number', 'ART-\d{4}-\d{5,}')
        ->middleware('throttle:10,1,invoice-pdf')->name('orders.invoice.pdf');
    Route::post('/orders/{number}/pay', [CheckoutController::class, 'pay'])->where('number', 'ART-\d{4}-\d{5,}')
        ->middleware('throttle:10,1,order-pay')->name('orders.pay');
    Route::post('/orders/{number}/cancel', [CustomerOrderController::class, 'cancel'])->where('number', 'ART-\d{4}-\d{5,}')
        ->middleware('throttle:10,1,order-cancel')->name('orders.cancel');
    Route::post('/orders/{number}/parcels/{shipment}/received', [CustomerOrderController::class, 'received'])
        ->where('number', 'ART-\d{4}-\d{5,}')->whereNumber('shipment')->middleware('throttle:10,1,order-received')->name('orders.received');
    // Returns (step 4.3): one per artwork, within the return window.
    Route::post('/orders/{number}/items/{item}/return', [CustomerOrderController::class, 'requestReturn'])
        ->where('number', 'ART-\d{4}-\d{5,}')->whereNumber('item')->middleware('throttle:5,1,order-return')->name('orders.return');
    // Reviews and questions (step 5.1): one review per artwork received; questions about any published artwork.
    Route::post('/orders/{number}/items/{item}/review', [FeedbackController::class, 'review'])
        ->where('number', 'ART-\d{4}-\d{5,}')->whereNumber('item')->middleware('throttle:5,1,review-write')->name('orders.review');
    Route::post('/artworks/{artwork}/questions', [FeedbackController::class, 'ask'])->whereNumber('artwork')
        ->middleware('throttle:5,10,question-ask')->name('questions.store');
    // The buyer's own Certificate of Authenticity, to print (step 5.2).
    Route::get('/orders/{number}/items/{item}/certificate', [CertificateController::class, 'mine'])
        ->where('number', 'ART-\d{4}-\d{5,}')->whereNumber('item')->name('orders.certificate');
    Route::get('/orders/{number}/items/{item}/certificate.pdf', [CertificateController::class, 'minePdf'])
        ->where('number', 'ART-\d{4}-\d{5,}')->whereNumber('item')->middleware('throttle:10,1,certificate-pdf')->name('orders.certificate.pdf');

    // Talking and dealing with artists on the platform (step 3.9). Each customer only reaches their own.
    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{conversation}', [MessageController::class, 'show'])->whereNumber('conversation')->name('messages.show');
    Route::post('/messages', [MessageController::class, 'store'])->middleware('throttle:10,60,message-start')->name('messages.store');
    Route::post('/messages/{conversation}', [MessageController::class, 'reply'])->whereNumber('conversation')->middleware('throttle:20,1,message-reply')->name('messages.reply');
    Route::get('/offers', [OfferController::class, 'index'])->name('offers.index');
    Route::post('/offers', [OfferController::class, 'store'])->middleware('throttle:10,60,offer-make')->name('offers.store');
    Route::middleware('throttle:30,1,offer-change')->group(function () {
        Route::post('/offers/{offer}/withdraw', [OfferController::class, 'withdraw'])->whereNumber('offer')->name('offers.withdraw');
        Route::post('/offers/{offer}/cart', [OfferController::class, 'cart'])->whereNumber('offer')->name('offers.cart');
        Route::post('/offers/{offer}/counter/accept', [OfferController::class, 'acceptCounter'])->whereNumber('offer')->name('offers.counter.accept');
        Route::post('/offers/{offer}/counter/decline', [OfferController::class, 'declineCounter'])->whereNumber('offer')->name('offers.counter.decline');
    });
    Route::get('/viewings', [ViewingController::class, 'index'])->name('viewings.index');
    Route::post('/viewings', [ViewingController::class, 'store'])->middleware('throttle:10,60,viewing-request')->name('viewings.store');
    Route::post('/viewings/{viewing}/cancel', [ViewingController::class, 'cancel'])->whereNumber('viewing')->middleware('throttle:30,1,viewing-cancel')->name('viewings.cancel');
});
// Custom artworks (step 5.5): a signed-in, verified customer asks an artist who takes them.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/artists/{slug}/custom', [CommissionController::class, 'create'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('commissions.create');
    Route::post('/artists/{slug}/custom', [CommissionController::class, 'store'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->middleware('throttle:5,10,commission-request')->name('commissions.store');
    Route::get('/custom-requests', [CommissionController::class, 'index'])->name('commissions.index');
    Route::middleware('throttle:20,1,commission-answer')->group(function () {
        Route::post('/custom-requests/{commission}/accept', [CommissionController::class, 'accept'])->whereNumber('commission')->name('commissions.accept');
        Route::post('/custom-requests/{commission}/cancel', [CommissionController::class, 'cancel'])->whereNumber('commission')->name('commissions.cancel');
    });
    Route::post('/custom-requests/{commission}/advance', [CommissionController::class, 'advance'])->whereNumber('commission')
        ->middleware('throttle:5,10,commission-advance')->name('commissions.advance');
});

// Saved artworks (step 3.1): signed-in visitors only.
Route::middleware('auth')->group(function () {
    // Artists someone follows (step 5.3).
    Route::get('/following', [\App\Http\Controllers\FollowingController::class, 'index'])->name('following.index');
    Route::patch('/following/{slug}/emails', [\App\Http\Controllers\FollowingController::class, 'emails'])->where('slug', '[a-z0-9-]+')
        ->middleware('throttle:30,1,following-emails')->name('following.emails');
    Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
    Route::post('/wishlist/{artwork}', [WishlistController::class, 'store'])->whereNumber('artwork')->middleware('throttle:60,1')->name('wishlist.store');
    Route::delete('/wishlist/{artwork}', [WishlistController::class, 'destroy'])->whereNumber('artwork')->middleware('throttle:60,1')->name('wishlist.destroy');
});
