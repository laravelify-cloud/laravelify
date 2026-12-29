<div class="flex flex-col gap-6">
    <x-page-header title="Users and invites" summary="Give someone access to all websites, or only to chosen groups and websites. They register with a link you send them.">
        <x-slot:actions>
            <button class="btn btn-primary" type="button" wire:click="invite"><x-menu-icon name="plus" /> Give access</button>
        </x-slot:actions>
    </x-page-header>

    @if ($created)
        <x-callout type="success" title="Registration link for {{ $created->label }}">
            <p>Send it only to them: whoever registers with it first gets the access. It works once, until @datetime($created->expires_at).</p>
            <div class="copy-field mt-2">
                <input class="input font-mono text-[12.5px]" value="{{ $created->url() }}" readonly aria-label="Registration link" @focus="$event.target.select()">
                <x-copy-button :text="\Illuminate\Support\Js::from($created->url())" />
            </div>
        </x-callout>
    @endif

    <x-layer-card title="Users" flush>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Name</th><th>Access</th><th>Two-factor</th><th class="w-1"></th></tr></thead>
                <tbody>
                    @foreach ($users as $row)
                        @php $user = $row['user']; @endphp
                        <tr wire:key="user-{{ $user->id }}">
                            <td>
                                <p class="font-medium">{{ $user->name }}{{ $user->is(auth()->user()) ? ' (you)' : '' }}</p>
                                <p class="text-[12px] text-muted">{{ $user->email }}</p>
                            </td>
                            <td class="max-w-[28rem] text-[13px]">{{ $row['summary'] }}</td>
                            <td>
                                <span class="status-badge" style="--status-color: var({{ $user->hasConfirmedTwoFactor() ? '--color-success' : '--color-warning' }})">{{ $user->hasConfirmedTwoFactor() ? 'On' : 'Not set up yet' }}</span>
                            </td>
                            <td>
                                @if ($row['changeable'])
                                    <div class="row-actions">
                                        <button class="btn btn-sm" type="button" wire:click="edit({{ $user->id }})"><x-menu-icon name="pencil" /> Access</button>
                                        <x-confirm-delete
                                            title="Remove {{ $user->name }}?"
                                            :name="$user->email"
                                            action="remove({{ $user->id }})"
                                            button="Remove"
                                            small
                                            :actions="['They are signed out and can no longer sign in.', 'Their Telegram gets no more messages.', 'Websites and files stay as they are.']"
                                        />
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-layer-card>

    <x-layer-card title="Open links" helper="Registration links nobody has used yet." flush>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>For</th><th>Access</th><th>Works until</th><th class="w-1"></th></tr></thead>
                <tbody>
                    @forelse ($invitations as $row)
                        @php $invitation = $row['invitation']; @endphp
                        <tr wire:key="invitation-{{ $invitation->id }}">
                            <td>
                                <p class="font-medium">{{ $invitation->label }}</p>
                                @if ($invitation->email)<p class="text-[12px] text-muted">{{ $invitation->email }}</p>@endif
                            </td>
                            <td class="max-w-[28rem] text-[13px]">{{ $row['summary'] }}</td>
                            <td class="whitespace-nowrap text-muted">@datetime($invitation->expires_at)</td>
                            <td>
                                <div class="row-actions">
                                    <x-copy-button :text="\Illuminate\Support\Js::from($invitation->url())" />
                                    <button class="icon-btn" type="button" wire:click="revoke({{ $invitation->id }})" wire:confirm="Take back the link for {{ $invitation->label }}?" title="Take back" aria-label="Take back"><x-menu-icon name="trash" /></button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="table-empty">No open links.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-layer-card>

    <x-modal-frame class="modal-wide" open="$wire.formOpen" close="$wire.set('formOpen', false)">
        @if ($formOpen)
            <form class="grid gap-6" wire:submit="save">
                <div class="modal-head">
                    <div class="min-w-0">
                        <h2>{{ $userId ? 'Access of '.$label : 'Give access' }}</h2>
                        <p class="mt-1 text-[13px] text-muted">{{ $userId ? 'Changes apply from their next click.' : 'Choose what they get. Then you get a registration link to send.' }}</p>
                    </div>
                    <button class="icon-btn" type="button" wire:click="$set('formOpen', false)" aria-label="Close"><x-menu-icon name="close" /></button>
                </div>

                @unless ($userId)
                    <div class="grid gap-4 md:grid-cols-3">
                        <label class="field">
                            <span>Who is it for?</span>
                            <input class="input" wire:model="label" placeholder="Name" required>
                            @error('label') <small class="error">{{ $message }}</small> @enderror
                        </label>
                        <label class="field">
                            <span>Email <span class="font-normal text-muted">(optional)</span></span>
                            <input class="input" type="email" wire:model="email" placeholder="Empty: they choose it">
                            @error('email') <small class="error">{{ $message }}</small> @enderror
                        </label>
                        <label class="field">
                            <span>The link works for</span>
                            <select class="select" wire:model="days">
                                @foreach (\App\Models\Invitation::DAYS as $option)
                                    <option value="{{ $option }}">{{ $option }} {{ Str::plural('day', $option) }}</option>
                                @endforeach
                            </select>
                            @error('days') <small class="error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                @endunless

                <div class="field">
                    <span>Role</span>
                    <div class="grid gap-2 md:grid-cols-3" role="radiogroup" aria-label="Role">
                        @foreach ([
                            'read' => ['Read only', 'Looks at the chosen sections, changes nothing.'],
                            'write' => ['Read and write', 'Also deploys and changes settings in them.'],
                            'full' => ['Full permission', 'Everything you can do: every website, the server, and all settings.'],
                        ] as $key => [$title, $text])
                            @if ($key !== 'full' || $canGiveFull)
                                <label class="check-card" wire:key="role-{{ $key }}">
                                    <input class="mt-0.5" type="radio" name="role" value="{{ $key }}" @checked($role === $key) wire:click="setRole('{{ $key }}')">
                                    <span><span class="block font-medium">{{ $title }}</span><span class="block text-[12.5px] text-muted">{{ $text }}</span></span>
                                </label>
                            @endif
                        @endforeach
                    </div>
                    @error('role') <small class="error">{{ $message }}</small> @enderror
                </div>

                @if ($role === 'full')
                    <x-callout type="warning" title="Full permission is like your own account">
                        They can read every password and .env, run commands on the server, and delete websites. Only you can take it back.
                    </x-callout>
                @else
                    <div class="field">
                        <span>Websites</span>
                        <div class="segmented self-start" role="group" aria-label="Websites">
                            <button type="button" wire:click="$set('scope', 'chosen')" aria-pressed="{{ $scope === 'chosen' ? 'true' : 'false' }}">Chosen groups and websites</button>
                            <button type="button" wire:click="$set('scope', 'all')" aria-pressed="{{ $scope === 'all' ? 'true' : 'false' }}">All websites</button>
                        </div>
                        <small class="text-muted">{{ $scope === 'all' ? 'New websites too. You can still leave one out, or give it another level.' : 'A group includes the websites added to it later. A website can have its own level.' }}</small>
                        @error('scope') <small class="error">{{ $message }}</small> @enderror
                        <div class="mt-1 max-h-80 overflow-y-auto rounded-lg border border-line">
                            @forelse ($groups as $group)
                                <div class="border-t border-line px-3 py-2 first:border-t-0" wire:key="give-group-{{ $group->id }}">
                                    <div class="flex items-center justify-between gap-3">
                                        <span class="flex min-w-0 items-center gap-2 truncate text-[13.5px] font-medium"><x-menu-icon name="groups" class="size-4 text-muted" /> {{ $group->name }}</span>
                                        @if ($scope === 'chosen')
                                            <select class="select h-8 w-40" wire:model.live="groupLevels.{{ $group->id }}" aria-label="Access to the group {{ $group->name }}">
                                                <option value="">No access</option>
                                                <option value="read">Read only</option>
                                                <option value="write">Read and write</option>
                                            </select>
                                        @endif
                                    </div>
                                    @foreach ($group->websites as $website)
                                        <div class="mt-1.5 flex items-center justify-between gap-3 pl-6" wire:key="give-website-{{ $website->id }}">
                                            <span class="min-w-0 truncate text-[13px]">{{ $website->name }}</span>
                                            <select class="select h-8 w-40" wire:model="websiteLevels.{{ $website->id }}" aria-label="Access to {{ $website->name }}">
                                                <option value="">{{ $website->parent_id ? 'Same as main website' : ($scope === 'all' ? 'Same as all' : (($groupLevels[$group->id] ?? '') === '' ? 'No access' : 'Same as group')) }}</option>
                                                @if ($website->parent_id || $scope === 'all' || ($groupLevels[$group->id] ?? '') !== '')
                                                    <option value="none">No access</option>
                                                @endif
                                                <option value="read">Read only</option>
                                                <option value="write">Read and write</option>
                                            </select>
                                        </div>
                                    @endforeach
                                </div>
                            @empty
                                <p class="p-3 text-[13px] text-muted">No groups yet.</p>
                            @endforelse
                        </div>
                    </div>

                    <div class="field">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span>Sections of these websites</span>
                            <div class="flex gap-1.5">
                                <button class="btn btn-sm" type="button" wire:click="chooseSections('all')">Select everything</button>
                                <button class="btn btn-sm" type="button" wire:click="chooseSections('safe')">Only without a warning</button>
                                <button class="btn btn-sm" type="button" wire:click="chooseSections('none')">None</button>
                            </div>
                        </div>
                        <small class="text-muted">Changing something needs Read and write here and for the website.</small>
                        @error('sections') <small class="error">{{ $message }}</small> @enderror
                        <div class="mt-1 rounded-lg border border-line">
                            @foreach ($areas as $area => $options)
                                <p class="border-t border-line px-3 pb-1 pt-3 text-[11px] font-medium text-muted first:border-t-0">{{ $area }}</p>
                                @foreach ($options as $key => $section)
                                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 px-3 py-2" wire:key="section-{{ $key }}">
                                        <div class="min-w-0 flex-1">
                                            <p class="text-[13.5px] font-medium">{{ $section['label'] }}</p>
                                            <p class="text-[12px] text-muted">{{ $section['help'] }}@isset($section['risk']) <span class="text-warning">{{ $section['risk'] }}</span>@endisset</p>
                                        </div>
                                        <div class="segmented" role="group" aria-label="{{ $section['label'] }}">
                                            @foreach (['' => 'Off', 'read' => 'Read', 'write' => ($section['write_only'] ?? false) ? 'Allow' : 'Read and write'] as $level => $text)
                                                @unless ($level === 'read' && ($section['write_only'] ?? false))
                                                    <button type="button" wire:click="$set('sections.{{ $key }}', '{{ $level }}')" aria-pressed="{{ ($sections[$key] ?? '') === (string) $level ? 'true' : 'false' }}">{{ $text }}</button>
                                                @endunless
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            @endforeach
                        </div>
                        @if ($shared !== [])
                            <x-callout type="warning" title="Some websites share a Linux user" class="mt-2">
                                Commands of one can read the files of the others: {{ implode(', ', array_slice($shared, 0, 6)) }}{{ count($shared) > 6 ? ' and '.(count($shared) - 6).' more' : '' }}. Their terminal stays closed to invited people. Be careful with changes to Runtime and Processes, or run <code>php artisan laravelify:separate-sites</code> on the server first.
                            </x-callout>
                        @endif
                    </div>

                    <label class="check-card">
                        <input class="mt-0.5" type="checkbox" wire:model="server">
                        <span><span class="block font-medium">Server monitoring</span><span class="block text-[12.5px] text-muted">CPU, memory, disk, and network of the whole server. Only to look at.</span></span>
                    </label>
                @endif

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <button class="btn" type="button" wire:click="$set('formOpen', false)">Cancel</button>
                    <button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="save">{{ $userId ? 'Save access' : 'Create registration link' }}</button>
                </div>
            </form>
        @endif
    </x-modal-frame>
</div>
