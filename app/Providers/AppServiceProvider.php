<?php

namespace App\Providers;

use App\Listeners\RecordSecurityActivity;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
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
        Event::listen(Login::class, [RecordSecurityActivity::class, 'login']);
        Event::listen(Logout::class, [RecordSecurityActivity::class, 'logout']);
        Event::listen(Failed::class, [RecordSecurityActivity::class, 'failed']);
        Event::listen(PasswordReset::class, [RecordSecurityActivity::class, 'passwordReset']);
        Event::listen(RoleAttached::class, [RecordSecurityActivity::class, 'roleAttached']);
        Event::listen(RoleDetached::class, [RecordSecurityActivity::class, 'roleDetached']);
    }
}
