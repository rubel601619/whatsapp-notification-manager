<?php

namespace Tests\Feature;

use App\Jobs\WhatsApp\SendWhatsAppMessage;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WhatsAppAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_management_requires_an_allowlisted_verified_user(): void
    {
        $this->get(route('whatsapp.overview'))->assertRedirect(route('login'));
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('whatsapp.overview'))->assertForbidden();
        $this->get(route('whatsapp.message', Str::uuid()->toString()))->assertForbidden();
        $this->post(route('whatsapp.consent', 999))->assertForbidden();
        $this->post(route('whatsapp.cancel', Str::uuid()->toString()))->assertForbidden();

        $unverified = User::factory()->unverified()->create();
        config(['whatsapp.admin_user_ids' => [(string) $unverified->id]]);
        $this->actingAs($unverified)->get(route('whatsapp.overview'))->assertRedirect(route('verification.notice'));
    }

    public function test_admin_can_filter_messages_and_browser_props_exclude_sensitive_values(): void
    {
        $admin = $this->admin();
        config(['whatsapp.access_token' => 'test-server-only-token']);
        $accepted = $this->message('accepted');
        $this->message('delivered');

        $this->actingAs($admin)->get(route('whatsapp.overview'))
            ->assertInertia(fn (Assert $page) => $page->component('whatsapp/Overview')
                ->where('auth.canManageWhatsApp', true)
                ->where('deliveryCount', 1)
                ->missing('access_token'))
            ->assertDontSee('test-server-only-token');

        $this->get(route('whatsapp.messages', ['status' => 'accepted', 'from' => now()->toDateString(), 'to' => now()->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page->component('whatsapp/Messages')
                ->has('messages.data', 1)
                ->where('messages.data.0.id', $accepted->id)
                ->where('messages.data.0.counterparty_phone_last4', '0123')
                ->missing('messages.data.0.counterparty_phone_number')
                ->missing('messages.data.0.template_parameters')
                ->missing('messages.data.0.content'));

        $this->get(route('whatsapp.message', $accepted->id))
            ->assertInertia(fn (Assert $page) => $page->component('whatsapp/MessageDetail')
                ->where('message.status', 'accepted')
                ->missing('message.meta_message_id')
                ->missing('message.content'))
            ->assertDontSee('private-body-text');
    }

    public function test_recording_consent_validates_the_reference_and_records_the_admin(): void
    {
        $admin = $this->admin();
        $contact = WhatsAppContact::query()->create([
            'user_id' => User::factory()->create()->id,
            'phone_number' => '+12025550123',
            'phone_number_hmac' => str_repeat('a', 64),
            'display_phone_last4' => '0123',
            'locale' => 'en_US',
            'timezone' => 'UTC',
        ]);
        $payload = ['scope' => 'utility', 'state' => 'opted_in', 'reference' => 'verified-consent-01'];

        $this->actingAs($admin)->postJson(route('whatsapp.consent', $contact->id), [...$payload, 'reference' => 'a reference with spaces'])
            ->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->assertDatabaseCount('whatsapp_consent_events', 0);

        $this->post(route('whatsapp.consent', $contact->id), $payload)->assertRedirect(route('whatsapp.contact', $contact->id));
        $this->assertDatabaseHas('whatsapp_contact_consents', ['contact_id' => $contact->id, 'scope' => 'utility', 'status' => 'opted_in']);
        $this->assertDatabaseHas('whatsapp_consent_events', ['contact_id' => $contact->id, 'actor_user_id' => $admin->id, 'source' => 'admin']);
        $this->get(route('whatsapp.contact', $contact->id))
            ->assertInertia(fn (Assert $page) => $page->component('whatsapp/ContactDetail')
                ->where('consents.utility', 'opted_in')
                ->missing('events.data.0.evidence')
                ->missing('contact.phone_number'));
    }

    public function test_cancellation_is_audited_and_a_delayed_worker_does_not_send(): void
    {
        Http::fake();
        $admin = $this->admin();
        $queued = $this->message('queued');
        $inFlight = $this->message('sending');

        $this->actingAs($admin)->post(route('whatsapp.cancel', $queued->id))->assertRedirect(route('whatsapp.message', $queued->id));
        $this->assertSame('cancelled', $queued->refresh()->status);
        $this->assertDatabaseHas('whatsapp_message_actions', ['message_id' => $queued->id, 'actor_user_id' => $admin->id, 'action' => 'cancelled']);

        $this->postJson(route('whatsapp.cancel', $queued->id))->assertUnprocessable();
        $this->postJson(route('whatsapp.cancel', $inFlight->id))->assertUnprocessable();
        $this->assertDatabaseCount('whatsapp_message_actions', 1);
        app()->call([new SendWhatsAppMessage($queued->id), 'handle']);
        Http::assertNothingSent();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        config(['whatsapp.admin_user_ids' => [(string) $admin->id]]);

        return $admin;
    }

    private function message(string $status): WhatsAppMessage
    {
        return WhatsAppMessage::query()->create([
            'direction' => 'outbound',
            'status' => $status,
            'delivered_at' => $status === 'delivered' ? now() : null,
            'counterparty_phone_number' => '+12025550123',
            'counterparty_phone_hmac' => str_repeat('a', 64),
            'counterparty_phone_last4' => '0123',
            'template_parameters' => ['private-template-text'],
            'content' => 'private-body-text',
        ]);
    }
}
