<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AdminSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'password' => ['required', 'string', 'max:1024']]);
        if (! Auth::guard('web')->attempt(['email' => strtolower($data['email']), 'password' => $data['password'], 'is_admin' => true])) {
            throw ValidationException::withMessages(['email' => 'No pudimos verificar las credenciales.']);
        }
        $request->session()->regenerate(true);

        return redirect()->route('admin.events.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->forget('issued_invitations');
        $request->session()->regenerate(true);

        return redirect()->route('home');
    }
}
