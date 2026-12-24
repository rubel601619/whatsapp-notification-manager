<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property array<int, string>|null $template_parameters
 * @property CarbonImmutable|null $scheduled_for
 */
class WhatsAppMessage extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_messages';

    protected $guarded = ['id'];

    protected $hidden = [
        'counterparty_phone_number', 'counterparty_phone_hmac', 'template_parameters', 'content',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'counterparty_phone_number' => 'encrypted',
            'template_parameters' => 'encrypted:array',
            'content' => 'encrypted',
            'scheduled_for' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
        ];
    }
}
