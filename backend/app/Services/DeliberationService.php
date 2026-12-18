<?php

namespace App\Services;

use App\Models\Deliberation;
use App\Models\Etudiant;
use App\Models\SessionDeliberation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliberationService
{
    public function __construct(
        protected CalculMoyenneService $calcul,
        protected ResultatService $resultats,
        protected NotificationService $notifications
    ) {}

    /**
     * Prépare (ou recalcule) les délibérations d'une session.
     * Les décisions déjà validées ou publiées ne sont jamais écrasées.
     */
    public function preparerSession(SessionDeliberation $session): int
    {
        // Une session publiée est un historique figé : même un recalcul est refusé.
        $this->assertSessionModifiable($session);

        $etudiants = Etudiant::whereHas('inscriptions', function ($query) use ($session) {
            $query->where('filiere_id', $session->filiere_id)
                  ->where('semestre_id', $session->semestre_id)
                  ->where('annee_universitaire_id', $session->annee_universitaire_id);
        })->with('user')->get();

        $count = 0;

        DB::transaction(function () use ($session, $etudiants, &$count) {
            foreach ($etudiants as $etudiant) {
                $deliberation = Deliberation::where('session_deliberation_id', $session->id)
                    ->where('etudiant_id', $etudiant->id)
                    ->first();

                // Les résultats publiés sont figés pour l'historique.
                if ($deliberation?->session?->est_publiee) {
                    continue;
                }

                $donnees = $this->resultats->calculerDonneesEtudiant(
                    $etudiant,
                    $session->filiere,
                    $session->semestre,
                    $session->anneeUniversitaire
                );

                $snapshot = [
                    'moyenne_generale' => $donnees['moyenne_generale'],
                    'mention' => $donnees['mention'],
                    'modules' => $donnees['modules'],
                    'decision_proposee' => $donnees['decision_proposee'],
                    'compensation' => $donnees['compensation'],
                    'calcule_le' => now()->toIso8601String(),
                ];

                if ($deliberation?->est_validee) {
                    // Une décision validée reste en place jusqu'à une réouverture explicite.
                    $deliberation->update(['resultat_snapshot' => $snapshot]);
                    continue;
                }

                // Une décision changée et justifiée par le jury survit au recalcul
                // (sauf si le résultat redevient incomplet).
                $modifieeParLeJury = $deliberation?->observation === 'Décision modifiée par le jury'
                    && $donnees['decision_proposee'] !== 'incomplet';

                Deliberation::updateOrCreate(
                    [
                        'session_deliberation_id' => $session->id,
                        'etudiant_id' => $etudiant->id,
                    ],
                    [
                        'moyenne_generale' => $donnees['moyenne_brute'],
                        'decision_proposee' => $donnees['decision_proposee'],
                        'decision_finale' => match (true) {
                            $donnees['decision_proposee'] === 'incomplet' => null,
                            $modifieeParLeJury => $deliberation->decision_finale,
                            default => $donnees['decision_proposee'],
                        },
                        'resultat_snapshot' => $snapshot,
                    ]
                );

                $count++;
            }

            if ($session->statut === 'brouillon') {
                $session->update(['statut' => 'en_cours']);
            }
        });

        return $count;
    }

    /** Modification d'une décision : justification obligatoire si écart. */
    public function modifierDecision(
        Deliberation $deliberation,
        string $decisionFinale,
        ?string $justification,
        User $utilisateur
    ): Deliberation {
        $this->assertModifiable($deliberation);

        if ($decisionFinale === $deliberation->decision_proposee && ! $justification) {
            // Pas d'écart : on conserve la décision proposée sans justification.
            $deliberation->update(['decision_finale' => $decisionFinale, 'observation' => null]);
            return $deliberation->refresh();
        }

        if (! trim((string) $justification)) {
            throw ValidationException::withMessages([
                'justification' => 'Une justification est obligatoire pour modifier la décision proposée.',
            ]);
        }

        $deliberation->update([
            'decision_finale' => $decisionFinale,
            'justification' => trim($justification),
            'observation' => 'Décision modifiée par le jury',
        ]);

        return $deliberation->refresh();
    }

    /** Validation individuelle d'une décision. */
    public function valider(Deliberation $deliberation, User $utilisateur): Deliberation
    {
        $this->assertModifiable($deliberation);

        if ($deliberation->decision_proposee === 'incomplet' || $deliberation->moyenne_generale === null) {
            throw ValidationException::withMessages([
                'decision' => 'Impossible de valider un résultat incomplet : il manque des notes validées.',
            ]);
        }

        if (! $deliberation->decision_finale) {
            throw ValidationException::withMessages([
                'decision' => 'Une décision finale doit être renseignée avant la validation.',
            ]);
        }

        if ($deliberation->decision_finale !== $deliberation->decision_proposee
            && ! trim((string) $deliberation->justification)) {
            throw ValidationException::withMessages([
                'justification' => 'Une justification est obligatoire pour valider une décision modifiée.',
            ]);
        }

        $snapshot = $deliberation->resultat_snapshot ?? [];
        $snapshot['decision_finale'] = $deliberation->decision_finale;
        $snapshot['justification'] = $deliberation->justification;
        $snapshot['valide_par'] = $utilisateur->nom_complet;
        $snapshot['valide_le'] = now()->toIso8601String();

        $deliberation->update([
            'validated_by' => $utilisateur->id,
            'validated_at' => now(),
            'resultat_snapshot' => $snapshot,
        ]);

        return $deliberation->refresh();
    }

    /** Validation en lot des décisions éligibles d'une session. */
    public function validerTous(SessionDeliberation $session, User $utilisateur): int
    {
        $this->assertSessionModifiable($session);
        $count = 0;

        DB::transaction(function () use ($session, $utilisateur, &$count) {
            foreach ($session->deliberations()->get() as $deliberation) {
                if ($deliberation->est_validee || $deliberation->decision_proposee === 'incomplet') {
                    continue;
                }
                $this->valider($deliberation, $utilisateur);
                $count++;
            }
            $session->update(['statut' => 'valide']);
        });

        return $count;
    }

    /** Publication : toutes les décisions doivent être validées. */
    public function publier(SessionDeliberation $session, User $utilisateur): SessionDeliberation
    {
        $this->assertSessionModifiable($session);

        $nonValidees = $session->deliberations()->whereNull('validated_at')->count();
        if ($nonValidees > 0) {
            throw ValidationException::withMessages([
                'publication' => $nonValidees.' décision(s) ne sont pas encore validées. La publication est impossible.',
            ]);
        }

        DB::transaction(function () use ($session, $utilisateur) {
            foreach ($session->deliberations()->get() as $deliberation) {
                $snapshot = $deliberation->resultat_snapshot ?? [];
                $snapshot['publie_le'] = now()->toIso8601String();
                $snapshot['decision_publiee'] = $deliberation->decision_finale;
                $deliberation->update(['resultat_snapshot' => $snapshot]);
            }

            $session->update([
                'statut' => 'publie',
                'published_at' => now(),
                'publie_par' => $utilisateur->id,
            ]);
        });

        // Après validation de la transaction : les étudiants sont prévenus.
        $this->notifications->resultatsPublies($session);

        return $session->refresh();
    }

    /** Réouverture administrative d'une décision validée (jamais publiée). */
    public function rouvrir(Deliberation $deliberation): Deliberation
    {
        if ($deliberation->session->est_publiee) {
            throw ValidationException::withMessages([
                'decision' => 'Les résultats publiés ne peuvent pas être rouverts.',
            ]);
        }

        $deliberation->update(['validated_at' => null, 'validated_by' => null]);

        // La session n'est plus entièrement validée : elle repasse « en cours ».
        if ($deliberation->session->statut === 'valide') {
            $deliberation->session->update(['statut' => 'en_cours']);
        }

        return $deliberation->refresh();
    }

    private function assertModifiable(Deliberation $deliberation): void
    {
        if ($deliberation->session->est_publiee) {
            throw ValidationException::withMessages([
                'decision' => 'Les résultats publiés sont figés et ne peuvent plus être modifiés.',
            ]);
        }
    }

    private function assertSessionModifiable(SessionDeliberation $session): void
    {
        if ($session->est_publiee) {
            throw ValidationException::withMessages([
                'session' => 'Cette session est déjà publiée ; ses résultats sont figés.',
            ]);
        }
    }
}
