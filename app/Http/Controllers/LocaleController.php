<?php

namespace App\Http\Controllers;

use App\Support\Locale;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    /** Header language button: remembered for this visit, and on the account when signed in. */
    public function update(Request $request)
    {
        $validated = $request->validate(['locale' => ['required', Rule::in(Locale::SUPPORTED)]]);

        $request->session()->put('locale', $validated['locale']);
        $request->user()?->forceFill(['locale' => $validated['locale']])->save();

        return back();
    }
}
