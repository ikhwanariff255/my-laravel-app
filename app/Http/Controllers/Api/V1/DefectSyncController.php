<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\DefectResource;
use App\Models\Defect;
use App\Models\Inspection;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Upload of defects recorded offline. Both endpoints are idempotent so the
 * app can safely retry after a dropped connection:
 *  - a defect is identified by the uuid generated on the phone;
 *  - a photo is identified by its own photo_key (also generated on the phone).
 */
class DefectSyncController extends Controller
{
    public const MAX_PHOTOS = 4;   // same limit as the web form

    public function store(Request $request, Inspection $inspection): JsonResponse
    {
        abort_unless($inspection->isAssignedTo($request->user()), 403, 'You are not assigned to this inspection.');

        $data = $request->validate([
            'uuid' => ['required', 'uuid'],
            'defect' => ['required', 'string', 'max:255'],
            'mark_x' => ['required', 'numeric', 'between:0,100'],
            'mark_y' => ['required', 'numeric', 'between:0,100'],
            'recorded_at' => ['nullable', 'date'],
        ]);

        $existing = Defect::where('uuid', $data['uuid'])->first();
        if ($existing) {
            return $this->existingResponse($existing, $inspection);
        }

        $defect = new Defect([
            'inspection_id' => $inspection->id,
            'user_id' => $request->user()->id,
            'uuid' => $data['uuid'],
            'defect' => trim($data['defect']),
            'mark_x' => $data['mark_x'],
            'mark_y' => $data['mark_y'],
            'img' => [],
        ]);

        // Keep the time the inspector recorded it on site (never in the future).
        if (! empty($data['recorded_at'])) {
            $recordedAt = Carbon::parse($data['recorded_at']);
            if ($recordedAt->lte(now())) {
                $defect->created_at = $recordedAt;
            }
        }

        try {
            $defect->save();
        } catch (QueryException $e) {
            // Two retries arriving at the same moment: the unique uuid wins once.
            $existing = Defect::where('uuid', $data['uuid'])->first();
            if ($existing) {
                return $this->existingResponse($existing, $inspection);
            }
            throw $e;
        }

        return (new DefectResource($defect->fresh()))->response()->setStatusCode(201);
    }

    public function storePhoto(Request $request, string $uuid): JsonResponse
    {
        $defect = Defect::where('uuid', $uuid)->firstOrFail();
        abort_unless($defect->inspection && $defect->inspection->isAssignedTo($request->user()), 403, 'You are not assigned to this inspection.');

        $data = $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'photo_key' => ['required', 'uuid'],
        ]);

        $file = $data['photo'];
        $extension = strtolower($file->extension() ?: 'jpg');
        $path = "defects/{$defect->uuid}_{$data['photo_key']}.{$extension}";

        $result = DB::transaction(function () use ($defect, $file, $path) {
            $locked = Defect::whereKey($defect->id)->lockForUpdate()->first();
            $images = is_array($locked->img) ? $locked->img : [];

            if (in_array($path, $images, true)) {
                return [$locked, 200];   // already uploaded on an earlier attempt
            }
            if (count($images) >= self::MAX_PHOTOS) {
                return [$locked, 422];
            }

            Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));
            $images[] = $path;
            $locked->img = $images;
            $locked->save();

            return [$locked, 201];
        });

        [$saved, $status] = $result;

        if ($status === 422) {
            return response()->json([
                'message' => 'This defect already has the maximum of '.self::MAX_PHOTOS.' photos.',
                'errors' => ['photo' => ['Maximum '.self::MAX_PHOTOS.' photos per defect.']],
            ], 422);
        }

        return (new DefectResource($saved))->response()->setStatusCode($status);
    }

    private function existingResponse(Defect $existing, Inspection $inspection): JsonResponse
    {
        if ((int) $existing->inspection_id !== (int) $inspection->id) {
            return response()->json([
                'message' => 'This defect uuid already belongs to another inspection.',
            ], 409);
        }

        // Already received: return it unchanged (office edits are never overwritten).
        return (new DefectResource($existing))->response()->setStatusCode(200);
    }
}
