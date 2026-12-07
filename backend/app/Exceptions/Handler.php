<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            if (app()->environment('local')) {
                Log::debug('ExamNote exception', ['exception' => get_class($e), 'message' => $e->getMessage()]);
            }
        });
    }

    /** Toutes les erreurs API utilisent le même format JSON. */
    public function render($request, Throwable $e)
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return parent::render($request, $e);
        }

        if ($e instanceof ValidationException) {
            // Le message principal est la première erreur réelle : c'est lui que
            // l'interface affiche, et il doit dire POURQUOI l'action est refusée
            // (note manquante, décisions non validées…), pas seulement qu'elle l'est.
            $erreurs = $e->errors();
            $premiere = collect($erreurs)->flatten()->first();
            $autres = collect($erreurs)->flatten()->count() - 1;

            return ApiResponse::error(
                $premiere
                    ? $premiere.($autres > 0 ? " (et {$autres} autre(s) erreur(s))" : '')
                    : 'Les données saisies sont invalides.',
                422,
                $erreurs
            );
        }

        if ($e instanceof AuthenticationException) {
            return ApiResponse::error('Vous devez être connecté pour accéder à cette ressource.', 401);
        }

        if ($e instanceof AuthorizationException) {
            return ApiResponse::error('Accès refusé : vous n’avez pas les droits nécessaires.', 403);
        }

        if ($e instanceof ModelNotFoundException) {
            return ApiResponse::error('Ressource introuvable.', 404);
        }

        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 429) {
            // Limite de tentatives (connexion, mot de passe oublié…) : message
            // français et délai réel, au lieu de « Too Many Attempts. ».
            $secondes = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            return ApiResponse::error(
                'Trop de tentatives. Réessayez dans '.max(1, $secondes).' seconde'.($secondes > 1 ? 's' : '').'.',
                429
            )->withHeaders($e->getHeaders());
        }

        if ($e instanceof HttpExceptionInterface) {
            $message = match ($e->getStatusCode()) {
                401 => 'Authentification requise.',
                403 => 'Accès refusé.',
                404 => 'Ressource introuvable.',
                405 => 'Méthode non autorisée.',
                default => $e->getMessage() ?: 'Une erreur est survenue.',
            };

            return ApiResponse::error($message, $e->getStatusCode());
        }

        report($e);

        return ApiResponse::error(
            app()->environment('local') ? $e->getMessage() : 'Une erreur inattendue est survenue.',
            500
        );
    }
}
