<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\InspectionResource;
use App\Models\Inspection;
use App\Models\MasterOption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Download Inspections" in the app: everything the inspector needs offline.
 */
class DownloadController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $inspections = Inspection::assignedTo($user)
            ->with(['defects' => fn ($q) => $q->orderBy('id')])
            ->latest()
            ->get();

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
            ],
            'lists' => [
                // In admin order; the app shows the first 10 defects as buttons
                'defects' => MasterOption::namesFor('defect'),
                'locations' => MasterOption::namesFor('location'),
                'elements' => MasterOption::namesFor('element'),
            ],
            'inspections' => InspectionResource::collection($inspections),
        ]);
    }
}
