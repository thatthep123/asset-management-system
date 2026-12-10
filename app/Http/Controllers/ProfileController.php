<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Psr\Http\Message\ServerRequestInterface;

class ProfileController extends Controller
{
    public function showUpdateForm(): View
    {
        return view('profile.update-form', ['user' => Auth::user()]);
    }

    public function update(ServerRequestInterface $request): RedirectResponse
    {
        $user = Auth::user();
        $validated = Validator::make($request->getParsedBody() ?? [], [
            'name' => ['required', 'string', 'max:255'],
        ])->validate();
        $user->fill($validated);

        $user->save();

        return redirect()->route('profile.edit')->with('success', 'อัปเดตข้อมูลบัญชีเรียบร้อยแล้ว');
    }
}
