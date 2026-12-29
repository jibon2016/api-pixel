<?php

namespace Modules\Messenger\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Tests load the module's real .env, so every setting they use is replaced and real requests are blocked.
 */
abstract class MessengerTestCase extends TestCase
{
    use RefreshDatabase;

    protected const PHRASE = 'আপনার অর্ডারটা কনফার্ম করা হলো';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'logging.default' => 'null',
            'messenger.app_secret' => 'test-secret',
            'messenger.webhook_verify_token' => 'test-verify-token',
            'messenger.ads_access_token' => 'test-ads-token',
            'messenger.capi_test_event_code' => null,
            'messenger.order_confirm_phrase' => self::PHRASE,
        ]);
    }

    /**
     * Sends the exact bytes given, signed the way Meta signs them unless a signature is passed.
     */
    protected function postWebhook(string $body, ?string $signature = null): TestResponse
    {
        $signature ??= 'sha256='.hash_hmac('sha256', $body, 'test-secret');

        return $this->call('POST', '/api/messenger/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], content: $body);
    }

    protected function echoEvent(string $text): array
    {
        return [
            'sender' => ['id' => 'PAGE'],
            'recipient' => ['id' => 'PSID'],
            'timestamp' => 1765620900000,
            'message' => ['mid' => 'm_1', 'is_echo' => true, 'text' => $text],
        ];
    }
}
