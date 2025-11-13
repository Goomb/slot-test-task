<?php

namespace Tests\Feature;

use Database\Factories\HoldFactory;
use Database\Factories\SlotFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HoldControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_hold_with_idempotency_key()
    {
        $slot = SlotFactory::new()->available()->create();
        $idempotencyKey = Str::uuid()->toString();

        $response = $this->postJson("/api/slots/{$slot->id}/hold", [
            'user_email' => 'test@example.com'
        ], [
            'Idempotency-Key' => $idempotencyKey
        ]);

        $response->assertStatus(201)
                ->assertJsonStructure([
                    'hold' => ['id', 'slot_id', 'status', 'user_email', 'idempotency_key'],
                    'message'
                ])
                ->assertJson([
                    'hold' => [
                        'status' => 'held',
                        'idempotency_key' => $idempotencyKey
                    ],
                    'message' => 'Hold created successfully'
                ]);
    }

    public function test_it_returns_409_for_hold_creation_on_full_slot()
    {
        $fullSlot = SlotFactory::new()->full()->create();
        $idempotencyKey = Str::uuid()->toString();

        $response = $this->postJson("/api/slots/{$fullSlot->id}/hold", [
            'user_email' => 'test@example.com'
        ], [
            'Idempotency-Key' => $idempotencyKey
        ]);

        $response->assertStatus(409)
                ->assertJson(['error' => 'No capacity available']);
    }

    public function test_it_confirms_hold_successfully()
    {
        $hold = HoldFactory::new()->active()->create();

        $response = $this->postJson("/api/holds/{$hold->id}/confirm");

        $response->assertStatus(200)
                ->assertJson(['message' => 'Hold confirmed successfully']);

        $this->assertDatabaseHas('holds', [
            'id' => $hold->id,
            'status' => 'confirmed'
        ]);
    }

    public function test_it_returns_409_when_confirming_hold_with_no_capacity()
    {
        $slot = SlotFactory::new()->full()->create();
        $hold = HoldFactory::new()->forSlot($slot)->active()->create();

        $response = $this->postJson("/api/holds/{$hold->id}/confirm");

        $response->assertStatus(409)
                ->assertJson(['error' => 'No capacity available']);
    }

    public function test_it_cancels_hold_successfully()
    {
        $hold = HoldFactory::new()->active()->create();

        $response = $this->deleteJson("/api/holds/{$hold->id}");

        $response->assertStatus(200)
                ->assertJson(['message' => 'Hold cancelled successfully']);

        $this->assertDatabaseHas('holds', [
            'id' => $hold->id,
            'status' => 'cancelled'
        ]);
    }
}
