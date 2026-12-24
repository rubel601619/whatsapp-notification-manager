<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Requests\WhatsApp\RecordConsentRequest;
use App\Services\WhatsApp\ConsentScope;
use App\Services\WhatsApp\ConsentService;
use App\Services\WhatsApp\ConsentStatus;
use App\Services\WhatsApp\WhatsAppCloudClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class WhatsAppAdminController
{
    private const MESSAGE_COLUMNS = [
        'id', 'direction', 'status', 'event_key', 'contact_id', 'counterparty_phone_last4',
        'template_name_snapshot', 'template_language_snapshot', 'created_at',
    ];

    private const CONTACT_COLUMNS = [
        'id', 'user_id', 'display_phone_last4', 'locale', 'timezone', 'recipient_status', 'last_customer_message_at',
    ];

    private const STATUSES = [
        'queued', 'sending', 'accepted', 'sent', 'delivered', 'read', 'received',
        'failed', 'outcome_unknown', 'cancelled', 'suppressed',
    ];

    public function overview(WhatsAppCloudClient $client): Response
    {
        $since = now()->subDay();
        $outbound = DB::table('whatsapp_messages')->where('direction', 'outbound');
        $webhooks = DB::table('whatsapp_webhook_events');

        return Inertia::render('whatsapp/Overview', [
            'sendingEnabled' => config()->boolean('whatsapp.enabled'),
            'senderConfigured' => $client->ready() && ctype_digit(config()->string('whatsapp.waba_id')),
            'webhookConfigured' => config()->string('whatsapp.app_secret') !== '' && config()->string('whatsapp.verify_token') !== '',
            'lastWebhookAt' => (clone $webhooks)->max('received_at'),
            'lastProcessedWebhookAt' => (clone $webhooks)->where('processing_status', 'processed')->max('processed_at'),
            'pendingWebhooks' => (clone $webhooks)->where('processing_status', 'pending')->count(),
            'failedWebhooks' => (clone $webhooks)->where('processing_status', 'failed')->count(),
            'dueMessages' => DB::table('whatsapp_messages')->where('status', 'queued')->where('scheduled_for', '<=', now())->count(),
            'deliveryCount' => (clone $outbound)->whereIn('status', ['delivered', 'read'])->where('delivered_at', '>=', $since)->count(),
            'failureCount' => (clone $outbound)->where('status', 'failed')->where('failed_at', '>=', $since)->count()
                + (clone $outbound)->where('status', 'outcome_unknown')->where('updated_at', '>=', $since)->count(),
            'recentMessages' => DB::table('whatsapp_messages')->latest('created_at')->orderByDesc('id')->limit(5)->get(self::MESSAGE_COLUMNS),
        ]);
    }

    public function messages(Request $request): Response
    {
        $filters = $request->validate([
            'direction' => ['nullable', Rule::in(['outbound', 'inbound'])],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'event' => ['nullable', 'string', 'max:100'],
            'template' => ['nullable', 'string', 'max:512'],
            'locale' => ['nullable', 'string', 'max:16'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), ['after_or_equal:from'])],
        ]);

        $query = DB::table('whatsapp_messages');
        foreach (['direction' => 'direction', 'status' => 'status', 'event' => 'event_key', 'template' => 'template_name_snapshot', 'locale' => 'template_language_snapshot'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }

        if (isset($filters['from'])) {
            $query->where('created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (isset($filters['to'])) {
            $query->where('created_at', '<', CarbonImmutable::parse($filters['to'], 'UTC')->addDay());
        }

        return Inertia::render('whatsapp/Messages', [
            'messages' => $query->latest('created_at')->orderByDesc('id')->simplePaginate(25, self::MESSAGE_COLUMNS)->appends($filters),
            'filters' => $filters,
            'statuses' => self::STATUSES,
        ]);
    }

    public function message(string $message): Response
    {
        $row = DB::table('whatsapp_messages')->where('id', $message)->first([
            ...self::MESSAGE_COLUMNS, 'failure_code', 'scheduled_for', 'accepted_at', 'sent_at', 'delivered_at', 'read_at',
        ]);
        abort_if($row === null, 404);

        return Inertia::render('whatsapp/MessageDetail', [
            'message' => $row,
            'attempts' => DB::table('whatsapp_message_attempts')->where('message_id', $message)->orderBy('attempt_number')->get([
                'attempt_number', 'outcome', 'http_status', 'provider_error_code', 'started_at', 'finished_at', 'next_retry_at',
            ]),
            'events' => DB::table('whatsapp_message_status_events')->where('message_id', $message)
                ->latest('provider_timestamp')->orderByDesc('id')->simplePaginate(25, ['id', 'status', 'provider_timestamp', 'error_code']),
            'actions' => DB::table('whatsapp_message_actions')->where('message_id', $message)->orderBy('id')->get([
                'id', 'actor_user_id', 'action', 'created_at',
            ]),
        ]);
    }

    public function cancel(Request $request, string $message): RedirectResponse
    {
        DB::transaction(function () use ($request, $message): void {
            $row = DB::table('whatsapp_messages')->where('id', $message)->lockForUpdate()->first(['id', 'direction', 'status']);
            abort_if($row === null, 404);

            if ($row->direction !== 'outbound' || $row->status !== 'queued') {
                throw ValidationException::withMessages(['cancel' => 'Only a queued outbound message can be cancelled.']);
            }

            $now = now();
            DB::table('whatsapp_messages')->where('id', $message)->update([
                'status' => 'cancelled', 'scheduled_for' => null, 'updated_at' => $now,
            ]);
            DB::table('whatsapp_message_actions')->insert([
                'message_id' => $message, 'actor_user_id' => $request->user()?->id,
                'action' => 'cancelled', 'created_at' => $now,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Queued message cancelled.']);

        return to_route('whatsapp.message', $message);
    }

    public function contacts(): Response
    {
        return Inertia::render('whatsapp/Contacts', [
            'contacts' => DB::table('whatsapp_contacts')->orderByDesc('id')->simplePaginate(25, self::CONTACT_COLUMNS),
        ]);
    }

    public function contact(string $contact): Response
    {
        $row = DB::table('whatsapp_contacts')->where('id', $contact)->first(self::CONTACT_COLUMNS);
        abort_if($row === null, 404);

        return Inertia::render('whatsapp/ContactDetail', [
            'contact' => $row,
            'scopes' => array_column(ConsentScope::cases(), 'value'),
            'consents' => DB::table('whatsapp_contact_consents')->where('contact_id', $contact)->pluck('status', 'scope')->all(),
            'events' => DB::table('whatsapp_consent_events')->where('contact_id', $contact)->latest('occurred_at')
                ->orderByDesc('id')->simplePaginate(25, ['id', 'scope', 'state', 'source', 'actor_user_id', 'occurred_at']),
        ]);
    }

    public function consent(RecordConsentRequest $request, string $contact, ConsentService $consent): RedirectResponse
    {
        DB::transaction(function () use ($request, $contact, $consent): void {
            $row = DB::table('whatsapp_contacts')->where('id', $contact)->lockForUpdate()->first(['user_id']);
            abort_if($row === null, 404);

            if ($row->user_id === null) {
                throw ValidationException::withMessages(['reference' => 'This contact is detached from its application user.']);
            }

            $consent->record(
                (int) $contact,
                ConsentScope::from($request->string('scope')->toString()),
                ConsentStatus::from($request->string('state')->toString()),
                'admin',
                ['reference' => $request->string('reference')->toString()],
                $request->user()?->id,
            );
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Consent decision recorded.']);

        return to_route('whatsapp.contact', $contact);
    }

    public function templates(): Response
    {
        return Inertia::render('whatsapp/Templates', [
            'templates' => DB::table('whatsapp_templates')->where('waba_id', config()->string('whatsapp.waba_id'))
                ->orderBy('name')->orderBy('language')->simplePaginate(25, ['id', 'name', 'language', 'category', 'status', 'last_synced_at']),
        ]);
    }
}
