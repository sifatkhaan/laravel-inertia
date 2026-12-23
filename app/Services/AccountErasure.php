<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Models\AccountDeletionRequest;
use App\Models\CommissionRequest;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Deleting a customer's account. The row stays, without anything personal in it, because orders, payments and
 * refunds point to it and must be kept for the accounts; everything the shop doesn't have to keep is removed.
 * Nothing is erased while an order, a return, a refund or a custom artwork is still open.
 */
class AccountErasure
{
    /** @return list<string> why this account can't be erased yet (keys for the page to explain) */
    public function blockers(User $user): array
    {
        return array_keys(array_filter([
            'staff' => $user->canAccessAdminPanel(),
            // Their sold work, certificates, earnings and ID papers need a person to sort out.
            'artist' => $user->artistProfile()->exists(),
            'orders' => $this->hasOpenOrder($user),
            'returns' => ReturnRequest::where('user_id', $user->id)->whereIn('status', ReturnStatus::open())->exists(),
            'refunds' => ReturnDesk::cancelledToRefund()->whereHas('order', fn ($q) => $q->where('user_id', $user->id))->exists(),
            'commissions' => CommissionRequest::where('user_id', $user->id)->where(fn ($q) => $q->whereIn('status', CommissionRequest::OPEN)
                ->orWhere('deposit_outcome', CommissionRequest::DEPOSIT_REFUND_DUE))->exists(),
        ]));
    }

    /** Waiting, on its way, or delivered so recently that it can still be returned. An order's own status stays "processing" after delivery. */
    private function hasOpenOrder(User $user): bool
    {
        $over = [ShipmentStatus::Delivered->value, ShipmentStatus::Completed->value, ShipmentStatus::Cancelled->value, ShipmentStatus::Returned->value, ShipmentStatus::Refunded->value];

        return Order::where('user_id', $user->id)->where(fn ($q) => $q->where('status', OrderStatus::Pending->value)
            ->orWhere(fn ($q) => $q->where('status', OrderStatus::Processing->value)->whereHas('shipments', fn ($q) => $q
                ->whereNotIn('status', $over)->orWhere('delivered_at', '>', now()->subDays(ReturnDesk::windowDays())))))->exists();
    }

    public function erase(AccountDeletionRequest $request, User $by): void
    {
        DB::transaction(function () use ($request, $by) {
            $request = AccountDeletionRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $user = User::whereKey($request->user_id)->lockForUpdate()->firstOrFail();
            if ($request->status !== AccountDeletionRequest::OPEN) {
                throw ValidationException::withMessages(['request' => __('This request is already closed.')]);
            }
            if ($this->blockers($user)) {
                throw ValidationException::withMessages(['request' => __('This account can\'t be deleted yet.')]);
            }

            $this->removePersonalData($user);
            $request->forceFill(['status' => AccountDeletionRequest::ERASED, 'handled_by' => $by->id, 'handled_at' => now()])->save();
            activity('security')->causedBy($by)->performedOn($user)->event('account-erased')->log('Account deleted on request');
        });
    }

    private function removePersonalData(User $user): void
    {
        $id = $user->id;
        $user->clearMediaCollection('avatar');
        foreach (['addresses', 'carts', 'wishlists', 'artist_follows', 'viewing_appointments', 'offers'] as $table) {
            DB::table($table)->where('user_id', $id)->when($table === 'offers', fn ($q) => $q->whereNull('order_id'))->delete();
        }
        ContactMessage::where('user_id', $id)->delete();
        $user->notifications()->delete();
        // The artist keeps the conversation, but without the phone numbers and links that were hidden in it.
        DB::table('messages')->where('sender_id', $id)->update(['body' => DB::raw('masked_body')]);
        DB::table('commission_requests')->where('user_id', $id)->update(['brief' => '—']);
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        $user->tokens()->delete();
        // Old names, emails and phones in the change log.
        DB::table('activity_log')->where('log_name', 'changes')->where('subject_type', $user->getMorphClass())->where('subject_id', $id)->delete();

        // Quietly: the change log must not write down what is being erased.
        $user->forceFill([
            'name' => 'Customer', 'email' => "deleted-{$id}@deleted.invalid", 'phone' => null, 'image' => null, 'status' => 'blocked',
            'password' => Str::random(60), 'remember_token' => Str::random(60),
            'email_verified_at' => null, 'phone_verified_at' => null, 'last_login_at' => null, 'contact_flags' => 0,
        ])->saveQuietly();
    }
}
