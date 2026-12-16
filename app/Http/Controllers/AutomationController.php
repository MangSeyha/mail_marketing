<?php

namespace App\Http\Controllers;

use App\Models\Audience;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\AutomationStep;
use App\Models\Message;
use App\Models\Segment;
use App\Models\Tag;
use App\Services\AutomationEngine;
use App\Services\EmailRenderer;
use Database\Seeders\StarterTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AutomationController extends Controller
{
    public const RECIPES = [
        'blank' => 'Start from scratch',
        'welcome' => 'Welcome series (3 emails over a week)',
        'tag_followup' => 'Tag follow-up (email → wait → reminder if not opened)',
        'reengage' => 'Re-engagement (email, then tag non-openers)',
    ];

    public function index()
    {
        $automations = Automation::with(['audience', 'triggerTag'])
            ->withCount([
                'steps',
                'runs as active_runs' => fn ($q) => $q->where('status', 'active'),
                'runs as completed_runs' => fn ($q) => $q->where('status', 'completed'),
                'runs',
            ])
            ->latest()
            ->get();

        return view('automations.index', compact('automations'));
    }

    public function create()
    {
        $audiences = Audience::with('tags')->orderBy('name')->get();
        if ($audiences->isEmpty()) {
            return redirect()->route('audiences.create')->with('status', 'Create an audience first.');
        }

        return view('automations.create', ['audiences' => $audiences, 'recipes' => self::RECIPES, 'triggers' => Automation::TRIGGERS]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'audience_id' => ['required', 'exists:audiences,id'],
            'trigger' => ['required', Rule::in(array_keys(Automation::TRIGGERS))],
            'trigger_tag_id' => ['nullable', 'required_if:trigger,tag_added', Rule::exists('tags', 'id')->where('audience_id', $request->input('audience_id'))],
            'recipe' => ['nullable', Rule::in(array_keys(self::RECIPES))],
        ]);

        $automation = DB::transaction(function () use ($data) {
            $automation = Automation::create([
                'name' => $data['name'],
                'audience_id' => $data['audience_id'],
                'trigger' => $data['trigger'],
                'trigger_tag_id' => $data['trigger'] === 'tag_added' ? $data['trigger_tag_id'] : null,
                'status' => 'draft',
            ]);

            $this->applyRecipe($automation, $data['recipe'] ?? 'blank');

            return $automation;
        });

        return redirect()->route('automations.show', $automation)->with('status', 'Automation created. Design the emails, then turn it on.');
    }

    public function show(Automation $automation)
    {
        $automation->load(['audience.tags', 'triggerTag', 'steps']);

        $stepStats = Message::query()
            ->whereIn('automation_step_id', $automation->steps->pluck('id'))
            ->selectRaw('automation_step_id, COUNT(*) as sent, SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) as opens, SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as clicks')
            ->groupBy('automation_step_id')
            ->get()
            ->keyBy('automation_step_id');

        $waiting = AutomationRun::where('automation_id', $automation->id)->where('status', 'active')
            ->selectRaw('position, COUNT(*) as c')->groupBy('position')->pluck('c', 'position');

        $runCounts = AutomationRun::where('automation_id', $automation->id)
            ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        return view('automations.show', [
            'automation' => $automation,
            'stepStats' => $stepStats,
            'waiting' => $waiting,
            'runCounts' => $runCounts,
            'segments' => Segment::where('audience_id', $automation->audience_id)->orderBy('name')->get(),
            'triggers' => Automation::TRIGGERS,
            'stepTypes' => AutomationStep::TYPES,
            'conditions' => AutomationStep::CONDITIONS,
        ]);
    }

    public function update(Request $request, Automation $automation)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'trigger' => ['required', Rule::in(array_keys(Automation::TRIGGERS))],
            'trigger_tag_id' => ['nullable', 'required_if:trigger,tag_added', Rule::exists('tags', 'id')->where('audience_id', $automation->audience_id)],
            'allow_reentry' => ['boolean'],
        ]);
        $data['allow_reentry'] = $request->boolean('allow_reentry');
        if ($data['trigger'] !== 'tag_added') {
            $data['trigger_tag_id'] = null;
        }

        $automation->update($data);

        return back()->with('status', 'Automation settings saved.');
    }

    public function destroy(Automation $automation)
    {
        $automation->delete();

        return redirect()->route('automations.index')->with('status', 'Automation deleted.');
    }

    public function setStatus(Request $request, Automation $automation)
    {
        $status = $request->validate(['status' => ['required', Rule::in(['active', 'paused'])]])['status'];

        if ($status === 'active') {
            $automation->load('steps');
            $problems = [];
            if ($automation->steps->isEmpty()) {
                $problems[] = 'Add at least one step.';
            }
            foreach ($automation->steps->where('type', 'email') as $step) {
                if (! $step->subject || ! $step->html) {
                    $problems[] = 'Step '.($step->position + 1).': design the email and give it a subject.';
                }
            }
            if ($automation->trigger === 'tag_added' && ! $automation->trigger_tag_id) {
                $problems[] = 'Choose the tag that starts this automation.';
            }
            if ($problems) {
                return back()->withErrors(['activate' => implode(' ', $problems)]);
            }
        }

        $automation->update(['status' => $status]);

        if ($status === 'active') {
            // Wake up runs that were parked while paused.
            AutomationRun::where('automation_id', $automation->id)->where('status', 'active')
                ->whereNull('next_run_at')->update(['next_run_at' => now()]);
        }

        return back()->with('status', $status === 'active' ? 'Automation is live ✅' : 'Automation paused. Contacts in progress will wait.');
    }

    public function enroll(Request $request, Automation $automation, AutomationEngine $engine)
    {
        $data = $request->validate([
            'target' => ['required', Rule::in(['all', 'segment', 'tag'])],
            'segment_id' => ['nullable', 'required_if:target,segment', 'integer'],
            'tag_id' => ['nullable', 'required_if:target,tag', 'integer'],
        ]);

        if (! $automation->isActive()) {
            return back()->withErrors(['enroll' => 'Turn the automation on before adding contacts.']);
        }

        $query = $automation->audience->contacts()->getQuery()->where('status', 'subscribed');
        if ($data['target'] === 'segment' && ($segment = Segment::where('audience_id', $automation->audience_id)->find($data['segment_id']))) {
            $query = $segment->contactsQuery()->where('status', 'subscribed');
        }
        if ($data['target'] === 'tag') {
            $query->whereHas('tags', fn ($q) => $q->where('tags.id', $data['tag_id']));
        }

        $count = 0;
        $query->chunkById(500, function ($contacts) use ($engine, $automation, &$count) {
            foreach ($contacts as $contact) {
                if ($engine->enroll($automation, $contact)) {
                    $count++;
                }
            }
        });

        return back()->with('status', number_format($count).' contact(s) added to this automation.');
    }

    public function addStep(Request $request, Automation $automation)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(AutomationStep::TYPES))],
            'position' => ['nullable', 'integer', 'min:0'],
        ]);

        $count = $automation->steps()->count();
        $position = min((int) ($data['position'] ?? $count), $count);

        DB::transaction(function () use ($automation, $position, $data) {
            AutomationStep::where('automation_id', $automation->id)->where('position', '>=', $position)->increment('position');
            AutomationRun::where('automation_id', $automation->id)->where('status', 'active')->where('position', '>', $position)->increment('position');

            $this->makeStep($automation, $data['type'], $position);
        });

        $step = $automation->steps()->where('position', $position)->first();

        if ($step->type === 'email') {
            return redirect()->route('builder.edit', ['step', $step->id])->with('status', 'Design your automation email.');
        }

        return redirect()->to(route('automations.show', $automation).'#step-'.$step->id)->with('status', 'Step added.');
    }

    public function updateStep(Request $request, AutomationStep $step)
    {
        $config = match ($step->type) {
            'wait' => $request->validate([
                'amount' => ['required', 'integer', 'min:1', 'max:1000'],
                'unit' => ['required', Rule::in(['minutes', 'hours', 'days', 'weeks'])],
            ]),
            'add_tag', 'remove_tag' => $request->validate([
                'tag_id' => ['required', Rule::exists('tags', 'id')->where('audience_id', $step->automation->audience_id)],
            ]),
            'condition' => $request->validate([
                'rule' => ['required', Rule::in(array_keys(AutomationStep::CONDITIONS))],
                'tag_id' => ['nullable', 'required_if:rule,has_tag,not_has_tag', Rule::exists('tags', 'id')->where('audience_id', $step->automation->audience_id)],
            ]),
            default => [],
        };

        if ($step->type === 'email') {
            $data = $request->validate(['subject' => ['required', 'string', 'max:190'], 'preview_text' => ['nullable', 'string', 'max:190']]);
            $step->update($data + ['html' => EmailRenderer::render($step->design ?: EmailRenderer::defaultDesign(), $data['preview_text'] ?? null)]);
        } else {
            $step->update(['config' => $config]);
        }

        return redirect()->to(route('automations.show', $step->automation_id).'#step-'.$step->id)->with('status', 'Step saved.');
    }

    public function deleteStep(AutomationStep $step)
    {
        $automation = $step->automation;

        DB::transaction(function () use ($step, $automation) {
            AutomationRun::where('automation_id', $automation->id)->where('status', 'active')->where('position', '>', $step->position)->decrement('position');
            $step->delete();
            $automation->normalizePositions();
        });

        return redirect()->route('automations.show', $automation)->with('status', 'Step removed.');
    }

    public function moveStep(Request $request, AutomationStep $step)
    {
        $direction = $request->input('direction') === 'up' ? -1 : 1;
        $automation = $step->automation;
        $automation->normalizePositions();
        $step->refresh();

        $other = AutomationStep::where('automation_id', $automation->id)->where('position', $step->position + $direction)->first();
        if ($other) {
            DB::transaction(function () use ($step, $other) {
                [$a, $b] = [$step->position, $other->position];
                $step->update(['position' => $b]);
                $other->update(['position' => $a]);
            });
        }

        return redirect()->to(route('automations.show', $automation).'#step-'.$step->id);
    }

    private function makeStep(Automation $automation, string $type, int $position, array $extra = []): AutomationStep
    {
        $defaults = match ($type) {
            'wait' => ['config' => ['amount' => 1, 'unit' => 'days']],
            'add_tag', 'remove_tag' => ['config' => ['tag_id' => $automation->audience->tags()->value('id')]],
            'condition' => ['config' => ['rule' => 'opened_previous']],
            'email' => ['design' => EmailRenderer::defaultDesign()],
            default => [],
        };

        $step = new AutomationStep(array_merge($defaults, $extra, [
            'automation_id' => $automation->id,
            'type' => $type,
            'position' => $position,
        ]));
        if ($step->type === 'email' && $step->design) {
            $step->html = EmailRenderer::render($step->design, $step->preview_text);
        }
        $step->save();

        return $step;
    }

    private function applyRecipe(Automation $automation, string $recipe): void
    {
        $welcome = StarterTemplates::all()['welcome']['design'];
        $simple = fn (string $heading, string $body) => [
            'settings' => EmailRenderer::defaultSettings(),
            'blocks' => [
                ['id' => 'h', 'type' => 'heading', 'text' => $heading, 'level' => 2, 'align' => 'left'],
                ['id' => 't', 'type' => 'text', 'html' => '<p>'.$body.'</p>', 'align' => 'left'],
                ['id' => 'b', 'type' => 'button', 'text' => 'Take a look', 'url' => 'https://example.com', 'background' => '#1d4ed8', 'color' => '#ffffff', 'align' => 'left', 'radius' => 6],
            ],
        ];

        $steps = match ($recipe) {
            'welcome' => [
                ['email', ['subject' => 'Welcome to {{audience_name}}!', 'design' => $welcome]],
                ['wait', ['config' => ['amount' => 2, 'unit' => 'days']]],
                ['email', ['subject' => '{{first_name}}, here are our most popular picks', 'design' => $simple('Our most popular picks', 'Hi {{first_name}}, here is what other members love most.')]],
                ['wait', ['config' => ['amount' => 5, 'unit' => 'days']]],
                ['email', ['subject' => 'A little something for you', 'design' => $simple('A gift for new members', 'Thanks for being with us, {{first_name}}. Here is a special offer just for you.')]],
            ],
            'tag_followup' => [
                ['email', ['subject' => 'Thanks for your interest, {{first_name}}', 'design' => $simple('Thanks for your interest', 'Here is the information you asked for.')]],
                ['wait', ['config' => ['amount' => 3, 'unit' => 'days']]],
                ['condition', ['config' => ['rule' => 'not_opened_previous']]],
                ['email', ['subject' => 'Did you see this?', 'design' => $simple('Just checking in', 'We sent you some information a few days ago — here it is again in case you missed it.')]],
            ],
            'reengage' => [
                ['email', ['subject' => 'We miss you, {{first_name}}', 'design' => $simple('It has been a while', 'Still interested in hearing from us? Click below to stay subscribed.')]],
                ['wait', ['config' => ['amount' => 7, 'unit' => 'days']]],
                ['condition', ['config' => ['rule' => 'not_clicked_previous']]],
                ['add_tag', ['config' => ['tag_id' => Tag::firstOrCreate(['audience_id' => $automation->audience_id, 'name' => 'Inactive'])->id]]],
            ],
            default => [],
        };

        foreach ($steps as $i => [$type, $extra]) {
            $this->makeStep($automation, $type, $i, $extra);
        }
    }
}
