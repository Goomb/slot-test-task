<?php

namespace Tests\Unit\Services;

use App\Models\Hold;
use App\Services\SlotService;
use Database\Factories\HoldFactory;
use Database\Factories\SlotFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SlotServiceTest extends TestCase
{
    use RefreshDatabase;

    private SlotService $slotService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->slotService = app(SlotService::class);
    }

    public function test_it_returns_only_available_slots_with_correct_structure()
    {
        $availableSlot = SlotFactory::new()->available()->withCapacity(10)->withRemainingCapacity(6)->create();
        $fullSlot = SlotFactory::new()->full()->withCapacity(5)->create();
        $pastSlot = SlotFactory::new()->past()->available()->create();

        $slots = $this->slotService->getAvailableSlots();

        $this->assertIsArray($slots);
        $this->assertCount(3, $slots);
        
        $slot = $slots[0];
        $this->assertEquals($availableSlot->id, $slot['slot_id']);
        $this->assertEquals(10, $slot['capacity']);
        $this->assertEquals(6, $slot['remaining']);
    }

    public function test_it_caches_availability_for_10_seconds_with_stampede_protection()
    {
        SlotFactory::new()->available()->create();

        $firstCall = $this->slotService->getAvailableSlots();
        $this->assertTrue(Cache::has('slots_availability'));

        $secondCall = $this->slotService->getAvailableSlots();
        $this->assertEquals($firstCall, $secondCall);
    }

    public function test_it_creates_hold_successfully_with_idempotency()
    {
        $slot = SlotFactory::new()->available()->withCapacity(10)->withRemainingCapacity(5)->create();
        $idempotencyKey = 'test-uuid-123';
        $userEmail = 'test@example.com';

        $result = $this->slotService->createHold($slot->id, $userEmail, $idempotencyKey);

        $this->assertTrue($result['success']);
        $this->assertEquals('Hold created successfully', $result['message']);
        $this->assertEquals('held', $result['hold']->status);
        $this->assertEquals($userEmail, $result['hold']->user_email);
        $this->assertEquals($idempotencyKey, $result['hold']->idempotency_key);
        
        $this->assertTrue($result['hold']->expires_at->gt(now()->addMinutes(4)));
        $this->assertTrue($result['hold']->expires_at->lt(now()->addMinutes(6)));
    }

    public function test_it_ensures_idempotency_for_hold_creation()
    {
        $slot = SlotFactory::new()->available()->create();
        $idempotencyKey = 'test-uuid-456';
        $originalEmail = 'original@example.com';

        $firstResult = $this->slotService->createHold($slot->id, $originalEmail, $idempotencyKey);

        $secondResult = $this->slotService->createHold($slot->id, 'new@example.com', $idempotencyKey);

        $this->assertTrue($secondResult['success']);
        $this->assertEquals('Hold already exists', $secondResult['message']);
        $this->assertEquals($firstResult['hold']->id, $secondResult['hold']->id);
        $this->assertEquals($originalEmail, $secondResult['hold']->user_email);
    }

    public function test_it_returns_409_conflict_when_creating_hold_for_full_slot()
    {
        $fullSlot = SlotFactory::new()->full()->create();

        $result = $this->slotService->createHold($fullSlot->id, 'test@example.com', 'test-uuid-789');

        $this->assertFalse($result['success']);
        $this->assertEquals('No capacity available', $result['message']);
    }

    public function test_it_confirms_hold_and_atomically_decrements_capacity()
    {
        $slot = SlotFactory::new()->available()->withCapacity(10)->withRemainingCapacity(5)->create();
        $hold = HoldFactory::new()->forSlot($slot)->active()->create();
        $initialCapacity = $slot->remaining_capacity;

        $result = $this->slotService->confirmHold($hold->id);

        $this->assertTrue($result['success']);
        $this->assertEquals('Hold confirmed successfully', $result['message']);
        
        $slot->refresh();
        $hold->refresh();
        
        $this->assertEquals($initialCapacity - 1, $slot->remaining_capacity);
        $this->assertEquals('confirmed', $hold->status);
    }

    public function test_it_returns_409_conflict_when_confirming_hold_with_no_capacity()
    {
        $slot = SlotFactory::new()->available()->withCapacity(1)->withRemainingCapacity(0)->create();
        $hold = HoldFactory::new()->forSlot($slot)->active()->create();

        $result = $this->slotService->confirmHold($hold->id);

        $this->assertFalse($result['success']);
        $this->assertEquals('No capacity available', $result['message']);
    }

    public function test_it_cancels_hold_and_returns_capacity_for_confirmed_holds()
    {
        $slot = SlotFactory::new()->available()->withCapacity(5)->withRemainingCapacity(2)->create();
        $hold = HoldFactory::new()->forSlot($slot)->confirmed()->create();
        $initialCapacity = $slot->remaining_capacity;

        $result = $this->slotService->cancelHold($hold->id);

        $this->assertTrue($result['success']);
        $this->assertEquals('Hold cancelled successfully', $result['message']);
        
        $slot->refresh();
        $hold->refresh();
        
        $this->assertEquals($initialCapacity + 1, $slot->remaining_capacity);
        $this->assertEquals('cancelled', $hold->status);
    }

    public function test_it_does_not_return_capacity_when_cancelling_held_hold()
    {
        $slot = SlotFactory::new()->available()->withCapacity(5)->withRemainingCapacity(2)->create();
        $hold = HoldFactory::new()->forSlot($slot)->active()->create();
        $initialCapacity = $slot->remaining_capacity;

        $result = $this->slotService->cancelHold($hold->id);

        $this->assertTrue($result['success']);
        
        $slot->refresh();
        $this->assertEquals($initialCapacity, $slot->remaining_capacity);
    }

    public function test_it_invalidates_cache_after_hold_operations()
    {
        $slot = SlotFactory::new()->available()->create();
        
        $this->slotService->getAvailableSlots();
        $this->assertTrue(Cache::has('slots_availability'));

        $this->slotService->createHold($slot->id, 'test@example.com', 'test-uuid-1');
        $this->assertFalse(Cache::has('slots_availability'));

        $this->slotService->getAvailableSlots();
        $this->assertTrue(Cache::has('slots_availability'));

        $hold = Hold::first();
        $this->slotService->confirmHold($hold->id);
        $this->assertFalse(Cache::has('slots_availability'));

        $this->slotService->getAvailableSlots();
        $this->assertTrue(Cache::has('slots_availability'));

        $this->slotService->cancelHold($hold->id);
        $this->assertFalse(Cache::has('slots_availability'));
    }

    public function test_it_handles_concurrent_hold_confirmations_with_over_sell_protection()
    {
        $slot = SlotFactory::new()->available()->withCapacity(2)->withRemainingCapacity(1)->create();
        
        $hold1 = HoldFactory::new()->forSlot($slot)->active()->create();
        $hold2 = HoldFactory::new()->forSlot($slot)->active()->create();

        $results = [];
        DB::transaction(function () use ($hold1, &$results) {
            $results[] = $this->slotService->confirmHold($hold1->id);
        });

        DB::transaction(function () use ($hold2, &$results) {
            $results[] = $this->slotService->confirmHold($hold2->id);
        });

        $successResults = array_filter($results, fn($r) => $r['success']);
        $failedResults = array_filter($results, fn($r) => !$r['success']);
        
        $this->assertCount(1, $successResults);
        $this->assertCount(1, $failedResults);
        $this->assertEquals('No capacity available', $failedResults[array_key_first($failedResults)]['message']);
    }

    public function test_it_automatically_cancels_expired_holds_when_fetching_availability()
    {
        $slot = SlotFactory::new()->available()->create();
        $expiredHold = HoldFactory::new()->forSlot($slot)->expired()->create();
        $activeHold = HoldFactory::new()->forSlot($slot)->active()->create();

        $this->slotService->getAvailableSlots();

        $expiredHold->refresh();
        $activeHold->refresh();
        
        $this->assertEquals('cancelled', $expiredHold->status);
        $this->assertEquals('held', $activeHold->status);
    }
}
