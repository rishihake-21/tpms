<?php

namespace App\Http\Controllers\Tpo;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlacementPolicyRequest;
use App\Models\Placement;
use App\Models\PlacementPolicy;
use App\Services\PlacementPolicyService;
use Illuminate\Http\JsonResponse;

class PlacementPolicyController extends Controller
{
    public function __construct(private PlacementPolicyService $policies) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => PlacementPolicy::current()->settings()]);
    }

    public function update(PlacementPolicyRequest $request): JsonResponse
    {
        $policy = $this->policies->update($request->user(), $request->integer('version'), $request->settings());

        return response()->json(['data' => $policy->settings()]);
    }

    /** A hypothetical second offer. No student records are read or changed. */
    public function preview(PlacementPolicyRequest $request): JsonResponse
    {
        $decision = $this->policies->decide(
            new PlacementPolicy($request->settings()),
            collect([new Placement(['ctc_lpa' => $request->validated('current_ctc')])]),
            $request->integer('company_id'),
            $request->validated('proposed_ctc'),
        );

        return response()->json(['data' => $decision]);
    }
}
