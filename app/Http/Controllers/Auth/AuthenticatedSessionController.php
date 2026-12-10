<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Psr\Http\Message\ServerRequestInterface;

class AuthenticatedSessionController extends Controller
{
    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    public function authenticate(ServerRequestInterface $request): RedirectResponse
    {
        $input = (array) ($request->getParsedBody() ?? []);

        // get credentials from user.
        // import Illuminate\Support\Facades\Validator
        $validator = Validator::make(
            $input,
            [
                'email' => 'required',
                'password' => 'required',
            ],
        );

        // authenticate by using $validator->passes() and Auth::attempt()
        if ($validator->passes()) {
            $credentials = $validator->safe()->only(['email', 'password']);

            if (Auth::attempt($credentials + ['is_active' => true], false)) {
                // regenerate the new session ID
                session()->regenerate();

                // redirect to the requested URL or to route dashboard if does not specify
                return redirect()->intended(route('dashboard', absolute: false))
                    ->with('success', 'เข้าสู่ระบบเรียบร้อยแล้ว');
            }

            $validator
                ->errors()
                ->add('email', trans('auth.failed'));
            $validator
                ->errors()
                ->add(
                    'credentials',
                    'The provided credentials do not match our records.',
                );
        }

        // if cannot authenticate redirect back to loginForm with error message.
        return redirect()
            ->back()
            ->withErrors($validator)
            ->withInput([
                'email' => is_string($input['email'] ?? null) ? $input['email'] : '',
            ]);
    }

    public function logout(): RedirectResponse
    {
        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();

        return redirect('/')->with('success', 'ออกจากระบบเรียบร้อยแล้ว');
    }
}
