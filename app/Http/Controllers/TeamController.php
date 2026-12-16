<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class TeamController extends Controller
{
    public function index()
    {
        return view('team.index', ['users' => User::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->is_admin, 403, 'Only admins can add team members.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            'is_admin' => ['boolean'],
        ]);
        $data['is_admin'] = $request->boolean('is_admin');

        User::create($data);

        return back()->with('status', 'Team member added. Share their password with them securely; they can change it under My account.');
    }

    public function destroy(Request $request, User $user)
    {
        abort_unless($request->user()->is_admin, 403);
        abort_if($user->is($request->user()), 422, 'You cannot remove yourself.');

        $user->delete();

        return back()->with('status', 'Team member removed.');
    }
}
