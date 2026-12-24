<?php

namespace App\Console\Commands;

use App\Jobs\WhatsApp\ProcessWhatsAppWebhook;
use App\Jobs\WhatsApp\SendWhatsAppMessage;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppWebhookEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class WhatsAppRecoverCommand extends Command
{
    protected $signature = 'whatsapp:recover';

    protected $description = 'Recover pending WhatsApp work and flag interrupted sends for review';

    public function handle(): int
    {
        $queue = config()->string('whatsapp.queue');

        WhatsAppWebhookEvent::query()->where('processing_status', 'pending')
            ->where('updated_at', '<=', now()->subMinute())->orderBy('updated_at')->limit(100)
            ->pluck('id')->each(fn (string $id) => ProcessWhatsAppWebhook::dispatch($id)->onQueue($queue.'-webhooks'));

        $stale = now()->subMinutes(2);
        WhatsAppMessage::query()->where('status', 'queued')->where('scheduled_for', '<=', $stale)
            ->orderBy('scheduled_for')->limit(100)->pluck('id')
            ->each(fn (string $id) => SendWhatsAppMessage::dispatch($id)->onQueue($queue));

        WhatsAppMessage::query()->where('status', 'sending')->where('updated_at', '<=', $stale)
            ->orderBy('updated_at')->limit(100)->pluck('id')->each(function (string $id) use ($stale): void {
                DB::transaction(function () use ($id, $stale): void {
                    $changed = WhatsAppMessage::query()->whereKey($id)->where('status', 'sending')
                        ->where('updated_at', '<=', $stale)->update([
                            'status' => 'outcome_unknown',
                            'failure_code' => 'send_interrupted',
                            'scheduled_for' => null,
                        ]);

                    if ($changed) {
                        DB::table('whatsapp_message_attempts')->where('message_id', $id)->whereNull('finished_at')
                            ->update(['finished_at' => now(), 'provider_error_code' => 'send_interrupted']);
                    }
                });
            });

        return self::SUCCESS;
    }
}
