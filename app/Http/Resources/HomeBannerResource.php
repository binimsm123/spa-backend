<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HomeBannerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'is_hidden' => $this->is_hidden,
            'image_url' => url('storage/'.$this->image_path),
            'redirect_url' => $this->redirect_url,
            'destination_module' => $this->destination_module,
            'destination_reference' => $this->destination_reference,
        ];
    }
}
