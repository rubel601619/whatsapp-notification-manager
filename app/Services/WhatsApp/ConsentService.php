<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppContact;
use Illuminate\Support\Facades\DB;

final class ConsentService
{
    /** @param array<string, string> $evidence */
    public function record(int $contactId, ConsentScope $scope, ConsentStatus $state, string $source, array $evidence, ?int $actorUserId = null): void
    {
        DB::transaction(function () use ($contactId, $scope, $state, $source, $evidence, $actorUserId): void {
            WhatsAppContact::query()->lockForUpdate()->findOrFail($contactId);
            $now = now();
            $projection = DB::table('whatsapp_contact_consents')->where([
                'contact_id' => $contactId,
                'scope' => $scope->value,
            ]);
            $existing = $projection->first();
            $values = [
                'status' => $state->value,
                'consented_at' => $state === ConsentStatus::OptedIn ? $now : ($existing->consented_at ?? null),
                'opted_out_at' => $state === ConsentStatus::OptedOut ? $now : ($existing->opted_out_at ?? null),
                'updated_at' => $now,
            ];

            if ($existing === null) {
                $projection->insert($values + ['contact_id' => $contactId, 'scope' => $scope->value, 'created_at' => $now]);
            } else {
                $projection->update($values);
            }

            if ($scope === ConsentScope::All && $state === ConsentStatus::OptedOut) {
                DB::table('whatsapp_contact_consents')->where('contact_id', $contactId)
                    ->where('scope', '!=', ConsentScope::All->value)
                    ->update(['status' => 'unknown', 'updated_at' => $now]);
            }

            DB::table('whatsapp_consent_events')->insert([
                'contact_id' => $contactId,
                'scope' => $scope->value,
                'state' => $state->value,
                'source' => $source,
                'evidence' => json_encode($evidence, JSON_THROW_ON_ERROR),
                'actor_user_id' => $actorUserId,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);
        });
    }

    public function permits(int $contactId, ConsentScope $category): bool
    {
        $statuses = DB::table('whatsapp_contact_consents')->where('contact_id', $contactId)
            ->whereIn('scope', [ConsentScope::All->value, $category->value])->pluck('status', 'scope');

        return $category !== ConsentScope::All
            && $statuses->get(ConsentScope::All->value) !== ConsentStatus::OptedOut->value
            && $statuses->get($category->value) === ConsentStatus::OptedIn->value;
    }
}
