<?php

namespace Tests\Feature;

use Database\Factories\SlotFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailabilityControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_available_slots_in_correct_format(): void
    {
        $availableSlot = SlotFactory::new()
            ->available()
            ->withCapacity(10)
            ->withRemainingCapacity(6)
            ->create();

        $response = $this->getJson("/api/slots/availability");
        $response->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonStructure([
                '*' => ['slot_id', 'capacity', 'remaining']
            ])
            ->assertJsonFragment([
                'slot_id' => $availableSlot->id,
                'capacity' => 10,
                'remaining' => 6
            ]);
    }
}
