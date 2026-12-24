<?php

namespace Tests\Feature;

use App\Jobs\WhatsApp\ProcessWhatsAppWebhook;
use App\Jobs\WhatsApp\SendWhatsAppMessage;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\ConsentScope;
use App\Services\WhatsApp\ConsentService;
use App\Services\WhatsApp\ConsentStatus;
use App\Services\WhatsApp\NotificationOrchestrator;
use App\Services\WhatsApp\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WhatsAppIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whatsapp.enabled' => true,
            'whatsapp.graph_api_version' => 'v99.0',
            'whatsapp.access_token' => 'fake-access-token',
            'whatsapp.app_secret' => 'fake-app-secret',
            'whatsapp.verify_token' => 'fake-verify-token',
            'whatsapp.waba_id' => '123',
            'whatsapp.phone_number_id' => '456',
            'whatsapp.phone_hmac_key' => str_repeat('a', 64),
        ]);

        Http::preventStrayRequests();
    }

    public function test_webhook_verification_checks_token_and_returns_challenge(): void
    {
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=fake-verify-token&hub.challenge=123456')
            ->assertOk()->assertContent('123456');
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=invalid&hub.challenge=123456')
            ->assertForbidden();
        $this->postJson('/webhooks/whatsapp', ['object' => 'whatsapp_business_account'])->assertForbidden();
        $this->assertDatabaseCount('whatsapp_webhook_events', 0);
    }

    public function test_send_and_out_of_order_delivery_webhooks_are_idempotent(): void
    {
        Queue::fake([SendWhatsAppMessage::class, ProcessWhatsAppWebhook::class]);
        $contact = $this->setupRecipient();
        Http::fake(['graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.outbound']]])]);
        $message = $this->queueTest($contact);
        $this->assertSame($message->id, $this->queueTest($contact)->id);
        Queue::assertPushed(SendWhatsAppMessage::class, 1);

        app()->call([new SendWhatsAppMessage($message->id), 'handle']);
        app()->call([new SendWhatsAppMessage($message->id), 'handle']);
        Http::assertSentCount(1);
        $this->assertSame('accepted', $message->refresh()->status);
        $this->assertNull($message->delivered_at);
        $this->assertNotSame($contact->phone_number, DB::table('whatsapp_messages')->value('counterparty_phone_number'));

        $read = ['id' => 'wamid.outbound', 'status' => 'read', 'timestamp' => (string) now()->timestamp];
        $sent = ['id' => 'wamid.outbound', 'status' => 'sent', 'timestamp' => (string) now()->subSecond()->timestamp];
        $this->postWebhook(['statuses' => [$read]])->assertOk();
        $this->processPendingEvents();
        $this->postWebhook(['statuses' => [$sent, $read]])->assertOk();
        $this->processPendingEvents();

        $this->assertSame('read', $message->refresh()->status);
        $this->assertNotNull($message->delivered_at);
        $this->assertDatabaseCount('whatsapp_webhook_events', 2);
        $this->assertDatabaseCount('whatsapp_message_status_events', 2);
    }

    public function test_inbound_stop_is_encrypted_deduplicated_and_suppresses_queued_send(): void
    {
        Queue::fake([SendWhatsAppMessage::class, ProcessWhatsAppWebhook::class]);
        $contact = $this->setupRecipient();
        $message = $this->queueTest($contact);
        config(['whatsapp.enabled' => false]);
        $item = [
            'id' => 'wamid.inbound',
            'type' => 'text',
            'from' => ltrim($contact->phone_number, '+'),
            'timestamp' => (string) now()->timestamp,
            'text' => ['body' => ' STOP '],
        ];

        $this->postWebhook(['messages' => [$item]])->assertOk();
        $this->postWebhook(['messages' => [$item]])->assertOk();
        $this->processPendingEvents();

        config(['whatsapp.enabled' => true]);
        app()->call([new SendWhatsAppMessage($message->id), 'handle']);
        Http::assertNotSent(fn ($request): bool => str_ends_with($request->url(), '/messages'));
        $this->assertSame('suppressed', $message->refresh()->status);
        $this->assertNotNull($contact->refresh()->last_customer_message_at);
        $inbound = WhatsAppMessage::query()->where('direction', 'inbound')->sole();
        $this->assertSame(' STOP ', $inbound->content);
        $this->assertArrayNotHasKey('content', $inbound->toArray());
        $this->assertDatabaseHas('whatsapp_webhook_events', ['processing_status' => 'processed', 'payload' => null]);
        $this->assertDatabaseCount('whatsapp_consent_events', 2);
    }

    public function test_ambiguous_send_is_never_automatically_retried(): void
    {
        Queue::fake([SendWhatsAppMessage::class]);
        $contact = $this->setupRecipient();
        Http::fake(['graph.facebook.com/*/messages' => Http::failedConnection()]);
        $message = $this->queueTest($contact);

        app()->call([new SendWhatsAppMessage($message->id), 'handle']);
        app()->call([new SendWhatsAppMessage($message->id), 'handle']);
        $this->assertSame('outcome_unknown', $message->refresh()->status);
        $this->assertDatabaseCount('whatsapp_message_attempts', 1);
        Queue::assertPushed(SendWhatsAppMessage::class, 1);
    }

    public function test_deleted_user_cannot_receive_a_queued_send_and_consent_history_survives(): void
    {
        Queue::fake([SendWhatsAppMessage::class]);
        $contact = $this->setupRecipient();
        $message = $this->queueTest($contact);
        User::query()->findOrFail($contact->user_id)->delete();

        app()->call([new SendWhatsAppMessage($message->id), 'handle']);

        $this->assertSame('suppressed', $message->refresh()->status);
        $this->assertNull($contact->refresh()->user_id);
        $this->assertDatabaseHas('whatsapp_consent_events', ['contact_id' => $contact->id]);
        Http::assertNotSent(fn ($request): bool => str_ends_with($request->url(), '/messages'));
    }

    public function test_rate_limit_delay_and_permanent_failure(): void
    {
        Queue::fake([SendWhatsAppMessage::class]);
        $contact = $this->setupRecipient();
        Http::fake(['graph.facebook.com/*/messages' => Http::sequence()
            ->push(['error' => ['code' => 130429]], 429, ['Retry-After' => '120'])
            ->push(['error' => ['code' => 190, 'message' => 'secret details']], 401)]);
        $message = $this->queueTest($contact);

        app()->call([new SendWhatsAppMessage($message->id), 'handle']);
        $this->assertSame('queued', $message->refresh()->status);
        $this->assertTrue($message->scheduled_for->gte(now()->addSeconds(115)));
        $this->travel(121)->seconds();
        app()->call([new SendWhatsAppMessage($message->id), 'handle']);
        $this->assertSame('failed', $message->refresh()->status);
        $this->assertSame('190', $message->failure_code);
        $this->assertDatabaseCount('whatsapp_message_attempts', 2);
        Queue::assertPushed(SendWhatsAppMessage::class, 2);
    }

    private function setupRecipient(): WhatsAppContact
    {
        $user = User::factory()->create();
        config(['whatsapp.test_user_ids' => [(string) $user->id]]);
        $phone = '+12025550123';
        $contact = WhatsAppContact::query()->create([
            'user_id' => $user->id,
            'phone_number' => $phone,
            'phone_number_hmac' => PhoneNumber::fingerprint($phone),
            'locale' => 'en_US',
            'timezone' => 'UTC',
        ]);

        app(ConsentService::class)->record($contact->id, ConsentScope::Utility, ConsentStatus::OptedIn, 'test', []);
        Http::fake(['graph.facebook.com/*/message_templates*' => Http::response(['data' => [[
            'id' => '4321',
            'name' => 'test_template',
            'language' => 'en_US',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
            'components' => [['type' => 'BODY', 'text' => 'Example notification']],
        ]]])]);
        $this->artisan('whatsapp:templates:sync')->assertSuccessful();

        return $contact;
    }

    private function queueTest(WhatsAppContact $contact): WhatsAppMessage
    {
        return app(NotificationOrchestrator::class)->queueTest($contact->user_id, 'test_template', 'test-request');
    }

    /** @param array<string, mixed> $parts */
    private function postWebhook(array $parts): TestResponse
    {
        $payload = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [['id' => '123', 'changes' => [[
                'field' => 'messages',
                'value' => ['metadata' => ['phone_number_id' => '456']] + $parts,
            ]]]],
        ], JSON_THROW_ON_ERROR);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'fake-app-secret'),
        ], $payload);
    }

    private function processPendingEvents(): void
    {
        foreach (DB::table('whatsapp_webhook_events')->where('processing_status', 'pending')->pluck('id') as $id) {
            app()->call([new ProcessWhatsAppWebhook($id), 'handle']);
        }
    }
}
