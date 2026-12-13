<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SessionDeliberationRequest;
use App\Http\Resources\DeliberationResource;
use App\Http\Resources\SessionDeliberationResource;
use App\Models\SessionDeliberation;
use App\Services\DeliberationService;
use App\Services\JournalService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SessionDeliberationController extends Controller
{
    public function __construct(
        protected DeliberationService $deliberations,
        protected JournalService $journal
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = SessionDeliberation::with(['filiere', 'semestre', 'anneeUniversitaire', 'membres'])
            ->withCount('deliberations');

        if ($user->estJury()) {
            $query->whereHas('membres', fn ($q) => $q->where('users.id', $user->id));
        }
        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut'));
        }
        if ($request->filled('filiere_id')) {
            $query->where('filiere_id', $request->integer('filiere_id'));
        }
        if ($request->filled('annee_universitaire_id')) {
            $query->where('annee_universitaire_id', $request->integer('annee_universitaire_id'));
        }

        return ApiResponse::paginate(
            $this->liste($request, $query, [], ['id', 'date_deliberation', 'statut'], 'date_deliberation'),
            SessionDeliberationResource::class
        );
    }

    public function store(Request $request)
    {
        $donnees = app(SessionDeliberationRequest::class)->validated();

        $session = SessionDeliberation::create(array_intersect_key($donnees, array_flip([
            'filiere_id', 'semestre_id', 'annee_universitaire_id', 'date_deliberation',
        ])));

        if (isset($donnees['membres'])) {
            $session->membres()->sync($donnees['membres']);
        }
        // Ajoute automatiquement le jury connecté à sa propre session.
        if ($request->user()->estJury() && ! $session->membres()->where('users.id', $request->user()->id)->exists()) {
            $session->membres()->attach($request->user()->id);
        }

        $this->deliberations->preparerSession($session);

        return ApiResponse::success(
            new SessionDeliberationResource($session->load(['filiere', 'semestre', 'anneeUniversitaire', 'membres'])),
            'Session de délibération créée et résultats préparés.',
            201
        );
    }

    public function show(int $id)
    {
        $session = SessionDeliberation::with([
            'filiere', 'semestre', 'anneeUniversitaire', 'membres',
            'deliberations.etudiant.user',
        ])->findOrFail($id);
        $this->authorize('voirSession', $session);

        return ApiResponse::success([
            'session' => new SessionDeliberationResource($session),
            'deliberations' => DeliberationResource::collection($session->deliberations)->resolve(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $session = SessionDeliberation::findOrFail($id);
        $this->authorize('gererSession', $session);
        $donnees = app(SessionDeliberationRequest::class)->validated();

        if ($session->est_publiee) {
            throw ValidationException::withMessages(['session' => 'Une session publiée ne peut plus être modifiée.']);
        }

        $session->update(array_intersect_key($donnees, array_flip([
            'filiere_id', 'semestre_id', 'annee_universitaire_id', 'date_deliberation',
        ])));
        if (isset($donnees['membres'])) {
            $session->membres()->sync($donnees['membres']);
        }

        return ApiResponse::success(
            new SessionDeliberationResource($session->refresh()->load(['filiere', 'semestre', 'anneeUniversitaire', 'membres'])),
            'Session mise à jour avec succès.'
        );
    }

    public function destroy(int $id)
    {
        $session = SessionDeliberation::findOrFail($id);
        $this->authorize('gererSession', $session);

        if ($session->est_publiee || $session->deliberations()->whereNotNull('validated_at')->exists()) {
            throw ValidationException::withMessages([
                'session' => 'Cette session contient des résultats validés ou publiés et ne peut pas être supprimée.',
            ]);
        }

        $session->delete();

        return ApiResponse::success(null, 'Session supprimée avec succès.');
    }

    public function preparer(int $id)
    {
        $session = SessionDeliberation::findOrFail($id);
        $this->authorize('gererSession', $session);
        $count = $this->deliberations->preparerSession($session);
        $this->journal->enregistrer('session.preparee', $count.' résultat(s) préparé(s) — '.$this->journal->libelleSession($session), $session);

        return ApiResponse::success(['count' => $count], $count.' résultat(s) préparé(s).');
    }

    public function valider(int $id, Request $request)
    {
        $session = SessionDeliberation::findOrFail($id);
        $this->authorize('gererSession', $session);
        $count = $this->deliberations->validerTous($session, $request->user());
        $this->journal->enregistrer('session.validee', $count.' décision(s) validée(s) en lot — '.$this->journal->libelleSession($session), $session);

        return ApiResponse::success(['count' => $count], $count.' décision(s) validée(s).');
    }

    public function publier(int $id, Request $request)
    {
        $session = SessionDeliberation::findOrFail($id);
        $this->authorize('publier', $session);
        $session = $this->deliberations->publier($session, $request->user());
        $this->journal->enregistrer('session.publiee', 'Résultats publiés — '.$this->journal->libelleSession($session).' · '.$session->deliberations()->count().' étudiant(s)', $session);

        return ApiResponse::success(
            new SessionDeliberationResource($session->load(['filiere', 'semestre', 'anneeUniversitaire'])),
            'Résultats publiés avec succès.'
        );
    }

    /** Liste des résultats d'une session avec filtres et tri. */
    public function resultats(Request $request, int $id)
    {
        $session = SessionDeliberation::with(['filiere', 'semestre', 'anneeUniversitaire'])->findOrFail($id);
        $this->authorize('voirSession', $session);
        $query = $session->deliberations()->with('etudiant.user');

        if ($request->filled('decision')) {
            $query->where('decision_finale', $request->string('decision'));
        }
        if ($request->boolean('incomplets')) {
            // Résultat incomplet : moyenne non calculable ou décision non finalisée.
            $query->where(function ($q) {
                $q->whereNull('moyenne_generale')->orWhereNull('decision_finale');
            });
        }

        $recherche = trim((string) $request->query('q', ''));
        if ($recherche !== '') {
            $query->whereHas('etudiant', function ($q) use ($recherche) {
                $q->where('matricule', 'like', '%'.$recherche.'%')
                  ->orWhereHas('user', function ($u) use ($recherche) {
                      $u->where('nom', 'like', '%'.$recherche.'%')
                        ->orWhere('prenom', 'like', '%'.$recherche.'%');
                  });
            });
        }

        $triAutorises = ['moyenne_generale', 'decision_finale', 'validated_at', 'id'];
        $tri = (string) $request->query('tri', 'moyenne_generale');
        if (! in_array($tri, $triAutorises, true)) {
            $tri = 'moyenne_generale';
        }
        $query->orderBy($tri, $request->query('ordre', 'desc') === 'asc' ? 'asc' : 'desc');

        return ApiResponse::paginate($query->paginate((int) $request->query('per_page', 50)), DeliberationResource::class);
    }
}
