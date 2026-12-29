<div>
    <x-layer-card title="More chats" helper="Send the messages of chosen groups or websites to other chats, next to the main one above. Each chat can have its own bot. Add the bot to each group first." flush>
        <x-slot:actions>
            <button class="btn" type="button" wire:click="add"><x-menu-icon name="plus" /> Add chat</button>
        </x-slot:actions>
        @unless ($ready)
            <p class="border-b border-line px-4 py-3 text-[13px] text-muted">The main bot cannot write to more chats now: it needs your own bot token and Send notifications on, above. A chat with its own bot works without it.</p>
        @endunless
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Chat</th><th>Gets messages of</th><th>Events</th><th class="w-20">On</th><th class="w-1"></th></tr></thead>
                <tbody>
                    @forelse ($chats as $row)
                        @php $chat = $row['chat']; @endphp
                        <tr wire:key="telegram-chat-{{ $chat->id }}">
                            <td>
                                <p class="font-medium">{{ $chat->name }}</p>
                                <p class="font-mono text-[12px] text-muted">{{ $chat->chat_id }}{{ $chat->thread_id ? ' · thread '.$chat->thread_id : '' }}</p>
                                <p class="text-[12px] text-muted">{{ $chat->bot_token ? 'Own bot'.($chat->bot_name ? ' @'.$chat->bot_name : '') : 'Main bot' }}</p>
                                @if ($chat->last_error)
                                    <p class="text-[12px] text-danger">Last message failed: {{ $chat->last_error }}</p>
                                @endif
                            </td>
                            <td class="max-w-[24rem] text-[13px]">{{ $row['scope'] }}</td>
                            <td class="text-muted">{{ count((array) $chat->events) }}</td>
                            <td><input type="checkbox" aria-label="Send to {{ $chat->name }}" @checked($chat->enabled) wire:click="setEnabled({{ $chat->id }}, {{ $chat->enabled ? 'false' : 'true' }})"></td>
                            <td>
                                <div class="row-actions">
                                    <button class="icon-btn" type="button" wire:click="sendTest({{ $chat->id }})" title="Send a test message" aria-label="Send a test message"><x-menu-icon name="rocket" /></button>
                                    <button class="icon-btn" type="button" wire:click="edit({{ $chat->id }})" title="Edit" aria-label="Edit"><x-menu-icon name="pencil" /></button>
                                    <button class="icon-btn" type="button" wire:click="remove({{ $chat->id }})" wire:confirm="Remove {{ $chat->name }}? It gets no more messages." title="Remove" aria-label="Remove"><x-menu-icon name="trash" /></button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="table-empty">Only the main chat gets messages.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($personal->isNotEmpty())
            <p class="border-t border-line px-4 py-3 text-[12.5px] text-muted">Also sent to people's own Telegram, for the websites they can see: {{ $personal->map(fn ($chat) => $chat->user?->name)->filter()->implode(', ') }}.</p>
        @endif
    </x-layer-card>

    <x-modal-frame class="modal-wide" open="$wire.formOpen" close="$wire.set('formOpen', false)">
        <form class="grid gap-4" wire:submit="save">
            <div class="modal-head">
                <h2>{{ $editing ? 'Edit chat' : 'Add a chat' }}</h2>
                <button class="icon-btn" type="button" wire:click="$set('formOpen', false)" aria-label="Close"><x-menu-icon name="close" /></button>
            </div>
            <label class="field">
                <span>Name</span>
                <input class="input" wire:model="name" placeholder="berberim.az team">
                @error('name') <small class="error">{{ $message }}</small> @enderror
            </label>
            <div class="field">
                <span>Bot</span>
                <div class="segmented self-start" role="group" aria-label="Bot">
                    <button type="button" wire:click="$set('ownBot', false)" aria-pressed="{{ $ownBot ? 'false' : 'true' }}">Main bot{{ $mainBot ? ' @'.$mainBot : '' }}</button>
                    <button type="button" wire:click="$set('ownBot', true)" aria-pressed="{{ $ownBot ? 'true' : 'false' }}">Another bot</button>
                </div>
                @if ($ownBot)
                    <input class="input mt-1 font-mono" type="password" wire:model="botToken" autocomplete="new-password" spellcheck="false" aria-label="Bot token" placeholder="{{ $hasBot ? 'Saved'.($botName !== '' ? ' (@'.$botName.')' : '').'. Paste a new token to replace it' : '123456789:AAE...' }}">
                    <small class="text-muted">The token from @BotFather. It is saved encrypted.</small>
                    @error('botToken') <small class="error">{{ $message }}</small> @enderror
                @elseif (! $ready)
                    <small class="text-warning">The main bot cannot write to more chats now, so this chat gets nothing until it can.</small>
                @endif
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="field">
                    <span>Chat ID</span>
                    <input class="input font-mono" wire:model="chatId" autocomplete="off" placeholder="-1001234567890">
                    @error('chatId') <small class="error">{{ $message }}</small> @enderror
                </label>
                <label class="field">
                    <span>Thread ID <span class="font-normal text-muted">(optional)</span></span>
                    <input class="input font-mono" wire:model="threadId" inputmode="numeric" autocomplete="off" placeholder="42">
                    @error('threadId') <small class="error">{{ $message }}</small> @enderror
                </label>
            </div>
            <div>
                <button class="btn btn-sm" type="button" wire:click="detect" wire:loading.attr="disabled" wire:target="detect"><x-menu-icon name="search" /> <span wire:loading.remove wire:target="detect">Find chats</span><span wire:loading wire:target="detect">Searching...</span></button>
                @if ($detected !== [])
                    <div class="mt-2 overflow-hidden rounded-lg border border-line">
                        @foreach ($detected as $index => $found)
                            <div class="flex items-center justify-between gap-3 border-t border-line px-3 py-2 first:border-t-0" wire:key="found-{{ $found['chat_id'] }}-{{ $found['thread_id'] }}">
                                <span class="min-w-0 truncate text-[13px]">{{ $found['title'] }} <span class="font-mono text-[12px] text-muted">{{ $found['chat_id'] }}</span></span>
                                <button class="btn btn-sm" type="button" wire:click="useChat({{ $index }})">Use</button>
                            </div>
                        @endforeach
                    </div>
                @endif
                @if ($detectNote !== '')
                    <p class="mt-2 text-[12.5px] text-muted" role="status">{{ $detectNote }}</p>
                @endif
            </div>
            @include('livewire.partials.telegram-choice')
            <div class="flex justify-end gap-2">
                <button class="btn" type="button" wire:click="$set('formOpen', false)">Cancel</button>
                <button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="save">Save chat</button>
            </div>
        </form>
    </x-modal-frame>
</div>
