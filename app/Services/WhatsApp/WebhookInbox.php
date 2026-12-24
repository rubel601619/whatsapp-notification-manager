<?php

namespace App\Services\WhatsApp;

use App\Jobs\WhatsApp\ProcessWhatsAppWebhook;
use App\Models\WhatsAppWebhookEvent;
use Illuminate\Support\Facades\DB;

final class WebhookInbox
{
    /** @param array<mixed> $payload */
    public function store(array $payload, string $secret): void
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return;
        }

        $waba = config()->string('whatsapp.waba_id');
        $phone = config()->string('whatsapp.phone_number_id');
        if ($waba === '' || $phone === '') {
            return;
        }

        DB::transaction(function () use ($payload, $secret, $waba, $phone): void {
            foreach ((array) ($payload['entry'] ?? []) as $entry) {
                if (! is_array($entry) || ($entry['id'] ?? null) !== $waba) {
                    continue;
                }

                foreach ((array) ($entry['changes'] ?? []) as $change) {
                    $value = is_array($change) && ($change['field'] ?? null) === 'messages' ? ($change['value'] ?? null) : null;
                    if (! is_array($value) || data_get($value, 'metadata.phone_number_id') !== $phone) {
                        continue;
                    }

                    foreach (['messages' => 'inbound', 'statuses' => 'status'] as $group => $type) {
                        foreach ((array) ($value[$group] ?? []) as $item) {
                            if (is_array($item)) {
                                $this->storeItem($item, $type, $phone, $secret);
                            }
                        }
                    }
                }
            }
        });
    }

    /** @param array<string, mixed> $item */
    private function storeItem(array $item, string $type, string $phone, string $secret): void
    {
        $id = $item['id'] ?? null;
        $status = $item['status'] ?? '';
        $timestamp = $item['timestamp'] ?? null;
        if (! is_string($id) || ! str_starts_with($id, 'wamid.') || strlen($id) > 255
            || ! is_string($status) || ! is_string($timestamp) || ! preg_match('/^[0-9]{1,10}$/D', $timestamp)
            || ($type === 'status' && ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true))) {
            return;
        }

        $item = array_intersect_key($item, array_flip(['id', 'status', 'timestamp', 'from', 'type']))
            + [
                'body' => data_get($item, 'text.body'),
                'reply_to' => data_get($item, 'context.id'),
                'error_code' => data_get($item, 'errors.0.code'),
            ];
        $key = hash('sha256', json_encode([$phone, $type, $id, $type === 'status' ? [$status, $timestamp] : null], JSON_THROW_ON_ERROR));
        $event = WhatsAppWebhookEvent::query()->createOrFirst(['deduplication_key' => $key], [
            'event_type' => $type,
            'provider_object_id' => $id,
            'payload' => $item,
            'payload_hmac' => hash_hmac('sha256', json_encode($item, JSON_THROW_ON_ERROR), $secret),
            'received_at' => now(),
        ]);

        if ($event->wasRecentlyCreated) {
            ProcessWhatsAppWebhook::dispatch($event->id)->onQueue(config()->string('whatsapp.queue').'-webhooks')->afterCommit();
        }
    }
}
