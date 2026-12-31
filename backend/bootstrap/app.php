<?php

use App\Http\Middleware\ResolveOrganization;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Kiosque : groupe à part, sans session ni CSRF (voir routes/kiosk.php).
            Route::prefix('api/v1/kiosk')
                ->middleware([SubstituteBindings::class])
                ->group(base_path('routes/kiosk.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Session Sanctum pour l'administration (cookie HttpOnly + CSRF).
        $middleware->statefulApi();

        // Derrière un proxy HTTPS (Traefik de Dokploy) : en-têtes X-Forwarded-* acceptés,
        // pour que Laravel sache que la requête d'origine est en HTTPS (cookies sécurisés, liens).
        $proxies = env('TRUSTED_PROXIES');
        if (is_string($proxies) && $proxies !== '') {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // L'organisation doit être fixée avant la résolution des modèles dans l'URL,
        // pour qu'un identifiant d'une autre organisation donne 404.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveOrganization::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
