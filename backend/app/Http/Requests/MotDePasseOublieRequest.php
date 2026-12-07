<?php

namespace App\Http\Requests;

class MotDePasseOublieRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
        ];
    }
}
