<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Http;

interface HttpClient
{
    /**
     * Status 0 means the request never got a response (DNS, refused, timeout).
     *
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null, ?string $proxy = null): HttpResponse;
}
