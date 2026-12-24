<?php

namespace App\Jobs\WhatsApp;

use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\NotificationOrchestrator;
use App\Services\WhatsApp\SendResult;
use App\Services\WhatsApp\WhatsAppCloudClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 40;

    public function __construct(public string $messageId) {}

    public function handle(NotificationOrchestrator $orchestrator, WhatsAppCloudClient $client): void
    {
        $claim = DB::transaction(function () use ($orchestrator): ?array {
            $message = WhatsAppMessage::query()->lockForUpdate()->findOrFail($this->messageId);
            if ($message->direction !== 'outbound' || $message->status !== 'queued'
                || $message->scheduled_for?->isFuture()) {
                return null;
            }

            $contact = WhatsAppContact::query()->lockForUpdate()->find($message->contact_id);
            $template = DB::table('whatsapp_templates')->where('id', $message->template_id)->first();
            if (! config()->boolean('whatsapp.enabled') || $message->event_key !== NotificationOrchestrator::TEST_EVENT
                || $message->sender_phone_number_id !== config()->string('whatsapp.phone_number_id')
                || $contact === null || $contact->phone_number_hmac !== $message->counterparty_phone_hmac
                || $contact->locale !== $message->template_language_snapshot
                || $template?->name !== $message->template_name_snapshot
                || $template?->language !== $message->template_language_snapshot
                || ! $orchestrator->eligible($contact, $template, $message->template_parameters ?? [])) {
                $message->update(['status' => 'suppressed', 'suppressed_at' => now(), 'failure_code' => 'no_longer_eligible']);

                return null;
            }

            $attempt = ((int) DB::table('whatsapp_message_attempts')->where('message_id', $message->id)->max('attempt_number')) + 1;
            if ($attempt > 3 || $message->created_at?->lt(now()->subMinutes(15))) {
                $message->update(['status' => 'failed', 'failed_at' => now(), 'failure_code' => 'retry_window_closed']);

                return null;
            }

            $message->update(['status' => 'sending']);
            $attemptId = DB::table('whatsapp_message_attempts')->insertGetId([
                'message_id' => $message->id,
                'attempt_number' => $attempt,
                'outcome' => 'unknown',
                'started_at' => now(),
                'created_at' => now(),
            ]);

            return [$message, $attempt, $attemptId];
        });

        if ($claim === null) {
            return;
        }

        [$message, $attempt, $attemptId] = $claim;
        $result = $client->send($message);
        $this->finishAttempt($result, $attempt, $attemptId);
    }

    private function finishAttempt(SendResult $result, int $attempt, int $attemptId): void
    {
        DB::transaction(function () use ($result, $attempt, $attemptId): void {
            $message = WhatsAppMessage::query()->lockForUpdate()->findOrFail($this->messageId);
            $delay = max($result->retryAfter, 10 * 2 ** ($attempt - 1) + random_int(0, 5));
            $next = $result->retryable && $attempt < 3 && $delay < 900
                && $message->created_at?->copy()->addMinutes(15)->gte(now()->addSeconds($delay))
                    ? now()->addSeconds($delay)
                    : null;

            $outcome = match (true) {
                $result->messageId !== null => 'accepted',
                $result->uncertain => 'unknown',
                $result->retryable => 'transient_failure',
                default => 'permanent_failure',
            };

            DB::table('whatsapp_message_attempts')->where('id', $attemptId)->update([
                'outcome' => $outcome,
                'http_status' => $result->httpStatus,
                'provider_error_code' => $result->code,
                'finished_at' => now(),
                'next_retry_at' => $next,
            ]);

            $message->update([
                'status' => match (true) {
                    $result->messageId !== null => 'accepted',
                    $result->uncertain => 'outcome_unknown',
                    $next !== null => 'queued',
                    default => 'failed',
                },
                'meta_message_id' => $result->messageId,
                'accepted_at' => $result->messageId !== null ? now() : null,
                'scheduled_for' => $next,
                'failure_code' => $result->code,
                'failed_at' => $result->messageId === null && ! $result->uncertain && $next === null ? now() : null,
            ]);

            if ($next !== null) {
                self::dispatch($message->id)->onQueue(config()->string('whatsapp.queue'))->delay($next)->afterCommit();
            }
        });
    }
}
