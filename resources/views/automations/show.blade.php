@extends('layouts.app')
@section('title', $automation->name)
@section('content')
<div class="crumbs"><a href="{{ route('automations.index') }}">Automations</a> / {{ $automation->name }}</div>
<div class="page-header">
    <div>
        <h1>{{ $automation->name }}</h1>
        <p class="sub">
            <span class="badge badge-{{ ['active' => 'green', 'paused' => 'amber'][$automation->status] ?? 'gray' }}">{{ ucfirst($automation->status) }}</span>
            &nbsp;{{ $automation->audience->name }} ·
            {{ number_format($runCounts['active'] ?? 0) }} in progress · {{ number_format($runCounts['completed'] ?? 0) }} completed · {{ number_format($runCounts['exited'] ?? 0) }} exited
        </p>
    </div>
    <div class="actions">
        <a href="{{ route('reports.automation', $automation) }}" class="btn btn-secondary">📈 Report</a>
        <form method="POST" action="{{ route('automations.status', $automation) }}">
            @csrf
            @if ($automation->isActive())
                <input type="hidden" name="status" value="paused"><button class="btn btn-secondary">⏸ Pause</button>
            @else
                <input type="hidden" name="status" value="active"><button class="btn btn-success">▶ Turn on</button>
            @endif
        </form>
    </div>
</div>

