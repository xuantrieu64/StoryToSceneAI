<?php

namespace App\Http\Controllers\Plan;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Services\Plan\PlanService;
use Illuminate\Http\JsonResponse;

class PlanController extends Controller
{
    public function index(PlanService $planService): JsonResponse
    {
        return response()->json([
            'plans' => PlanResource::collection($planService->getActivePlans()),
        ]);
    }
}
