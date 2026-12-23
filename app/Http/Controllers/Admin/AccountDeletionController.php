<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Notifications\AccountDeletionUpdate;
use App\Services\AccountErasure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/** Requests to delete an account (needs "manage users" and a fresh password). Erasing can't be undone. */
class AccountDeletionController extends Controller
{
    public function index(AccountErasure $erasure)
    {
        return inertia('Admin/AccountDeletions', [
            'open' => AccountDeletionRequest::where('status', AccountDeletionRequest::OPEN)->with('user')->oldest('id')->limit(100)->get()
                ->map(fn (AccountDeletionRequest $r) => [
                    'id' => $r->id, 'name' => $r->user->name, 'email' => $r->user->email, 'asked_at' => $r->created_at?->toIso8601String(),
                    'blockers' => $erasure->blockers($r->user),
                ]),
            'done' => AccountDeletionRequest::where('status', AccountDeletionRequest::ERASED)->with('handler:id,name')->latest('handled_at')->limit(20)->get()
                ->map(fn (AccountDeletionRequest $r) => ['id' => $r->id, 'account' => $r->user_id, 'by' => $r->handler?->name, 'at' => $r->handled_at?->toIso8601String()]),
        ]);
    }

    public function erase(Request $request, AccountDeletionRequest $deletion, AccountErasure $erasure)
    {
        $email = $deletion->user->email;
        $locale = $deletion->user->preferredLocale();
        $erasure->erase($deletion, $request->user());
        Notification::route('mail', $email)->notify((new AccountDeletionUpdate(AccountDeletionUpdate::DONE))->locale($locale));

        return back()->with('success', __('The account is deleted.'));
    }
}
