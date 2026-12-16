<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (User::count() === 0 && config('marketing.first_user_web_signup')) {
            return redirect()->route('register');
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = Str::lower($request->input('email')).'|'.$request->ip();
        // Second limit per account across all IPs, against slow distributed password guessing.
        $accountKey = 'login-account:'.Str::lower($request->input('email'));

        foreach ([[$key, 5], [$accountKey, 20]] as [$k, $max]) {
            if (RateLimiter::tooManyAttempts($k, $max)) {
                throw ValidationException::withMessages([
                    'email' => 'Too many login attempts. Try again in '.RateLimiter::availableIn($k).' seconds.',
                ]);
            }
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key);
            RateLimiter::hit($accountKey, 900);

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($accountKey);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function showRegister()
    {
        abort_unless($this->registrationAllowed(), 403, 'Registration is closed. Ask an admin to add you under Team.');

        return view('auth.register', ['firstUser' => User::count() === 0]);
    }

    public function register(Request $request)
    {
        abort_unless($this->registrationAllowed(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = User::create($data + ['is_admin' => User::count() === 0]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Welcome to '.config('marketing.name').'! Start by creating your first audience.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function registrationAllowed(): bool
    {
        if (User::count() === 0) {
            return (bool) config('marketing.first_user_web_signup');
        }

        return (bool) config('marketing.open_registration');
    }
}
