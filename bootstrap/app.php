<?php

use App\Http\Middleware\SicherheitsKopfzeilen;
use App\Modules\Catalog\Console\InstallProductsCommand;
use App\Modules\Catalog\Console\InstallStarterDataCommand;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Modulbefehle liegen nicht unter app/Console/Commands und werden deshalb
    // nicht automatisch gefunden.
    ->withCommands([
        InstallStarterDataCommand::class,
        InstallProductsCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // Schutzkopfzeilen auf jede Antwort -- auch auf Fehlerseiten und die
        // Rechtstexte, die ohne Anmeldung erreichbar sind.
        $middleware->append(SicherheitsKopfzeilen::class);

        // Der Zuruf von Home Assistant kommt ohne Sitzung und ohne Formular;
        // er weist sich mit einem Zugangsschlüssel aus (ZurufController).
        $middleware->validateCsrfTokens(except: ['api/zuruf']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
