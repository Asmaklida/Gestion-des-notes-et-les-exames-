<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeliberationRequest;
use App\Http\Resources\DeliberationResource;
use App\Models\Deliberation;
use App\Services\DeliberationService;
use App\Services\JournalService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class DeliberationController extends Controller
{
    public function __construct(
        protected DeliberationService $deliberations,
        protected JournalService $journal
    ) {}

    private function decision(?string $code): string
    {
        return $code ? config('academique.decisions.'.$code, $code) : '—';
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Deliberation::with(['session.filiere', 'session.semestre', 'etudiant.user']);

        if ($user->estJury()) {
            $query->whereHas('session.membres', fn ($q) => $q->where('users.id', $user->id));
        } elseif ($user->estEtudiant()) {
            $query->where('etudiant_id', $user->etudiant?->id ?? 0)
                  ->whereHas('session', fn ($session) => $session->whereNotNull('published_at'));
        }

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
        if ($request->filled('decision')) {
            $query->where('decision_finale', $request->string('decision'));
        }

        return ApiResponse::paginate(
            $this->liste($request, $query, [], ['id', 'moyenne_generale', 'created_at']),
            DeliberationResource::class
        );
    }

    public function show(int $id)
    {
        $deliberation = Deliberation::with(['session.filiere', 'session.semestre', 'session.anneeUniversitaire', 'etudiant.user'])
            ->findOrFail($id);
        $this->authorize('voir', $deliberation);

        return ApiResponse::success(new DeliberationResource($deliberation));
    }

    public function update(Request $request, int $id)
    {
        $deliberation = Deliberation::with('session')->findOrFail($id);
        $this->authorize('modifier', $deliberation);
        $donnees = app(DeliberationRequest::class)->validated();
        $avant = $deliberation->decision_finale ?? $deliberation->decision_proposee;

        $deliberation = $this->deliberations->modifierDecision(
            $deliberation,
            $donnees['decision_finale'],
            $donnees['justification'] ?? null,
            $request->user()
        );

        if ($avant !== $deliberation->decision_finale) {
            $deliberation->loadMissing('etudiant.user');
            $this->journal->enregistrer(
                'decision.modifiee',
                'Décision de '.$deliberation->etudiant->nom_complet.' : '.$this->decision($avant).' → '
                    .$this->decision($deliberation->decision_finale).' — '.$this->journal->libelleSession($deliberation->session),
                $deliberation,
                [
                    'avant' => $avant,
                    'apres' => $deliberation->decision_finale,
                    'proposee' => $deliberation->decision_proposee,
                    'moyenne' => $deliberation->moyenne_generale === null ? null : (float) $deliberation->moyenne_generale,
                    'justification' => $deliberation->justification,
                ]
            );
        }

        return ApiResponse::success($this->ressource($deliberation), 'Décision mise à jour avec succès.');
    }

    public function valider(int $id, Request $request)
    {
        $deliberation = Deliberation::with('session')->findOrFail($id);
        $this->authorize('modifier', $deliberation);
        $deliberation = $this->deliberations->valider($deliberation, $request->user());
        $deliberation->loadMissing('etudiant.user');
        $this->journal->enregistrer(
            'decision.validee',
            'Décision de '.$deliberation->etudiant->nom_complet.' validée : '.$this->decision($deliberation->decision_finale)
                .' — '.$this->journal->libelleSession($deliberation->session),
            $deliberation
        );

        return ApiResponse::success($this->ressource($deliberation), 'Décision validée avec succès.');
    }

    public function rouvrir(int $id)
    {
        $deliberation = Deliberation::with('session')->findOrFail($id);
        $this->authorize('modifier', $deliberation);
        $deliberation = $this->deliberations->rouvrir($deliberation);
        $deliberation->loadMissing('etudiant.user');
        $this->journal->enregistrer(
            'decision.rouverte',
            'Décision de '.$deliberation->etudiant->nom_complet.' rouverte pour modification — '
                .$this->journal->libelleSession($deliberation->session),
            $deliberation
        );

        return ApiResponse::success($this->ressource($deliberation), 'Décision rouverte pour modification.');
    }

    /**
     * Les écrans remplacent la ligne modifiée par cette réponse : elle doit donc
     * contenir l'étudiant, comme la liste, sinon matricule et nom disparaissent.
     */
    private function ressource(Deliberation $deliberation): DeliberationResource
    {
        return new DeliberationResource($deliberation->load('etudiant.user'));
    }
}
