<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\TelegramChat;
use App\Models\Website;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Telegram Bot API client for panel notifications. Settings live encrypted in
 * the settings table: bot token, chat id, optional forum topic (thread) id.
 */
class Telegram
{
    /**
     * Every event, grouped for the settings page.
     *
     * @var array<string, array<string, string>>
     */
    public const EVENT_GROUPS = [
        'Deployments' => [
            'deploy_started' => 'Deploy started',
            'deploy_succeeded' => 'Deploy succeeded',
            'deploy_failed' => 'Deploy failed',
            'deploy_cancelled' => 'Deploy stopped',
            'webhook_ignored' => 'Push skipped (auto deploy off or a deploy already running)',
        ],
        'Websites' => [
            'site_down' => 'Website is down (two failed checks in a row)',
            'site_up' => 'Website is back up',
        ],
        'Processes' => [
            'process_crashed' => 'Queue, scheduler, or PM2 app stopped or crashing',
            'process_recovered' => 'Process running again',
        ],
        'Monitoring' => [
            'issue_new' => 'New issue, or a resolved one came back (Laravel errors)',
            'error_spike' => 'Error spike (5xx responses above the site limit)',
            'slow_site' => 'Slow responses (p95 above the site limit)',
            'threat_detected' => 'Attack detected (SQL injection, XSS, scanners)',
            'ip_blocked' => 'Suspicious IPs blocked automatically, with the list',
            'heartbeat_missed' => 'Cron job missed its heartbeat, and when it reports again',
        ],
        'Backups' => [
            'backup_failed' => 'A backup or restore failed',
            'backup_succeeded' => 'A backup finished',
        ],
        'Server' => [
            'disk_high' => 'Disk usage above the limit',
            'server_patches' => 'Server patches available (daily check)',
        ],
    ];

    public const EVENTS = [
        'deploy_started' => 'Deploy started',
        'deploy_succeeded' => 'Deploy succeeded',
        'deploy_failed' => 'Deploy failed',
        'deploy_cancelled' => 'Deploy stopped',
        'webhook_ignored' => 'Push skipped (auto deploy off or a deploy already running)',
        'site_down' => 'Website is down',
        'site_up' => 'Website is back up',
        'process_crashed' => 'Process stopped or crashing',
        'process_recovered' => 'Process running again',
        'disk_high' => 'Disk usage above the limit',
        'server_patches' => 'Server patches available',
        'issue_new' => 'New issue',
        'error_spike' => 'Error spike',
        'slow_site' => 'Slow responses',
        'threat_detected' => 'Attack detected',
        'ip_blocked' => 'Suspicious IPs blocked',
        'heartbeat_missed' => 'Heartbeat missed',
        'backup_failed' => 'A backup or restore failed',
        'backup_succeeded' => 'A backup finished',
    ];

    public const DEFAULT_EVENTS = ['deploy_started', 'deploy_succeeded', 'deploy_failed', 'site_down', 'site_up', 'process_crashed', 'process_recovered', 'disk_high', 'server_patches', 'issue_new', 'error_spike', 'slow_site', 'ip_blocked', 'heartbeat_missed', 'backup_failed', 'backup_succeeded'];

    public function configured(): bool
    {
        return filled(Setting::getValue('telegram_bot_token')) && filled(Setting::getValue('telegram_chat_id'));
    }

    public function enabled(string $event): bool
    {
        if (Setting::getValue('telegram_enabled') !== '1' || ! $this->configured()) {
            return false;
        }

        return in_array($event, $this->chosenEvents(), true);
    }

    /**
     * The websites the main chat gets messages of. All of them until some are chosen.
     *
     * @return array{all: bool, groups: list<int>, websites: list<int>}
     */
    public function mainWebsites(): array
    {
        $saved = json_decode((string) Setting::getValue('telegram_websites'), true);
        $saved = is_array($saved) ? $saved : [];

        return [
            'all' => (bool) ($saved['all'] ?? true),
            'groups' => array_values(array_map(intval(...), (array) ($saved['groups'] ?? []))),
            'websites' => array_values(array_map(intval(...), (array) ($saved['websites'] ?? []))),
        ];
    }

