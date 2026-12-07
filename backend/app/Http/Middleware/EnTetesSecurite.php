<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité des réponses de l'API : elles ne contiennent que des
 * données (JSON, PDF, Excel), jamais de page à afficher ni à intégrer.
 */
class EnTetesSecurite
{
    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        $reponse->headers->set('X-Frame-Options', 'DENY');
        $reponse->headers->set('Referrer-Policy', 'no-referrer');
        $reponse->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

        return $reponse;
    }
}
