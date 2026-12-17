<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class QuotaExceededException extends Exception
{
    public function render($request): JsonResponse
    {
        return response()->json([
            'error' => 'QUOTA_EXCEEDED',
            'message' => $this->getMessage(),
        ], 403);
    }
}
