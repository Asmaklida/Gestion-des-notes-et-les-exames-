<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Base commune : messages de validation et libellés en français. */
abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // L'autorisation est gérée par les middleware et policies.
    }

    public function messages(): array
    {
        return [
            'required' => 'Le champ :attribute est obligatoire.',
            'email' => 'L’adresse email :attribute n’est pas valide.',
            'unique' => 'La valeur de :attribute est déjà utilisée.',
            'exists' => 'La valeur sélectionnée pour :attribute n’est pas valide.',
            'numeric' => 'Le champ :attribute doit être un nombre.',
            'integer' => 'Le champ :attribute doit être un nombre entier.',
            'date' => 'Le champ :attribute doit être une date valide.',
            'date_format' => 'Le champ :attribute n’a pas le format attendu.',
            'min' => 'Le champ :attribute doit contenir au moins :min caractères.',
            'max' => 'Le champ :attribute ne peut pas dépasser :max caractères.',
            'between' => 'Le champ :attribute doit être compris entre :min et :max.',
            'confirmed' => 'La confirmation du champ :attribute ne correspond pas.',
            'boolean' => 'Le champ :attribute doit être vrai ou faux.',
            'in' => 'La valeur de :attribute n’est pas autorisée.',
            'array' => 'Le champ :attribute doit être une liste.',
            'after' => 'Le champ :attribute doit être postérieur à :date.',
            'distinct' => 'Les valeurs de :attribute doivent être uniques.',
            'mimes' => 'Le fichier :attribute doit être au format :values.',
            'password.letters' => 'Le mot de passe doit contenir au moins une lettre.',
            'password.numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nom' => 'nom',
            'prenom' => 'prénom',
            'email' => 'adresse email',
            'password' => 'mot de passe',
            'matricule' => 'matricule',
            'date_naissance' => 'date de naissance',
            'telephone' => 'téléphone',
            'specialite' => 'spécialité',
            'role' => 'rôle',
            'code' => 'code',
            'description' => 'description',
            'coefficient' => 'coefficient',
            'filiere_id' => 'filière',
            'semestre_id' => 'semestre',
            'annee_universitaire_id' => 'année universitaire',
            'module_id' => 'module',
            'enseignant_id' => 'enseignant',
            'affectation_id' => 'affectation',
            'date_examen' => 'date de l’examen',
            'heure_debut' => 'heure de début',
            'duree' => 'durée',
            'salle' => 'salle',
            'type' => 'type',
            'session' => 'session',
            'statut' => 'statut',
            'valeur' => 'note',
            'absence' => 'absence',
            'commentaire' => 'commentaire',
            'date_deliberation' => 'date de délibération',
            'decision_finale' => 'décision finale',
            'justification' => 'justification',
            'notes' => 'notes',
            'token' => 'lien de réinitialisation',
        ];
    }

    protected function estCreation(): bool
    {
        return $this->isMethod('post');
    }

    /**
     * Mot de passe d'un compte géré par l'administrateur : obligatoire à la
     * création (aucun mot de passe par défaut partagé), facultatif en modification.
     */
    protected function regleMotDePasse(): array
    {
        return [
            $this->estCreation() ? 'required' : 'nullable',
            'string',
            Password::min(8)->letters()->numbers(),
        ];
    }

    /**
     * Règle d'unicité qui ignore l'enregistrement courant lors d'une mise à jour.
     *
     * Les routes `apiResource` nomment leurs paramètres `{etudiant}`, `{filiere}`,
     * etc. Il ne faut donc pas supposer que le paramètre s'appelle `id`.
     */
    protected function uniqueOuIgnore(
        string $table,
        string $column,
        int|string|null $ignorer = null,
        string $colonneIdentifiant = 'id'
    ): string {
        $rule = 'unique:'.$table.','.$column;

        if ($this->estCreation()) {
            return $rule;
        }

        $ignorer ??= $this->identifiantRoute();

        if ($ignorer !== null) {
            $rule .= ','.$ignorer.','.$colonneIdentifiant;
        }

        return $rule;
    }

    /** Identifiant de la ressource ciblée par la route, quel que soit son nom. */
    protected function identifiantRoute(): int|string|null
    {
        $route = $this->route();

        if ($route && method_exists($route, 'parameters')) {
            foreach ($route->parameters() as $valeur) {
                if ($valeur instanceof \Illuminate\Database\Eloquent\Model) {
                    return $valeur->getKey();
                }
                if (is_scalar($valeur)) {
                    return $valeur;
                }
            }
        }

        return $this->route('id');
    }
}
