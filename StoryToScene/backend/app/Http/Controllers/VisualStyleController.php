<?php

namespace App\Http\Controllers;

use App\Http\Resources\VisualStyleResource;
use App\Services\VisualStyleService;
use Illuminate\Http\JsonResponse;

class VisualStyleController extends Controller
{
    public function __construct(
        private readonly VisualStyleService $visualStyleService
    ) {}

    public function index(): JsonResponse
    {
        $visualStyles = $this->visualStyleService->getAll();

        return response()->json([
            'visual_styles' => VisualStyleResource::collection($visualStyles),
            'message' => 'Visual styles retrieved successfully',
        ], 200);
    }
}
