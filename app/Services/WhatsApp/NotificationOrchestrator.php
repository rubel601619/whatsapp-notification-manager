<?php

namespace App\Services\WhatsApp;

use App\Jobs\WhatsApp\SendWhatsAppMessage;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use DomainException;
use Illuminate\Support\Facades\DB;
use stdClass;

final class NotificationOrchestrator
{
    public const TEST_EVENT = 'whatsapp.test';

    public function __construct(private ConsentService $consent, private WhatsAppCloudClient $client) {}

    /** @param list<string> $parameters */
    public function queueTest(int $userId, string $templateName, string $requestKey, array $parameters = []): WhatsAppMessage
    {
        if (! config()->boolean('whatsapp.enabled') || ! $this->client->ready()) {
            throw new DomainException('Configure Meta credentials and enable WhatsApp sending first.');
        }

        return DB::transaction(function () use ($userId, $templateName, $requestKey, $parameters): WhatsAppMessage {
            $contact = WhatsAppContact::query()->where('user_id', $userId)->lockForUpdate()->first();
            if ($contact === null) {
                throw new DomainException('The selected user has no WhatsApp contact.');
            }

            $key = hash('sha256', json_encode([app()->environment(), self::TEST_EVENT, $userId, $requestKey], JSON_THROW_ON_ERROR));
            $message = WhatsAppMessage::query()->where('idempotency_key', $key)->first();
            if ($message !== null) {
                return $message;
            }

            $template = DB::table('whatsapp_templates')->where('name', $templateName)->where('language', $contact->locale)->first();
            if (! $this->eligible($contact, $template, $parameters)) {
                throw new DomainException('Check the test allowlist, recipient status, consent, and approved template for the contact locale.');
            }

            $message = WhatsAppMessage::query()->createOrFirst(['idempotency_key' => $key], [
                'contact_id' => $contact->id,
                'template_id' => $template->id,
                'counterparty_phone_number' => $contact->phone_number,
                'counterparty_phone_hmac' => $contact->phone_number_hmac,
                'counterparty_phone_last4' => $contact->display_phone_last4,
                'direction' => 'outbound',
                'status' => 'queued',
                'event_key' => self::TEST_EVENT,
                'sender_phone_number_id' => config()->string('whatsapp.phone_number_id'),
                'template_name_snapshot' => $template->name,
                'template_language_snapshot' => $template->language,
                'template_parameters' => $parameters,
                'queued_at' => now(),
                'scheduled_for' => now(),
            ]);
            if ($message->wasRecentlyCreated) {
                SendWhatsAppMessage::dispatch($message->id)->onQueue(config()->string('whatsapp.queue'))->afterCommit();
            }

            return $message;
        });
    }

    /** @param array<int, string> $parameters */
    public function eligible(WhatsAppContact $contact, ?stdClass $template, array $parameters): bool
    {
        if ($contact->recipient_status !== 'active'
            || ! in_array((string) $contact->user_id, config()->array('whatsapp.test_user_ids'), true)
            || $template === null || $template->status !== 'approved'
            || $template->waba_id !== config()->string('whatsapp.waba_id')) {
            return false;
        }

        $category = ConsentScope::tryFrom($template->category);
        $expected = json_decode($template->parameter_schema, true)['body_text_count'] ?? null;
        if ($category === null || ! is_int($expected) || $expected !== count($parameters)
            || ! $this->consent->permits($contact->id, $category)) {
            return false;
        }

        foreach ($parameters as $text) {
            if (trim($text) === '' || mb_strlen($text) > 1024 || preg_match('/[\r\n\t]| {5}/', $text)) {
                return false;
            }
        }

        return ! DB::table('whatsapp_notification_preferences')->where([
            'contact_id' => $contact->id,
            'event_key' => self::TEST_EVENT,
            'enabled' => false,
        ])->exists();
    }
}
