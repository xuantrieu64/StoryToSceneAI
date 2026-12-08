<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorytellingStyle\StoreStorytellingStyleRequest;
use App\Http\Requests\StorytellingStyle\UpdateStorytellingStyleRequest;
use App\Http\Resources\StorytellingStyleResource;
use App\Models\StorytellingStyle;
use App\Services\StorytellingStyleService;

class StorytellingStyleController extends Controller
{
    public function __construct(
        private readonly StorytellingStyleService $storytellingStyleService
    ) {}

    public function index()
    {
        $styles = $this->storytellingStyleService->getAll();

        return response()->json([
            'storytelling_styles' => StorytellingStyleResource::collection($styles),
            'message' => 'Storytelling styles retrieved successfully',
        ]);
    }

    public function store(StoreStorytellingStyleRequest $request)
    {
        $style = $this->storytellingStyleService->create(
            $request->validated(),
            $request->file('image')
        );

        return response()->json([
            'storytelling_style' => new StorytellingStyleResource($style),
            'message' => 'Storytelling style created successfully',
        ], 201);
    }

    public function update(
        UpdateStorytellingStyleRequest $request,
        StorytellingStyle $storytellingStyle
    ) {
        $style = $this->storytellingStyleService->update(
            $storytellingStyle,
            $request->validated(),
            $request->file('image')
        );

        return response()->json([
            'storytelling_style' => new StorytellingStyleResource($style),
            'message' => 'Storytelling style updated successfully',
        ]);
    }

    public function destroy(StorytellingStyle $storytellingStyle)
    {
        $this->storytellingStyleService->delete($storytellingStyle);

        return response()->json([
            'message' => 'Storytelling style deleted successfully',
        ]);
    }
}
