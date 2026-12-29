<div>
    @if (auth()->check())
        <div class="flex flex-col items-start gap-4">
            <span class="guest-icon-badge"><x-menu-icon name="keys" class="size-5" /></span>
            <div>
                <h2 class="guest-title">You are already signed in</h2>
                <p class="mt-1.5 text-muted">This link makes a new account, and you are signed in as {{ auth()->user()->email }}. Send it to the person you invite, or open it in a private window to try it.</p>
            </div>
            <a class="btn btn-primary" href="{{ route('dashboard') }}">Open the panel</a>
        </div>
    @elseif ($invitation === null)
        <div class="flex flex-col items-start gap-4">
            <span class="guest-icon-badge"><x-menu-icon name="lock" class="size-5" /></span>
            <div>
                <h2 class="guest-title">This link no longer works</h2>
                <p class="mt-1.5 text-muted">It was used already, has expired, or was taken back. Ask for a new one.</p>
            </div>
            <a class="btn" href="{{ route('login') }}">Log in</a>
        </div>
    @else
        <form
            class="flex flex-col gap-5"
            wire:submit="register"
            x-data="{
                shown: false,
                password: '',
                confirmation: '',
                get score() {
                    const value = this.password;
                    if (value.length < 8) { return value.length ? 1 : 0; }
                    let score = 1;
                    if (value.length >= 12) { score++; }
                    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) { score++; }
                    if (/\d/.test(value) && /[^A-Za-z0-9]/.test(value)) { score++; }
                    return score;
                },
                get strengthLabel() {
                    if (this.password.length < 8) { return 'At least 8 characters'; }
                    return ['', 'Weak', 'Fair', 'Good', 'Strong'][this.score];
                },
            }"
        >
            <div>
                <h2 class="guest-title">Create your account</h2>
                <p class="mt-1.5 text-muted">You were invited to this panel. Choose the details you will sign in with; the websites shared with you are there right after.</p>
            </div>

            <div class="flex flex-col gap-4">
                <label class="field">
                    <span>Name</span>
                    <input class="input" type="text" wire:model="name" autocomplete="name" placeholder="Jane Doe" autofocus required>
                    @error('name') <small class="error">{{ $message }}</small> @enderror
                </label>

                <label class="field">
                    <span>Email</span>
                    <input class="input" type="email" wire:model="email" autocomplete="username" @readonly($invitation->email) placeholder="you@example.com" required>
                    @error('email') <small class="error">{{ $message }}</small> @enderror
                </label>

                <div class="field">
                    <label for="invite-password">Password</label>
                    <span class="guest-reveal">
                        <input id="invite-password" class="input" :type="shown ? 'text' : 'password'" type="password" wire:model="password" x-on:input="password = $event.target.value" autocomplete="new-password" required>
                        <button type="button" class="guest-reveal-btn" x-on:click="shown = ! shown" :aria-label="shown ? 'Hide passwords' : 'Show passwords'" :title="shown ? 'Hide passwords' : 'Show passwords'">
                            <x-menu-icon name="eye" class="size-4" x-show="! shown" />
                            <x-menu-icon name="eye-off" class="size-4" x-cloak x-show="shown" />
                        </button>
                    </span>
                    <span class="guest-strength" :data-level="score" aria-live="polite">
                        <span class="guest-strength-bars" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                        <span class="guest-strength-label" x-text="strengthLabel">At least 8 characters</span>
                    </span>
                    @error('password') <small class="error">{{ $message }}</small> @enderror
                </div>

                <div class="field">
                    <label for="invite-password-confirmation">Confirm password</label>
                    <input id="invite-password-confirmation" class="input" :type="shown ? 'text' : 'password'" type="password" wire:model="password_confirmation" x-on:input="confirmation = $event.target.value" autocomplete="new-password" required>
                    <small class="guest-match" x-cloak x-show="confirmation !== ''" :class="confirmation === password ? 'is-match' : ''" aria-live="polite">
                        <x-menu-icon name="check" class="size-3.5" x-show="confirmation === password" />
                        <span x-text="confirmation === password ? 'Passwords match' : 'Passwords do not match yet'"></span>
                    </small>
                </div>
            </div>

            <button class="btn btn-primary guest-submit" type="submit" wire:loading.attr="disabled" wire:target="register">
                <span class="flex items-center gap-2" wire:loading.remove wire:target="register">
                    Create account and continue
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                </span>
                <span class="items-center gap-2" wire:loading.flex wire:target="register">
                    <span class="loader-spinner guest-spinner"></span>
                    Creating the account…
                </span>
            </button>

            <p class="guest-note">
                <x-menu-icon name="shield" class="size-4 shrink-0" />
                <span>Next you will link an authenticator app. The panel asks for its code at every sign-in.</span>
            </p>
        </form>
    @endif
</div>
