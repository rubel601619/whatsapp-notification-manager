<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WhatsAppStatusCommand extends Command
{
    protected $signature = 'whatsapp:status {message-id}';

    protected $description = 'Show safe status and attempt information for a WhatsApp message';

    public function handle(): int
    {
        $id = (string) $this->argument('message-id');
        $message = Str::isUuid($id) ? DB::table('whatsapp_messages')->where('id', $id)->first() : null;
        if ($message === null) {
            $this->error('WhatsApp message not found.');

            return self::FAILURE;
        }

        $this->info("{$message->direction} message {$id}: {$message->status}");
        if ($message->failure_code !== null) {
            $this->line("Failure code: {$message->failure_code}");
        }

        $this->table(['Attempt', 'Outcome', 'HTTP status', 'Error code'], DB::table('whatsapp_message_attempts')
            ->where('message_id', $id)->orderBy('attempt_number')
            ->get(['attempt_number', 'outcome', 'http_status', 'provider_error_code'])->map(fn ($row): array => (array) $row)->all());

        return self::SUCCESS;
    }
}
