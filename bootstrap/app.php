<?php

use App\Http\Middleware\ValidateTelegramInitData;
use App\Http\Middleware\VerifyTelegramWebhook;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'telegram.webhook' => VerifyTelegramWebhook::class,
            'telegram.initdata' => ValidateTelegramInitData::class,
        ]);

        // initData проверяем раньше лимитов и привязки моделей: лимит считается по ID из initData,
        // а неподписанный запрос получает 401, не узнав, существует ли проект
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: ValidateTelegramInitData::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
