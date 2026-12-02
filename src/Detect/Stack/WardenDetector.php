<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\LineFinder;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;

/**
 * Warden's .env (a file with WARDEN_ENV_TYPE). Variable names checked against
 * https://github.com/wardenenv/warden/tree/main/environments/includes on 2026-12-02.
 */
final class WardenDetector implements StackDetector
{
    /** variable => [service, enable flag] */
    private const VARIABLES = [
        'PHP_VERSION' => ['php', null],
        'COMPOSER_VERSION' => ['composer', null],
        'OPENSEARCH_VERSION' => ['opensearch', 'WARDEN_OPENSEARCH'],
        'ELASTICSEARCH_VERSION' => ['elasticsearch', 'WARDEN_ELASTICSEARCH'],
        'REDIS_VERSION' => ['redis', 'WARDEN_REDIS'],
        'VALKEY_VERSION' => ['valkey', 'WARDEN_VALKEY'],
        'RABBITMQ_VERSION' => ['rabbitmq', 'WARDEN_RABBITMQ'],
        'VARNISH_VERSION' => ['varnish', 'WARDEN_VARNISH'],
    ];

    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $content = $files->read('.env');
        if ($content === null) {
            return [];
        }
        $env = Support::dotenv($content);
        if (!isset($env['WARDEN_ENV_TYPE'])) {
            return [];
        }
        $finder = new LineFinder($content);
        $facts = [];
        foreach (self::VARIABLES as $variable => [$service, $flag]) {
            if (!isset($env[$variable]) || $env[$variable] === '' || ($flag !== null && ($env[$flag] ?? '1') === '0')) {
                continue;
            }
            $facts[] = $this->fact($service, $env[$variable], $variable, $finder);
        }
        if (($env['WARDEN_DB'] ?? '1') !== '0') {
            $distribution = strtolower($env['MYSQL_DISTRIBUTION'] ?? 'mariadb');
            $variable = isset($env['MYSQL_DISTRIBUTION_VERSION']) ? 'MYSQL_DISTRIBUTION_VERSION' : 'MARIADB_VERSION';
            if (isset($env[$variable]) && in_array($distribution, ['mariadb', 'mysql'], true)) {
                $facts[] = $this->fact($distribution, $env[$variable], $variable, $finder);
            }
        }

        return $facts;
    }

    private function fact(string $service, string $value, string $variable, LineFinder $finder): StackFact
    {
        $version = preg_match('/^v?(\d+(?:\.\d+)*)/', $value, $m) === 1 ? $m[1] : null;

        return new StackFact($service, $version, $variable . '=' . $value, '.env', $finder->find($variable . '='), StackFact::ENV_LOCAL);
    }
}
