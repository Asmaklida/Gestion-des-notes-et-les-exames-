<?php

namespace App\Http\Requests;

use App\Models\Etudiant;

class EtudiantRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $regles = [
            'nom' => ['sometimes', 'required', 'string', 'max:100'],
            'prenom' => ['sometimes', 'required', 'string', 'max:100'],
            'date_naissance' => ['nullable', 'date', 'before:today'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'filiere_id' => ['sometimes', 'nullable', 'exists:filieres,id'],
            'semestre_id' => ['sometimes', 'nullable', 'exists:semestres,id'],
            'annee_universitaire_id' => ['sometimes', 'nullable', 'exists:annees_universitaires,id'],
            'password' => $this->regleMotDePasse(),
        ];

        if ($this->estCreation()) {
            $regles = array_merge($regles, [
                'email' => ['required', 'email', 'max:255', $this->uniqueOuIgnore('users', 'email')],
                'matricule' => ['required', 'string', 'max:30', $this->uniqueOuIgnore('etudiants', 'matricule')],
            ]);
        } else {
            // L'e-mail appartient à la table users : on ignore l'utilisateur lié,
            // tandis que le matricule appartient à la table etudiants.
            $etudiant = $this->etudiantCourant();

            $regles = array_merge($regles, [
                'email' => ['sometimes', 'required', 'email', 'max:255', $this->uniqueOuIgnore('users', 'email', $etudiant?->user_id ?? 0)],
                'matricule' => ['sometimes', 'required', 'string', 'max:30', $this->uniqueOuIgnore('etudiants', 'matricule', $etudiant?->id ?? 0)],
            ]);
        }

        return $regles;
    }

    private function etudiantCourant(): ?Etudiant
    {
        $valeur = $this->route('etudiant');

        return $valeur instanceof Etudiant ? $valeur : Etudiant::find($valeur);
    }
}
