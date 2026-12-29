<?php

namespace Modules\Messenger\Services;

use Normalizer;

class ConfirmationDetector
{
    public function matches(string $text): bool
    {
        $phrase = $this->clean((string) config('messenger.order_confirm_phrase'));

        return $phrase !== '' && str_contains($this->clean($text), $phrase);
    }

    /**
     * The same Bangla letter can be stored in more than one way, so both texts are normalized first.
     */
    private function clean(string $text): string
    {
        $normalized = Normalizer::normalize($text, Normalizer::FORM_C) ?: '';

        return trim((string) preg_replace('/\s+/u', ' ', $normalized));
    }
}
