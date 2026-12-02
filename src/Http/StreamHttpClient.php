<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Http;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Support\Json;

/**
 * HTTP with PHP streams (no curl extension needed). Headers, including Authorization, are never logged.
 */
final class StreamHttpClient implements HttpClient
{
    public function __construct(private readonly int $timeout = 15) {}

    public function request(string $method, string $url, array $headers = [], ?string $body = null, ?string $proxy = null): HttpResponse
    {
        $headers += ['User-Agent' => Application::NAME . '/' . Application::version()];
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $http = [
            'method' => $method,
            'header' => implode("\r\n", $lines),
            'timeout' => $this->timeout,
            'ignore_errors' => true,
            'follow_location' => 0,
        ];
        if ($body !== null) {
            $http['content'] = $body;
        }
        if ($proxy !== null) {
            $http['proxy'] = preg_replace('#^http://#', 'tcp://', $proxy);
            $http['request_fulluri'] = true;
        }
        $handle = @fopen($url, 'rb', false, stream_context_create(['http' => $http]));
        if ($handle === false) {
            return new HttpResponse(0, '');
        }
        $status = 0;
        foreach (Json::stringList(stream_get_meta_data($handle)['wrapper_data'] ?? []) as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m) === 1) {
                $status = (int) $m[1];
            }
        }
        $content = stream_get_contents($handle);
        fclose($handle);

        return new HttpResponse($status, $content === false ? '' : $content);
    }
}
