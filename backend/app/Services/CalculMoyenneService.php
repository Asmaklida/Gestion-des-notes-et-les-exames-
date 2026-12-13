<?php

namespace App\Services;

use App\Models\AnneeUniversitaire;
use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Semestre;

/**
 * Calculs académiques officiels.
 *
 * Règle importante : une note absente n'est jamais transformée en zéro.
 * Tant qu'il manque une note validée, la moyenne est null et l'interface
 * affiche « Résultat incomplet ».
 */
class CalculMoyenneService
{
    /** Moyenne pondérée des examens validés d'un module. */
    public function moyenneModule(Etudiant $etudiant, Module $module, AnneeUniversitaire $annee): ?float
    {
        $examens = Examen::whereHas('affectation', function ($query) use ($module, $annee) {
            $query->where('module_id', $module->id)
                  ->where('annee_universitaire_id', $annee->id);
        })->get();

        // Seuls les examens passés ou terminés sont exigés : un examen
        // programmé ne doit pas rendre le résultat incomplet.
        $examens = $examens->filter(function (Examen $examen) {
            return in_array($examen->statut, ['termine', 'archive'], true)
                || $examen->date_examen->lessThanOrEqualTo(now());
        })->values();

        if ($examens->isEmpty()) {
            return null;
        }

        $notes = $etudiant->notes()
            ->whereIn('examen_id', $examens->pluck('id'))
            ->get()
            ->keyBy('examen_id');

        $sommePonderee = 0.0;
        $sommeCoefficients = 0.0;

        // Chaque type d'examen est traité séparément : la session de rattrapage
        // se substitue à la session normale du même type, sans double comptage.
        foreach ($examens->groupBy('type') as $examensDuType) {
            $partie = $this->partieDuType($examensDuType, $notes);

            if ($partie === null) {
                return null; // Note manquante ou non validée : résultat incomplet.
            }
            if ($partie['valeur'] === null) {
                continue; // Rien à compter (ex. absence non comptée).
            }

            $sommePonderee += $partie['valeur'] * $partie['coefficient'];
            $sommeCoefficients += $partie['coefficient'];
        }

        return $sommeCoefficients > 0 ? $sommePonderee / $sommeCoefficients : null;
    }

    /**
     * Note retenue pour un type d'examen, selon la politique de rattrapage.
     *
     * Un étudiant n'a passé le rattrapage que si une note y est saisie pour lui :
     * ceux qui n'en ont pas gardent leur note normale (ils ne deviennent pas
     * « incomplets » parce qu'un rattrapage existe pour d'autres). Une absence
     * au rattrapage ne fait jamais baisser la note normale.
     *
     * @return array{valeur: ?float, coefficient: float}|null null = incomplet
     */
    private function partieDuType($examensDuType, $notes): ?array
    {
        $normales = $examensDuType->where('session', 'normale');
        $rattrapagesPasses = $examensDuType->where('session', 'rattrapage')
            ->filter(fn (Examen $examen) => $notes->has($examen->id));

        $normale = $this->moyenneExamens($normales, $notes);

        if ($rattrapagesPasses->isEmpty()) {
            return $normale;
        }

        $rattrapage = $this->moyenneExamens($rattrapagesPasses, $notes);
        if ($rattrapage === null) {
            return null; // Rattrapage saisi mais pas encore validé.
        }

        $valeurRattrapage = $rattrapage['valeur'];
        $estAbsentAuRattrapage = $rattrapagesPasses->every(fn (Examen $e) => $notes->get($e->id)->absence);

        if ($valeurRattrapage === null || $estAbsentAuRattrapage) {
            return $normale; // Absent au rattrapage : la note normale reste acquise.
        }

        $valeurNormale = $normale['valeur'] ?? null;
        $valeur = match (config('academique.rattrapage.politique', 'meilleure_note')) {
            'remplace' => $valeurRattrapage,
            default => max($valeurRattrapage, $valeurNormale ?? $valeurRattrapage),
        };

        // Le rattrapage garde le poids de l'épreuve normale qu'il remplace.
        $coefficient = $normales->isNotEmpty()
            ? (float) $normales->sum('coefficient')
            : $rattrapage['coefficient'];

        return ['valeur' => $valeur, 'coefficient' => $coefficient];
    }

