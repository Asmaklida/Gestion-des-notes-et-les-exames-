<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExamenRequest;
use App\Http\Resources\AffectationResource;
use App\Http\Resources\EtudiantResource;
use App\Http\Resources\ExamenResource;
use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\Note;
use App\Models\SessionDeliberation;
use App\Models\User;
use App\Services\AgendaService;
use App\Services\ImportNotesService;
use App\Services\NotificationService;
use App\Services\RappelExamenService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ExamenController extends Controller
{
    /** Modules affectés à l'enseignant connecté. */
    public function mesModules(Request $request)
    {
        $enseignant = $request->user()->enseignant;

        if (! $enseignant) {
            return ApiResponse::error('Profil enseignant introuvable.', 404);
        }

        $affectations = $enseignant->affectations()
            ->with(['module.filiere', 'module.semestre', 'anneeUniversitaire'])
            ->get();

        return ApiResponse::success(AffectationResource::collection($affectations)->resolve());
    }

    /** Examens de l'enseignant connecté. */
    public function mesExamens(Request $request)
    {
        return $this->index($request);
    }

    public function index(Request $request)
    {
        $query = $this->requeteVisible($request->user())->withCount('notes');

        if ($request->filled('module_id')) {
            $query->whereHas('affectation', fn ($q) => $q->where('module_id', $request->integer('module_id')));
        }
        if ($request->filled('filiere_id')) {
            $query->whereHas('affectation.module', fn ($q) => $q->where('filiere_id', $request->integer('filiere_id')));
        }
        if ($request->filled('semestre_id')) {
            $query->whereHas('affectation.module', fn ($q) => $q->where('semestre_id', $request->integer('semestre_id')));
        }
        if ($request->filled('annee_universitaire_id')) {
            $query->whereHas('affectation', fn ($q) => $q->where('annee_universitaire_id', $request->integer('annee_universitaire_id')));
        }
        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut'));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }
        if ($request->filled('session')) {
            $query->where('session', $request->string('session'));
        }
        if ($request->boolean('a_venir')) {
            $query->whereDate('date_examen', '>=', now()->toDateString())
                  ->where('statut', 'programme');
        }

        return ApiResponse::paginate(
            $this->liste($request, $query, ['salle', 'affectation.module.nom', 'affectation.module.code'], ['id', 'date_examen', 'created_at'], 'date_examen'),
            ExamenResource::class
        );
    }

    /**
     * Agenda : examens d'une période (un mois affiché), avec les conflits de
     * salle, de groupe et d'enseignant détectés pour l'administrateur.
     */
    public function agenda(Request $request)
    {
        $request->validate([
            'du' => ['required', 'date'],
            'au' => ['required', 'date', 'after_or_equal:du'],
        ]);

        $du = Carbon::parse($request->input('du'))->startOfDay();
        $au = Carbon::parse($request->input('au'))->startOfDay();
        if ($du->diffInDays($au) > 62) {
            throw ValidationException::withMessages(['au' => 'La période affichée ne peut pas dépasser deux mois.']);
        }

        $examens = $this->requeteVisible($request->user())
            ->whereDate('date_examen', '>=', $du->toDateString())
            ->whereDate('date_examen', '<=', $au->toDateString())
            ->orderBy('date_examen')->orderBy('heure_debut')
            ->get();

        $conflits = $request->user()->estAdministrateur()
            ? app(AgendaService::class)->conflits($examens)
            : [];

        return ApiResponse::success([
            'examens' => $examens->map(fn (Examen $examen) => [
                ...(new ExamenResource($examen))->resolve(),
                'code_module' => $examen->affectation?->module?->code,
                'semestre' => $examen->affectation?->module?->semestre?->nom,
                'heure_fin' => app(AgendaService::class)->heureFin($examen),
                'conflits' => $conflits[$examen->id] ?? [],
            ])->values()->all(),
            'nombre_conflits' => count($conflits),
        ]);
    }

    /** Fichier iCalendar des examens à venir, à importer dans un agenda (Google, Outlook…). */
    public function agendaIcs(Request $request)
    {
        $examens = $this->requeteVisible($request->user())
            ->whereDate('date_examen', '>=', now()->subDays(30)->toDateString())
            ->whereIn('statut', ['programme', 'en_cours'])
            ->orderBy('date_examen')
            ->get();

        return response(app(AgendaService::class)->ics($examens), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="examnote-examens.ics"',
        ]);
    }

    /** Examens visibles : les siens (enseignant), ceux de son inscription (étudiant), de ses sessions (jury), tous (administrateur). */
    private function requeteVisible(User $user): Builder
    {
        $query = Examen::with([
            'affectation.enseignant.user',
            'affectation.module.filiere',
            'affectation.module.semestre',
        ]);

        if ($user->estEnseignant()) {
            if ($user->enseignant) {
                $query->whereHas('affectation', fn ($q) => $q->where('enseignant_id', $user->enseignant->id));
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($user->estEtudiant()) {
            $inscriptions = $user->etudiant?->inscriptions ?? collect();

            if ($inscriptions->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                // Chaque inscription lie une filière, un semestre ET une année :
                // on évite le produit cartésien filières × semestres.
                $query->whereHas('affectation', function ($q) use ($inscriptions) {
                    $q->where(function ($sous) use ($inscriptions) {
                        foreach ($inscriptions as $inscription) {
                            $sous->orWhere(function ($scope) use ($inscription) {
                                $scope->where('annee_universitaire_id', $inscription->annee_universitaire_id)
                                    ->whereHas('module', fn ($m) => $m->where('filiere_id', $inscription->filiere_id)
                                        ->where('semestre_id', $inscription->semestre_id));
                            });
                        }
                    });
                });
            }
        } elseif ($user->estJury()) {
            $sessions = $user->sessionsJury()->get();

            if ($sessions->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                // Le jury ne consulte que les examens relevant de ses sessions.
                $query->whereHas('affectation', function ($q) use ($sessions) {
                    $q->where(function ($sous) use ($sessions) {
                        foreach ($sessions as $session) {
                            $sous->orWhere(function ($scope) use ($session) {
                                $scope->where('annee_universitaire_id', $session->annee_universitaire_id)
                                    ->whereHas('module', fn ($m) => $m->where('filiere_id', $session->filiere_id)
                                        ->where('semestre_id', $session->semestre_id));
                            });
                        }
                    });
                });
            }
        }

        return $query;
    }

    public function store(Request $request)
    {
        $donnees = app(ExamenRequest::class)->validated();
        $examen = Examen::create($donnees);
        app(NotificationService::class)->examenProgramme($examen);

        return ApiResponse::success(
            new ExamenResource($examen->load('affectation.module.filiere')),
            'Examen créé avec succès.',
            201
        );
    }

    public function show(Request $request, int $id)
    {
        $examen = Examen::with('affectation.module.filiere', 'affectation.enseignant.user')->findOrFail($id);
        $user = $request->user();

        if ($user->estEtudiant()) {
            $affectation = $examen->affectation;
            $autorise = $user->etudiant && $user->etudiant->inscriptions->contains(
                fn ($inscription) => $inscription->annee_universitaire_id === $affectation->annee_universitaire_id
                    && $inscription->filiere_id === $affectation->module->filiere_id
                    && $inscription->semestre_id === $affectation->module->semestre_id
            );

            if (! $autorise) {
                abort(403, 'Cet examen ne concerne pas votre inscription.');
            }
        } elseif ($user->estEnseignant() && $examen->affectation->enseignant_id !== $user->enseignant?->id) {
            abort(403, 'Vous n’êtes pas autorisé à consulter cet examen.');
        } elseif ($user->estJury() && ! $this->juryCouvreExamen($user, $examen)) {
            abort(403, 'Cet examen ne relève pas de vos sessions de délibération.');
        }

        return ApiResponse::success(new ExamenResource($examen));
    }

    public function update(Request $request, int $id)
    {
        $examen = Examen::findOrFail($id);
        $examen->fill(app(ExamenRequest::class)->validated());
        // Nouvelle date ou nouvelle heure : le rappel de la veille repartira.
        $heureAvant = substr((string) $examen->getOriginal('heure_debut'), 0, 5);
        if ($examen->isDirty('date_examen') || substr((string) $examen->heure_debut, 0, 5) !== $heureAvant) {
            $examen->rappel_envoye_at = null;
        }
        $examen->save();

        return ApiResponse::success(
            new ExamenResource($examen->refresh()->load('affectation.module.filiere')),
            'Examen mis à jour avec succès.'
        );
    }

    /** Rappel immédiat aux étudiants d'un examen à venir (agenda administrateur). */
    public function rappel(int $id)
    {
        $examen = Examen::findOrFail($id);

        if ($examen->statut !== 'programme' || $examen->date_examen->lt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'examen' => 'Un rappel ne concerne qu’un examen programmé, aujourd’hui ou plus tard.',
            ]);
        }

        $resultat = app(RappelExamenService::class)->envoyerPourExamen($examen);

        return ApiResponse::success(
            new ExamenResource($examen->refresh()->load('affectation.module.filiere')),
            $resultat['etudiants'] > 0
                ? "Rappel envoyé à {$resultat['etudiants']} étudiant(s) : cloche et e-mail."
                : 'Aucun étudiant actif n’est inscrit à cet examen.'
        );
    }

    public function destroy(int $id)
    {
        $examen = Examen::findOrFail($id);
        $this->verifierSuppression('notes', $examen->notes()->where('statut', 'valide')->count(), 'notes validées');
        $examen->notes()->delete();
        $examen->delete();

        return ApiResponse::success(null, 'Examen supprimé avec succès.');
    }

    /** Vérifie qu'un examen relève des sessions de délibération d'un jury. */
    private function juryCouvreExamen($user, Examen $examen): bool
    {
        $affectation = $examen->affectation;

        if (! $affectation || ! $affectation->module) {
            return false;
        }

        return $user->sessionsJury()
            ->where('annee_universitaire_id', $affectation->annee_universitaire_id)
            ->where('filiere_id', $affectation->module->filiere_id)
            ->where('semestre_id', $affectation->module->semestre_id)
            ->exists();
    }

    /** Étudiants éligibles à la saisie de notes pour un examen. */
    public function etudiants(Request $request, int $id)
    {
        $examen = Examen::with('affectation.module', 'affectation.enseignant')->findOrFail($id);
        $user = $request->user();

        if ($user->estEnseignant()
            && $examen->affectation->enseignant_id !== $user->enseignant?->id) {
            throw ValidationException::withMessages([
                'examen' => 'Vous n’êtes pas autorisé à saisir les notes de cet examen.',
            ]);
        }

        if ($user->estJury() && ! $this->juryCouvreExamen($user, $examen)) {
            abort(403, 'Cet examen ne relève pas de vos sessions de délibération.');
        }

        $etudiants = app(ImportNotesService::class)->etudiantsDeLExamen($examen);

        $notes = Note::where('examen_id', $examen->id)->get()->keyBy('etudiant_id');

        // Résultats du semestre publiés : les notes ne changent plus que par réclamation.
        $publie = SessionDeliberation::whereNotNull('published_at')
            ->where('filiere_id', $examen->affectation->module->filiere_id)
            ->where('semestre_id', $examen->affectation->module->semestre_id)
            ->where('annee_universitaire_id', $examen->affectation->annee_universitaire_id)
            ->exists();

        return ApiResponse::success([
            'examen' => new ExamenResource($examen),
            'resultats_publies' => $publie,
            'etudiants' => EtudiantResource::collection($etudiants)->resolve(),
            'notes' => $notes->map(fn ($note) => [
                'id' => $note->id,
                'etudiant_id' => $note->etudiant_id,
                'valeur' => $note->valeur === null ? null : (float) $note->valeur,
                'absence' => $note->absence,
                'commentaire' => $note->commentaire,
                'statut' => $note->statut,
            ])->values()->all(),
        ]);
    }

    /** Suivi de la saisie des notes (enseignant : ses examens uniquement). */
    public function suivi(Request $request)
    {
        $user = $request->user();
        $query = Examen::with(['affectation.module', 'affectation.enseignant.user'])->withCount([
            'notes as notes_validees' => fn ($q) => $q->where('statut', 'valide'),
            'notes as notes_brouillon' => fn ($q) => $q->where('statut', 'brouillon'),
        ]);

        if ($user->estEnseignant() && $user->enseignant) {
            $query->whereHas('affectation', fn ($q) => $q->where('enseignant_id', $user->enseignant->id));
        }

        if ($request->filled('annee_universitaire_id')) {
            $query->whereHas('affectation', fn ($q) => $q->where('annee_universitaire_id', $request->integer('annee_universitaire_id')));
        }

        $examens = $query->orderBy('date_examen')->get()->map(function (Examen $examen) {
            $module = $examen->affectation->module;
            $total = Etudiant::whereHas('inscriptions', function ($q) use ($module, $examen) {
                $q->where('filiere_id', $module->filiere_id)
                  ->where('semestre_id', $module->semestre_id)
                  ->where('annee_universitaire_id', $examen->affectation->annee_universitaire_id);
            })->count();

            return [
                'examen_id' => $examen->id,
                'module' => $module->nom,
                'code' => $module->code,
                'date_examen' => $examen->date_examen->toDateString(),
                'type' => $examen->type,
                'session' => $examen->session,
                'total_etudiants' => $total,
                'notes_validees' => $examen->notes_validees,
                'notes_brouillon' => $examen->notes_brouillon,
                'manquantes' => max(0, $total - $examen->notes_validees),
                'progression' => $total > 0 ? round($examen->notes_validees / $total * 100) : 0,
            ];
        });

        return ApiResponse::success($examens->all());
    }
}
