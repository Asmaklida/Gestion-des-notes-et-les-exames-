<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class DeliberationResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'session_deliberation_id' => $this->session_deliberation_id,
            'etudiant_id' => $this->etudiant_id,
            'matricule' => $this->whenLoaded('etudiant', fn () => $this->etudiant->matricule),
            'nom_complet' => $this->whenLoaded('etudiant', fn () => $this->etudiant->nom_complet),
            // Session d'origine (liste globale des résultats) : seulement si déjà chargée.
            'session' => $this->whenLoaded('session', fn () => [
                'id' => $this->session->id,
                'statut' => $this->session->statut,
                'filiere' => $this->session->relationLoaded('filiere') ? ['nom' => $this->session->filiere?->nom] : null,
                'semestre' => $this->session->relationLoaded('semestre') ? ['nom' => $this->session->semestre?->nom] : null,
            ]),
            'moyenne_generale' => $this->moyenne_generale === null ? null : round($this->moyenne_generale, 2),
            'mention' => app(\App\Services\CalculMoyenneService::class)->mention($this->moyenne_generale, $this->decision_finale ?? $this->decision_proposee),
            'decision_proposee' => $this->decision_proposee,
            'decision_finale' => $this->decision_finale,
            'observation' => $this->observation,
            'justification' => $this->justification,
            'est_validee' => $this->est_validee,
            'validated_at' => $this->validated_at?->toIso8601String(),
            'modules' => $this->resultat_snapshot['modules'] ?? [],
            'resultat_snapshot' => $this->resultat_snapshot,
        ];
    }
}
