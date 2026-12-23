<?php

namespace App\Http\Middleware;

use App\Services\CartService;
use App\Models\Category;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'locale' => fn () => app()->getLocale(),
            'auth' => [
                'user' => fn () => $request->user()
                    ? $request->user()->only('id', 'name', 'email') + [
                        'email_verified' => $request->user()->hasVerifiedEmail(),
                        'roles' => $request->user()->getRoleNames(),
                        'permissions' => $request->user()->getAllPermissions()->pluck('name'),
                        // For the "Artist dashboard" link; only the status and public address.
                        'artist' => $request->user()->artistProfile()->first(['status', 'slug'])?->only('status', 'slug'),
                    ]
                    : null,
            ],
            // Header badge and the hearts on artwork cards (step 3.1).
            'cartCount' => fn () => app(CartService::class)->count($request),
            'saved' => fn () => $request->user()?->wishlist()->pluck('artworks.id') ?? [],
            // Conversations with a message not read yet (step 3.9), for the menus.
            'unreadMessages' => fn () => $request->user() ? \App\Services\Messenger::unreadCount($request->user()) : 0,
            // Notices not read yet, for the bell.
            'noticeCount' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
            // What waits for an approved artist in their dashboard: unread messages, offers and viewing requests
            // to answer. Shown on the shop's menu too, with links to the dashboard pages (not the customer ones).
            'artistAlerts' => fn () => $this->artistAlerts($request),
            // New Contact page messages, for the team's menu.
            'contactCount' => fn () => $request->user()?->can(\App\Enums\Permission::ManageOrders->value)
                ? \App\Models\ContactMessage::where('status', 'new')->count() : 0,
            'flash' => [
                'message' => fn () => $request->session()->get('message'),
                'success' => fn () => $request->session()->get('success'),
            ],
            // Published pages for the footer (step 6.1).
            'sitePages' => fn () => \App\Services\SitePages::footer(),
            // Lazy so partial reloads don't run this query; kept in the cache until a category changes (step 6.4).
            // Names come in the visitor's language (Bangla falls back to English when missing).
            'categories' => fn () => Category::menu()
                ->map(fn (Category $category) => [
                    'id' => $category->id,
                    'slug' => $category->slug,
                    'name' => $category->translated('name'),
                    'children' => $category->children->map(fn (Category $child) => [
                        'id' => $child->id, 'slug' => $child->slug, 'name' => $child->translated('name'),
                    ]),
                ]),
        ]);
    }

    private function artistAlerts(Request $request): ?array
    {
        $artist = $request->user()?->artistProfile;
        if (!$artist?->isApproved()) {
            return null;
        }

        return [
            'messages' => \App\Services\Messenger::artistUnreadCount($artist->id),
            'offers' => \App\Models\Offer::where('artist_profile_id', $artist->id)->where('status', \App\Models\Offer::PENDING)->where('expires_at', '>', now())->count(),
            'viewings' => \App\Models\ViewingAppointment::where('artist_profile_id', $artist->id)->where('status', 'requested')->count(),
            'commissions' => \App\Models\CommissionRequest::where('artist_profile_id', $artist->id)->where('status', \App\Models\CommissionRequest::REQUESTED)->count(),
            'questions' => \App\Models\ArtworkQuestion::where('status', \App\Models\ArtworkQuestion::PENDING)
                ->whereHas('artwork', fn ($q) => $q->where('artist_profile_id', $artist->id))->count(),
        ];
    }
}
