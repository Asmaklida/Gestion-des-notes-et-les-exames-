<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReclamationResource;
use App\Models\Note;
use App\Models\Reclamation;
use App\Services\ReclamationService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Réclamations : l'étudiant dépose et suit les siennes, l'enseignant traite
 * celles de ses examens, l'administrateur les voit et peut les traiter toutes.
 */
class ReclamationController extends Controller
{
    public function __construct(protected ReclamationService $reclamations) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Reclamation::with(['etudiant.user', 'note.examen.affectation.module', 'traiteePar']);

        if ($user->estEtudiant()) {
            $query->where('etudiant_id', $user->etudiant?->id ?? 0);
        } elseif ($user->estEnseignant()) {
            $query->whereHas('note.examen.affectation', fn ($q) => $q->where('enseignant_id', $user->enseignant?->id ?? 0));
        }

        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut'));
        }

        return ApiResponse::paginate(
            $this->liste($request, $query, ['motif', 'etudiant.matricule', 'etudiant.user.nom', 'etudiant.user.prenom', 'note.examen.affectation.module.nom'], ['id', 'created_at', 'statut']),
            ReclamationResource::class
        );
    }

    public function store(Request $request)
    {
        $donnees = $request->validate([
            'note_id' => ['required', 'integer', 'exists:notes,id'],
            'motif' => ['required', 'string', 'min:15', 'max:1000'],
        ], [
            'note_id.required' => 'Choisissez la note à contester.',
            'note_id.exists' => 'Cette note n’existe pas.',
            'motif.required' => 'Expliquez le motif de votre réclamation.',
            'motif.min' => 'Le motif doit contenir au moins 15 caractères.',
            'motif.max' => 'Le motif ne doit pas dépasser 1000 caractères.',
        ]);

        $etudiant = $request->user()->etudiant;
        if (! $etudiant) {
            throw ValidationException::withMessages(['note_id' => 'Aucun dossier étudiant n’est associé à ce compte.']);
        }

        $reclamation = $this->reclamations->deposer($etudiant, Note::findOrFail($donnees['note_id']), $donnees['motif']);

        return ApiResponse::success(
            new ReclamationResource($reclamation->load(['etudiant.user', 'note.examen.affectation.module'])),
            'Réclamation envoyée à l’enseignant du module.',
            201
        );
    }

    public function traiter(Request $request, int $id)
    {
        $reclamation = Reclamation::with('note.examen.affectation')->findOrFail($id);
        $user = $request->user();
        if (! $user->estAdministrateur()
            && $reclamation->note->examen->affectation->enseignant_id !== $user->enseignant?->id) {
            abort(403, 'Seul l’enseignant du module ou l’administration peut traiter cette réclamation.');
        }

        $donnees = $request->validate([
            'decision' => ['required', 'in:acceptee,rejetee'],
            'reponse' => ['required', 'string', 'min:5', 'max:1000'],
            'nouvelle_valeur' => ['required_if:decision,acceptee', 'nullable', 'numeric', 'min:0', 'max:20'],
        ], [
            'decision.required' => 'Acceptez ou rejetez la réclamation.',
            'reponse.required' => 'Une réponse à l’étudiant est obligatoire.',
            'reponse.min' => 'La réponse doit contenir au moins 5 caractères.',
            'nouvelle_valeur.required_if' => 'Indiquez la note corrigée.',
            'nouvelle_valeur.numeric' => 'La note corrigée doit être un nombre.',
            'nouvelle_valeur.min' => 'La note doit être comprise entre 0 et 20.',
            'nouvelle_valeur.max' => 'La note doit être comprise entre 0 et 20.',
        ]);

        $reclamation = $this->reclamations->traiter(
            $reclamation,
            $donnees['decision'],
            $donnees['reponse'],
            isset($donnees['nouvelle_valeur']) ? (float) $donnees['nouvelle_valeur'] : null,
            $user
        );

        $message = $reclamation->statut === 'rejetee'
            ? 'Réclamation rejetée : l’étudiant est prévenu.'
            : (! empty($reclamation->rectification)
                ? 'Note corrigée et résultat publié rectifié : l’étudiant et le jury sont prévenus.'
                : 'Note corrigée : l’étudiant est prévenu.');

        return ApiResponse::success(
            new ReclamationResource($reclamation->load(['etudiant.user', 'note.examen.affectation.module', 'traiteePar'])),
            $message
        );
    }
}
