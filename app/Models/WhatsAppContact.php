<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppContact extends Model
{
    protected $table = 'whatsapp_contacts';

    protected $guarded = ['id'];

    protected $hidden = ['phone_number', 'phone_number_hmac'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'phone_number' => 'encrypted',
            'last_customer_message_at' => 'immutable_datetime',
        ];
    }
}
