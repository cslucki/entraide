<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * TASK-1935 correctif 2 (demande Cyril, 05/12) — le bandeau « Connecté sous … /
 * Retour au compte admin » sur TOUTES les pages, sans exception.
 *
 * Tant que la session porte `admin_original_id` (un SuperAdmin s'est connecte sous
 * un membre), toute reponse HTML complete recoit le bandeau juste apres `<body>`,
 * QUEL QUE SOIT son gabarit : membre, admin, org-admin, guest, homepage autonome,
 * page d'erreur. Le bandeau etait jusque-la rendu par `layouts/app` seul.
 *
 * Ce que ce middleware ne touche JAMAIS : les redirections, le JSON (dont les
 * requetes Livewire), les flux et les fichiers, et toute page qui porte deja le
 * bandeau (marqueur `data-impersonation-banner`) — pas de doublon.
 */
class InjectImpersonationBanner
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->doitInjecter($request, $response)) {
            return $response;
        }

        $html = (string) $response->getContent();

        if ($html === '' || str_contains($html, 'data-impersonation-banner')) {
            return $response;
        }

        $bandeau = trim(view('components.impersonation-banner')->render());

        if ($bandeau === '') {
            return $response;
        }

        $injecte = preg_replace('/<body\b[^>]*>/i', '$0'.$bandeau, $html, 1, $remplace);

        if ($remplace === 1 && is_string($injecte)) {
            $response->setContent($injecte);
        }

        return $response;
    }

    private function doitInjecter(Request $request, Response $response): bool
    {
        if (! $request->hasSession() || ! $request->session()->has('admin_original_id') || ! Auth::check()) {
            return false;
        }

        if ($response instanceof RedirectResponse
            || $response instanceof JsonResponse
            || $response instanceof StreamedResponse
            || $response instanceof BinaryFileResponse) {
            return false;
        }

        // Les requetes Livewire / fetch demandent du JSON ou des fragments : jamais un document.
        if ($request->expectsJson() || $request->headers->has('X-Livewire') || $request->ajax()) {
            return false;
        }

        return str_starts_with((string) $response->headers->get('Content-Type', ''), 'text/html');
    }
}
