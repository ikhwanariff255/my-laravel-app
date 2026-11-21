<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Defect */
class DefectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'inspection_id' => $this->inspection_id,
            'defect' => $this->defect,
            'location' => $this->location,
            'element' => $this->category,
            'remarks' => $this->desc,
            // Pin position as a percentage (0-100) of the layout image width/height
            'mark_x' => $this->mark_x !== null ? (float) $this->mark_x : null,
            'mark_y' => $this->mark_y !== null ? (float) $this->mark_y : null,
            'photo_count' => is_array($this->img) ? count($this->img) : 0,
            'photo_urls' => $this->image_urls,
            'needs_completion' => $this->needsCompletion(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
