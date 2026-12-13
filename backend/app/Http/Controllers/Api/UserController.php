<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\JournalService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query();

        if ($request->filled('role')) {
            $query->where('role', $request->string('role'));
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return ApiResponse::paginate(
            $this->liste($request, $query, ['nom', 'prenom', 'email'], ['id', 'nom', 'email', 'role', 'created_at']),
            UserResource::class
        );
    }

    public function store(Request $request)
    {
        $donnees = app(UserRequest::class)->validated();
        $user = User::create([
            'nom' => $donnees['nom'],
            'prenom' => $donnees['prenom'],
            'email' => $donnees['email'],
            'password' => Hash::make($donnees['password']),
            'role' => $donnees['role'],
            'is_active' => $donnees['is_active'] ?? true,
        ]);

        return ApiResponse::success(new UserResource($user), 'Utilisateur créé avec succès.', 201);
    }

    public function show(int $id)
    {
        return ApiResponse::success(new UserResource(User::findOrFail($id)));
    }

    public function update(Request $request, int $id)
    {
        $user = User::findOrFail($id);
        $donnees = app(UserRequest::class)->validated();

        $user->fill(array_intersect_key($donnees, array_flip(['nom', 'prenom', 'email', 'role', 'is_active'])));
        if (! empty($donnees['password'])) {
            $user->password = Hash::make($donnees['password']);
        }
        $user->save();

        return ApiResponse::success(new UserResource($user->refresh()), 'Utilisateur mis à jour avec succès.');
    }

    public function destroy(int $id, Request $request)
    {
        if ($id === $request->user()->id) {
            throw ValidationException::withMessages([
                'suppression' => 'Vous ne pouvez pas supprimer votre propre compte.',
            ]);
        }

        $user = User::findOrFail($id);
        if ($user->etudiant || $user->enseignant) {
            throw ValidationException::withMessages([
                'suppression' => 'Ce compte est lié à un profil académique ; désactivez-le plutôt que de le supprimer.',
            ]);
        }

        DB::transaction(fn () => $user->delete());

        return ApiResponse::success(null, 'Utilisateur supprimé avec succès.');
    }

    public function toggleActive(int $id, Request $request)
    {
        if ($id === $request->user()->id) {
            throw ValidationException::withMessages([
                'is_active' => 'Vous ne pouvez pas désactiver votre propre compte.',
            ]);
        }

        $user = User::findOrFail($id);
        $user->update(['is_active' => ! $user->is_active]);
        app(JournalService::class)->enregistrer(
            $user->is_active ? 'compte.active' : 'compte.desactive',
            'Compte '.($user->is_active ? 'activé' : 'désactivé').' : '.$user->nom_complet.' ('.$user->role.')',
            $user
        );

        return ApiResponse::success(
            new UserResource($user),
            $user->is_active ? 'Compte activé avec succès.' : 'Compte désactivé avec succès.'
        );
    }
}
