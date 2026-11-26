<?php

use App\Modules\Shared\Console\EduverseDoctor;
use App\Modules\Telegram\Console\PollTelegramUpdates;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        PollTelegramUpdates::class,
        EduverseDoctor::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Avval tizimga kiring.'], 401)
            : null);

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $generic = $e->getPrevious() instanceof ModelNotFoundException
                || $e->getMessage() === ''
                || str_contains($e->getMessage(), 'could not be found');

            $message = $generic ? 'Ma\'lumot topilmadi.' : $e->getMessage();

            return response()->json(['message' => $message], 404);
        });
    })->create();
