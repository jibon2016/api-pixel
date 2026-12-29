<?php

namespace Modules\Messenger\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Modules\Messenger\Services\ConfirmationDetector;
use Modules\Messenger\Services\MessengerEvent;

/**
 * Handles one webhook entry, which can hold many events.
 *
 * For now it only logs what arrived, without message text or customer IDs, to check on a real Page
 * that confirmations come in as echoes. Saving referrals and orders is the next step.
 */
class ProcessMessengerEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly array $entry) {}

    public function handle(ConfirmationDetector $detector): void
    {
        foreach (array_filter((array) ($this->entry['messaging'] ?? []), is_array(...)) as $data) {
            $event = new MessengerEvent($data);

            Log::info('Messenger event received', [
                'page_id' => $event->pageId(),
                'is_echo' => $event->isEcho(),
                'echo_app_id' => $event->appId(),
                'confirm_phrase' => $event->isEcho() && $detector->matches($event->text()),
                'referral_path' => $event->referralPath(),
                'referral_source' => $event->referral()['source'] ?? null,
                'referral_ad_id' => $event->referral()['ad_id'] ?? null,
                'timestamp' => $event->rawTimestamp(),
            ]);
        }
    }
}
