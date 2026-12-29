<?php

namespace Modules\Messenger\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyMetaSignature
{
    /**
     * The hash must cover the raw body. Re-encoded JSON can escape Bangla text differently.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('messenger.app_secret');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        abort_unless(
            $secret !== '' && hash_equals($expected, (string) $request->header('X-Hub-Signature-256')),
            403,
        );

        return $next($request);
    }
}
