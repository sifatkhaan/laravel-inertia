<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\CommissionDesk;
use App\Services\PayoutDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Two money rules the team can change: the smallest amount an artist can withdraw, and the share of a custom
 * artwork's price paid in advance. Behind `manage settings` and a fresh password; every change is in the activity log.
 */
class MoneyRulesController extends Controller
{
    public function edit()
    {
        return inertia('Admin/Settings/MoneyRules', [
            'settings' => [
                'payout_minimum' => PayoutDesk::minimum(),
                'deposit_percent' => CommissionDesk::depositPercent(),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'payout_minimum' => ['required', 'integer', 'min:100', 'max:100000'],
            'deposit_percent' => ['required', 'integer', 'min:0', 'max:50'],
        ]);
        $before = ['payout_minimum' => PayoutDesk::minimum(), 'deposit_percent' => CommissionDesk::depositPercent()];
        DB::transaction(function () use ($data) {
            Setting::set('payout.minimum', (int) $data['payout_minimum']);
            Setting::set('commission.deposit_percent', (int) $data['deposit_percent']);
        });
        activity('security')->causedBy($request->user())->event('money-rules')
            ->withProperties(['old' => $before, 'new' => $data])->log('Money rules changed');

        return back()->with('success', __('Saved.'));
    }
}