    /**
     * Moyenne pondérée d'un ensemble d'examens.
     *
     * @return array{valeur: ?float, coefficient: float}|null null = une note manque ou n'est pas validée
     */
    private function moyenneExamens($examens, $notes): ?array
    {
        $somme = 0.0;
        $coefficients = 0.0;

        foreach ($examens as $examen) {
            $note = $notes->get($examen->id);

            if (! $note || $note->statut !== 'valide') {
                return null;
            }
            if ($note->absence && ! config('academique.notes.absence_compte_zero', true)) {
                continue;
            }

            $coefficient = (float) $examen->coefficient;
            $somme += ($note->absence ? 0.0 : (float) $note->valeur) * $coefficient;
            $coefficients += $coefficient;
        }

        return ['valeur' => $coefficients > 0 ? $somme / $coefficients : null, 'coefficient' => $coefficients];
    }

    /** Détail des moyennes de tous les modules d'un semestre. */
    public function moyennesModules(
        Etudiant $etudiant,
        Filiere $filiere,
        Semestre $semestre,
        AnneeUniversitaire $annee
    ): array {
        $modules = Module::where('filiere_id', $filiere->id)
            ->where('semestre_id', $semestre->id)
            ->orderBy('code')
            ->get();

        return $modules->map(function (Module $module) use ($etudiant, $annee) {
            $moyenne = $this->moyenneModule($etudiant, $module, $annee);

            return [
                'module_id' => $module->id,
                'code' => $module->code,
                'nom' => $module->nom,
                'coefficient' => (float) $module->coefficient,
                'moyenne' => $this->arrondir($moyenne),
                'moyenne_brute' => $moyenne,
                'complet' => $moyenne !== null,
            ];
        })->all();
    }

    /**
     * Moyenne générale pondérée par les coefficients des modules.
     * Retourne null si un seul module est incomplet.
     */
    public function moyenneSemestre(
        Etudiant $etudiant,
        Filiere $filiere,
        Semestre $semestre,
        AnneeUniversitaire $annee
    ): ?float {
        $modules = $this->moyennesModules($etudiant, $filiere, $semestre, $annee);

        if (empty($modules)) {
            return null;
        }

        $sommePonderee = 0.0;
        $sommeCoefficients = 0.0;

        foreach ($modules as $module) {
            if (! $module['complet']) {
                return null;
            }
            $sommePonderee += $module['moyenne_brute'] * $module['coefficient'];
            $sommeCoefficients += $module['coefficient'];
        }

        return $sommeCoefficients > 0 ? $sommePonderee / $sommeCoefficients : null;
    }

    /**
     * Mention selon la moyenne. Avec une décision connue, seule l'admission
     * donne droit à une mention (pas de « Bien » à côté de « Rattrapage »).
     */
    public function mention(?float $moyenne, ?string $decision = null): string
    {
        if ($decision !== null && $decision !== 'admis') {
            return 'Aucune mention';
        }
        if ($moyenne === null || $moyenne < config('academique.seuils.admis', 10)) {
            return 'Aucune mention';
        }

        foreach (config('academique.mentions', []) as $mention) {
            if ($moyenne >= $mention['minimum']) {
                return $mention['libelle'];
            }
        }

        return 'Aucune mention';
    }

    /**
     * Décision proposée par le système (le jury garde toujours le dernier mot).
     * Après un rattrapage déjà passé, il n'y a plus de seconde chance :
     * « rattrapage » devient « ajourné ».
     */
    public function decisionProposee(?float $moyenne, array $modules = [], bool $rattrapagePasse = false): string
    {
        $decision = $this->decisionSelonSeuils($moyenne, $modules);

        return $decision === 'rattrapage' && $rattrapagePasse ? 'ajourne' : $decision;
    }

