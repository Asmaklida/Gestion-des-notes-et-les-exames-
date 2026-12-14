<?php

namespace App\Services;

use App\Models\Deliberation;
use App\Models\SessionDeliberation;
use Illuminate\Support\Collection;

/**
 * Analyse statistique des résultats d'une session de délibération, à partir
 * des résultats enregistrés (snapshot) : ce sont les chiffres que le jury a
 * réellement délibérés, et non un recalcul des notes actuelles.
 */
class AnalyseService
{
    /** Tranches de la répartition des moyennes générales : [borne basse, borne haute[. */
    public const TRANCHES = [[0, 4], [4, 8], [8, 10], [10, 12], [12, 14], [14, 16], [16, 20.01]];

    /** Résumé d'une session, pour la liste et la comparaison entre sessions. */
    public function resume(SessionDeliberation $session): array
    {
        $deliberations = $session->relationLoaded('deliberations') ? $session->deliberations : $session->deliberations()->get();
        $moyennes = $deliberations->pluck('moyenne_generale')->filter(fn ($m) => $m !== null)->map(fn ($m) => (float) $m);
        $effectif = $deliberations->count();
        $admis = $deliberations->filter(fn (Deliberation $d) => $this->decision($d) === 'admis')->count();

        return [
            'session_id' => $session->id,
            'libelle' => $this->libelle($session),
            'filiere' => $session->filiere?->nom,
            'code_filiere' => $session->filiere?->code,
            'semestre' => $session->semestre?->nom,
            'annee_universitaire' => $session->anneeUniversitaire?->libelle,
            'statut' => $session->statut,
            'publiee' => $session->published_at !== null,
            'effectif' => $effectif,
            'moyenne' => $this->arrondir($moyennes->avg()),
            'taux_reussite' => $effectif > 0 ? round($admis / $effectif * 100, 1) : null,
        ];
    }

    /** Analyse complète d'une session. */
    public function analyser(SessionDeliberation $session): array
    {
        $session->loadMissing(['filiere', 'semestre', 'anneeUniversitaire', 'deliberations.etudiant.user']);
        $deliberations = $session->deliberations;
        $moyennes = $deliberations->pluck('moyenne_generale')->filter(fn ($m) => $m !== null)->map(fn ($m) => (float) $m)->values();

        $decisions = $deliberations->countBy(fn (Deliberation $d) => $this->decision($d) ?? 'incomplet');
        $mentions = $deliberations
            ->filter(fn (Deliberation $d) => $this->decision($d) === 'admis')
            ->countBy(fn (Deliberation $d) => $d->resultat_snapshot['mention'] ?? 'Passable');

        $modules = $this->modules($deliberations);

        return [
            'session' => $this->resume($session),
            'statistiques' => [
                ...$this->statistiques($moyennes),
                'effectif' => $deliberations->count(),
                'complets' => $moyennes->count(),
                'admis' => $decisions->get('admis', 0),
                'par_compensation' => $deliberations->filter(fn (Deliberation $d) => $this->decision($d) === 'admis'
                    && ! empty($d->resultat_snapshot['compensation']))->count(),
            ],
            'repartition' => collect(self::TRANCHES)->map(fn ($t) => [
                'tranche' => $t[1] > 20 ? '16–20' : $t[0].'–'.$t[1],
                'reussite' => $t[0] >= config('academique.seuils.admis'),
                'total' => $moyennes->filter(fn ($m) => $m >= $t[0] && $m < $t[1])->count(),
            ])->all(),
            'decisions' => collect(config('academique.decisions'))
                ->map(fn ($libelle, $cle) => ['decision' => $cle, 'libelle' => $libelle, 'total' => $decisions->get($cle, 0)])
                ->values()->all(),
            'mentions' => collect(config('academique.mentions'))
                ->map(fn ($m) => ['mention' => $m['libelle'], 'total' => $mentions->get($m['libelle'], 0)])
                ->values()->all(),
            'modules' => $modules,
            'a_surveiller' => collect($modules)
                ->filter(fn ($m) => $m['taux_validation'] !== null && $m['taux_validation'] < 50)
                ->sortBy('taux_validation')->pluck('code')->values()->all(),
            'classement' => $deliberations
                ->filter(fn (Deliberation $d) => $d->moyenne_generale !== null)
                ->sortByDesc('moyenne_generale')->take(5)->values()
                ->map(fn (Deliberation $d, int $i) => [
                    'rang' => $i + 1,
                    'etudiant' => $d->etudiant?->nom_complet,
                    'matricule' => $d->etudiant?->matricule,
                    'moyenne' => (float) $d->moyenne_generale,
                    'mention' => $d->resultat_snapshot['mention'] ?? null,
                    'decision' => $this->decision($d),
                ])->all(),
        ];
    }

