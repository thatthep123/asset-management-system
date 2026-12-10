<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Psr\Http\Message\ServerRequestInterface;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(ServerRequestInterface $request): RedirectResponse
    {
        $input = $request->getParsedBody() ?? [];
        $validated = Validator::make($input, [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ])->validateWithBag('updatePassword');

        auth()->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว');
    }
}
