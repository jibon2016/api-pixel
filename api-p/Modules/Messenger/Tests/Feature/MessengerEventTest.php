<?php

namespace Modules\Messenger\Tests\Feature;

use Illuminate\Support\Facades\Log;
use Modules\Messenger\Jobs\ProcessMessengerEvent;
use Modules\Messenger\Services\ConfirmationDetector;
use Modules\Messenger\Services\MessengerEvent;
use Modules\Messenger\Tests\MessengerTestCase;
use Normalizer;

class MessengerEventTest extends MessengerTestCase
{
    public function test_page_and_customer_are_swapped_in_an_echo(): void
    {
        $echo = new MessengerEvent($this->echoEvent('hi'));
        $message = new MessengerEvent(['sender' => ['id' => 'PSID'], 'recipient' => ['id' => 'PAGE'], 'message' => ['text' => 'hi']]);

        foreach ([$echo, $message] as $event) {
            $this->assertSame('PAGE', $event->pageId());
            $this->assertSame('PSID', $event->customerId());
        }
    }

    public function test_the_referral_is_found_in_each_path(): void
    {
        foreach (['message.referral', 'referral', 'postback.referral'] as $path) {
            $data = [];
            data_set($data, $path, ['source' => 'ADS', 'ad_id' => '1']);

            $this->assertSame($path, (new MessengerEvent($data))->referralPath());
            $this->assertSame('1', (new MessengerEvent($data))->referral()['ad_id']);
        }

        $this->assertNull((new MessengerEvent([]))->referral());
    }

    public function test_timestamps_can_be_milliseconds_or_seconds(): void
    {
        $this->assertSame(1765620900, (new MessengerEvent(['timestamp' => 1765620900000]))->occurredAt()->getTimestamp());
        $this->assertSame(1765620900, (new MessengerEvent(['timestamp' => 1765620900]))->occurredAt()->getTimestamp());
    }

    public function test_the_confirm_phrase_is_matched_after_cleaning(): void
    {
        $detector = new ConfirmationDetector;

        $this->assertTrue($detector->matches('ধন্যবাদ! '.self::PHRASE.'। মোট: 1250'));
        $this->assertTrue($detector->matches(str_replace(' ', " \n ", self::PHRASE)));
        $this->assertTrue($detector->matches(Normalizer::normalize(self::PHRASE, Normalizer::FORM_D)));
        $this->assertFalse($detector->matches('দাম কত?'));

        config(['messenger.order_confirm_phrase' => '']);
        $this->assertFalse($detector->matches('anything'));
    }

    public function test_the_job_logs_each_event_without_text_or_customer_id(): void
    {
        $customer = ['sender' => ['id' => 'PSID'], 'recipient' => ['id' => 'PAGE'], 'message' => ['mid' => 'm_2', 'text' => self::PHRASE]];
        $logged = [];
        Log::shouldReceive('info')->twice()->andReturnUsing(function ($message, $context) use (&$logged) {
            $logged[] = $context;
        });

        (new ProcessMessengerEvent(['messaging' => [$this->echoEvent(self::PHRASE), $customer]]))->handle(new ConfirmationDetector);

        $this->assertSame([true, false], array_column($logged, 'confirm_phrase'));
        $json = json_encode($logged, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('PSID', $json);
        $this->assertStringNotContainsString(self::PHRASE, $json);
    }
}
