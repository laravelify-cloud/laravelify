<?php

namespace Database\Factories;

use App\Models\TelegramChat;
use App\Services\Telegram;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TelegramChat>
 */
class TelegramChatFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => null,
            'name' => fake()->words(2, true),
            'chat_id' => '-100'.fake()->unique()->numerify('##########'),
            'thread_id' => null,
            'enabled' => true,
            'events' => array_keys(Telegram::EVENTS),
            'all_websites' => true,
            'group_ids' => [],
            'website_ids' => [],
        ];
    }
}
