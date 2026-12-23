<?php

use App\Exceptions\CannotStartMeasurement;
use App\Http\Middleware\ReadableJson;
use App\Http\Middleware\RejectUnreadableBody;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Первым, чтобы читаемыми были и ответы, которые отдают остальные обработчики.
        $middleware->prepend(ReadableJson::class);
        $middleware->append(RejectUnreadableBody::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontReport(CannotStartMeasurement::class);
        $exceptions->render(fn (CannotStartMeasurement $e) => response()->json(['message' => $e->getMessage()], Response::HTTP_CONFLICT));
        $exceptions->render(fn (NotFoundHttpException $e) => response()->json(['message' => __('errors.not_found')], Response::HTTP_NOT_FOUND));
        $exceptions->render(fn (PostTooLargeException $e) => response()->json(
            ['message' => __('errors.too_large', ['max' => config('import.max_size_kb')])],
            Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
        ));
    })->create();
