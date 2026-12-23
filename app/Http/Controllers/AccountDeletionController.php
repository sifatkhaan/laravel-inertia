<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Notifications\AccountDeletionUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** A person asks for their own account to be deleted (with their password), or changes their mind. */
class AccountDeletionController extends Controller
{
    public function store(Request $request)
    {
        $request->validateWithBag('deletion', ['current_password' => ['required', 'current_password']]);
        $user = $request->user();
        abort_if($user->canAccessAdminPanel(), 403);

        $made = DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->first(); // two clicks make one request
            if (AccountDeletionRequest::where('user_id', $user->id)->where('status', AccountDeletionRequest::OPEN)->exists()) {
                return false;
            }
            AccountDeletionRequest::create(['user_id' => $user->id]);

            return true;
        });
        if ($made) {
            activity('security')->causedBy($user)->performedOn($user)->event('deletion-requested')->withProperties(['ip' => $request->ip()])->log('Asked to delete the account');
            // Also to the person themself: if someone else asked, they find out.
            $user->notify(new AccountDeletionUpdate(AccountDeletionUpdate::ASKED));
            Notification::send(User::permission(Permission::ManageUsers->value)->where('status', 'active')->get(), new AccountDeletionUpdate(AccountDeletionUpdate::FOR_TEAM));
        }

        return back()->with('status', 'deletion-requested');
    }

    public function destroy(Request $request)
    {
        AccountDeletionRequest::where('user_id', $request->user()->id)->where('status', AccountDeletionRequest::OPEN)
            ->update(['status' => AccountDeletionRequest::WITHDRAWN, 'handled_at' => now()]);

        return back()->with('status', 'deletion-withdrawn');
    }
}
