<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property array<string, mixed>|null $payload */
class WhatsAppWebhookEvent extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_webhook_events';

    protected $guarded = ['id'];

    protected $hidden = ['payload', 'payload_hmac', 'deduplication_key'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'encrypted:array'];
    }
}
