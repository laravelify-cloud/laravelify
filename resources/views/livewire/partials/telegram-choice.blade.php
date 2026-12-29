{{-- Which websites and events a Telegram chat gets (ChoosesTelegramWebsites). --}}
@include('livewire.partials.telegram-websites')

<div class="field">
    <span>Messages</span>
    <div class="grid gap-x-6 gap-y-4 rounded-lg border border-line p-3 md:grid-cols-2">
        @foreach ($eventGroups as $group => $options)
            <div class="flex flex-col gap-1.5">
                <p class="text-[11px] font-medium text-muted">{{ $group }}</p>
                @foreach ($options as $key => $label)
                    <label class="flex items-start gap-2.5 text-[13px]" wire:key="choice-event-{{ $key }}">
                        <input class="mt-0.5" type="checkbox" wire:model="events" value="{{ $key }}"> <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        @endforeach
    </div>
    @if (! $allWebsites && isset($eventGroups['Server']))
        <small class="text-muted">Backups, disk usage, and server patches are about the whole server: they go only to chats for all websites.</small>
    @endif
    @error('events') <small class="error">{{ $message }}</small> @enderror
</div>
