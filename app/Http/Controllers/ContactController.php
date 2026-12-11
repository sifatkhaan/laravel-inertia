<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\ContactMessage;
use App\Models\User;
use App\Notifications\NewContactMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/** The Contact page's form. Anyone may write; bots are kept out by a hidden field and a limit per address. */
class ContactController extends Controller
{
    public function store(Request $request)
    {
        // A field people never see: only bots fill it. They are told "sent" and nothing is kept.
        if (filled($request->input('website'))) {
            return back()->with('success', __('Thank you. We got your message and will reply by email.'));
        }
        $user = $request->user();
        $data = $request->validate([
            'name' => [$user ? 'nullable' : 'required', 'string', 'max:80'],
            'email' => [$user ? 'nullable' : 'required', 'email:rfc', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/'],
            'topic' => ['required', Rule::in(ContactMessage::TOPICS)],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $message = ContactMessage::create([
            'user_id' => $user?->id,
            'name' => $user?->name ?? $data['name'],
            'email' => $user?->email ?? $data['email'],
            'phone' => $data['phone'] ?? null,
            'topic' => $data['topic'],
            'message' => $data['message'],
            'ip' => $request->ip(),
        ]);
        $staff = User::permission(Permission::ManageOrders->value)->where('status', 'active')->get();
        Notification::send($staff, new NewContactMessage($message));

        return back()->with('success', __('Thank you. We got your message and will reply by email.'));
    }
}
