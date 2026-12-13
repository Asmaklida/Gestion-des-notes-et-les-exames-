<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reclamation extends Model
{
    protected $fillable = [
        'etudiant_id', 'note_id', 'motif', 'statut', 'reponse',
        'ancienne_valeur', 'ancienne_absence', 'nouvelle_valeur',
        'rectification', 'traitee_par', 'traitee_at',
    ];

    protected $casts = [
        'ancienne_absence' => 'boolean',
        'rectification' => 'array',
        'traitee_at' => 'datetime',
    ];

    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    public function traiteePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traitee_par');
    }
}
