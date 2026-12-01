<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AdminCatalogServiceResource extends ServiceResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'business_id' => $this->business_id,
            'business' => $this->business?->only(['id', 'name']),
        ];
    }
}
