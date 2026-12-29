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
 * More chats for the panel's bot, next to the main one: each for all websites or only chosen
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

    /** @var list<array{chat_id: string, thread_id: string, title: string, type: string}> */
    public array $detected = [];

    public function add(): void
    {
        $this->resetForm();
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
        $this->events = array_values((array) $chat->events);
        $this->allWebsites = $chat->all_websites;
        $this->groupIds = (array) $chat->group_ids;
        $this->websiteIds = (array) $chat->website_ids;
        $this->formOpen = true;
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'chatId' => ['required', 'string', 'max:64', 'regex:/^(-?\d+|@[A-Za-z0-9_]{5,})$/'],
            'threadId' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            ...$this->choiceRules(),
        ], [
            'chatId.regex' => 'Use a numeric chat ID like -1001234567890, or a public @channelname.',
            'threadId.regex' => 'The thread (topic) ID is a number.',
            'events.required' => 'Choose at least one message to send.',
        ]);
        $chosen = $this->chosen();

        if ($chosen === null) {
            return;
        }

        $chat = $this->editing !== null ? $this->chat($this->editing) : new TelegramChat;
        $chat->fill([
            ...$chosen,
            'name' => trim($this->name),
            'chat_id' => trim($this->chatId),
            'thread_id' => trim($this->threadId) ?: null,
            'last_error' => null,
        ])->save();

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
            $telegram->send('✅ Laravelify: <b>'.TelegramClient::escape($chat->name)."</b> is connected.\n\nIt gets messages of: ".TelegramClient::escape($this->scopeLabel($chat)).'.', null, $chat->chat_id, (string) $chat->thread_id);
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

    /** Chats the bot was written in recently, to pick an ID from. */
    public function detect(TelegramClient $telegram): void
    {
        try {
            $this->detected = $telegram->recentChats((string) Setting::getValue('telegram_bot_token'));

            if ($this->detected === []) {
                $this->toast('No chats found. Send a message in the group, then try again.', 'warning');
            }
        } catch (Throwable $exception) {
            $this->detected = [];
            $this->toast($exception->getMessage(), 'error');
        }
    }

    public function useChat(int $index): void
    {
        $found = $this->detected[$index] ?? null;

        if ($found !== null) {
            $this->chatId = $found['chat_id'];
            $this->threadId = $found['thread_id'];
            $this->name = $this->name !== '' ? $this->name : mb_substr($found['title'], 0, 80);
            $this->detected = [];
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
        $this->reset('editing', 'name', 'chatId', 'threadId', 'events', 'allWebsites', 'groupIds', 'websiteIds', 'detected');
        $this->resetErrorBag();
    }

    public function render(TelegramClient $telegram): View
    {
        return view('livewire.settings.telegram-chats', [
            'chats' => TelegramChat::query()->whereNull('user_id')->orderBy('id')->get()
                ->map(fn (TelegramChat $chat): array => ['chat' => $chat, 'scope' => $this->scopeLabel($chat)]),
            'personal' => TelegramChat::query()->whereNotNull('user_id')->with('user')->orderBy('id')->get(),
            'ready' => $telegram->canUseMoreChats(),
            'choices' => $this->formOpen ? $this->choices() : collect(),
            'eventGroups' => TelegramClient::EVENT_GROUPS,
        ]);
    }
}