    /** Statistiques par module : moyenne, dispersion, taux de validation, notes éliminatoires. */
    private function modules(Collection $deliberations): array
    {
        $parModule = [];
        foreach ($deliberations as $deliberation) {
            foreach ($deliberation->resultat_snapshot['modules'] ?? [] as $module) {
                $cle = $module['code'] ?? $module['module_id'];
                $parModule[$cle] ??= ['code' => $module['code'] ?? '', 'nom' => $module['nom'] ?? '', 'coefficient' => (float) ($module['coefficient'] ?? 1), 'valeurs' => []];
                $valeur = $module['moyenne_brute'] ?? $module['moyenne'] ?? null;
                if (($module['complet'] ?? $valeur !== null) && $valeur !== null) {
                    $parModule[$cle]['valeurs'][] = (float) $valeur;
                }
            }
        }

        ksort($parModule);
        $seuilEliminatoire = (float) config('academique.seuils.module_obligatoire');

        return collect($parModule)->map(function (array $module) use ($seuilEliminatoire) {
            $valeurs = collect($module['valeurs']);
            $n = $valeurs->count();

            return [
                'code' => $module['code'],
                'nom' => $module['nom'],
                'coefficient' => $module['coefficient'],
                ...$this->statistiques($valeurs),
                'effectif' => $n,
                'taux_validation' => $n > 0 ? round($valeurs->filter(fn ($v) => $v >= 10)->count() / $n * 100, 1) : null,
                'sous_eliminatoire' => $valeurs->filter(fn ($v) => $v < $seuilEliminatoire)->count(),
            ];
        })->values()->all();
    }

    /** Moyenne, médiane, écart type (population), minimum et maximum. */
    public function statistiques(Collection $valeurs): array
    {
        $n = $valeurs->count();
        if ($n === 0) {
            return ['moyenne' => null, 'mediane' => null, 'ecart_type' => null, 'min' => null, 'max' => null];
        }

        $tri = $valeurs->sort()->values();
        $moyenne = $valeurs->avg();
        $mediane = $n % 2 ? $tri[intdiv($n, 2)] : ($tri[$n / 2 - 1] + $tri[$n / 2]) / 2;
        $variance = $valeurs->map(fn ($v) => ($v - $moyenne) ** 2)->sum() / $n;

        return [
            'moyenne' => $this->arrondir($moyenne),
            'mediane' => $this->arrondir($mediane),
            'ecart_type' => $this->arrondir(sqrt($variance)),
            'min' => $this->arrondir($tri->first()),
            'max' => $this->arrondir($tri->last()),
        ];
    }

    /** Décision retenue : publiée, sinon finale du jury, sinon proposée. */
    private function decision(Deliberation $deliberation): ?string
    {
        return $deliberation->resultat_snapshot['decision_publiee']
            ?? $deliberation->decision_finale
            ?? $deliberation->decision_proposee;
    }

    private function libelle(SessionDeliberation $session): string
    {
        return collect([$session->filiere?->nom, $session->semestre?->nom, $session->anneeUniversitaire?->libelle])
            ->filter()->implode(' — ');
    }

    private function arrondir(?float $valeur): ?float
    {
        return $valeur === null ? null : round($valeur, 2);
    }
}
