<?php

namespace App\Models;

use Database\Factories\TelegramChatFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One more Telegram chat for the panel's messages, for all websites or only chosen groups and
 * websites, sent by the main bot or by a bot of its own. With a user it is that person's own Telegram, and never gets a website they cannot see.
 */
class TelegramChat extends Model
{
    /** @use HasFactory<TelegramChatFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'chat_id',
        'thread_id',
        'bot_token',
        'bot_name',
        'enabled',
        'events',
        'all_websites',
        'group_ids',
        'website_ids',
        'last_error',
    ];

    protected $hidden = ['bot_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_token' => 'encrypted',
            'enabled' => 'boolean',
            'events' => 'array',
            'all_websites' => 'boolean',
            'group_ids' => 'array',
            'website_ids' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether an event goes to this chat. One without a website is about the whole server: only
     * chats for all websites get it, and a person's own only with full access.
     */
    public function wants(string $event, ?Website $website): bool
    {
        if (! $this->enabled || ! in_array($event, (array) $this->events, true)) {
            return false;
        }

        if ($this->user_id !== null && ! ($website === null ? $this->user?->hasFullAccess() : $this->user?->canSee($website, self::section($event)))) {
            return false;
        }

        return $this->all_websites || ($website !== null && $this->covers($website));
    }

    public function covers(Website $website): bool
    {
        $websites = array_map(intval(...), (array) $this->website_ids);

        return in_array($website->id, $websites, true)
            || ($website->parent_id !== null && in_array($website->parent_id, $websites, true))
            || in_array($website->group_id, array_map(intval(...), (array) $this->group_ids), true);
    }

    /** The section a website's event belongs to: people get only what they may open. */
    public static function section(string $event): string
    {
        return match (true) {
            str_starts_with($event, 'deploy_'), $event === 'webhook_ignored' => 'deployments',
            str_starts_with($event, 'process_') => 'health',
            default => 'monitoring',
        };
    }
}
