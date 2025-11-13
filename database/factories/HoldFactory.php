<?php

namespace Database\Factories;

use App\Models\Slot;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Hold>
 */
class HoldFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slot_id' => Slot::factory(),
            'idempotency_key' => Str::uuid()->toString(),
            'status' => 'held',
            'user_email' => $this->faker->safeEmail(),
            'expires_at' => now()->addMinutes(5),
        ];
    }

    public function confirmed(): static
    {
        return $this->state(function (array $attributes) {
            return ['status' => 'confirmed'];
        });
    }

    public function cancelled(): static
    {
        return $this->state(function (array $attributes) {
            return ['status' => 'cancelled'];
        });
    }

    public function expired(): static
    {
        return $this->state(function (array $attributes) {
            return ['expires_at' => now()->subMinutes(10)];
        });
    }


    public function active(): static
    {
        return $this->state(function (array $attributes) {
            return ['expires_at' => now()->addMinutes(3)];
        });
    }

    public function forSlot(Slot $slot): static
    {
        return $this->state(function (array $attributes) use ($slot) {
            return ['slot_id' => $slot->id];
        });
    }

    public function withIdempotencyKey(string $key): static
    {
        return $this->state(function (array $attributes) use ($key) {
            return ['idempotency_key' => $key];
        });
    }

    public function withEmail(string $email): static
    {
        return $this->state(function (array $attributes) use ($email) {
            return ['user_email' => $email];
        });
    }

    public function withExpiresAt($datetime): static
    {
        return $this->state(function (array $attributes) use ($datetime) {
            return ['expires_at' => $datetime];
        });
    }
}
