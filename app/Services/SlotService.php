<?php 

namespace App\Services;

use App\Models\Hold;
use App\Models\Slot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SlotService
{
    private const AVAILABILITY_CACHE_KEY = 'slots_availability';
    private const AVAILABILITY_CACHE_TTL = 10;
    private const HOLD_EXPIRY_MINUTES = 5;

    public function getAvailableSlots(): array
    {
        $lock = Cache::lock(self::AVAILABILITY_CACHE_KEY . '_lock', 3);

        return Cache::remember(self::AVAILABILITY_CACHE_KEY, self::AVAILABILITY_CACHE_TTL, function () use ($lock) {
            if (!$lock->get()) {
                Log::warning('Cache stampede protection triggered for slots availability');
                return Cache::get(self::AVAILABILITY_CACHE_KEY) ?? $this->calculateAvailableSlots();
            }

            try {
                return $this->calculateAvailableSlots();
            } finally {
                $lock->release();
            }
        });
    }

    private function calculateAvailableSlots(): array
    {
        $this->cleanExpiredHolds();

        return Slot::where('start_time', '>', now())
            ->get(['id as slot_id', 'capacity', 'remaining_capacity as remaining'])
            ->toArray();
    }

    private function cleanExpiredHolds(): void
    {
        Hold::where('status', 'held')
            ->where('expires_at', '<', now())
            ->update(['status' => 'cancelled']);
    }

    public function createHold(string $slotId, string $userEmail, string $idempotencyKey): array
    {
        return DB::transaction(function () use ($slotId, $userEmail, $idempotencyKey) {
            if ($existingHold = Hold::where('idempotency_key', $idempotencyKey)->first()) {
                return [
                    'success' => true,
                    'hold' => $existingHold,
                    'message' => 'Hold already exists',
                ];
            }

            $slot = Slot::where('id', $slotId)
                ->where('start_time', '>', now())
                ->lockForUpdate()
                ->first();

            if (!$slot) {
                return [
                    'success' => false,
                    'message' => 'Slot not found'
                ];
            }

            if (!$slot->isAvailable()) {
                return [
                    'success' => false,
                    'message' => 'No capacity available'
                ];
            }

            $hold = Hold::create([
                'slot_id' => $slot->id,
                'idempotency_key' => $idempotencyKey,
                'user_email' => $userEmail,
                'status' => 'held',
                'expires_at' => now()->addMinutes(self::HOLD_EXPIRY_MINUTES)
            ]);

            $this->invalidateAvailabilityCache();

            return [
                'success' => true,
                'hold' => $hold,
                'message' => 'Hold created successfully'
            ];
        });
    }

    public function confirmHold(string $holdId): array
    {
        return DB::transaction(function () use ($holdId) {
            $hold = Hold::where('id', $holdId)
                ->with('slot')
                ->lockForUpdate()
                ->first();

            if (!$hold) {
                return [
                    'success' => false,
                    'message' => 'Hold not found',
                ];
            }

            if (!$hold->canBeConfirmed()) {
                return [
                    'success' => false,
                    'message' => 'Hold cannot be confirmed',
                ];
            }

            $slot = $hold->slot;

            if ($slot->remaining_capacity <= 0) {
                return [
                    'success' => false,
                    'message' => 'No capacity available',
                ];
            }

            $updated = Slot::where('id', $slot->id)
                ->where('remaining_capacity', '>', 0)
                ->decrement('remaining_capacity');

            if (!$updated) {
                return [
                    'success' => false,
                    'message' => 'Capacity conflict',
                ];
            }

            $hold->update(['status' => 'confirmed']);

            $this->invalidateAvailabilityCache();

            return [
                'success' => true,
                'hold' => $hold,
                'message' => 'Hold confirmed successfully',
            ];
        });
    }

    /**
     * Отмена холда
     */
    public function cancelHold(string $holdId): array
    {
        return DB::transaction(function () use ($holdId) {
            $hold = Hold::where('id', $holdId)
                ->with('slot')
                ->lockForUpdate()
                ->first();

            if (!$hold) {
                return [
                    'success' => false,
                    'message' => 'Hold not found',
                ];
            }

            if (!$hold->canBeCancelled()) {
                return [
                    'success' => false,
                    'message' => 'Hold cannot be cancelled',
                ];
            }

            if ($hold->status === 'confirmed') {
                $hold->slot->increment('remaining_capacity');
            }

            $hold->update(['status' => 'cancelled']);

            $this->invalidateAvailabilityCache();

            return [
                'success' => true,
                'hold' => $hold,
                'message' => 'Hold cancelled successfully',
            ];
        });
    }

    public function invalidateAvailabilityCache(): void
    {
        Cache::forget(self::AVAILABILITY_CACHE_KEY);
    }
}