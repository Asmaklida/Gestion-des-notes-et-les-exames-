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
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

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
            // Envoi APRÈS la réponse : le serveur SMTP peut mettre 20 s ou plus à
            // accepter le message. Sinon l'utilisateur attendrait, la requête
            // risquerait le délai maximal de PHP, et la durée de réponse
            // révélerait quelles adresses ont un compte. Effectif sous PHP-FPM
            // (fastcgi_finish_request ferme la connexion avant l'envoi) ; le
            // serveur de développement (artisan serve) attend encore la fin.
            app()->terminating(function () use ($email) {
                try {
                    // Le résultat (envoyé, limité…) n'est volontairement pas communiqué.
                    Password::broker()->sendResetLink(['email' => $email]);
                } catch (TransportExceptionInterface $erreur) {
                    // Serveur d'e-mail injoignable ou identifiants refusés : consigné
                    // pour l'administrateur (storage/logs).
                    report($erreur);
                }
            });
        }

        // Même réponse dans tous les cas : la page ne révèle pas quels e-mails ont un compte.
        return ApiResponse::success(null, self::MESSAGE_ENVOI);
    }

    public function reinitialiser(ReinitialisationMotDePasseRequest $request)
    {
        $statut = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $motDePasse) {
                // Le modèle User ferme alors toutes les sessions ouvertes.
                $user->forceFill(['password' => Hash::make($motDePasse)])->save();
            }
        );

        if ($statut !== Password::PASSWORD_RESET) {
            // Adresse inconnue, jeton faux, expiré ou déjà utilisé : un seul message.
            throw ValidationException::withMessages(['token' => self::MESSAGE_LIEN_INVALIDE]);
        }

        return ApiResponse::success(null, 'Votre mot de passe a été modifié. Vous pouvez maintenant vous connecter.');
    }
}
