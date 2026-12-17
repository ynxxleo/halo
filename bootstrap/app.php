<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\RequirePlanFeature;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [\App\Http\Middleware\CompleteOnboarding::class]);
        $middleware->alias(['admin' => AdminMiddleware::class,'plan.feature'=>RequirePlanFeature::class]);
        $middleware->validateCsrfTokens(except:['webhooks/whatsapp','webhooks/paystack','webhooks/whatsapp-sales']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['password','password_confirmation','current_password','code','pin','access_token','nonce']);
    })->create();
