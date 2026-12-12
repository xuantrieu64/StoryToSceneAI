<?php

namespace App\Http\Controllers;

use App\Http\Requests\VisualStyle\UpdateVisualStyleRequest;
use App\Http\Requests\VisualStyle\VisualStyleRequest;
use App\Http\Resources\VisualStyleResource;
use App\Models\VisualStyle;
use App\Services\VisualStyleService;

class VisualStyleController extends Controller
{
    public function __construct(
        private readonly VisualStyleService $visualStyleService
    ) {
    }

    public function store(VisualStyleRequest $request)
    {
        $visualStyle = $this->visualStyleService->create(
            $request->validated(),
            $request->file('image')
        );

        return response()->json([
            'visual_style' => new VisualStyleResource($visualStyle),
            'message' => 'Visual style created successfully',
        ], 201);
    }
    public function index()
    {
        $visualStyles = $this->visualStyleService->getAll();

        return response()->json([
            'visual_style' => VisualStyleResource::collection($visualStyles),
            'message' => 'Visual styles retrieved successfully',
        ], 201);
    }

    // public function update(VisualStyleRequest $request, VisualStyle $visualStyle1)
    // {
    //     $visualStyle = $this->visualStyleService->update($visualStyle1, $request->validated());

    //     return response()->json([
    //         'visual_style' => new VisualStyleResource($visualStyle),
    //         'message' => 'Visual style updated successfully',
    //     ], 200);
    // }

    public function update(UpdateVisualStyleRequest $request, VisualStyle $visualStyle)
    {
        $result = $this->visualStyleService->update($visualStyle, $request->validated());

        return response()->json([
            'visual_style' => new VisualStyleResource($result),
            'message' => 'Visual style updated successfully',
        ], 200);
    }

    public function destroy(VisualStyle $visualStyle)
    {
        $this->visualStyleService->delete($visualStyle);
        return response()->json([
            'message' => 'Visual style deleted successfully',
        ], 200);
    }
}