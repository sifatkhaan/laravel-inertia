<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\Request;

/** Messages from the Contact page, for the team (needs "manage orders"). Replies go by email. */
class ContactMessageController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'handled' ? 'handled' : 'new';

        return inertia('Admin/ContactMessages', [
            'tab' => $tab,
            'counts' => ['new' => ContactMessage::where('status', 'new')->count(), 'handled' => ContactMessage::where('status', 'handled')->count()],
            'messages' => ContactMessage::with('handler:id,name')->where('status', $tab)->latest('id')->paginate(20)->withQueryString()
                ->through(fn (ContactMessage $m) => [
                    'id' => $m->id, 'name' => $m->name, 'email' => $m->email, 'phone' => $m->phone, 'topic' => $m->topic,
                    'message' => $m->message, 'member' => (bool) $m->user_id, 'created_at' => $m->created_at?->toIso8601String(),
                    'handled_by' => $m->handler?->name, 'handled_at' => $m->handled_at?->toIso8601String(),
                ]),
        ]);
    }

    public function handled(Request $request, ContactMessage $message)
    {
        if ($message->status === 'new') {
            $message->forceFill(['status' => 'handled', 'handled_by' => $request->user()->id, 'handled_at' => now()])->save();
        }

        return back()->with('success', __('Marked as answered.'));
    }
}
