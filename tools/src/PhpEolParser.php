<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tools;

/**
 * Reads https://www.php.net/releases/states.php (JSON keyed by major then minor).
 */
final class PhpEolParser
{
    /**
     * @return array<string, array{active_support_ends: ?string, security_support_ends: string}>
     */
    public function parse(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new SyncException('php.net states data is not JSON.');
        }
        $result = [];
        foreach ($data as $major => $minors) {
            if ((int) $major < 7 || !is_array($minors)) {
                continue;
            }
            foreach ($minors as $minor => $state) {
                if (!is_array($state) || !is_string($state['security_support_end'] ?? null)) {
                    throw new SyncException(sprintf('PHP %s has no security support end date.', (string) $minor));
                }
                $result[(string) $minor] = [
                    'active_support_ends' => is_string($state['active_support_end'] ?? null) ? substr($state['active_support_end'], 0, 10) : null,
                    'security_support_ends' => substr($state['security_support_end'], 0, 10),
                ];
            }
        }
        if (!isset($result['8.1'])) {
            throw new SyncException('php.net states data does not list PHP 8.1.');
        }
        uksort($result, static fn(string $a, string $b): int => version_compare($b, $a));

        return $result;
    }
}
