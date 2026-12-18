<?php

namespace App\Http\Requests;

use App\Services\AgendaService;
use Illuminate\Validation\Validator;

class ExamenRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'affectation_id' => ['required', 'exists:affectations,id'],
            'date_examen' => ['required', 'date'],
            'heure_debut' => ['nullable', 'date_format:H:i'],
            'duree' => ['nullable', 'integer', 'min:15', 'max:600'],
            'salle' => ['nullable', 'string', 'max:50'],
            'type' => ['required', 'in:devoir,examen,rattrapage'],
            'session' => ['required', 'in:normale,rattrapage'],
            'coefficient' => ['required', 'numeric', 'min:0.5', 'max:10'],
            'statut' => ['required', 'in:programme,en_cours,termine,archive'],
        ];
    }

    /** Agenda : refuse une salle déjà occupée, un groupe d'étudiants déjà convoqué ou un enseignant déjà pris sur le même créneau. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $id = $this->estCreation() ? null : (int) $this->identifiantRoute();
                foreach (app(AgendaService::class)->conflitsCreneau($validator->validated(), $id ?: null) as $champ => $message) {
                    $validator->errors()->add($champ, $message);
                }
            },
        ];
    }
}
