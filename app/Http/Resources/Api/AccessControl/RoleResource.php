<?php

namespace App\Http\Resources\Api\AccessControl;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'permissions' => $this->whenLoaded(
                'permissions',
                fn (): array => $this->permissions->map(fn (Model $permission): array => [
                    'id' => $permission->getKey(),
                    'name' => $permission->getAttribute('name'),
                    'display_name' => $permission->getAttribute('display_name'),
                ])->values()->all(),
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
