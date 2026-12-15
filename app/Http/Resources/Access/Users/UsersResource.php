<?php

namespace Modules\Core\Http\Resources\Access\Users;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;


class UsersResource extends JsonResource
{

    public function toArray(Request $request): array
    {
        
    return [
        // @asasflow:generated-fields:start
            'id' => $this->id,
            'firstName' => $this->firstName,
            'lastName' => $this->lastName,
            'email' => $this->email,
            'site_id' => $this->site_id,
        // @asasflow:generated-fields:end
            'site' => $this->site?->name,
            'roles' => $this->whenLoaded(
                'roles',
                fn (): array => $this->roles->pluck('name')->values()->all(),
                []
            ),
            'entity_scopes' => $this->getFormattedEntityScopes(),
            
        ];
    }
}