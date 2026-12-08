<?php

namespace Modules\Core\Http\Resources\Tenancy\Sites;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;


class SitesResource extends JsonResource
{

    public function toArray(Request $request): array
    {
        return [
        // @asasflow:generated-fields:start
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'is_active' => $this->is_active,
        // @asasflow:generated-fields:end
        ];
    }
}