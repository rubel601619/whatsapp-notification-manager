<?php

namespace App\Services\WhatsApp;

enum ConsentStatus: string
{
    case OptedIn = 'opted_in';
    case OptedOut = 'opted_out';
}
