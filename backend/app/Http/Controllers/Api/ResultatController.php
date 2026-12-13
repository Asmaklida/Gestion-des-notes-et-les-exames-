<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DeliberationResource;
use App\Models\Deliberation;
use App\Models\Etudiant;
use App\Services\ResultatService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class ResultatController extends Controller
{
    public function __construct(protected ResultatService $resultats) {}

    /** Étudiant : ses propres résultats publiés uniquement. */
    public function mesResultats(Request $request)
    {
        $etudiant = $request->user()->etudiant;

        if (! $etudiant) {
            return ApiResponse::error('Profil étudiant introuvable.', 404);
        }

        return ApiResponse::success($this->resultats->resultatPourEtudiant($etudiant, $this->sessionDemandee($request)));
    }

    /** Jury / administrateur : résultats filtrables. */
    public function index(Request $request)
    {
        $query = Deliberation::with(['session.filiere', 'session.semestre', 'session.anneeUniversitaire', 'etudiant.user']);

        if ($request->filled('session_deliberation_id')) {
            $query->where('session_deliberation_id', $request->integer('session_deliberation_id'));
        }
        if ($request->filled('filiere_id')) {
            $query->whereHas('session', fn ($q) => $q->where('filiere_id', $request->integer('filiere_id')));
        }
        if ($request->filled('semestre_id')) {
            $query->whereHas('session', fn ($q) => $q->where('semestre_id', $request->integer('semestre_id')));
        }
        if ($request->filled('annee_universitaire_id')) {
            $query->whereHas('session', fn ($q) => $q->where('annee_universitaire_id', $request->integer('annee_universitaire_id')));
        }
        if ($request->filled('statut')) {
            $query->whereHas('session', fn ($q) => $q->where('statut', $request->string('statut')));
        }
        if ($request->filled('decision')) {
            $query->where('decision_finale', $request->string('decision'));
        }

        return ApiResponse::paginate(
            $this->liste($request, $query, ['etudiant.matricule', 'etudiant.user.nom', 'etudiant.user.prenom'], ['id', 'moyenne_generale']),
            DeliberationResource::class
        );
    }

    public function show(Request $request, int $etudiantId)
    {
        $etudiant = Etudiant::with(['user', 'inscriptions.filiere', 'inscriptions.semestre', 'inscriptions.anneeUniversitaire'])
            ->findOrFail($etudiantId);

        return ApiResponse::success($this->resultats->resultatPourEtudiant($etudiant, $this->sessionDemandee($request)));
    }

    /** Semestre choisi dans l'historique (?session_id=…), sinon le plus récent. */
    private function sessionDemandee(Request $request): ?int
    {
        return $request->filled('session_id') ? $request->integer('session_id') : null;
    }
}
