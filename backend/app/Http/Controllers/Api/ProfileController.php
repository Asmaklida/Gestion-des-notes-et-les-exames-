<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileRequest;
use App\Http\Resources\UserResource;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user()->load(['etudiant', 'enseignant']);

        return ApiResponse::success([
            'user' => new UserResource($user),
            'telephone' => $user->etudiant?->telephone ?? $user->enseignant?->telephone,
        ]);
    }

    public function update(ProfileRequest $request)
    {
        $user = $request->user();
        $donnees = $request->validated();

        $user->fill(array_intersect_key($donnees, array_flip(['nom', 'prenom', 'email'])));

        if (! empty($donnees['password'])) {
            $user->password = Hash::make($donnees['password']);
        }
        $user->save();

        if (isset($donnees['telephone'])) {
            $user->etudiant?->update(['telephone' => $donnees['telephone']]);
            $user->enseignant?->update(['telephone' => $donnees['telephone']]);
        }

        return ApiResponse::success(new UserResource($user->refresh()), 'Profil mis à jour.');
    }

    /**
     * Photo de profil. L'image envoyée n'est jamais stockée telle quelle : elle est
     * recadrée au carré et réencodée en JPEG 320 × 320. Cela uniformise la taille,
     * retire les métadonnées (position GPS d'un téléphone…) et tout contenu caché
     * dans le fichier.
     */
    public function photo(Request $request)
    {
        $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=6000,max_height=6000'],
        ], [
            'photo.required' => 'Choisissez une image.',
            'photo.image' => 'Le fichier doit être une image.',
            'photo.mimes' => 'Formats acceptés : JPG, PNG ou WebP.',
            'photo.max' => 'L’image ne doit pas dépasser 2 Mo.',
            'photo.dimensions' => 'L’image doit mesurer entre 64 et 6000 pixels de côté.',
        ]);

        $source = @imagecreatefromstring((string) file_get_contents($request->file('photo')->getRealPath()));
        if (! $source) {
            return ApiResponse::error('Cette image est illisible.', 422, ['photo' => ['Cette image est illisible.']]);
        }

        $cote = min(imagesx($source), imagesy($source));
        $carre = imagecreatetruecolor(320, 320);
        imagefill($carre, 0, 0, imagecolorallocate($carre, 255, 255, 255)); // fond blanc sous la transparence
        imagecopyresampled(
            $carre, $source, 0, 0,
            intdiv(imagesx($source) - $cote, 2), intdiv(imagesy($source) - $cote, 2),
            320, 320, $cote, $cote
        );

        ob_start();
        imagejpeg($carre, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($source);
        imagedestroy($carre);

        // Nom aléatoire : l'adresse d'une photo ne se devine pas.
        $chemin = 'photos/'.Str::random(40).'.jpg';
        Storage::disk('public')->put($chemin, $jpeg);

        $user = $request->user();
        $ancienne = $user->photo;
        $user->forceFill(['photo' => $chemin])->save();
        if ($ancienne) {
            Storage::disk('public')->delete($ancienne);
        }

        return ApiResponse::success(new UserResource($user->refresh()), 'Photo de profil mise à jour.');
    }

    public function supprimerPhoto(Request $request)
    {
        $user = $request->user();
        if ($user->photo) {
            Storage::disk('public')->delete($user->photo);
            $user->forceFill(['photo' => null])->save();
        }

        return ApiResponse::success(new UserResource($user->refresh()), 'Photo de profil supprimée.');
    }
}
