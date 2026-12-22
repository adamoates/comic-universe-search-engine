<?php

namespace Database\Factories;

use App\Models\ComicNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ComicNotification>
 */
class ComicNotificationFactory extends Factory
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
            'type' => $this->faker->randomElement(['released_today', 'upcoming']),
            'title' => $this->faker->words(5, true),
            'message' => $this->faker->sentence(),
            'resource_type' => 'issue',
            'comic_vine_id' => (string) $this->faker->numberBetween(1000, 99999),
            'release_date' => $this->faker->dateTimeBetween('-1 month', '+3 months')->format('Y-m-d'),
            'image' => null,
            'read' => false,
        ];
    }

    /**
     * Indicate that the notification has already been read.
     */
    public function read(): static
    {
        return $this->state(fn (array $attributes) => [
            'read' => true,
        ]);
    }

    /**
     * Indicate that the notification is an upcoming release.
     */
    public function upcoming(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'upcoming',
        ]);
    }

    /**
     * Indicate that the notification is a release that is out today.
     */
    public function releasedToday(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'released_today',
        ]);
    }
}
