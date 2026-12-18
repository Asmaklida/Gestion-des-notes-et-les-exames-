<?php

namespace App\Http\Requests;

class NoteUpdateRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'valeur' => ['nullable', 'numeric', 'between:0,20'],
            'absence' => ['sometimes', 'boolean'],
            'commentaire' => ['nullable', 'string', 'max:1000'],
            'motif' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'valeur.between' => 'La note doit être comprise entre 0 et 20.',
            'valeur.numeric' => 'La note doit être un nombre entre 0 et 20.',
        ]);
    }
}
