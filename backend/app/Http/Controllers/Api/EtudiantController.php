<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\EtudiantRequest;
use App\Http\Resources\EtudiantResource;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class EtudiantController extends Controller
{
    public function index(Request $request)
    {
        $query = Etudiant::with(['user', 'inscriptions.filiere', 'inscriptions.semestre', 'inscriptions.anneeUniversitaire']);

        $recherche = trim((string) $request->query('q', ''));
        if ($recherche !== '') {
            $query->where(function ($q) use ($recherche) {
                $q->where('matricule', 'like', '%'.$recherche.'%')
                  ->orWhereHas('user', function ($u) use ($recherche) {
                      $u->where('nom', 'like', '%'.$recherche.'%')
                        ->orWhere('prenom', 'like', '%'.$recherche.'%')
                        ->orWhere('email', 'like', '%'.$recherche.'%');
                  });
            });
        }

        if ($request->filled('filiere_id')) {
            $query->whereHas('inscriptions', fn ($q) => $q->where('filiere_id', $request->integer('filiere_id')));
        }
        if ($request->filled('semestre_id')) {
            $query->whereHas('inscriptions', fn ($q) => $q->where('semestre_id', $request->integer('semestre_id')));
        }
        if ($request->filled('annee_universitaire_id')) {
            $query->whereHas('inscriptions', fn ($q) => $q->where('annee_universitaire_id', $request->integer('annee_universitaire_id')));
        }

        $paginator = $this->liste(
            $request,
            $query,
            [],
            ['id', 'matricule', 'created_at'],
            'matricule'
        );

        return ApiResponse::paginate($paginator, EtudiantResource::class);
    }

    public function store(Request $request)
    {
        $donnees = app(EtudiantRequest::class)->validated();

        $etudiant = DB::transaction(function () use ($donnees) {
            $user = User::create([
                'nom' => $donnees['nom'],
                'prenom' => $donnees['prenom'],
                'email' => $donnees['email'],
                'password' => Hash::make($donnees['password']),
                'role' => 'etudiant',
                'is_active' => true,
            ]);

            $etudiant = Etudiant::create([
                'user_id' => $user->id,
                'matricule' => $donnees['matricule'],
                'date_naissance' => $donnees['date_naissance'] ?? null,
                'telephone' => $donnees['telephone'] ?? null,
            ]);

            if (! empty($donnees['filiere_id']) && ! empty($donnees['semestre_id']) && ! empty($donnees['annee_universitaire_id'])) {
                Inscription::firstOrCreate([
                    'etudiant_id' => $etudiant->id,
                    'filiere_id' => $donnees['filiere_id'],
                    'semestre_id' => $donnees['semestre_id'],
                    'annee_universitaire_id' => $donnees['annee_universitaire_id'],
                ]);
            }

            return $etudiant;
        });

        return ApiResponse::success(
            new EtudiantResource($etudiant->load(['user', 'inscriptions'])),
            'Étudiant créé avec succès.',
            201
        );
    }

    public function show(int $id)
    {
        $etudiant = Etudiant::with([
            'user', 'inscriptions.filiere', 'inscriptions.semestre', 'inscriptions.anneeUniversitaire',
            'notes.examen.affectation.module',
        ])->findOrFail($id);

        return ApiResponse::success(new EtudiantResource($etudiant));
    }

    public function update(Request $request, int $id)
    {
        $etudiant = Etudiant::with('user')->findOrFail($id);
        $donnees = app(EtudiantRequest::class)->validated();

        DB::transaction(function () use ($etudiant, $donnees) {
            $userData = array_intersect_key($donnees, array_flip(['nom', 'prenom', 'email']));
            if (! empty($userData)) {
                $etudiant->user->update($userData);
            }
            if (! empty($donnees['password'])) {
                $etudiant->user->update(['password' => Hash::make($donnees['password'])]);
            }
            $etudiant->update(array_intersect_key($donnees, array_flip(['matricule', 'date_naissance', 'telephone'])));

            if (! empty($donnees['filiere_id']) && ! empty($donnees['semestre_id']) && ! empty($donnees['annee_universitaire_id'])) {
                Inscription::firstOrCreate([
                    'etudiant_id' => $etudiant->id,
                    'filiere_id' => $donnees['filiere_id'],
                    'semestre_id' => $donnees['semestre_id'],
                    'annee_universitaire_id' => $donnees['annee_universitaire_id'],
                ]);
            }
        });

        return ApiResponse::success(
            new EtudiantResource($etudiant->refresh()->load(['user', 'inscriptions'])),
            'Étudiant mis à jour avec succès.'
        );
    }

    public function destroy(int $id)
    {
        $etudiant = Etudiant::findOrFail($id);
        $count = $etudiant->notes()->where('statut', 'valide')->count()
            + $etudiant->deliberations()->whereNotNull('validated_at')->count();

        $this->verifierSuppression('notes', $count, 'résultats académiques validés');

        DB::transaction(function () use ($etudiant) {
            $userId = $etudiant->user_id;
            $etudiant->notes()->delete();
            $etudiant->inscriptions()->delete();
            $etudiant->delete();
            User::where('id', $userId)->delete();
        });

        return ApiResponse::success(null, 'Étudiant supprimé avec succès.');
    }

    public function activer(Request $request, int $id)
    {
        $etudiant = Etudiant::findOrFail($id);
        $actif = $request->boolean('is_active', true);
        $etudiant->user->update(['is_active' => $actif]);

        return ApiResponse::success(
            new EtudiantResource($etudiant->load('user')),
            $actif ? 'Compte étudiant activé.' : 'Compte étudiant désactivé.'
        );
    }
}
