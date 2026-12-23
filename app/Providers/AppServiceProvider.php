<?php

namespace App\Providers;

use App\Listeners\KeepTestDomainMail;
use App\Listeners\RecordSecurityActivity;
use App\Services\ArtworkModels;
use App\Services\ArtworkVideos;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Events\RoleAttached;
use Spatie\Permission\Events\RoleDetached;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Listeners are registered here (event discovery is off in bootstrap/app.php).
        // Demo and test accounts (".test" addresses): mail is saved to a file, never sent.
        Event::listen(MessageSending::class, KeepTestDomainMail::class);
        // Emails to members also show under the bell on the site.
        Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, \App\Listeners\KeepSiteNotice::class);
        Event::listen(Login::class, [RecordSecurityActivity::class, 'login']);
        Event::listen(Logout::class, [RecordSecurityActivity::class, 'logout']);
        Event::listen(Failed::class, [RecordSecurityActivity::class, 'failed']);
        Event::listen(PasswordReset::class, [RecordSecurityActivity::class, 'passwordReset']);
        Event::listen(RoleAttached::class, [RecordSecurityActivity::class, 'roleAttached']);
        Event::listen(RoleDetached::class, [RecordSecurityActivity::class, 'roleDetached']);

        // The media library deletes only the picture sizes it made itself; video copies go here (step 2.3).
        Media::deleted(function (Media $media) {
            ArtworkVideos::removeCopies($media);
            ArtworkModels::removeCopy($media);
        });
    }
}
