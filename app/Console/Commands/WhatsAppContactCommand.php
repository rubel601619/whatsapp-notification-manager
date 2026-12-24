<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\WhatsAppContact;
use App\Services\WhatsApp\PhoneNumber;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

class WhatsAppContactCommand extends Command
{
    protected $signature = 'whatsapp:contact {user : Application user ID} {--locale=} {--timezone=UTC}';

    protected $description = 'Register an application user as a WhatsApp contact';

    public function handle(): int
    {
        $user = (string) $this->argument('user');
        $locale = (string) ($this->option('locale') ?: config()->string('whatsapp.default_locale'));
        $timezone = (string) $this->option('timezone');
        if (! ctype_digit($user) || ! User::query()->whereKey($user)->exists()
            || ! preg_match('/^[a-zA-Z_]{2,16}$/D', $locale)
            || ! in_array($timezone, timezone_identifiers_list(), true)) {
            $this->error('Supply an existing user ID, valid template locale, and IANA timezone.');

            return self::FAILURE;
        }

        try {
            $phone = PhoneNumber::normalize((string) $this->secret('Recipient phone number in international format'));
            $contact = WhatsAppContact::query()->createOrFirst(['user_id' => (int) $user], [
                'phone_number' => $phone,
                'phone_number_hmac' => PhoneNumber::fingerprint($phone),
                'display_phone_last4' => substr($phone, -4),
                'locale' => $locale,
                'timezone' => $timezone,
            ]);
        } catch (DomainException|UniqueConstraintViolationException $e) {
            $this->error($e instanceof DomainException ? $e->getMessage() : 'This number is already registered.');

            return self::FAILURE;
        }

        if ($contact->phone_number !== $phone) {
            $this->error('This user already has a different number. A verified number-change process is required.');

            return self::FAILURE;
        }

        $contact->update(['locale' => $locale, 'timezone' => $timezone]);
        $this->info('Contact '.$contact->id.' saved.');

        return self::SUCCESS;
    }
}
