<?php

namespace App\Services\WhatsApp;

use DomainException;

final class PhoneNumber
{
    public static function normalize(string $value): string
    {
        $normalized = preg_replace('/[ ()-]/', '', trim($value));

        if ($normalized === null || ! preg_match('/^\+[1-9][0-9]{6,14}$/D', $normalized)) {
            throw new DomainException('Use a valid international number beginning with + and the country code.');
        }

        return $normalized;
    }

    public static function fingerprint(string $normalized): string
    {
        $key = config()->string('whatsapp.phone_hmac_key');

        if (strlen($key) < 32) {
            throw new DomainException('Configure WHATSAPP_PHONE_HMAC_KEY before storing phone numbers.');
        }

        return hash_hmac('sha256', $normalized, $key);
    }
}
