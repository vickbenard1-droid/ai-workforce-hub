<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AutonomousExecutionPlan;
use App\Services\Autonomous\AutonomousExecutionService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AutonomousExecutionController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AutonomousExecutionService $autonomous
    ) {}

    public function execute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'objective' => ['required', 'string', 'max:500'],
            'mode' => ['nullable', 'in:supervised,semi_autonomous,autonomous'],
            'budget_limits' => ['nullable', 'array'],
        ]);

        $plan = $this->autonomous->createAndStartPlan(
            tenant: $this->tenantContext->get(),
            objective: $validated['objective'],
            mode: $validated['mode'] ?? 'supervised',
            budgetLimits: $validated['budget_limits'] ?? [],
            userId: $request->user()->id
        );

        return response()->json(['plan' => $plan], 201);
    }

    public function show(int $executionId): JsonResponse
    {
        return response()->json(['plan' => AutonomousExecutionPlan::findOrFail($executionId)]);
    }

    public function pause(int $executionId): JsonResponse
    {
        $plan = AutonomousExecutionPlan::findOrFail($executionId);
        return response()->json(['plan' => $this->autonomous->pause($plan)]);
    }

    public function resume(int $executionId): JsonResponse
    {
        $plan = AutonomousExecutionPlan::findOrFail($executionId);
        return response()->json(['plan' => $this->autonomous->resume($plan)]);
    }

    public function cancel(int $executionId): JsonResponse
    {
        $plan = AutonomousExecutionPlan::findOrFail($executionId);
        return response()->json(['plan' => $this->autonomous->cancel($plan)]);
    }
}
