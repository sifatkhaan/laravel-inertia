<?php

namespace App\Http\Controllers;

use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** The bell: a member's own notices. Every query starts from the signed-in user's notices. */
class NoticeController extends Controller
{
    /** Older notices are removed (notices:prune). */
    public const KEEP_DAYS = 90;

    public function index(Request $request)
    {
        return inertia('Account/Notifications', [
            'notices' => $request->user()->notifications()->paginate(20)->through(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? '',
                'link' => filled($n->data['url'] ?? null),
                'read' => $n->read_at !== null,
                'at' => $n->created_at?->toIso8601String(),
            ]),
        ])->withViewData('seo', Seo::make(['title' => __('Notifications'), 'noindex' => true]));
    }

    /** Marks it read and goes to what it is about. */
    public function open(Request $request, string $notice)
    {
        $found = $request->user()->notifications()->findOrFail($notice);
        $found->markAsRead();
        $url = (string) ($found->data['url'] ?? '');

        return str_starts_with($url, '/') && !str_starts_with($url, '//') ? redirect($url) : back();
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
