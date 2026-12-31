<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyCommandToken
{
    private const MIN_LENGTH = 32;

    /**
     * Not rate limited, because the limiter needs the cache table, which doesn't exist before the
     * first migration. A short token is refused instead, so it can't be guessed.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('app.command_token');
        $token = $request->bearerToken() ?? $request->query('token');

        abort_unless(
            strlen($expected) >= self::MIN_LENGTH && is_string($token) && hash_equals($expected, $token),
            403,
            'Invalid token. COMMAND_TOKEN must be set in .env with at least '.self::MIN_LENGTH.' characters.',
        );

        return $next($request);
    }
}
