<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ExamenResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'affectation_id' => $this->affectation_id,
            'module_id' => $this->affectation?->module_id,
            'module' => $this->whenLoaded('affectation', fn () => $this->affectation?->module?->nom),
            'enseignant' => $this->whenLoaded('affectation', fn () => $this->affectation?->enseignant?->nom_complet),
            'filiere' => $this->whenLoaded('affectation', fn () => $this->affectation?->module?->filiere?->nom),
            'semestre_id' => $this->whenLoaded('affectation', fn () => $this->affectation?->module?->semestre_id),
            'date_examen' => $this->date_examen?->toDateString(),
            // « 09:00 » : même format que celui accepté à l'enregistrement (H:i).
            'heure_debut' => $this->heure_debut ? substr($this->heure_debut, 0, 5) : null,
            'duree' => $this->duree,
            'salle' => $this->salle,
            'type' => $this->type,
            'session' => $this->session,
            'coefficient' => (float) $this->coefficient,
            'statut' => $this->statut,
            'rappel_envoye_at' => $this->rappel_envoye_at?->toIso8601String(),
            'notes_count' => $this->whenCounted('notes'),
        ];
    }
}
