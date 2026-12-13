<?php

namespace App\Http\Resources;

use App\Models\JournalActivite;
use Illuminate\Http\Resources\Json\JsonResource;

class JournalActiviteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->created_at?->toIso8601String(),
            'auteur' => $this->auteur ?? 'Système',
            'role' => $this->role,
            'categorie' => $this->categorie,
            'action' => $this->action,
            'libelle' => JournalActivite::ACTIONS[$this->action][1] ?? $this->action,
            'description' => $this->description,
            'details' => $this->details,
            'ip' => $this->ip,
        ];
    }
}
