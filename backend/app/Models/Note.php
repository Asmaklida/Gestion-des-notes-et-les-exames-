<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Note extends Model
{
    use HasFactory;

    protected $fillable = [
        'etudiant_id', 'examen_id', 'valeur', 'absence', 'commentaire',
        'statut', 'validated_at', 'validated_by', 'saisie_par',
    ];

    protected $casts = [
        'valeur' => 'float',
        'absence' => 'boolean',
        'validated_at' => 'datetime',
    ];

    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
    }

    public function reclamation(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Reclamation::class);
    }

    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function getEstValideeAttribute(): bool
    {
        return $this->statut === 'valide';
    }
}
