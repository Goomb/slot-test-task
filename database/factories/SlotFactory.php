<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Slot>
 */
class SlotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->words(3, true) . ' Slot',
            'capacity' => $this->faker->numberBetween(5, 20),
            'remaining_capacity' => $this->faker->numberBetween(0, 20),
            'start_time' => now()->addHours(2),
            'end_time' => now()->addHours(4),
        ];
    }

    public function available(): static
    {
        return $this->state(function (array $attributes) {
            return [
                'remaining_capacity' => fake()->numberBetween(1, $attributes['capacity']),
            ];
        });
    }


    public function full(): static
    {
        return $this->state(fn() => ['remaining_capacity' => 0]);
    }

    public function withCapacity(int $capacity): static
    {
        return $this->state(function (array $attributes) use ($capacity) {
            return [
                'capacity' => $capacity,
                'remaining_capacity' => min($attributes['remaining_capacity'], $capacity)
            ];
        });
    }

    public function withRemainingCapacity(int $remaining): static
    {
        return $this->state(function (array $attributes) use ($remaining) {
            return [
                'capacity' => max($attributes['capacity'], $remaining),
                'remaining_capacity' => $remaining
            ];
        });
    }

    public function withStartTime($datetime): static
    {
        return $this->state(fn() => ['start_time' => $datetime]);
    }

    public function future(): static
    {
        return $this->state(fn() => ['start_time' => now()->addHours(2), 'end_time' => now()->addHours(4)]);
    }

    public function past(): static
    {
        return $this->state(fn() => ['start_time' => now()->addHours(4), 'end_time' => now()->addHours(2)]);
    }
}
