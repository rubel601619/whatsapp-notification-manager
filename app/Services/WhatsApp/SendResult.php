<?php

namespace App\Services\WhatsApp;

final readonly class SendResult
{
    public function __construct(
        public ?string $messageId = null,
        public ?int $httpStatus = null,
        public ?string $code = null,
        public bool $retryable = false,
        public bool $uncertain = false,
        public int $retryAfter = 0,
    ) {}
}
