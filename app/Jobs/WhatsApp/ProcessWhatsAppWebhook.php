<?php

namespace App\Jobs\WhatsApp;

use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsApp\ConsentScope;
use App\Services\WhatsApp\ConsentService;
use App\Services\WhatsApp\ConsentStatus;
use App\Services\WhatsApp\PhoneNumber;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProcessWhatsAppWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public string $eventId) {}

    public function handle(ConsentService $consent): void
    {
        DB::transaction(function () use ($consent): void {
            $event = WhatsAppWebhookEvent::query()->lockForUpdate()->findOrFail($this->eventId);
            if ($event->processing_status !== 'pending' || ! $event->payload) {
                return;
            }

            $timestamp = (int) $event->payload['timestamp'];
            $occurredAt = CarbonImmutable::createFromTimestampUTC($timestamp);
            $status = $occurredAt->gt(now()->addMinutes(5)) ? 'ignored' : match ($event->event_type) {
                'status' => $this->applyStatus($event, $occurredAt),
                'inbound' => $this->recordInbound($event, $occurredAt, $consent),
                default => 'ignored',
            };

            if ($status !== 'pending') {
                $event->update(['processing_status' => $status, 'processed_at' => now(), 'payload' => null]);
            } else {
                $event->touch();
            }
        }, 3);
    }

    public function failed(): void
    {
        WhatsAppWebhookEvent::query()->whereKey($this->eventId)->where('processing_status', 'pending')
            ->update(['processing_status' => 'failed', 'last_error' => 'Webhook processing attempts exhausted.']);
    }

    private function applyStatus(WhatsAppWebhookEvent $event, CarbonImmutable $at): string
    {
        $message = WhatsAppMessage::query()->where('direction', 'outbound')
            ->where('meta_message_id', $event->provider_object_id)->lockForUpdate()->first();
        if ($message === null) {
            // The webhook may arrive before the send job commits the provider ID.
            return $event->created_at?->lt(now()->subMinutes(15)) ? 'ignored' : 'pending';
        }

        $payload = $event->payload ?? [];
        $status = $payload['status'] ?? '';
        $ranking = ['accepted' => 0, 'sent' => 1, 'failed' => 2, 'delivered' => 3, 'read' => 4];
        if (! is_string($status) || ! isset($ranking[$status]) || $status === 'accepted') {
            return 'ignored';
        }

        $error = is_int($payload['error_code'] ?? null) ? (string) $payload['error_code'] : null;
        DB::table('whatsapp_message_status_events')->insert([
            'message_id' => $message->id,
            'webhook_event_id' => $event->id,
            'status' => $status,
            'provider_timestamp' => $at,
            'error_code' => $error,
            'created_at' => now(),
        ]);

        $column = $status.'_at';
        $existing = $message->getAttribute($column);
        if ($existing === null || $at->lt($existing)) {
            $message->setAttribute($column, $at);
        }

        if ($status === 'read' && ($message->delivered_at === null || $at->lt($message->delivered_at))) {
            $message->delivered_at = $at;
        }

        if ($ranking[$status] > ($ranking[$message->status] ?? 0)) {
            $message->status = $status;
            $message->failure_code = $status === 'failed' ? ($error ?? 'provider_delivery_failed') : null;
        }

        $message->save();

        return 'processed';
    }

    private function recordInbound(WhatsAppWebhookEvent $event, CarbonImmutable $at, ConsentService $consent): string
    {
        $payload = $event->payload ?? [];
        $sender = $payload['from'] ?? null;
        $id = $event->provider_object_id;
        if (! is_string($sender) || $id === null || ! ctype_digit($sender)) {
            return 'ignored';
        }

        try {
            $phone = PhoneNumber::normalize('+'.$sender);
        } catch (DomainException) {
            return 'ignored';
        }

        $fingerprint = PhoneNumber::fingerprint($phone);
        $contact = WhatsAppContact::query()->where('phone_number_hmac', $fingerprint)->lockForUpdate()->first();
        $type = $payload['type'] ?? null;
        $body = is_string($payload['body'] ?? null) ? mb_substr($payload['body'], 0, 4096) : null;
        $replyTo = $payload['reply_to'] ?? null;

        $message = WhatsAppMessage::query()->createOrFirst(['meta_message_id' => $id], [
            'contact_id' => $contact?->id,
            'origin_webhook_event_id' => $event->id,
            'counterparty_phone_number' => $phone,
            'counterparty_phone_hmac' => $fingerprint,
            'counterparty_phone_last4' => substr($phone, -4),
            'direction' => 'inbound',
            'status' => 'received',
            'message_type' => is_string($type) && preg_match('/^[a-z_]{1,32}$/D', $type) ? $type : 'unknown',
            'content' => $body,
            'reply_to_meta_message_id' => is_string($replyTo) && strlen($replyTo) <= 255 ? $replyTo : null,
        ]);

        if ($message->wasRecentlyCreated && $contact !== null && ! in_array($type, ['system', 'unsupported'], true)) {
            if ($contact->last_customer_message_at === null || $at->gt($contact->last_customer_message_at)) {
                $contact->update(['last_customer_message_at' => $at]);
            }

            $keywords = array_map(mb_strtolower(...), config()->array('whatsapp.optout_keywords'));
            if ($type === 'text' && $body !== null && in_array(mb_strtolower(trim($body)), $keywords, true)) {
                $consent->record($contact->id, ConsentScope::All, ConsentStatus::OptedOut, 'webhook_keyword', [
                    'webhook_event_id' => $event->id,
                ]);
            }
        }

        return 'processed';
    }
}
