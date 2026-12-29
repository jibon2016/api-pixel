<?php

namespace Modules\Messenger\Tests\Feature;

use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Queue;
use Modules\Messenger\Jobs\ProcessMessengerEvent;
use Modules\Messenger\Tests\MessengerTestCase;

class WebhookTest extends MessengerTestCase
{
    public function test_meta_can_verify_the_url(): void
    {
        $response = $this->get('/api/messenger/webhook?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=12345');

        $response->assertOk()->assertContent('12345');
        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
    }

    public function test_verification_fails_with_a_wrong_missing_or_unset_token(): void
    {
        $url = '/api/messenger/webhook?hub.mode=subscribe&hub.challenge=1';

        $this->get($url.'&hub.verify_token=wrong')->assertForbidden();
        $this->get($url)->assertForbidden();

        config(['messenger.webhook_verify_token' => null]);
        $this->get($url.'&hub.verify_token=')->assertForbidden();
    }

    public function test_every_entry_is_queued(): void
    {
        Queue::fake();

        $this->postWebhook('{"object":"page","entry":[{"id":"1"},{"id":"2"}]}')->assertOk();

        Queue::assertPushed(ProcessMessengerEvent::class, 2);
    }

    public function test_the_signature_covers_the_raw_body_with_escaped_or_plain_bangla(): void
    {
        Queue::fake();
        $payload = ['object' => 'page', 'entry' => [['messaging' => [$this->echoEvent(self::PHRASE)]]]];

        $this->postWebhook(json_encode($payload))->assertOk();
        $this->postWebhook(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))->assertOk();

        Queue::assertPushed(ProcessMessengerEvent::class, 2);
    }

    public function test_a_bad_or_missing_signature_is_rejected(): void
    {
        Queue::fake();
        $body = '{"object":"page","entry":[{"id":"1"}]}';

        $this->postWebhook($body, 'sha256=wrong')->assertForbidden();
        $this->postWebhook($body, '')->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_nothing_is_accepted_when_the_app_secret_is_not_set(): void
    {
        config(['messenger.app_secret' => null]);
        $body = '{"object":"page","entry":[]}';

        $this->postWebhook($body, 'sha256='.hash_hmac('sha256', $body, ''))->assertForbidden();
    }

    public function test_other_objects_are_not_found(): void
    {
        $this->postWebhook('{"object":"instagram","entry":[]}')->assertNotFound();
    }

    public function test_a_queue_failure_keeps_no_jobs_so_meta_can_resend(): void
    {
        config(['queue.default' => 'database']);
        $this->app['events']->listen(JobQueued::class, function () {
            static $count = 0;
            throw_if(++$count === 2, new \RuntimeException('Queue is down'));
        });

        $this->postWebhook('{"object":"page","entry":[{"id":"1"},{"id":"2"}]}')->assertServerError();

        $this->assertDatabaseCount('jobs', 0);
    }
}
