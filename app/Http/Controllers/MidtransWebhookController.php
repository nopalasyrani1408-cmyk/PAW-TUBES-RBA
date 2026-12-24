<?php

namespace App\Http\Controllers;

use App\Services\MidtransQrisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __construct(
        private MidtransQrisService $midtransService
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $result = $this->midtransService->processNotification($request->all());

        if ($result['status'] === 'invalid_signature') {
            return response()->json(['message' => $result['message']], 403);
        }

        if ($result['status'] === 'not_found') {
            return response()->json(['message' => $result['message']], 404);
        }

        return response()->json([
            'status' => $result['status'],
            'message' => $result['message'],
        ]);
    }
}