    private function decisionSelonSeuils(?float $moyenne, array $modules): string
    {
        if ($moyenne === null) {
            return 'incomplet';
        }

        $seuilModule = (float) config('academique.seuils.module_obligatoire', 5);
        foreach ($modules as $module) {
            if ($module['complet'] && $module['moyenne_brute'] < $seuilModule) {
                // Un module essentiel échoué interdit l'admission automatique.
                return $moyenne >= config('academique.seuils.rattrapage', 8)
                    ? 'rattrapage'
                    : 'ajourne';
            }
        }

        if ($moyenne >= config('academique.seuils.admis', 10)) {
            return 'admis';
        }

        return $moyenne >= config('academique.seuils.rattrapage', 8) ? 'rattrapage' : 'ajourne';
    }

    /** Numéro du semestre apparié pour la compensation : S1↔S2, S3↔S4, S5↔S6. */
    public function numeroSemestreApparie(int $numero): int
    {
        return $numero % 2 === 1 ? $numero + 1 : $numero - 1;
    }

    /**
     * Un semestre est-il validé par lui-même : moyenne ≥ 10 et aucun module
     * sous la note éliminatoire ?
     */
    public function semestreValideSeul(?float $moyenne, array $modules): bool
    {
        return $moyenne !== null
            && $moyenne >= config('academique.seuils.admis', 10)
            && $this->modulesAuDessusDuSeuil($modules);
    }

    /**
     * Compensation entre deux semestres appariés d'une même année (CNPN Licence 2014, RG 10) :
     * la moyenne des deux semestres est ≥ 10 et aucun module n'est sous la note éliminatoire.
     */
    public function compensationPossible(?float $moyenneA, array $modulesA, ?float $moyenneB, array $modulesB): bool
    {
        if (! config('academique.compensation.active', true) || $moyenneA === null || $moyenneB === null) {
            return false;
        }

        return $this->modulesAuDessusDuSeuil($modulesA)
            && $this->modulesAuDessusDuSeuil($modulesB)
            && $this->moyenneAnnuelle($moyenneA, $moyenneB) >= config('academique.seuils.admis', 10);
    }

    /** Moyenne annuelle : moyenne des deux semestres appariés. */
    public function moyenneAnnuelle(float $moyenneA, float $moyenneB): float
    {
        return ($moyenneA + $moyenneB) / 2;
    }

    /** Tous les modules sont complets et au moins égaux à la note éliminatoire. */
    private function modulesAuDessusDuSeuil(array $modules): bool
    {
        $seuil = (float) config('academique.seuils.module_obligatoire', 5);

        foreach ($modules as $module) {
            $moyenne = $module['moyenne_brute'] ?? $module['moyenne'] ?? null;
            if (! ($module['complet'] ?? false) || $moyenne === null || $moyenne < $seuil) {
                return false;
            }
        }

        return true;
    }

    /** L'étudiant a-t-il une note validée à une épreuve de rattrapage de ce semestre ? */
    public function aPasseRattrapage(Etudiant $etudiant, Filiere $filiere, Semestre $semestre, AnneeUniversitaire $annee): bool
    {
        return $etudiant->notes()->where('statut', 'valide')
            ->whereHas('examen', fn ($e) => $e->where('session', 'rattrapage')
                ->whereHas('affectation', fn ($a) => $a->where('annee_universitaire_id', $annee->id)
                    ->whereHas('module', fn ($m) => $m->where('filiere_id', $filiere->id)->where('semestre_id', $semestre->id))))
            ->exists();
    }

    public function arrondir(?float $valeur): ?float
    {
        return $valeur === null
            ? null
            : round($valeur, config('academique.notes.precision_affichage', 2));
    }

    public function libelleDecision(string $decision): string
    {
        return config('academique.decisions.'.$decision, $decision);
    }
}