    /** Messages about the server itself always go to the main chat, so none gets lost. */
    private function mainCovers(?Website $website): bool
    {
        $chosen = $this->mainWebsites();

        return $website === null || $chosen['all']
            || (new TelegramChat(['group_ids' => $chosen['groups'], 'website_ids' => $chosen['websites']]))->covers($website);
    }

    /** Whether a message about the whole server has a chat to go to. */
    public function wanted(string $event): bool
    {
        return $this->enabled($event) || $this->chatsFor($event, null) !== [];
    }

    /** The bot is on and can write to more chats than the main one (Laravelify Cloud's bot cannot). */
    public function canUseMoreChats(): bool
    {
        return Setting::getValue('telegram_enabled') === '1'
            && filled(Setting::getValue('telegram_bot_token'))
            && in_array((string) Setting::getValue('telegram_api_url'), ['', 'https://api.telegram.org'], true);
    }

    /**
     * The added chats, and people's own Telegram, that get an event of a website (or of the server).
     *
     * @return list<TelegramChat>
     */
    private function chatsFor(string $event, ?Website $website): array
    {
        $mainBot = $this->canUseMoreChats();

        try {
            return TelegramChat::query()->with('user')->where('enabled', true)->orderBy('id')->get()
                // One with its own bot does not need the main one.
                ->filter(fn (TelegramChat $chat): bool => $mainBot || filled($chat->bot_token))
                ->filter(fn (TelegramChat $chat): bool => $chat->wants($event, $website))->values()->all();
        } catch (Throwable) {
            // While an update has not made the table yet.
            return [];
        }
    }

    /** The bot's @name, so people know whom to write first. Asked from Telegram once a day. */
    public function botName(): ?string
    {
        $token = (string) Setting::getValue('telegram_bot_token');

        if (! $this->canUseMoreChats()) {
            return null;
        }

        $key = 'telegram:bot-name:'.sha1($token);
        $name = Cache::get($key);

        if ($name === null) {
            try {
                $name = (string) data_get($this->call($token, 'getMe', []), 'result.username', '');
            } catch (Throwable) {
                $name = '';
            }

            Cache::put($key, $name, $name === '' ? 600 : 86400);
        }

        return $name === '' ? null : $name;
    }

    /** The @name behind a bot token. Throws when Telegram does not know the token. */
    public function nameOf(string $token): string
    {
        $response = $this->call($token, 'getMe', []);

        if (! ($response['ok'] ?? false)) {
            throw new RuntimeException('Telegram does not know this bot token: '.($response['description'] ?? 'no answer.'));
        }

        return (string) data_get($response, 'result.username', '');
    }

    /**
     * The events that existed before saved choices remembered which events they knew about.
     */
    private const FIRST_EVENTS = [
        'deploy_started', 'deploy_succeeded', 'deploy_failed', 'deploy_cancelled', 'webhook_ignored',
        'site_down', 'site_up', 'process_crashed', 'process_recovered', 'disk_high', 'server_patches',
        'issue_new', 'error_spike', 'slow_site', 'threat_detected', 'heartbeat_missed',
    ];

    /**
     * The events to send: what was saved on the settings page, plus events added in a later
     * version (on by default) that the saved choice did not know about yet.
     *
     * @return list<string>
     */
    public function chosenEvents(): array
    {
        $saved = json_decode((string) Setting::getValue('telegram_events'), true);

        if (! is_array($saved)) {
            return self::DEFAULT_EVENTS;
        }

        $known = json_decode((string) Setting::getValue('telegram_events_known'), true);
        $known = is_array($known) ? $known : self::FIRST_EVENTS;
        $added = array_diff(array_keys(self::EVENTS), $known);

        return array_values(array_unique([
            ...array_intersect($saved, array_keys(self::EVENTS)),
            ...array_intersect($added, self::DEFAULT_EVENTS),
        ]));
    }

    /**
     * Save the chosen events, and which events existed when they were chosen.
     *
     * @param  list<string>  $events
     */
    public static function saveEvents(array $events): void
    {
        Setting::putValue('telegram_events', json_encode(array_values(array_intersect($events, array_keys(self::EVENTS)))));
        Setting::putValue('telegram_events_known', json_encode(array_keys(self::EVENTS)));
    }

