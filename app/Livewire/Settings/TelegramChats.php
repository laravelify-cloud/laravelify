<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\ChoosesTelegramWebsites;
use App\Livewire\PanelComponent;
use App\Models\Group;
use App\Models\Setting;
use App\Models\TelegramChat;
use App\Models\Website;
use App\Services\Telegram as TelegramClient;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * More chats next to the main one, written to by the main bot or a bot of their own: each for all websites or only chosen
 * groups and websites, with its own events.
 */
class TelegramChats extends PanelComponent
{
    use ChoosesTelegramWebsites;

    public bool $formOpen = false;

    #[Locked]
    public ?int $editing = null;

    public string $name = '';

    public string $chatId = '';

    public string $threadId = '';

    /** Sent by the main bot, or by a bot of its own. */
    public bool $ownBot = false;

    /** A new token for its own bot. A saved one never comes back to the page. */
    public string $botToken = '';

    #[Locked]
    public bool $hasBot = false;

    #[Locked]
    public string $botName = '';

    /** @var list<array{chat_id: string, thread_id: string, title: string, type: string}> */
    public array $detected = [];

    /** What to do when a chat is not in the list. */
    public string $detectNote = '';

    public function add(TelegramClient $telegram): void
    {
        $this->resetForm();
        $this->ownBot = ! $telegram->canUseMoreChats();
        $this->allWebsites = false;
        $this->events = TelegramClient::DEFAULT_EVENTS;
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $chat = $this->chat($id);
        $this->resetForm();
        $this->editing = $chat->id;
        $this->name = $chat->name;
        $this->chatId = $chat->chat_id;
        $this->threadId = (string) $chat->thread_id;
        $this->hasBot = $this->ownBot = filled($chat->bot_token);
        $this->botName = (string) $chat->bot_name;
        $this->events = array_values((array) $chat->events);
        $this->allWebsites = $chat->all_websites;
        $this->groupIds = (array) $chat->group_ids;
        $this->websiteIds = (array) $chat->website_ids;
        $this->formOpen = true;
    }

