<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ExamenResource;
use App\Http\Resources\NoteResource;
use App\Models\AnneeUniversitaire;
use App\Models\Deliberation;
use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Note;
use App\Models\SessionDeliberation;
use App\Services\CalculMoyenneService;
use App\Services\ResultatService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(
        protected CalculMoyenneService $calcul,
        protected ResultatService $resultats
    ) {}

    public function index(Request $request)
    {
        $role = $request->user()->role;

        return ApiResponse::success(match ($role) {
            'administrateur' => $this->administrateur(),
            'enseignant' => $this->enseignant($request),
            'jury' => $this->jury($request),
            default => $this->etudiant($request),
        });
    }

    private function administrateur(): array
    {
        $anneeActive = AnneeUniversitaire::where('is_active', true)->first();
        $examensAvenir = Examen::with(['affectation.module.filiere', 'affectation.enseignant.user'])
            ->where('statut', 'programme')
            ->whereDate('date_examen', '>=', now()->toDateString())
            ->orderBy('date_examen')
            ->limit(5)
            ->get();

        $publiees = SessionDeliberation::whereNotNull('published_at')->pluck('id');
        $delibereesPubliees = Deliberation::whereIn('session_deliberation_id', $publiees)->get();
        $admis = $delibereesPubliees->where('decision_finale', 'admis')->count();
        $tauxReussite = $delibereesPubliees->isNotEmpty()
            ? round($admis / $delibereesPubliees->count() * 100, 1) : 0;

        $decisions = Deliberation::select('decision_finale', DB::raw('count(*) as total'))
            ->whereNotNull('decision_finale')
            ->groupBy('decision_finale')->pluck('total', 'decision_finale');

        $parFiliere = Filiere::withCount('etudiants')->get()->map(fn ($f) => [
            'filiere' => $f->nom,
            'etudiants' => $f->etudiants_count
                ?? Etudiant::whereHas('inscriptions', fn ($q) => $q->where('filiere_id', $f->id))->count(),
        ])->all();

        $reussiteParFiliere = Filiere::whereIn('id', function ($q) {
            $q->select('filiere_id')->from('sessions_deliberation')->whereNotNull('published_at');
        })->get()->map(function (Filiere $filiere) {
            $ids = SessionDeliberation::where('filiere_id', $filiere->id)
                ->whereNotNull('published_at')->pluck('id');
            $deliberations = Deliberation::whereIn('session_deliberation_id', $ids)->get();
            $total = $deliberations->count();

            return [
                'filiere' => $filiere->nom,
                'taux' => $total > 0
                    ? round($deliberations->where('decision_finale', 'admis')->count() / $total * 100, 1)
                    : 0,
            ];
        })->all();

        // La progression porte sur les étudiants réellement concernés par
        // chaque examen (et non sur le nombre de notes déjà saisies). On place
        // en tête les examens dont la saisie a commencé pour éviter un graphique
        // uniquement composé d'examens futurs à 0/0.
        $progression = $this->progressionSaisie(
            Examen::query()->when($anneeActive, fn ($q) => $q->whereHas('affectation', fn ($a) => $a->where('annee_universitaire_id', $anneeActive->id)))
        );

        $activites = Note::with(['etudiant.user', 'examen.affectation.module'])
            ->orderBy('updated_at', 'desc')->limit(6)->get()
            ->map(fn ($n) => [
                'id' => $n->id,
                'texte' => ($n->statut === 'valide' ? 'Notes validées' : 'Notes saisies').' — '.
                    ($n->examen?->affectation?->module?->nom ?? 'Module'),
                'detail' => $n->etudiant?->nom_complet,
                'date' => $n->updated_at->locale('fr')->diffForHumans(),
            ])->all();

        return [
            'statistiques' => [
                'etudiants' => Etudiant::count(),
                'enseignants' => \App\Models\Enseignant::count(),
                'filieres' => Filiere::count(),
                'modules' => Module::count(),
                'examens_programmes' => Examen::where('statut', 'programme')
                    ->whereDate('date_examen', '>=', now()->toDateString())->count(),
                'notes_en_attente' => Note::where('statut', 'brouillon')->count(),
                'taux_reussite' => $tauxReussite,
            ],
            'examens_a_venir' => ExamenResource::collection($examensAvenir)->resolve(),
            'activites_recentes' => $activites,
            'graphiques' => [
                'etudiants_par_filiere' => $parFiliere,
                'progression_saisie' => $progression,
                'reussite_par_filiere' => $reussiteParFiliere,
                'decisions_jury' => [
                    ['decision' => 'Admis', 'total' => $decisions->get('admis', 0)],
                    ['decision' => 'Rattrapage', 'total' => $decisions->get('rattrapage', 0)],
                    ['decision' => 'Ajourné', 'total' => $decisions->get('ajourne', 0)],
                ],
            ],
        ];
    }

    /** Notes validées / étudiants inscrits, pour les 8 examens les plus avancés. */
    private function progressionSaisie($examens): array
    {
        return $examens->with(['affectation.module'])
            ->withCount([
                'notes as validees' => fn ($q) => $q->where('statut', 'valide'),
            ])
            ->orderBy('date_examen', 'desc')
            ->get()
            ->map(function (Examen $examen) {
                $module = $examen->affectation?->module;
                $total = $module
                    ? Etudiant::whereHas('inscriptions', function ($q) use ($module, $examen) {
                        $q->where('filiere_id', $module->filiere_id)
                          ->where('semestre_id', $module->semestre_id)
                          ->where('annee_universitaire_id', $examen->affectation->annee_universitaire_id);
                    })->count()
                    : 0;

                return [
                    'examen' => ($module?->code ?? '—').' ('.$examen->type.
                        ($examen->session === 'rattrapage' ? ' · rattrapage' : '').')',
                    'validees' => (int) $examen->validees,
                    'total' => $total,
                ];
            })
            ->sortByDesc('validees')
            ->take(8)
            ->values()
            ->all();
    }

    private function enseignant(Request $request): array
    {
        $enseignant = $request->user()->enseignant;
        if (! $enseignant) {
            return ['statistiques' => [], 'modules' => [], 'examens_a_venir' => [], 'graphiques' => []];
        }

        $affectations = $enseignant->affectations()->with(['module.filiere', 'module.semestre', 'anneeUniversitaire'])->get();
        $affectationIds = $affectations->pluck('id');
        $anneeId = AnneeUniversitaire::where('is_active', true)->value('id');

        $examens = Examen::whereIn('affectation_id', $affectationIds)->with('affectation.module.filiere');
        $aVenir = (clone $examens)->where('statut', 'programme')
            ->whereDate('date_examen', '>=', now()->toDateString())
            ->orderBy('date_examen')->limit(5)->get();

        $notes = Note::whereIn('examen_id', (clone $examens)->pluck('id'));
        $aSaisir = (clone $notes)->where('statut', 'brouillon')->count();
        $validees = (clone $notes)->where('statut', 'valide')->count();

        $moyennesParModule = [];
        foreach ($affectations->where('annee_universitaire_id', $anneeId) as $affectation) {
            $module = $affectation->module;
            $etudiants = Etudiant::whereHas('inscriptions', function ($q) use ($module, $affectation) {
                $q->where('filiere_id', $module->filiere_id)
                  ->where('semestre_id', $module->semestre_id)
                  ->where('annee_universitaire_id', $affectation->annee_universitaire_id);
            })->get();

            $vals = $etudiants->map(fn ($e) => $this->calcul->moyenneModule($e, $module, $affectation->anneeUniversitaire))
                ->filter(fn ($m) => $m !== null);

            $moyennesParModule[] = [
                'module' => $module->nom,
                'code' => $module->code,
                'moyenne' => $vals->isNotEmpty() ? round($vals->avg(), 2) : null,
                'etudiants' => $etudiants->count(),
            ];
        }

        return [
            'statistiques' => [
                'modules' => $affectations->count(),
                'examens_a_venir' => (clone $examens)->where('statut', 'programme')
                    ->whereDate('date_examen', '>=', now()->toDateString())->count(),
                'notes_a_saisir' => $aSaisir,
                'notes_validees' => $validees,
                'progression' => ($aSaisir + $validees) > 0
                    ? round($validees / ($aSaisir + $validees) * 100) : 0,
            ],
            'modules' => $affectations->map(fn ($a) => [
                'id' => $a->id,
                'module' => $a->module->nom,
                'code' => $a->module->code,
                'filiere' => $a->module->filiere->nom,
                'semestre' => $a->module->semestre->nom,
            ])->all(),
            'examens_a_venir' => ExamenResource::collection($aVenir)->resolve(),
            'graphiques' => [
                'moyennes_par_module' => $moyennesParModule,
                'progression_saisie' => $this->progressionSaisie(
                    Examen::whereIn('affectation_id', $affectations->where('annee_universitaire_id', $anneeId)->pluck('id'))
                ),
            ],
        ];
    }

    private function jury(Request $request): array
    {
        $sessions = SessionDeliberation::whereHas('membres', fn ($q) => $q->where('users.id', $request->user()->id))
            ->with(['filiere', 'semestre', 'anneeUniversitaire'])->get();

        $sessionIds = $sessions->pluck('id');
        $deliberations = Deliberation::whereIn('session_deliberation_id', $sessionIds)->get();

        return [
            'statistiques' => [
                'etudiants_a_deliberer' => $deliberations->count(),
                // Comparaison stricte : une moyenne de 0 est un résultat valide.
                'resultats_incomplets' => $deliberations->filter(fn ($d) => $d->moyenne_generale === null)->count(),
                'admis' => $deliberations->where('decision_proposee', 'admis')->count(),
                'rattrapage' => $deliberations->where('decision_proposee', 'rattrapage')->count(),
                'ajournes' => $deliberations->where('decision_proposee', 'ajourne')->count(),
                'sessions_en_attente' => $sessions->whereIn('statut', ['en_cours', 'valide'])->count(),
            ],
            'sessions' => $sessions->map(fn ($s) => [
                'id' => $s->id,
                'filiere' => $s->filiere->nom,
                'semestre' => $s->semestre->nom,
                'annee' => $s->anneeUniversitaire->libelle,
                'statut' => $s->statut,
                'date_deliberation' => $s->date_deliberation->toDateString(),
            ])->all(),
            'graphiques' => [
                'decisions' => [
                    ['decision' => 'Admis', 'total' => $deliberations->where('decision_proposee', 'admis')->count()],
                    ['decision' => 'Rattrapage', 'total' => $deliberations->where('decision_proposee', 'rattrapage')->count()],
                    ['decision' => 'Ajourné', 'total' => $deliberations->where('decision_proposee', 'ajourne')->count()],
                ],
            ],
        ];
    }

    private function etudiant(Request $request): array
    {
        $etudiant = $request->user()->etudiant;
        if (! $etudiant) {
            return ['resultat' => null, 'statistiques' => []];
        }

        $resultat = $this->resultats->resultatPourEtudiant($etudiant);
        $inscription = $etudiant->inscriptions()->with(['filiere', 'semestre', 'anneeUniversitaire'])->latest('id')->first();

        $examens = collect();
        if ($inscription) {
            $examens = Examen::whereHas('affectation', fn ($q) => $q->where('annee_universitaire_id', $inscription->annee_universitaire_id))
                ->whereHas('affectation.module', function ($q) use ($inscription) {
                    $q->where('filiere_id', $inscription->filiere_id)
                      ->where('semestre_id', $inscription->semestre_id);
                })
                ->where('statut', 'programme')
                ->whereDate('date_examen', '>=', now()->toDateString())
                ->with('affectation.module.filiere')
                ->orderBy('date_examen')->limit(5)->get();
        }

        // Tant que les résultats ne sont pas publiés, aucune note n'est exposée.
        $notes = collect();
        if (($resultat['disponible'] ?? false) && $inscription) {
            $session = SessionDeliberation::where('filiere_id', $inscription->filiere_id)
                ->where('semestre_id', $inscription->semestre_id)
                ->where('annee_universitaire_id', $inscription->annee_universitaire_id)
                ->whereNotNull('published_at')
                ->latest('published_at')
                ->first();

            if ($session) {
                $notes = $etudiant->notes()->with('examen.affectation.module')
                    ->where('statut', 'valide')
                    ->whereHas('examen.affectation', function ($q) use ($session) {
                        $q->where('annee_universitaire_id', $session->annee_universitaire_id)
                          ->whereHas('module', fn ($m) => $m->where('filiere_id', $session->filiere_id)
                            ->where('semestre_id', $session->semestre_id));
                    })
                    ->orderBy('updated_at', 'desc')->limit(5)->get();
            }
        }

        return [
            'resultat' => $resultat,
            'statistiques' => [
                'moyenne_generale' => $resultat['donnees']['moyenne_generale'] ?? null,
                'modules_valides' => $resultat['donnees']['module_valides'] ?? 0,
                'decision_finale' => $resultat['decision_finale'] ?? null,
                'examens_a_venir' => $examens->count(),
            ],
            'examens_a_venir' => ExamenResource::collection($examens)->resolve(),
            'dernieres_notes' => NoteResource::collection($notes)->resolve(),
            'graphiques' => [
                'performances' => collect($resultat['donnees']['modules'] ?? [])
                    ->map(fn ($m) => ['module' => $m['code'], 'nom' => $m['nom'], 'moyenne' => $m['moyenne']])->all(),
            ],
        ];
    }
}
