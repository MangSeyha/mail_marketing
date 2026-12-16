@extends('layouts.app')
@section('title', 'Team')
@section('content')
<div class="page-header"><div><h1>Team</h1><p class="sub">Everyone here can manage all audiences, campaigns and automations.</p></div></div>

<div class="grid grid-3">
    <div class="card span-2">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Added</th><th></th></tr></thead>
                <tbody>
                @foreach ($users as $u)
                    <tr>
                        <td class="title">{{ $u->name }} @if ($u->is(auth()->user()))<span class="muted small">(you)</span>@endif</td>
                        <td>{{ $u->email }}</td>
                        <td>@if ($u->is_admin)<span class="badge badge-blue">Admin</span>@else<span class="badge badge-gray">Member</span>@endif</td>
                        <td class="muted small">{{ $u->created_at->format('M j, Y') }}</td>
                        <td class="text-right">
                            @if (auth()->user()->is_admin && ! $u->is(auth()->user()))
                                <form method="POST" action="{{ route('team.destroy', $u) }}" data-confirm="Remove {{ $u->name }} from the team?">@csrf @method('DELETE')<button class="link-btn danger small">Remove</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @if (auth()->user()->is_admin)
        <form method="POST" action="{{ route('team.store') }}" class="card">
            @csrf
            <div class="card-header"><h3>Add team member</h3></div>
            <div class="card-body">
                <div class="form-group"><label>Name</label><input type="text" name="name" value="{{ old('name') }}" required></div>
                <div class="form-group"><label>Email</label><input type="email" name="email" value="{{ old('email') }}" required></div>
                <div class="form-group"><label>Temporary password</label><input type="text" name="password" required minlength="8" autocomplete="off"><div class="help">They can change it under Account.</div></div>
                <div class="form-group"><label class="checkbox"><input type="checkbox" name="is_admin" value="1"> Admin (can manage the team)</label></div>
                <button class="btn btn-primary">Add member</button>
            </div>
        </form>
    @endif
</div>
@endsection