    /**
     * The topic for an event: its own thread ID when set, otherwise the default one.
     */
    public function threadFor(string $event): string
    {
        $threads = json_decode((string) Setting::getValue('telegram_threads'), true);
        $own = is_array($threads) ? trim((string) ($threads[$event] ?? '')) : '';

        return $own !== '' ? $own : (string) Setting::getValue('telegram_thread_id');
    }

    /**
     * Send an HTML message with optional link buttons. Throws with Telegram's own
     * description when it fails. Buttons Telegram refuses (e.g. a localhost URL)
     * are dropped and the message is sent again without them.
     *
     * @param  list<array{text: string, url: string}>  $buttons
     */
    public function send(string $html, ?string $token = null, ?string $chatId = null, ?string $threadId = null, array $buttons = []): void
    {
        $token ??= (string) Setting::getValue('telegram_bot_token');
        $chatId ??= (string) Setting::getValue('telegram_chat_id');
        $threadId ??= (string) Setting::getValue('telegram_thread_id');

        if ($token === '' || $chatId === '') {
            throw new RuntimeException('Add a bot token and a chat ID first.');
        }

        $payload = [
            'chat_id' => $chatId,
            'text' => mb_substr($html, 0, 4000),
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];

        if ($threadId !== '') {
            $payload['message_thread_id'] = (int) $threadId;
        }

        $buttons = array_values(array_filter($buttons, fn (array $button): bool => self::buttonUrl($button['url'] ?? '')));

        if ($buttons !== []) {
            // One row, like Coolify: [Deployment logs] [Open site]
            $payload['reply_markup'] = ['inline_keyboard' => [array_map(fn (array $button): array => ['text' => $button['text'], 'url' => $button['url']], $buttons)]];
        }

        $response = $this->call($token, 'sendMessage', $payload);

        if (! ($response['ok'] ?? false) && isset($payload['reply_markup'])) {
            unset($payload['reply_markup']);
            $response = $this->call($token, 'sendMessage', $payload);
        }

        if (! ($response['ok'] ?? false)) {
            throw new RuntimeException('Telegram: '.($response['description'] ?? 'the message was not sent.'));
        }
    }

