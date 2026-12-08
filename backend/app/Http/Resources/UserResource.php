<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'prenom' => $this->prenom,
            'nom_complet' => $this->nom_complet,
            'email' => $this->email,
            'photo_url' => $this->photo_url,
            'role' => $this->role,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toDateString(),
        ];
    }
}
