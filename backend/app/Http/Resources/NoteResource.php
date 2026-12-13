<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class NoteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'etudiant_id' => $this->etudiant_id,
            'examen_id' => $this->examen_id,
            'matricule' => $this->whenLoaded('etudiant', fn () => $this->etudiant->matricule),
            'etudiant' => $this->whenLoaded('etudiant', fn () => $this->etudiant->nom_complet),
            'examen' => $this->whenLoaded('examen', fn () => $this->examen->affectation?->module?->nom),
            // Type et session : distinguent le devoir, l'examen et le rattrapage d'un même module.
            'type_examen' => $this->whenLoaded('examen', fn () => $this->examen->type),
            'session_examen' => $this->whenLoaded('examen', fn () => $this->examen->session),
            'valeur' => $this->valeur === null ? null : (float) $this->valeur,
            'absence' => $this->absence,
            'commentaire' => $this->commentaire,
            'statut' => $this->statut,
            'validated_at' => $this->validated_at?->toIso8601String(),
            // Réclamation éventuelle (vue étudiant) : une seule par note.
            'reclamation' => $this->whenLoaded('reclamation', fn () => $this->reclamation ? ['id' => $this->reclamation->id, 'statut' => $this->reclamation->statut] : null),
        ];
    }
}
