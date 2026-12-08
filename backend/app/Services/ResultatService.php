<?php

namespace App\Services;

use App\Models\AnneeUniversitaire;
use App\Models\Deliberation;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Inscription;
use App\Models\Note;
use App\Models\Semestre;
use App\Models\SessionDeliberation;

class ResultatService
{
    public function __construct(protected CalculMoyenneService $calcul) {}

    /** Données complètes d'un étudiant pour un semestre donné. */
    public function calculerDonneesEtudiant(
        Etudiant $etudiant,
        Filiere $filiere,
        Semestre $semestre,
        AnneeUniversitaire $annee
    ): array {
        $modules = $this->calcul->moyennesModules($etudiant, $filiere, $semestre, $annee);
        $moyenneBrute = $this->calcul->moyenneSemestre($etudiant, $filiere, $semestre, $annee);
        $moyenne = $this->calcul->arrondir($moyenneBrute);
        $decision = $this->calcul->decisionProposee(
            $moyenneBrute,
            $modules,
            $this->calcul->aPasseRattrapage($etudiant, $filiere, $semestre, $annee)
        );

        return [
            'etudiant_id' => $etudiant->id,
            'matricule' => $etudiant->matricule,
            'nom' => $etudiant->user?->nom ?? '',
            'prenom' => $etudiant->user?->prenom ?? '',
            'filiere' => $filiere->nom,
            'semestre' => $semestre->nom,
            'annee_universitaire' => $annee->libelle,
            'modules' => $modules,
            'module_valides' => collect($modules)->filter(
                fn ($m) => $m['complet'] && $m['moyenne_brute'] >= 10
            )->count(),
            'moyenne_generale' => $moyenne,
            'moyenne_brute' => $moyenneBrute,
            'mention' => $this->calcul->mention($moyenneBrute, $decision),
            'decision_proposee' => $decision,
            'complet' => $moyenneBrute !== null,
        ];
    }

    /**
     * Résultat visible par l'étudiant : uniquement après publication.
     * Le jury et l'administrateur peuvent consulter les brouillons.
     */
    public function resultatPourEtudiant(Etudiant $etudiant): array
    {
        $inscription = $etudiant->inscriptions()
            ->with(['filiere', 'semestre', 'anneeUniversitaire'])
            ->latest('id')
            ->first();

        if (! $inscription) {
            return ['disponible' => false, 'message' => 'Aucune inscription trouvée.'];
        }

        $session = SessionDeliberation::where('filiere_id', $inscription->filiere_id)
            ->where('semestre_id', $inscription->semestre_id)
            ->where('annee_universitaire_id', $inscription->annee_universitaire_id)
            ->whereNotNull('published_at')
            ->latest('published_at')
            ->first();

        if (! $session) {
            return [
                'disponible' => false,
                'message' => 'Les résultats ne sont pas encore publiés pour votre semestre.',
                'inscription' => [
                    'filiere' => $inscription->filiere->nom,
                    'semestre' => $inscription->semestre->nom,
                    'annee_universitaire' => $inscription->anneeUniversitaire->libelle,
                ],
            ];
        }

        $deliberation = $session->deliberations()->where('etudiant_id', $etudiant->id)->first();
        $snapshot = $deliberation?->resultat_snapshot;

        // Un résultat publié est un historique figé : on lit le snapshot enregistré
        // à la préparation/publication et jamais un recalcul des notes actuelles.
        $donnees = $snapshot !== null
            ? $this->donneesDepuisSnapshot($etudiant, $inscription, $deliberation, $snapshot)
            : $this->calculerDonneesEtudiant(
                $etudiant,
                $inscription->filiere,
                $inscription->semestre,
                $inscription->anneeUniversitaire
            );

        $decisionFinale = $snapshot['decision_publiee']
            ?? $snapshot['decision_finale']
            ?? $deliberation?->decision_finale;

        return [
            'disponible' => true,
            'published_at' => $session->published_at?->toIso8601String(),
            'inscription' => [
                'filiere' => $inscription->filiere->nom,
                'semestre' => $inscription->semestre->nom,
                'annee_universitaire' => $inscription->anneeUniversitaire->libelle,
            ],
            'donnees' => $donnees,
            'decision_finale' => $decisionFinale,
            'mention' => $snapshot['mention'] ?? $donnees['mention'],
            'observation' => $deliberation?->observation,
        ];
    }

