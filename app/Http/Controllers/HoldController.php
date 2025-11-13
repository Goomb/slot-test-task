<?php

namespace App\Http\Controllers;

use App\Services\SlotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class HoldController extends Controller
{
    public function __construct(private SlotService $slotService) {}

    public function store(Request $request, string $slotId): JsonResponse
    {
        try {
            $validated = $request->validate([
                'user_email' => 'required|email',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'details' => $e->errors(),
            ], 422);
        }

        $idempotencyKey = $request->header('Idempotency-Key');
        if (!$idempotencyKey) {
            return response()->json([
                'error' => 'Idempotency-Key header is required',
            ], 400);
        }

        $result = $this->slotService->createHold(
            $slotId,
            $validated['user_email'],
            $idempotencyKey
        );

        if (!$result['success']) {
            if ($result['message'] === 'No capacity available') {
                return response()->json([
                    'error' => 'No capacity available',
                ], 409);
            }
            
            return response()->json([
                'error' => $result['message'],
            ], 400);
        }

        return response()->json([
            'hold' => $result['hold'],
            'message' => $result['message'],
        ], 201);
    }

    public function confirm(string $holdId): JsonResponse
    {
        $result = $this->slotService->confirmHold($holdId);

        if (!$result['success']) {
            $statusCode = match($result['message']) {
                'No capacity available', 'Capacity conflict' => 409,
                default => 400,
            };

            return response()->json([
                'error' => $result['message'],
            ], $statusCode);
        }

        return response()->json([
            'hold' => $result['hold'],
            'message' => $result['message'],
        ]);
    }

    public function destroy(string $holdId): JsonResponse
    {
        $result = $this->slotService->cancelHold($holdId);

        if (!$result['success']) {
            return response()->json([
                'error' => $result['message'],
            ], 400);
        }

        return response()->json([
            'message' => $result['message'],
        ]);
    }
}
