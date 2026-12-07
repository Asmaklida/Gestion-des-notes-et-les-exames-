<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MotDePasseOublieRequest;
use App\Http\Requests\ReinitialisationMotDePasseRequest;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Mot de passe oublié, en libre-service.
 *
 * Repose sur le « password broker » de Laravel : jeton aléatoire stocké haché
 * dans password_reset_tokens, valable 60 minutes, à usage unique, et au plus
 * un e-mail par minute et par adresse (config/auth.php).
 */
class MotDePasseController extends Controller
{
    public const MESSAGE_ENVOI = 'Si un compte actif correspond à cette adresse, un e-mail contenant un lien de réinitialisation vient de lui être envoyé. Le lien est valable 60 minutes.';

    public const MESSAGE_LIEN_INVALIDE = 'Ce lien de réinitialisation est invalide ou a expiré. Faites une nouvelle demande.';

    public function demander(MotDePasseOublieRequest $request)
    {
        $email = $request->validated('email');

        // Un compte désactivé ne reçoit pas de lien : il ne pourrait pas se connecter.
        if (User::where('email', $email)->where('is_active', true)->exists()) {
            // Le résultat (envoyé, limité…) n'est volontairement pas communiqué.
            Password::broker()->sendResetLink(['email' => $email]);
        }

        // Même réponse dans tous les cas : la page ne révèle pas quels e-mails ont un compte.
        return ApiResponse::success(null, self::MESSAGE_ENVOI);
    }

    public function reinitialiser(ReinitialisationMotDePasseRequest $request)
    {
        $statut = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $motDePasse) {
                $user->forceFill(['password' => Hash::make($motDePasse)])->save();
                // Toutes les sessions ouvertes (peut-être par quelqu'un d'autre) sont fermées.
                $user->tokens()->delete();
            }
        );

        if ($statut !== Password::PASSWORD_RESET) {
            // Adresse inconnue, jeton faux, expiré ou déjà utilisé : un seul message.
            throw ValidationException::withMessages(['token' => self::MESSAGE_LIEN_INVALIDE]);
        }

        return ApiResponse::success(null, 'Votre mot de passe a été modifié. Vous pouvez maintenant vous connecter.');
    }
}
