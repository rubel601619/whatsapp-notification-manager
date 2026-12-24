<?php

namespace App\Services\WhatsApp;

enum ConsentScope: string
{
    case All = 'all';
    case Utility = 'utility';
    case Marketing = 'marketing';
    case Authentication = 'authentication';
}
