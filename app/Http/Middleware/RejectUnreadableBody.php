<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Без этой проверки битый JSON сошёл бы за пустой запрос, а текст в чужой кодировке дошёл бы до ошибки базы. */
final class RejectUnreadableBody
{
    public function handle(Request $request, Closure $next): Response
    {
        $body = $request->getContent();

        if ($request->isJson() && $body !== '' && ! json_validate($body)) {
            abort(Response::HTTP_BAD_REQUEST, __('errors.broken_json'));
        }

        if (! mb_check_encoding($request->input(), 'UTF-8')) {
            abort(Response::HTTP_BAD_REQUEST, __('errors.not_utf8'));
        }

        return $next($request);
    }
}
