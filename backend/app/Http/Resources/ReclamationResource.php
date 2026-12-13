<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ReclamationResource extends JsonResource
{
    public function toArray($request): array
    {
        $examen = $this->note?->examen;
        $module = $examen?->affectation?->module;

        return [
            'id' => $this->id,
            'statut' => $this->statut,
            'motif' => $this->motif,
            'reponse' => $this->reponse,
            'note_id' => $this->note_id,
            'etudiant' => $this->etudiant?->nom_complet,
            'matricule' => $this->etudiant?->matricule,
            'module' => $module?->nom,
            'code_module' => $module?->code,
            'type_examen' => $examen?->type,
            'session_examen' => $examen?->session,
            'date_examen' => $examen?->date_examen?->toDateString(),
            'ancienne_valeur' => $this->ancienne_valeur === null ? null : (float) $this->ancienne_valeur,
            'ancienne_absence' => $this->ancienne_absence,
            'nouvelle_valeur' => $this->nouvelle_valeur === null ? null : (float) $this->nouvelle_valeur,
            'rectification' => $this->rectification,
            'traitee_par' => $this->traiteePar?->nom_complet,
            'traitee_at' => $this->traitee_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
