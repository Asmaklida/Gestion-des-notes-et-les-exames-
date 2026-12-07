<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\JuryRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class JuryController extends Controller
{
    public function index(Request $request)
    {
        $query = User::where('role', 'jury');

        return ApiResponse::paginate(
            $this->liste($request, $query, ['nom', 'prenom', 'email'], ['id', 'nom', 'email']),
            UserResource::class
        );
    }

    public function store(Request $request)
    {
        $donnees = app(JuryRequest::class)->validated();
        $jury = User::create([
            'nom' => $donnees['nom'],
            'prenom' => $donnees['prenom'],
            'email' => $donnees['email'],
            'password' => Hash::make($donnees['password']),
            'role' => 'jury',
            'is_active' => true,
        ]);

        return ApiResponse::success(new UserResource($jury), 'Membre du jury créé avec succès.', 201);
    }

    public function show(int $id)
    {
        return ApiResponse::success(new UserResource(User::where('role', 'jury')->findOrFail($id)));
    }

    public function update(Request $request, int $id)
    {
        $jury = User::where('role', 'jury')->findOrFail($id);
        $donnees = app(JuryRequest::class)->validated();

        $champs = array_intersect_key($donnees, array_flip(['nom', 'prenom', 'email']));
        if (! empty($champs)) {
            $jury->update($champs);
        }
        if (! empty($donnees['password'])) {
            $jury->update(['password' => Hash::make($donnees['password'])]);
        }

        return ApiResponse::success(new UserResource($jury->refresh()), 'Membre du jury mis à jour avec succès.');
    }

    public function destroy(int $id)
    {
        $jury = User::where('role', 'jury')->findOrFail($id);
        $this->verifierSuppression('sessionsJury', $jury->sessionsJury()->count(), 'sessions de délibération');
        $jury->delete();

        return ApiResponse::success(null, 'Membre du jury supprimé avec succès.');
    }
}
