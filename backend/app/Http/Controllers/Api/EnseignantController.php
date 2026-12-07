<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\EnseignantRequest;
use App\Http\Resources\EnseignantResource;
use App\Models\Enseignant;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EnseignantController extends Controller
{
    public function index(Request $request)
    {
        $query = Enseignant::with(['user', 'affectations.module.filiere']);

        $recherche = trim((string) $request->query('q', ''));
        if ($recherche !== '') {
            $query->where(function ($q) use ($recherche) {
                $q->where('specialite', 'like', '%'.$recherche.'%')
                  ->orWhereHas('user', function ($u) use ($recherche) {
                      $u->where('nom', 'like', '%'.$recherche.'%')
                        ->orWhere('prenom', 'like', '%'.$recherche.'%')
                        ->orWhere('email', 'like', '%'.$recherche.'%');
                  });
            });
        }

        return ApiResponse::paginate(
            $this->liste($request, $query, [], ['id', 'created_at']),
            EnseignantResource::class
        );
    }

    public function store(Request $request)
    {
        $donnees = app(EnseignantRequest::class)->validated();

        $enseignant = DB::transaction(function () use ($donnees) {
            $user = User::create([
                'nom' => $donnees['nom'],
                'prenom' => $donnees['prenom'],
                'email' => $donnees['email'],
                'password' => Hash::make($donnees['password']),
                'role' => 'enseignant',
                'is_active' => true,
            ]);

            return Enseignant::create([
                'user_id' => $user->id,
                'specialite' => $donnees['specialite'] ?? null,
                'telephone' => $donnees['telephone'] ?? null,
            ]);
        });

        return ApiResponse::success(
            new EnseignantResource($enseignant->load('user')),
            'Enseignant créé avec succès.',
            201
        );
    }

    public function show(int $id)
    {
        return ApiResponse::success(
            new EnseignantResource(Enseignant::with(['user', 'affectations.module', 'affectations.anneeUniversitaire'])->findOrFail($id))
        );
    }

    public function update(Request $request, int $id)
    {
        $enseignant = Enseignant::with('user')->findOrFail($id);
        $donnees = app(EnseignantRequest::class)->validated();

        DB::transaction(function () use ($enseignant, $donnees) {
            $champsUser = array_intersect_key($donnees, array_flip(['nom', 'prenom', 'email']));
            if (! empty($champsUser)) {
                $enseignant->user->update($champsUser);
            }
            if (! empty($donnees['password'])) {
                $enseignant->user->update(['password' => Hash::make($donnees['password'])]);
            }
            $enseignant->update(array_intersect_key($donnees, array_flip(['specialite', 'telephone'])));
        });

        return ApiResponse::success(
            new EnseignantResource($enseignant->refresh()->load('user')),
            'Enseignant mis à jour avec succès.'
        );
    }

    public function destroy(int $id)
    {
        $enseignant = Enseignant::findOrFail($id);
        $this->verifierSuppression('affectations', $enseignant->affectations()->count(), 'affectations');

        DB::transaction(function () use ($enseignant) {
            $userId = $enseignant->user_id;
            $enseignant->delete();
            User::where('id', $userId)->delete();
        });

        return ApiResponse::success(null, 'Enseignant supprimé avec succès.');
    }
}
