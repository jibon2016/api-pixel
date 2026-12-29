<?php

namespace Modules\Messenger\Services;

use Illuminate\Support\Carbon;

/**
 * Reads one item of a webhook entry's "messaging" list.
 */
class MessengerEvent
{
    public function __construct(private readonly array $data) {}

    /**
     * A message sent by the Page.
     */
    public function isEcho(): bool
    {
        return data_get($this->data, 'message.is_echo') === true;
    }

    public function pageId(): ?string
    {
        return $this->id($this->isEcho() ? 'sender.id' : 'recipient.id');
    }

    /**
     * The customer's page-scoped ID (PSID).
     */
    public function customerId(): ?string
    {
        return $this->id($this->isEcho() ? 'recipient.id' : 'sender.id');
    }

    public function messageId(): ?string
    {
        return $this->id('message.mid');
    }

    /**
     * The app that sent an echo. Tells Page Inbox, Business Suite and other tools apart.
     */
    public function appId(): ?string
    {
        return $this->id('message.app_id');
    }

    public function text(): string
    {
        $text = data_get($this->data, 'message.text');

        return is_string($text) ? $text : '';
    }

    public function rawTimestamp(): int
    {
        return (int) data_get($this->data, 'timestamp');
    }

    /**
     * Meta doesn't document the unit, so large values are read as milliseconds and the rest as seconds.
     */
    public function occurredAt(): Carbon
    {
        $timestamp = $this->rawTimestamp();

        return $timestamp > 100_000_000_000
            ? Carbon::createFromTimestampMs($timestamp)
            : Carbon::createFromTimestamp($timestamp);
    }

    /**
     * Where the referral was found, or null when there is none.
     */
    public function referralPath(): ?string
    {
        foreach (['message.referral', 'referral', 'postback.referral'] as $path) {
            if (is_array(data_get($this->data, $path))) {
                return $path;
            }
        }

        return null;
    }

    public function referral(): ?array
    {
        $path = $this->referralPath();

        return $path === null ? null : data_get($this->data, $path);
    }

    private function id(string $path): ?string
    {
        $id = data_get($this->data, $path);

        return is_string($id) || is_int($id) ? (string) $id : null;
    }
}
