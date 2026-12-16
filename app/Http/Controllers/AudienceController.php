<?php

namespace App\Http\Controllers;

use App\Models\Audience;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AudienceController extends Controller
{
    public function index()
    {
        $audiences = Audience::query()
            ->withCount([
                'contacts',
                'contacts as subscribed_count' => fn ($q) => $q->where('status', 'subscribed'),
                'contacts as unsubscribed_count' => fn ($q) => $q->where('status', 'unsubscribed'),
                'campaigns',
            ])
            ->orderBy('name')
            ->get();

        return view('audiences.index', compact('audiences'));
    }

    public function create()
    {
        return view('audiences.form', ['audience' => new Audience([
            'from_name' => auth()->user()->name,
            'from_email' => config('mail.from.address'),
            'company' => 'teamitcambodia',
            'address' => 'Phnom Penh, Cambodia',
        ])]);
    }

    public function store(Request $request)
    {
        $audience = Audience::create($this->validated($request));

        return redirect()->route('audiences.show', $audience)->with('status', 'Audience created. Add contacts by importing a CSV, adding them manually, or sharing your signup form.');
    }

    public function show(Audience $audience)
    {
        $counts = $audience->contacts()
            ->select('status', DB::raw('COUNT(*) as c'))
            ->groupBy('status')
            ->pluck('c', 'status');

        $since = now()->subDays(29)->startOfDay();
        $newThisMonth = $audience->contacts()->where('subscribed_at', '>=', $since)->count();
        $unsubsThisMonth = $audience->contacts()->where('unsubscribed_at', '>=', $since)->count();

        $stats = Message::statsFor(Message::query()->whereIn('contact_id', $audience->contacts()->select('id')));

        $topTags = $audience->tags()->withCount('contacts')->orderByDesc('contacts_count')->take(8)->get();
        $segments = $audience->segments()->get();
        $recentContacts = $audience->contacts()->latest()->take(8)->get();

        return view('audiences.show', compact('audience', 'counts', 'newThisMonth', 'unsubsThisMonth', 'stats', 'topTags', 'segments', 'recentContacts'));
    }

    public function edit(Audience $audience)
    {
        return view('audiences.form', compact('audience'));
    }

    public function update(Request $request, Audience $audience)
    {
        $audience->update($this->validated($request));

        return redirect()->route('audiences.show', $audience)->with('status', 'Audience settings saved.');
    }

    public function destroy(Request $request, Audience $audience)
    {
        $request->validate(['confirm' => ['required', Rule::in([$audience->name])]], ['confirm.in' => 'Type the audience name exactly to confirm.']);
        $audience->delete();

        return redirect()->route('audiences.index')->with('status', 'Audience and all its contacts were deleted.');
    }

    public function signupForm(Audience $audience)
    {
        return view('audiences.signup-form', compact('audience'));
    }

    public function updateSignupForm(Request $request, Audience $audience)
    {
        $data = $request->validate([
            'form_title' => ['nullable', 'string', 'max:150'],
            'form_description' => ['nullable', 'string', 'max:1000'],
            'form_button' => ['required', 'string', 'max:40'],
            'form_success_message' => ['nullable', 'string', 'max:500'],
            'form_redirect_url' => ['nullable', 'url', 'max:500'],
            'form_ask_name' => ['boolean'],
            'double_opt_in' => ['boolean'],
        ]);
        $data['form_ask_name'] = $request->boolean('form_ask_name');
        $data['double_opt_in'] = $request->boolean('double_opt_in');

        $audience->update($data);

        return back()->with('status', 'Signup form updated.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'from_name' => ['required', 'string', 'max:150'],
            'from_email' => ['required', 'email', 'max:190'],
            'reply_to' => ['nullable', 'email', 'max:190'],
            'company' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'double_opt_in' => ['boolean'],
        ]);
        $data['double_opt_in'] = $request->boolean('double_opt_in');

        return $data;
    }
}
