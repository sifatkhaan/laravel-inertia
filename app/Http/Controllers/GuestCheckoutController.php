<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use App\Services\CartService;
use App\Services\EmailCode;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ordering without making an account first: the visitor gives a name and email, types the code we email,
 * and a customer account is made for that email (they can set a password later with "Forgot password").
 * An email that already has an account must log in instead: a code never opens an existing account, so
 * staff and artist accounts stay behind their password. Whether an email has an account is only told
 * after the code proves the visitor owns it.
 */
class GuestCheckoutController extends Controller
{
    public function __construct(private EmailCode $codes, private CartService $carts) {}

    public function show(Request $request)
    {
        if ($this->carts->summary($this->carts->current($request))['count'] === 0) {
            return redirect()->route('cart.index');
        }
        // "Log in" from here comes back to the checkout.
        $request->session()->put('url.intended', route('checkout'));

        return inertia('GuestCheckout', [
            'pending' => $this->codes->pending($request),
            'minutes' => EmailCode::MINUTES,
        ])->withViewData('seo', Seo::make(['title' => __('Checkout'), 'noindex' => true]));
    }

    public function send(Request $request)
    {
        if ($this->carts->summary($this->carts->current($request))['count'] === 0) {
            return redirect()->route('cart.index');
        }
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ]);
        $this->codes->send($request, trim($data['name']), $data['email']);

        return back()->with('success', __('We sent a 6-digit code to :email.', ['email' => $data['email']]));
    }

    public function verify(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']], [
            'code.regex' => __('The code has 6 digits.'),
        ]);
        $proven = $this->codes->verify($request, $data['code']);

        if (User::where('email', $proven['email'])->exists()) {
            return redirect()->route('login')->with('login_email', $proven['email'])
                ->with('status', __('You already have an account with this email. Log in to finish your order; your cart is kept.'));
        }

        $user = DB::transaction(function () use ($proven) {
            $user = User::create([
                'name' => $proven['name'], 'email' => $proven['email'], 'locale' => app()->getLocale(),
                // No password yet: a long random one nobody knows. "Forgot password" sets a real one.
                'password' => Str::password(48),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole(Role::Customer->value);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $this->carts->current($request); // moves the guest cart into the new account

        return redirect()->route('checkout');
    }

    /** Use another email: forgets the code that was sent. */
    public function restart(Request $request)
    {
        $this->codes->forget($request);

        return redirect()->route('checkout.guest');
    }
}