    /**
     * Send without ever throwing, to the main chat and every added chat that wants this event of
     * this website. Returns the first error message, or null on success.
     *
     * @param  list<array{text: string, url: string}>  $buttons
     */
    public function notify(string $event, string $html, array $buttons = [], ?Website $website = null): ?string
    {
        $sent = [];
        $error = null;

        if ($this->enabled($event) && $this->mainCovers($website)) {
            $thread = $this->threadFor($event);
            $sent[] = Setting::getValue('telegram_bot_token').':'.Setting::getValue('telegram_chat_id').':'.$thread;

            try {
                $this->send($html, null, null, $thread, $buttons);
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        foreach ($this->chatsFor($event, $website) as $chat) {
            $key = ($chat->bot_token ?: Setting::getValue('telegram_bot_token')).':'.$chat->chat_id.':'.$chat->thread_id;

            // The same chat added twice gets one message.
            if (in_array($key, $sent, true)) {
                continue;
            }

            $sent[] = $key;
            $failed = null;

            try {
                $this->send($html, $chat->bot_token ?: null, $chat->chat_id, (string) $chat->thread_id, $buttons);
            } catch (Throwable $exception) {
                $failed = Str::limit($exception->getMessage(), 200);
                $error ??= $chat->name.': '.$failed;
            }

            if ($chat->last_error !== $failed) {
                $chat->update(['last_error' => $failed]);
            }
        }

        return $error;
    }

    /**
     * Telegram only accepts public http(s) addresses on buttons.
     */
    public static function buttonUrl(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return preg_match('#^https?://#i', $url) === 1
            && $host !== ''
            && str_contains($host, '.')
            && ! in_array(strtolower($host), ['localhost', '127.0.0.1'], true)
            && ! str_ends_with(strtolower($host), '.test')
            && ! str_ends_with(strtolower($host), '.local');
    }

    /**
     * Chats and forum topics the bot has seen recently, from getUpdates.
     *
     * @return list<array{chat_id: string, thread_id: string, title: string, type: string}>
     */
    public function recentChats(string $token): array
    {
        // No allowed_updates: Telegram would remember it, also for another app that uses this bot.
        $response = $this->call($token, 'getUpdates', ['limit' => 100]);

        if (! ($response['ok'] ?? false)) {
            $reason = (string) ($response['description'] ?? 'could not read updates.');

            throw new RuntimeException(($response['error_code'] ?? null) === 409 || str_contains($reason, 'Conflict')
                ? 'Another app already receives the messages of this bot, so its chats cannot be listed here. Type the chat ID yourself, or use a bot made only for the panel. Sending messages works either way.'
                : 'Telegram: '.$reason);
        }

        $found = [];

        foreach ((array) ($response['result'] ?? []) as $update) {
            $message = $update['message'] ?? $update['channel_post'] ?? $update['my_chat_member'] ?? null;
            $chat = is_array($message) ? ($message['chat'] ?? null) : null;

            if (! is_array($chat) || ! isset($chat['id'])) {
                continue;
            }

            $moved = $message['migrate_to_chat_id'] ?? null;

            // The bot was removed, or the group became a supergroup with another ID.
            if ($moved !== null || in_array(data_get($update, 'my_chat_member.new_chat_member.status'), ['left', 'kicked'], true)) {
                $found = array_filter($found, fn (array $seen): bool => $seen['chat_id'] !== (string) $chat['id']);

                if ($moved === null) {
                    continue;
                }

                $chat = [...$chat, 'id' => $moved, 'type' => 'supergroup'];
            }

            $thread = isset($message['message_thread_id']) && ($message['is_topic_message'] ?? false) ? (string) $message['message_thread_id'] : '';
            $topic = (string) data_get($message, 'reply_to_message.forum_topic_created.name', data_get($message, 'forum_topic_created.name', ''));
            $title = self::chatTitle($chat);

            $found[$chat['id'].':'.$thread] = [
                'chat_id' => (string) $chat['id'],
                'thread_id' => $thread,
                'title' => $title.($thread !== '' ? ' › '.($topic !== '' ? $topic : 'topic '.$thread) : ''),
                'type' => (string) ($chat['type'] ?? ''),
            ];
        }

        return array_values($found);
    }

    /**
     * One chat by its ID, or null when the bot is not in it. Works also when its messages cannot be read.
     *
     * @return array{chat_id: string, thread_id: string, title: string, type: string}|null
     */
    public function findChat(string $token, string $chatId): ?array
    {
        $chat = data_get($this->call($token, 'getChat', ['chat_id' => $chatId]), 'result');

        if (! is_array($chat) || ! isset($chat['id'])) {
            return null;
        }

        return ['chat_id' => (string) $chat['id'], 'thread_id' => '', 'title' => self::chatTitle($chat), 'type' => (string) ($chat['type'] ?? '')];
    }

    /**
     * @param  array<string, mixed>  $chat
     */
    private static function chatTitle(array $chat): string
    {
        return (string) (($chat['title'] ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? ''))) ?: ($chat['username'] ?? 'Chat'));
    }

    public static function escape(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function call(string $token, string $method, array $payload): array
    {
        if (preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $token) !== 1) {
            throw new RuntimeException('That does not look like a bot token. It should look like 123456:ABC-DEF...');
        }

        // Laravelify Cloud's relay is only for the token it gave; any other bot talks to Telegram itself.
        $api = $token === (string) Setting::getValue('telegram_bot_token') ? Setting::getValue('telegram_api_url') : null;

        try {
            $response = Http::timeout(10)->asJson()->post(rtrim($api ?: 'https://api.telegram.org', '/').'/bot'.$token.'/'.$method, $payload);
        } catch (Throwable $exception) {
            throw new RuntimeException('Could not reach Telegram: '.str_replace($token, '***', $exception->getMessage()));
        }

        $json = $response->json();

        return is_array($json) ? $json : ['ok' => false, 'description' => 'HTTP '.$response->status()];
    }
}
