<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppMessage;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

final class WhatsAppCloudClient
{
    public function ready(): bool
    {
        return $this->validCredentials() && ctype_digit(config()->string('whatsapp.phone_number_id'));
    }

    public function send(WhatsAppMessage $message): SendResult
    {
        if (! $this->ready()) {
            return new SendResult(code: 'invalid_configuration');
        }

        $template = [
            'name' => $message->template_name_snapshot,
            'language' => ['code' => $message->template_language_snapshot],
        ];

        if ($message->template_parameters) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(fn (string $text): array => ['type' => 'text', 'text' => $text], $message->template_parameters),
            ]];
        }

        try {
            $response = $this->request()->post(config()->string('whatsapp.phone_number_id').'/messages', [
                'messaging_product' => 'whatsapp',
                'to' => ltrim($message->counterparty_phone_number, '+'),
                'type' => 'template',
                'template' => $template,
            ]);
        } catch (ConnectionException) {
            return new SendResult(code: 'transport_outcome_unknown', uncertain: true);
        }

        $id = $response->json('messages.0.id');
        if ($response->successful() && is_string($id) && str_starts_with($id, 'wamid.') && strlen($id) <= 255) {
            return new SendResult(messageId: $id, httpStatus: $response->status());
        }

        $providerCode = $response->json('error.code');
        $code = is_int($providerCode) ? (string) $providerCode : 'unexpected_response';
        $retryable = $response->status() === 429
            || in_array($code, ['4', '130429', '131056'], true)
            || ($response->serverError() && $response->json('error.is_transient') === true && is_int($providerCode));
        $retryAfter = $response->header('Retry-After');

        return new SendResult(
            httpStatus: $response->status(),
            code: $code,
            retryable: $retryable,
            uncertain: ! $retryable && ($response->successful() || $response->serverError()),
            retryAfter: ctype_digit($retryAfter) ? (int) $retryAfter : 0,
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function templates(): array
    {
        $wabaId = config()->string('whatsapp.waba_id');
        if (! $this->validCredentials() || ! ctype_digit($wabaId)) {
            throw new DomainException('Configure the Graph API version, access token, and WABA ID.');
        }

        $query = ['fields' => 'id,name,language,category,status,components,parameter_format', 'limit' => 100];
        $templates = [];
        for ($page = 0; $page < 50; $page++) {
            try {
                $response = $this->request()->get($wabaId.'/message_templates', $query);
            } catch (ConnectionException) {
                throw new DomainException('The Meta template request could not connect.');
            }

            $data = $response->json('data');
            if (! $response->successful() || ! is_array($data)) {
                throw new DomainException('Meta did not return the template catalog. Check your credentials and permissions.');
            }

            foreach ($data as $entry) {
                if (! is_array($entry)) {
                    throw new DomainException('Meta returned an invalid template catalog.');
                }

                $templates[] = $entry;
            }

            if (! $response->json('paging.next')) {
                return $templates;
            }

            $cursor = $response->json('paging.cursors.after');
            if (! is_string($cursor) || $cursor === '' || $cursor === ($query['after'] ?? null)) {
                break;
            }

            $query['after'] = $cursor;
        }

        throw new DomainException('The template catalog could not be fetched completely.');
    }

    private function validCredentials(): bool
    {
        return (bool) preg_match('/^v[0-9]+\.[0-9]+$/D', config()->string('whatsapp.graph_api_version'))
            && trim(config()->string('whatsapp.access_token')) !== '';
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl('https://graph.facebook.com/'.config()->string('whatsapp.graph_api_version').'/')
            ->withToken(config()->string('whatsapp.access_token'))
            ->acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(config()->integer('whatsapp.connect_timeout'))
            ->timeout(config()->integer('whatsapp.request_timeout'));
    }
}
