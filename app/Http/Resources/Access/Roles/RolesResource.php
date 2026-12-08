<?php

namespace Modules\Core\Http\Resources\Access\Roles;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;


class RolesResource extends JsonResource
{

    public function toArray(Request $request): array
    {
        return [
        // @asasflow:generated-fields:start
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'modules' => $this->modules,
            'permissions' => $this->permissions,
            'except' => $this->except,
        // @asasflow:generated-fields:end
        ];
    }
}