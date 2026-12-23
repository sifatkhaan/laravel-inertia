<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use App\Enums\Permission;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use App\Support\Locale;
use App\Support\PublicUrl;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

class User extends Authenticatable implements HasLocalePreference, HasMedia, MustVerifyEmail
{
    use HasApiTokens, HasFactory, HasRoles, InteractsWithMedia, Notifiable, RecordsActivity;

    /** Fields whose changes are written to the activity log. */
    protected function activityAttributes(): array
    {
        return ['name', 'email', 'phone', 'status'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')
            ->useDisk('public')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->performOnCollections('avatar')
            ->fit(Fit::Crop, 256, 256)
            ->format('webp')
            ->queued();
    }

    /** Small square photo; falls back to the old users.image path. */
    public function avatarUrl(): ?string
    {
        $media = $this->getFirstMedia('avatar');
        if ($media?->hasGeneratedConversion('thumb')) {
            return $media->getUrl('thumb');
        }

        return PublicUrl::for($this->image);
    }

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'image',
        'locale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Mails and notifications go out in the user's own language. */
    public function preferredLocale(): string
    {
        return Locale::isSupported($this->locale) ? $this->locale : Locale::default();
    }

    public function canAccessAdminPanel(): bool
    {
        return $this->can(Permission::AccessAdminPanel->value);
    }

    public function isBlocked(): bool
    {
        return $this->status === 'blocked';
    }

    /** A deleted account (deleted-7@deleted.invalid) gets no mail. */
    public function routeNotificationForMail(): ?string
    {
        return str_ends_with((string) $this->email, '.invalid') ? null : $this->email;
    }

    /** A mail outage must not break sign-up; the user can ask for the link again. */
    public function sendEmailVerificationNotification(): void
    {
        $this->sendSafely(fn () => parent::sendEmailVerificationNotification(), 'verification');
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->sendSafely(fn () => parent::sendPasswordResetNotification($token), 'password reset');
    }

    private function sendSafely(callable $send, string $what): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            Log::error("Could not send {$what} mail", ['user_id' => $this->id, 'error' => $e->getMessage()]);
        }
    }

    public function artistProfile(): HasOne
    {
        return $this->hasOne(ArtistProfile::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function wishlist(): BelongsToMany
    {
        return $this->belongsToMany(Artwork::class, 'wishlists')->withTimestamps();
    }

    public function followedArtists(): BelongsToMany
    {
        return $this->belongsToMany(ArtistProfile::class, 'artist_follows')->withTimestamps();
    }
}
