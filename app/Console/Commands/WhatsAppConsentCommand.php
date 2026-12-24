<?php

namespace App\Console\Commands;

use App\Models\WhatsAppContact;
use App\Services\WhatsApp\ConsentScope;
use App\Services\WhatsApp\ConsentService;
use App\Services\WhatsApp\ConsentStatus;
use Illuminate\Console\Command;

class WhatsAppConsentCommand extends Command
{
    protected $signature = 'whatsapp:consent {contact} {scope} {state} {--evidence= : Internal consent record reference}';

    protected $description = 'Record a verified WhatsApp consent decision from an internal consent record';

    public function handle(ConsentService $consent): int
    {
        $contact = (string) $this->argument('contact');
        $scope = ConsentScope::tryFrom((string) $this->argument('scope'));
        $state = ConsentStatus::tryFrom((string) $this->argument('state'));
        $reference = (string) $this->option('evidence');
        if ($scope === null || $state === null || ! ctype_digit($contact)
            || ! WhatsAppContact::query()->whereKey($contact)->exists()
            || ! preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D', $reference)) {
            $this->error('Supply a contact ID, valid scope and state, and a short internal evidence reference.');

            return self::FAILURE;
        }

        $consent->record((int) $contact, $scope, $state, 'operator_cli', ['reference' => $reference]);
        $this->info('Consent decision recorded.');

        return self::SUCCESS;
    }
}
