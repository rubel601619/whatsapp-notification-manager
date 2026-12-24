<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\NotificationOrchestrator;
use DomainException;
use Illuminate\Console\Command;

class WhatsAppTestSendCommand extends Command
{
    protected $signature = 'whatsapp:test-send {user} {template} {request-key} {--parameters=0 : Number of positional text parameters to enter}';

    protected $description = 'Queue an approved WhatsApp template for an allowlisted test user';

    public function handle(NotificationOrchestrator $orchestrator): int
    {
        $user = (string) $this->argument('user');
        $key = (string) $this->argument('request-key');
        $count = (string) $this->option('parameters');
        if (! ctype_digit($user) || ! preg_match('/^[a-zA-Z0-9_.-]{1,64}$/D', $key)
            || ! ctype_digit($count) || (int) $count > 20) {
            $this->error('Supply a user ID, a non-sensitive request key, and a parameter count between 0 and 20.');

            return self::FAILURE;
        }

        $parameters = [];
        for ($position = 1; $position <= (int) $count; $position++) {
            $parameters[] = (string) $this->secret("Template parameter {$position}");
        }

        try {
            $message = $orchestrator->queueTest((int) $user, (string) $this->argument('template'), $key, $parameters);
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Message {$message->id} is {$message->status}.");

        return self::SUCCESS;
    }
}
