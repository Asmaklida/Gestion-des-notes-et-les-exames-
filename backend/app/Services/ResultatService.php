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
use Illuminate\Support\Collection;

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

        // Compensation (RG 10) : un semestre non validé seul l'est quand même si
        // la moyenne avec le semestre apparié de la même année atteint 10.
        $compensation = null;
        if (in_array($decision, ['rattrapage', 'ajourne'], true)) {
            $apparie = $this->resultatSemestreApparie($etudiant, $filiere, $semestre, $annee);
            if ($apparie && $this->calcul->compensationPossible($moyenneBrute, $modules, $apparie['moyenne'], $apparie['modules'])) {
                $decision = 'admis';
                $compensation = [
                    'semestre' => $apparie['semestre'],
                    'moyenne_semestre' => $this->calcul->arrondir($apparie['moyenne']),
                    'moyenne_annuelle' => $this->calcul->arrondir($this->calcul->moyenneAnnuelle($moyenneBrute, $apparie['moyenne'])),
                ];
            }
        }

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
            'compensation' => $compensation,
            'complet' => $moyenneBrute !== null,
        ];
    }

    /**
     * Résultat du semestre apparié (même filière, même année) : la délibération
     * enregistrée en priorité (figée si publiée), sinon un calcul à partir des notes.
     *
     * @return array{semestre: string, moyenne: float, modules: array}|null
     */
    private function resultatSemestreApparie(Etudiant $etudiant, Filiere $filiere, Semestre $semestre, AnneeUniversitaire $annee): ?array
    {
        $apparie = Semestre::where('numero', $this->calcul->numeroSemestreApparie((int) $semestre->numero))->first();
        if (! $apparie) {
            return null;
        }

        $inscrit = Inscription::where('etudiant_id', $etudiant->id)
            ->where('filiere_id', $filiere->id)
            ->where('semestre_id', $apparie->id)
            ->where('annee_universitaire_id', $annee->id)
            ->exists();
        if (! $inscrit) {
            return null;
        }

        $deliberation = Deliberation::where('etudiant_id', $etudiant->id)
            ->whereHas('session', fn ($q) => $q->where('filiere_id', $filiere->id)
                ->where('semestre_id', $apparie->id)
                ->where('annee_universitaire_id', $annee->id))
            ->latest('id')
            ->first();

        if ($deliberation?->moyenne_generale !== null) {
            return [
                'semestre' => $apparie->nom,
                'moyenne' => (float) $deliberation->moyenne_generale,
                'modules' => $deliberation->resultat_snapshot['modules'] ?? [],
            ];
        }

        $moyenne = $this->calcul->moyenneSemestre($etudiant, $filiere, $apparie, $annee);

        return $moyenne === null ? null : [
            'semestre' => $apparie->nom,
            'moyenne' => $moyenne,
            'modules' => $this->calcul->moyennesModules($etudiant, $filiere, $apparie, $annee),
        ];
    }

    /**
     * Résultat visible par l'étudiant : uniquement après publication.
     * Sans $sessionId, c'est le semestre de l'inscription la plus récente ;
     * avec, l'un de ses semestres publiés (historique).
     */
    public function resultatPourEtudiant(Etudiant $etudiant, ?int $sessionId = null): array
    {
        $historique = $this->sessionsPubliees($etudiant);
        $resume = $this->resumeHistorique($historique);
        $bilans = $this->bilansAnnuels($etudiant, $historique);

        if ($sessionId !== null) {
            $session = $historique->firstWhere('id', $sessionId);
            if (! $session) {
                return [
                    'disponible' => false,
                    'message' => 'Ce résultat n’existe pas ou n’est pas encore publié.',
                    'historique' => $resume,
                    'bilans_annuels' => $bilans,
                ];
            }
        } else {
            $inscription = $etudiant->inscriptions()
                ->with(['filiere', 'semestre', 'anneeUniversitaire'])
                ->latest('id')
                ->first();

            if (! $inscription) {
                return ['disponible' => false, 'message' => 'Aucune inscription trouvée.', 'historique' => $resume, 'bilans_annuels' => $bilans];
            }

            $session = SessionDeliberation::with(['filiere', 'semestre', 'anneeUniversitaire'])
                ->where('filiere_id', $inscription->filiere_id)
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
                    'historique' => $resume,
                    'bilans_annuels' => $bilans,
                ];
            }
        }

        $deliberation = $session->deliberations()->where('etudiant_id', $etudiant->id)->first();
        $snapshot = $deliberation?->resultat_snapshot;

        // Un résultat publié est un historique figé : on lit le snapshot enregistré
        // à la préparation/publication et jamais un recalcul des notes actuelles.
        $donnees = $snapshot !== null
            ? $this->donneesDepuisSnapshot($etudiant, $session, $deliberation, $snapshot)
            : $this->calculerDonneesEtudiant($etudiant, $session->filiere, $session->semestre, $session->anneeUniversitaire);

        $decisionFinale = $snapshot['decision_publiee']
            ?? $snapshot['decision_finale']
            ?? $deliberation?->decision_finale;

        return [
            'disponible' => true,
            'session_id' => $session->id,
            'published_at' => $session->published_at?->toIso8601String(),
            'inscription' => [
                'filiere' => $session->filiere->nom,
                'semestre' => $session->semestre->nom,
                'annee_universitaire' => $session->anneeUniversitaire->libelle,
            ],
            'donnees' => $donnees,
            'decision_finale' => $decisionFinale,
            'mention' => $snapshot['mention'] ?? $donnees['mention'],
            'observation' => $deliberation?->observation,
            // Rectifications après réclamation acceptée (résultat publié recalculé).
            'rectifications' => $snapshot['rectifications'] ?? [],
            'compensation' => $donnees['compensation'] ?? null,
            'annuel' => $this->resultatAnnuel($etudiant, $session, $historique),
            'historique' => $resume,
            'bilans_annuels' => $bilans,
        ];
    }

    /** Sessions publiées où l'étudiant a été délibéré, de la plus ancienne à la plus récente. */
    private function sessionsPubliees(Etudiant $etudiant): Collection
    {
        return SessionDeliberation::with([
            'filiere', 'semestre', 'anneeUniversitaire',
            'deliberations' => fn ($q) => $q->where('etudiant_id', $etudiant->id),
        ])
            ->whereNotNull('published_at')
            ->whereHas('deliberations', fn ($q) => $q->where('etudiant_id', $etudiant->id))
            ->get()
            ->sortBy(fn ($s) => sprintf('%s-%02d', $s->anneeUniversitaire->libelle, $s->semestre->numero))
            ->values();
    }

    /** Liste courte des semestres publiés, pour le sélecteur de l'historique. */
    private function resumeHistorique(Collection $sessions): array
    {
        return $sessions->map(function (SessionDeliberation $session) {
            $deliberation = $session->deliberations->first();
            $snapshot = $deliberation?->resultat_snapshot ?? [];

            return [
                'session_id' => $session->id,
                'filiere' => $session->filiere->nom,
                'semestre' => $session->semestre->nom,
                'annee_universitaire' => $session->anneeUniversitaire->libelle,
                'published_at' => $session->published_at?->toIso8601String(),
                'moyenne_generale' => $this->calcul->arrondir($deliberation?->moyenne_generale),
                'decision_finale' => $snapshot['decision_publiee'] ?? $deliberation?->decision_finale,
                'compensation' => ! empty($snapshot['compensation']),
            ];
        })->all();
    }

    /**
     * Résultat de l'année quand les deux semestres appariés sont publiés :
     * moyenne annuelle et mode de validation (normale, compensation ou décision du jury).
     */
    /** Résultat de chaque année dont les deux semestres sont publiés (frise « Mon parcours »). */
    private function bilansAnnuels(Etudiant $etudiant, Collection $historique): array
    {
        return $historique
            ->groupBy(fn ($s) => $s->filiere_id.'-'.$s->annee_universitaire_id)
            ->map(fn ($sessions) => $this->resultatAnnuel($etudiant, $sessions->first(), $historique))
            ->filter()
            ->values()
            ->all();
    }

    private function resultatAnnuel(Etudiant $etudiant, SessionDeliberation $session, Collection $historique): ?array
    {
        $numeroApparie = $this->calcul->numeroSemestreApparie((int) $session->semestre->numero);
        $apparie = $historique->first(fn ($s) => $s->filiere_id == $session->filiere_id
            && $s->annee_universitaire_id == $session->annee_universitaire_id
            && (int) $s->semestre->numero === $numeroApparie);

        $sessionCourante = $historique->firstWhere('id', $session->id);
        if (! $apparie || ! $sessionCourante) {
            return null;
        }

        $semestres = collect([$sessionCourante, $apparie])
            ->sortBy(fn ($s) => $s->semestre->numero)
            ->map(function (SessionDeliberation $s) {
                $deliberation = $s->deliberations->first();
                $snapshot = $deliberation?->resultat_snapshot ?? [];

                return [
                    'semestre' => $s->semestre->nom,
                    'moyenne_brute' => $deliberation?->moyenne_generale,
                    'moyenne' => $this->calcul->arrondir($deliberation?->moyenne_generale),
                    'modules' => $snapshot['modules'] ?? [],
                    'decision_finale' => $snapshot['decision_publiee'] ?? $deliberation?->decision_finale,
                ];
            })->values();

        [$premier, $second] = [$semestres[0], $semestres[1]];
        if ($premier['moyenne_brute'] === null || $second['moyenne_brute'] === null) {
            return null;
        }

        $mode = match (true) {
            $this->calcul->semestreValideSeul($premier['moyenne_brute'], $premier['modules'])
                && $this->calcul->semestreValideSeul($second['moyenne_brute'], $second['modules']) => 'normale',
            $this->calcul->compensationPossible($premier['moyenne_brute'], $premier['modules'], $second['moyenne_brute'], $second['modules']) => 'compensation',
            $premier['decision_finale'] === 'admis' && $second['decision_finale'] === 'admis' => 'jury',
            default => null,
        };

        return [
            'annee_universitaire' => $session->anneeUniversitaire->libelle,
            'moyenne_annuelle' => $this->calcul->arrondir($this->calcul->moyenneAnnuelle($premier['moyenne_brute'], $second['moyenne_brute'])),
            'valide' => $mode !== null,
            'mode' => $mode,
            'semestres' => $semestres->map(fn ($s) => [
                'semestre' => $s['semestre'],
                'moyenne' => $s['moyenne'],
                'decision_finale' => $s['decision_finale'],
            ])->all(),
        ];
    }

    /**
     * Reconstruit les données visibles à partir du snapshot figé, en y ajoutant
     * uniquement les informations d'identité et de session (non calculées).
     */
    private function donneesDepuisSnapshot(
        Etudiant $etudiant,
        SessionDeliberation $session,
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
            'filiere' => $session->filiere->nom,
            'semestre' => $session->semestre->nom,
            'annee_universitaire' => $session->anneeUniversitaire->libelle,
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
            'compensation' => $snapshot['compensation'] ?? null,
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
