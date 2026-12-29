<?php

namespace Modules\Messenger\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\Messenger\Jobs\ProcessMessengerEvent;

class MessengerWebhookController extends Controller
{
    /**
     * PHP turns the dots in "hub.mode" and the others into underscores.
     */
    public function verify(Request $request): Response
    {
        $expected = (string) config('messenger.webhook_verify_token');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        abort_unless(
            $request->query('hub_mode') === 'subscribe'
                && $expected !== ''
                && is_string($token)
                && is_string($challenge)
                && hash_equals($expected, $token),
            403,
        );

        return response($challenge)->header('Content-Type', 'text/plain');
    }

    /**
     * All entries are queued or none, so a failure returns 500 and Meta resends the whole request.
     */
    public function receive(Request $request): Response
    {
        abort_unless($request->json('object') === 'page', 404);

        $entries = array_filter((array) $request->json('entry'), is_array(...));

        DB::transaction(function () use ($entries) {
            foreach ($entries as $entry) {
                ProcessMessengerEvent::dispatch($entry);
            }
        });

        return response('EVENT_RECEIVED')->header('Content-Type', 'text/plain');
    }
}
