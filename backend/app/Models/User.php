<?php

namespace App\Models;

use App\Notifications\ReinitialisationMotDePasse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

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

    protected static function booted(): void
    {
        // Un mot de passe changé (profil, administrateur, « mot de passe oublié »)
        // ou un compte désactivé ferme toutes les sessions ouvertes : celui qui
        // aurait utilisé un mot de passe divulgué est déconnecté. Seule la session
        // de l'utilisateur qui change lui-même son mot de passe est conservée.
        static::updated(function (User $user) {
            $desactive = $user->wasChanged('is_active') && ! $user->is_active;
            if (! $user->wasChanged('password') && ! $desactive) {
                return;
            }

            $jetons = $user->tokens();
            $courant = request()->user()?->is($user) ? request()->user()->currentAccessToken() : null;
            if (! $desactive && $courant instanceof PersonalAccessToken) {
                $jetons->whereKeyNot($courant->getKey());
            }
            $jetons->delete();
        });

        // Compte supprimé : sa photo de profil ne reste pas sur le disque.
        static::deleted(function (User $user) {
            if ($user->photo) {
                Storage::disk('public')->delete($user->photo);
            }
        });
    }

    /** Adresse publique de la photo de profil, ou null (l'interface affiche les initiales). */
    public function getPhotoUrlAttribute(): ?string
    {
        // asset() reprend l'adresse de la requête : correcte même si le port
        // de développement diffère d'APP_URL.
        return $this->photo ? asset('storage/'.$this->photo) : null;
    }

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
