<?php

namespace App\Livewire\Auth;

use App\Models\Invitation;
use App\Models\User;
use App\Services\AccessGate;
use App\Support\AccessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The page behind a registration link: name, email, and password make the account with the access
 * that was chosen for it. A link works once; two-factor is set up right after.
 */
class AcceptInvitation extends Component
{
    #[Locked]
    public string $token = '';

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) Invitation::findOpen($token)?->email;
    }

    public function register(AccessGate $gate): void
    {
        $key = 'invite:'.$gate->clientIp(request());

        if (RateLimiter::tooManyAttempts($key, 20)) {
            $this->addError('email', 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.');

            return;
        }

        RateLimiter::hit($key, 300);

        // Without a link that works nothing is said about which emails have an account.
        if (Auth::check() || Invitation::findOpen($this->token) === null) {
            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($validated): ?User {
            // Only one of two people opening the same link at once gets it.
            $invitation = Invitation::query()->open()->where('token_hash', hash('sha256', $this->token))->lockForUpdate()->first();

            if ($invitation === null || Invitation::query()->open()->whereKey($invitation->id)->update(['used_at' => now()]) !== 1) {
                return null;
            }

            $user = User::query()->create([
                'name' => $validated['name'],
                // An invitation for one email makes the account with that email.
                'email' => $invitation->email ?? $validated['email'],
                'password' => $validated['password'],
            ]);
            $user->grant($invitation->role === User::ADMIN ? User::ADMIN : User::MEMBER, AccessRules::from($invitation->access));
            $invitation->update(['user_id' => $user->id]);

            return $user;
        });

        if ($user === null) {
            return;
        }

        Auth::login($user);
        session()->regenerate();

        $this->redirect(route('setup.two-factor'));
    }

    public function render(): View
    {
        return view('livewire.auth.accept-invitation', [
            'invitation' => Invitation::findOpen($this->token),
        ])->layout('layouts.guest')->title('Create your account');
    }
}
