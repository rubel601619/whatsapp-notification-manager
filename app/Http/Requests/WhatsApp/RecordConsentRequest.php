<?php

namespace App\Http\Requests\WhatsApp;

use App\Services\WhatsApp\ConsentScope;
use App\Services\WhatsApp\ConsentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-whatsapp') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'scope' => ['required', Rule::enum(ConsentScope::class)],
            'state' => ['required', Rule::enum(ConsentStatus::class)],
            'reference' => ['required', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_.-]+$/D'],
        ];
    }
}
