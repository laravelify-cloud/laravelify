<div class="flex flex-col gap-6">
    <x-page-header title="My account" summary="Your name, the email you sign in with, and your own Telegram.">
        <x-slot:actions>
            <a class="btn" href="{{ route('account.security') }}" wire:navigate><x-menu-icon name="shield" /> Password and two-factor</a>
        </x-slot:actions>
    </x-page-header>

    <x-layer-card title="Account">
        <form class="flex max-w-md flex-col gap-4" wire:submit="saveProfile">
            <label class="field">
                <span>Name</span>
                <input class="input" wire:model="name" autocomplete="name" required>
                @error('name') <small class="error">{{ $message }}</small> @enderror
            </label>
            <label class="field">
                <span>Email</span>
                <input class="input" type="email" wire:model="email" autocomplete="username" required>
                @error('email') <small class="error">{{ $message }}</small> @enderror
            </label>
            <label class="field" x-show="$wire.email.trim() !== @js(auth()->user()->email)" x-cloak>
                <span>Your password</span>
                <input class="input" type="password" wire:model="currentPassword" autocomplete="current-password">
                <small class="text-muted">Needed to change the email.</small>
                @error('currentPassword') <small class="error">{{ $message }}</small> @enderror
            </label>
            <div><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="saveProfile">Save</button></div>
        </form>
    </x-layer-card>

    <x-layer-card title="My Telegram" helper="Get the messages of the websites you can see in your own Telegram.">
        @if ($botReady)
            <form class="flex flex-col gap-5" wire:submit="saveTelegram">
                <ol class="flex list-decimal flex-col gap-1.5 pl-4 text-[13px] text-ink-dim">
                    <li>
                        Open
                        @if ($botName)
                            <a class="font-medium text-accent hover:underline" href="https://t.me/{{ $botName }}" target="_blank" rel="noopener">{{ '@'.$botName }}</a>
                        @else
                            the panel's bot
                        @endif
                        in Telegram and press <b>Start</b>. A bot cannot write to you before that.
                    </li>
                    <li>Send any message to <a class="font-medium text-accent hover:underline" href="https://t.me/userinfobot" target="_blank" rel="noopener">@userinfobot</a>: it answers with your ID.</li>
                    <li>Paste the ID here, send a test message, and save.</li>
                </ol>
                <div class="field max-w-md">
                    <label class="label" for="telegram-id">My Telegram ID</label>
                    <div class="flex gap-2">
                        <input class="input min-w-0 flex-1 font-mono" id="telegram-id" wire:model="chatId" inputmode="numeric" autocomplete="off" placeholder="123456789">
                        <button class="btn" type="button" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest"><x-menu-icon name="rocket" /> Send test</button>
                    </div>
                    @error('chatId') <small class="error">{{ $message }}</small> @enderror
                    @if ($saved?->last_error)
                        <small class="error">Last message failed: {{ $saved->last_error }}</small>
                    @endif
                </div>
                <label class="flex items-center gap-2.5 text-[13.5px]"><input type="checkbox" wire:model="enabled"> Send me messages</label>
                @include('livewire.partials.telegram-choice')
                <div class="flex gap-2">
                    <button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="saveTelegram">Save</button>
                    @if ($saved)
                        <button class="btn" type="button" wire:click="removeTelegram" wire:confirm="Remove your Telegram? You get no more messages.">Remove my Telegram</button>
                    @endif
                </div>
            </form>
        @else
            <p class="text-[13px] text-muted">
                @if (auth()->user()->hasFullAccess())
                    Add your own bot in <a class="font-medium text-ink hover:text-accent" href="{{ route('settings.telegram') }}" wire:navigate>Settings → Telegram bot</a> first.
                @else
                    The owner of the panel has not set up a Telegram bot yet. Once it is there, you can add your Telegram ID here.
                @endif
            </p>
        @endif
    </x-layer-card>
</div>
