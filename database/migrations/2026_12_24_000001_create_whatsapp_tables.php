<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->text('phone_number');
            $table->char('phone_number_hmac', 64)->unique();
            $table->char('display_phone_last4', 4)->nullable();
            $table->string('locale', 16);
            $table->string('timezone', 64);
            $table->string('recipient_status', 32)->default('active')->index();
            $table->timestamp('last_customer_message_at')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_contact_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('whatsapp_contacts')->restrictOnDelete();
            $table->string('scope', 32);
            $table->string('status', 32)->default('unknown');
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('opted_out_at')->nullable();
            $table->timestamps();
            $table->unique(['contact_id', 'scope']);
            $table->index(['scope', 'status']);
        });

        Schema::create('whatsapp_consent_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('whatsapp_contacts')->restrictOnDelete();
            $table->string('state', 32);
            $table->string('scope', 32)->default('all');
            $table->string('source', 64);
            $table->json('evidence')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at');
            $table->index(['contact_id', 'occurred_at']);
            $table->index(['state', 'occurred_at']);
        });

        Schema::create('whatsapp_notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('whatsapp_contacts')->restrictOnDelete();
            $table->string('event_key', 100);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['contact_id', 'event_key'], 'wa_contact_event_unique');
        });

        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('meta_template_id', 100)->nullable()->unique();
            $table->string('waba_id', 100);
            $table->string('name', 512);
            $table->string('language', 16);
            $table->string('category', 32);
            $table->string('status', 32)->default('draft');
            $table->json('parameter_schema');
            $table->json('components_snapshot')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['name', 'language']);
            $table->index(['status', 'category']);
        });

        Schema::create('whatsapp_webhook_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('deduplication_key', 64)->unique('wa_webhook_unique');
            $table->string('event_type', 100);
            $table->string('provider_object_id', 255)->nullable()->index();
            $table->boolean('signature_valid')->default(true);
            $table->longText('payload')->nullable();
            $table->char('payload_hmac', 64);
            $table->string('processing_status', 32)->default('pending');
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->index(['processing_status', 'received_at'], 'wa_webhook_pending_idx');
            $table->index(['event_type', 'received_at']);
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('contact_id')->nullable()->constrained('whatsapp_contacts')->restrictOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('whatsapp_templates')->restrictOnDelete();
            $table->foreignUuid('origin_webhook_event_id')->nullable()->constrained('whatsapp_webhook_events')->restrictOnDelete();
            $table->text('counterparty_phone_number');
            $table->char('counterparty_phone_hmac', 64);
            $table->char('counterparty_phone_last4', 4)->nullable();
            $table->string('direction', 16);
            $table->string('status', 32);
            $table->string('event_key', 100)->nullable();
            $table->string('source_type', 100)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->char('idempotency_key', 64)->nullable()->unique();
            $table->string('meta_message_id', 255)->nullable()->unique();
            $table->string('sender_phone_number_id', 100)->nullable();
            $table->string('template_name_snapshot', 512)->nullable();
            $table->string('template_language_snapshot', 16)->nullable();
            $table->longText('template_parameters')->nullable();
            $table->string('message_type', 32)->default('template');
            $table->longText('content')->nullable();
            $table->string('reply_to_meta_message_id', 255)->nullable();
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('suppressed_at')->nullable();
            $table->string('failure_code', 100)->nullable();
            $table->string('failure_summary', 500)->nullable();
            $table->timestamps();
            $table->index(['contact_id', 'created_at']);
            $table->index(['counterparty_phone_hmac', 'created_at'], 'wa_phone_history_idx');
            $table->index(['direction', 'status', 'created_at']);
            $table->index(['event_key', 'created_at']);
            $table->index(['source_type', 'source_id']);
            $table->index(['status', 'scheduled_for']);
        });

        Schema::create('whatsapp_message_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('message_id')->constrained('whatsapp_messages')->restrictOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->string('outcome', 32);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('provider_error_code', 100)->nullable();
            $table->string('error_summary', 500)->nullable();
            $table->string('request_id', 255)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('created_at');
            $table->unique(['message_id', 'attempt_number'], 'wa_message_attempt_unique');
            $table->index(['outcome', 'created_at']);
        });

        Schema::create('whatsapp_message_status_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('message_id')->constrained('whatsapp_messages')->restrictOnDelete();
            $table->foreignUuid('webhook_event_id')->nullable()->constrained('whatsapp_webhook_events')->restrictOnDelete();
            $table->string('status', 32);
            $table->timestamp('provider_timestamp')->nullable();
            $table->string('error_code', 100)->nullable();
            $table->string('error_summary', 500)->nullable();
            $table->timestamp('created_at');
            $table->unique(['webhook_event_id', 'message_id', 'status'], 'wa_message_status_unique');
            $table->index(['message_id', 'provider_timestamp'], 'wa_message_timeline_idx');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_message_status_events');
        Schema::dropIfExists('whatsapp_message_attempts');
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_webhook_events');
        Schema::dropIfExists('whatsapp_templates');
        Schema::dropIfExists('whatsapp_notification_preferences');
        Schema::dropIfExists('whatsapp_consent_events');
        Schema::dropIfExists('whatsapp_contact_consents');
        Schema::dropIfExists('whatsapp_contacts');
    }
};
