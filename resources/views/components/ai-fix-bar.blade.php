@props(['ids' => []])
{{-- Which model fixes the selected issues, and how hard it thinks (App\Livewire\Concerns\FixesWithAi) --}}
@php
    $limit = \App\Services\IssueFixer::LIMIT;
    $ids = array_slice(array_map('strval', $ids), 0, $limit);
@endphp
<div class="ai-fix" x-data>
    <label class="ai-fix-all">
        <input type="checkbox" :checked="$wire.selected.length > 0" x-effect="$el.indeterminate = $wire.selected.length > 0 && $wire.selected.length < {{ count($ids) }}"
            @change="$wire.selected = $wire.selected.length ? [] : @js($ids)">
        <span x-text="$wire.selected.length ? $wire.selected.length + ' selected' : 'Select issues'">Select issues</span>
    </label>
    <label class="ai-fix-pick">
        <span>Model</span>
        <select class="input" wire:model="aiChoice">
            @foreach (\App\Services\AiAssistant::AGENTS as $agent => $definition)
                <optgroup label="{{ $definition['product'] }}">
                    @foreach ($definition['models'] as $model => $name)
                        <option value="{{ $agent.':'.$model }}">{{ $definition['label'] }} · {{ $name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </label>
    <label class="ai-fix-pick" x-show="$wire.aiChoice.startsWith('claude:')">
        <span>Effort</span>
        <select class="input" wire:model="aiEffort">
            <option value="">Auto</option>
            @foreach (\App\Services\AiAssistant::AGENTS['claude']['efforts'] as $effort => $name)
                <option value="{{ $effort }}">{{ $name }}</option>
            @endforeach
        </select>
    </label>
    <button class="btn btn-primary" type="button" wire:click="fixWithAi" wire:loading.attr="disabled" wire:target="fixWithAi" x-bind:disabled="$wire.selected.length === 0 || $wire.selected.length > {{ $limit }}">
        <x-menu-icon name="bolt" /> <span x-text="$wire.selected.length > {{ $limit }} ? 'Up to {{ $limit }} at a time' : 'Fix with AI'">Fix with AI</span>
    </button>
</div>
