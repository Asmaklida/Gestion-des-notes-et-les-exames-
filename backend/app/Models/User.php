<?php

namespace App\Models;

use App\Notifications\ReinitialisationMotDePasse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'nom', 'prenom', 'email', 'password', 'role', 'is_active',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    /** E-mail « mot de passe oublié » en français, avec un lien vers le frontend. */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify((new ReinitialisationMotDePasse($token))->locale('fr'));
    }

    public function getNomCompletAttribute(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    public function est(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function estAdministrateur(): bool
    {
        return $this->est('administrateur');
    }

    public function estEnseignant(): bool
    {
        return $this->est('enseignant');
    }

    public function estJury(): bool
    {
        return $this->est('jury');
    }

    public function estEtudiant(): bool
    {
        return $this->est('etudiant');
    }

    public function etudiant(): HasOne
    {
        return $this->hasOne(Etudiant::class);
    }

    public function enseignant(): HasOne
    {
        return $this->hasOne(Enseignant::class);
    }

    public function sessionsJury(): BelongsToMany
    {
        return $this->belongsToMany(
            SessionDeliberation::class,
            'membres_jury',
            'user_id',
            'session_deliberation_id'
        )->withTimestamps();
    }
}
