<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    protected const SUPPORTED_LOCALES = ['en', 'ta'];

    public function switch(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, self::SUPPORTED_LOCALES, true), 404);

        if ($user = $request->user()) {
            $user->update(['locale' => $locale]);
        } else {
            $request->session()->put('locale', $locale);
        }

        return redirect()->back();
    }
}
