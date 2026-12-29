{{-- All websites, or chosen groups and websites, for a Telegram chat (ChoosesTelegramWebsites). --}}
<div class="field">
    <span>Websites</span>
    <div class="segmented self-start" role="group" aria-label="Websites">
        <button type="button" wire:click="$set('allWebsites', true)" aria-pressed="{{ $allWebsites ? 'true' : 'false' }}">{{ auth()->user()->hasFullAccess() ? 'All websites and the server' : 'All my websites' }}</button>
        <button type="button" wire:click="$set('allWebsites', false)" aria-pressed="{{ $allWebsites ? 'false' : 'true' }}">Only chosen ones</button>
    </div>
    @unless ($allWebsites)
        <div class="mt-1 max-h-72 overflow-y-auto rounded-lg border border-line">
            @forelse ($choices as $group)
                <div class="border-t border-line px-3 py-2 first:border-t-0" wire:key="choice-group-{{ $group->id }}">
                    <label class="flex items-center gap-2.5 text-[13.5px] font-medium">
                        <input type="checkbox" wire:model.live="groupIds" value="{{ $group->id }}">
                        <x-menu-icon name="groups" class="size-4 text-muted" /> {{ $group->name }}
                        <span class="text-[12px] font-normal text-muted">whole group, new websites too</span>
                    </label>
                    @unless (in_array($group->id, array_map(intval(...), $groupIds), true))
                        @foreach ($group->websites as $website)
                            <label class="mt-1.5 flex items-center gap-2.5 pl-6 text-[13px]" wire:key="choice-website-{{ $website->id }}">
                                <input type="checkbox" wire:model="websiteIds" value="{{ $website->id }}"> {{ $website->name }}
                            </label>
                        @endforeach
                    @endunless
                </div>
            @empty
                <p class="p-3 text-[13px] text-muted">No websites yet.</p>
            @endforelse
        </div>
    @endunless
    @error('websiteIds') <small class="error">{{ $message }}</small> @enderror
</div>
