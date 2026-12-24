<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\TemplateCatalog;
use App\Services\WhatsApp\WhatsAppCloudClient;
use DomainException;
use Illuminate\Console\Command;

class WhatsAppSyncTemplatesCommand extends Command
{
    protected $signature = 'whatsapp:templates:sync';

    protected $description = 'Import WhatsApp template statuses from the configured WABA';

    public function handle(TemplateCatalog $templates, WhatsAppCloudClient $client): int
    {
        try {
            $count = $templates->sync($client);
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Synchronized {$count} templates.");

        return self::SUCCESS;
    }
}
