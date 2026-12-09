<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Services\Messenger;
use Illuminate\Http\Request;

/**
 * Messages where someone tried to share a phone number, email, link or outside payment (step 3.9). Only here
 * does the team see what was really typed. People with several flagged messages are marked.
 */
class MessageReviewController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'reviewed' ? 'reviewed' : 'open';
        $messages = Message::where('was_flagged', true)
            ->when($tab === 'open', fn ($q) => $q->whereNull('reviewed_at'), fn ($q) => $q->whereNotNull('reviewed_at'))
            ->with(['sender:id,name,email,contact_flags', 'conversation.artist:id,display_name,user_id,slug', 'conversation.customer:id,name', 'conversation.artwork:id,title,slug'])
            ->latest('id')->paginate(30)->withQueryString();

        return inertia('Admin/Messages/Index', [
            'tab' => $tab,
            'open' => Message::where('was_flagged', true)->whereNull('reviewed_at')->count(),
            'markAfter' => Messenger::MARK_AFTER,
            'messages' => $messages->through(fn (Message $m) => [
                'id' => $m->id,
                'body' => $m->body,
                'masked' => $m->masked_body,
                'at' => $m->created_at->toIso8601String(),
                'sender' => $m->sender ? ['name' => $m->sender->name, 'email' => $m->sender->email, 'flags' => (int) $m->sender->contact_flags] : null,
                'from_artist' => (int) $m->conversation?->artist?->user_id === (int) $m->sender_id,
                'artist' => $m->conversation?->artist?->display_name,
                'customer' => $m->conversation?->customer?->name,
                'artwork' => $m->conversation?->artwork?->translated('title'),
                'reviewed_at' => $m->reviewed_at?->toIso8601String(),
            ]),
        ]);
    }

    public function review(Request $request, Message $message)
    {
        abort_unless($message->was_flagged, 404);
        $message->forceFill(['reviewed_at' => now(), 'reviewed_by' => $request->user()->id])->save();
        activity()->performedOn($message)->causedBy($request->user())->event('reviewed')->log('Flagged message reviewed');

        return back()->with('success', __('Marked as looked at.'));
    }
}
