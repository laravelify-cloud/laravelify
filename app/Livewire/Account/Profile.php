<?php

namespace App\Livewire\Account;

use App\Livewire\Concerns\ChoosesTelegramWebsites;
use App\Livewire\PanelComponent;
use App\Models\TelegramChat;
use App\Services\Telegram;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Someone's own account: name, email, and the Telegram that gets the messages of their websites.
 */
class Profile extends PanelComponent
{
    use ChoosesTelegramWebsites;

    /** Events about the whole server, which only accounts with full access get. */
    private const SERVER_GROUPS = ['Backups', 'Server'];

    public string $name = '';

    public string $email = '';

    /** Needed to change the email, which is what the account signs in with. */
    public string $currentPassword = '';

    public string $chatId = '';

    public bool $enabled = true;

    public function mount(): void
    {
        $user = auth()->user();
        $this->name = $user->name;
        $this->email = $user->email;
        $chat = $user->telegramChat;
        $this->events = array_values(array_intersect(Telegram::DEFAULT_EVENTS, $this->eventKeys()));

        if ($chat !== null) {
            $this->chatId = $chat->chat_id;
            $this->enabled = $chat->enabled;
            $this->events = array_values((array) $chat->events);
            $this->allWebsites = $chat->all_websites;
            $this->groupIds = (array) $chat->group_ids;
            $this->websiteIds = (array) $chat->website_ids;
        }
    }

    public function saveProfile(): void
    {
        $user = auth()->user();
        $changesEmail = trim($this->email) !== $user->email;

        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'currentPassword' => $changesEmail ? ['required', 'current_password'] : ['nullable'],
        ], ['currentPassword.required' => 'Enter your password to change the email you sign in with.']);

        $user->update(['name' => trim($this->name), 'email' => trim($this->email)]);
        $this->reset('currentPassword');
        $this->toast('Account saved.');
    }

    public function saveTelegram(): void
    {
        $this->validate($this->telegramRules(), $this->telegramMessages());
        $chosen = $this->chosen();

        if ($chosen === null) {
            return;
        }

        TelegramChat::query()->updateOrCreate(['user_id' => auth()->id()], [
            ...$chosen,
            'events' => array_values(array_intersect($chosen['events'], $this->eventKeys())),
            'name' => auth()->user()->name,
            'chat_id' => trim($this->chatId),
            'thread_id' => null,
            'enabled' => $this->enabled,
            'last_error' => null,
        ]);
        $this->toast('Your Telegram settings are saved.');
    }

    public function sendTest(Telegram $telegram): void
    {
        $this->validate(['chatId' => $this->telegramRules()['chatId']], $this->telegramMessages());

        if (! $telegram->canUseMoreChats()) {
            return;
        }

        if (! RateLimiter::attempt('telegram-test:'.auth()->id(), 5, fn (): bool => true, 300)) {
            $this->toast('Too many test messages. Try again in a few minutes.', 'error');

            return;
        }

        try {
            $telegram->send('✅ Laravelify: this Telegram is connected to the account of <b>'.Telegram::escape(auth()->user()->name).'</b>.', null, trim($this->chatId), '');
            $this->toast('Test message sent. Check Telegram.');
        } catch (Throwable $exception) {
            $this->toast($exception->getMessage(), 'error');
        }
    }

    public function removeTelegram(): void
    {
        TelegramChat::query()->where('user_id', auth()->id())->delete();
        $this->reset('chatId', 'enabled', 'allWebsites', 'groupIds', 'websiteIds');
        $this->toast('Your Telegram is removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function telegramRules(): array
    {
        return [
            // A person's own ID: groups and channels are added by the owner in the Telegram bot settings.
            'chatId' => ['required', 'string', 'max:20', 'regex:/^\d+$/'],
            'enabled' => ['boolean'],
            ...$this->choiceRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function telegramMessages(): array
    {
        return [
            'chatId.regex' => 'Your Telegram ID is a number, like 123456789. @userinfobot tells you yours.',
            'events.required' => 'Choose at least one message to get.',
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function eventGroups(): array
    {
        return auth()->user()->hasFullAccess()
            ? Telegram::EVENT_GROUPS
            : array_diff_key(Telegram::EVENT_GROUPS, array_flip(self::SERVER_GROUPS));
    }

    /**
     * @return list<string>
     */
    private function eventKeys(): array
    {
        return array_keys(array_merge(...array_values($this->eventGroups())));
    }

    public function render(Telegram $telegram): View
    {
        return view('livewire.account.profile', [
            'eventGroups' => $this->eventGroups(),
            'choices' => $this->choices(),
            'botReady' => $telegram->canUseMoreChats(),
            'botName' => $telegram->botName(),
            'saved' => TelegramChat::query()->where('user_id', auth()->id())->first(),
        ])->layout('layouts.app')->title('My account');
    }
}
