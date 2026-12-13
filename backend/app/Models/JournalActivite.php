<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Une entrée du journal d'activité. En ajout seul : ni modification ni suppression. */
class JournalActivite extends Model
{
    public const UPDATED_AT = null;

    /** Actions tracées, par catégorie, avec leur libellé. */
    public const ACTIONS = [
        'notes.brouillon' => ['notes', 'Notes enregistrées en brouillon'],
        'notes.validees' => ['notes', 'Notes validées'],
        'note.modifiee' => ['notes', 'Note modifiée'],
        'note.supprimee' => ['notes', 'Note supprimée'],
        'decision.modifiee' => ['deliberations', 'Décision modifiée'],
        'decision.validee' => ['deliberations', 'Décision validée'],
        'decision.rouverte' => ['deliberations', 'Décision rouverte'],
        'session.preparee' => ['deliberations', 'Session préparée'],
        'session.validee' => ['deliberations', 'Décisions validées en lot'],
        'session.publiee' => ['deliberations', 'Résultats publiés'],
        'resultat.rectifie' => ['deliberations', 'Résultat rectifié après réclamation'],
        'reclamation.deposee' => ['reclamations', 'Réclamation déposée'],
        'reclamation.acceptee' => ['reclamations', 'Réclamation acceptée'],
        'reclamation.rejetee' => ['reclamations', 'Réclamation rejetée'],
        'compte.active' => ['comptes', 'Compte activé'],
        'compte.desactive' => ['comptes', 'Compte désactivé'],
    ];

    protected $table = 'journal_activites';

    protected $fillable = [
        'user_id', 'auteur', 'role', 'categorie', 'action', 'description',
        'sujet_type', 'sujet_id', 'details', 'ip',
    ];

    protected $casts = [
        'details' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Le journal d’activité ne se modifie pas.'));
        static::deleting(fn () => throw new LogicException('Le journal d’activité ne se supprime pas.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
