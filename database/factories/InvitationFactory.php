<?php

namespace Database\Factories;

use App\Models\Invitation;
use App\Models\User;
use App\Support\AccessRules;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    public function definition(): array
    {
        $token = Str::random(48);

        return [
            'label' => fake()->firstName(),
            'email' => null,
            'role' => User::MEMBER,
            'access' => AccessRules::from(['all' => AccessRules::READ, 'sections' => AccessRules::defaultSections(AccessRules::READ)])->toArray(),
            'token_hash' => hash('sha256', $token),
            'token' => $token,
            'created_by' => User::factory(),
            'expires_at' => now()->addDays(7),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => ['expires_at' => now()->subMinute()]);
    }
}
