<?php

namespace App\Http\Controllers;

use App\Models\Audience;
use App\Models\Segment;
use App\Services\SegmentQuery;
use Illuminate\Http\Request;

class SegmentController extends Controller
{
    public function index(Audience $audience)
    {
        $segments = $audience->segments()->get()->each(function (Segment $s) {
            $s->setAttribute('size', $s->contactsQuery()->where('status', 'subscribed')->count());
        });

        return view('segments.index', compact('audience', 'segments'));
    }

    public function create(Audience $audience)
    {
        return view('segments.form', $this->formData($audience, new Segment([
            'match' => 'all',
            'conditions' => [['field' => 'email', 'operator' => 'contains', 'value' => '']],
        ])));
    }

    public function store(Request $request, Audience $audience)
    {
        $segment = $audience->segments()->create($this->validated($request));

        return redirect()->route('segments.show', $segment)->with('status', 'Segment saved.');
    }

    public function show(Segment $segment)
    {
        $contacts = $segment->contactsQuery()->with('tags')->latest('id')->paginate(50);

        return view('segments.show', ['segment' => $segment, 'audience' => $segment->audience, 'contacts' => $contacts]);
    }

    public function edit(Segment $segment)
    {
        return view('segments.form', $this->formData($segment->audience, $segment));
    }

    public function update(Request $request, Segment $segment)
    {
        $segment->update($this->validated($request));

        return redirect()->route('segments.show', $segment)->with('status', 'Segment updated.');
    }

    public function destroy(Segment $segment)
    {
        $audience = $segment->audience;
        $segment->delete();

        return redirect()->route('audiences.segments.index', $audience)->with('status', 'Segment deleted.');
    }

    /** Live count while editing conditions. */
    public function preview(Request $request, Audience $audience)
    {
        $conditions = $this->cleanConditions((array) $request->input('conditions', []));
        $query = SegmentQuery::apply($audience->contacts()->getQuery(), $conditions, $request->input('match') === 'any' ? 'any' : 'all');

        return response()->json([
            'total' => (clone $query)->count(),
            'subscribed' => (clone $query)->where('status', 'subscribed')->count(),
        ]);
    }

    private function formData(Audience $audience, Segment $segment): array
    {
        return [
            'audience' => $audience,
            'segment' => $segment,
            'tags' => $audience->tags()->get(['id', 'name']),
            'campaigns' => $audience->campaigns()->whereIn('status', ['sent', 'sending'])->latest('sent_at')->get(['id', 'name']),
            'fields' => SegmentQuery::FIELDS,
            'operators' => SegmentQuery::OPERATORS,
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'match' => ['required', 'in:all,any'],
            'conditions' => ['required', 'array', 'min:1'],
        ]);
        $data['conditions'] = $this->cleanConditions($data['conditions']);

        return $data;
    }

    private function cleanConditions(array $conditions): array
    {
        return collect($conditions)
            ->filter(fn ($c) => is_array($c) && isset(SegmentQuery::FIELDS[$c['field'] ?? '']))
            ->map(fn ($c) => [
                'field' => $c['field'],
                'operator' => (string) ($c['operator'] ?? ''),
                'value' => is_scalar($c['value'] ?? null) ? (string) $c['value'] : '',
                'key' => isset($c['key']) ? preg_replace('/[^A-Za-z0-9_]/', '', (string) $c['key']) : null,
            ])
            ->values()
            ->all();
    }
}