<div class="grid grid-3">
    <div class="span-2">
        <div class="flow">
            {{-- Trigger --}}
            <div class="flow-node trigger">
                <div class="flow-node-head">
                    <span class="flow-ico">⚑</span>
                    <div class="grow"><div class="flow-sub">Trigger</div><div class="flow-title">{{ $automation->triggerLabel() }}</div></div>
                </div>
                <details>
                    <summary>Edit trigger & settings</summary>
                    <form method="POST" action="{{ route('automations.update', $automation) }}" class="flow-edit">
                        @csrf @method('PUT')
                        <div class="form-group"><label>Name</label><input type="text" name="name" value="{{ $automation->name }}" required></div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Starts when</label>
                                <select name="trigger" id="trigger">
                                    @foreach ($triggers as $k => $label)<option value="{{ $k }}" @selected($automation->trigger === $k)>{{ $label }}</option>@endforeach
                                </select>
                            </div>
                            <div class="form-group" data-show-when="#trigger" data-value="tag_added">
                                <label>Tag</label>
                                <select name="trigger_tag_id">
                                    <option value="">Choose…</option>
                                    @foreach ($automation->audience->tags as $t)<option value="{{ $t->id }}" @selected($automation->trigger_tag_id == $t->id)>{{ $t->name }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <label class="checkbox mb"><input type="hidden" name="allow_reentry" value="0"><input type="checkbox" name="allow_reentry" value="1" @checked($automation->allow_reentry)> Contacts can go through this automation more than once</label>
                        <button class="btn btn-primary btn-sm">Save</button>
                    </form>
                </details>
            </div>

            @include('automations._add', ['position' => 0])

            @foreach ($automation->steps as $step)
                @php($stats = $stepStats[$step->id] ?? null)
                <div class="flow-node type-{{ $step->type }}" id="step-{{ $step->id }}">
                    <div class="flow-node-head">
                        <span class="flow-ico">{{ $step->icon() }}</span>
                        <div class="grow">
                            <div class="flow-sub">Step {{ $loop->iteration }} · {{ \App\Models\AutomationStep::TYPES[$step->type] }}
                                @if ($waiting[$step->position] ?? 0) <span class="waiting-pill">{{ number_format($waiting[$step->position]) }} waiting here</span>@endif
                            </div>
                            <div class="flow-title">{{ $step->summary() }}</div>
                            @if ($step->type === 'email' && $stats)
                                <div class="small muted">Sent {{ number_format($stats->sent) }} · Opened {{ $stats->sent ? round($stats->opens / $stats->sent * 100, 1) : 0 }}% · Clicked {{ $stats->sent ? round($stats->clicks / $stats->sent * 100, 1) : 0 }}%</div>
                            @endif
                        </div>
                        <div class="dropdown">
                            <button class="btn btn-ghost btn-sm" data-dropdown>•••</button>
                            <div class="dropdown-menu">
                                @if ($step->type === 'email')<a href="{{ route('builder.edit', ['step', $step->id]) }}">Design email</a>@endif
                                @unless ($loop->first)<form method="POST" action="{{ route('automations.steps.move', $step) }}">@csrf<input type="hidden" name="direction" value="up"><button>Move up</button></form>@endunless
                                @unless ($loop->last)<form method="POST" action="{{ route('automations.steps.move', $step) }}">@csrf<input type="hidden" name="direction" value="down"><button>Move down</button></form>@endunless
                                <form method="POST" action="{{ route('automations.steps.destroy', $step) }}" data-confirm="Remove this step?">@csrf @method('DELETE')<button class="danger">Delete step</button></form>
                            </div>
                        </div>
                    </div>
                    <details @if(($step->type === 'email' && ! $step->subject)) open @endif>
                        <summary>Edit step</summary>
                        <form method="POST" action="{{ route('automations.steps.update', $step) }}" class="flow-edit">
                            @csrf @method('PUT')
                            @switch($step->type)
                                @case('email')
                                    <div class="form-group"><label>Subject</label><input type="text" name="subject" value="{{ $step->subject }}" required placeholder="e.g. Welcome, @{{first_name}}!"></div>
                                    <div class="form-group"><label>Preview text</label><input type="text" name="preview_text" value="{{ $step->preview_text }}"></div>
                                    <div class="flex"><button class="btn btn-primary btn-sm">Save</button><a href="{{ route('builder.edit', ['step', $step->id]) }}" class="btn btn-secondary btn-sm">🎨 Design email</a></div>
                                    @break
                                @case('wait')
                                    <div class="flex">
                                        <span>Wait</span>
                                        <input type="number" name="amount" min="1" max="1000" value="{{ $step->cfg('amount', 1) }}" style="width:90px">
                                        <select name="unit" style="width:auto">
                                            @foreach (['minutes', 'hours', 'days', 'weeks'] as $u)<option value="{{ $u }}" @selected($step->cfg('unit') === $u)>{{ $u }}</option>@endforeach
                                        </select>
                                        <button class="btn btn-primary btn-sm">Save</button>
                                    </div>
                                    @break
                                @case('add_tag')
                                @case('remove_tag')
                                    <div class="flex">
                                        <select name="tag_id" style="width:auto">
                                            @foreach ($automation->audience->tags as $t)<option value="{{ $t->id }}" @selected((int) $step->cfg('tag_id') == $t->id)>{{ $t->name }}</option>@endforeach
                                        </select>
                                        <button class="btn btn-primary btn-sm">Save</button>
                                    </div>
                                    @if ($automation->audience->tags->isEmpty())<p class="help">No tags yet — <a href="{{ route('audiences.tags.index', $automation->audience) }}">create one</a>.</p>@endif
                                    @break
                                @case('condition')
                                    <div class="form-group">
                                        <select name="rule" id="rule-{{ $step->id }}">
                                            @foreach ($conditions as $k => $label)<option value="{{ $k }}" @selected($step->cfg('rule') === $k)>{{ $label }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="form-group" data-show-when="#rule-{{ $step->id }}" data-value="has_tag,not_has_tag">
                                        <select name="tag_id">
                                            <option value="">Choose tag…</option>
                                            @foreach ($automation->audience->tags as $t)<option value="{{ $t->id }}" @selected((int) $step->cfg('tag_id') == $t->id)>{{ $t->name }}</option>@endforeach
                                        </select>
                                    </div>
                                    <p class="help">Contacts who don't meet the condition leave the automation here. Put a wait step before “opened/clicked” checks so people have time to read.</p>
                                    <button class="btn btn-primary btn-sm">Save</button>
                                    @break
                            @endswitch
                        </form>
                    </details>
                </div>
                @include('automations._add', ['position' => $loop->iteration])
            @endforeach

            <div class="flow-end">End of automation</div>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card-header"><h3>How it works</h3></div>
            <div class="card-body small">
                <ol style="margin:0 0 0 16px;padding:0;line-height:1.8">
                    <li>Add steps with the <strong>＋</strong> buttons.</li>
                    <li>Design each email and give it a subject.</li>
                    <li>Click <strong>Turn on</strong>. New contacts that match the trigger enter automatically.</li>
                </ol>
                <p class="muted mt-sm">Emails are only sent to contacts who are still subscribed. Wait steps are processed every minute by the scheduler.</p>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Add existing contacts</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('automations.enroll', $automation) }}" data-confirm="Add these contacts to the automation now? Emails will start sending.">
                    @csrf
                    <div class="form-group">
                        <select name="target" id="enrollTarget">
                            <option value="all">All subscribed contacts</option>
                            <option value="segment">Contacts in a segment</option>
                            <option value="tag">Contacts with a tag</option>
                        </select>
                    </div>
                    <div class="form-group" data-show-when="#enrollTarget" data-value="segment">
                        <select name="segment_id">@foreach ($segments as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
                    </div>
                    <div class="form-group" data-show-when="#enrollTarget" data-value="tag">
                        <select name="tag_id">@foreach ($automation->audience->tags as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
                    </div>
                    <button class="btn btn-secondary" @disabled(! $automation->isActive())>Add contacts</button>
                    @unless ($automation->isActive())<p class="help">Turn the automation on first.</p>@endunless
                </form>
            </div>
        </div>

        <div class="card" style="border-color:#fecaca">
            <div class="card-body">
                <form method="POST" action="{{ route('automations.destroy', $automation) }}" data-confirm="Delete this automation and its history?">
                    @csrf @method('DELETE')
                    <button class="link-btn danger">Delete automation</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