    public function save(TelegramClient $telegram): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'chatId' => ['required', 'string', 'max:64', 'regex:/^(-?\d+|@[A-Za-z0-9_]{5,})$/'],
            'threadId' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'ownBot' => ['boolean'],
            'botToken' => [$this->ownBot && ! $this->hasBot ? 'required' : 'nullable', 'string', 'max:120'],
            ...$this->choiceRules(),
        ], [
            'botToken.required' => 'Paste the token of the bot, or use the main bot.',
            'chatId.regex' => 'Use a numeric chat ID like -1001234567890, or a public @channelname.',
            'threadId.regex' => 'The thread (topic) ID is a number.',
            'events.required' => 'Choose at least one message to send.',
        ]);
        $chosen = $this->chosen();

        if ($chosen === null) {
            return;
        }

        $chat = $this->editing !== null ? $this->chat($this->editing) : new TelegramChat;
        $token = trim($this->botToken);

        if (! $this->ownBot) {
            $chat->fill(['bot_token' => null, 'bot_name' => null]);
        } elseif ($token !== '') {
            try {
                $chat->fill(['bot_token' => $token, 'bot_name' => $telegram->nameOf($token)]);
            } catch (Throwable $exception) {
                $this->addError('botToken', $exception->getMessage());

                return;
            }
        }

        $chat->fill([
            ...$chosen,
            'name' => trim($this->name),
            'chat_id' => trim($this->chatId),
            'thread_id' => trim($this->threadId) ?: null,
            'last_error' => null,
        ])->save();

        $this->reset('botToken');
        $this->formOpen = false;
        $this->toast('Chat '.$chat->name.' saved.');
    }

    public function setEnabled(int $id, bool $enabled): void
    {
        $this->chat($id)->update(['enabled' => $enabled]);
    }

    public function sendTest(int $id, TelegramClient $telegram): void
    {
        $chat = $this->chat($id);

        try {
            $telegram->send('✅ Laravelify: <b>'.TelegramClient::escape($chat->name)."</b> is connected.\n\nIt gets messages of: ".TelegramClient::escape($this->scopeLabel($chat)).'.', $chat->bot_token ?: null, $chat->chat_id, (string) $chat->thread_id);
            $chat->update(['last_error' => null]);
            $this->toast('Test message sent. Check Telegram.');
        } catch (Throwable $exception) {
            $this->toast($exception->getMessage(), 'error');
        }
    }

    public function remove(int $id): void
    {
        $this->chat($id)->delete();
        $this->toast('Chat removed.');
    }

    /** Another bot is in other chats. */
    public function updatedOwnBot(): void
    {
        $this->reset('detected', 'detectNote');
    }

    /** Chats the bot was written in recently, and the one typed in, to pick an ID from. */
    public function detect(TelegramClient $telegram): void
    {
        $this->reset('detected', 'detectNote');
        $this->resetErrorBag('botToken');
        $token = match (true) {
            ! $this->ownBot => (string) Setting::getValue('telegram_bot_token'),
            trim($this->botToken) !== '' => trim($this->botToken),
            $this->editing !== null => (string) $this->chat($this->editing)->bot_token,
            default => '',
        };

        if ($token === '') {
            $this->ownBot
                ? $this->addError('botToken', 'Paste the token of the bot first.')
                : $this->detectNote = 'The main bot has no token yet. Add it above, or use another bot.';

            return;
        }

        try {
            $name = $telegram->nameOf($token);
            $typed = trim($this->chatId);
            $current = $typed !== '' ? $telegram->findChat($token, $typed) : null;

            try {
                $this->detected = $telegram->recentChats($token);
            } catch (Throwable $exception) {
                $this->detectNote = $exception->getMessage();
            }

            if ($current !== null && ! in_array($current['chat_id'], array_column($this->detected, 'chat_id'), true)) {
                array_unshift($this->detected, $current);
            }

            if ($this->detectNote === '') {
                $this->detectNote = ($this->detected === [] ? 'No chats found. ' : 'Chat missing? ')
                    .'Add @'.$name.' to the group, send /start@'.$name.' there, and press Find chats again. Bots do not see normal group messages, and Telegram keeps new ones for 24 hours.';
            }
        } catch (Throwable $exception) {
            $this->detectNote = $exception->getMessage();
        }
    }

    public function useChat(int $index): void
    {
        $found = $this->detected[$index] ?? null;

        if ($found !== null) {
            $this->chatId = $found['chat_id'];
            $this->threadId = $found['thread_id'];
            $this->name = $this->name !== '' ? $this->name : mb_substr($found['title'], 0, 80);
            $this->reset('detected', 'detectNote');
        }
    }

    /** People's own Telegram is theirs: only the panel's chats are changed here. */
    private function chat(int $id): TelegramChat
    {
        return TelegramChat::query()->whereNull('user_id')->findOrFail($id);
    }

    private function scopeLabel(TelegramChat $chat): string
    {
        if ($chat->all_websites) {
            return 'All websites and the server';
        }

        $names = [
            ...Group::query()->whereKey((array) $chat->group_ids)->orderBy('name')->pluck('name')->map(fn (string $name): string => $name.' (group)'),
            ...Website::query()->whereKey((array) $chat->website_ids)->orderBy('name')->pluck('name'),
        ];

        return $names === [] ? 'Nothing: its websites were deleted' : implode(', ', $names);
    }

    private function resetForm(): void
    {
        $this->reset('editing', 'name', 'chatId', 'threadId', 'events', 'allWebsites', 'groupIds', 'websiteIds', 'detected', 'detectNote', 'ownBot', 'botToken', 'hasBot', 'botName');
        $this->resetErrorBag();
    }

    public function render(TelegramClient $telegram): View
    {
        return view('livewire.settings.telegram-chats', [
            'chats' => TelegramChat::query()->whereNull('user_id')->orderBy('id')->get()
                ->map(fn (TelegramChat $chat): array => ['chat' => $chat, 'scope' => $this->scopeLabel($chat)]),
            'personal' => TelegramChat::query()->whereNotNull('user_id')->with('user')->orderBy('id')->get(),
            'ready' => $telegram->canUseMoreChats(),
            'mainBot' => $this->formOpen ? $telegram->botName() : null,
            'choices' => $this->formOpen ? $this->choices() : collect(),
            'eventGroups' => TelegramClient::EVENT_GROUPS,
        ]);
    }
}
