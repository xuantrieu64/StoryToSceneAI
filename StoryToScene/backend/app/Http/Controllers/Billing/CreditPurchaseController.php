<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Resources\CreditPurchaseOrderResource;
use App\Models\User;
use App\Services\Billing\CreditPurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CreditPurchaseController extends Controller
{
    public function __construct(
        private readonly CreditPurchaseService $purchases,
    ) {}

    public function packages(): JsonResponse
    {
        $packages = $this->purchases->listActivePackages();

        return response()->json([
            'packages' => $packages->map(fn ($pkg) => [
                'id' => $pkg->id,
                'code' => $pkg->code,
                'name' => $pkg->name,
                'price_vnd' => (float) $pkg->price_vnd,
                'credit_amount' => (int) $pkg->credit_amount,
                'is_featured' => (bool) $pkg->is_featured,
            ])->values(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'orders' => CreditPurchaseOrderResource::collection($this->purchases->listOrdersForUser($user)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'package_code' => ['required', 'string', 'max:50'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $result = $this->purchases->createOrReuseOrder($user, $validated['package_code'], $request->ip());

        return response()->json([
            'order' => new CreditPurchaseOrderResource($result['order']),
            'reused' => $result['reused'],
        ], $result['reused'] ? 200 : 201);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'order' => new CreditPurchaseOrderResource($this->purchases->getOrderForUser($user, $order)),
        ]);
    }

    public function cancel(Request $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'order' => new CreditPurchaseOrderResource($this->purchases->cancelOrderForUser($user, $order, $request->ip())),
        ]);
    }
}
