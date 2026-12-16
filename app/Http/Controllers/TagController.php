<?php

namespace App\Http\Controllers;

use App\Models\Audience;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TagController extends Controller
{
    public function index(Audience $audience)
    {
        $tags = $audience->tags()->withCount('contacts')->get();

        return view('audiences.tags', compact('audience', 'tags'));
    }

    public function store(Request $request, Audience $audience)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('tags')->where('audience_id', $audience->id)],
        ]);
        $audience->tags()->create($data);

        return back()->with('status', 'Tag created.');
    }

    public function update(Request $request, Tag $tag)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('tags')->where('audience_id', $tag->audience_id)->ignore($tag->id)],
        ]);
        $tag->update($data);

        return back()->with('status', 'Tag renamed.');
    }

    public function destroy(Tag $tag)
    {
        $tag->delete();

        return back()->with('status', 'Tag deleted (contacts were kept).');
    }
}
