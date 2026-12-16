<?php

namespace App\Http\Controllers;

use App\Models\Audience;
use App\Models\Contact;
use App\Models\EmailEvent;
use App\Models\Segment;
use App\Models\Tag;
use App\Services\AutomationEngine;
use App\Services\SegmentQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use App\Rules\NotTypoEmail;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    public function index(Request $request, Audience $audience)
    {
        $contacts = $this->filtered($request, $audience)
            ->with('tags')
            ->orderBy(...$this->sort($request))
            ->paginate(50)
            ->withQueryString();

        return view('contacts.index', [
            'audience' => $audience,
            'contacts' => $contacts,
            'tags' => $audience->tags()->get(),
            'segments' => $audience->segments()->get(),
            'filters' => $request->only(['q', 'status', 'tag', 'segment', 'sort']),
        ]);
    }

    public function create(Audience $audience)
    {
        return view('contacts.form', [
            'audience' => $audience,
            'contact' => new Contact(['status' => 'subscribed']),
            'tags' => $audience->tags()->get(),
        ]);
    }

    public function store(Request $request, Audience $audience)
    {
        $data = $this->validated($request, $audience);
        $data['fields'] = $this->customFields($request);

        $contact = $audience->contacts()->create($data + ['source' => 'manual']);
        $contact->addTags($request->input('tags', []));

        return redirect()->route('contacts.show', $contact)->with('status', 'Contact added.');
    }

    public function show(Contact $contact)
    {
        $contact->load(['audience', 'tags']);

        $activity = EmailEvent::query()
            ->whereIn('message_id', $contact->messages()->select('id'))
            ->with(['message.campaign', 'message.automationStep.automation'])
            ->latest('created_at')
            ->take(100)
            ->get();

        $messages = $contact->messages()->with(['campaign', 'automationStep.automation'])->latest()->take(50)->get();
        $runs = $contact->automationRuns()->with('automation')->latest()->get();
        $automations = $contact->audience->automations()->where('status', 'active')->get();

        return view('contacts.show', [
            'contact' => $contact,
            'activity' => $activity,
            'messages' => $messages,
            'runs' => $runs,
            'automations' => $automations,
            'allTags' => $contact->audience->tags()->get(),
        ]);
    }

    public function edit(Contact $contact)
    {
        return view('contacts.form', [
            'audience' => $contact->audience,
            'contact' => $contact,
            'tags' => $contact->audience->tags()->get(),
        ]);
    }

    public function update(Request $request, Contact $contact)
    {
        $data = $this->validated($request, $contact->audience, $contact);
        $data['fields'] = $this->customFields($request);

        if ($data['status'] === 'unsubscribed' && $contact->status !== 'unsubscribed') {
            $data['unsubscribed_at'] = now();
        }

        $contact->update($data);

        $wanted = array_map('intval', $request->input('tags', []));
        $current = $contact->tags()->pluck('tags.id')->all();
        $contact->removeTags(array_diff($current, $wanted));
        $contact->addTags(array_diff($wanted, $current));

        return redirect()->route('contacts.show', $contact)->with('status', 'Contact updated.');
    }

    public function destroy(Contact $contact)
    {
        $audience = $contact->audience;
        $contact->delete();

        return redirect()->route('audiences.contacts.index', $audience)->with('status', 'Contact permanently deleted.');
    }

    public function updateTags(Request $request, Contact $contact)
    {
        $request->validate(['add' => ['nullable', 'string', 'max:100'], 'remove' => ['nullable', 'integer']]);

        if ($name = trim((string) $request->input('add'))) {
            $tag = Tag::firstOrCreate(['audience_id' => $contact->audience_id, 'name' => $name]);
            $contact->addTags([$tag->id]);
        }
        if ($remove = $request->integer('remove')) {
            $contact->removeTags([$remove]);
        }

        return back();
    }

    public function bulk(Request $request, Audience $audience, AutomationEngine $engine)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['add_tag', 'remove_tag', 'subscribe', 'unsubscribe', 'delete', 'enroll'])],
            'ids' => ['array'],
            'ids.*' => ['integer'],
            'all_matching' => ['boolean'],
            'tag_id' => ['nullable', 'integer'],
            'new_tag' => ['nullable', 'string', 'max:100'],
            'automation_id' => ['nullable', 'integer'],
        ]);

        $query = $request->boolean('all_matching')
            ? $this->filtered($request, $audience)
            : $audience->contacts()->whereIn('id', $data['ids'] ?? [])->getQuery();

        $tagId = $data['tag_id'] ?? null;
        if (! empty($data['new_tag'])) {
            $tagId = Tag::firstOrCreate(['audience_id' => $audience->id, 'name' => trim($data['new_tag'])])->id;
        }

        $affected = 0;
        $query->chunkById(500, function ($contacts) use ($data, $tagId, $audience, $engine, &$affected) {
            foreach ($contacts as $contact) {
                match ($data['action']) {
                    'add_tag' => $tagId ? $contact->addTags([$tagId]) : null,
                    'remove_tag' => $tagId ? $contact->removeTags([$tagId]) : null,
                    'subscribe' => $contact->status !== 'subscribed' ? $contact->update(['status' => 'subscribed']) : null,
                    'unsubscribe' => $contact->unsubscribe(),
                    'delete' => $contact->delete(),
                    'enroll' => ($a = $audience->automations()->find($data['automation_id'] ?? 0)) ? $engine->enroll($a, $contact) : null,
                };
                $affected++;
            }
        });

        return back()->with('status', number_format($affected).' contact(s) updated.');
    }

    public function export(Request $request, Audience $audience): StreamedResponse
    {
        $query = $this->filtered($request, $audience)->with('tags');
        $fieldKeys = $audience->contacts()->whereNotNull('fields')->take(500)->pluck('fields')
            ->flatMap(fn ($f) => array_keys((array) $f))->unique()->values()->all();

        $filename = str($audience->name)->slug().'-contacts-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query, $fieldKeys) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel-friendly UTF-8
            fputcsv($out, array_merge(['Email', 'First name', 'Last name', 'Phone', 'Status', 'Tags', 'Source', 'Subscribed at', 'Created at'], $fieldKeys));

            $query->chunkById(1000, function ($contacts) use ($out, $fieldKeys) {
                foreach ($contacts as $c) {
                    \App\Services\CsvSafe::put($out, array_merge([
                        $c->email, $c->first_name, $c->last_name, $c->phone, $c->status,
                        $c->tags->pluck('name')->implode(', '), $c->source,
                        optional($c->subscribed_at)->toDateTimeString(), $c->created_at->toDateTimeString(),
                    ], array_map(fn ($k) => data_get($c->fields, $k), $fieldKeys)));
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request, Audience $audience): Builder
    {
        $query = Contact::query()->where('contacts.audience_id', $audience->id)->search($request->input('q'));

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($tag = $request->integer('tag')) {
            $query->whereHas('tags', fn ($q) => $q->where('tags.id', $tag));
        }
        if ($segmentId = $request->integer('segment')) {
            $segment = Segment::where('audience_id', $audience->id)->find($segmentId);
            if ($segment) {
                $query = SegmentQuery::apply($query, $segment->conditions ?? [], $segment->match);
            }
        }

        return $query;
    }

    private function sort(Request $request): array
    {
        return match ($request->input('sort')) {
            'email' => ['email', 'asc'],
            'name' => ['first_name', 'asc'],
            'oldest' => ['id', 'asc'],
            default => ['id', 'desc'],
        };
    }

    private function validated(Request $request, Audience $audience, ?Contact $contact = null): array
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $emailChanged = ! $contact || $contact->email !== $request->input('email');

        $data = $request->validate([
            'email' => array_filter([
                'required', 'email', 'max:190',
                Rule::unique('contacts', 'email')->where('audience_id', $audience->id)->ignore($contact?->id),
                // Only check new/changed addresses, so editing an older contact's name still works.
                $emailChanged ? new NotTypoEmail : null,
            ]),
            'first_name' => ['nullable', 'string', 'max:190'],
            'last_name' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:50'],
            'status' => ['required', Rule::in(Contact::STATUSES)],
            'tags' => ['array'],
            'tags.*' => ['integer'],
        ], ['email.unique' => 'This email is already in the audience.']);

        unset($data['tags']);

        return $data;
    }

    /** custom_fields[key][] + custom_fields[value][] pairs => ['key' => 'value'] */
    private function customFields(Request $request): ?array
    {
        $keys = (array) $request->input('custom_fields.key', []);
        $values = (array) $request->input('custom_fields.value', []);
        $fields = [];
        foreach ($keys as $i => $key) {
            $key = preg_replace('/[^A-Za-z0-9_]/', '_', trim((string) $key));
            if ($key !== '' && isset($values[$i]) && $values[$i] !== '') {
                $fields[$key] = mb_substr((string) $values[$i], 0, 500);
            }
        }

        return $fields ?: null;
    }
}
