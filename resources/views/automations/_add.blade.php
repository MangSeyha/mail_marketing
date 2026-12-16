<div class="flow-line"></div>
<div class="dropdown flow-add">
    <button type="button" data-dropdown title="Add a step here">＋</button>
    <div class="dropdown-menu">
        @foreach (\App\Models\AutomationStep::TYPES as $type => $label)
            <form method="POST" action="{{ route('automations.steps.store', $automation) }}">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">
                <input type="hidden" name="position" value="{{ $position }}">
                <button>{{ ['email' => '✉', 'wait' => '⏱', 'add_tag' => '＋', 'remove_tag' => '－', 'condition' => '⑂'][$type] }} {{ $label }}</button>
            </form>
        @endforeach
    </div>
</div>
<div class="flow-line"></div>
