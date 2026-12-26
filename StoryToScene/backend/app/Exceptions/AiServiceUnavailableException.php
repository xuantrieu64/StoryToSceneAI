<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class AiServiceUnavailableException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $reason = 'maintenance',
    ) {
        parent::__construct($message, 503);
    }

    public function render($request): JsonResponse
    {
        return response()->json([
            'code' => 'ai_service_unavailable',
            'reason' => $this->reason,
            'message' => $this->getMessage(),
        ], 503);
    }
}