    /**
     * Reconstruit les données visibles à partir du snapshot figé, en y ajoutant
     * uniquement les informations d'identité et d'inscription (non calculées).
     */
    private function donneesDepuisSnapshot(
        Etudiant $etudiant,
        Inscription $inscription,
        ?Deliberation $deliberation,
        array $snapshot
    ): array {
        $modules = $snapshot['modules'] ?? [];
        $moyenneGenerale = $snapshot['moyenne_generale'] ?? null;

        return [
            'etudiant_id' => $etudiant->id,
            'matricule' => $etudiant->matricule,
            'nom' => $etudiant->user?->nom ?? '',
            'prenom' => $etudiant->user?->prenom ?? '',
            'filiere' => $inscription->filiere->nom,
            'semestre' => $inscription->semestre->nom,
            'annee_universitaire' => $inscription->anneeUniversitaire->libelle,
            'modules' => $modules,
            'module_valides' => collect($modules)->filter(function ($module) {
                $moyenne = $module['moyenne_brute'] ?? $module['moyenne'] ?? null;

                return ($module['complet'] ?? false) && $moyenne !== null && $moyenne >= 10;
            })->count(),
            'moyenne_generale' => $moyenneGenerale,
            'moyenne_brute' => $deliberation?->moyenne_generale,
            // Mention selon la décision finale du jury (qui peut différer de la proposition).
            'mention' => $deliberation?->decision_finale
                ? $this->calcul->mention($deliberation->moyenne_generale, $deliberation->decision_finale)
                : ($snapshot['mention'] ?? $this->calcul->mention($deliberation?->moyenne_generale)),
            'decision_proposee' => $snapshot['decision_proposee'] ?? $deliberation?->decision_proposee,
            'complet' => $moyenneGenerale !== null,
        ];
    }

    /**
     * Recalcule les sessions non publiées concernées après une modification
     * de note validée. Appelé par le contrôleur des notes dans une transaction.
     */
    public function recalculerApresNote(Note $note, ?DeliberationService $deliberations = null): void
    {
        $this->recalculerApresNotes([$note], $deliberations);
    }

    /**
     * Version en lot : chaque session concernée n'est recalculée qu'une fois,
     * quel que soit le nombre de notes modifiées (au lieu d'une fois par note).
     */
    public function recalculerApresNotes(iterable $notes, ?DeliberationService $deliberations = null): void
    {
        if (! $deliberations) {
            return;
        }

        $etudiantIds = collect($notes)->pluck('etudiant_id')->unique()->values();
        if ($etudiantIds->isEmpty()) {
            return;
        }

        $inscriptions = Inscription::whereIn('etudiant_id', $etudiantIds)
            ->get(['filiere_id', 'semestre_id', 'annee_universitaire_id'])
            ->unique(fn ($i) => $i->filiere_id.'-'.$i->semestre_id.'-'.$i->annee_universitaire_id);

        $sessions = collect();
        foreach ($inscriptions as $inscription) {
            SessionDeliberation::where('filiere_id', $inscription->filiere_id)
                ->where('semestre_id', $inscription->semestre_id)
                ->where('annee_universitaire_id', $inscription->annee_universitaire_id)
                ->whereNull('published_at')
                ->get()
                ->each(fn ($session) => $sessions->put($session->id, $session));
        }

        foreach ($sessions as $session) {
            $deliberations->preparerSession($session);
        }
    }
}
