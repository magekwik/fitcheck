<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Http;

final class HttpResponse
{
    public function __construct(
        public readonly int $status,
        public readonly string $body,
    ) {}

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function json(): ?array
    {
        return \Magekwik\FitCheck\Support\Json::decodeObject($this->body);
    }
}
