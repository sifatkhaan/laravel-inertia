<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\StaffTwoStep;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The code step of a team member's sign-in (step 6.4). */
class StaffVerifyController extends Controller
{
    public function __construct(private readonly StaffTwoStep $twoStep) {}

    public function show(Request $request)
    {
        $user = $request->user();
        if ($this->twoStep->passed($request, $user)) {
            return redirect()->intended(route('admin.dashboard'));
        }
        $error = null;
        try {
            $this->twoStep->send($request, $user);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $error = $e->validator->errors()->first('code');
        }

        return inertia('Auth/StaffVerify', [
            'email' => Str::mask($user->email, '*', 2, max(1, strpos($user->email, '@') - 2)),
            'pending' => $this->twoStep->pending($request, $user),
            'minutes' => StaffTwoStep::MINUTES,
            'trustDays' => (int) config('security.staff_trust_days'),
            'sendError' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'digits:6'], 'trust' => ['boolean']]);
        $this->twoStep->verify($request, $request->user(), $data['code'], (bool) ($data['trust'] ?? false));

        return redirect()->intended(route('admin.dashboard'));
    }

    public function resend(Request $request)
    {
        $this->twoStep->send($request, $request->user(), true);

        return back()->with('success', __('A new code is on its way.'));
    }
}
