<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Inspection */
class InspectionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'client_name' => $this->clientname,
            'address' => $this->address,
            'state' => $this->state,
            'type' => $this->type,
            'cover_image_url' => $this->image_url,
            // The app must download this before going to site to plot defects offline
            'layout_image_url' => $this->layout_url,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'defects' => DefectResource::collection($this->whenLoaded('defects')),
        ];
    }
}
