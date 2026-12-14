<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Examen extends Model
{
    use HasFactory;

    protected $fillable = [
        'affectation_id', 'date_examen', 'heure_debut', 'duree', 'salle',
        'type', 'session', 'coefficient', 'statut', 'rappel_envoye_at',
    ];

    protected $casts = [
        'date_examen' => 'date',
        'coefficient' => 'float',
        'rappel_envoye_at' => 'datetime',
    ];

    public function affectation(): BelongsTo
    {
        return $this->belongsTo(Affectation::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    public function getModuleAttribute(): ?Module
    {
        return $this->affectation?->module;
    }

    public function getEstRattrapageAttribute(): bool
    {
        return $this->session === 'rattrapage';
    }
}
