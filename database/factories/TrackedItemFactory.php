<?php

namespace Database\Factories;

use App\Models\TrackedItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrackedItem>
 */
class TrackedItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'comic_vine_id' => (string) $this->faker->numberBetween(1000, 99999),
            'resource_type' => $this->faker->randomElement(['volume', 'character', 'story_arc']),
            'name' => $this->faker->words(3, true),
            'image' => null,
            'publisher' => $this->faker->company(),
            'last_checked' => null,
            'latest_known_issue_id' => null,
        ];
    }

    /**
     * Indicate that the tracked item is a volume.
     */
    public function volume(): static
    {
        return $this->state(fn (array $attributes) => [
            'resource_type' => 'volume',
        ]);
    }

    /**
     * Indicate that the tracked item is a character.
     */
    public function character(): static
    {
        return $this->state(fn (array $attributes) => [
            'resource_type' => 'character',
        ]);
    }

    /**
     * Indicate that the tracked item is a story arc.
     */
    public function storyArc(): static
    {
        return $this->state(fn (array $attributes) => [
            'resource_type' => 'story_arc',
        ]);
    }
}
