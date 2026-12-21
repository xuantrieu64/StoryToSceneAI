<?php

namespace App\Http\Controllers;

use App\Http\Resources\StorytellingStyleResource;
use App\Services\StorytellingStyleService;
use Illuminate\Http\JsonResponse;

class StorytellingStyleController extends Controller
{
    public function __construct(
        private readonly StorytellingStyleService $storytellingStyleService
    ) {}

    public function index(): JsonResponse
    {
        $styles = $this->storytellingStyleService->getAll();

        return response()->json([
            'storytelling_styles' => StorytellingStyleResource::collection($styles),
            'message' => 'Storytelling styles retrieved successfully',
        ], 200);
    }
}
